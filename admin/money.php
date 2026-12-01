<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
require __DIR__ . '/../inc/payroll.php';
$me = require_admin();
$pid = G('period') ?: (P('period') ?: current_period());
if (!preg_match('/^\d{4}-\d{2}$/', $pid)) $pid = current_period();
$self = '/admin/money.php?period=' . $pid;

if (is_post()) {
    check_csrf();
    if (period_locked($pid)) fail($self, 'งวดนี้ปิดแล้ว');
    $a = P('action');
    if ($a === 'salary') {
        $emp = (int)P('emp'); $amount = PN('amount'); $limit = num('salary_advance_limit');
        if (!($amount > 0)) fail($self, 'ใส่ยอดเงิน');
        if ($amount > $limit) fail($self, 'เกินวงเงิน ' . f0($limit) . ' บาท');
        if (val('SELECT 1 FROM salary_advances WHERE employee_id = ? AND period_id = ?', [$emp, $pid])) fail($self, 'คนนี้เบิกในงวดนี้ไปแล้ว');
        $per = ensure_period($pid);
        $earned = compute_employee(employee($emp), ['end_date' => min(today(), $per['end_date'])] + $per)['income'];
        if ($amount > $earned && !P('force')) fail($self, 'ยอดเบิกมากกว่าค่าแรงที่ทำมาแล้วในงวด (' . fm($earned) . ' บาท) ติ๊ก "ยืนยันเบิกเกิน" ถ้าต้องการ');
        q('INSERT INTO salary_advances (employee_id, period_id, amount, created_at) VALUES (?,?,?,?)', [$emp, $pid, $amount, stamp()]);
        audit($me['name'], "เบิกล่วงหน้า #$emp " . fm($amount) . " งวด $pid");
    } elseif ($a === 'delsalary') {
        q('DELETE FROM salary_advances WHERE id = ?', [(int)P('id')]);
        audit($me['name'], 'ลบเบิกล่วงหน้า #' . P('id'));
    } elseif ($a === 'status') {
        $l = one('SELECT * FROM advance_ledger WHERE id = ?', [(int)P('id')]);
        $st = in_array(P('status'), ['approved', 'rejected', 'pending'], true) ? P('status') : 'pending';
        if ($l) { q('UPDATE advance_ledger SET status = ? WHERE id = ?', [$st, $l['id']]); audit($me['name'], ($st === 'approved' ? 'อนุมัติ' : 'ไม่อนุมัติ') . ' ' . ($l['kind'] === 'bill' ? 'บิล' : 'Advance') . " #{$l['id']} " . fm($l['amount'])); }
    } elseif ($a === 'original') {
        q('UPDATE advance_ledger SET original_received = 1 - original_received WHERE id = ?', [(int)P('id')]);
    } elseif ($a === 'approveall') {
        $n = run("UPDATE advance_ledger SET status = 'approved' WHERE period_id = ? AND kind = 'bill' AND status = 'pending' AND original_received = 1", [$pid]);
        audit($me['name'], "อนุมัติบิลที่ได้รับตัวจริงแล้ว $n ใบ");
    } elseif ($a === 'ledger') {
        $kind = P('kind') === 'received' ? 'received' : 'bill';
        q("INSERT INTO advance_ledger (employee_id, date, kind, amount, site_id, category, tax_invoice, note, original_received, status, period_id) VALUES (?,?,?,?,?,?,?,?,?, 'approved', ?)",
          [(int)P('emp'), P('date') ?: today(), $kind, PN('amount'), (int)P('site_id') ?: null, P('category') ?: null, P('tax_invoice') ? 1 : 0, P('note'), $kind === 'bill' ? 1 : 0, $pid]);
        audit($me['name'], "ลงรายการ Advance $kind " . fm(PN('amount')));
    }
    go($self);
}

