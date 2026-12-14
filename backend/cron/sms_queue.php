<?php

declare(strict_types=1);

/**
 * Cron job: processes pending/retryable SMS jobs from sms_queue.
 * Example crontab: * * * * * php /path/to/backend/cron/sms_queue.php >> /path/to/backend/storage/logs/cron_sms.log 2>&1
 */
require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Application;
use App\Services\SmsService;

$app = new Application();
/** @var SmsService $sms */
$sms = $app->container->get(SmsService::class);
$stats = $sms->processQueue(100);

echo sprintf(
    "[%s] sms_queue picked=%d sent=%d failed=%d\n",
    date('c'),
    $stats['picked'],
    $stats['sent'],
    $stats['failed']
);
