<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
$me = require_admin();
$date = G('date') ?: today();
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = today();
$self = '/admin/today.php?date=' . $date;

if (is_post()) {
    check_csrf();
    $a = P('action');
    if ($a === 'mark') {
        $emp = (int)P('emp'); $st = P('status'); $d = P('date');
        if (period_locked(period_of($d, cutoff()))) fail($self, 'งวดนี้ปิดแล้ว ใช้รายการปรับปรุงในงวดถัดไปแทน');
        tx(function () use ($emp, $st, $d) {
            q('DELETE FROM attendance WHERE employee_id = ? AND date = ?', [$emp, $d]);
            $f = $st === 'work' ? 1 : ($st === 'half' ? 0.5 : 0);
            q('INSERT INTO attendance (employee_id, date, site_day_id, status, fraction, ot, recorded_by, updated_at) VALUES (?,?,NULL,?,?,0,NULL,?)', [$emp, $d, $st === 'half' ? 'work' : $st, $f, stamp()]);
        });
        audit($me['name'], "ลงเช็คชื่อ #$emp วันที่ $d เป็น $st");
    } elseif ($a === 'ot') {
        $row = one('SELECT * FROM attendance WHERE id = ?', [(int)P('att')]);
        if ($row) {
            if (period_locked(period_of($row['date'], cutoff()))) fail($self, 'งวดนี้ปิดแล้ว');
            q('UPDATE attendance SET ot = ?, fraction = ?, updated_at = ? WHERE id = ?', [max(0, PN('ot')), P('fraction') === '0.5' ? 0.5 : 1, stamp(), $row['id']]);
            audit($me['name'], "แก้ OT/วันทำงาน #{$row['employee_id']} วันที่ {$row['date']}");
        }
    } elseif ($a === 'checker') {
        $sd = one('SELECT * FROM site_days WHERE id = ?', [(int)P('sd')]); $emp = (int)P('checker');
        if ($sd && $emp !== (int)$sd['checker_id']) {
            tx(function () use ($sd, $emp) {
                q('UPDATE site_days SET checker_id = ? WHERE id = ?', [$emp, $sd['id']]);
                q('DELETE FROM site_day_members WHERE site_day_id = ? AND employee_id = ?', [$sd['id'], $emp]);
                q('INSERT IGNORE INTO site_day_members VALUES (?,?)', [$sd['id'], $sd['checker_id']]);
            });
            audit($me['name'], "โอนผู้เช็คไซต์ #{$sd['id']} ให้ #$emp");
        }
    }
    go($self);
}

