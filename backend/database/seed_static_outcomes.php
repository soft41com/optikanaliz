<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Data\StaticOutcomesCatalog;

$config = require dirname(__DIR__) . '/config/app.php';
$db = $config['db'];

$dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['database']);
$pdo = new PDO($dsn, $db['username'], $db['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$count = StaticOutcomesCatalog::syncToDatabase($pdo);
echo "Sabit kazanim katalogu senkronize edildi. Toplam kazanim: {$count}\n";
