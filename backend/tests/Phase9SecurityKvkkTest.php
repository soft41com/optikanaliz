<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Core\Request;
use PHPUnit\Framework\TestCase;

final class Phase9SecurityKvkkTest extends TestCase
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

    public function testKvkkAnonymizationAuditIsolationHealthBackupAndWebPush(): void
    {
        $token1 = $this->tokenFor('mudur@ornekokul.test');
        $token2 = $this->tokenFor('mudur@denemefen.test');

        // 1. Create a temporary student in School 1 and anonymize via KVKK endpoint
        $stNo = 'KVKK' . random_int(1000, 9999);
        $created = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/students',
            [],
            ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode([
                'student_no' => $stNo,
                'name' => 'Gizli',
                'surname' => 'Veri',
                'phone_parent1' => '05559998877',
            ])
        ));
        $this->assertSame(201, $created->getStatus());
        $studentId = (int) $created->getBody()['data']['id'];

        try {
            $anonRes = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/kvkk/anonymize/{$studentId}",
                [],
                ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['notes' => 'Test KVKK unutulma hakki'])
            ));
            $this->assertSame(200, $anonRes->getStatus());
            $this->assertTrue($anonRes->getBody()['data']['anonymized']);

            $after = $this->makeApp()->handle(new Request('GET', "/api/v1/students/{$studentId}", [], ['authorization' => "Bearer {$token1}"]))->getBody()['data'];
            $this->assertSame('Anonim', $after['name']);
            $this->assertNull($after['phone_parent1']);
            $this->assertSame(1, (int) $after['is_anonymized']);

            // 2. Audit logs tenant isolation: School 2 must NOT see School 1's kvkk.anonymize log
            $aud1 = $this->makeApp()->handle(new Request('GET', '/api/v1/audit-logs', ['action' => 'kvkk.anonymize'], ['authorization' => "Bearer {$token1}"]))->getBody()['data'];
            $this->assertNotEmpty($aud1);

            $aud2 = $this->makeApp()->handle(new Request('GET', '/api/v1/audit-logs', ['action' => 'kvkk.anonymize'], ['authorization' => "Bearer {$token2}"]))->getBody()['data'];
            foreach ($aud2 as $row) {
                $this->assertNotSame($studentId, (int) $row['entity_id']);
            }

            // 3. System health & backup creation
            $health = $this->makeApp()->handle(new Request('GET', '/api/v1/system/health', [], ['authorization' => "Bearer {$token1}"]));
            $this->assertSame(200, $health->getStatus());
            $this->assertSame('healthy', $health->getBody()['data']['status']);
            $this->assertTrue($health->getBody()['data']['db_connected']);

            $bkp = $this->makeApp()->handle(new Request('POST', '/api/v1/system/backup', [], ['authorization' => "Bearer {$token1}"]));
            $this->assertSame(201, $bkp->getStatus());
            $bkpFile = $bkp->getBody()['data']['filename'];
            $this->assertStringStartsWith('backup_school', $bkpFile);
            // Clean up test backup file
            @unlink(dirname(__DIR__) . '/storage/backups/' . $bkpFile);

            // 4. Web Push subscribe & unsubscribe
            $subRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/notifications/push-subscribe',
                [],
                ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'endpoint' => 'https://push.example.test/sub/' . uniqid(),
                    'keys' => ['p256dh' => 'test_key_p256', 'auth' => 'test_auth_key'],
                ])
            ));
            $this->assertSame(201, $subRes->getStatus());
            $this->makeApp()->handle(new Request('DELETE', '/api/v1/notifications/push-subscribe', [], ['authorization' => "Bearer {$token1}"]));
        } finally {
            $this->makeApp()->handle(new Request('DELETE', "/api/v1/students/{$studentId}", [], ['authorization' => "Bearer {$token1}"]));
        }
    }
}
