<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Core\PhoneNormalizer;
use App\Core\RequestContext;
use App\Providers\Sms\SmsProviderFactory;
use App\Repositories\SchoolSmsSettingRepository;
use Medoo\Medoo;

final class SmsService
{
    private const COST_PER_PART = 0.085;

    public function __construct(
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly SmsProviderFactory $providerFactory,
        private readonly SchoolSmsSettingRepository $smsSettings,
        private readonly ShareLinkService $shareLinks,
        private readonly AuditService $audit,
        private readonly array $config
    ) {
    }

    public function getSchoolConfig(): array
    {
        $schoolId = $this->context->requireSchoolId();
        return $this->smsSettings->findSafeBySchoolId($schoolId);
    }

    public function saveSchoolConfig(array $input, string $ip): array
    {
        $schoolId = $this->context->requireSchoolId();
        $provider = strtolower(trim((string) ($input['provider'] ?? 'mock')));
        if (!in_array($provider, ['mock', 'netgsm', 'vatansms', 'iletimerkezi', 'verimor'], true)) {
            throw new HttpException('VALIDATION_ERROR', 'Gecersiz SMS saglayici secimi.', 422);
        }

        $senderHeader = isset($input['sender_header']) ? trim((string) $input['sender_header']) : null;
        $credentials = is_array($input['credentials'] ?? null) ? $input['credentials'] : [];
        $extra = is_array($input['extra'] ?? null) ? $input['extra'] : [];
        $isActive = !array_key_exists('is_active', $input) || (bool) $input['is_active'];

        $saved = $this->smsSettings->upsertForSchool(
            $schoolId,
            $provider,
            $senderHeader,
            $credentials,
            [
                'message_content_type' => in_array(($extra['message_content_type'] ?? 'bilgi'), ['bilgi', 'ticari'], true)
                    ? (string) ($extra['message_content_type'] ?? 'bilgi')
                    : 'bilgi',
                'iys' => ($extra['iys'] ?? '0') === '1' ? '1' : '0',
            ],
            $isActive
        );

        // Audit only non-secret metadata
        $this->audit->record('sms.config.update', 'school_sms_settings', $schoolId, null, [
            'provider' => $provider,
            'sender_header' => $senderHeader,
            'is_active' => $isActive,
            'configured' => $saved['configured'],
        ], $ip);

        return $saved;
    }

    /**
     * Tests the school's configured SMS provider:
     * - Without phone: queries live API balance/credentials check.
     * - With phone: sends a live 1-part test SMS via the school's own SMS subscription.
     */
    public function testSchoolConfig(?string $testPhone, string $ip): array
    {
        $schoolId = $this->context->requireSchoolId();
        $provider = $this->providerFactory->forSchool($schoolId);

        if ($testPhone !== null && trim($testPhone) !== '') {
            $norm = PhoneNormalizer::normalize($testPhone);
            if (!$norm) {
                throw new HttpException('VALIDATION_ERROR', 'Gecerli bir test telefon numarasi girin (05XXXXXXXXX).', 422);
            }
            $schoolName = (string) ($this->db->get('schools', 'name', ['id' => $schoolId]) ?: 'OptikAnaliz');
            $msg = "{$schoolName} - OptikAnaliz SMS baglanti test mesajidir.";
            $res = $provider->send($norm, $msg, 1);
            $statusText = $res['ok']
                ? "Test SMS gonderildi ({$provider->name()} · ID: {$res['provider_msg_id']})"
                : ('Hata: ' . ($res['error'] ?? 'Gonderilemedi'));
            $this->smsSettings->recordTestResult($schoolId, $statusText);
            $this->audit->record('sms.config.test_send', 'school_sms_settings', $schoolId, null, [
                'provider' => $provider->name(),
                'ok' => $res['ok'],
            ], $ip);

            return [
                'mode' => 'send',
                'provider' => $provider->name(),
                'ok' => $res['ok'],
                'provider_msg_id' => $res['provider_msg_id'],
                'message' => $res['ok'] ? $statusText : ($res['error'] ?? 'Test SMS gonderilemedi.'),
            ];
        }

        $bal = $provider->checkBalance();
        $statusText = $bal['ok']
            ? ("Baglanti basarili" . (!empty($bal['balance']) ? " ({$bal['balance']})" : ''))
            : ('Hata: ' . $bal['message']);
        $this->smsSettings->recordTestResult($schoolId, $statusText);

        return [
            'mode' => 'balance',
            'provider' => $provider->name(),
            'ok' => $bal['ok'],
            'balance' => $bal['balance'],
            'message' => $bal['message'],
        ];
    }

