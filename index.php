<?php
require __DIR__ . '/inc/core.php';
require __DIR__ . '/inc/layout.php';

try { if (!(int)val('SELECT COUNT(*) FROM admins')) go('/install.php'); } catch (Throwable $e) { go('/install.php'); }

if ($u = current_user()) go($u['is_admin'] ? '/admin/today.php' : '/m/index.php');

if (is_post()) {
    check_csrf();
    $phone = preg_replace('/\D/', '', (string)P('phone'));
    $pin = (string)P('pin');
    $fails = (int)val('SELECT COUNT(*) FROM login_attempts WHERE phone = ? AND at > ?', [$phone, date('Y-m-d H:i:s', time() - 900)]);
    if ($fails >= 5) fail('/index.php', 'ใส่ PIN ผิดหลายครั้ง รอ 15 นาทีแล้วลองใหม่');
    $a = one('SELECT * FROM admins WHERE phone = ?', [$phone]);
    $e = $a ? null : one("SELECT * FROM employees WHERE phone = ? AND role = 'supervisor' AND status = 'active' AND pin_hash IS NOT NULL", [$phone]);
    $row = $a ?: $e;
    if (!$row || !password_verify($pin, $row['pin_hash'])) {
        q('INSERT INTO login_attempts (phone, at) VALUES (?,?)', [$phone, stamp()]);
        fail('/index.php', 'เบอร์โทรหรือ PIN ไม่ถูกต้อง');
    }
    q('DELETE FROM login_attempts WHERE phone = ?', [$phone]);
    session_regenerate_id(true);
    $_SESSION['uid'] = ($a ? 'a:' : 'e:') . $row['id'];
    audit($row['name'], 'เข้าระบบ');
    go($a ? '/admin/today.php' : '/m/index.php');
}

page_head('เข้าระบบ'); ?>
<div class="m"><div class="mpad">
  <h1 style="margin-top:40px">ระบบเช็คชื่อและค่าแรง</h1>
  <p class="mut">เข้าระบบด้วยเบอร์โทรและ PIN 6 หลัก</p>
  <?= flash_html() ?>
  <form method="post" class="card" style="display:grid;gap:12px"><?= csrf() ?>
    <label>เบอร์โทร<input name="phone" inputmode="numeric" autocomplete="username" required></label>
    <label>PIN<input name="pin" type="password" inputmode="numeric" maxlength="6" autocomplete="current-password" required></label>
    <button class="btn y">เข้าระบบ</button>
  </form>
  <p class="xs mut" style="margin-top:16px">หัวหน้างานจะเข้าหน้าเช็คชื่อบนมือถือ แอดมินจะเข้าหน้าจัดการ · ลืม PIN ให้แอดมินตั้งใหม่ให้</p>
</div></div>
</body></html>
