<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
require __DIR__ . '/../inc/payroll.php';
$me = require_admin();
$pid = val("SELECT id FROM periods WHERE status IN ('open','draft') ORDER BY id LIMIT 1") ?: current_period();
$self = '/admin/installments.php';

if (is_post()) {
    check_csrf();
    $a = P('action'); $id = (int)P('id');
    if ($a === 'add') {
        $total = PN('total'); $per = PN('per_period'); $count = (int)P('count');
        if (!$per && $count) $per = ceil($total / $count * 100) / 100;
        if (!($total > 0 && $per > 0)) fail($self, 'ใส่ยอดรวม และยอดต่องวดหรือจำนวนงวด');
        q('INSERT INTO installments (employee_id, name, total, per_period, start_period, consent, paid_opening, note) VALUES (?,?,?,?,?,?,?,?)',
          [(int)P('emp'), P('name'), $total, $per, P('start_period') ?: $pid, P('consent') ? 1 : 0, PN('paid_opening'), P('note')]);
        audit($me['name'], 'ตั้งรายการผ่อน ' . P('name') . ' ' . fm($total));
    } elseif ($i = one('SELECT * FROM installments WHERE id = ?', [$id])) {
        if (period_locked($pid) && $a !== 'consent') fail($self, 'งวดนี้ปิดแล้ว');
        match ($a) {
            'pause' => q('INSERT IGNORE INTO installment_pauses VALUES (?,?)', [$id, $pid]),
            'unpause' => q('DELETE FROM installment_pauses WHERE installment_id = ? AND period_id = ?', [$id, $pid]),
            'payoff' => q('UPDATE installments SET per_period = ? WHERE id = ?', [installment_state($i, $pid)['remaining'], $id]),
            'cancel' => q("UPDATE installments SET status = 'cancelled' WHERE id = ?", [$id]),
            'consent' => q('UPDATE installments SET consent = 1 - consent WHERE id = ?', [$id]),
            'per' => q('UPDATE installments SET per_period = ? WHERE id = ?', [max(0.01, PN('per_period')), $id]),
            default => null,
        };
        audit($me['name'], "รายการผ่อน #$id ($a)");
    }
    go($self);
}

$list = all('SELECT i.*, e.name AS emp_name FROM installments i JOIN employees e ON e.id = i.employee_id ORDER BY i.status, e.id');
$emps = all("SELECT id, name FROM employees WHERE status = 'active' ORDER BY id");
$periods = all('SELECT id FROM periods ORDER BY id');
$ST = ['active' => ['กำลังผ่อน', 'warn'], 'closed' => ['ครบแล้ว', 'ok'], 'cancelled' => ['ยกเลิก', '']];
$locked = period_locked($pid);

a_head('รายการผ่อน', 'installments'); ?>
<h1>รายการผ่อน</h1>
<p class="mut">งวดที่กำลังจะหัก: <?= period_label($pid, cutoff()) ?> · หักกับเงินเดือนอัตโนมัติจนครบ</p>
<div class="scroll"><table>
  <thead><tr><th>ลูกจ้าง</th><th>รายการ</th><th class="num">ยอดรวม</th><th>หักงวดละ</th><th>ความคืบหน้า</th><th class="num">หักงวดนี้</th><th class="num">คงเหลือหลังงวดนี้</th><th>ยินยอม</th><th>สถานะ</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($list as $i): $s = installment_state($i, $pid); $done = min($s['of'], $s['n'] - 1 + ($s['amt'] ? 1 : 0)); ?>
    <tr>
      <td><?= h($i['emp_name']) ?></td><td><b><?= h($i['name']) ?></b></td><td class="num"><?= fm($i['total']) ?></td>
      <td><form method="post" class="row" style="gap:4px;flex-wrap:nowrap"><?= csrf() ?><input type="hidden" name="action" value="per"><input type="hidden" name="id" value="<?= $i['id'] ?>">
        <input name="per_period" type="number" step="0.01" value="<?= nf($i['per_period']) ?>" style="width:100px;min-height:32px"><button class="btn sm">แก้</button></form></td>
      <td><div class="prog"><i style="width:<?= round($done / max(1, $s['of']) * 100) ?>%"></i></div><span class="xs mut"><?= $done ?>/<?= $s['of'] ?> งวด</span></td>
      <td class="num"><?= $s['paused'] ? '<span class="tag warn">พัก</span>' : fm($s['amt']) ?></td>
      <td class="num"><?= fm($s['after']) ?></td>
      <td><?= btn_form($self, ['action' => 'consent', 'id' => $i['id']], $i['consent'] ? '✓ มีหนังสือ' : 'ยังไม่มี', $i['consent'] ? 'btn sm' : 'btn sm red') ?></td>
      <td><span class="tag <?= $ST[$i['status']][1] ?>"><?= $ST[$i['status']][0] ?></span></td>
      <td><div class="row" style="gap:4px"><?php if ($i['status'] === 'active' && !$locked): ?>
        <?= btn_form($self, ['action' => $s['paused'] ? 'unpause' : 'pause', 'id' => $i['id']], $s['paused'] ? 'หักต่อ' : 'พักงวดนี้') ?>
        <?= btn_form($self, ['action' => 'payoff', 'id' => $i['id']], 'ปิดยอดงวดนี้') ?>
        <?= btn_form($self, ['action' => 'cancel', 'id' => $i['id']], 'ยกเลิก', 'btn sm red', 'onclick="return confirm(\'ยกเลิกรายการผ่อนนี้?\')"') ?>
      <?php endif; ?></div></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>

<h2>+ ตั้งรายการผ่อน</h2>
<form method="post" class="row panel"><?= csrf() ?><input type="hidden" name="action" value="add">
  <label>ลูกจ้าง<select name="emp"><?= options($emps) ?></select></label>
  <label>รายการ<input name="name" list="inames" required></label>
  <datalist id="inames"><option value="เงินกู้"><option value="ค่าแอร์"><option value="ค่าโทรศัพท์"><option value="ค่า MOU"><option value="ค่าเสาไฟฟ้า"></datalist>
  <label>ยอดรวม<input name="total" type="number" step="0.01" style="width:120px" required></label>
  <label>หักงวดละ<input name="per_period" type="number" step="0.01" style="width:110px"></label>
  <label>หรือ จำนวนงวด<input name="count" type="number" style="width:90px"></label>
  <label>เริ่มงวด<select name="start_period"><?php foreach ($periods as $p): ?><option value="<?= h($p['id']) ?>" <?= $p['id'] === $pid ? 'selected' : '' ?>><?= period_label($p['id'], cutoff()) ?></option><?php endforeach; ?></select></label>
  <label>หักไปแล้วก่อนเข้าระบบ<input name="paid_opening" type="number" value="0" style="width:110px"></label>
  <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="consent" value="1" style="min-height:0">มีหนังสือยินยอมแล้ว</label>
  <button class="btn y">ตั้งรายการ</button>
</form>
<p class="xs mut">มาตรา 76 พ.ร.บ.คุ้มครองแรงงาน: การหักค่าจ้างต้องมีหนังสือยินยอมจากลูกจ้าง ระบบจะเตือนในใบคำนวณถ้ายังไม่มี</p>
<?php a_foot();
