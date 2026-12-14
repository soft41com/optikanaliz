<?php

declare(strict_types=1);

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;

final class MailService
{
    public function __construct(private readonly array $config)
    {
    }

    /**
     * Sends an exam result link email via SMTP (PHPMailer) when MAIL_ENABLED=true.
     *
     * @return array{ok: bool, mode: string, message: string}
     */
    public function sendResultLink(string $toEmail, string $examName, string $shareUrl): array
    {
        $mailCfg = $this->config['mail'] ?? [];
        if (empty($mailCfg['enabled']) || empty($mailCfg['host'])) {
            return [
                'ok' => true,
                'mode' => 'simulated',
                'message' => 'SMTP kapali (MAIL_ENABLED=false); e-posta yerel modda simule edildi.',
            ];
        }

        $mailer = new PHPMailer(true);
        $mailer->CharSet = 'UTF-8';
        $mailer->isSMTP();
        $mailer->Host = (string) $mailCfg['host'];
        $mailer->Port = (int) ($mailCfg['port'] ?? 587);
        $mailer->SMTPAuth = !empty($mailCfg['username']);
        $mailer->Username = (string) ($mailCfg['username'] ?? '');
        $mailer->Password = (string) ($mailCfg['password'] ?? '');
        if (!empty($mailCfg['encryption'])) {
            $mailer->SMTPSecure = (string) $mailCfg['encryption'];
        }

        $mailer->setFrom((string) $mailCfg['from_address'], (string) ($mailCfg['from_name'] ?? 'OptikAnaliz'));
        $mailer->addAddress($toEmail);
        $mailer->isHTML(true);
        $mailer->Subject = "Sınav Sonucunuz Hazır: {$examName}";
        $safeExam = htmlspecialchars($examName, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($shareUrl, ENT_QUOTES, 'UTF-8');
        $mailer->Body = "<p>Sayın Veli / Öğrenci,</p><p><strong>{$safeExam}</strong> sınavına ait detaylı sonuç karnesine aşağıdaki güvenli bağlantıdan erişebilirsiniz:</p><p><a href=\"{$safeUrl}\">{$safeUrl}</a></p><p><small>KVKK gereği e-posta içeriğinde not bilgisi paylaşılmamaktadır.</small></p>";

        $mailer->send();
        return ['ok' => true, 'mode' => 'smtp', 'message' => 'E-posta gonderildi.'];
    }
}
