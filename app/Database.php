<?php
declare(strict_types=1);

class Database
{
    private static ?PDO $pdo = null;
    private static ?string $driver = null;
    private static array $tableColumnsCache = [];

    public static function getTableColumns(string $table): array
    {
        if (isset(self::$tableColumnsCache[$table])) {
            return self::$tableColumnsCache[$table];
        }
        try {
            if (self::getDriver() === 'pgsql') {
                $rows = self::fetchAll(
                    "SELECT column_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ?",
                    [$table]
                );
                $cols = array_map(fn($r) => (string)$r['column_name'], $rows);
            } else {
                $rows = self::fetchAll(
                    "SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?",
                    [$table]
                );
                $cols = array_map(fn($r) => (string)$r['COLUMN_NAME'], $rows);
            }
            self::$tableColumnsCache[$table] = $cols;
            return $cols;
        } catch (Throwable) {
            return [];
        }
    }

    public static function hasColumn(string $table, string $column): bool
    {
        $cols = self::getTableColumns($table);
        return in_array($column, $cols, true);
    }

    public static function getDriver(): string
    {
        if (self::$driver === null) {
            $cfg = require __DIR__ . '/../config/database.php';
            self::$driver = strtolower((string)($cfg['driver'] ?? 'mysql'));
        }
        return self::$driver;
    }

