<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
require __DIR__ . '/../inc/payroll.php';
$me = require_admin();
$open = val("SELECT id FROM periods WHERE status IN ('open','draft') ORDER BY id LIMIT 1");
$pid = G('period') ?: (P('period') ?: ($open ?: prev_period(current_period())));
if (!preg_match('/^\d{4}-\d{2}$/', $pid)) $pid = $open ?: current_period();
$self = '/admin/meters.php?period=' . $pid;

if (is_post()) {
    check_csrf();
    $a = P('action');
    if ($a === 'save') {
        if (period_locked($pid)) fail($self, 'งวดนี้ปิดแล้ว');
        foreach (all('SELECT * FROM rooms') as $room) {
            $v = (string)($_POST['r' . $room['id']] ?? ''); $skip = !empty($_POST['s' . $room['id']]) ? 1 : 0;
            if ($v === '' && !$skip) { q('DELETE FROM meter_readings WHERE room_id = ? AND period_id = ?', [$room['id'], $pid]); continue; }
            $val = $v === '' ? null : (float)$v;
            q('INSERT INTO meter_readings (room_id, period_id, reading, flat_amount, skipped) VALUES (?,?,?,?,?)
               ON DUPLICATE KEY UPDATE reading = VALUES(reading), flat_amount = VALUES(flat_amount), skipped = VALUES(skipped)',
              [$room['id'], $pid, $room['flat'] ? null : $val, $room['flat'] ? $val : null, $skip]);
        }
        audit($me['name'], "บันทึกมิเตอร์งวด $pid");
        flash('ok', 'บันทึกแล้ว');
    } elseif ($a === 'payer') {
        q('INSERT INTO room_payers (room_id, employee_id, effective_from) VALUES (?,?,?)', [(int)P('room'), (int)P('payer') ?: null, P('from') ?: today()]);
        audit($me['name'], 'เปลี่ยนผู้รับผิดชอบค่าไฟห้อง #' . P('room'));
    } elseif ($a === 'room') {
        $id = insert('INSERT INTO rooms (name, water_fixed, flat, opening_reading) VALUES (?,?,?,?)', [P('name'), PN('water_fixed'), P('flat') ? 1 : 0, PN('opening_reading')]);
        if ((int)P('payer')) q('INSERT INTO room_payers (room_id, employee_id, effective_from) VALUES (?,?,?)', [$id, (int)P('payer'), today()]);
        audit($me['name'], 'เพิ่มห้อง ' . P('name'));
    }
    go($self);
}

$p = ensure_period($pid);
$locked = in_array($p['status'], ['approved', 'paid'], true);
$rooms = all('SELECT * FROM rooms ORDER BY id');
$emps = all("SELECT id, name FROM employees WHERE status = 'active' ORDER BY id");
$done = count(array_filter($rooms, fn($r) => val('SELECT 1 FROM meter_readings WHERE room_id = ? AND period_id = ?', [$r['id'], $pid])));

a_head('จดมิเตอร์', 'meters'); ?>
<div class="row" style="justify-content:space-between">
  <div><h1>จดมิเตอร์</h1><div class="mut">งวด <?= period_label($pid, cutoff()) ?> · ค่าไฟ <?= nf(num('elec_rate')) ?> บาท/หน่วย</div></div>
  <?= period_picker($pid, '/admin/meters.php') ?>
