<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Core\RequestContext;
use Medoo\Medoo;

final class ShareLinkService
{
    public function __construct(
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly AnalysisService $analysis,
        private readonly AuditService $audit,
        private readonly array $config
    ) {
    }

    /**
     * Generates cryptographically secure share links for every matched student result in an exam.
     *
     * @return array{exam_id: int, generated_count: int, links: array}
     */
    public function generateForExam(
        int $examId,
        int $expiresDays = 14,
        int $maxViews = 50,
        string $verifyMode = 'none',
        string $sentVia = 'sms',
        bool $publishExam = true,
        ?string $ip = null
    ): array {
        $schoolId = $this->context->requireSchoolId();
        $exam = $this->db->get('exams', '*', ['id' => $examId, 'school_id' => $schoolId]);
        if (!$exam) {
            throw new HttpException('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }

        if (!in_array($verifyMode, ['none', 'student_no_last4', 'birth_year'], true)) {
            $verifyMode = 'none';
        }
        $expiresDays = max(1, min(365, $expiresDays));
        $maxViews = max(1, min(1000, $maxViews));
        $expiresAt = date('Y-m-d H:i:s', time() + ($expiresDays * 86400));

        $results = $this->db->query(
            'SELECT er.id AS result_id, er.student_id, s.student_no, s.name, s.surname, s.user_id AS student_user_id,
                    s.phone_student, s.phone_parent1, s.phone_parent2
             FROM exam_results er
             INNER JOIN students s ON s.id = er.student_id
             WHERE er.school_id = :school_id AND er.exam_id = :exam_id',
            [':school_id' => $schoolId, ':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $frontendBase = rtrim((string) ($this->config['frontend_url'] ?? 'http://localhost:5173'), '/');
        $generated = [];

        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            foreach ($results as $r) {
                $resultId = (int) $r['result_id'];
                $studentId = (int) $r['student_id'];

                // Check existing active link for this result; update settings or create new
                $existing = $this->db->get('share_links', '*', [
                    'school_id' => $schoolId,
                    'result_id' => $resultId,
                    'is_active' => 1,
                ]);

                if ($existing) {
                    $shortCode = (string) $existing['short_code'];
                    $this->db->update('share_links', [
                        'verify_mode' => $verifyMode,
                        'expires_at' => $expiresAt,
                        'max_views' => $maxViews,
                    ], ['id' => (int) $existing['id']]);
                    $linkId = (int) $existing['id'];
                } else {
                    // At least 32 random bytes hashed with SHA-256 (only hash stored in DB)
                    $rawToken = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $rawToken);
                    $shortCode = $this->generateUniqueShortCode();

                    $this->db->insert('share_links', [
                        'school_id' => $schoolId,
                        'result_id' => $resultId,
                        'student_id' => $studentId,
                        'token_hash' => $tokenHash,
                        'short_code' => $shortCode,
                        'verify_mode' => $verifyMode,
                        'expires_at' => $expiresAt,
                        'max_views' => $maxViews,
                        'view_count' => 0,
                        'sent_via' => in_array($sentVia, ['sms', 'email', 'whatsapp', 'manual'], true) ? $sentVia : 'manual',
                        'is_active' => 1,
                    ]);
                    $linkId = (int) $this->db->id();
                }

                $url = "{$frontendBase}/s/{$shortCode}";
                $generated[] = [
                    'id' => $linkId,
                    'result_id' => $resultId,
                    'student_id' => $studentId,
                    'student_no' => $r['student_no'],
                    'student_name' => trim($r['name'] . ' ' . $r['surname']),
                    'short_code' => $shortCode,
                    'url' => $url,
                    'expires_at' => $expiresAt,
                    'max_views' => $maxViews,
                    'verify_mode' => $verifyMode,
                ];

                // Create in-app notification for student & linked parents when publishing
                if ($publishExam) {
                    $this->notifyUsersForResult($schoolId, $studentId, $r['student_user_id'] ? (int) $r['student_user_id'] : null, (string) $exam['name'], $examId);
                }
            }

            if ($publishExam && $exam['status'] !== 'published') {
                $this->db->update('exams', ['status' => 'published'], ['id' => $examId, 'school_id' => $schoolId]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $this->audit->record('share.generate', 'exam', $examId, null, [
            'generated_count' => count($generated),
            'verify_mode' => $verifyMode,
            'expires_at' => $expiresAt,
        ], $ip);

        return [
            'exam_id' => $examId,
            'generated_count' => count($generated),
            'links' => $generated,
        ];
    }

    /**
     * Lists share links & parent read-receipt stats for an exam.
     */
    public function listByExam(int $examId): array
    {
        $schoolId = $this->context->requireSchoolId();
        $frontendBase = rtrim((string) ($this->config['frontend_url'] ?? 'http://localhost:5173'), '/');

        $rows = $this->db->query(
            "SELECT sl.id, sl.result_id, sl.student_id, sl.short_code, sl.verify_mode, sl.expires_at,
                    sl.max_views, sl.view_count, sl.sent_via, sl.is_active, sl.created_at,
                    s.student_no, s.name, s.surname, s.phone_parent1, s.phone_student,
                    er.net, er.score, er.rank_school,
                    e.name AS exam_name,
                    (SELECT MAX(v.created_at) FROM share_link_views v WHERE v.share_link_id = sl.id) AS last_viewed_at
             FROM share_links sl
             INNER JOIN exam_results er ON er.id = sl.result_id
             INNER JOIN exams e ON e.id = er.exam_id
             INNER JOIN students s ON s.id = sl.student_id
             WHERE sl.school_id = :school_id AND er.exam_id = :exam_id
             ORDER BY er.rank_school ASC, sl.id ASC",
            [':school_id' => $schoolId, ':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        foreach ($rows as &$r) {
            $url = "{$frontendBase}/s/{$r['short_code']}";
            $r['url'] = $url;
            $waPhone = $r['phone_parent1'] ? ltrim((string) $r['phone_parent1'], '+') : '';
            $waText = rawurlencode("Sayın veli, {$r['exam_name']} sınav sonuç karnesi hazır: {$url}");
            $r['whatsapp_url'] = $waPhone !== '' ? "https://wa.me/{$waPhone}?text={$waText}" : "https://wa.me/?text={$waText}";
        }
        return $rows;
    }

    /**
     * Resolves a public short code without authentication, enforcing expiry, max_views, and optional verification.
     */
    public function resolvePublic(string $shortCode, ?string $verificationInput, string $ip, string $userAgent): array
    {
        $link = $this->db->query(
            'SELECT sl.*, er.exam_id, e.name AS exam_name, sc.name AS school_name, sc.city AS school_city,
                    st.student_no, st.birth_year
             FROM share_links sl
             INNER JOIN exam_results er ON er.id = sl.result_id
             INNER JOIN exams e ON e.id = er.exam_id
             INNER JOIN schools sc ON sc.id = sl.school_id
             INNER JOIN students st ON st.id = sl.student_id
             WHERE sl.short_code = :code AND sl.is_active = 1
             LIMIT 1',
            [':code' => trim($shortCode)]
        )->fetch(\PDO::FETCH_ASSOC);

        if (!$link) {
            throw new HttpException('LINK_NOT_FOUND', 'Sonuc baglantisi bulunamadi veya iptal edilmis.', 404);
        }

        if (!empty($link['expires_at']) && strtotime((string) $link['expires_at']) < time()) {
            throw new HttpException('LINK_EXPIRED', 'Bu sonuc baglantisinin gecerlilik suresi dolmustur.', 410);
        }

        if ((int) $link['view_count'] >= (int) $link['max_views']) {
            throw new HttpException('LINK_VIEW_LIMIT', 'Bu sonuc baglantisi maksimum goruntuleme sayisina ulasti.', 410);
        }

        $verifyMode = (string) $link['verify_mode'];
        if ($verifyMode !== 'none') {
            $provided = trim((string) ($verificationInput ?? ''));
            if ($provided === '') {
                return [
                    'requires_verification' => true,
                    'verify_mode' => $verifyMode,
                    'school_name' => $link['school_name'],
                    'exam_name' => $link['exam_name'],
                ];
            }

            $expected = $verifyMode === 'student_no_last4'
                ? substr((string) $link['student_no'], -4)
                : (string) ($link['birth_year'] ?? '');

            if ($expected === '' || !hash_equals($expected, $provided)) {
                throw new HttpException('VERIFICATION_FAILED', 'Dogrulama bilgisi hatali. Lutfen kontrol edip tekrar deneyin.', 403);
            }
        }

        // Record view & increment counter
        $this->db->update('share_links', [
            'view_count[+]' => 1,
        ], ['id' => (int) $link['id']]);

        $this->db->insert('share_link_views', [
            'share_link_id' => (int) $link['id'],
            'ip_hash' => hash('sha256', $ip . '|' . ($this->config['jwt']['secret'] ?? '')),
            'user_agent' => substr($userAgent, 0, 255),
        ]);

        // Temporarily scope RequestContext to link's school_id to compute clean student report
        $prevSchoolId = $this->context->schoolId();
        $this->context->setSchoolId((int) $link['school_id']);
        try {
            $report = $this->analysis->studentExamAnalysis((int) $link['exam_id'], (int) $link['student_id']);
        } finally {
            $this->context->setSchoolId($prevSchoolId);
        }

        return [
            'requires_verification' => false,
            'school' => [
                'name' => $link['school_name'],
                'city' => $link['school_city'],
            ],
            'link_meta' => [
                'short_code' => $link['short_code'],
                'expires_at' => $link['expires_at'],
                'views_remaining' => max(0, ((int) $link['max_views']) - ((int) $link['view_count'] + 1)),
            ],
            'report' => $report,
        ];
    }

    private function generateUniqueShortCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $max = strlen($alphabet) - 1;
        for ($attempt = 0; $attempt < 15; $attempt++) {
            $code = '';
            for ($i = 0; $i < 7; $i++) {
                $code .= $alphabet[random_int(0, $max)];
            }
            if (!$this->db->has('share_links', ['short_code' => $code])) {
                return $code;
            }
        }
        return substr(bin2hex(random_bytes(6)), 0, 10);
    }

    private function notifyUsersForResult(int $schoolId, int $studentId, ?int $studentUserId, string $examName, int $examId): void
    {
        $userIds = [];
        if ($studentUserId) {
            $userIds[] = $studentUserId;
        }
        $parentUserIds = $this->db->select('parents', 'user_id', [
            'school_id' => $schoolId,
            'student_id' => $studentId,
        ]) ?: [];
        foreach ($parentUserIds as $pid) {
            $userIds[] = (int) $pid;
        }

        foreach (array_unique($userIds) as $uid) {
            $this->db->insert('notifications', [
                'school_id' => $schoolId,
                'user_id' => $uid,
                'title' => 'Yeni Sınav Sonucu Yayınlandı',
                'body' => "{$examName} sınav sonuçları erişime açıldı.",
                'link' => "/exams/{$examId}/analysis/students/{$studentId}",
            ]);
        }
    }
}