$p = ensure_period($pid);
$locked = in_array($p['status'], ['approved', 'paid'], true);
$sal = all('SELECT s.*, e.name FROM salary_advances s JOIN employees e ON e.id = s.employee_id WHERE s.period_id = ? ORDER BY s.id', [$pid]);
$emps = all("SELECT id, name FROM employees WHERE status = 'active' ORDER BY id");
$sups = all("SELECT id, name, can_advance FROM employees WHERE role = 'supervisor' AND status = 'active' ORDER BY id");
$L = all("SELECT l.*, e.name, s.name site FROM advance_ledger l JOIN employees e ON e.id = l.employee_id LEFT JOIN sites s ON s.id = l.site_id WHERE l.period_id = ? ORDER BY l.status = 'pending' DESC, l.employee_id, l.date", [$pid]);
$sites = all('SELECT id, name FROM sites ORDER BY name');
$readyCount = count(array_filter($L, fn($x) => $x['kind'] === 'bill' && $x['status'] === 'pending' && $x['original_received']));
$ST = ['pending' => ['รออนุมัติ', 'warn'], 'approved' => ['อนุมัติแล้ว', 'ok'], 'rejected' => ['ไม่อนุมัติ', 'red']];
$f = fn($action, $id, $extra = []) => ['period' => $pid, 'action' => $action, 'id' => $id] + $extra;

a_head('เบิก / Advance', 'money'); ?>
<div class="row" style="justify-content:space-between">
  <div><h1>เบิก / Advance</h1><div class="mut">งวด <?= period_label($pid, cutoff()) ?></div></div>
  <?= period_picker($pid, '/admin/money.php') ?>
</div>
<?php if ($locked): ?><div class="note">งวดนี้ปิดแล้ว แก้ไม่ได้</div><?php endif; ?>

<h2>เบิกล่วงหน้าวันที่ <?= nf(num('salary_advance_day')) ?> (วงเงิน <?= fm(num('salary_advance_limit')) ?>)</h2>
<table><tbody>
<?php foreach ($sal as $s): ?><tr><td><?= h($s['name']) ?></td><td class="num"><?= fm($s['amount']) ?></td><td><?= $locked ? '' : btn_form('/admin/money.php', $f('delsalary', $s['id']), 'ลบ') ?></td></tr><?php endforeach; ?>
<?php if (!$sal): ?><tr><td class="mut">ยังไม่มี</td></tr><?php endif; ?>
</tbody></table>
<div class="xs mut" style="margin:4px 0">รวม <?= fm(array_sum(array_column($sal, 'amount'))) ?> บาท</div>
<?php if (!$locked): ?>
<form method="post" class="row panel" style="margin-top:8px"><?= csrf() ?><input type="hidden" name="period" value="<?= h($pid) ?>"><input type="hidden" name="action" value="salary">
  <label>ลูกจ้าง<select name="emp"><?= options($emps) ?></select></label>
  <label>ยอด<input name="amount" type="number" value="<?= nf(num('salary_advance_limit')) ?>" style="width:120px"></label>
  <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="force" value="1" style="min-height:0">ยืนยันเบิกเกินค่าแรงที่ทำมา</label>
  <button class="btn y">บันทึกเบิก</button></form>
<?php endif; ?>

<h2>Advance หัวหน้างาน (ต้องเคลียร์เป็น 0 ทุกงวด)</h2>
<div class="grid2">
<?php foreach ($sups as $s):
    $mine = array_filter($L, fn($x) => (int)$x['employee_id'] === (int)$s['id']);
    if (!$mine) continue;
    $r = array_sum(array_map(fn($x) => $x['kind'] === 'received' && $x['status'] === 'approved' ? $x['amount'] : 0, $mine));
    $b = array_sum(array_map(fn($x) => $x['kind'] === 'bill' && $x['status'] === 'approved' ? $x['amount'] : 0, $mine));
    $d = $r - $b; ?>
  <div class="card"><b><?= h($s['name']) ?></b> <?= $s['can_advance'] ? '' : '<span class="tag">ไม่มีสิทธิ์รับ Advance</span>' ?>
    <div class="sm mut">รับ <?= fm($r) ?> · บิลอนุมัติ <?= fm($b) ?></div>
    <div style="font-weight:700;margin-top:4px"><?= $d > 0 ? 'ตัดยอด: หักคืนบริษัท ' . fm($d) : ($d < 0 ? 'ตัดยอด: คืนให้พนักงาน ' . fm(-$d) : 'เคลียร์ครบ') ?></div></div>
