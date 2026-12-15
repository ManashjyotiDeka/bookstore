<?php
defined('APP_ROOT') || exit;

/** Shared PDO connection (real prepared statements, utf8mb4, exceptions). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        config('db.host', 'localhost'), (int) config('db.port', 3306), config('db.name'));
    try {
        $pdo = new PDO($dsn, (string) config('db.user'), (string) config('db.pass'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);
    } catch (PDOException $e) {
        // Never echo the DSN / password.
        error_log('DB connection failed: ' . $e->getMessage());
        http_response_code(503);
        exit('The site is temporarily unavailable. Please try again in a few minutes.');
    }
    $offset = (new DateTime('now'))->format('P');
    $pdo->exec("SET time_zone = '" . $offset . "'");
    return $pdo;
}

/** Run a prepared query and return the statement. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $positional = array_values($params) === $params;
    foreach ($params as $k => $v) {
        $type = is_int($v) ? PDO::PARAM_INT : (is_null($v) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        if (is_bool($v)) { $v = (int) $v; $type = PDO::PARAM_INT; }
        if (is_float($v)) { $v = (string) $v; }
        $st->bindValue($positional ? $k + 1 : ':' . ltrim((string) $k, ':'), $v, $type);
    }
    $st->execute();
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

/** Escape LIKE wildcards in user search text. */
function like(string $s): string
{
    return '%' . addcslashes($s, '%_\\') . '%';
}

/**
 * Build "a IN (?,?,?)" safely.
 * @return array{0:string,1:array}
 */
function in_list(array $values): array
{
    $values = array_values($values);
    if (!$values) {
        return ['(NULL)', []];
    }
    return ['(' . implode(',', array_fill(0, count($values), '?')) . ')', $values];
}
