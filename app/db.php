<?php
declare(strict_types=1);

/**
 * Returns a single PostgreSQL connection per request.
 * Supports both local and cloud environments.
 *
 * @return PDO Database connection.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    // Check for a cloud database connection.
    $databaseUrl = getenv('DATABASE_URL');

    if ($databaseUrl !== false && $databaseUrl !== '') {

        // Render PostgreSQL configuration.
        $url = parse_url($databaseUrl);

        if (
            $url === false ||
            !isset($url['host'], $url['user'], $url['pass'], $url['path'])
        ) {
            throw new RuntimeException('Invalid DATABASE_URL.');
        }

        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=require',
            $url['host'],
            $url['port'] ?? 5432,
            rawurldecode(ltrim($url['path'], '/'))
        );

        $username = rawurldecode($url['user']);
        $password = rawurldecode($url['pass']);

    } else {

        // Local PostgreSQL configuration.
        $path = dirname(__DIR__) . '/config.local.php';

        if (!is_file($path)) {
            throw new RuntimeException(
                'Create config.local.php using config.local.php.example.'
            );
        }

        $config = require $path;

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            $config['db_host'],
            $config['db_port'],
            $config['db_name']
        );

        $username = $config['db_user'];
        $password = $config['db_password'];
    }

    // Initialize PDO connection.
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}