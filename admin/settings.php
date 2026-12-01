<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
$me = require_admin();
$self = '/admin/settings.php';

if (is_post()) {
    check_csrf();
    $a = P('action');
    if ($a === 'settings') {
        $changed = [];
        foreach (all('SELECT skey, value FROM settings') as $s) {
            $v = $_POST['s_' . $s['skey']] ?? null;
            if ($v !== null && trim($v) !== $s['value']) { q('UPDATE settings SET value = ? WHERE skey = ?', [trim($v), $s['skey']]); $changed[] = "{$s['skey']}: {$s['value']} → " . trim($v); }
        }
        if ($changed) audit($me['name'], 'แก้ตั้งค่า ' . implode(', ', $changed));
        flash('ok', 'บันทึกตั้งค่าแล้ว');
    } elseif ($a === 'holiday') {
        q('REPLACE INTO holidays VALUES (?,?)', [P('date'), P('name')]);
        audit($me['name'], 'เพิ่มวันหยุด ' . P('date') . ' ' . P('name'));
    } elseif ($a === 'delholiday') {
        q('DELETE FROM holidays WHERE date = ?', [P('date')]);
    } elseif ($a === 'site') {
        if ((int)P('id')) q('UPDATE sites SET name = ?, project = ?, extra_allowance = ?, active = ? WHERE id = ?', [P('name'), P('project'), PN('extra_allowance'), P('active') ? 1 : 0, (int)P('id')]);
        else q('INSERT INTO sites (name, project, extra_allowance) VALUES (?,?,?)', [P('name'), P('project'), PN('extra_allowance')]);
        audit($me['name'], 'บันทึกไซต์ ' . P('name'));
    } elseif ($a === 'mypin') {
        $row = one('SELECT * FROM admins WHERE id = ?', [$me['id']]);
        if (!password_verify((string)P('old'), $row['pin_hash'])) fail($self, 'PIN เดิมไม่ถูกต้อง');
        if (!preg_match('/^\d{6}$/', (string)P('new'))) fail($self, 'PIN ใหม่ต้องเป็นตัวเลข 6 หลัก');
        q('UPDATE admins SET pin_hash = ? WHERE id = ?', [password_hash(P('new'), PASSWORD_DEFAULT), $me['id']]);
        audit($me['name'], 'เปลี่ยน PIN แอดมิน');
        flash('ok', 'เปลี่ยน PIN แล้ว');
    } elseif ($a === 'admin') {
        $phone = preg_replace('/\D/', '', (string)P('phone'));
        if (strlen($phone) < 9 || !preg_match('/^\d{6}$/', (string)P('pin'))) fail($self, 'ใส่เบอร์โทรและ PIN 6 หลัก');
        if (val('SELECT 1 FROM admins WHERE phone = ?', [$phone])) fail($self, 'มีแอดมินเบอร์นี้แล้ว');
        q('INSERT INTO admins (name, phone, pin_hash) VALUES (?,?,?)', [P('name') ?: 'แอดมิน', $phone, password_hash(P('pin'), PASSWORD_DEFAULT)]);
        audit($me['name'], 'เพิ่มแอดมิน ' . P('name'));
    }
    go($self);
}

$rows = all('SELECT * FROM settings ORDER BY ord');
$groups = array_unique(array_column($rows, 'grp'));
$hols = all('SELECT * FROM holidays ORDER BY date');
$sites = all('SELECT * FROM sites ORDER BY active DESC, name');
$admins = all('SELECT id, name, phone FROM admins ORDER BY id');

a_head('ตั้งค่า', 'settings'); ?>
<h1>ตั้งค่า</h1>
<p class="mut">ตัวเลขทุกตัวที่ระบบใช้ แก้แล้วมีผลกับงวดที่ยังไม่ปิด งวดที่อนุมัติแล้วไม่เปลี่ยนตาม · ทุกการแก้บันทึกในประวัติ</p>
<form method="post"><?= csrf() ?><input type="hidden" name="action" value="settings">
  <?php foreach ($groups as $g): ?><h2><?= h($g) ?></h2><div class="grid2">
    <?php foreach (array_filter($rows, fn($r) => $r['grp'] === $g) as $r): ?><label><?= h($r['label']) ?><input name="s_<?= h($r['skey']) ?>" value="<?= h($r['value']) ?>"></label><?php endforeach; ?>
  </div><?php endforeach; ?>
  <button class="btn y" style="margin-top:18px">บันทึกตั้งค่า</button>