</div>
<div class="kpis"><div class="kpi y"><b><?= $done ?>/<?= count($rooms) ?></b><span>ห้องที่จดแล้ว</span></div></div>
<p class="sm mut">ดูรูปมิเตอร์ที่ลูกจ้างส่งในไลน์กลุ่ม แล้วกรอกเลขปัจจุบัน กด Tab ไปห้องถัดไป · บ้านที่ไม่มีมิเตอร์แยกให้กรอกยอดตามบิล</p>
<form method="post"><?= csrf() ?><input type="hidden" name="period" value="<?= h($pid) ?>"><input type="hidden" name="action" value="save">
  <div class="scroll"><table>
    <thead><tr><th>ห้อง</th><th>ผู้รับผิดชอบค่าไฟ</th><th class="num">เลขครั้งก่อน</th><th>เลขปัจจุบัน / ยอดตามบิล</th><th class="num">หน่วย</th><th class="num">หัก (รวมค่าน้ำ)</th><th>ยกเว้น</th></tr></thead>
    <tbody>
    <?php foreach ($rooms as $r): $u = room_usage($r, $pid); $payer = room_payer((int)$r['id'], $p['end_date']); ?>
      <tr class="<?= $u['negative'] || $u['spike'] ? 'hl' : '' ?>">
        <td><b><?= h($r['name']) ?></b><?= $r['water_fixed'] ? '<div class="xs mut">ค่าน้ำ/ขยะ ' . fm($r['water_fixed']) . '</div>' : '' ?></td>
        <td><?= $payer ? h(employee($payer)['name']) : '— ห้องว่าง —' ?></td>
        <td class="num"><?= $r['flat'] ? 'ตามบิล' : nf($u['prev']) ?></td>
        <td><input name="r<?= $r['id'] ?>" type="number" step="0.01" value="<?= h($u['cur'] ? ($r['flat'] ? nf($u['cur']['flat_amount']) : ($u['cur']['reading'] === null ? '' : nf($u['cur']['reading']))) : '') ?>" style="width:130px" <?= $locked ? 'disabled' : '' ?>></td>
        <td class="num"><?= $u['units'] === null ? '–' : nf($u['units']) ?>
          <?= $u['negative'] ? '<div class="xs" style="color:var(--red)">เลขลดลง ตรวจหรือเปลี่ยนมิเตอร์</div>' : '' ?>
          <?= $u['spike'] ? '<div class="xs" style="color:var(--red)">สูงกว่าเฉลี่ย (' . round($u['avg']) . ')</div>' : '' ?></td>
        <td class="num"><?= $u['cur'] ? fm($u['amt']) : '–' ?></td>
        <td><input type="checkbox" name="s<?= $r['id'] ?>" value="1" <?= !empty($u['cur']['skipped']) ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?> style="min-height:0"></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if (!$locked): ?><button class="btn y" style="margin-top:10px">บันทึกมิเตอร์</button><?php endif; ?>
</form>

<div class="grid2" style="margin-top:24px;align-items:start">
  <form method="post" class="panel" style="display:grid;gap:8px"><?= csrf() ?><input type="hidden" name="period" value="<?= h($pid) ?>"><input type="hidden" name="action" value="payer">
    <h3>เปลี่ยนผู้รับผิดชอบค่าไฟ</h3>
    <label>ห้อง<select name="room"><?= options($rooms) ?></select></label>
    <label>ผู้รับผิดชอบ<select name="payer"><?= options($emps, null, '— ห้องว่าง —') ?></select></label>
    <label>มีผลตั้งแต่<input type="date" name="from" value="<?= today() ?>"></label>
    <button class="btn">บันทึก</button></form>
  <form method="post" class="panel" style="display:grid;gap:8px"><?= csrf() ?><input type="hidden" name="period" value="<?= h($pid) ?>"><input type="hidden" name="action" value="room">
    <h3>+ เพิ่มห้อง</h3>
    <label>ชื่อห้อง<input name="name" required></label>
    <label>เลขมิเตอร์ตั้งต้น<input name="opening_reading" type="number" step="0.01" value="0"></label>
    <label>ค่าน้ำ/ขยะเหมาจ่าย<input name="water_fixed" type="number" step="0.01" value="0"></label>
    <label>ผู้รับผิดชอบ<select name="payer"><?= options($emps, null, '—') ?></select></label>
    <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="flat" value="1" style="min-height:0">ไม่มีมิเตอร์แยก (กรอกยอดตามบิล)</label>
    <button class="btn">เพิ่มห้อง</button></form>
</div>
<?php a_foot();
