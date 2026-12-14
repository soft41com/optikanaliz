<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Core\CredentialCipher;
use App\Core\Request;
use App\Providers\Sms\IletiMerkeziProvider;
use App\Providers\Sms\NetgsmProvider;
use App\Providers\Sms\VatanSmsProvider;
use App\Providers\Sms\VerimorProvider;
use Medoo\Medoo;
use PHPUnit\Framework\TestCase;

final class SmsProvidersTest extends TestCase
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
        $this->assertSame(200, $res->getStatus(), "Login failed for {$email}");
        return $res->getBody()['data']['access_token'];
    }

    public function testCredentialCipherRoundTripAndMasking(): void
    {
        $cipher = new CredentialCipher('unit-test-secret-key-2026');
        $plain = ['usercode' => '8501234567', 'password' => 'SuperSecret!99'];

        $enc = $cipher->encryptArray($plain);
        $this->assertStringNotContainsString('SuperSecret!99', $enc);
        $this->assertStringNotContainsString('8501234567', $enc);

        $dec = $cipher->decryptArray($enc);
        $this->assertSame($plain, $dec);

        // Wrong key must fail safely and return empty array
        $otherCipher = new CredentialCipher('different-key');
        $this->assertSame([], $otherCipher->decryptArray($enc));

        $this->assertSame('**********t!99', CredentialCipher::maskSecret('SuperSecret!99'));
        $this->assertSame('****', CredentialCipher::maskSecret('1234'));
        $this->assertSame('', CredentialCipher::maskSecret(''));
    }

    public function testNetgsmRestV2SendAndBalance(): void
    {
        $captured = [];
        $http = function (string $method, string $url, array $headers, ?string $body) use (&$captured): array {
            $captured[] = compact('method', 'url', 'headers', 'body');
            if ($method === 'POST') {
                return ['status' => 200, 'body' => json_encode(['code' => '00', 'jobid' => '17400012345']), 'error' => null];
            }
            return ['status' => 200, 'body' => '00 2450 SMS', 'error' => null];
        };

        $provider = new NetgsmProvider('8503001122', 'netgsm-pass', 'ORNEKOKUL', $http);
        $res = $provider->send('+90 532 111 22 33', 'Sınav sonucu açıklandı.', 1);

        $this->assertTrue($res['ok']);
        $this->assertSame('17400012345', $res['provider_msg_id']);
        $this->assertSame('POST', $captured[0]['method']);
        $this->assertSame('https://api.netgsm.com.tr/sms/rest/v2/send', $captured[0]['url']);
        $this->assertContains('Authorization: Basic ' . base64_encode('8503001122:netgsm-pass'), $captured[0]['headers']);

        $payload = json_decode((string) $captured[0]['body'], true);
        $this->assertSame('ORNEKOKUL', $payload['msgheader']);
        $this->assertSame('TR', $payload['encoding']);
        $this->assertSame('5321112233', $payload['messages'][0]['no']);

        $bal = $provider->checkBalance();
        $this->assertTrue($bal['ok']);
        $this->assertSame('2450 SMS', $bal['balance']);
        $this->assertStringStartsWith('https://api.netgsm.com.tr/balance/list/get?', $captured[1]['url']);
    }

    public function testVatanSmsV1SendAndBalance(): void
    {
        $captured = [];
        $http = function (string $method, string $url, array $headers, ?string $body) use (&$captured): array {
            $captured[] = compact('method', 'url', 'headers', 'body');
            if (str_contains($url, '/1toN')) {
                return ['status' => 200, 'body' => json_encode(['status' => 'success', 'id' => 987654]), 'error' => null];
            }
            return ['status' => 200, 'body' => json_encode(['status' => 'success', 'credit' => 4120]), 'error' => null];
        };

        $provider = new VatanSmsProvider('api-id-01', 'vatan-secret-key', 'ORNEKOKUL', 'bilgi', $http);
        $res = $provider->send('0555 444 33 22', 'Öğrenci sonucu hazır.', 1);

        $this->assertTrue($res['ok']);
        $this->assertSame('987654', $res['provider_msg_id']);
        $this->assertSame('https://api.vatansms.net/api/v1/1toN', $captured[0]['url']);

        $payload = json_decode((string) $captured[0]['body'], true);
        $this->assertSame('api-id-01', $payload['api_id']);
        $this->assertSame('vatan-secret-key', $payload['api_key']);
        $this->assertSame('ORNEKOKUL', $payload['sender']);
        $this->assertSame('turkce', $payload['message_type']);
        $this->assertSame('bilgi', $payload['message_content_type']);
        $this->assertSame(['5554443322'], $payload['phones']);

        $bal = $provider->checkBalance();
        $this->assertTrue($bal['ok']);
        $this->assertSame('4120 Kredi', $bal['balance']);
        $this->assertSame('https://api.vatansms.net/api/v1/user/information', $captured[1]['url']);
    }

    public function testIletiMerkeziV1SendAndBalance(): void
    {
        $captured = [];
        $http = function (string $method, string $url, array $headers, ?string $body) use (&$captured): array {
            $captured[] = compact('method', 'url', 'headers', 'body');
            if (str_contains($url, 'send-sms')) {
                return [
                    'status' => 200,
                    'body' => json_encode(['response' => ['status' => ['code' => 200, 'message' => 'OK'], 'order' => ['id' => '554433']]]),
                    'error' => null,
                ];
            }
            return [
                'status' => 200,
                'body' => json_encode(['response' => ['status' => ['code' => 200], 'balance' => ['sms' => 1800, 'amount' => '142.50']]]),
                'error' => null,
            ];
        };

        $provider = new IletiMerkeziProvider('im-public-key', 'im-secret-hash', 'ORNEKOKUL', '0', $http);
        $res = $provider->send('905421234567', 'Karne baglantiniz hazir.', 1);

        $this->assertTrue($res['ok']);
        $this->assertSame('554433', $res['provider_msg_id']);
        $this->assertSame('https://api.iletimerkezi.com/v1/send-sms/json', $captured[0]['url']);

        $payload = json_decode((string) $captured[0]['body'], true);
        $this->assertSame('im-public-key', $payload['request']['authentication']['key']);
        $this->assertSame('im-secret-hash', $payload['request']['authentication']['hash']);
        $this->assertSame('ORNEKOKUL', $payload['request']['order']['sender']);
        $this->assertSame(['5421234567'], $payload['request']['order']['message']['receipents']['number']);

        $bal = $provider->checkBalance();
        $this->assertTrue($bal['ok']);
        $this->assertSame('1800 SMS (142.50 TL)', $bal['balance']);
        $this->assertSame('https://api.iletimerkezi.com/v1/get-balance/json', $captured[1]['url']);
    }

    public function testVerimorV2SendAndBalance(): void
    {
        $captured = [];
        $http = function (string $method, string $url, array $headers, ?string $body) use (&$captured): array {
            $captured[] = compact('method', 'url', 'headers', 'body');
            if ($method === 'POST') {
                return ['status' => 200, 'body' => '88776655', 'error' => null];
            }
            return ['status' => 200, 'body' => '3250', 'error' => null];
        };

        $provider = new VerimorProvider('908502223344', 'verimor-pass', 'ORNEKOKUL', $http);
        $res = $provider->send('0533 987 65 43', 'Sınav analiz karneniz hazır.', 1);

        $this->assertTrue($res['ok']);
        $this->assertSame('88776655', $res['provider_msg_id']);
        $this->assertSame('https://sms.verimor.com.tr/v2/send.json', $captured[0]['url']);

        $payload = json_decode((string) $captured[0]['body'], true);
        $this->assertSame('908502223344', $payload['username']);
        $this->assertSame('verimor-pass', $payload['password']);
        $this->assertSame('ORNEKOKUL', $payload['source_addr']);
        $this->assertSame('1', $payload['datacoding']);
        $this->assertSame('905339876543', $payload['messages'][0]['dest']);

        $bal = $provider->checkBalance();
        $this->assertTrue($bal['ok']);
        $this->assertSame('3250 Kredi', $bal['balance']);
        $this->assertStringStartsWith('https://sms.verimor.com.tr/v2/balance?', $captured[1]['url']);
    }

    public function testPerSchoolSmsConfigEncryptionMaskingIsolationAndPermissions(): void
    {
        $school1Token = $this->tokenFor('mudur@ornekokul.test');
        $school2Token = $this->tokenFor('mudur@denemefen.test');
        $teacherToken = $this->tokenFor('ogretmen@ornekokul.test');
        $studentToken = $this->tokenFor('ogrenci@ornekokul.test');

        /** @var Medoo $medoo */
        $medoo = $this->makeApp()->container->get(Medoo::class);
        $pdo = $medoo->pdo;

        try {
            // 1. Non-admin roles must be forbidden (403)
            foreach ([$teacherToken, $studentToken] as $tok) {
                $r = $this->makeApp()->handle(new Request(
                    'GET',
                    '/api/v1/sms/config',
                    [],
                    ['authorization' => "Bearer {$tok}"]
                ));
                $this->assertSame(403, $r->getStatus());
            }

            // 2. School 1 saves VatanSMS credentials
            $save1 = $this->makeApp()->handle(new Request(
                'PUT',
                '/api/v1/sms/config',
                [],
                ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'provider' => 'vatansms',
                    'sender_header' => 'ORNEKANADOLU',
                    'credentials' => [
                        'api_id' => 'vatan-school1-id',
                        'api_key' => 'TopSecretVatanKey99',
                    ],
                    'extra' => ['message_content_type' => 'bilgi'],
                    'is_active' => true,
                ])
            ));
            $this->assertSame(200, $save1->getStatus());
            $data1 = $save1->getBody()['data'];
            $this->assertSame('vatansms', $data1['provider']);
            $this->assertSame('ORNEKANADOLU', $data1['sender_header']);
            $this->assertTrue($data1['configured']);
            $this->assertTrue($data1['secret_status']['has_api_key']);
            $this->assertArrayNotHasKey('api_key', $data1['credentials']);
            $this->assertStringContainsString('*', $data1['credentials']['api_key_masked']);

            // Verify database stores encrypted ciphertext, never plaintext secret
            $rawRow = $pdo->query('SELECT credentials_enc FROM school_sms_settings WHERE school_id = 1')->fetch();
            $this->assertIsArray($rawRow);
            $this->assertNotEmpty($rawRow['credentials_enc']);
            $this->assertStringNotContainsString('TopSecretVatanKey99', (string) $rawRow['credentials_enc']);

            // 3. Partial update leaving api_key empty must PRESERVE the existing secret
            $save1Partial = $this->makeApp()->handle(new Request(
                'PUT',
                '/api/v1/sms/config',
                [],
                ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'provider' => 'vatansms',
                    'sender_header' => 'ORNEKLISES',
                    'credentials' => [
                        'api_id' => 'vatan-school1-id',
                        'api_key' => '',
                    ],
                    'extra' => ['message_content_type' => 'bilgi'],
                    'is_active' => true,
                ])
            ));
            $this->assertSame(200, $save1Partial->getStatus());
            $this->assertSame('ORNEKLISES', $save1Partial->getBody()['data']['sender_header']);
            $this->assertTrue($save1Partial->getBody()['data']['secret_status']['has_api_key']);
            $this->assertTrue($save1Partial->getBody()['data']['configured']);

            // 4. School 2 saves Verimor credentials -> must be completely isolated from School 1
            $save2 = $this->makeApp()->handle(new Request(
                'PUT',
                '/api/v1/sms/config',
                [],
                ['authorization' => "Bearer {$school2Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'provider' => 'verimor',
                    'sender_header' => 'DENEMEFEN',
                    'credentials' => [
                        'username' => '908505551122',
                        'password' => 'VerimorSecret88',
                    ],
                    'is_active' => true,
                ])
            ));
            $this->assertSame(200, $save2->getStatus());
            $this->assertSame('verimor', $save2->getBody()['data']['provider']);
            $this->assertTrue($save2->getBody()['data']['configured']);

            // Re-read School 1 config: still VatanSMS, zero leakage from School 2
            $get1 = $this->makeApp()->handle(new Request(
                'GET',
                '/api/v1/sms/config',
                [],
                ['authorization' => "Bearer {$school1Token}"]
            ));
            $this->assertSame(200, $get1->getStatus());
            $this->assertSame('vatansms', $get1->getBody()['data']['provider']);
            $this->assertSame('vatan-school1-id', $get1->getBody()['data']['credentials']['api_id']);

            // 5. Switch School 1 to mock and verify test endpoint succeeds cleanly
            $saveMock = $this->makeApp()->handle(new Request(
                'PUT',
                '/api/v1/sms/config',
                [],
                ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'provider' => 'mock',
                    'sender_header' => 'OPTIKANALIZ',
                    'credentials' => [],
                    'is_active' => true,
                ])
            ));
            $this->assertSame(200, $saveMock->getStatus());

            $testBal = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/sms/config/test',
                [],
                ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([])
            ));
            $this->assertSame(200, $testBal->getStatus());
            $this->assertTrue($testBal->getBody()['data']['ok']);
            $this->assertSame('balance', $testBal->getBody()['data']['mode']);

            $testRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/sms/config/test',
                [],
                ['authorization' => "Bearer {$school1Token}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['phone' => '05321112233'])
            ));
            $this->assertSame(200, $testRes->getStatus());
            $this->assertTrue($testRes->getBody()['data']['ok']);
            $this->assertSame('send', $testRes->getBody()['data']['mode']);
            $this->assertSame('mock', $testRes->getBody()['data']['provider']);
        } finally {
            // Reset both schools cleanly so demo/other tests stay on mock mode
            $pdo->exec("DELETE FROM school_sms_settings WHERE school_id IN (1, 2)");
        }
    }
}
