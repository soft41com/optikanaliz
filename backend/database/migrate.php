<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

$config = require dirname(__DIR__) . '/config/app.php';
$db = $config['db'];

$hostDsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $db['port']);
$rootPdo = new PDO($hostDsn, $db['username'], $db['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$dbName = preg_replace('/[^a-zA-Z0-9_]/', '', $db['database']);
$rootPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$rootPdo->exec("USE `{$dbName}`");

$rootPdo->exec("
    CREATE TABLE IF NOT EXISTS migrations (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        filename VARCHAR(191) NOT NULL UNIQUE,
        executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$applied = $rootPdo->query('SELECT filename FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
$appliedSet = array_flip($applied);

$files = glob(__DIR__ . '/migrations/*.sql');
sort($files);

$ran = 0;
foreach ($files as $file) {
    $filename = basename($file);
    if (isset($appliedSet[$filename])) {
        echo "[SKIP] {$filename}\n";
        continue;
    }

    $sql = file_get_contents($file);
    if ($sql === false) {
        throw new RuntimeException("Migration okunamadi: {$filename}");
    }

    $rootPdo->exec($sql);
    $stmt = $rootPdo->prepare('INSERT INTO migrations (filename) VALUES (:filename)');
    $stmt->execute([':filename' => $filename]);

    echo "[OK]   {$filename}\n";
    $ran++;
}

echo "Migration tamamlandi. Yeni calistirilan: {$ran}\n";
