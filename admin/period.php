<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
require __DIR__ . '/../inc/payroll.php';
$me = require_admin();
$pid = G('period') ?: (P('period') ?: prev_period(current_period()));
if (!preg_match('/^\d{4}-\d{2}$/', $pid)) $pid = prev_period(current_period());
$self = '/admin/period.php?period=' . $pid;

if (is_post()) {
    check_csrf();
    $a = P('action');
    if ($a === 'approve') {
        $r = readiness($pid);
        if (!$r['ready']) fail($self, 'ยังมีรายการที่ต้องแก้ก่อนปิดงวด');
        approve_period($pid, $me['name']);
        flash('ok', 'อนุมัติและล็อกงวดแล้ว ไปหน้าโอนเงินต่อได้');
    } elseif ($a === 'unapprove') {
        if (P('reason') === '') fail($self, 'ใส่เหตุผลก่อนยกเลิกอนุมัติ');
        if (val('SELECT 1 FROM payslips WHERE period_id = ? AND transferred = 1', [$pid])) fail($self, 'มีการโอนเงินไปแล้ว ยกเลิกไม่ได้ ให้ใช้รายการปรับปรุงในงวดถัดไป');
        unapprove_period($pid, $me['name'], P('reason'));
    } elseif ($a === 'paydate') {
        q('UPDATE periods SET pay_date = ? WHERE id = ?', [P('pay_date'), $pid]);
        audit($me['name'], "เปลี่ยนวันจ่ายงวด $pid เป็น " . P('pay_date'));
    } elseif ($a === 'adjust') {
        if (period_locked($pid)) fail($self, 'งวดนี้ปิดแล้ว ใส่ในงวดถัดไป');
        q('INSERT INTO adjustments (period_id, employee_id, amount, note) VALUES (?,?,?,?)', [$pid, (int)P('emp'), PN('amount'), P('note')]);
        audit($me['name'], "ปรับปรุงงวด $pid #" . P('emp') . ' ' . PN('amount'));
    } elseif ($a === 'deladj') {
        if (!period_locked($pid)) q('DELETE FROM adjustments WHERE id = ?', [(int)P('adj')]);
    }
    go($self);
}

$p = ensure_period($pid);
$locked = in_array($p['status'], ['approved', 'paid'], true);
$slips = period_slips($pid);
$ready = $locked ? null : readiness($pid);
$sum = fn($k) => array_sum(array_column($slips, $k));
$adj = all('SELECT a.*, e.name FROM adjustments a JOIN employees e ON e.id = a.employee_id WHERE a.period_id = ?', [$pid]);
$emps = all("SELECT id, name FROM employees WHERE status = 'active' ORDER BY id");
$ST = ['open' => ['เปิด (ร่าง)', 'warn'], 'draft' => ['ร่าง', 'warn'], 'approved' => ['อนุมัติแล้ว · ล็อก', 'ok'], 'paid' => ['จ่ายแล้ว', 'ok']];
$TT = ['sso' => 'สปส.', 'wht' => 'หัก 3%', 'none' => '–'];

a_head('คำนวณงวด', 'period'); ?>
<div class="row" style="justify-content:space-between">
  <div><h1>งวด <?= period_label($pid, cutoff()) ?></h1>
    <div class="row" style="gap:8px"><span class="tag <?= $ST[$p['status']][1] ?>"><?= $ST[$p['status']][0] ?></span><span class="mut sm">จ่ายวันที่ <?= th_date($p['pay_date']) ?></span></div></div>
  <?= period_picker($pid, '/admin/period.php') ?>
</div>

<div class="kpis">
  <div class="kpi y"><b><?= fm($sum('net')) ?></b><span>ยอดโอนสุทธิ (<?= count($slips) ?> คน)</span></div>
  <div class="kpi"><b><?= fm($sum('gross')) ?></b><span>รวมรับ</span></div>
  <div class="kpi"><b><?= fm($sum('sso') * 2) ?></b><span>สปส. ลูกจ้าง + นายจ้าง</span></div>
  <div class="kpi"><b><?= fm($sum('wht')) ?></b><span>หัก ณ ที่จ่าย</span></div>
</div>

<?php if ($ready): ?>
  <h2>พร้อมปิดงวดหรือยัง</h2>
  <?php foreach ($ready['items'] as $i): ?>
    <div class="check"><span class="dot <?= $i['ok'] ? 'ok' : 'no' ?>"><?= $i['ok'] ? '✓' : '!' ?></span>
      <div style="flex:1"><b><?= h($i['title']) ?></b><div class="sm mut"><?= h($i['detail']) ?></div></div>
      <?php if (!$i['ok']): ?><a class="btn sm" href="<?= url($i['href']) ?>">ไปแก้</a><?php endif; ?></div>
  <?php endforeach; ?>
<?php endif; ?>

