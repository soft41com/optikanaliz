<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Core\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

final class Phase2ManagementTest extends TestCase
{
    private function makeApp(): Application
    {
        return new Application(require dirname(__DIR__) . '/config/app.php');
    }

    private function tokenFor(string $email): string
    {
        $app = $this->makeApp();
        $res = $app->handle(new Request(
            'POST',
            '/api/v1/auth/login',
            [],
            ['content-type' => 'application/json'],
            [],
            [],
            json_encode(['email' => $email, 'password' => 'Demo1234!'])
        ));
        $this->assertSame(200, $res->getStatus());
        return $res->getBody()['data']['access_token'];
    }

    public function testStudentCrudPaginationAndTenantIsolation(): void
    {
        $token1 = $this->tokenFor('mudur@ornekokul.test');
        $token2 = $this->tokenFor('mudur@denemefen.test');

        $uniqueNo = 'T' . random_int(100000, 999999);

        // Create student in School 1 with 05XX phone format -> normalized to +905XX
        $app = $this->makeApp();
        $createRes = $app->handle(new Request(
            'POST',
            '/api/v1/students',
            [],
            ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode([
                'student_no' => $uniqueNo,
                'name' => 'Test',
                'surname' => 'Ogrenci',
                'phone_parent1' => '0532 111 22 33',
                'birth_year' => 2009,
            ])
        ));
        $this->assertSame(201, $createRes->getStatus());
        $created = $createRes->getBody()['data'];
        $this->assertSame('+905321112233', $created['phone_parent1']);
        $studentId = (int) $created['id'];

        // Search via server-side pagination
        $listRes = $this->makeApp()->handle(new Request(
            'GET',
            '/api/v1/students',
            ['q' => $uniqueNo, 'page' => '1', 'per_page' => '10'],
            ['authorization' => "Bearer {$token1}"]
        ));
        $this->assertSame(200, $listRes->getStatus());
        $this->assertSame(1, $listRes->getBody()['meta']['total']);

        // School 2 CANNOT access or delete School 1's student
        $crossGet = $this->makeApp()->handle(new Request(
            'GET',
            "/api/v1/students/{$studentId}",
            [],
            ['authorization' => "Bearer {$token2}"]
        ));
        $this->assertSame(404, $crossGet->getStatus());

        $crossDel = $this->makeApp()->handle(new Request(
            'DELETE',
            "/api/v1/students/{$studentId}",
            [],
            ['authorization' => "Bearer {$token2}"]
        ));
        $this->assertSame(404, $crossDel->getStatus());

        // Cleanup in School 1
        $delRes = $this->makeApp()->handle(new Request(
            'DELETE',
            "/api/v1/students/{$studentId}",
            [],
            ['authorization' => "Bearer {$token1}"]
        ));
        $this->assertSame(200, $delRes->getStatus());
    }

    public function testExcelTemplatePreviewWithErrorsAndCommit(): void
    {
        $token = $this->tokenFor('mudur@ornekokul.test');

        // 1. Download template
        $tplRes = $this->makeApp()->handle(new Request(
            'GET',
            '/api/v1/import/template',
            ['type' => 'students'],
            ['authorization' => "Bearer {$token}"]
        ));
        $this->assertSame(200, $tplRes->getStatus());
        $this->assertStringStartsWith('PK', (string) $tplRes->getBody());

        // 2. Build a real .xlsx temp file with 1 valid row and 1 invalid row
        $validNo = 'XLS' . random_int(10000, 99999);
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['ogrenci_no', 'ad', 'soyad', 'sinif', 'sube', 'dogum_yili', 'ogrenci_tel', 'veli1_tel', 'veli2_tel'], null, 'A1');
        $sheet->fromArray([$validNo, 'Selim', 'Yavuz', '12', 'A', '2009', '', '05554443322', ''], null, 'A2');
        $sheet->fromArray(['', 'Hatali', 'Satir', '99', 'A', '2009', '', 'gecersiz-tel', ''], null, 'A3');