</form>

<h2>วันหยุดนักขัตฤกษ์</h2>
<table><tbody><?php foreach ($hols as $x): ?><tr><td><?= th_date($x['date']) ?></td><td><?= h($x['name']) ?></td><td><?= btn_form($self, ['action' => 'delholiday', 'date' => $x['date']], 'ลบ') ?></td></tr><?php endforeach; ?></tbody></table>
<form method="post" class="row panel" style="margin-top:8px"><?= csrf() ?><input type="hidden" name="action" value="holiday">
  <label>วันที่<input type="date" name="date" required></label><label>ชื่อ<input name="name" required></label><button class="btn">เพิ่มวันหยุด</button></form>

<h2>ไซต์งาน</h2>
<?php foreach ($sites as $s): ?>
  <form method="post" class="row" style="padding:6px 0;border-bottom:1px solid var(--line)"><?= csrf() ?><input type="hidden" name="action" value="site"><input type="hidden" name="id" value="<?= $s['id'] ?>">
    <input name="name" value="<?= h($s['name']) ?>"><input name="project" value="<?= h($s['project']) ?>" placeholder="โครงการ">
    <label>เบี้ยเลี้ยงพิเศษ/วัน<input name="extra_allowance" type="number" value="<?= nf($s['extra_allowance']) ?>" style="width:100px"></label>
    <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="active" value="1" <?= $s['active'] ? 'checked' : '' ?> style="min-height:0">ใช้งาน</label>
    <button class="btn sm">บันทึก</button></form>
<?php endforeach; ?>
<form method="post" class="row panel" style="margin-top:8px"><?= csrf() ?><input type="hidden" name="action" value="site">
  <input name="name" placeholder="ชื่อไซต์ใหม่" required><input name="project" placeholder="โครงการ">
  <label>เบี้ยเลี้ยงพิเศษ<input name="extra_allowance" type="number" value="0" style="width:100px"></label><button class="btn">เพิ่มไซต์</button></form>

<h2>บัญชีแอดมิน</h2>
<table><tbody><?php foreach ($admins as $x): ?><tr><td><?= h($x['name']) ?></td><td><?= h($x['phone']) ?></td></tr><?php endforeach; ?></tbody></table>
<div class="grid2" style="margin-top:8px;align-items:start">
  <form method="post" class="panel" style="display:grid;gap:8px"><?= csrf() ?><input type="hidden" name="action" value="mypin">
    <h3>เปลี่ยน PIN ของฉัน</h3>
    <label>PIN เดิม<input name="old" type="password" inputmode="numeric" maxlength="6" required></label>
    <label>PIN ใหม่ 6 หลัก<input name="new" type="password" inputmode="numeric" maxlength="6" required></label>
    <button class="btn">เปลี่ยน PIN</button></form>
  <form method="post" class="panel" style="display:grid;gap:8px"><?= csrf() ?><input type="hidden" name="action" value="admin">
    <h3>+ เพิ่มแอดมิน</h3>
    <label>ชื่อ<input name="name" required></label><label>เบอร์โทร<input name="phone" inputmode="numeric" required></label>
    <label>PIN 6 หลัก<input name="pin" inputmode="numeric" maxlength="6" required></label>
    <button class="btn">เพิ่มแอดมิน</button></form>
</div>
<p class="sm mut" style="margin-top:20px">รีเซ็ตกลับเป็นข้อมูลตัวอย่าง: เปิด <a href="<?= url('/install.php') ?>">install.php</a> (ลบข้อมูลทั้งหมด)</p>
<?php a_foot();
