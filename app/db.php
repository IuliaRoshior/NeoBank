<?php
declare(strict_types=1);

/**
 * Возвращает одно подключение PDO к PostgreSQL на запрос.
 *
 * @return PDO Подключение с включёнными исключениями и подготовленными запросами.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $path = dirname(__DIR__) . '/config.local.php';
    if (!is_file($path)) {
        throw new RuntimeException('Создайте config.local.php по образцу config.local.php.example.');
    }
    $config = require $path;
    $dsn = sprintf(
        'pgsql:host=%s;port=%s;dbname=%s',
        $config['db_host'],
        $config['db_port'],
        $config['db_name']
    );
    $pdo = new PDO($dsn, $config['db_user'], $config['db_password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}
