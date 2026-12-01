<?php
declare(strict_types=1);

/**
 * Loads key=value pairs from a .env file into the environment and returns them.
 *
 * @return array<string, string>
 */
function load_dotenv_file(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        return [];
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }

    $parsed = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $eqPos = strpos($trimmed, '=');
        if ($eqPos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $eqPos));
        $val = trim(substr($trimmed, $eqPos + 1));
        if ($key === '') {
            continue;
        }
        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"'))
            || (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            $val = substr($val, 1, -1);
        }

        $parsed[$key] = $val;
        $current = getenv($key);
        if ($current === false || $current === '') {
            putenv($key . '=' . $val);
            $_ENV[$key] = $val;
        }
    }

    return $parsed;
}

/**
 * Returns the application configuration array.
 */
function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $rootDir = dirname(__DIR__);
        $dotenv = load_dotenv_file($rootDir . '/.env');
        $config = require $rootDir . '/config/config.php';

        // Ensure .env values apply even if putenv() is disabled or env var was empty
        $envMap = [
            'DB_HOST' => ['db', 'host'],
            'DB_PORT' => ['db', 'port'],
            'DB_NAME' => ['db', 'name'],
            'DB_USER' => ['db', 'user'],
            'DB_PASS' => ['db', 'pass'],
            'ENQUIRY_API_KEY' => ['api', 'key'],
        ];
        foreach ($envMap as $envKey => [$section, $field]) {
            if (($config[$section][$field] ?? '') === '' && isset($dotenv[$envKey]) && $dotenv[$envKey] !== '') {
                $config[$section][$field] = $dotenv[$envKey];
            }
        }

        $localOverride = $rootDir . '/config/config.local.php';
        if (is_file($localOverride)) {
            $overrides = require $localOverride;
            if (is_array($overrides)) {
                $config = array_replace_recursive($config, $overrides);
            }
        }
    }
    return $config;
}

/**
 * Returns a shared PDO instance configured with strict prepared statements.
 */
function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = app_config()['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $db['host'],
        $db['port'],
        $db['name'],
        $db['charset']
    );

    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}
