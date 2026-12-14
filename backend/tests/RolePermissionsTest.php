<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Core\Request;
use Medoo\Medoo;
use PHPUnit\Framework\TestCase;

final class RolePermissionsTest extends TestCase
{
    private function makeApp(): Application
    {
        $config = require dirname(__DIR__) . '/config/app.php';
        return new Application($config);
    }

    private function loginRaw(string $email, string $password = 'Demo1234!'): \App\Core\Response
    {
        $app = $this->makeApp();
        return $app->handle(new Request(
            'POST',
            '/api/v1/auth/login',
            [],
            ['content-type' => 'application/json'],
            [],
            [],
            json_encode(['email' => $email, 'password' => $password])
        ));
    }

    private function loginAs(string $email, string $password = 'Demo1234!'): array
    {
        $res = $this->loginRaw($email, $password);
        $this->assertSame(200, $res->getStatus(), "Login basarisiz: {$email}");
        $cookies = [];
        foreach ($res->getCookies() as $c) {
            $cookies[$c['name']] = $c['value'];
        }
        return array_merge($res->getBody()['data'], ['cookies' => $cookies]);
    }

    public function testSuperAdminSchoolLicenseAndConcurrentSafePrincipalImpersonation(): void
    {
        $superAuth = $this->loginAs('superadmin@optikanaliz.test');
        $superHdr = ['authorization' => 'Bearer ' . $superAuth['access_token'], 'content-type' => 'application/json'];

        $suffix = (string) time() . random_int(10, 99);
        $principalEmail = "mudur.test{$suffix}@okul.test";

        // 1. Super Admin creates a school with an EXPIRED license and an initial principal
        $app = $this->makeApp();
        $createRes = $app->handle(new Request(
            'POST',
            '/api/v1/schools',
            [],
            $superHdr,
            [],
            [],
            json_encode([
                'name' => "Lisans Test Okulu {$suffix}",
                'city' => 'Istanbul',
                'license_starts_at' => '2025-01-01',
                'license_expires_at' => '2025-12-31',
                'license_plan' => 'pro',
                'principal_name' => 'Kemal',
                'principal_surname' => 'Yilmaz',
                'principal_email' => $principalEmail,
                'principal_password' => 'Test1234!',
            ])
        ));
        $this->assertSame(201, $createRes->getStatus());
        $school = $createRes->getBody()['data'];
        $schoolId = (int) $school['id'];
        $this->assertSame('expired', $school['license_status']);
        $this->assertFalse($school['is_license_valid']);

        // 2. Principal CANNOT log in while school license is expired (403 SCHOOL_LICENSE_EXPIRED)
        $expiredLogin = $this->loginRaw($principalEmail, 'Test1234!');
        $this->assertSame(403, $expiredLogin->getStatus());
        $this->assertSame('SCHOOL_LICENSE_EXPIRED', $expiredLogin->getBody()['error']['code']);

        // 3. Super Admin extends license to +1 year -> Principal can now log in!
        $futureExpiry = date('Y-m-d', strtotime('+1 year'));
        $extRes = $this->makeApp()->handle(new Request(
            'PUT',
            "/api/v1/schools/{$schoolId}",
            [],
            $superHdr,
            [],
            [],
            json_encode(['license_expires_at' => $futureExpiry, 'is_active' => true])
        ));
        $this->assertSame(200, $extRes->getStatus());
        $this->assertSame('active', $extRes->getBody()['data']['license_status']);

        // 4. Real Principal logs in concurrently and obtains their own refresh cookie + access token
        $principalSession = $this->loginAs($principalEmail, 'Test1234!');
        $principalRefreshCookie = $principalSession['cookies']['oa_refresh'];
        $principalCsrf = $principalSession['csrf_token'];

        // 5. Super Admin impersonates the SAME principal concurrently
        $impRes = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/auth/impersonate',
            [],
            $superHdr,
            [],
            [],
            json_encode(['school_id' => $schoolId])
        ));
        $this->assertSame(200, $impRes->getStatus());
        $impData = $impRes->getBody()['data'];
        $impCookies = [];
        foreach ($impRes->getCookies() as $c) {
            $impCookies[$c['name']] = $c['value'];
        }
        $this->assertSame('school_admin', $impData['user']['role']);
        $this->assertSame($schoolId, $impData['user']['school_id']);
        $this->assertNotNull($impData['user']['impersonated_by']);

        // 6. Both Super Admin's impersonated token AND Real Principal's token work simultaneously!
        $impMe = $this->makeApp()->handle(new Request('GET', '/api/v1/auth/me', [], [
            'authorization' => 'Bearer ' . $impData['access_token'],
        ]));
        $this->assertSame(200, $impMe->getStatus());

        $realPrincipalMe = $this->makeApp()->handle(new Request('GET', '/api/v1/auth/me', [], [
            'authorization' => 'Bearer ' . $principalSession['access_token'],
        ]));
        $this->assertSame(200, $realPrincipalMe->getStatus());
        $this->assertNull($realPrincipalMe->getBody()['data']['user']['impersonated_by']);

        // 7. Super Admin exits impersonation -> restores Super Admin session cleanly
        $stopRes = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/auth/stop-impersonation',
            [],
            ['authorization' => 'Bearer ' . $impData['access_token']],
            ['oa_refresh' => $impCookies['oa_refresh'] ?? '']
        ));
        $this->assertSame(200, $stopRes->getStatus());
        $this->assertSame('super_admin', $stopRes->getBody()['data']['user']['role']);
        $this->assertNull($stopRes->getBody()['data']['user']['impersonated_by']);

        // 8. CRITICAL: Real Principal's concurrent session & refresh token MUST STILL BE VALID!
        $principalRefreshRes = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/auth/refresh',
            [],
            ['x-csrf-token' => $principalCsrf],
            ['oa_refresh' => $principalRefreshCookie, 'oa_csrf' => $principalCsrf]
        ));
        $this->assertSame(200, $principalRefreshRes->getStatus(), 'Mudurun es zamanli oturumu sonlanmamaliydi!');
        $this->assertSame($principalEmail, $principalRefreshRes->getBody()['data']['user']['email']);

        // Cleanup created test school (cascades users/academic years)
        $db = $this->makeApp()->container->get(Medoo::class);
        $db->delete('users', ['email' => $principalEmail]);
        $db->delete('schools', ['id' => $schoolId]);
    }

    public function testTeacherSeesGeneralSchoolResultsAndOnlyAssignedClassStudentDetails(): void
    {
        $adminAuth = $this->loginAs('mudur@ornekokul.test');
        $adminHdr = ['authorization' => 'Bearer ' . $adminAuth['access_token'], 'content-type' => 'application/json'];
        $teacherAuth = $this->loginAs('ogretmen@ornekokul.test');
        $teacherHdr = ['authorization' => 'Bearer ' . $teacherAuth['access_token']];

        // Find class 11-A (teacher ogretmen@ornekokul.test is assigned only to 12-A and 12-B!)
        $db = $this->makeApp()->container->get(Medoo::class);
        // Create a guaranteed unassigned temporary class so user assignments on 11-A are never affected
        $tempSec = 'U' . random_int(10, 99);
        $createCls = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/classes',
            [],
            $adminHdr,
            [],
            [],
            json_encode(['grade' => 10, 'section' => $tempSec])
        ));
        $this->assertSame(201, $createCls->getStatus());
        $unassignedClassId = (int) $createCls->getBody()['data']['id'];

        $unassignedNo = '9811' . random_int(1000, 9999);
        $createSt = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/students',
            [],
            $adminHdr,
            [],
            [],
            json_encode([
                'student_no' => $unassignedNo,
                'name' => 'Atanmamis',
                'surname' => 'Ogrenci',
                'class_id' => $unassignedClassId,
            ])
        ));
        $this->assertSame(201, $createSt->getStatus());
        $unassignedStudentId = (int) $createSt->getBody()['data']['id'];

        $assignedStudentId = (int) $db->get('students', 'id', ['school_id' => 1, 'student_no' => '20260001']);

        try {
            // 1. Teacher sees assigned class student in /students, NOT unassigned 11-A student
            $listRes = $this->makeApp()->handle(new Request('GET', '/api/v1/students', ['per_page' => '100'], $teacherHdr));
            $this->assertSame(200, $listRes->getStatus());
            $listedIds = array_map('intval', array_column($listRes->getBody()['data'], 'id'));
            $this->assertContains($assignedStudentId, $listedIds);
            $this->assertNotContains($unassignedStudentId, $listedIds);

            // 2. Teacher can view assigned class student detail (200), blocked from unassigned 11-A student (403)
            $okDetail = $this->makeApp()->handle(new Request('GET', "/api/v1/students/{$assignedStudentId}", [], $teacherHdr));
            $this->assertSame(200, $okDetail->getStatus());

            $blockedDetail = $this->makeApp()->handle(new Request('GET', "/api/v1/students/{$unassignedStudentId}", [], $teacherHdr));
            $this->assertSame(403, $blockedDetail->getStatus());

            // 3. Teacher can view general school exam analysis (/analysis/classes) AND trend of assigned student,
            //    but gets 403 on trend of unassigned 11-A student!
            $examId = (int) $db->get('exams', 'id', ['school_id' => 1, 'ORDER' => ['id' => 'DESC']]);
            if ($examId > 0) {
                $classAnalysis = $this->makeApp()->handle(new Request('GET', "/api/v1/exams/{$examId}/analysis/classes", [], $teacherHdr));
                $this->assertSame(200, $classAnalysis->getStatus());
                $this->assertArrayHasKey('assigned_classes', $classAnalysis->getBody()['data']);
            }

            $okTrend = $this->makeApp()->handle(new Request('GET', "/api/v1/students/{$assignedStudentId}/trend", [], $teacherHdr));
            $this->assertSame(200, $okTrend->getStatus());

            $blockedTrend = $this->makeApp()->handle(new Request('GET', "/api/v1/students/{$unassignedStudentId}/trend", [], $teacherHdr));
            $this->assertSame(403, $blockedTrend->getStatus());
        } finally {
            $db->delete('students', ['id' => $unassignedStudentId]);
            $db->delete('classes', ['id' => $unassignedClassId]);
        }
    }

    public function testStudentAndMultiChildParentExamAccess(): void
    {
        $adminAuth = $this->loginAs('mudur@ornekokul.test');
        $adminHdr = ['authorization' => 'Bearer ' . $adminAuth['access_token'], 'content-type' => 'application/json'];
        $studentAuth = $this->loginAs('ogrenci@ornekokul.test');
        $studentHdr = ['authorization' => 'Bearer ' . $studentAuth['access_token']];
        $parentAuth = $this->loginAs('veli@ornekokul.test');
        $parentHdr = ['authorization' => 'Bearer ' . $parentAuth['access_token']];

        $db = $this->makeApp()->container->get(Medoo::class);
        $st1Id = (int) $db->get('students', 'id', ['school_id' => 1, 'student_no' => '20260001']);
        $st2Id = (int) $db->get('students', 'id', ['school_id' => 1, 'student_no' => '20260002']);
        $st3Id = (int) $db->get('students', 'id', ['school_id' => 1, 'student_no' => '20260003']);
        $parentUserId = (int) $parentAuth['user']['id'];

        // 1. Student sees ONLY their own exams & trend, gets 403 for another student
        $stExams = $this->makeApp()->handle(new Request('GET', '/api/v1/exams', [], $studentHdr));
        $this->assertSame(200, $stExams->getStatus());
        foreach ($stExams->getBody()['data'] as $row) {
            $this->assertSame($st1Id, (int) $row['student_id']);
        }
        $stForbidden = $this->makeApp()->handle(new Request('GET', "/api/v1/students/{$st2Id}/trend", [], $studentHdr));
        $this->assertSame(403, $stForbidden->getStatus());

        // 2. School Admin links a SECOND student (st2) to the parent (veli@ornekokul.test)
        $createdLinkId = null;
        if (!$db->has('parents', ['user_id' => $parentUserId, 'student_id' => $st2Id])) {
            $linkRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/parents/links',
                [],
                $adminHdr,
                [],
                [],
                json_encode([
                    'parent_user_id' => $parentUserId,
                    'student_id' => $st2Id,
                    'relation' => 'Anne',
                ])
            ));
            $this->assertSame(201, $linkRes->getStatus());
            $createdLinkId = (int) $linkRes->getBody()['data']['link_id'];
        }

        try {
            // 3. Parent dashboard & exams list BOTH children, and parent can view trend of BOTH st1 and st2,
            //    while getting 403 for unlinked st3!
            $pDash = $this->makeApp()->handle(new Request('GET', '/api/v1/dashboard/summary', [], $parentHdr));
            $this->assertSame(200, $pDash->getStatus());
            $childIds = array_map('intval', array_column($pDash->getBody()['data']['linked_students'], 'id'));
            $this->assertContains($st1Id, $childIds);
            $this->assertContains($st2Id, $childIds);

            $pTrend1 = $this->makeApp()->handle(new Request('GET', "/api/v1/students/{$st1Id}/trend", [], $parentHdr));
            $this->assertSame(200, $pTrend1->getStatus());

            $pTrend2 = $this->makeApp()->handle(new Request('GET', "/api/v1/students/{$st2Id}/trend", [], $parentHdr));
            $this->assertSame(200, $pTrend2->getStatus());

            $pForbidden3 = $this->makeApp()->handle(new Request('GET', "/api/v1/students/{$st3Id}/trend", [], $parentHdr));
            $this->assertSame(403, $pForbidden3->getStatus());

            // 4. Parent filtering /exams?student_id=st3 (unlinked) returns 403!
            $pForbiddenExams = $this->makeApp()->handle(new Request('GET', '/api/v1/exams', ['student_id' => (string) $st3Id], $parentHdr));
            $this->assertSame(403, $pForbiddenExams->getStatus());
        } finally {
            if ($createdLinkId !== null) {
                $this->makeApp()->handle(new Request('DELETE', "/api/v1/parents/links/{$createdLinkId}", [], $adminHdr));
            }
        }
    }
}
