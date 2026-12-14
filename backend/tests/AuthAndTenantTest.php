<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Core\Request;
use PHPUnit\Framework\TestCase;

final class AuthAndTenantTest extends TestCase
{
    private function makeApp(): Application
    {
        $config = require dirname(__DIR__) . '/config/app.php';
        return new Application($config);
    }

    private function loginAs(string $email, string $password = 'Demo1234!'): array
    {
        $app = $this->makeApp();
        $req = new Request(
            'POST',
            '/api/v1/auth/login',
            [],
            ['content-type' => 'application/json'],
            [],
            [],
            json_encode(['email' => $email, 'password' => $password])
        );
        $res = $app->handle($req);
        $this->assertSame(200, $res->getStatus(), "Login basarisiz: {$email}");
        $body = $res->getBody();
        $this->assertTrue($body['success']);
        return $body['data'];
    }

    public function testHealthEndpointIsHealthy(): void
    {
        $app = $this->makeApp();
        $res = $app->handle(new Request('GET', '/api/v1/health'));
        $this->assertSame(200, $res->getStatus());
        $body = $res->getBody();
        $this->assertTrue($body['success']);
        $this->assertSame('healthy', $body['data']['status']);
        $this->assertSame('connected', $body['data']['database']);
    }

    public function testInvalidCredentialsReturns401(): void
    {
        $app = $this->makeApp();
        $req = new Request(
            'POST',
            '/api/v1/auth/login',
            [],
            ['content-type' => 'application/json'],
            [],
            [],
            json_encode(['email' => 'mudur@ornekokul.test', 'password' => 'YanlisSifre99!'])
        );
        $res = $app->handle($req);
        $this->assertSame(401, $res->getStatus());
        $this->assertFalse($res->getBody()['success']);
        $this->assertSame('INVALID_CREDENTIALS', $res->getBody()['error']['code']);
    }

    public function testRbacBlocksStudentFromStaffEndpoint(): void
    {
        $studentAuth = $this->loginAs('ogrenci@ornekokul.test');

        $app = $this->makeApp();
        $req = new Request(
            'GET',
            '/api/v1/students/preview',
            [],
            ['authorization' => 'Bearer ' . $studentAuth['access_token']]
        );
        $res = $app->handle($req);
        $this->assertSame(403, $res->getStatus());
        $this->assertSame('FORBIDDEN', $res->getBody()['error']['code']);
    }

    public function testMultiTenantIsolationBetweenSchools(): void
    {
        $school1Auth = $this->loginAs('mudur@ornekokul.test');
        $school2Auth = $this->loginAs('mudur@denemefen.test');

        // School 1 sees only School 1 students
        $app1 = $this->makeApp();
        $res1 = $app1->handle(new Request(
            'GET',
            '/api/v1/students/preview',
            [],
            ['authorization' => 'Bearer ' . $school1Auth['access_token']]
        ));
        $this->assertSame(200, $res1->getStatus());
        $students1 = $res1->getBody()['data'];
        $this->assertNotEmpty($students1);
        $nos1 = array_column($students1, 'student_no');
        $this->assertContains('20260001', $nos1);
        $this->assertNotContains('99990001', $nos1);

        // School 2 sees only School 2 students
        $app2 = $this->makeApp();
        $res2 = $app2->handle(new Request(
            'GET',
            '/api/v1/students/preview',
            [],
            ['authorization' => 'Bearer ' . $school2Auth['access_token']]
        ));
        $this->assertSame(200, $res2->getStatus());
        $students2 = $res2->getBody()['data'];
        $this->assertCount(1, $students2);
        $this->assertSame('99990001', $students2[0]['student_no']);
    }

    public function testDashboardSummaryForAllRoles(): void
    {
        foreach ([
            'superadmin@optikanaliz.test',
            'mudur@ornekokul.test',
            'ogretmen@ornekokul.test',
            'ogrenci@ornekokul.test',
            'veli@ornekokul.test',
        ] as $email) {
            $auth = $this->loginAs($email);
            $app = $this->makeApp();
            $res = $app->handle(new Request(
                'GET',
                '/api/v1/dashboard/summary',
                [],
                ['authorization' => 'Bearer ' . $auth['access_token']]
            ));
            $this->assertSame(200, $res->getStatus(), "Dashboard basarisiz: {$email}");
            $this->assertTrue($res->getBody()['success']);
        }
    }
}
