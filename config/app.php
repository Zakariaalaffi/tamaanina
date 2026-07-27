<?php

declare(strict_types=1);

$privateConfig = [];
$privateConfigPath = __DIR__ . '/private.php';

if (is_file($privateConfigPath)) {
    $loadedPrivateConfig = require $privateConfigPath;

    if (is_array($loadedPrivateConfig)) {
        $privateConfig = $loadedPrivateConfig;
    }
}

if (!defined('TAMAANINA_CONFIG')) {
    define('TAMAANINA_CONFIG', [
        'app' => [
            'name' => 'طمأنينة',

            'subtitle' =>
            'تقييم مؤشرات الاكتئاب والدعم النفسي الأولي',

            'base_url' => (string) (
                $privateConfig['app']['base_url']
                ?? '/tamaanina'
            ),

            'timezone' => 'Asia/Beirut',

            'environment' => (string) (
                $privateConfig['app']['environment']
                ?? 'local'
            ),
        ],

        'database' => [
            'host' => (string) (
                $privateConfig['database']['host']
                ?? '127.0.0.1'
            ),

            'port' => (string) (
                $privateConfig['database']['port']
                ?? '3306'
            ),

            'name' => (string) (
                $privateConfig['database']['name']
                ?? 'tamaanina'
            ),

            'username' => (string) (
                $privateConfig['database']['username']
                ?? 'root'
            ),

            'password' => (string) (
                $privateConfig['database']['password']
                ?? ''
            ),

            'charset' => (string) (
                $privateConfig['database']['charset']
                ?? 'utf8mb4'
            ),
        ],

        'security' => [
            'app_salt' => (string) (
                $privateConfig['security']['app_salt']
                ?? 'CHANGE_THIS_BEFORE_PUBLISHING'
            ),

            'session_name' => 'tamaanina_session',
        ],

        'pin' => [
            'expiration_minutes' => 5,
            'maximum_attempts' => 1,
        ],

        'assessment' => [
            'waiting_days' => 0,
            'total_questions' => 21,
        ],

        'fraud' => [
            'wrong_pin_points' => 5,
            'too_many_pin_requests_points' => 15,
            'many_emails_points' => 25,
            'used_subscription_points' => 30,
            'duplicate_submission_points' => 40,
            'suspicious_threshold' => 30,
            'restricted_threshold' => 60,
        ],

        'smtp' => [
            'host' => (string) ($privateConfig['smtp']['host'] ?? 'smtp.gmail.com'),
            'port' => (int) ($privateConfig['smtp']['port'] ?? 587),
            'encryption' => (string) ($privateConfig['smtp']['encryption'] ?? 'tls'),
            'username' => (string) ($privateConfig['smtp']['username'] ?? ''),
            'app_password' => (string) ($privateConfig['smtp']['app_password'] ?? ''),
            'sender_email' => (string) ($privateConfig['smtp']['sender_email'] ?? ''),
            'sender_name' => (string) ($privateConfig['smtp']['sender_name'] ?? 'طمأنينة'),
        ],


        'google' => [
            'client_id' => (string) (
                $privateConfig['google']['client_id']
                ?? ''
            ),
        ],

        'openrouter' => [
            'api_key' => (string) ($privateConfig['openrouter']['api_key'] ?? ''),
            'endpoint' => 'https://openrouter.ai/api/v1/chat/completions',
            'model' => 'openrouter/free',
            'timeout_seconds' => 120,
        ],

        'support' => [
            'lifeline_number' => '1564',
            'emergency_number' => '140',
        ],
    ]);
}

if (!function_exists('app_config')) {
    function app_config(?string $key = null, mixed $default = null): mixed
    {
        $config = TAMAANINA_CONFIG;

        if ($key === null || $key === '') {
            return $config;
        }

        $segments = explode('.', $key);
        $value = $config;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }
}

date_default_timezone_set((string) app_config('app.timezone', 'Asia/Beirut'));
ini_set('default_charset', 'UTF-8');

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    $isHttps = isset($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== '' &&
        $_SERVER['HTTPS'] !== 'off';

    session_name((string) app_config('security.session_name', 'tamaanina_session'));

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}
