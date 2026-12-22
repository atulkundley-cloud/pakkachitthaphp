<?php
$env = static function (string $key, ?string $default = null): ?string {
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return $val;
    }
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return (string)$_ENV[$key];
    }
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        return (string)$_SERVER[$key];
    }
    return $default;
};

$databaseUrl = $env('POSTGRES_URL_NON_POOLING') ?? $env('DATABASE_URL') ?? $env('POSTGRES_URL') ?? $env('POSTGRES_PRISMA_URL') ?? $env('NEON_DATABASE_URL');
if ($databaseUrl) {
    $databaseUrl = trim($databaseUrl);
    if (str_starts_with($databaseUrl, 'psql ')) {
        $databaseUrl = trim(substr($databaseUrl, 5));
    }
    $databaseUrl = trim($databaseUrl, " \t\n\r\0\x0B'\"");
}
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
        'database' => ltrim($parts['path'] ?? '/postgres', '/'),
        'username' => isset($parts['user']) ? urldecode($parts['user']) : '',
        'password' => isset($parts['pass']) ? urldecode($parts['pass']) : '',
        'charset' => 'utf8',
        'ssl' => true,
        'sslmode' => $query['sslmode'] ?? 'require',
        'options' => $query['options'] ?? '',
        'pgbouncer' => !empty($query['pgbouncer']) || (($parts['port'] ?? 0) == 6543),
    ];
}

$host = $env('DB_HOST', '127.0.0.1');
$driver = $env('DB_DRIVER') ?? (str_contains($host, '.neon.tech') ? 'pgsql' : 'mysql');

return [
    'driver' => $driver,
    'host' => $host,
    'port' => (int)($env('DB_PORT') ?? ($driver === 'pgsql' ? '5432' : '3306')),
    'database' => $env('DB_NAME') ?? ($driver === 'pgsql' ? 'neondb' : 'pakkachittha'),
    'username' => $env('DB_USER') ?? ($driver === 'pgsql' ? 'postgres' : 'root'),
    'password' => $env('DB_PASS', ''),
    'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
    'ssl' => filter_var($env('DB_SSL') ?? ($driver === 'pgsql' ? 'true' : 'false'), FILTER_VALIDATE_BOOLEAN),
    'sslmode' => $env('DB_SSLMODE', 'require'),
];