    /**
     * Previews SMS batch: validates KVKK compliance, counts SMS parts (GSM-7 vs Unicode),
     * deduplicates phones, and returns sample rendered messages + estimated cost.
     */
    public function previewBatch(int $examId, string $target, string $template): array
    {
        $schoolId = $this->context->requireSchoolId();
        $school = $this->db->get('schools', ['id', 'name'], ['id' => $schoolId]);
        $exam = $this->db->get('exams', ['id', 'name'], ['id' => $examId, 'school_id' => $schoolId]);
        if (!$exam || !$school) {
            throw new HttpException('NOT_FOUND', 'Sinav veya okul bulunamadi.', 404);
        }

        $kvkkWarnings = $this->checkKvkkTemplate($template);
        $links = $this->shareLinks->listByExam($examId);

        $recipients = [];
        $seenPhones = [];
        $invalidCount = 0;
        $totalParts = 0;

        foreach ($links as $row) {
            $phones = $this->collectTargetPhones($row, $target);
            foreach ($phones as $rawPhone) {
                $norm = PhoneNormalizer::normalize($rawPhone);
                if (!$norm) {
                    $invalidCount++;
                    continue;
                }
                if (isset($seenPhones[$norm])) {
                    continue;
                }
                $seenPhones[$norm] = true;

                $message = $this->renderTemplate($template, $row, (string) $exam['name']);
                $metrics = $this->calculateSmsParts($message);
                $totalParts += $metrics['parts'];

                $recipients[] = [
                    'student_id' => (int) $row['student_id'],
                    'share_link_id' => (int) $row['id'],
                    'phone' => $norm,
                    'masked_phone' => PhoneNormalizer::mask($norm),
                    'message' => $message,
                    'chars' => $metrics['chars'],
                    'parts' => $metrics['parts'],
                    'encoding' => $metrics['encoding'],
                ];
            }
        }

        $provider = $this->providerFactory->forSchool($schoolId);
        $usingOwnSubscription = $provider->name() !== 'mock';
        return [
            'exam_id' => $examId,
            'provider' => $provider->name(),
            'using_own_subscription' => $usingOwnSubscription,
            'recipient_count' => count($recipients),
            'invalid_phone_count' => $invalidCount,
            'total_sms_parts' => $totalParts,
            'estimated_cost' => round($totalParts * self::COST_PER_PART, 2),
            'kvkk_warnings' => $kvkkWarnings,
            'samples' => array_slice($recipients, 0, 5),
            'recipients' => $recipients,
        ];
    }

