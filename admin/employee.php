<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
require __DIR__ . '/../inc/payroll.php';
$me = require_admin();
$id = (int)(G('id') ?: P('id'));

if (is_post()) {
    check_csrf();
    $a = P('action');
    $back = '/admin/employee.php?id=' . $id;
    if ($a === 'save') {
        $n = fn($k) => P($k) === '' ? null : P($k);
        $phone = preg_replace('/\D/', '', (string)P('phone')) ?: null;
        if ($phone && val('SELECT 1 FROM employees WHERE phone = ? AND id <> ?', [$phone, $id])) fail($back, 'เบอร์โทรนี้มีลูกจ้างคนอื่นใช้แล้ว');
        $vals = [P('name'), $n('nickname'), $phone, $n('position'), P('role') === 'supervisor' ? 'supervisor' : 'worker', P('can_advance') ? 1 : 0,
                 P('pay_type') === 'monthly' ? 'monthly' : 'daily', in_array(P('tax_type'), ['sso', 'wht', 'none'], true) ? P('tax_type') : 'sso',
                 $n('sso_registered_on'), $n('id_number'), $n('bank'), $n('account_no'), $n('account_name'), (int)P('payee_id') ?: null, $n('mou_expiry'), $n('start_date'),
                 (int)P('sick_used_opening'), (int)P('personal_used_opening')];
        if (P('name') === '') fail($back, 'ใส่ชื่อก่อน');
        if ($id) q('UPDATE employees SET name=?, nickname=?, phone=?, position=?, role=?, can_advance=?, pay_type=?, tax_type=?, sso_registered_on=?, id_number=?, bank=?, account_no=?, account_name=?, payee_id=?, mou_expiry=?, start_date=?, sick_used_opening=?, personal_used_opening=? WHERE id = ?', array_merge($vals, [$id]));
        else $id = insert("INSERT INTO employees (name, nickname, phone, position, role, can_advance, pay_type, tax_type, sso_registered_on, id_number, bank, account_no, account_name, payee_id, mou_expiry, start_date, sick_used_opening, personal_used_opening, opening_year, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'active')", array_merge($vals, [(int)date('Y')]));
        if (!(int)P('payee_id')) q('UPDATE employees SET payee_id = ? WHERE id = ?', [$id, $id]);
        $rate = PN('rate'); $allow = PN('allowance'); $monthly = PN('monthly');
        $cur = one('SELECT * FROM employee_terms WHERE employee_id = ? ORDER BY effective_from DESC, id DESC LIMIT 1', [$id]);
        if (($rate || $monthly) && (!$cur || (float)$cur['rate'] !== $rate || (float)$cur['allowance'] !== $allow || (float)$cur['monthly'] !== $monthly))
            q('INSERT INTO employee_terms (employee_id, effective_from, rate, allowance, monthly) VALUES (?,?,?,?,?)', [$id, P('effective_from') ?: today(), $rate, $allow, $monthly]);
        $hasTerms = val('SELECT 1 FROM employee_terms WHERE employee_id = ?', [$id]);
        if ($hasTerms && (P('account_no') !== '' || (int)P('payee_id'))) q('UPDATE employees SET needs_setup = 0 WHERE id = ?', [$id]);
        audit($me['name'], 'บันทึกข้อมูลลูกจ้าง ' . P('name'));
        flash('ok', 'บันทึกแล้ว');
    } elseif ($a === 'pin') {
        if (!preg_match('/^\d{6}$/', (string)P('pin'))) fail($back, 'PIN ต้องเป็นตัวเลข 6 หลัก');
        q('UPDATE employees SET pin_hash = ? WHERE id = ?', [password_hash(P('pin'), PASSWORD_DEFAULT), $id]);
        audit($me['name'], "ตั้ง PIN ใหม่ให้ลูกจ้าง #$id");
        flash('ok', 'ตั้ง PIN แล้ว แจ้งหัวหน้าคนนี้ให้เข้าระบบด้วยเบอร์โทร + PIN ใหม่');
    } elseif ($a === 'resign') {
        if (!P('end_date')) fail($back, 'ใส่วันทำงานวันสุดท้าย');
        q("UPDATE employees SET status = 'resigned', end_date = ? WHERE id = ?", [P('end_date'), $id]);
        audit($me['name'], "ลูกจ้าง #$id ลาออก วันสุดท้าย " . P('end_date'));
    } elseif ($a === 'rehire') {
        q("UPDATE employees SET status = 'active', end_date = NULL, start_date = ? WHERE id = ?", [P('start_date') ?: today(), $id]);
        audit($me['name'], "ลูกจ้าง #$id กลับเข้าทำงาน");
    }
    go('/admin/employee.php?id=' . $id);
}