    public static function getConnection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $cfg = require __DIR__ . '/../config/database.php';
        $driver = strtolower((string)($cfg['driver'] ?? 'mysql'));
        self::$driver = $driver;

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => !empty($cfg['pgbouncer']),
        ];

        if ($driver === 'pgsql') {
            $sslmode = $cfg['sslmode'] ?? (!empty($cfg['ssl']) ? 'require' : 'prefer');
            $dsn = sprintf(
                'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
                $cfg['host'],
                $cfg['port'],
                $cfg['database'],
                $sslmode
            );
            $optionsParam = trim((string)($cfg['options'] ?? ''));
            if ($optionsParam === '' && str_contains((string)$cfg['host'], '.neon.tech')) {
                $firstLabel = explode('.', (string)$cfg['host'])[0];
                $endpointId = preg_replace('/-pooler$/', '', $firstLabel);
                if ($endpointId !== '') {
                    $optionsParam = 'endpoint=' . $endpointId;
                }
            }
            if ($optionsParam !== '') {
                $dsn .= ";options='" . str_replace("'", "\\'", $optionsParam) . "'";
            }
        } else {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $cfg['host'],
                $cfg['port'],
                $cfg['database'],
                $cfg['charset']
            );
            if (!empty($cfg['ssl']) && defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            }
        }

        self::$pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
        return self::$pdo;
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        $pdo = self::getConnection();
        if (self::getDriver() === 'pgsql') {
            $sql = self::translateSqlForPgsql($sql);
            $stmt = $pdo->prepare($sql);
            foreach (array_values($params) as $idx => $val) {
                $pos = $idx + 1;
                if (is_bool($val)) {
                    $stmt->bindValue($pos, $val, PDO::PARAM_BOOL);
                } elseif (is_null($val)) {
                    $stmt->bindValue($pos, null, PDO::PARAM_NULL);
                } elseif (is_int($val)) {
                    $stmt->bindValue($pos, $val, PDO::PARAM_INT);
                } else {
                    $stmt->bindValue($pos, (string)$val, PDO::PARAM_STR);
                }
            }
            $stmt->execute();
            return $stmt;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function translateSqlForPgsql(string $sql): string
    {
        // Pass 1: Quote identifiers without double-quoting "..." or mutating '...'
        $parts = preg_split("/('(?:''|\\\\.|[^'])*'|\"(?:\"\"|[^\"])*\"|`[^`]+`)/", $sql, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $sql;
        }
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                if (str_starts_with($part, '`') && str_ends_with($part, '`')) {
                    $parts[$i] = '"' . substr($part, 1, -1) . '"';
                }
                continue;
            }
            $parts[$i] = preg_replace_callback('/\b([A-Za-z_][A-Za-z0-9_]*)\b/', function ($m) {
                $word = $m[1];
                if (preg_match('/[A-Z]/', $word) && preg_match('/[a-z]/', $word)) {
                    return '"' . $word . '"';
                }
                return $word;
            }, $part);
        }
        $sql = implode('', $parts);

        // Pass 2: Boolean = 1/0 and LIKE -> ILIKE (skip only '...' single-quoted string literals)
        $parts2 = preg_split("/('(?:''|\\\\.|[^'])*')/", $sql, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts2 === false) {
            return $sql;
        }
        $boolCol = '"?(?:is[A-Z][A-Za-z0-9_]*|emailVerified|verified|enabled|active|published|deleted|has[A-Z][A-Za-z0-9_]*)"?';
        foreach ($parts2 as $i => $part) {
            if ($i % 2 === 1) {
                continue;
            }
            $part = preg_replace('/(' . $boolCol . ')\s*=\s*1\b/', '$1 = true', $part);
            $part = preg_replace('/(' . $boolCol . ')\s*=\s*0\b/', '$1 = false', $part);
            $part = preg_replace('/(' . $boolCol . ')\s*(?:!=|<>)\s*1\b/', '$1 = false', $part);
            $part = preg_replace('/(' . $boolCol . ')\s*(?:!=|<>)\s*0\b/', '$1 = true', $part);
            $part = preg_replace('/\bLIKE\b/', 'ILIKE', $part);
            $parts2[$i] = $part;
        }
        return implode('', $parts2);
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function fetchColumn(string $sql, array $params = [], int $col = 0): mixed
    {
        return self::query($sql, $params)->fetchColumn($col);
    }

    public static function execute(string $sql, array $params = []): int
    {
        return self::query($sql, $params)->rowCount();
    }

    public static function insert(string $table, array $data): string
    {
        if (!isset($data['id'])) {
            $data['id'] = self::cuid();
        }
        $existingCols = self::getTableColumns($table);
        if (!empty($existingCols)) {
            $data = array_intersect_key($data, array_flip($existingCols));
        }
        $isPg = self::getDriver() === 'pgsql';
        $q = $isPg ? '"' : '`';
        $cols = array_map(fn($c) => "{$q}{$c}{$q}", array_keys($data));
        $placeholders = array_fill(0, count($data), '?');
        $sql = sprintf(
            "INSERT INTO {$q}%s{$q} (%s) VALUES (%s)",
            $table,
            implode(', ', $cols),
            implode(', ', $placeholders)
        );
        $vals = array_map(function ($v) use ($isPg) {
            if (is_bool($v)) return $isPg ? $v : ($v ? 1 : 0);
            if (is_array($v) || is_object($v)) return json_encode($v, JSON_UNESCAPED_UNICODE);
            return $v;
        }, array_values($data));
        self::query($sql, $vals);
        return (string)$data['id'];
    }

    public static function updateById(string $table, string $id, array $data): int
    {
        if (empty($data)) return 0;
        $existingCols = self::getTableColumns($table);
        if (!empty($existingCols)) {
            $data = array_intersect_key($data, array_flip($existingCols));
        }
        if (empty($data)) return 0;
        $isPg = self::getDriver() === 'pgsql';
        $q = $isPg ? '"' : '`';
        $sets = [];
        $vals = [];
        foreach ($data as $k => $v) {
            $sets[] = "{$q}{$k}{$q} = ?";
            if (is_bool($v)) $vals[] = $isPg ? $v : ($v ? 1 : 0);
            elseif (is_array($v) || is_object($v)) $vals[] = json_encode($v, JSON_UNESCAPED_UNICODE);
            else $vals[] = $v;
        }
        $vals[] = $id;
        $sql = sprintf("UPDATE {$q}%s{$q} SET %s WHERE {$q}id{$q} = ?", $table, implode(', ', $sets));
        return self::execute($sql, $vals);
    }

    public static function beginTransaction(): void
    {
        self::getConnection()->beginTransaction();
    }

    public static function commit(): void
    {
        if (self::getConnection()->inTransaction()) {
            self::getConnection()->commit();
        }
    }

    public static function rollBack(): void
    {
        if (self::getConnection()->inTransaction()) {
            self::getConnection()->rollBack();
        }
    }

    public static function cuid(): string
    {
        return 'c' . base_convert((string)(int)(microtime(true) * 1000), 10, 36) . bin2hex(random_bytes(8));
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s.000');
    }

    public static function toIso(?string $dt): ?string
    {
        if ($dt === null || $dt === '') return null;
        return str_replace(' ', 'T', substr($dt, 0, 23)) . 'Z';
    }
}
