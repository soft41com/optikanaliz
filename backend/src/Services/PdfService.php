<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Core\RequestContext;
use Medoo\Medoo;
use Mpdf\Mpdf;

/**
 * Generates school-branded, SVG-charted, QR-coded PDF student report cards (single & bulk ZIP)
 * and printable class ranking sheets using mPDF.
 */
final class PdfService
{
    public function __construct(
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly AnalysisService $analysis,
        private readonly array $config
    ) {
    }

    public function generateStudentReportPdf(int $examId, int $studentId): string
    {
        $schoolId = $this->context->requireSchoolId();
        $school = $this->db->get('schools', ['id', 'name', 'city', 'settings_json'], ['id' => $schoolId]);
        $settings = is_string($school['settings_json'] ?? null)
            ? (json_decode($school['settings_json'], true) ?: [])
            : [];
        $primaryColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($settings['primaryColor'] ?? ''))
            ? (string) $settings['primaryColor']
            : '#1d4ed8';

        $report = $this->analysis->studentExamAnalysis($examId, $studentId);

        // Fetch share link short_code if exists for QR code
        $link = $this->db->get('share_links', ['short_code'], [
            'school_id' => $schoolId,
            'result_id' => (int) $report['summary']['result_id'],
            'is_active' => 1,
        ]);
        $frontendBase = rtrim((string) ($this->config['frontend_url'] ?? 'http://localhost:5173'), '/');
        $qrUrl = $link ? "{$frontendBase}/s/{$link['short_code']}" : "{$frontendBase}/exams/{$examId}/analysis/students/{$studentId}";

        $html = $this->renderStudentReportHtml($school, $primaryColor, $report, $qrUrl);
        return $this->renderPdf($html, $report['student']['full_name'] . ' - Karne');
    }

    /**
     * Generates a ZIP archive containing individual QR-coded PDF report cards for all students in an exam.
     */
    public function generateBulkReportsZip(int $examId): string
    {
        $schoolId = $this->context->requireSchoolId();
        $students = $this->db->query(
            'SELECT er.student_id, s.student_no, s.name, s.surname
             FROM exam_results er
             INNER JOIN students s ON s.id = er.student_id
             WHERE er.school_id = :school_id AND er.exam_id = :exam_id
             ORDER BY er.rank_school ASC, s.student_no ASC',
            [':school_id' => $schoolId, ':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        if (empty($students)) {
            throw new HttpException('NO_RESULTS', 'PDF karne uretilecek ogrenci sonucu bulunamadi.', 404);
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'oa_zip_') . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new HttpException('ZIP_ERROR', 'Toplu ZIP arsivi olusturulamadi.', 500);
        }

        try {
            foreach ($students as $st) {
                $pdfBinary = $this->generateStudentReportPdf($examId, (int) $st['student_id']);
                $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $st['student_no'] . '_' . $st['name'] . '_' . $st['surname']);
                $zip->addFromString("{$safeName}.pdf", $pdfBinary);
                unset($pdfBinary);
            }
            $zip->close();
            $binary = (string) file_get_contents($zipPath);
        } finally {
            @unlink($zipPath);
        }

        return $binary;
    }

    /**
     * Generates a clean printable class/school ranking list PDF.
     */
    public function generateClassListPdf(int $examId, bool $anonymous = false): string
    {
        $schoolId = $this->context->requireSchoolId();
        $school = $this->db->get('schools', ['name', 'city'], ['id' => $schoolId]);
        $data = $this->analysis->classAndQualityAnalysis($examId, $anonymous);

        if (empty($data['ranking'])) {
            throw new HttpException('NO_RESULTS', 'Yazdirilacak sinav sonucu bulunamadi.', 404);
        }

        $schoolName = htmlspecialchars((string) ($school['name'] ?? 'OptikAnaliz'), ENT_QUOTES, 'UTF-8');
        $examName = htmlspecialchars((string) $data['exam_name'], ENT_QUOTES, 'UTF-8');
        $sum = $data['summary'];
        $qual = $data['quality'];

        $rowsHtml = '';
        foreach ($data['ranking'] as $r) {
            $rowsHtml .= sprintf(
                '<tr>
                    <td style="text-align:center;font-weight:bold;">%d</td>
                    <td>%s</td>
                    <td>%s</td>
                    <td style="text-align:center;">%s</td>
                    <td style="text-align:center;">%d / %d / %d</td>
                    <td style="text-align:right;font-weight:bold;">%.2f</td>
                    <td style="text-align:right;font-weight:bold;color:#1d4ed8;">%.2f</td>
                    <td style="text-align:right;">%%%.1f</td>
                </tr>',
                $r['rank_school'],
                htmlspecialchars((string) $r['student_no'], ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) $r['full_name'], ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) $r['class_label'], ENT_QUOTES, 'UTF-8'),
                $r['correct'],
                $r['wrong'],
                $r['blank'],
                $r['net'],
                $r['score'],
                $r['percentile']
            );
        }

        $html = <<<HTML
