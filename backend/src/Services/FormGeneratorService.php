<?php

declare(strict_types=1);

namespace App\Services;

use Mpdf\Mpdf;

/**
 * Generates print-ready, millimeter-accurate optical form PDFs directly using native mPDF
 * geometric primitives (Rect, RoundedRect, Circle, SetXY, Cell) so every question number,
 * bubble circle, and option letter is centered with sub-millimeter precision and zero SVG drift.
 */
final class FormGeneratorService
{
    public function generatePdf(
        array $template,
        string $schoolName = 'OptikAnaliz',
        string $examTitle = 'Standart Optik Cevap Formu'
    ): string {
        $mpdf = $this->createMpdf($template, $examTitle);
        $this->renderPage($mpdf, $template, $schoolName, $examTitle, null, '', false);
        return (string) $mpdf->Output('', 'S');
    }

    /**
     * Generates a multi-page print-ready PDF containing one personalized optical form page per student.
     * Each page pre-fills the student's Name/Surname, Class/Section, Student No, Exam Date, and
     * optionally pre-bubbles the student number optical grid so OMR scanning reads 100% accurately.
     *
     * @param array<int, array{student_no: string, name: string, surname: string, class_label: string}> $students
     */
    public function generatePersonalizedBatchPdf(
        array $template,
        string $schoolName,
        string $examTitle,
        string $examDate,
        array $students,
        bool $preBubbleStudentNo = true
    ): string {
        $mpdf = $this->createMpdf($template, $examTitle . ' - Kişiye Özel Optik Formlar');
        foreach ($students as $student) {
            $this->renderPage($mpdf, $template, $schoolName, $examTitle, $student, $examDate, $preBubbleStudentNo);
        }
        return (string) $mpdf->Output('', 'S');
    }

