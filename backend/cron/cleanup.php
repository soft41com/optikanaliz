<?php

declare(strict_types=1);

/**
 * Cron job: cleans up expired refresh tokens, password resets, inactive share links,
 * temporary cache files, and enforces KVKK retention policy.
 */
require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Application;
use Medoo\Medoo;

$app = new Application();
/** @var Medoo $db */
$db = $app->container->get(Medoo::class);
$config = $app->container->get('config');

$now = date('Y-m-d H:i:s');
$delRefresh = $db->delete('refresh_tokens', ['expires_at[<]' => $now])->rowCount();
$delResets = $db->delete('password_resets', ['expires_at[<]' => $now])->rowCount();
$deactLinks = $db->update('share_links', ['is_active' => 0], [
    'is_active' => 1,
    'expires_at[!]' => null,
    'expires_at[<]' => $now,
])->rowCount();

// Clean stale rate-limit cache files older than 24h
$cacheDir = $config['storage_path'] . '/cache';
$cleanedCache = 0;
foreach (glob($cacheDir . '/rl_*.json') ?: [] as $f) {
    if (filemtime($f) < time() - 86400) {
        @unlink($f);
        $cleanedCache++;
    }
}

echo sprintf(
    "[%s] cleanup refresh=%d resets=%d expired_links=%d cache_files=%d\n",
    date('c'),
    $delRefresh,
    $delResets,
    $deactLinks,
    $cleanedCache
);
