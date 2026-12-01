<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
$me = require_supervisor();
if (is_post()) {
    check_csrf();
    $old = (string)P('old'); $new = (string)P('new');
    if (!password_verify($old, (string)$me['pin_hash'])) fail('/m/me.php', 'PIN เดิมไม่ถูกต้อง');
    if (!preg_match('/^\d{6}$/', $new)) fail('/m/me.php', 'PIN ใหม่ต้องเป็นตัวเลข 6 หลัก');
    q('UPDATE employees SET pin_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $me['id']]);
    audit($me['name'], 'เปลี่ยน PIN ตัวเอง');
    flash('ok', 'เปลี่ยน PIN แล้ว');
    go('/m/me.php');
}
m_head('บัญชี'); ?>
<div class="mpad">
  <?= flash_html() ?>
  <div class="card"><b><?= h($me['name']) ?></b><div class="sm mut"><?= h($me['position']) ?> · <?= h($me['phone']) ?></div>
    <div class="sm" style="margin-top:8px">สิทธิ์รับ Advance: <?= $me['can_advance'] ? 'มี' : 'ไม่มี' ?></div></div>
  <h2>เปลี่ยน PIN</h2>
  <form method="post" class="card" style="display:grid;gap:10px"><?= csrf() ?>
    <label>PIN เดิม<input name="old" type="password" inputmode="numeric" maxlength="6" required></label>
    <label>PIN ใหม่ (6 หลัก)<input name="new" type="password" inputmode="numeric" maxlength="6" required></label>
    <button class="btn">บันทึก PIN ใหม่</button>
  </form>
  <p class="sm mut" style="margin-top:16px">เพิ่มลงหน้าจอโฮม: ใน Safari กดปุ่มแชร์ → "เพิ่มไปยังหน้าจอโฮม" · ใน Chrome กดเมนู ⋮ → "เพิ่มลงในหน้าจอหลัก"</p>
  <a class="btn full" href="<?= url('/logout.php') ?>" style="margin-top:8px">ออกจากระบบ</a>
</div>
<?php m_foot('me');
