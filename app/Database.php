<?php
declare(strict_types=1);

class Database
{
    private static ?PDO $pdo = null;

    public static function getConnection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $cfg = require __DIR__ . '/../config/database.php';
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'],
            $cfg['port'],
            $cfg['database'],
            $cfg['charset']
        );
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        if (!empty($cfg['ssl']) && defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        }
        self::$pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
        return self::$pdo;
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::getConnection()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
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
        $cols = array_map(fn($c) => "`$c`", array_keys($data));
        $placeholders = array_fill(0, count($data), '?');
        $sql = sprintf(
            "INSERT INTO `%s` (%s) VALUES (%s)",
            $table,
            implode(', ', $cols),
            implode(', ', $placeholders)
        );
        $vals = array_map(function ($v) {
            if (is_bool($v)) return $v ? 1 : 0;
            if (is_array($v) || is_object($v)) return json_encode($v, JSON_UNESCAPED_UNICODE);
            return $v;
        }, array_values($data));
        self::query($sql, $vals);
        return (string)$data['id'];
    }

    public static function updateById(string $table, string $id, array $data): int
    {
        if (empty($data)) return 0;
        $sets = [];
        $vals = [];
        foreach ($data as $k => $v) {
            $sets[] = "`$k` = ?";
            if (is_bool($v)) $vals[] = $v ? 1 : 0;
            elseif (is_array($v) || is_object($v)) $vals[] = json_encode($v, JSON_UNESCAPED_UNICODE);
            else $vals[] = $v;
        }
        $vals[] = $id;
        $sql = sprintf("UPDATE `%s` SET %s WHERE `id` = ?", $table, implode(', ', $sets));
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
