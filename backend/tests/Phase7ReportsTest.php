<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Core\Request;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

final class Phase7ReportsTest extends TestCase
{
    private function makeApp(): Application
    {
        return new Application(require dirname(__DIR__) . '/config/app.php');
    }

    private function tokenFor(string $email): string
    {
        $res = $this->makeApp()->handle(new Request(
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

    public function testSinglePdfBulkZipClassListPdfAndMultiSheetExcel(): void
    {
        $adminToken = $this->tokenFor('mudur@ornekokul.test');
        $studentToken = $this->tokenFor('ogrenci@ornekokul.test');

        $students = $this->makeApp()->handle(new Request('GET', '/api/v1/students', [], ['authorization' => "Bearer {$adminToken}"]))->getBody()['data'];
        $denizId = null;
        foreach ($students as $st) {
            if ($st['student_no'] === '20260001') $denizId = (int) $st['id'];
        }
        $this->assertNotNull($denizId);

        // Create exam + key + 2 results
        $examId = (int) $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/exams',
            [],
            ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode([
                'name' => 'Faz 7 Rapor Test Sinavi',
                'exam_type' => 'deneme',
                'exam_date' => '2026-12-10',
                'question_count' => 4,
                'booklets' => ['A'],
            ])
        ))->getBody()['data']['id'];

        try {
            $this->makeApp()->handle(new Request(
                'PUT',
                "/api/v1/exams/{$examId}/answer-key",
                [],
                ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['booklet' => 'A', 'bulk_string' => 'ABCD'])
            ));

            $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/exams/{$examId}/results/bulk",
                [],
                ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'results' => [
                        [
                            'pageIndex' => 0,
                            'studentNo' => ['value' => '20260001', 'confidence' => 0.99],
                            'booklet' => ['value' => 'A', 'confidence' => 0.99],
                            'quality' => ['blur' => 0.95, 'alignment' => 'ok'],
                            'answers' => [
                                ['q' => 1, 'marked' => 'A', 'state' => 'MARKED', 'confidence' => 0.99],
                                ['q' => 2, 'marked' => 'B', 'state' => 'MARKED', 'confidence' => 0.99],
                                ['q' => 3, 'marked' => 'C', 'state' => 'MARKED', 'confidence' => 0.99],
                                ['q' => 4, 'marked' => 'A', 'state' => 'MARKED', 'confidence' => 0.99],
                            ],
                        ],
                        [
                            'pageIndex' => 1,
                            'studentNo' => ['value' => '20260002', 'confidence' => 0.99],
                            'booklet' => ['value' => 'A', 'confidence' => 0.99],
                            'quality' => ['blur' => 0.95, 'alignment' => 'ok'],
                            'answers' => [
                                ['q' => 1, 'marked' => 'A', 'state' => 'MARKED', 'confidence' => 0.99],
                                ['q' => 2, 'marked' => 'C', 'state' => 'MARKED', 'confidence' => 0.99],
                                ['q' => 3, 'marked' => null, 'state' => 'BLANK', 'confidence' => 0.99],
                                ['q' => 4, 'marked' => 'D', 'state' => 'MARKED', 'confidence' => 0.99],
                            ],
                        ],
                    ],
                ])
            ));

            // 1. Single QR-coded Student PDF (also allowed for student downloading own report)
            $singlePdfRes = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/export/pdf",
                ['student_id' => (string) $denizId],
                ['authorization' => "Bearer {$studentToken}"]
            ));
            $this->assertSame(200, $singlePdfRes->getStatus());
            $this->assertStringStartsWith('%PDF', (string) $singlePdfRes->getBody());

            // Student CANNOT download bulk ZIP (403)
            $studentZipBlocked = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/export/pdf",
                [],
                ['authorization' => "Bearer {$studentToken}"]
            ));
            $this->assertSame(403, $studentZipBlocked->getStatus());

            // 2. Class list PDF
            $classListRes = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/export/pdf",
                ['mode' => 'class_list'],
                ['authorization' => "Bearer {$adminToken}"]
            ));
            $this->assertSame(200, $classListRes->getStatus());
            $this->assertStringStartsWith('%PDF', (string) $classListRes->getBody());

            // 3. Bulk ZIP containing 2 valid PDFs
            $zipRes = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/export/pdf",
                [],
                ['authorization' => "Bearer {$adminToken}"]
            ));
            $this->assertSame(200, $zipRes->getStatus());
            $tmpZip = sys_get_temp_dir() . '/oa_verify_' . uniqid() . '.zip';
            file_put_contents($tmpZip, (string) $zipRes->getBody());
            try {
                $zip = new \ZipArchive();
                $this->assertTrue($zip->open($tmpZip) === true);
                $this->assertSame(2, $zip->numFiles);
                $firstPdf = $zip->getFromIndex(0);
                $this->assertStringStartsWith('%PDF', (string) $firstPdf);
                $zip->close();
            } finally {
                @unlink($tmpZip);
            }

            // 4. Multi-sheet Excel workbook verification
            $xlsRes = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/export/excel",
                [],
                ['authorization' => "Bearer {$adminToken}"]
            ));
            $this->assertSame(200, $xlsRes->getStatus());
            $tmpXls = sys_get_temp_dir() . '/oa_verify_' . uniqid() . '.xlsx';
            file_put_contents($tmpXls, (string) $xlsRes->getBody());
            try {
                $wb = IOFactory::load($tmpXls);
                $this->assertSame(['Ham Sonuclar', 'Soru Analizi', 'Sube Karsilastirma'], $wb->getSheetNames());
                $this->assertSame(3, $wb->getSheetByName('Ham Sonuclar')->getHighestRow()); // header + 2 students
                $this->assertSame(5, $wb->getSheetByName('Soru Analizi')->getHighestRow()); // header + 4 questions
            } finally {
                @unlink($tmpXls);
            }
        } finally {
            $this->makeApp()->handle(new Request('DELETE', "/api/v1/exams/{$examId}", [], ['authorization' => "Bearer {$adminToken}"]));
        }
    }
}