    /**
     * Enqueues a validated SMS batch into sms_queue (with phone deduplication)
     * and optionally processes immediately for responsive local UX.
     */
    public function enqueueBatch(int $examId, string $target, string $template, bool $processNow, string $ip): array
    {
        $schoolId = $this->context->requireSchoolId();
        $preview = $this->previewBatch($examId, $target, $template);

        if ($preview['recipient_count'] === 0) {
            throw new HttpException('NO_RECIPIENTS', 'Gonderilecek gecerli telefon numarasi bulunamadi. Once paylasim linklerini uretin.', 422);
        }

        // Enforce daily school limit
        $dailyLimit = (int) ($this->config['sms']['daily_limit'] ?? 5000);
        $sentToday = (int) $this->db->count('sms_logs', [
            'school_id' => $schoolId,
            'created_at[>=]' => date('Y-m-d 00:00:00'),
        ]);
        if (($sentToday + $preview['total_sms_parts']) > $dailyLimit) {
            throw new HttpException('DAILY_LIMIT_EXCEEDED', 'Gunluk SMS gonderim limiti asiliyor.', 429);
        }

        $queued = 0;
        $deduped = 0;
        foreach ($preview['recipients'] as $rec) {
            $dedupeKey = hash('sha256', "{$schoolId}|{$examId}|{$rec['phone']}");
            if ($this->db->has('sms_queue', ['school_id' => $schoolId, 'dedupe_key' => $dedupeKey, 'status[!]' => 'failed'])) {
                $deduped++;
                continue;
            }
            $this->db->insert('sms_queue', [
                'school_id' => $schoolId,
                'exam_id' => $examId,
                'student_id' => $rec['student_id'],
                'share_link_id' => $rec['share_link_id'],
                'recipient_phone' => $rec['phone'],
                'message' => $rec['message'],
                'dedupe_key' => $dedupeKey,
                'status' => 'pending',
                'attempts' => 0,
                'max_attempts' => 3,
                'scheduled_at' => date('Y-m-d H:i:s'),
            ]);
            $queued++;
        }

        $this->audit->record('sms.enqueue', 'exam', $examId, null, [
            'queued' => $queued,
            'deduped' => $deduped,
            'target' => $target,
        ], $ip);

        $processed = null;
        if ($processNow && $queued > 0) {
            $processed = $this->processQueue(100, $schoolId);
        }

        return [
            'queued' => $queued,
            'deduped' => $deduped,
            'processed' => $processed,
        ];
    }

    /**
     * Background worker method (invoked by cron/sms_queue.php or immediate dispatch).
     */
    public function processQueue(int $batchSize = 50, ?int $schoolIdFilter = null): array
    {
        $sql = "SELECT * FROM sms_queue
                WHERE status IN ('pending', 'failed')
                  AND attempts < max_attempts
                  AND scheduled_at <= NOW()";
        $params = [];
        if ($schoolIdFilter !== null) {
            $sql .= ' AND school_id = :sid';
            $params[':sid'] = $schoolIdFilter;
        }
        $sql .= ' ORDER BY id ASC LIMIT ' . max(1, min(500, $batchSize));

        $jobs = $this->db->query($sql, $params)->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $sent = 0;
        $failed = 0;

        $providerCache = [];
        foreach ($jobs as $job) {
            $jid = (int) $job['id'];
            $sid = (int) $job['school_id'];
            $metrics = $this->calculateSmsParts((string) $job['message']);
            $parts = $metrics['parts'];

            if (!isset($providerCache[$sid])) {
                $providerCache[$sid] = $this->providerFactory->forSchool($sid);
            }
            $provider = $providerCache[$sid];

            $this->db->update('sms_queue', [
                'status' => 'processing',
                'attempts[+]' => 1,
            ], ['id' => $jid]);

            $res = $provider->send((string) $job['recipient_phone'], (string) $job['message'], $parts);

            if ($res['ok']) {
                $sent++;
                $this->db->update('sms_queue', [
                    'status' => 'sent',
                    'sent_at' => date('Y-m-d H:i:s'),
                    'last_error' => null,
                ], ['id' => $jid]);

                $this->db->insert('sms_logs', [
                    'school_id' => $sid,
                    'queue_id' => $jid,
                    'exam_id' => $job['exam_id'],
                    'student_id' => $job['student_id'],
                    'recipient_phone' => $job['recipient_phone'],
                    'message' => $job['message'],
                    'provider' => $provider->name(),
                    'provider_msg_id' => $res['provider_msg_id'],
                    'status' => 'sent',
                    'sms_parts' => $parts,
                    'cost' => $res['cost'],
                    'sent_at' => date('Y-m-d H:i:s'),
                ]);
            } else {
                $failed++;
                $this->db->update('sms_queue', [
                    'status' => 'failed',
                    'last_error' => mb_substr((string) ($res['error'] ?? 'Bilinmeyen hata'), 0, 480),
                    'scheduled_at' => date('Y-m-d H:i:s', time() + 120),
                ], ['id' => $jid]);

                $this->db->insert('sms_logs', [
                    'school_id' => $sid,
                    'queue_id' => $jid,
                    'exam_id' => $job['exam_id'],
                    'student_id' => $job['student_id'],
                    'recipient_phone' => $job['recipient_phone'],
                    'message' => $job['message'],
                    'provider' => $provider->name(),
                    'provider_msg_id' => null,
                    'status' => 'failed',
                    'sms_parts' => $parts,
                    'cost' => 0.0,
                ]);
            }
        }

        return ['picked' => count($jobs), 'sent' => $sent, 'failed' => $failed];
    }

