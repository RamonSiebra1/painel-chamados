<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = cfg('db');
    $opts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    if (($c['driver'] ?? 'sqlite') === 'mysql') {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int)($c['port'] ?? 3306), $c['database']);
        $pdo = new PDO($dsn, $c['username'], $c['password'], $opts);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    } else {
        $file = $c['sqlite'];
        $dir = dirname($file);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $file, null, null, $opts);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
    }
    return $pdo;
}

function db_driver(): string
{
    return (cfg('db')['driver'] ?? 'sqlite') === 'mysql' ? 'mysql' : 'sqlite';
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function q_one(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function q_val(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function q_insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (:' . implode(',:', $cols) . ')';
    q($sql, $data);
    return (int)db()->lastInsertId();
}

function q_update(string $table, int $id, array $data): void
{
    if (!$data) {
        return;
    }
    $sets = [];
    $params = ['__id' => $id];
    foreach ($data as $k => $v) {
        $sets[] = "$k = :$k";
        $params[$k] = $v;
    }
    q('UPDATE ' . $table . ' SET ' . implode(', ', $sets) . ' WHERE id = :__id', $params);
}

/** Verifica se o banco já foi instalado */
function db_instalado(): bool
{
    try {
        q_val('SELECT COUNT(*) FROM usuarios');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}
