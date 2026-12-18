<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Core\Request;
use PHPUnit\Framework\TestCase;

final class TemplatePermissionsTest extends TestCase
{
    private function makeApp(): Application
    {
        return new Application(require dirname(__DIR__) . '/config/app.php');
    }

    private function tokenForPhone(string $phone): string
    {
        $res = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/auth/login',
            [],
            ['content-type' => 'application/json'],
            [],
            [],
            json_encode(['phone' => $phone, 'password' => 'Demo1234!'])
        ));
        $this->assertSame(200, $res->getStatus());
        return $res->getBody()['data']['access_token'];
    }

    private function sampleDefinition(): array
    {
        return [
            'page' => ['width' => 210, 'height' => 297],
            'fields' => [
                ['type' => 'answers', 'from' => 1, 'to' => 20, 'options' => ['A', 'B', 'C', 'D'], 'blocks' => []],
            ],
        ];
    }

    public function testSchoolPrivateTemplatesIsolatedAndSuperAdminTemplatesGlobalReadOnlyForSchools(): void
    {
        $superToken = $this->tokenForPhone('05000000001');
        $school1Token = $this->tokenForPhone('05000000002');
        $school2Token = $this->tokenForPhone('05000000006');

        $school1TplId = null;
        $superTplId = null;

        try {
            // 1. School 1 creates a private custom template
            $c1 = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/templates',
                [],
                ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'name' => 'Okul 1 Ozel Sablon',
                    'code' => 's1-ozel-' . random_int(100, 999),
                    'definition' => $this->sampleDefinition(),
                ])
            ));
            $this->assertSame(201, $c1->getStatus());
            $s1Data = $c1->getBody()['data'];
            $school1TplId = (int) $s1Data['id'];
            $this->assertSame(0, (int) $s1Data['is_system']);
            $this->assertSame(1, (int) $s1Data['school_id']);
            $this->assertTrue($s1Data['can_delete']);

            // 2. School 2 CANNOT see, read, or delete School 1's private template
            $list2 = $this->makeApp()->handle(new Request('GET', '/api/v1/templates', [], ['authorization' => "Bearer {$school2Token}"]));
            $this->assertSame(200, $list2->getStatus());
            $ids2 = array_map('intval', array_column($list2->getBody()['data'], 'id'));
            $this->assertNotContains($school1TplId, $ids2);

            $show2 = $this->makeApp()->handle(new Request('GET', "/api/v1/templates/{$school1TplId}", [], ['authorization' => "Bearer {$school2Token}"]));
            $this->assertSame(404, $show2->getStatus());

            $del2 = $this->makeApp()->handle(new Request('DELETE', "/api/v1/templates/{$school1TplId}", [], ['authorization' => "Bearer {$school2Token}"]));
            $this->assertSame(404, $del2->getStatus());

            // 3. Super Admin creates a global system template
            $cSuper = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/templates',
                [],
                ['authorization' => "Bearer {$superToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'name' => 'Super Admin Genel Sablon',
                    'code' => 'sys-genel-' . random_int(100, 999),
                    'definition' => $this->sampleDefinition(),
                ])
            ));
            $this->assertSame(201, $cSuper->getStatus());
            $supData = $cSuper->getBody()['data'];
            $superTplId = (int) $supData['id'];
            $this->assertSame(1, (int) $supData['is_system']);
            $this->assertNull($supData['school_id']);
            $this->assertTrue($supData['can_delete']);

            // 4. BOTH School 1 and School 2 can SEE Super Admin's template, with can_delete = false
            foreach ([$school1Token, $school2Token] as $tok) {
                $l = $this->makeApp()->handle(new Request('GET', '/api/v1/templates', [], ['authorization' => "Bearer {$tok}"]));
                $this->assertSame(200, $l->getStatus());
                $found = array_values(array_filter($l->getBody()['data'], static fn ($t) => (int) $t['id'] === $superTplId));
                $this->assertCount(1, $found);
                $this->assertFalse($found[0]['can_delete']);

                // Attempting to delete Super Admin's template MUST be forbidden (403)
                $delAttempt = $this->makeApp()->handle(new Request('DELETE', "/api/v1/templates/{$superTplId}", [], ['authorization' => "Bearer {$tok}"]));
                $this->assertSame(403, $delAttempt->getStatus());
            }

            // 5. School 1 CAN delete its own private template
            $del1Own = $this->makeApp()->handle(new Request('DELETE', "/api/v1/templates/{$school1TplId}", [], ['authorization' => "Bearer {$school1Token}"]));
            $this->assertSame(200, $del1Own->getStatus());
            $school1TplId = null;

            // 6. Super Admin CAN delete its global system template
            $delSup = $this->makeApp()->handle(new Request('DELETE', "/api/v1/templates/{$superTplId}", [], ['authorization' => "Bearer {$superToken}"]));
            $this->assertSame(200, $delSup->getStatus());
            $superTplId = null;
        } finally {
            if ($school1TplId !== null) {
                $this->makeApp()->handle(new Request('DELETE', "/api/v1/templates/{$school1TplId}", [], ['authorization' => "Bearer {$superToken}"]));
            }
            if ($superTplId !== null) {
                $this->makeApp()->handle(new Request('DELETE', "/api/v1/templates/{$superTplId}", [], ['authorization' => "Bearer {$superToken}"]));
            }
        }
    }

    public function testKpssSystemTemplateExistsAndGeneratesPrintablePdf(): void
    {
        $schoolToken = $this->tokenForPhone('05000000002');
        $listRes = $this->makeApp()->handle(new Request('GET', '/api/v1/templates', [], ['authorization' => "Bearer {$schoolToken}"]));
        $this->assertSame(200, $listRes->getStatus());

        $kpssList = array_values(array_filter(
            $listRes->getBody()['data'],
            static fn ($t) => ($t['code'] ?? '') === 'kpss-120q-v1'
        ));
        $this->assertCount(1, $kpssList);
        $kpss = $kpssList[0];
        $this->assertSame(1, (int) $kpss['is_system']);
        $this->assertSame('KPSS', $kpss['definition']['examType'] ?? null);
        $this->assertSame(120, (int) ($kpss['definition']['questionCount'] ?? 0));

        $ansField = array_values(array_filter(
            $kpss['definition']['fields'] ?? [],
            static fn ($f) => ($f['type'] ?? '') === 'answers'
        ))[0] ?? null;
        $this->assertNotNull($ansField);
        $this->assertCount(6, $ansField['blocks'] ?? []);

        $pdfRes = $this->makeApp()->handle(new Request(
            'GET',
            '/api/v1/templates/' . (int) $kpss['id'] . '/pdf',
            ['exam_name' => 'KPSS Genel Yetenek - Genel Kultur Denemesi'],
            ['authorization' => "Bearer {$schoolToken}"]
        ));
        $this->assertSame(200, $pdfRes->getStatus());
        $pdf = (string) $pdfRes->getBody();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(5000, strlen($pdf));
    }

    public function testStandard100QuestionFourOptionTemplateExistsAndGeneratesPdf(): void
    {
        $schoolToken = $this->tokenForPhone('05000000002');
        $listRes = $this->makeApp()->handle(new Request('GET', '/api/v1/templates', [], ['authorization' => "Bearer {$schoolToken}"]));
        $this->assertSame(200, $listRes->getStatus());

        $found = array_values(array_filter(
            $listRes->getBody()['data'],
            static fn ($t) => ($t['code'] ?? '') === 'std-100q-4opt-v1'
        ));
        $this->assertCount(1, $found);
        $tpl = $found[0];
        $this->assertSame(1, (int) $tpl['is_system']);
        $this->assertSame(100, (int) ($tpl['definition']['questionCount'] ?? 0));

        $ansField = array_values(array_filter(
            $tpl['definition']['fields'] ?? [],
            static fn ($f) => ($f['type'] ?? '') === 'answers'
        ))[0] ?? null;
        $this->assertNotNull($ansField);
        $this->assertSame(['A', 'B', 'C', 'D'], $ansField['options'] ?? []);
        $this->assertCount(4, $ansField['blocks'] ?? []);

        $pdfRes = $this->makeApp()->handle(new Request(
            'GET',
            '/api/v1/templates/' . (int) $tpl['id'] . '/pdf',
            ['exam_name' => 'Standart 100 Soru (4 Sikli) Deneme'],
            ['authorization' => "Bearer {$schoolToken}"]
        ));
        $this->assertSame(200, $pdfRes->getStatus());
        $pdf = (string) $pdfRes->getBody();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(5000, strlen($pdf));
    }
}
