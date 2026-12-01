<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/dates.php';

// ---------- base URL (works in /payroll on XAMPP and at the web root on InfinityFree) ----------
function base_url(): string {
    static $b = null;
    if ($b !== null) return $b;
    $app = str_replace('\\', '/', realpath(__DIR__ . '/..'));
    $file = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME']));
    $rel = substr($file, strlen($app));                 // e.g. /m/site.php
    $script = $_SERVER['SCRIPT_NAME'];                  // e.g. /payroll/m/site.php
    $b = rtrim(substr($script, 0, strlen($script) - strlen($rel)), '/');
    return $b;
}
function url(string $path = '/'): string { return base_url() . $path; }
function go(string $path): never { header('Location: ' . url($path)); exit; }

// ---------- output helpers ----------
function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function fm($n): string { return number_format((float)$n, 2); }
function f0($n): string { return number_format(round((float)$n)); }
function r2($n): float { return round((float)$n, 2); }
function nf($n): string { $n = (float)$n; return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.'); }

// ---------- session, flash, CSRF ----------
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_name('payroll_sid');
    session_start();
}
function flash(string $type, string $msg): void { $_SESSION['flash'][$type] = $msg; }
function take_flash(string $type): ?string { $m = $_SESSION['flash'][$type] ?? null; unset($_SESSION['flash'][$type]); return $m; }
function fail(string $path, string $msg): never { flash('err', $msg); go($path); }
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf(): string { return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">'; }
function is_post(): bool { return $_SERVER['REQUEST_METHOD'] === 'POST'; }
function check_csrf(): void {
    if (!hash_equals(csrf_token(), (string)($_POST['_csrf'] ?? ''))) { http_response_code(400); exit('ฟอร์มหมดอายุ กรุณากลับไปหน้าเดิมแล้วลองใหม่'); }
}
function P(string $k, $d = '') { $v = $_POST[$k] ?? $d; return is_string($v) ? trim($v) : $v; }
function PN(string $k): float { return (float)($_POST[$k] ?? 0); }
function G(string $k, $d = '') { $v = $_GET[$k] ?? $d; return is_string($v) ? trim($v) : $d; }

// ---------- settings ----------
function setting(string $k): ?string { static $c = null; if ($c === null) { $c = []; foreach (all('SELECT skey, value FROM settings') as $r) $c[$r['skey']] = $r['value']; } return $c[$k] ?? null; }
function num(string $k): float { return (float)(setting($k) ?? 0); }
function cutoff(): int { return (int)(num('cutoff_day') ?: 25); }
function current_period(): string { return period_of(today(), cutoff()); }

function ensure_period(string $id): array {
    $p = one('SELECT * FROM periods WHERE id = ?', [$id]);
    if (!$p) {
        $r = period_range($id, cutoff());
        $pay = sprintf('%s-%02d', $id, (int)(num('pay_day') ?: 28));
        q('INSERT IGNORE INTO periods (id, start_date, end_date, pay_date) VALUES (?,?,?,?)', [$id, $r['start'], $r['end'], $pay]);
        $p = one('SELECT * FROM periods WHERE id = ?', [$id]);
    }
    return $p;
}
function period_locked(string $id): bool { return in_array(val('SELECT status FROM periods WHERE id = ?', [$id]), ['approved', 'paid'], true); }

function is_holiday(string $d): bool {
    static $h = null;
    if ($h === null) { $h = []; foreach (all('SELECT date FROM holidays') as $r) $h[$r['date']] = true; }
    return weekday($d) === (int)num('weekly_off_day') || isset($h[$d]);
}
function holiday_name(string $d): ?string {
    $n = val('SELECT name FROM holidays WHERE date = ?', [$d]);
    return $n ?: (weekday($d) === (int)num('weekly_off_day') ? 'วันหยุดประจำสัปดาห์' : null);
}
function terms_on(int $emp, string $date): ?array {
    return one('SELECT * FROM employee_terms WHERE employee_id = ? AND effective_from <= ? ORDER BY effective_from DESC, id DESC LIMIT 1', [$emp, $date]);
}
function employee(int $id): ?array { return one('SELECT * FROM employees WHERE id = ?', [$id]); }

// Can supervisors still change this date? enforce_time = 0 keeps everything open for trying the demo.
function day_state(string $date, ?array $sd = null): array {
    if (period_locked(period_of($date, cutoff()))) return ['locked' => true, 'why' => 'ปิดงวดแล้ว'];
    if ((int)num('enforce_time') !== 1) return ['locked' => false, 'late' => false];
    $t = today(); $now = now_time();
    if ($date > $t) return ['locked' => true, 'why' => 'ยังไม่ถึงวันนี้'];
    if ($date < $t || $now >= setting('day_close')) return ['locked' => true, 'why' => 'เลย ' . setting('day_close') . ' แล้ว ต้องให้แอดมินแก้ให้'];
    return ['locked' => false, 'late' => empty($sd['confirmed_at']) && $now >= setting('morning_close')];
}

// ---------- login ----------
function current_user(): ?array {
    $u = $_SESSION['uid'] ?? null;
    if (!$u) return null;
    [$t, $id] = explode(':', $u) + [null, null];
    if ($t === 'a') { $a = one('SELECT id, name, phone FROM admins WHERE id = ?', [(int)$id]); return $a ? $a + ['is_admin' => true] : null; }
    $e = employee((int)$id);
    return $e && $e['role'] === 'supervisor' && $e['status'] === 'active' ? $e + ['is_admin' => false] : null;
}
function require_admin(): array { $u = current_user(); if (!$u || !$u['is_admin']) go('/index.php'); return $u; }
function require_supervisor(): array { $u = current_user(); if (!$u || $u['is_admin']) go('/index.php'); return $u; }
