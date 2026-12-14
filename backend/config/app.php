<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$rootDir = dirname(__DIR__, 2);
if (file_exists($rootDir . '/.env')) {
    $dotenv = Dotenv::createImmutable($rootDir);
    $dotenv->safeLoad();
}

$env = static function (string $key, mixed $default = null): mixed {
    $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($val === false || $val === null || $val === '') {
        return $default;
    }
    return $val;
};

date_default_timezone_set((string) $env('APP_TIMEZONE', 'Europe/Istanbul'));

return [
    'name' => (string) $env('APP_NAME', 'OptikAnaliz'),
    'env' => (string) $env('APP_ENV', 'local'),
    'debug' => filter_var($env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim((string) $env('APP_URL', 'http://127.0.0.1:8000'), '/'),
    'frontend_url' => rtrim((string) $env('FRONTEND_URL', 'http://localhost:5173'), '/'),
    'timezone' => (string) $env('APP_TIMEZONE', 'Europe/Istanbul'),
    'db' => [
        'host' => (string) $env('DB_HOST', '127.0.0.1'),
        'port' => (int) $env('DB_PORT', 3306),
        'database' => (string) $env('DB_DATABASE', 'optikanaliz'),
        'username' => (string) $env('DB_USERNAME', 'root'),
        'password' => (string) $env('DB_PASSWORD', ''),
    ],
    'jwt' => [
        'secret' => (string) $env('JWT_SECRET', 'dev_fallback_secret_change_in_env_must_be_long_64_chars_minimum'),
        'access_ttl' => (int) $env('JWT_ACCESS_TTL', 900),
        'refresh_ttl' => (int) $env('JWT_REFRESH_TTL', 604800),
        'cookie_secure' => filter_var($env('COOKIE_SECURE', false), FILTER_VALIDATE_BOOLEAN),
        'cookie_samesite' => (string) $env('COOKIE_SAMESITE', 'Lax'),
    ],
    'cors' => [
        'allowed_origins' => array_filter(array_map('trim', explode(',', (string) $env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173')))),
    ],
    'upload' => [
        'max_bytes' => ((int) $env('UPLOAD_MAX_MB', 25)) * 1024 * 1024,
        'storage_path' => dirname(__DIR__) . '/storage/uploads',
    ],
    'sms' => [
        'provider' => (string) $env('SMS_PROVIDER', 'mock'),
        'daily_limit' => (int) $env('SMS_DAILY_LIMIT', 5000),
        'netgsm' => [
            'usercode' => (string) $env('NETGSM_USERCODE', ''),
            'password' => (string) $env('NETGSM_PASSWORD', ''),
            'header' => (string) $env('NETGSM_HEADER', 'OPTIKANALIZ'),
        ],
    ],
    'mail' => [
        'enabled' => filter_var($env('MAIL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'host' => (string) $env('MAIL_HOST', ''),
        'port' => (int) $env('MAIL_PORT', 587),
        'username' => (string) $env('MAIL_USERNAME', ''),
        'password' => (string) $env('MAIL_PASSWORD', ''),
        'encryption' => (string) $env('MAIL_ENCRYPTION', 'tls'),
        'from_address' => (string) $env('MAIL_FROM_ADDRESS', 'noreply@optikanaliz.local'),
        'from_name' => (string) $env('MAIL_FROM_NAME', 'OptikAnaliz'),
    ],
    'ai' => [
        'provider' => (string) $env('AI_PROVIDER', 'none'),
        'api_key' => (string) $env('AI_API_KEY', ''),
        'model' => (string) $env('AI_MODEL', ''),
    ],
    'security' => [
        'login_max_attempts' => (int) $env('LOGIN_MAX_ATTEMPTS', 5),
        'login_lockout_minutes' => (int) $env('LOGIN_LOCKOUT_MINUTES', 15),
        'kvkk_retention_days' => (int) $env('KVKK_RETENTION_DAYS', 1095),
    ],
    'storage_path' => dirname(__DIR__) . '/storage',
];