        $tmpFile = sys_get_temp_dir() . '/oa_test_import_' . uniqid() . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpFile);

        try {
            $previewRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/import/preview',
                ['type' => 'students'],
                ['authorization' => "Bearer {$token}"],
                [],
                [
                    'file' => [
                        'name' => 'ogrenciler.xlsx',
                        'tmp_name' => $tmpFile,
                        'size' => filesize($tmpFile),
                        'error' => UPLOAD_ERR_OK,
                    ],
                ]
            ));
            $this->assertSame(200, $previewRes->getStatus());
            $preview = $previewRes->getBody()['data'];
            $this->assertSame(2, $preview['total_rows']);
            $this->assertSame(1, $preview['valid_count']);
            $this->assertSame(1, $preview['error_count']);
            $this->assertTrue($preview['rows'][0]['valid']);
            $this->assertFalse($preview['rows'][1]['valid']);

            // 3. Commit only valid row
            $validRows = array_values(array_map(
                static fn ($r) => $r['data'],
                array_filter($preview['rows'], static fn ($r) => $r['valid'])
            ));

            $commitRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/import/commit',
                [],
                ['authorization' => "Bearer {$token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['type' => 'students', 'rows' => $validRows])
            ));
            $this->assertSame(200, $commitRes->getStatus());
            $this->assertSame(1, $commitRes->getBody()['data']['inserted']);

            // Cleanup imported student
            $findRes = $this->makeApp()->handle(new Request(
                'GET',
                '/api/v1/students',
                ['q' => $validNo],
                ['authorization' => "Bearer {$token}"]
            ));
            $found = $findRes->getBody()['data'][0] ?? null;
            $this->assertNotNull($found);
            $this->makeApp()->handle(new Request(
                'DELETE',
                '/api/v1/students/' . $found['id'],
                [],
                ['authorization' => "Bearer {$token}"]
            ));
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testClassesAndSubjectsCrud(): void
    {
        $token = $this->tokenFor('mudur@ornekokul.test');

        $listClasses = $this->makeApp()->handle(new Request('GET', '/api/v1/classes', [], ['authorization' => "Bearer {$token}"]));
        $this->assertSame(200, $listClasses->getStatus());
        $this->assertGreaterThanOrEqual(3, count($listClasses->getBody()['data']));

        $listSubjects = $this->makeApp()->handle(new Request('GET', '/api/v1/subjects', [], ['authorization' => "Bearer {$token}"]));
        $this->assertSame(200, $listSubjects->getStatus());
        $subjects = $listSubjects->getBody()['data'];
        $this->assertNotEmpty($subjects);
    }

    public function testSubjectsExcelImportTemplatePreviewAndCommit(): void
    {
        $token = $this->tokenFor('mudur@ornekokul.test');

        // 1. Download subjects template
        $tplRes = $this->makeApp()->handle(new Request(
            'GET',
            '/api/v1/import/template',
            ['type' => 'subjects'],
            ['authorization' => "Bearer {$token}"]
        ));
        $this->assertSame(200, $tplRes->getStatus());
        $this->assertStringStartsWith('PK', (string) $tplRes->getBody());

        // 2. Build .xlsx with 1 valid subject + 1 invalid subject
        $code = 'TST' . random_int(100, 999);
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['ders_adi', 'ders_kodu'], null, 'A1');
        $sheet->fromArray(['Astronomi Test', $code], null, 'A2');
        $sheet->fromArray(['', 'BOS'], null, 'A3');

        $tmpFile = sys_get_temp_dir() . '/oa_test_subjects_' . uniqid() . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpFile);

        try {
            $previewRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/import/preview',
                ['type' => 'subjects'],
                ['authorization' => "Bearer {$token}"],
                [],
                [
                    'file' => [
                        'name' => 'dersler.xlsx',
                        'tmp_name' => $tmpFile,
                        'size' => filesize($tmpFile),
                        'error' => UPLOAD_ERR_OK,
                    ],
                ]
            ));
            $this->assertSame(200, $previewRes->getStatus());
            $preview = $previewRes->getBody()['data'];
            $this->assertSame(2, $preview['total_rows']);
            $this->assertSame(1, $preview['valid_count']);
            $this->assertSame(1, $preview['error_count']);
            $this->assertSame($code, $preview['rows'][0]['data']['code']);

            // 3. Commit valid row -> inserted = 1
            $commitRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/import/commit',
                [],
                ['authorization' => "Bearer {$token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['type' => 'subjects', 'rows' => [$preview['rows'][0]['data']]])
            ));
            $this->assertSame(200, $commitRes->getStatus());
            $this->assertSame(1, $commitRes->getBody()['data']['inserted']);

            // 4. Re-commit same code with updated name -> updated = 1
            $commitUpdate = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/import/commit',
                [],
                ['authorization' => "Bearer {$token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['type' => 'subjects', 'rows' => [['name' => 'Astronomi Guncel', 'code' => $code]]])
            ));
            $this->assertSame(200, $commitUpdate->getStatus());
            $this->assertSame(1, $commitUpdate->getBody()['data']['updated']);

            // Cleanup imported subject
            $list = $this->makeApp()->handle(new Request('GET', '/api/v1/subjects', [], ['authorization' => "Bearer {$token}"]));
            $created = array_values(array_filter($list->getBody()['data'], static fn ($s) => $s['code'] === $code));
            $this->assertCount(1, $created);
            $this->assertSame('Astronomi Guncel', $created[0]['name']);
            $this->makeApp()->handle(new Request('DELETE', '/api/v1/subjects/' . $created[0]['id'], [], ['authorization' => "Bearer {$token}"]));
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testMultiSelectClassTeachersAndTeacherClassesSync(): void
    {
        $token = $this->tokenFor('mudur@ornekokul.test');

        // Create a temporary class and temporary second teacher
        $sec = 'Z' . random_int(10, 99);
        $clsRes = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/classes',
            [],
            ['authorization' => "Bearer {$token}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode(['grade' => 11, 'section' => $sec])
        ));
        $this->assertSame(201, $clsRes->getStatus());
        $classId = (int) $clsRes->getBody()['data']['id'];

        $email = 'temp.ogrt.' . random_int(1000, 9999) . '@ornekokul.test';
        $t2Res = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/teachers',
            [],
            ['authorization' => "Bearer {$token}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode(['name' => 'Selin', 'surname' => 'Kaya', 'email' => $email, 'password' => 'Demo1234!'])
        ));
        $this->assertSame(201, $t2Res->getStatus());
        $t2Id = (int) $t2Res->getBody()['data']['id'];

        $allClasses = $this->makeApp()->handle(new Request('GET', '/api/v1/classes', [], ['authorization' => "Bearer {$token}"]))->getBody()['data'];
        $otherClassId = (int) $allClasses[0]['id'];
        if ($otherClassId === $classId && isset($allClasses[1])) {
            $otherClassId = (int) $allClasses[1]['id'];
        }

        $allTeachers = $this->makeApp()->handle(new Request('GET', '/api/v1/teachers', [], ['authorization' => "Bearer {$token}"]))->getBody()['data']['teachers'];
        $t1Id = (int) $allTeachers[0]['id'];
        if ($t1Id === $t2Id && isset($allTeachers[1])) {
            $t1Id = (int) $allTeachers[1]['id'];
        }

        try {
            // 1. Multi-select assign 2 teachers to temp class (without requiring subject_id)
            $syncClass = $this->makeApp()->handle(new Request(
                'PUT',
                "/api/v1/classes/{$classId}/teachers",
                [],
                ['authorization' => "Bearer {$token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['teacher_ids' => [$t1Id, $t2Id]])
            ));
            $this->assertSame(200, $syncClass->getStatus());
            $assignedForClass = array_values(array_filter(
                $syncClass->getBody()['data']['assignments'],
                static fn ($a) => (int) $a['class_id'] === $classId
            ));
            $this->assertCount(2, $assignedForClass);

            // 2. Multi-select assign 2 classes to temp teacher t2
            $syncTeacher = $this->makeApp()->handle(new Request(
                'PUT',
                "/api/v1/teachers/{$t2Id}/classes",
                [],
                ['authorization' => "Bearer {$token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['class_ids' => [$classId, $otherClassId]])
            ));
            $this->assertSame(200, $syncTeacher->getStatus());
            $assignedForT2 = array_values(array_filter(
                $syncTeacher->getBody()['data']['assignments'],
                static fn ($a) => (int) $a['teacher_id'] === $t2Id
            ));
            $this->assertCount(2, $assignedForT2);

            // 3. Unassign t1 from temp class by syncing only [t2Id]
            $syncClass2 = $this->makeApp()->handle(new Request(
                'PUT',
                "/api/v1/classes/{$classId}/teachers",
                [],
                ['authorization' => "Bearer {$token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['teacher_ids' => [$t2Id]])
            ));
            $this->assertSame(200, $syncClass2->getStatus());
            $afterRemove = array_values(array_filter(
                $syncClass2->getBody()['data']['assignments'],
                static fn ($a) => (int) $a['class_id'] === $classId
            ));
            $this->assertCount(1, $afterRemove);
            $this->assertSame($t2Id, (int) $afterRemove[0]['teacher_id']);
        } finally {
            // Clean up temp class and temp teacher
            $this->makeApp()->handle(new Request(
                'PUT',
                "/api/v1/teachers/{$t2Id}/classes",
                [],
                ['authorization' => "Bearer {$token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['class_ids' => []])
            ));
            $this->makeApp()->handle(new Request('DELETE', "/api/v1/classes/{$classId}", [], ['authorization' => "Bearer {$token}"]));
            $medoo = $this->makeApp()->container->get(\Medoo\Medoo::class);
            $medoo->delete('users', ['id' => $t2Id]);
        }
    }

    public function testStaticCurriculumOutcomesCatalogAndReadOnlyProtection(): void
    {
        $superToken = $this->tokenFor('superadmin@optikanaliz.test');
        $school1Token = $this->tokenFor('mudur@ornekokul.test');
        $school2Token = $this->tokenFor('mudur@denemefen.test');
        $teacherToken = $this->tokenFor('ogretmen@ornekokul.test');

        // 1. Full catalog accessible to Super Admin (no tenant needed), School Admins, and Teachers
        $superRes = $this->makeApp()->handle(new Request('GET', '/api/v1/outcomes', [], ['authorization' => "Bearer {$superToken}"]));
        $this->assertSame(200, $superRes->getStatus());
        $superBody = $superRes->getBody();
        $this->assertTrue($superBody['meta']['is_static']);
        $this->assertGreaterThanOrEqual(300, count($superBody['data']));

        $examTypeCodes = array_column($superBody['meta']['exam_types'], 'code');
        $this->assertSame(['LGS', 'TYT', 'AYT', 'KPSS'], $examTypeCodes);
        foreach ($superBody['meta']['exam_types'] as $et) {
            $this->assertNotEmpty($et['subjects']);
            $this->assertGreaterThan(0, $et['outcome_count']);
        }

        // 2. Both schools & teacher see identical fixed catalog
        $s1Res = $this->makeApp()->handle(new Request('GET', '/api/v1/outcomes', ['exam_type' => 'LGS'], ['authorization' => "Bearer {$school1Token}"]));
        $s2Res = $this->makeApp()->handle(new Request('GET', '/api/v1/outcomes', ['exam_type' => 'LGS'], ['authorization' => "Bearer {$school2Token}"]));
        $tRes = $this->makeApp()->handle(new Request('GET', '/api/v1/outcomes', ['exam_type' => 'KPSS'], ['authorization' => "Bearer {$teacherToken}"]));
        $this->assertSame(200, $s1Res->getStatus());
        $this->assertSame(count($s1Res->getBody()['data']), count($s2Res->getBody()['data']));
        $this->assertGreaterThanOrEqual(50, count($s1Res->getBody()['data']));
        $this->assertGreaterThanOrEqual(40, count($tRes->getBody()['data']));

        // 3. Filtering by subject_name and search query
        $kpssVat = $this->makeApp()->handle(new Request(
            'GET',
            '/api/v1/outcomes',
            ['exam_type' => 'KPSS', 'subject_name' => 'Vatandaşlık Bilgisi (Genel Kültür)'],
            ['authorization' => "Bearer {$school1Token}"]
        ));
        $this->assertSame(200, $kpssVat->getStatus());
        $this->assertGreaterThanOrEqual(5, count($kpssVat->getBody()['data']));

        $firstId = (int) $s1Res->getBody()['data'][0]['id'];

        // 4. Write & Excel import operations are strictly blocked (403 STATIC_CATALOG_READONLY)
        $postRes = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/outcomes',
            [],
            ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode(['code' => 'CUSTOM.1', 'title' => 'Deneme'])
        ));
        $this->assertSame(403, $postRes->getStatus());
        $this->assertSame('STATIC_CATALOG_READONLY', $postRes->getBody()['error']['code']);

        $putRes = $this->makeApp()->handle(new Request(
            'PUT',
            "/api/v1/outcomes/{$firstId}",
            [],
            ['authorization' => "Bearer {$superToken}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode(['title' => 'Degistir'])
        ));
        $this->assertSame(403, $putRes->getStatus());

        $delRes = $this->makeApp()->handle(new Request(
            'DELETE',
            "/api/v1/outcomes/{$firstId}",
            [],
            ['authorization' => "Bearer {$superToken}"]
        ));
        $this->assertSame(403, $delRes->getStatus());

        $tplRes = $this->makeApp()->handle(new Request(
            'GET',
            '/api/v1/import/template',
            ['type' => 'outcomes'],
            ['authorization' => "Bearer {$school1Token}"]
        ));
        $this->assertSame(403, $tplRes->getStatus());
        $this->assertSame('STATIC_CATALOG_READONLY', $tplRes->getBody()['error']['code']);
    }
}