<div class="row" style="justify-content:space-between;margin-top:20px">
  <h2 style="margin:0">รายคน <?= $locked ? '' : '(คำนวณสด ตัวเลขเปลี่ยนตามข้อมูล)' ?></h2>
  <div class="row noprint"><a class="btn" href="<?= url('/admin/export.php?period=' . $pid) ?>">ดาวน์โหลด Excel</a>
    <?php if ($locked): ?><a class="btn y" href="<?= url('/admin/transfers.php?period=' . $pid) ?>">ไปหน้าโอนเงิน</a><?php endif; ?></div>
</div>
<div class="scroll"><table>
  <thead><tr><th>ชื่อ</th><th>ประเภท</th><th class="num">วัน</th><th class="num">OT ชม.</th><th class="num">รวมรับ</th><th class="num">สปส./ภาษี</th><th class="num">หักอื่น</th><th class="num">สุทธิ</th><th>ต้องดู</th></tr></thead>
  <tbody>
  <?php foreach ($slips as $s): ?>
    <tr class="<?= $s['net'] < 0 ? 'hl' : '' ?>">
      <td><a href="<?= url('/admin/slip.php?period=' . $pid . '&emp=' . $s['emp']['id']) ?>"><b><?= h($s['emp']['name']) ?></b></a></td>
      <td class="sm"><?= $TT[$s['emp']['tax_type']] ?? '' ?></td>
      <td class="num"><?= $s['emp']['pay_type'] === 'monthly' ? 'เดือน' : nf($s['st']['work']) ?></td><td class="num"><?= $s['st']['ot'] ? nf($s['st']['ot']) : '' ?></td>
      <td class="num"><?= fm($s['gross']) ?></td><td class="num"><?= fm($s['sso'] + $s['wht']) ?></td><td class="num"><?= fm($s['dsum'] - $s['sso'] - $s['wht']) ?></td>
      <td class="num"><b><?= fm($s['net']) ?></b></td>
      <td class="xs" style="color:var(--warn)"><?= h(implode(' · ', $s['warn'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>

<div class="grid2" style="margin-top:24px;align-items:start">
  <div class="panel">
    <h3>รายการปรับปรุง (+ รับเพิ่ม / − หัก)</h3>
    <?php foreach ($adj as $x): ?><div class="row" style="justify-content:space-between"><span><?= h($x['name']) ?> · <?= h($x['note']) ?></span><span class="num"><?= fm($x['amount']) ?> <?= $locked ? '' : btn_form('/admin/period.php', ['period' => $pid, 'action' => 'deladj', 'adj' => $x['id']], 'ลบ') ?></span></div><?php endforeach; ?>
    <?php if (!$locked): ?>
    <form method="post" class="row" style="margin-top:8px"><?= csrf() ?><input type="hidden" name="period" value="<?= h($pid) ?>"><input type="hidden" name="action" value="adjust">
      <select name="emp"><?= options($emps) ?></select>
      <input name="amount" type="number" step="0.01" placeholder="+/− บาท" style="width:110px" required>
      <input name="note" placeholder="เหตุผล เช่น ปรับปรุงงวดก่อน" required>
      <button class="btn">เพิ่ม</button></form>
    <?php endif; ?>
  </div>
  <div class="panel">
    <?php if (!$locked): ?>
      <h3>วันจ่ายและอนุมัติ</h3>
      <form method="post" class="row"><?= csrf() ?><input type="hidden" name="period" value="<?= h($pid) ?>"><input type="hidden" name="action" value="paydate">
        <input type="date" name="pay_date" value="<?= h($p['pay_date']) ?>"><button class="btn">เปลี่ยนวันจ่าย</button></form>
      <form method="post" style="margin-top:12px"><?= csrf() ?><input type="hidden" name="period" value="<?= h($pid) ?>"><input type="hidden" name="action" value="approve">
        <button class="btn y full" <?= $ready['ready'] ? '' : 'disabled' ?>>อนุมัติและล็อกงวด</button>
        <?php if (!$ready['ready']): ?><div class="xs mut" style="margin-top:6px">แก้รายการสีแดงด้านบนให้ครบก่อน</div><?php endif; ?></form>
    <?php else: ?>
      <h3>งวดนี้ล็อกแล้ว</h3>
      <p class="sm">ข้อผิดพลาดหลังปิดงวด ให้ใส่เป็นรายการปรับปรุงในงวดถัดไป ถ้ายังไม่ได้โอนและจำเป็นต้องปลดล็อก:</p>
      <form method="post" class="row"><?= csrf() ?><input type="hidden" name="period" value="<?= h($pid) ?>"><input type="hidden" name="action" value="unapprove">
        <input name="reason" placeholder="เหตุผล" required><button class="btn red">ยกเลิกอนุมัติ</button></form>
    <?php endif; ?>
  </div>
</div>
<?php a_foot();
