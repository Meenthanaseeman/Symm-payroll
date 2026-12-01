<?php
// One-time setup: creates the tables, settings and (optionally) sample data.
date_default_timezone_set('Asia/Bangkok');
$CONFIG = require __DIR__ . '/config.php';
require_once __DIR__ . '/inc/dates.php';
require_once __DIR__ . '/inc/schema.php';

$msg = ''; $err = ''; $creds = null;
// XAMPP: create the database if it does not exist yet (on shared hosting it is created in the control panel)
try {
    $srv = new PDO("mysql:host={$CONFIG['db_host']};charset=utf8mb4", $CONFIG['db_user'], $CONFIG['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $srv->exec("CREATE DATABASE IF NOT EXISTS `{$CONFIG['db_name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (Throwable $e) { /* no permission to create databases: it must already exist */ }

require_once __DIR__ . '/inc/core.php';
require_once __DIR__ . '/inc/seed.php';

try { db(); } catch (Throwable $e) { $err = 'เชื่อมต่อฐานข้อมูลไม่ได้: ' . $e->getMessage() . ' — ตรวจค่าใน config.php'; }

$installed = false;
if (!$err) { try { $installed = (int)val('SELECT COUNT(*) FROM admins') > 0; } catch (Throwable $e) { $installed = false; } }

if (!$err && is_post()) {
    check_csrf();
    $reset = P('action') === 'reset';
    $wipe = P('action') === 'wipe';
    if ($installed && !$reset && !$wipe) { $err = 'ติดตั้งไปแล้ว'; }
    elseif (($reset || $wipe) && (!($u = current_user()) || !$u['is_admin'])) { $err = 'ต้องเข้าระบบเป็นแอดมินก่อนล้างข้อมูล'; }
    elseif ($wipe) {
        // drop everything and go back to the install form, to start real use without sample data
        foreach (all('SHOW TABLES') as $t) db()->exec('DROP TABLE IF EXISTS `' . array_values($t)[0] . '`');
        foreach (glob(__DIR__ . '/uploads/*') as $f) if (is_file($f) && basename($f) !== '.htaccess') unlink($f);
        $_SESSION = []; session_regenerate_id(true);
        $installed = false; $msg = 'ล้างข้อมูลทั้งหมดแล้ว ตั้งบัญชีแอดมินเพื่อเริ่มใช้จริง';
    }
    else {
        try {
            if ($reset) {
                foreach (all('SHOW TABLES') as $t) db()->exec('DROP TABLE IF EXISTS `' . array_values($t)[0] . '`');
                foreach (glob(__DIR__ . '/uploads/*') as $f) if (is_file($f) && basename($f) !== '.htaccess') unlink($f);
                session_destroy();
            }
            foreach (array_filter(array_map('trim', explode(';', SCHEMA))) as $sql) db()->exec($sql);
            foreach (SETTING_DEFS as $i => [$k, $v, $l, $g]) q('REPLACE INTO settings (skey, value, label, grp, ord) VALUES (?,?,?,?,?)', [$k, $v, $l, $g, $i]);
            if (P('demo', '') === '1' || $reset) {
                tx(fn() => seed_demo());
                $creds = true;
            } else {
                $phone = preg_replace('/\D/', '', (string)P('phone')); $pin = (string)P('pin');
                if (strlen($phone) < 9 || !preg_match('/^\d{6}$/', $pin)) throw new Exception('ใส่เบอร์โทรและ PIN 6 หลักของแอดมิน');
                q('INSERT INTO admins (name, phone, pin_hash) VALUES (?,?,?)', [P('name') ?: 'แอดมิน', $phone, password_hash($pin, PASSWORD_DEFAULT)]);
                $cur = current_period(); ensure_period(prev_period($cur)); ensure_period($cur);
                audit('ระบบ', 'ติดตั้งระบบ (ไม่มีข้อมูลตัวอย่าง)');
            }
            $installed = true; $msg = 'ติดตั้งเรียบร้อย';
        } catch (Throwable $e) { $err = $e->getMessage(); }
    }
}
?><!DOCTYPE html>
<html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>ติดตั้งระบบค่าแรง</title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css"></head>
<body><div class="m"><div class="mpad">
<h1 style="margin-top:28px">ติดตั้งระบบค่าแรง</h1>
<?php if ($err): ?><div class="err"><?= h($err) ?></div><?php endif; ?>
<?php if ($msg): ?><div class="note"><?= h($msg) ?></div><?php endif; ?>
<?php if ($creds): ?>
  <div class="card"><h3>ข้อมูลเข้าระบบ (ทดลอง)</h3>
    <p><b>แอดมิน:</b> เบอร์ <?= DEMO_ADMIN[1] ?> · PIN <?= DEMO_ADMIN[2] ?></p>
    <p><b>หัวหน้างาน:</b> PIN <?= DEMO_SUP_PIN ?><br>สมศักดิ์ 0811111111 · วิชัย 0822222222 · Somphone 0833333333</p>
    <p class="sm mut">เปลี่ยน PIN ได้ที่หน้าลูกจ้าง (หัวหน้า) และหน้าตั้งค่า (แอดมิน)</p></div>
<?php endif; ?>
<?php if ($installed): ?>
  <p><a class="btn y full" href="index.php">ไปหน้าเข้าระบบ</a></p>
  <details style="margin-top:24px"><summary class="mut">ล้างข้อมูลทั้งหมดแล้วเริ่มใหม่ด้วยข้อมูลตัวอย่าง</summary>
    <form method="post" style="margin-top:10px"><?= csrf() ?><input type="hidden" name="action" value="reset">
      <p class="sm">ต้องเข้าระบบเป็นแอดมินก่อน ข้อมูลทั้งหมดจะหายและกู้คืนไม่ได้</p>
      <button class="btn red" onclick="return confirm('ลบข้อมูลทั้งหมดแล้วสร้างข้อมูลตัวอย่างใหม่?')">รีเซ็ตเป็นข้อมูลตัวอย่าง</button></form></details>
  <details style="margin-top:12px"><summary class="mut">ล้างทั้งหมดเพื่อเริ่มใช้จริง (ไม่มีข้อมูลตัวอย่าง)</summary>
    <form method="post" style="margin-top:10px"><?= csrf() ?><input type="hidden" name="action" value="wipe">
      <p class="sm">ต้องเข้าระบบเป็นแอดมินก่อน ข้อมูลทั้งหมดจะหายและกู้คืนไม่ได้ แล้วจะกลับมาหน้าตั้งบัญชีแอดมิน</p>
      <button class="btn red" onclick="return confirm('ลบข้อมูลทั้งหมดเพื่อเริ่มใช้จริง?')">ล้างทั้งหมด</button></form></details>
<?php elseif (!$err || is_post()): ?>
  <form method="post" class="card" style="display:grid;gap:12px"><?= csrf() ?>
    <label style="display:flex;gap:8px;align-items:center;color:var(--ink)"><input type="checkbox" name="demo" value="1" <?= $msg ? '' : 'checked' ?> style="min-height:0;width:22px;height:22px"> ใส่ข้อมูลตัวอย่าง (แนะนำสำหรับทดลอง)</label>
    <p class="sm mut" style="margin:0">ถ้าไม่ใส่ข้อมูลตัวอย่าง ให้ตั้งบัญชีแอดมินด้านล่าง</p>
    <label>ชื่อแอดมิน<input name="name" value="แอดมิน"></label>
    <label>เบอร์โทรแอดมิน<input name="phone" inputmode="numeric"></label>
    <label>PIN 6 หลัก<input name="pin" inputmode="numeric" maxlength="6"></label>
    <button class="btn y">ติดตั้ง</button>
  </form>
<?php endif; ?>
</div></div></body></html>
