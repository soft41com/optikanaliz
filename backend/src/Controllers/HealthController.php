<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use Medoo\Medoo;

final class HealthController
{
    public function __construct(
        private readonly Medoo $db,
        private readonly array $config
    ) {
    }

    public function check(Request $request): Response
    {
        $dbOk = false;
        try {
            $res = $this->db->query('SELECT 1')->fetchColumn();
            $dbOk = ((int) $res) === 1;
        } catch (\Throwable) {
            $dbOk = false;
        }

        return Response::ok([
            'app' => $this->config['name'],
            'status' => $dbOk ? 'healthy' : 'degraded',
            'database' => $dbOk ? 'connected' : 'disconnected',
            'php_version' => PHP_VERSION,
            'timestamp' => date('c'),
        ], [], $dbOk ? 200 : 503);
    }
}
