<?php

declare(strict_types=1);

/**
 * Cron job: recalculates any exams flagged for recalculation or with stale caches.
 * Usage: php backend/cron/recalc.php [exam_id]
 */
require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Application;
use App\Core\RequestContext;
use App\Services\ScoringService;
use Medoo\Medoo;

$app = new Application();
/** @var Medoo $db */
$db = $app->container->get(Medoo::class);
/** @var RequestContext $ctx */
$ctx = $app->container->get(RequestContext::class);
/** @var ScoringService $scoring */
$scoring = $app->container->get(ScoringService::class);

$targetExamId = isset($argv[1]) && ctype_digit($argv[1]) ? (int) $argv[1] : null;
$where = $targetExamId ? ['id' => $targetExamId] : ['status' => ['review', 'published']];
$exams = $db->select('exams', ['id', 'school_id', 'name'], $where) ?: [];

foreach ($exams as $ex) {
    $ctx->setSchoolId((int) $ex['school_id']);
    $res = $scoring->recalculateExam((int) $ex['id']);
    echo sprintf("[%s] recalc exam=%d (%s) scored=%d ms=%.1f\n", date('c'), $ex['id'], $ex['name'], $res['scored_results'], $res['duration_ms']);
}
