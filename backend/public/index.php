<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Application;
use App\Core\Request;

$config = require dirname(__DIR__) . '/config/app.php';
$app = new Application($config);

$request = Request::capture();
$response = $app->handle($request);
$response->send();
