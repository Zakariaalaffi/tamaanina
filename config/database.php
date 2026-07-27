<?php

declare(strict_types=1);

require_once __DIR__ . '/app.php';

/**
 * إنشاء وإعادة استخدام اتصال PDO واحد بقاعدة البيانات.
 */
if (!function_exists('db')) {
    function db(): PDO
    {
        static $pdo = null;

        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $host = (string) app_config(
            'database.host',
            '127.0.0.1'
        );

        $port = (string) app_config(
            'database.port',
            '3306'
        );

        $databaseName = (string) app_config(
            'database.name',
            'tamaanina'
        );

        $username = (string) app_config(
            'database.username',
            'root'
        );

        $password = (string) app_config(
            'database.password',
            ''
        );

        $charset = (string) app_config(
            'database.charset',
            'utf8mb4'
        );

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $host,
            $port,
            $databaseName,
            $charset
        );

        $options = [
            PDO::ATTR_ERRMODE =>
            PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE =>
            PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES =>
            false,

            PDO::ATTR_STRINGIFY_FETCHES =>
            false,

            PDO::ATTR_PERSISTENT =>
            false,
        ];

        try {
            $pdo = new PDO(
                $dsn,
                $username,
                $password,
                $options
            );

            return $pdo;
        } catch (PDOException $exception) {
            error_log(
                '[Tamaanina Database Error] ' .
                    $exception->getMessage()
            );

            throw new RuntimeException(
                'تعذر الاتصال بقاعدة البيانات.'
            );
        }
    }
}