$e = $id ? employee($id) : null;
$isNew = !$e;
if ($isNew) $e = ['id' => 0, 'role' => 'worker', 'pay_type' => 'daily', 'tax_type' => 'sso', 'start_date' => today(), 'sick_used_opening' => 0, 'personal_used_opening' => 0, 'status' => 'active', 'needs_setup' => 0, 'can_advance' => 0, 'payee_id' => null];
$t = $isNew ? null : terms_on($id, '9999-12-31');
$hist = $isNew ? [] : all('SELECT * FROM employee_terms WHERE employee_id = ? ORDER BY effective_from DESC, id DESC', [$id]);
$others = all("SELECT id, name FROM employees WHERE status = 'active' AND id <> ? ORDER BY id", [$id]);
$inst = $isNew ? [] : all("SELECT * FROM installments WHERE employee_id = ? AND status = 'active'", [$id]);
$F = fn($label, $name, $type = 'text', $extra = '') => '<label>' . $label . '<input name="' . $name . '" type="' . $type . '" value="' . h($e[$name] ?? '') . '" ' . $extra . '></label>';
$sel = fn($name, $opts) => '<select name="' . $name . '">' . implode('', array_map(fn($k, $v) => '<option value="' . $k . '"' . (($e[$name] ?? '') === $k ? ' selected' : '') . '>' . $v . '</option>', array_keys($opts), $opts)) . '</select>';

a_head($isNew ? 'เพิ่มลูกจ้าง' : $e['name'], 'employees'); ?>
<a class="btn" href="<?= url('/admin/employees.php') ?>">‹ รายชื่อ</a>
<h1 style="margin-top:12px"><?= $isNew ? 'เพิ่มลูกจ้าง' : h($e['name']) ?> <?= $e['needs_setup'] ? '<span class="tag warn">รอตั้งค่าแรง</span>' : '' ?> <?= $e['status'] === 'resigned' ? '<span class="tag red">ลาออก</span>' : '' ?></h1>
<form method="post"><?= csrf() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $id ?>">
  <h2>ข้อมูลทั่วไป</h2>
  <div class="grid2">
    <?= $F('ชื่อ-นามสกุล', 'name', 'text', 'required') ?><?= $F('ชื่อเล่น', 'nickname') ?><?= $F('เบอร์โทร (ใช้เข้าระบบถ้าเป็นหัวหน้า)', 'phone', 'text', 'inputmode="numeric"') ?><?= $F('ตำแหน่ง', 'position') ?>
    <label>บทบาท<?= $sel('role', ['worker' => 'พนักงานทั่วไป', 'supervisor' => 'หัวหน้างาน (ใช้แอปเช็คชื่อ)']) ?></label>
    <label style="display:flex;gap:8px;align-items:center;margin-top:24px"><input type="checkbox" name="can_advance" value="1" <?= $e['can_advance'] ? 'checked' : '' ?> style="min-height:0">รับ Advance ได้</label>
    <?= $F('วันเริ่มงาน', 'start_date', 'date') ?><?= $F('MOU / ใบอนุญาตทำงานหมดอายุ', 'mou_expiry', 'date') ?>
  </div>
  <h2>ค่าจ้าง</h2>
  <div class="grid2">
    <label>แบบจ่าย<?= $sel('pay_type', ['daily' => 'รายวัน', 'monthly' => 'เหมาเดือน']) ?></label>
    <label>ค่าแรง/วัน<input name="rate" type="number" step="0.01" value="<?= $t ? nf($t['rate']) : '' ?>"></label>
    <label>เบี้ยเลี้ยง/วัน<input name="allowance" type="number" step="0.01" value="<?= $t ? nf($t['allowance']) : '' ?>"></label>
    <label>เงินเดือน (ถ้าเหมาเดือน)<input name="monthly" type="number" step="0.01" value="<?= $t ? nf($t['monthly']) : '' ?>"></label>
    <label>ค่าใหม่มีผลตั้งแต่<input name="effective_from" type="date" value="<?= today() ?>"></label>
  </div>
  <?php if ($hist): ?><div class="xs mut" style="margin-top:6px">ประวัติ: <?= h(implode(' · ', array_map(fn($x) => th_date($x['effective_from']) . ': ' . ($x['monthly'] ? f0($x['monthly']) . '/เดือน' : nf($x['rate']) . '+' . nf($x['allowance'])), $hist))) ?></div><?php endif; ?>
  <h2>สปส. / ภาษี</h2>
  <div class="grid2">
    <label>ประเภท<?= $sel('tax_type', ['sso' => 'เข้า สปส. (หัก 5%)', 'wht' => 'ยังไม่เข้า สปส. (หัก ณ ที่จ่าย 3%)', 'none' => 'ไม่หัก']) ?></label>
    <?= $F('วันขึ้นทะเบียน สปส.', 'sso_registered_on', 'date') ?><?= $F('เลขบัตร / พาสปอร์ต', 'id_number') ?>
  </div>
  <h2>รับเงิน</h2>
  <div class="grid2">
    <?= $F('ธนาคาร', 'bank') ?><?= $F('เลขบัญชี', 'account_no') ?><?= $F('ชื่อบัญชี', 'account_name') ?>
    <label>หรือ โอนเข้าบัญชีของ<select name="payee_id"><?= options($others, $e['payee_id'] && (int)$e['payee_id'] !== $id ? $e['payee_id'] : null, '— บัญชีตัวเอง —') ?></select></label>
  </div>
  <h2>ยอดตั้งต้น (ปีนี้ ก่อนเข้าระบบ)</h2>
  <div class="grid2"><?= $F('ลาป่วยใช้ไปแล้ว (วัน)', 'sick_used_opening', 'number') ?><?= $F('ลากิจใช้ไปแล้ว (วัน)', 'personal_used_opening', 'number') ?></div>
  <button class="btn y" style="margin-top:18px">บันทึก</button>
