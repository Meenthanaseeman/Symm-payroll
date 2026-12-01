<?php
date_default_timezone_set('Asia/Bangkok');
$CONFIG = require __DIR__ . '/../config.php';

function db(): PDO {
    static $pdo = null;
    global $CONFIG;
    if ($pdo) return $pdo;
    $dsn = "mysql:host={$CONFIG['db_host']};dbname={$CONFIG['db_name']};charset=utf8mb4";
    $pdo = new PDO($dsn, $CONFIG['db_user'], $CONFIG['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function one(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r === false ? null : $r; }
function val(string $sql, array $p = []) { $r = q($sql, $p)->fetchColumn(); return $r === false ? null : $r; }
function run(string $sql, array $p = []): int { return q($sql, $p)->rowCount(); }
function insert(string $sql, array $p = []): int { q($sql, $p); return (int)db()->lastInsertId(); }
function tx(callable $fn) {
    $d = db();
    $d->beginTransaction();
    try { $r = $fn(); $d->commit(); return $r; }
    catch (Throwable $e) { if ($d->inTransaction()) $d->rollBack(); throw $e; }
}
function audit(string $who, string $action): void { q('INSERT INTO audit_log (at, who, action) VALUES (?,?,?)', [stamp(), $who, $action]); }
