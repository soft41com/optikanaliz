<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\RequestContext;
use Medoo\Medoo;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Generates multi-sheet Excel analysis workbooks (Raw Results, Question Analysis, Class & Quality Comparison).
 */
final class ExcelService
{
    public function __construct(
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly AnalysisService $analysis
    ) {
    }

    public function generateExamExcel(int $examId): string
    {
        $classData = $this->analysis->classAndQualityAnalysis($examId, false);
        $qData = $this->analysis->questionAnalysis($examId);

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('OptikAnaliz')
            ->setTitle((string) ($classData['exam_name'] ?? 'Sinav Analizi'));

        // Sheet 1: Ham Sonuclar
        $s1 = $spreadsheet->getActiveSheet();
        $s1->setTitle('Ham Sonuclar');
        $s1Headers = ['Sira', 'Ogrenci No', 'Ad Soyad', 'Sube', 'Dogru', 'Yanlis', 'Bos', 'Net', 'Puan', 'Yuzdelik'];
        $s1->fromArray($s1Headers, null, 'A1');
        $this->styleHeaderRow($s1, 'A1:J1');

        $rowNum = 2;
        foreach ($classData['ranking'] as $r) {
            $s1->fromArray([
                $r['rank_school'],
                $r['student_no'],
                $r['full_name'],
                $r['class_label'],
                $r['correct'],
                $r['wrong'],
                $r['blank'],
                $r['net'],
                $r['score'],
                $r['percentile'],
            ], null, 'A' . $rowNum);
            $rowNum++;
        }

        // Sheet 2: Soru Analizi
        $s2 = $spreadsheet->createSheet();
        $s2->setTitle('Soru Analizi');
        $s2Headers = [
            'Ders', 'Ders Soru No', 'Genel No', 'Kazanim', 'Dogru Sik', 'Dogru %', 'Gucluk (p)', 'Seviye',
            'Ayirt Edicilik (D)', 'Point-Biserial', 'A', 'B', 'C', 'D', 'E', 'Bos', 'Coklu', 'Uyarilar',
        ];
        $s2->fromArray($s2Headers, null, 'A1');
        $this->styleHeaderRow($s2, 'A1:R1');

        $r2 = 2;
        foreach ($qData['questions'] as $q) {
            $dist = $q['distribution'];
            $s2->fromArray([
                $q['subject_name'],
                $q['section_q_no'] ?? $q['base_q_no'],
                $q['base_q_no'],
                $q['outcome_code'] ?? '',
                $q['correct_option'] ?? '',
                $q['correct_pct'],
                $q['difficulty_p'],
                $q['difficulty_label'],
                $q['discrimination_d'],
                $q['point_biserial'],
                $dist['A']['count'] ?? 0,
                $dist['B']['count'] ?? 0,
                $dist['C']['count'] ?? 0,
                $dist['D']['count'] ?? 0,
                $dist['E']['count'] ?? 0,
                $dist['BLANK']['count'] ?? 0,
                $dist['MULTI']['count'] ?? 0,
                implode(' | ', $q['warnings']),
            ], null, 'A' . $r2);
            $r2++;
        }

        // Sheet 3: Sube Karsilastirma & Kalite
        $s3 = $spreadsheet->createSheet();
        $s3->setTitle('Sube Karsilastirma');
        $s3->fromArray(['Sube', 'Ogrenci Sayisi', 'Ortalama Puan', 'Ortalama Net', 'En Yuksek', 'En Dusuk'], null, 'A1');
        $this->styleHeaderRow($s3, 'A1:F1');

        $r3 = 2;
        foreach ($classData['classes'] as $c) {
            $s3->fromArray([
                $c['class_label'],
                $c['student_count'],
                $c['avg_score'],
                $c['avg_net'],
                $c['max_score'],
                $c['min_score'],
            ], null, 'A' . $r3);
            $r3++;
        }

        if (!empty($classData['quality'])) {
            $qRow = $r3 + 2;
            $s3->fromArray(['Sinav Kalite Metrigi', 'Deger'], null, 'A' . $qRow);
            $this->styleHeaderRow($s3, "A{$qRow}:B{$qRow}");
            $qual = $classData['quality'];
            $s3->fromArray([
                ['KR-20 / Cronbach Alpha', $qual['kr20']],
                ['Guvenilirlik Duzeyi', $qual['reliability_label']],
                ['Ortalama Gucluk (p)', $qual['avg_difficulty_p']],
                ['Ortalama Ayirt Edicilik (D)', $qual['avg_discrimination_d']],
                ['Olcme Hatasi (SEM)', $qual['sem']],
            ], null, 'A' . ($qRow + 1));
        }

        $spreadsheet->setActiveSheetIndex(0);
        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        return (string) ob_get_clean();
    }

    private function styleHeaderRow($sheet, string $range): void
    {
        $sheet->getStyle($range)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1D4ED8');
    }
}