</form>

<?php if (!$isNew): ?>
<div class="grid2" style="margin-top:28px;align-items:start">
  <?php if ($e['role'] === 'supervisor'): ?>
  <form method="post" class="panel" style="display:grid;gap:8px"><?= csrf() ?><input type="hidden" name="action" value="pin"><input type="hidden" name="id" value="<?= $id ?>">
    <h3>PIN เข้าระบบ</h3><p class="sm mut" style="margin:0">หัวหน้าเข้าระบบด้วยเบอร์ <?= h($e['phone'] ?: '(ยังไม่มีเบอร์)') ?> + PIN · <?= $e['pin_hash'] ? 'ตั้ง PIN แล้ว' : 'ยังไม่ได้ตั้ง PIN' ?></p>
    <label>PIN ใหม่ 6 หลัก<input name="pin" inputmode="numeric" maxlength="6" required></label>
    <button class="btn">ตั้ง PIN</button></form>
  <?php endif; ?>
  <div class="panel">
  <?php if ($e['status'] === 'active'): ?>
    <h3>ลาออก</h3>
    <?php if ($inst): ?><p class="sm">ยังค้างผ่อน: <?= h(implode(', ', array_map(fn($i) => $i['name'] . ' ' . fm(installment_state($i, '9999-99')['remaining']), $inst))) ?> · ใช้ "ปิดยอดงวดนี้" ในหน้ารายการผ่อนถ้าจะหักทั้งหมด</p><?php endif; ?>
    <p class="sm mut">อย่าลืม: ย้ายออกจากห้อง (จดมิเตอร์วันย้าย) และแจ้งออก สปส. ภายในวันที่ 15 ของเดือนถัดไป</p>
    <form method="post" class="row"><?= csrf() ?><input type="hidden" name="action" value="resign"><input type="hidden" name="id" value="<?= $id ?>">
      <label>ทำงานวันสุดท้าย<input type="date" name="end_date"></label><button class="btn red">บันทึกลาออก</button></form>
  <?php else: ?>
    <h3>กลับเข้าทำงาน</h3>
    <form method="post" class="row"><?= csrf() ?><input type="hidden" name="action" value="rehire"><input type="hidden" name="id" value="<?= $id ?>">
      <label>วันเริ่มงานใหม่<input type="date" name="start_date" value="<?= today() ?>"></label><button class="btn">กลับเข้าทำงาน</button></form>
  <?php endif; ?>
  </div>
</div>
<?php endif; ?>
<?php a_foot();