<?php endforeach; ?>
</div>

<div class="row" style="justify-content:space-between;margin-top:18px">
  <h3 style="margin:0">ตรวจบิลและคำขอ</h3>
  <?php if (!$locked && $readyCount): ?><?= btn_form('/admin/money.php', ['period' => $pid, 'action' => 'approveall'], "อนุมัติบิลที่ได้รับตัวจริงแล้ว ($readyCount)", 'btn y') ?><?php endif; ?>
</div>
<div class="scroll"><table>
  <thead><tr><th>วันที่</th><th>หัวหน้า</th><th>รายการ</th><th>ไซต์</th><th class="num">ยอด</th><th>รูป</th><th>ตัวจริง</th><th>สถานะ</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($L as $x): ?>
    <tr>
      <td class="sm"><?= th_date($x['date'], false) ?></td><td><?= h($x['name']) ?></td>
      <td class="sm"><?= $x['kind'] === 'received' ? '<b>รับ Advance</b>' : h($x['category']) . ($x['tax_invoice'] ? ' · ใบกำกับภาษี' : '') ?><div class="xs mut"><?= h($x['note']) ?></div></td>
      <td class="sm"><?= h($x['site']) ?></td><td class="num"><?= fm($x['amount']) ?></td>
      <td><?= $x['photo'] ? '<a href="' . url('/file.php?f=' . rawurlencode($x['photo'])) . '" target="_blank">ดูรูป</a>' : '<span class="xs mut">–</span>' ?></td>
      <td><?= $x['kind'] === 'bill' ? ($locked ? ($x['original_received'] ? '✓' : '') : btn_form('/admin/money.php', $f('original', $x['id']), $x['original_received'] ? '✓ ได้รับแล้ว' : 'ยังไม่ได้')) : '' ?></td>
      <td><span class="tag <?= $ST[$x['status']][1] ?>"><?= $ST[$x['status']][0] ?></span></td>
      <td><div class="row" style="gap:4px"><?php if (!$locked): ?>
        <?= $x['status'] !== 'approved' ? btn_form('/admin/money.php', $f('status', $x['id'], ['status' => 'approved']), 'อนุมัติ', 'btn sm y') : '' ?>
        <?= $x['status'] !== 'rejected' ? btn_form('/admin/money.php', $f('status', $x['id'], ['status' => 'rejected']), 'ไม่อนุมัติ') : '' ?>
      <?php endif; ?></div></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>

<?php if (!$locked): ?>
<form method="post" class="row panel" style="margin-top:12px"><?= csrf() ?><input type="hidden" name="period" value="<?= h($pid) ?>"><input type="hidden" name="action" value="ledger">
  <b style="width:100%">ลงรายการเอง (บิลตัวจริงที่ไม่ได้ส่งในแอป / ให้ Advance)</b>
  <label>หัวหน้า<select name="emp"><?= options($sups) ?></select></label>
  <label>ประเภท<select name="kind"><option value="bill">บิล</option><option value="received">ให้ Advance</option></select></label>
  <label>วันที่<input type="date" name="date" value="<?= today() ?>"></label>
  <label>ยอด<input name="amount" type="number" step="0.01" style="width:120px" required></label>
  <label>ไซต์<select name="site_id"><?= options($sites, null, '—') ?></select></label>
  <label>หมวด<select name="category"><option>วัสดุ</option><option>อุปกรณ์</option><option>อาหาร</option><option>อื่นๆ</option></select></label>
  <label>รายละเอียด<input name="note"></label>
  <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="tax_invoice" value="1" style="min-height:0">ใบกำกับภาษี</label>
  <button class="btn">บันทึก</button></form>
<?php endif; ?>
<?php a_foot();