    private function createMpdf(array $template, string $docTitle): Mpdf
    {
        $def = $template['definition'] ?? [];
        $pageW = (float) ($def['page']['width'] ?? 210);
        $pageH = (float) ($def['page']['height'] ?? 297);

        $tempDir = dirname(__DIR__, 2) . '/storage/cache/mpdf';
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => [$pageW, $pageH],
            'margin_left' => 0,
            'margin_right' => 0,
            'margin_top' => 0,
            'margin_bottom' => 0,
            'tempDir' => $tempDir,
        ]);

        $mpdf->SetTitle($docTitle);
        $mpdf->SetCreator('OptikAnaliz');
        $mpdf->SetAutoPageBreak(false, 0);
        return $mpdf;
    }

    private function renderPage(
        Mpdf $mpdf,
        array $template,
        string $schoolName,
        string $examTitle,
        ?array $student,
        string $examDate,
        bool $preBubbleStudentNo
    ): void {
        $def = $template['definition'] ?? [];
        $pageW = (float) ($def['page']['width'] ?? 210);
        $pageH = (float) ($def['page']['height'] ?? 297);
        $anchors = $def['anchors'] ?? [];
        $fields = $def['fields'] ?? [];
        $code = (string) ($template['code'] ?? ($def['id'] ?? 'std-100q-v1'));

        $mpdf->AddPage();

        // White page background
        $mpdf->SetFillColor(255, 255, 255);
        $mpdf->Rect(0, 0, $pageW, $pageH, 'F');

        // 1. Corner fiducial black alignment squares (exact template anchor centers)
        $mpdf->SetFillColor(0, 0, 0);
        foreach ($anchors as $anchor) {
            $ax = (float) ($anchor['x'] ?? 10);
            $ay = (float) ($anchor['y'] ?? 10);
            $size = (float) ($anchor['size'] ?? 8);
            $mpdf->Rect($ax - ($size / 2), $ay - ($size / 2), $size, $size, 'F');
        }

        // 2. Left-edge timing marks (used for automatic 0/90/180/270 orientation detection)
        for ($ty = 26.0; $ty <= $pageH - 22.0; $ty += 6.8) {
            $mpdf->Rect(6.0, $ty, 3.5, 1.6, 'F');
        }

        // 3. Top Header Banner (aligned cleanly between TL/TR anchors: x=16..194, y=10..23)
        $mpdf->SetFillColor(248, 250, 252);
        $mpdf->SetDrawColor(30, 41, 59);
        $mpdf->SetLineWidth(0.35);
        $mpdf->RoundedRect(16.0, 10.0, 178.0, 13.5, 1.5, 'DF');

        // Left accent strip inside header
        $mpdf->SetFillColor(30, 58, 138);
        $mpdf->Rect(16.0, 10.0, 2.5, 13.5, 'F');

        $mpdf->SetFont('dejavusans', 'B', 11);
        $mpdf->SetTextColor(15, 23, 42);
        $mpdf->SetXY(21.0, 11.2);
        $mpdf->Cell(115.0, 5.5, $schoolName, 0, 0, 'L');

        $mpdf->SetFont('dejavusans', '', 8.5);
        $mpdf->SetTextColor(51, 65, 85);
        $mpdf->SetXY(21.0, 17.0);
        $mpdf->Cell(115.0, 5.0, $examTitle, 0, 0, 'L');

        $mpdf->SetFont('dejavusans', 'B', 7.5);
        $mpdf->SetTextColor(30, 58, 138);
        $mpdf->SetXY(136.0, 11.6);
        $mpdf->Cell(55.5, 4.8, 'Şablon: ' . strtoupper($code), 0, 0, 'R');

        $mpdf->SetFont('dejavusans', '', 6.5);
        $mpdf->SetTextColor(100, 116, 139);
        $mpdf->SetXY(136.0, 17.0);
        $mpdf->Cell(55.5, 4.8, 'Yumuşak kurşun kalemle taşırmadan doldurunuz.', 0, 0, 'R');

        $preFillNo = ($student !== null && $preBubbleStudentNo) ? (string) ($student['student_no'] ?? '') : null;

        // 4. Render structured fields (student_no, booklet, answers)
        foreach ($fields as $field) {
            $type = $field['type'] ?? '';
            if ($type === 'student_no') {
                $this->renderStudentNoField($mpdf, $field, $preFillNo);
            } elseif ($type === 'booklet') {
                $this->renderBookletField($mpdf, $field);
            } elseif ($type === 'answers') {
                $this->renderAnswersField($mpdf, $field);
            }
        }

        // 5. Right-side Student Info & Instructions Card (aligned with student_no bottom)
        $this->renderStudentInfoBox($mpdf, $student, $examDate);

        // Footer micro-note
        $mpdf->SetFont('dejavusans', '', 6.5);
        $mpdf->SetTextColor(100, 116, 139);
        $mpdf->SetXY(16.0, 284.5);
        $mpdf->Cell(178.0, 4.5, 'OptikAnaliz Standart Formu · Katlamayınız, köşedeki siyah hizalama karelerini karalamayınız.', 0, 0, 'C');
    }

    private function renderStudentNoField(Mpdf $mpdf, array $field, ?string $preFillStudentNo = null): void
    {
        $ox = (float) ($field['origin']['x'] ?? 20);
        $oy = (float) ($field['origin']['y'] ?? 36);
        $digits = (int) ($field['digits'] ?? 8);
        $r = (float) ($field['bubbleRadius'] ?? 2.0);
        $gx = (float) ($field['bubbleGap']['x'] ?? 6.2);
        $gy = (float) ($field['bubbleGap']['y'] ?? 5.4);

        $boxX = $ox - 4.0;
        $boxY = 26.5;
        $boxW = (($digits - 1) * $gx) + 8.0;
        $bottomY = $oy + (9 * $gy) + $r + 2.6;
        $boxH = $bottomY - $boxY;

        // Outer box
        $mpdf->SetDrawColor(51, 65, 85);
        $mpdf->SetLineWidth(0.32);
        $mpdf->SetFillColor(255, 255, 255);
        $mpdf->RoundedRect($boxX, $boxY, $boxW, $boxH, 1.2, 'DF');

        // Title ribbon
        $mpdf->SetFillColor(30, 41, 59);
        $mpdf->Rect($boxX, $boxY, $boxW, 5.2, 'F');
        $mpdf->SetFont('dejavusans', 'B', 7.2);
        $mpdf->SetTextColor(255, 255, 255);
        $mpdf->SetXY($boxX, $boxY);
        $mpdf->Cell($boxW, 5.2, 'ÖĞRENCİ NUMARASI', 0, 0, 'C');

        // Right-align numeric digits across the available columns (e.g. "1232" -> columns 4..7)
        $digitSlots = array_fill(0, $digits, null);
        if ($preFillStudentNo !== null && $preFillStudentNo !== '') {
            $cleanDigits = preg_replace('/\D+/', '', $preFillStudentNo) ?? '';
            if (strlen($cleanDigits) > $digits) {
                $cleanDigits = substr($cleanDigits, -$digits);
            }
            $len = strlen($cleanDigits);
            $offset = $digits - $len;
            for ($i = 0; $i < $len; $i++) {
                $digitSlots[$offset + $i] = (int) $cleanDigits[$i];
            }
        }

        // Subtle column guide dividers & bubble grid (0-9 per column)
        $mpdf->SetFont('dejavusans', 'B', 5.8);
        for ($c = 0; $c < $digits; $c++) {
            $cx = $ox + ($c * $gx);

            // Light zebra column band for readability
            if ($c % 2 === 1) {
                $mpdf->SetFillColor(248, 250, 252);
                $mpdf->Rect($cx - ($gx / 2), $oy - $r - 0.8, $gx, (9 * $gy) + ($r * 2) + 1.6, 'F');
            }

            $markedDigit = $digitSlots[$c];
            for ($d = 0; $d <= 9; $d++) {
                $cy = $oy + ($d * $gy);
                if ($markedDigit !== null && $markedDigit === $d) {
                    $this->drawFilledBubble($mpdf, $cx, $cy, $r);
                } else {
                    $this->drawLabeledBubble($mpdf, $cx, $cy, $r, (string) $d, 5.8);
                }
            }
        }
    }

    private function renderBookletField(Mpdf $mpdf, array $field): void
    {
        $ox = (float) ($field['origin']['x'] ?? 84);
        $oy = (float) ($field['origin']['y'] ?? 42);
        $options = $field['options'] ?? ['A', 'B', 'C', 'D'];
        $r = (float) ($field['bubbleRadius'] ?? 2.2);
        $gx = (float) ($field['bubbleGap']['x'] ?? 7.5);

        $boxX = 76.0;
        $boxY = 26.5;
        $boxW = max(44.0, ($ox - $boxX) + ((count($options) - 1) * $gx) + 8.0);
        $boxH = 21.5;

        $mpdf->SetDrawColor(51, 65, 85);
        $mpdf->SetLineWidth(0.32);
        $mpdf->SetFillColor(255, 255, 255);
        $mpdf->RoundedRect($boxX, $boxY, $boxW, $boxH, 1.2, 'DF');

        $mpdf->SetFillColor(30, 41, 59);
        $mpdf->Rect($boxX, $boxY, $boxW, 5.2, 'F');
        $mpdf->SetFont('dejavusans', 'B', 7.2);
        $mpdf->SetTextColor(255, 255, 255);
        $mpdf->SetXY($boxX, $boxY);
        $mpdf->Cell($boxW, 5.2, 'KİTAPÇIK TÜRÜ', 0, 0, 'C');

        foreach ($options as $idx => $opt) {
            $cx = $ox + ($idx * $gx);
            $this->drawLabeledBubble($mpdf, $cx, $oy, $r, (string) $opt, 6.8);
        }

        // Right-top marking instruction mini card next to Booklet box
        $instX = $boxX + $boxW + 3.0;
        $instW = 194.0 - $instX;
        if ($instW >= 35.0) {
            $mpdf->SetDrawColor(148, 163, 184);
            $mpdf->SetFillColor(248, 250, 252);
            $mpdf->RoundedRect($instX, $boxY, $instW, $boxH, 1.2, 'DF');

            $mpdf->SetFont('dejavusans', 'B', 6.8);
            $mpdf->SetTextColor(30, 41, 59);
            $mpdf->SetXY($instX + 2.5, $boxY + 1.8);
            $mpdf->Cell($instW - 5, 4.0, 'İŞARETLEME ÖRNEĞİ', 0, 0, 'L');

            // Correct solid filled sample bubble
            $mpdf->SetFillColor(15, 23, 42);
            $mpdf->SetDrawColor(15, 23, 42);
            $mpdf->Circle($instX + 7.5, $boxY + 10.5, 2.0, 'DF');
            $mpdf->SetFont('dejavusans', '', 6.5);
            $mpdf->SetTextColor(21, 128, 61);
            $mpdf->SetXY($instX + 11.0, $boxY + 8.5);
            $mpdf->Cell($instW - 13, 4.0, 'Doğru: Tamamen doldurun', 0, 0, 'L');

            // Wrong cross sample
            $mpdf->SetFillColor(255, 255, 255);
            $mpdf->SetDrawColor(185, 28, 28);
            $mpdf->Circle($instX + 7.5, $boxY + 16.5, 2.0, 'DF');
            $mpdf->SetFont('dejavusans', 'B', 6.5);
            $mpdf->SetTextColor(185, 28, 28);
            $mpdf->SetXY($instX + 5.5, $boxY + 14.5);
            $mpdf->Cell(4.0, 4.0, '×', 0, 0, 'C');
            $mpdf->SetFont('dejavusans', '', 6.5);
            $mpdf->SetXY($instX + 11.0, $boxY + 14.5);
            $mpdf->Cell($instW - 13, 4.0, 'Yanlış: Çarpı / yarım / taşma', 0, 0, 'L');
        }
    }

    private function renderStudentInfoBox(Mpdf $mpdf, ?array $student = null, string $examDate = ''): void
    {
        $x = 76.0;
        $y = 51.0;
        $w = 118.0;
        $h = 38.0;

        $mpdf->SetDrawColor(51, 65, 85);
        $mpdf->SetLineWidth(0.32);
        $mpdf->SetFillColor(255, 255, 255);
        $mpdf->RoundedRect($x, $y, $w, $h, 1.2, 'DF');

        $mpdf->SetFillColor(30, 41, 59);
        $mpdf->Rect($x, $y, $w, 5.2, 'F');
        $mpdf->SetFont('dejavusans', 'B', 7.2);
        $mpdf->SetTextColor(255, 255, 255);
        $mpdf->SetXY($x + 3.0, $y);
        $mpdf->Cell($w - 6.0, 5.2, $student ? 'ÖĞRENCİ BİLGİLERİ (KİŞİYE ÖZEL)' : 'ÖĞRENCİ BİLGİLERİ', 0, 0, 'L');

        $mpdf->SetDrawColor(148, 163, 184);
        $mpdf->SetLineWidth(0.22);

        $fullName = $student ? trim(((string) ($student['name'] ?? '')) . ' ' . ((string) ($student['surname'] ?? ''))) : '';
        $classLabel = $student ? (string) ($student['class_label'] ?? '') : '';
        $studentNo = $student ? (string) ($student['student_no'] ?? '') : '';
        $formattedDate = '';
        if ($examDate !== '') {
            $ts = strtotime($examDate);
            $formattedDate = $ts ? date('d.m.Y', $ts) : $examDate;
        }

        $lines = [
            ['label' => 'Adı Soyadı :', 'y' => $y + 8.5, 'val' => $fullName, 'rightLabel' => '', 'rightVal' => ''],
            ['label' => 'Sınıf / Şube :', 'y' => $y + 16.5, 'val' => $classLabel, 'rightLabel' => $student ? 'Öğrenci No :' : '', 'rightVal' => $studentNo],
            ['label' => 'Tarih / İmza :', 'y' => $y + 24.5, 'val' => $formattedDate, 'rightLabel' => '', 'rightVal' => ''],
        ];

        foreach ($lines as $ln) {
            $mpdf->SetFont('dejavusans', 'B', 7.5);
            $mpdf->SetTextColor(30, 41, 59);
            $mpdf->SetXY($x + 3.0, $ln['y']);
            $mpdf->Cell(24.0, 5.0, $ln['label'], 0, 0, 'L');
            $mpdf->Line($x + 28.0, $ln['y'] + 4.3, $x + $w - 4.0, $ln['y'] + 4.3);

            if ($ln['val'] !== '') {
                $mpdf->SetFont('dejavusans', 'B', 8.5);
                $mpdf->SetTextColor(15, 23, 42);
                $mpdf->SetXY($x + 28.5, $ln['y'] - 0.3);
                $mpdf->Cell($ln['rightLabel'] !== '' ? 35.0 : ($w - 33.0), 4.6, $ln['val'], 0, 0, 'L');
            }

            if ($ln['rightLabel'] !== '') {
                $mpdf->SetFont('dejavusans', 'B', 7.5);
                $mpdf->SetTextColor(30, 41, 59);
                $mpdf->SetXY($x + 64.0, $ln['y']);
                $mpdf->Cell(20.0, 5.0, $ln['rightLabel'], 0, 0, 'L');

                $mpdf->SetFont('dejavusans', 'B', 8.5);
                $mpdf->SetTextColor(30, 58, 138);
                $mpdf->SetXY($x + 84.5, $ln['y'] - 0.3);
                $mpdf->Cell(29.0, 4.6, $ln['rightVal'], 0, 0, 'L');
            }
        }
    }

    private function renderAnswersField(Mpdf $mpdf, array $field): void
    {
        $options = $field['options'] ?? ['A', 'B', 'C', 'D', 'E'];
        $defaultR = (float) ($field['bubbleRadius'] ?? 2.0);
        $defaultGx = (float) ($field['bubbleGap']['x'] ?? 5.8);
        $defaultGy = (float) ($field['bubbleGap']['y'] ?? 6.8);
        $blocks = $field['blocks'] ?? [];

        foreach ($blocks as $block) {
            $from = (int) ($block['from'] ?? 1);
            $to = (int) ($block['to'] ?? 25);
            $ox = (float) ($block['origin']['x'] ?? 22);
            $oy = (float) ($block['origin']['y'] ?? 105);
            $r = (float) ($block['radius'] ?? $defaultR);
            $gx = (float) ($block['gapX'] ?? $defaultGx);
            $gy = (float) ($block['gapY'] ?? $defaultGy);
            $title = isset($block['title']) ? trim((string) $block['title']) : '';

            $rows = ($to - $from) + 1;
            $optSpan = (count($options) - 1) * $gx;

            // Left area for 3-digit question numbers (e.g. 160) with generous margin
            $numAreaW = 8.0;
            $boxX = $ox - $r - $numAreaW - 1.2;
            $boxRight = $ox + $optSpan + $r + 2.2;
            $boxW = $boxRight - $boxX;

            $colHeaderH = 3.8;
            $titleH = $title !== '' ? 4.8 : 0.0;
            $topOfBubbles = $oy - ($gy / 2);
            $boxY = $topOfBubbles - $colHeaderH - $titleH;
            $boxH = ($rows * $gy) + $colHeaderH + $titleH + 1.4;

            // Outer border
            $mpdf->SetDrawColor(51, 65, 85);
            $mpdf->SetLineWidth(0.32);
            $mpdf->SetFillColor(255, 255, 255);
            $mpdf->RoundedRect($boxX, $boxY, $boxW, $boxH, 1.2, 'DF');

            // Title ribbon
            if ($title !== '') {
                $mpdf->SetFillColor(30, 41, 59);
                $mpdf->Rect($boxX, $boxY, $boxW, $titleH, 'F');
                $mpdf->SetFont('dejavusans', 'B', 6.4);
                $mpdf->SetTextColor(255, 255, 255);
                $mpdf->SetXY($boxX, $boxY);
                $mpdf->Cell($boxW, $titleH, $title, 0, 0, 'C');
            }

            // Option header row (A B C D E)
            $hdrY = $boxY + $titleH;
            $mpdf->SetFillColor(241, 245, 249);
            $mpdf->Rect($boxX + 0.18, $hdrY, $boxW - 0.36, $colHeaderH, 'F');

            $mpdf->SetFont('dejavusans', 'B', 6.0);
            $mpdf->SetTextColor(51, 65, 85);
            $mpdf->SetXY($boxX + 0.6, $hdrY);
            $mpdf->Cell($numAreaW, $colHeaderH, 'No', 0, 0, 'R');

            foreach ($options as $oi => $opt) {
                $cx = $ox + ($oi * $gx);
                $mpdf->SetXY($cx - ($gx / 2), $hdrY);
                $mpdf->Cell($gx, $colHeaderH, (string) $opt, 0, 0, 'C');
            }

            // Separator under column headers
            $mpdf->SetDrawColor(203, 213, 225);
            $mpdf->SetLineWidth(0.2);
            $mpdf->Line($boxX, $hdrY + $colHeaderH, $boxRight, $hdrY + $colHeaderH);

            $qFontPt = $gy < 4.8 ? 6.0 : 7.0;
            $optFontPt = $r < 1.8 ? 4.8 : 5.6;

            for ($q = $from; $q <= $to; $q++) {
                $rowIdx = $q - $from;
                $displayNo = isset($block['displayFrom']) ? ((int) $block['displayFrom'] + $rowIdx) : $q;
                $cy = $oy + ($rowIdx * $gy);
                $rowTop = $cy - ($gy / 2);

                // Subtle alternating row shading for fast, error-free eye tracking
                if ($rowIdx % 2 === 1) {
                    $mpdf->SetFillColor(248, 250, 252);
                    $mpdf->Rect($boxX + 0.2, $rowTop, $boxW - 0.4, $gy, 'F');
                }

                // Question number (1-based per subject block when displayFrom is set)
                $mpdf->SetFont('dejavusans', 'B', $qFontPt);
                $mpdf->SetTextColor(15, 23, 42);
                $mpdf->SetXY($boxX + 0.6, $rowTop);
                $mpdf->Cell($numAreaW, $gy, (string) $displayNo, 0, 0, 'R');

                // Option bubbles centered mathematically at exact (cx, cy)
                foreach ($options as $oi => $opt) {
                    $cx = $ox + ($oi * $gx);
                    $this->drawLabeledBubble($mpdf, $cx, $cy, $r, (string) $opt, $optFontPt);
                }
            }
        }
    }

    /**
     * Draws a crisp circular bubble centered at exact (cx, cy) with radius r (mm)
     * and centers the single character label optically inside it.
     */
    private function drawLabeledBubble(Mpdf $mpdf, float $cx, float $cy, float $r, string $label, float $fontPt): void
    {
        $mpdf->SetFillColor(255, 255, 255);
        $mpdf->SetDrawColor(30, 41, 59);
        $mpdf->SetLineWidth(0.28);
        $mpdf->Circle($cx, $cy, $r, 'DF');

        $mpdf->SetFont('dejavusans', '', $fontPt);
        $mpdf->SetTextColor(100, 116, 139);
        $boxSize = $r * 2.0;
        $mpdf->SetXY($cx - $r, $cy - $r);
        $mpdf->Cell($boxSize, $boxSize, $label, 0, 0, 'C');
    }

    /**
     * Draws a solid black pre-filled bubble centered at exact (cx, cy) so OMR scanning reads 100% dark fill.
     */
    private function drawFilledBubble(Mpdf $mpdf, float $cx, float $cy, float $r): void
    {
        $mpdf->SetFillColor(15, 23, 42);
        $mpdf->SetDrawColor(15, 23, 42);
        $mpdf->SetLineWidth(0.28);
        $mpdf->Circle($cx, $cy, $r, 'DF');
    }
}
