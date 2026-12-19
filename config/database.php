<?php
$databaseUrl = getenv('DATABASE_URL') ?: getenv('POSTGRES_URL') ?: getenv('NEON_DATABASE_URL');
if ($databaseUrl && str_starts_with($databaseUrl, 'postgres')) {
    $parts = parse_url($databaseUrl);
    $query = [];
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $query);
    }
    return [
        'driver' => 'pgsql',
        'host' => $parts['host'] ?? '127.0.0.1',
        'port' => (int)($parts['port'] ?? 5432),
        'database' => ltrim($parts['path'] ?? '/neondb', '/'),
        'username' => isset($parts['user']) ? urldecode($parts['user']) : '',
        'password' => isset($parts['pass']) ? urldecode($parts['pass']) : '',
        'charset' => 'utf8',
        'ssl' => true,
        'sslmode' => $query['sslmode'] ?? 'require',
    ];
}

$host = getenv('DB_HOST') ?: '127.0.0.1';
$driver = getenv('DB_DRIVER') ?: (str_contains($host, '.neon.tech') ? 'pgsql' : 'mysql');

return [
    'driver' => $driver,
    'host' => $host,
    'port' => (int)(getenv('DB_PORT') ?: ($driver === 'pgsql' ? 5432 : 3306)),
    'database' => getenv('DB_NAME') ?: ($driver === 'pgsql' ? 'neondb' : 'pakkachittha'),
    'username' => getenv('DB_USER') ?: ($driver === 'pgsql' ? 'postgres' : 'root'),
    'password' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
    'ssl' => filter_var(getenv('DB_SSL') ?: ($driver === 'pgsql' ? 'true' : 'false'), FILTER_VALIDATE_BOOLEAN),
    'sslmode' => getenv('DB_SSLMODE') ?: 'require',
];
