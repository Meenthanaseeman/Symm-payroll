<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
require __DIR__ . '/../inc/payroll.php';
require_admin();
$pid = G('period') ?: current_period();
if (!preg_match('/^\d{4}-\d{2}$/', $pid)) $pid = current_period();
$p = ensure_period($pid);
$days = days_between($p['start_date'], $p['end_date']);
$emps = array_values(array_filter(employees_in_period($p), fn($e) => $e['pay_type'] === 'daily'));
$map = [];
foreach (all('SELECT employee_id, date, status, fraction, ot FROM attendance WHERE date BETWEEN ? AND ?', [$p['start_date'], $p['end_date']]) as $r) {
    $k = $r['employee_id'] . '|' . $r['date'];
    $map[$k] ??= ['f' => 0, 'ot' => 0, 's' => null];
    if ($r['status'] === 'work') { $map[$k]['f'] += $r['fraction']; $map[$k]['ot'] += $r['ot']; } else $map[$k]['s'] = $r['status'];
}
$hol = []; foreach ($days as $d) $hol[$d] = is_holiday($d);
$t = today();

a_head('ตารางเช็คชื่อ', 'attendance'); ?>
<div class="row" style="justify-content:space-between">
  <div><h1>ตารางเช็คชื่อ</h1><div class="mut"><?= period_label($pid, cutoff()) ?></div></div>
  <?= period_picker($pid, '/admin/attendance.php') ?>
</div>
<p class="sm mut">1 = มา · ½ = ครึ่งวัน · +2 = OT 2 ชม. · ป = ลาป่วย · ก = ลากิจ · ข = ขาด · ? = ยังไม่มีบันทึก · สีเหลือง = วันหยุด · คลิกวันที่เพื่อแก้ในหน้าสรุปวันนี้</p>
<div class="scroll"><table class="grid">
  <thead><tr><th class="n">ชื่อ</th>
    <?php foreach ($days as $d): ?><th class="<?= $hol[$d] ? 'h' : '' ?>"><a href="<?= url('/admin/today.php?date=' . $d) ?>" style="text-decoration:none"><?= WD[weekday($d)] ?><br><?= (int)substr($d, 8) ?></a></th><?php endforeach; ?>
    <th>วันทำงาน</th><th>มาวันหยุด</th><th>OT</th><th>ป่วย</th><th>กิจ</th><th>ขาด</th></tr></thead>
  <tbody>
  <?php foreach ($emps as $e): $s = compute_employee($e, $p)['st']; ?>
    <tr><td class="n"><a href="<?= url('/admin/employee.php?id=' . $e['id']) ?>"><?= h($e['name']) ?></a></td>
    <?php foreach ($days as $d):
        $c = $map[$e['id'] . '|' . $d] ?? null; $v = ''; $cls = '';
        if (($e['start_date'] && $e['start_date'] > $d) || ($e['end_date'] && $e['end_date'] < $d)) $v = ' ';
        elseif (!$c) { if ($d <= $t && !$hol[$d]) { $v = '?'; $cls = 'ms'; } }
        elseif ($c['f']) { $v = ($c['f'] == 1 ? '1' : '½') . ($c['ot'] ? '+' . nf($c['ot']) : ''); $cls = $c['f'] == 1 ? 'w' : 'hf'; }
        else { $v = ['sick' => 'ป', 'personal' => 'ก', 'absent' => 'ข', 'off' => '–'][$c['s']] ?? ''; $cls = $c['s'] === 'absent' ? 'ab' : ($c['s'] === 'off' ? '' : 'lv'); } ?>
      <td class="<?= ($hol[$d] ? 'h ' : '') . $cls ?>"><?= $v ?></td>
    <?php endforeach; ?>
      <td><?= nf($s['work']) ?></td><td><?= nf($s['holW']) ?></td><td><?= nf($s['ot']) ?></td><td><?= $s['sick'] ?></td><td><?= $s['personal'] ?></td><td><?= $s['absent'] ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php a_foot();