$sds = all('SELECT sd.*, s.name site, e.name checker,
    (SELECT COALESCE(SUM(fraction),0) FROM attendance a WHERE a.site_day_id = sd.id) n,
    (SELECT COALESCE(SUM(ot),0) FROM attendance a WHERE a.site_day_id = sd.id) ot
  FROM site_days sd JOIN sites s ON s.id = sd.site_id JOIN employees e ON e.id = sd.checker_id WHERE sd.date = ? ORDER BY s.name', [$date]);
$sups = all("SELECT id, name FROM employees WHERE role = 'supervisor' AND status = 'active' ORDER BY id");
$away = all('SELECT a.*, e.name FROM attendance a JOIN employees e ON e.id = a.employee_id WHERE a.date = ? AND a.site_day_id IS NULL ORDER BY e.id', [$date]);
$missing = all("SELECT * FROM employees e WHERE status = 'active' AND pay_type = 'daily' AND (start_date IS NULL OR start_date <= ?) AND NOT EXISTS (SELECT 1 FROM attendance a WHERE a.employee_id = e.id AND a.date = ?) ORDER BY id", [$date, $date]);
$hol = is_holiday($date);
$total = array_sum(array_column($sds, 'n'));
$mou = all("SELECT name, mou_expiry FROM employees WHERE status = 'active' AND mou_expiry IS NOT NULL AND mou_expiry <= ?", [add_days(today(), (int)num('mou_warn_days'))]);
$setup = all("SELECT id, name FROM employees WHERE status = 'active' AND needs_setup = 1");
$R = ['sick' => 'ลาป่วย', 'personal' => 'ลากิจ', 'absent' => 'ขาด', 'off' => 'หยุด', 'work' => 'มา (แอดมินลง ไม่ระบุไซต์)'];

a_head('สรุปวันนี้', 'today'); ?>
<div class="row" style="justify-content:space-between">
  <div><h1>สรุปวันนี้</h1><div class="mut"><?= th_day($date) ?><?= ($hn = holiday_name($date)) ? ' · ' . h($hn) : '' ?></div></div>
  <form class="row noprint" action="<?= url('/admin/today.php') ?>">
    <a class="btn" href="<?= url('/admin/today.php?date=' . add_days($date, -1)) ?>">‹</a>
    <input type="date" name="date" value="<?= h($date) ?>"><button class="btn">ไป</button>
    <a class="btn" href="<?= url('/admin/today.php?date=' . add_days($date, 1)) ?>">›</a>
  </form>
</div>
<?php if ($setup): ?><div class="note">คนมาใหม่รอตั้งค่าแรง: <?= implode(', ', array_map(fn($e) => '<a href="' . url('/admin/employee.php?id=' . $e['id']) . '">' . h($e['name']) . '</a>', $setup)) ?></div><?php endif; ?>
<?php if ($mou): ?><div class="note">MOU / ใบอนุญาตทำงานใกล้หมดอายุ: <?= h(implode(', ', array_map(fn($m) => $m['name'] . ' (' . th_date($m['mou_expiry']) . ')', $mou))) ?></div><?php endif; ?>

<div class="kpis">
  <div class="kpi y"><b><?= nf($total) ?></b><span>คนทำงาน (วัน)</span></div>
  <div class="kpi"><b><?= count($sds) ?></b><span>ไซต์ที่เปิด</span></div>
  <div class="kpi"><b><?= count($away) ?></b><span>ลา / ขาด / แอดมินลง</span></div>
  <div class="kpi"><b style="<?= $missing && !$hol ? 'color:var(--red)' : '' ?>"><?= $hol ? '–' : count($missing) ?></b><span>ยังไม่มีบันทึก</span></div>
</div>

<h2>ไซต์</h2>
<div class="grid2">
<?php foreach ($sds as $sd):
    $crew = all('SELECT a.*, e.name FROM attendance a JOIN employees e ON e.id = a.employee_id WHERE a.site_day_id = ? ORDER BY e.id', [$sd['id']]);
    $mem = array_column(all('SELECT e.name FROM site_day_members m JOIN employees e ON e.id = m.employee_id WHERE m.site_day_id = ?', [$sd['id']]), 'name'); ?>
  <div class="card">
    <div class="row" style="justify-content:space-between"><h3 style="margin:0"><?= h($sd['site']) ?></h3>
      <span><?= $sd['closed_at'] ? '<span class="tag ok">ปิดวันแล้ว</span>' : ($sd['confirmed_at'] ? '<span class="tag ok">ยืนยันเช้า ' . substr($sd['confirmed_at'], 11, 5) . '</span>' : '<span class="tag warn">ยังไม่ยืนยัน</span>') ?> <?= $sd['late'] ? '<span class="tag red">เช็คช้า</span>' : '' ?></span></div>
    <div class="sm mut">ผู้เช็ค <?= h($sd['checker']) ?><?= $mem ? ' · เข้าร่วม ' . h(implode(', ', $mem)) : '' ?> · <?= nf($sd['n']) ?> คน · OT <?= nf($sd['ot']) ?> ชม.</div>
    <table style="margin-top:6px"><tbody>
    <?php foreach ($crew as $a): ?>
      <tr><td><?= h($a['name']) ?></td><td>
        <form method="post" class="row" style="gap:4px;justify-content:end;flex-wrap:nowrap" data-keep><?= csrf() ?>
          <input type="hidden" name="action" value="ot"><input type="hidden" name="att" value="<?= $a['id'] ?>">
          <select name="fraction" style="min-height:32px;padding:2px 4px"><option value="1">มา</option><option value="0.5" <?= (float)$a['fraction'] === 0.5 ? 'selected' : '' ?>>½ วัน</option></select>
          <input name="ot" type="number" step="0.5" min="0" value="<?= nf($a['ot']) ?>" style="width:58px;min-height:32px;padding:4px 6px" aria-label="OT">
          <button class="btn sm">บันทึก</button></form></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <form method="post" class="row" style="margin-top:8px"><?= csrf() ?><input type="hidden" name="action" value="checker"><input type="hidden" name="sd" value="<?= $sd['id'] ?>">
      <select name="checker" style="min-height:36px"><?= options($sups, $sd['checker_id']) ?></select><button class="btn sm">โอนผู้เช็ค</button></form>
  </div>
<?php endforeach; ?>
<?php if (!$sds): ?><p class="mut">ยังไม่มีไซต์ที่เปิดในวันนี้</p><?php endif; ?>
</div>

<h2>ลา / ขาด / แอดมินลง</h2>
<?php if ($away): ?><table><tbody><?php foreach ($away as $a): ?>
  <tr><td><?= h($a['name']) ?></td><td><?= $R[$a['status']] ?? h($a['status']) ?></td><td class="sm mut"><?= $a['recorded_by'] ? 'หัวหน้าลง' : 'แอดมินลง' ?></td>
    <td><?= btn_form('/admin/today.php?date=' . $date, ['action' => 'mark', 'emp' => $a['employee_id'], 'date' => $date, 'status' => 'work'], 'เปลี่ยนเป็นมา') ?></td></tr>
<?php endforeach; ?></tbody></table><?php else: ?><p class="mut">ไม่มี</p><?php endif; ?>

<h2>ยังไม่มีบันทึก <?= $hol ? '(วันหยุด ไม่ต้องบันทึก)' : '' ?></h2>
<?php if (!$missing): ?><p class="mut">ครบทุกคน</p><?php endif; ?>
<?php foreach ($missing as $e): ?>
  <form method="post" class="row" style="padding:6px 0;border-bottom:1px solid var(--line)" data-keep><?= csrf() ?>
    <input type="hidden" name="action" value="mark"><input type="hidden" name="emp" value="<?= $e['id'] ?>"><input type="hidden" name="date" value="<?= h($date) ?>">
    <b style="min-width:200px"><?= h($e['name']) ?></b>
    <?php foreach ([['sick', 'ลาป่วย'], ['personal', 'ลากิจ'], ['absent', 'ขาด'], ['off', 'หยุด'], ['work', 'มา (ไม่ระบุไซต์)']] as [$k, $l]): ?>
      <button class="btn sm" name="status" value="<?= $k ?>"><?= $l ?></button>
    <?php endforeach; ?>
  </form>
<?php endforeach; ?>
<p class="xs mut">เวลาเช็คเช้า <?= h(setting('morning_close')) ?> · ปิดวัน <?= h(setting('day_close')) ?> · ล็อกตามเวลาจริง: <?= (int)num('enforce_time') ? 'เปิด' : 'ปิด (โหมดทดลอง)' ?></p>
<?php a_foot();