<style>
body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #0f172a; }
h1 { font-size: 14pt; margin: 0 0 3px 0; color: #1e3a8a; }
.meta { font-size: 8.5pt; color: #475569; margin-bottom: 10px; }
.summary { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
.summary td { border: 1px solid #cbd5e1; padding: 6px 8px; background: #f8fafc; font-size: 8.5pt; }
table.rank { width: 100%; border-collapse: collapse; }
table.rank th { background: #1d4ed8; color: #ffffff; padding: 6px; font-size: 8pt; text-align: left; }
table.rank td { border-bottom: 1px solid #e2e8f0; padding: 5px 6px; font-size: 8pt; }
</style>
<h1>{$schoolName} – Sınav Sonuç Listesi</h1>
<div class="meta">Sınav: <strong>{$examName}</strong> · Tarih: {$this->today()}</div>
<table class="summary">
  <tr>
    <td><strong>Öğrenci:</strong> {$sum['student_count']}</td>
    <td><strong>Ort. Puan:</strong> {$sum['mean_score']}</td>
    <td><strong>Medyan:</strong> {$sum['median_score']}</td>
    <td><strong>Std. Sapma:</strong> {$sum['std_dev']}</td>
    <td><strong>KR-20:</strong> {$qual['kr20']}</td>
  </tr>
</table>
<table class="rank">
  <thead>
    <tr>
      <th style="text-align:center;">Sıra</th>
      <th>Öğrenci No</th>
      <th>Ad Soyad</th>
      <th style="text-align:center;">Şube</th>
      <th style="text-align:center;">D / Y / B</th>
      <th style="text-align:right;">Net</th>
      <th style="text-align:right;">Puan</th>
      <th style="text-align:right;">Dilim</th>
    </tr>
  </thead>
  <tbody>{$rowsHtml}</tbody>
</table>
HTML;

        return $this->renderPdf($html, $examName . ' - Sinif Listesi');
    }

    private function renderStudentReportHtml(array $school, string $primaryColor, array $report, string $qrUrl): string
    {
        $schoolName = htmlspecialchars((string) ($school['name'] ?? 'OptikAnaliz'), ENT_QUOTES, 'UTF-8');
        $examName = htmlspecialchars((string) $report['exam']['name'], ENT_QUOTES, 'UTF-8');
        $examDate = htmlspecialchars((string) $report['exam']['exam_date'], ENT_QUOTES, 'UTF-8');
        $stName = htmlspecialchars((string) $report['student']['full_name'], ENT_QUOTES, 'UTF-8');
        $stNo = htmlspecialchars((string) $report['student']['student_no'], ENT_QUOTES, 'UTF-8');
        $stClass = htmlspecialchars((string) $report['student']['class_label'], ENT_QUOTES, 'UTF-8');
        $booklet = htmlspecialchars((string) ($report['student']['booklet_code'] ?? 'A'), ENT_QUOTES, 'UTF-8');
        $sum = $report['summary'];
        $safeQr = htmlspecialchars($qrUrl, ENT_QUOTES, 'UTF-8');

        // Build clean vector SVG chart for subject nets
        $svgChart = $this->buildSubjectSvg($report['subjects'], $primaryColor);

        // Comments list
        $commentsHtml = '';
        foreach ($report['comments'] as $c) {
            $commentsHtml .= '<li>' . htmlspecialchars((string) $c, ENT_QUOTES, 'UTF-8') . '</li>';
        }

        // Question grid (compact 2-column table or compact rows)
        $qRows = '';
        foreach ($report['questions'] as $q) {
            $statusColor = $q['is_correct'] === true ? '#059669' : ($q['is_correct'] === false ? '#e11d48' : '#64748b');
            $statusTxt = $q['is_correct'] === true ? 'D' : ($q['is_correct'] === false ? 'Y' : 'B');
            $qRows .= sprintf(
                '<tr>
                    <td>%s</td>
                    <td style="font-weight:bold;text-align:center;">S%d</td>
                    <td style="text-align:center;">%s</td>
                    <td style="text-align:center;font-weight:bold;color:#059669;">%s</td>
                    <td style="text-align:center;font-weight:bold;color:%s;">%s</td>
                    <td style="text-align:right;">%%%.1f</td>
                    <td>%s</td>
                </tr>',
                htmlspecialchars((string) $q['subject_name'], ENT_QUOTES, 'UTF-8'),
                (int) ($q['section_q_no'] ?? $q['base_q_no']),
                htmlspecialchars((string) ($q['marked_option'] ?? '—'), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($q['correct_option'] ?? '—'), ENT_QUOTES, 'UTF-8'),
                $statusColor,
                $statusTxt,
                $q['school_correct_pct'],
                htmlspecialchars((string) ($q['outcome_code'] ?? '—'), ENT_QUOTES, 'UTF-8')
            );
        }

        return <<<HTML
<style>
body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #0f172a; }
.header { border-bottom: 2px solid {$primaryColor}; padding-bottom: 8px; margin-bottom: 10px; }
.title { font-size: 14pt; font-weight: bold; color: {$primaryColor}; margin: 0; }
.subtitle { font-size: 9pt; color: #475569; margin-top: 2px; }
table.kpi { width: 100%; border-collapse: collapse; margin: 10px 0; }
table.kpi td { border: 1px solid #cbd5e1; padding: 7px; text-align: center; background: #f8fafc; }
.kpi-val { font-size: 13pt; font-weight: bold; color: {$primaryColor}; }
.kpi-lbl { font-size: 7.5pt; color: #64748b; }
h3 { font-size: 10pt; color: #1e293b; margin: 12px 0 6px 0; border-left: 3px solid {$primaryColor}; padding-left: 6px; }
table.qtable { width: 100%; border-collapse: collapse; }
table.qtable th { background: #f1f5f9; color: #334155; padding: 4px 6px; font-size: 7.5pt; text-align: left; border-bottom: 1px solid #cbd5e1; }
table.qtable td { padding: 3.5px 6px; font-size: 7.5pt; border-bottom: 1px solid #e2e8f0; }
.comments { background: #f8fafc; border: 1px solid #e2e8f0; padding: 8px 12px; border-radius: 4px; }
.comments ul { margin: 0; padding-left: 16px; }
.comments li { margin-bottom: 3px; font-size: 8pt; }
</style>

<table width="100%" class="header">
  <tr>
    <td width="78%" valign="top">
      <div class="title">{$schoolName}</div>
      <div class="subtitle"><strong>{$examName}</strong> ({$examDate}) – Öğrenci Sınav Analiz Karnesi</div>
      <div style="margin-top:6px;font-size:9pt;">
        <strong>Öğrenci:</strong> {$stName} &nbsp;|&nbsp;
        <strong>No:</strong> {$stNo} &nbsp;|&nbsp;
        <strong>Şube:</strong> {$stClass} &nbsp;|&nbsp;
        <strong>Kitapçık:</strong> {$booklet}
      </div>
    </td>
    <td width="22%" align="right" valign="top">
      <barcode code="{$safeQr}" type="QR" size="0.72" error="M" disableborder="1" />
      <div style="font-size:6.5pt;color:#64748b;text-align:right;">Online karne için okutun</div>
    </td>
  </tr>
</table>

<table class="kpi">
  <tr>
    <td><div class="kpi-lbl">PUAN</div><div class="kpi-val">{$sum['score']}</div></td>
    <td><div class="kpi-lbl">TOPLAM NET</div><div class="kpi-val">{$sum['net']}</div></td>
    <td><div class="kpi-lbl">D / Y / B</div><div class="kpi-val" style="font-size:11pt;">{$sum['correct']} / {$sum['wrong']} / {$sum['blank']}</div></td>
    <td><div class="kpi-lbl">OKUL SIRASI</div><div class="kpi-val">#{$sum['rank_school']}</div></td>
    <td><div class="kpi-lbl">YÜZDELİK DİLİM</div><div class="kpi-val">%{$sum['percentile']}</div></td>
  </tr>
</table>

<h3>Ders Bazlı Başarı Karşılaştırması (Öğrenci vs Okul Ortalaması)</h3>
{$svgChart}

<h3>Değerlendirme ve Çalışma Önerileri</h3>
<div class="comments"><ul>{$commentsHtml}</ul></div>

<h3>Soru Bazlı Detaylı Karne</h3>
<table class="qtable">
  <thead>
    <tr>
      <th>Ders</th>
      <th style="text-align:center;">Soru</th>
      <th style="text-align:center;">İşaret</th>
      <th style="text-align:center;">Doğru</th>
      <th style="text-align:center;">Sonuç</th>
      <th style="text-align:right;">Okul %</th>
      <th>Kazanım</th>
    </tr>
  </thead>
  <tbody>{$qRows}</tbody>
</table>
HTML;
    }

    private function buildSubjectSvg(array $subjects, string $primaryColor): string
    {
        if (empty($subjects)) {
            return '<p style="font-size:8pt;color:#64748b;">Ders bölümü tanımlanmamış.</p>';
        }
        $rowH = 26;
        $h = count($subjects) * $rowH + 14;
        $w = 520;
        $maxNet = 1.0;
        foreach ($subjects as $s) {
            $maxNet = max($maxNet, (float) $s['total'], (float) $s['net'], (float) $s['school_avg_net']);
        }

        $parts = ["<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$w}\" height=\"{$h}\" viewBox=\"0 0 {$w} {$h}\">"];
        foreach ($subjects as $i => $s) {
            $y = 8 + $i * $rowH;
            $label = htmlspecialchars((string) $s['subject_name'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $stW = max(2, round((max(0, (float) $s['net']) / $maxNet) * 280));
            $avgW = max(2, round((max(0, (float) $s['school_avg_net']) / $maxNet) * 280));

            $parts[] = "<text x=\"4\" y=\"" . ($y + 11) . "\" font-family=\"DejaVu Sans\" font-size=\"9\" fill=\"#1e293b\">{$label}</text>";
            $parts[] = "<rect x=\"125\" y=\"{$y}\" width=\"{$stW}\" height=\"9\" rx=\"2\" fill=\"{$primaryColor}\"/>";
            $parts[] = "<text x=\"" . (130 + $stW) . "\" y=\"" . ($y + 8) . "\" font-family=\"DejaVu Sans\" font-size=\"8\" fill=\"#0f172a\">{$s['net']} net</text>";
            $parts[] = "<rect x=\"125\" y=\"" . ($y + 11) . "\" width=\"{$avgW}\" height=\"6\" rx=\"2\" fill=\"#94a3b8\"/>";
            $parts[] = "<text x=\"" . (130 + $avgW) . "\" y=\"" . ($y + 17) . "\" font-family=\"DejaVu Sans\" font-size=\"7\" fill=\"#64748b\">Ort: {$s['school_avg_net']}</text>";
        }
        $parts[] = '</svg>';
        return implode("\n", $parts);
    }

    private function renderPdf(string $html, string $title): string
    {
        $tempDir = dirname(__DIR__, 2) . '/storage/cache/mpdf';
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 12,
            'margin_bottom' => 12,
            'tempDir' => $tempDir,
        ]);
        $mpdf->SetTitle($title);
        $mpdf->WriteHTML($html);
        return (string) $mpdf->Output('', 'S');
    }

    private function today(): string
    {
        return date('d.m.Y');
    }
}