    public function handleDlrWebhook(string $providerMsgId, string $status): bool
    {
        $normalized = in_array(strtolower($status), ['delivered', 'iletildi', '1'], true)
            ? 'delivered'
            : 'undelivered';

        $stmt = $this->db->update('sms_logs', ['status' => $normalized], [
            'provider_msg_id' => trim($providerMsgId),
        ]);
        return $stmt && $stmt->rowCount() > 0;
    }

    public function listLogs(int $limit = 100): array
    {
        $schoolId = $this->context->requireSchoolId();
        $rows = $this->db->select('sms_logs', [
            'id', 'exam_id', 'student_id', 'recipient_phone', 'message',
            'provider', 'provider_msg_id', 'status', 'sms_parts', 'cost', 'sent_at', 'created_at'
        ], [
            'school_id' => $schoolId,
            'ORDER' => ['id' => 'DESC'],
            'LIMIT' => max(1, min(500, $limit)),
        ]) ?: [];

        foreach ($rows as &$r) {
            $r['masked_phone'] = PhoneNormalizer::mask((string) $r['recipient_phone']);
            unset($r['recipient_phone']);
        }
        return $rows;
    }

    private function collectTargetPhones(array $row, string $target): array
    {
        return match ($target) {
            'student' => array_filter([$row['phone_student'] ?? null]),
            'both' => array_filter([$row['phone_parent1'] ?? null, $row['phone_student'] ?? null]),
            default => array_filter([$row['phone_parent1'] ?? null]),
        };
    }

    private function renderTemplate(string $template, array $row, string $examName): string
    {
        // KVKK protection: never inject full surname or raw score/grade into SMS text!
        $firstName = trim((string) ($row['name'] ?? 'Ogrenci'));
        $maskedFirst = mb_substr($firstName, 0, 1) . str_repeat('*', max(2, mb_strlen($firstName) - 1));
        $replacements = [
            '{ad}' => $maskedFirst,
            '{sinav}' => $examName,
            '{link}' => (string) $row['url'],
            '{net}' => '[sonuc linkinde]',
            '{puan}' => '[sonuc linkinde]',
        ];
        return strtr($template, $replacements);
    }

    private function checkKvkkTemplate(string $template): array
    {
        $warnings = [];
        if (str_contains($template, '{net}') || str_contains($template, '{puan}')) {
            $warnings[] = 'KVKK gereği SMS metninde net/puan açıkça yazılmaz; bu alanlar otomatik maskelenir.';
        }
        if (str_contains($template, '{ad}')) {
            $warnings[] = 'KVKK gereği öğrenci adı SMS metninde maskelenerek (örn. D****) gönderilir.';
        }
        return $warnings;
    }

    private function calculateSmsParts(string $message): array
    {
        $len = mb_strlen($message);
        // Check for Turkish Unicode characters outside basic GSM-7
        $isUnicode = (bool) preg_match('/[ğĞşŞıİçÇ]/u', $message);
        $singleLimit = $isUnicode ? 70 : 160;
        $multiLimit = $isUnicode ? 67 : 153;
        $parts = $len <= $singleLimit ? 1 : (int) ceil($len / $multiLimit);

        return [
            'chars' => $len,
            'parts' => max(1, $parts),
            'encoding' => $isUnicode ? 'UCS-2 (Türkçe)' : 'GSM-7',
        ];
    }
}
