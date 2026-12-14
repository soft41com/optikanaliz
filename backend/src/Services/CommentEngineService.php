<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Rule-based pedagogical comment engine generating actionable Turkish insights
 * from student performance, trend history, and critical mistakes.
 */
final class CommentEngineService
{
    public function generateStudentComments(array $studentResult, array $trend, array $criticalMistakes, array $weakOutcomes): array
    {
        $comments = [];

        $correct = (int) ($studentResult['correct_count'] ?? 0);
        $wrong = (int) ($studentResult['wrong_count'] ?? 0);
        $blank = (int) ($studentResult['blank_count'] ?? 0);
        $total = max(1, $correct + $wrong + $blank);

        $blankRate = $blank / $total;
        $wrongRate = $wrong / $total;
        $accuracy = $correct / max(1, $correct + $wrong);

        if ($blankRate >= 0.30) {
            $comments[] = 'Boş bırakma oranı yüksek (%' . round($blankRate * 100) . '): Emin olunan veya iki şıkka indirilen sorularda kontrollü risk alınabilir ve zaman yönetimi çalışılabilir.';
        } elseif ($wrongRate >= 0.35 && $accuracy < 0.65) {
            $comments[] = 'Yanlış oranı yüksek (%' . round($wrongRate * 100) . '): Tahmine dayalı işaretlemeler net kaybına yol açıyor; emin olunmayan soruları boş bırakmak neti artıracaktır.';
        } elseif ($accuracy >= 0.85) {
            $comments[] = 'İşaretlenen sorulardaki doğruluk oranı çok yüksek (%' . round($accuracy * 100) . '). Bu disiplinli çözümü koruyarak hız artışı hedeflenebilir.';
        }

        // Critical easy mistakes ("yatirim yapilacak sorular")
        if (count($criticalMistakes) >= 2) {
            $qList = implode(', ', array_slice(array_map(
                static fn ($m) => ($m['subject_name'] ?? 'Soru') . ' S' . ($m['section_q_no'] ?? $m['base_q_no']),
                $criticalMistakes
            ), 0, 5));
            $comments[] = "Sınıfın büyük çoğunluğunun doğru yaptığı {$qList} sorularında hata/boş tespit edildi. Bu kolay kazanımlara öncelikli yatırım hızlı puan artışı sağlayacaktır.";
        }

        // Trend over recent exams
        if (count($trend) >= 3) {
            $last3 = array_slice($trend, -3);
            if ($last3[2]['net'] > $last3[1]['net'] && $last3[1]['net'] > $last3[0]['net']) {
                $comments[] = 'Son 3 sınavda netlerde düzenli ve istikrarlı bir yükseliş gözlemleniyor. Tebrikler!';
            } elseif ($last3[2]['net'] < $last3[1]['net'] && $last3[1]['net'] < $last3[0]['net']) {
                $comments[] = 'Son 3 sınavda ardışık düşüş trendi var. Çalışma planı ve sınav stres/süre yönetimi gözden geçirilmelidir.';
            }
        }

        // Weak outcomes
        if (!empty($weakOutcomes)) {
            $topWeak = array_slice($weakOutcomes, 0, 2);
            $labels = implode('; ', array_map(static fn ($o) => "{$o['outcome_code']} ({$o['subject_name']})", $topWeak));
            $comments[] = "Öncelikli tekrar edilmesi gereken kazanımlar: {$labels}.";
        }

        if (empty($comments)) {
            $comments[] = 'Genel performans dengeli görünüyor. Hedef puana ulaşmak için haftalık deneme ve eksik kazanım tekrarlarına devam edilmelidir.';
        }

        return $comments;
    }

    /**
     * Optional AI-assisted anonymized summary hook (controlled by AI_PROVIDER env var).
     * Never sends student name, student_no, phone, or school name.
     */
    public function maybeGenerateAiSummary(array $config, array $anonymizedMetrics): ?string
    {
        $provider = strtolower((string) ($config['ai']['provider'] ?? 'none'));
        $apiKey = (string) ($config['ai']['api_key'] ?? '');
        if ($provider === 'none' || $provider === '' || $apiKey === '') {
            return null;
        }
        // Hook ready for external AI provider integration with strictly anonymized payload
        return null;
    }
}
