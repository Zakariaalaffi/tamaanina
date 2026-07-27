<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

if (defined('TAMAANINA_ADMIN_AUTH_LOADED')) {
    return;
}

define('TAMAANINA_ADMIN_AUTH_LOADED', true);

const ADMIN_IDLE_TIMEOUT_SECONDS = 7200;
const ADMIN_ABSOLUTE_TIMEOUT_SECONDS = 28800;
const ADMIN_MAX_LOGIN_ATTEMPTS = 5;
const ADMIN_LOGIN_WINDOW_SECONDS = 900;

function admin_is_logged_in(): bool
{
    $auth = $_SESSION['admin_auth'] ?? null;

    if (!is_array($auth)) {
        return false;
    }

    $required = ['id', 'username', 'logged_in_at', 'last_activity'];

    foreach ($required as $key) {
        if (!array_key_exists($key, $auth)) {
            return false;
        }
    }

    $now = time();
    $loggedInAt = (int) $auth['logged_in_at'];
    $lastActivity = (int) $auth['last_activity'];

    if (
        $loggedInAt <= 0 ||
        $lastActivity <= 0 ||
        ($now - $lastActivity) > ADMIN_IDLE_TIMEOUT_SECONDS ||
        ($now - $loggedInAt) > ADMIN_ABSOLUTE_TIMEOUT_SECONDS
    ) {
        admin_logout_session();
        return false;
    }

    $_SESSION['admin_auth']['last_activity'] = $now;

    return true;
}

function admin_id(): ?int
{
    if (!admin_is_logged_in()) {
        return null;
    }

    $id = $_SESSION['admin_auth']['id'] ?? null;

    return is_numeric($id) && (int) $id > 0
        ? (int) $id
        : null;
}

function admin_username(): string
{
    if (!admin_is_logged_in()) {
        return '';
    }

    return (string) ($_SESSION['admin_auth']['username'] ?? '');
}

function require_admin_auth(): void
{
    if (admin_is_logged_in()) {
        return;
    }

    set_flash_message(
        'warning',
        'يرجى تسجيل الدخول للوصول إلى لوحة الإدارة.'
    );

    redirect('admin/login.php');
}

function admin_login_attempt_state(): array
{
    $state = $_SESSION['admin_login_attempts'] ?? null;
    $now = time();

    if (!is_array($state)) {
        return [
            'count' => 0,
            'window_started_at' => $now,
        ];
    }

    $windowStartedAt = (int) ($state['window_started_at'] ?? 0);

    if (
        $windowStartedAt <= 0 ||
        ($now - $windowStartedAt) > ADMIN_LOGIN_WINDOW_SECONDS
    ) {
        return [
            'count' => 0,
            'window_started_at' => $now,
        ];
    }

    return [
        'count' => max(0, (int) ($state['count'] ?? 0)),
        'window_started_at' => $windowStartedAt,
    ];
}

function admin_login_is_rate_limited(): bool
{
    $state = admin_login_attempt_state();

    return $state['count'] >= ADMIN_MAX_LOGIN_ATTEMPTS;
}

function admin_login_retry_after_seconds(): int
{
    $state = admin_login_attempt_state();
    $expiresAt = $state['window_started_at'] + ADMIN_LOGIN_WINDOW_SECONDS;

    return max(0, $expiresAt - time());
}

function record_admin_login_failure(): void
{
    $state = admin_login_attempt_state();
    $state['count']++;
    $_SESSION['admin_login_attempts'] = $state;
}

function clear_admin_login_failures(): void
{
    unset($_SESSION['admin_login_attempts']);
}

function attempt_admin_login(string $username, string $password): bool
{
    $username = trim($username);

    if (
        $username === '' ||
        $password === '' ||
        strlen($username) > 50 ||
        strlen($password) > 255
    ) {
        record_admin_login_failure();
        return false;
    }

    if (admin_login_is_rate_limited()) {
        return false;
    }

    try {
        $statement = db()->prepare(
            'SELECT id, username, password_hash
             FROM admins
             WHERE username = :username
             LIMIT 1'
        );

        $statement->execute([
            'username' => $username,
        ]);

        $admin = $statement->fetch();

        if (
            !$admin ||
            !password_verify($password, (string) $admin['password_hash'])
        ) {
            record_admin_login_failure();
            return false;
        }

        if (password_needs_rehash((string) $admin['password_hash'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);

            if (is_string($newHash)) {
                $update = db()->prepare(
                    'UPDATE admins
                     SET password_hash = :password_hash
                     WHERE id = :id'
                );

                $update->execute([
                    'password_hash' => $newHash,
                    'id' => (int) $admin['id'],
                ]);
            }
        }

        session_regenerate_id(true);

        $_SESSION['admin_auth'] = [
            'id' => (int) $admin['id'],
            'username' => (string) $admin['username'],
            'logged_in_at' => time(),
            'last_activity' => time(),
        ];

        clear_admin_login_failures();
        regenerate_csrf_token();

        return true;
    } catch (Throwable $exception) {
        log_app_error('Admin Login', $exception);
        return false;
    }
}

function admin_logout_session(): void
{
    unset($_SESSION['admin_auth']);

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    regenerate_csrf_token();
}
