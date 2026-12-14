<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Core\Request;
use Medoo\Medoo;
use PHPUnit\Framework\TestCase;

final class PhoneLoginAndMultiSchoolTest extends TestCase
{
    private function makeApp(): Application
    {
        return new Application(require dirname(__DIR__) . '/config/app.php');
    }

    private function loginByPhone(string $phone, string $password = 'Demo1234!'): array
    {
        $res = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/auth/login',
            [],
            ['content-type' => 'application/json'],
            [],
            [],
            json_encode(['phone' => $phone, 'password' => $password])
        ));
        return ['status' => $res->getStatus(), 'body' => $res->getBody()];
    }

    public function testPhoneLoginSingleAccountAndValidation(): void
    {
        // Formatted Turkish phone works seamlessly
        $ok = $this->loginByPhone('0500 000 00 02');
        $this->assertSame(200, $ok['status']);
        $this->assertArrayHasKey('access_token', $ok['body']['data']);
        $this->assertSame('school_admin', $ok['body']['data']['user']['role']);
        $this->assertSame('+905000000002', $ok['body']['data']['user']['phone']);

        // Invalid phone format -> 422
        $badFmt = $this->loginByPhone('12345');
        $this->assertSame(422, $badFmt['status']);

        // Wrong password -> 401
        $badPwd = $this->loginByPhone('05000000002', 'WrongPass99!');
        $this->assertSame(401, $badPwd['status']);
    }

    public function testSameSchoolUniquenessAndCrossSchoolMultiContextSelection(): void
    {
        $superToken = $this->loginByPhone('05000000001')['body']['data']['access_token'];
        $school1Token = $this->loginByPhone('05000000002')['body']['data']['access_token'];

        $sharedPhone = '0539' . random_int(1000000, 9999999);
        $createdUserIds = [];
        $tempStudentId = null;

        /** @var Medoo $medoo */
        $medoo = $this->makeApp()->container->get(Medoo::class);

        try {
            // 1. Register teacher in School 1 using phone ONLY (no email)
            $t1 = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/teachers',
                [],
                ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'name' => 'Ortak',
                    'surname' => 'Kullanici',
                    'phone' => $sharedPhone,
                    'password' => 'MultiPass1!',
                ])
            ));
            $this->assertSame(201, $t1->getStatus());
            $t1Id = (int) $t1->getBody()['data']['id'];
            $createdUserIds[] = $t1Id;

            // 2. Duplicate teacher with SAME phone in School 1 -> 409 DUPLICATE_PHONE
            $dupTeacher = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/teachers',
                [],
                ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'name' => 'Ikinci',
                    'surname' => 'Ogretmen',
                    'phone' => $sharedPhone,
                    'password' => 'MultiPass1!',
                ])
            ));
            $this->assertSame(409, $dupTeacher->getStatus());
            $this->assertSame('DUPLICATE_PHONE', $dupTeacher->getBody()['error']['code']);

            // 3. Duplicate principal with SAME phone in School 1 -> 409 DUPLICATE_PHONE
            $dupPrincipal = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/schools/1/principals',
                [],
                ['authorization' => "Bearer {$superToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'name' => 'Ayni',
                    'surname' => 'Mudur',
                    'phone' => $sharedPhone,
                    'password' => 'MultiPass1!',
                ])
            ));
            $this->assertSame(409, $dupPrincipal->getStatus());
            $this->assertSame('DUPLICATE_PHONE', $dupPrincipal->getBody()['error']['code']);

            // 4. Duplicate student login account with SAME phone in School 1 -> 409 DUPLICATE_PHONE
            $stRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/students',
                [],
                ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'student_no' => 'PH' . random_int(10000, 99999),
                    'name' => 'Deneme',
                    'surname' => 'Ogr',
                ])
            ));
            $this->assertSame(201, $stRes->getStatus());
            $tempStudentId = (int) $stRes->getBody()['data']['id'];

            $dupStudentAcc = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/students/{$tempStudentId}/account",
                [],
                ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'phone' => $sharedPhone,
                    'password' => 'MultiPass1!',
                ])
            ));
            $this->assertSame(409, $dupStudentAcc->getStatus());
            $this->assertSame('DUPLICATE_PHONE', $dupStudentAcc->getBody()['error']['code']);

            // 5. SAME phone registered in School 2 as Principal (school_admin) -> ALLOWED (201)
            $p2 = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/schools/2/principals',
                [],
                ['authorization' => "Bearer {$superToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'name' => 'Ortak',
                    'surname' => 'Kullanici',
                    'phone' => $sharedPhone,
                    'password' => 'MultiPass1!',
                ])
            ));
            $this->assertSame(201, $p2->getStatus());
            $p2Id = (int) $p2->getBody()['data']['id'];
            $createdUserIds[] = $p2Id;

            // 6. Login with sharedPhone -> requires_context_selection with 2 schools!
            $loginStep1 = $this->loginByPhone($sharedPhone, 'MultiPass1!');
            $this->assertSame(200, $loginStep1['status']);
            $this->assertTrue($loginStep1['body']['data']['requires_context_selection']);
            $this->assertCount(2, $loginStep1['body']['data']['accounts']);
            $selToken = $loginStep1['body']['data']['selection_token'];

            // 7. Select School 2 (school_admin) via select-context
            $selRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/auth/select-context',
                [],
                ['content-type' => 'application/json'],
                [],
                [],
                json_encode(['selection_token' => $selToken, 'user_id' => $p2Id])
            ));
            $this->assertSame(200, $selRes->getStatus());
            $selData = $selRes->getBody()['data'];
            $this->assertSame(2, $selData['user']['school_id']);
            $this->assertSame('school_admin', $selData['user']['role']);
            $this->assertCount(2, $selData['user']['available_contexts']);

            // 8. Switch active school context to School 1 (teacher) via switch-context
            $swRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/auth/switch-context',
                [],
                ['authorization' => 'Bearer ' . $selData['access_token'], 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['user_id' => $t1Id])
            ));
            $this->assertSame(200, $swRes->getStatus());
            $this->assertSame(1, $swRes->getBody()['data']['user']['school_id']);
            $this->assertSame('teacher', $swRes->getBody()['data']['user']['role']);
        } finally {
            if ($tempStudentId) {
                $medoo->delete('students', ['id' => $tempStudentId]);
            }
            if (!empty($createdUserIds)) {
                $medoo->delete('refresh_tokens', ['user_id' => $createdUserIds]);
                $medoo->delete('users', ['id' => $createdUserIds]);
            }
        }
    }

    public function testInlineStudentParentAttachReusesExistingPhoneForMultipleChildren(): void
    {
        $school1Token = $this->loginByPhone('05000000002')['body']['data']['access_token'];
        $parentPhone = '0538' . random_int(1000000, 9999999);
        $createdStudentIds = [];
        $createdParentId = null;

        /** @var Medoo $medoo */
        $medoo = $this->makeApp()->container->get(Medoo::class);

        try {
            // Create 2 sibling students
            foreach (['Kardes1', 'Kardes2'] as $idx => $nm) {
                $sRes = $this->makeApp()->handle(new Request(
                    'POST',
                    '/api/v1/students',
                    [],
                    ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                    [],
                    [],
                    json_encode([
                        'student_no' => 'SIB' . random_int(10000, 99999) . $idx,
                        'name' => $nm,
                        'surname' => 'Yilmaz',
                    ])
                ));
                $this->assertSame(201, $sRes->getStatus());
                $createdStudentIds[] = (int) $sRes->getBody()['data']['id'];
            }

            // 1. Attach NEW parent directly to Student 1
            $a1 = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/students/{$createdStudentIds[0]}/parents",
                [],
                ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'phone' => $parentPhone,
                    'name' => 'Ayse',
                    'surname' => 'Yilmaz',
                    'password' => 'VeliPass1!',
                    'relation' => 'Anne',
                ])
            ));
            $this->assertSame(201, $a1->getStatus());
            $this->assertFalse($a1->getBody()['data']['reused_existing_parent']);
            $createdParentId = (int) $a1->getBody()['data']['parent']['id'];

            // 2. Lookup by phone finds existing parent + 1 linked child
            $lookup = $this->makeApp()->handle(new Request(
                'GET',
                '/api/v1/parents/lookup',
                ['phone' => $parentPhone],
                ['authorization' => "Bearer {$school1Token}"]
            ));
            $this->assertSame(200, $lookup->getStatus());
            $this->assertTrue($lookup->getBody()['data']['found']);
            $this->assertSame('Ayse Yilmaz', $lookup->getBody()['data']['parent']['full_name']);
            $this->assertCount(1, $lookup->getBody()['data']['parent']['children']);

            // 3. Attach SAME phone to Student 2 without name/password -> reuses existing parent!
            $a2 = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/students/{$createdStudentIds[1]}/parents",
                [],
                ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'phone' => $parentPhone,
                    'relation' => 'Anne',
                ])
            ));
            $this->assertSame(201, $a2->getStatus());
            $this->assertTrue($a2->getBody()['data']['reused_existing_parent']);
            $this->assertSame($createdParentId, (int) $a2->getBody()['data']['parent']['id']);

            // 4. Parent logs in by phone and sees BOTH linked students in dashboard summary
            $pLogin = $this->loginByPhone($parentPhone, 'VeliPass1!');
            $this->assertSame(200, $pLogin['status']);
            $pToken = $pLogin['body']['data']['access_token'];

            $dash = $this->makeApp()->handle(new Request(
                'GET',
                '/api/v1/dashboard/summary',
                [],
                ['authorization' => "Bearer {$pToken}"]
            ));
            $this->assertSame(200, $dash->getStatus());
            $this->assertSame('parent', $dash->getBody()['data']['scope']);
            $this->assertCount(2, $dash->getBody()['data']['linked_students']);
        } finally {
            if ($createdParentId) {
                $medoo->delete('parents', ['user_id' => $createdParentId]);
                $medoo->delete('refresh_tokens', ['user_id' => $createdParentId]);
                $medoo->delete('users', ['id' => $createdParentId]);
            }
            if (!empty($createdStudentIds)) {
                $medoo->delete('students', ['id' => $createdStudentIds]);
            }
        }
    }
}
