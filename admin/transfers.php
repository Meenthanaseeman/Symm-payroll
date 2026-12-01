<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
$me = require_admin();
$pid = G('period') ?: (P('period') ?: prev_period(current_period()));
if (!preg_match('/^\d{4}-\d{2}$/', $pid)) $pid = prev_period(current_period());
$self = '/admin/transfers.php?period=' . $pid;

if (is_post()) {
    check_csrf();
    $payee = (int)P('payee');
    $done = (int)val('SELECT MIN(transferred) FROM payslips WHERE period_id = ? AND payee_id = ?', [$pid, $payee]);
    // transfers are grouped by payee: everyone paid into the same account is marked together
    q('UPDATE payslips SET transferred = ?, transferred_at = ? WHERE period_id = ? AND payee_id = ?', [$done ? 0 : 1, $done ? null : stamp(), $pid, $payee]);
    $left = (int)val('SELECT COUNT(*) FROM payslips WHERE period_id = ? AND transferred = 0 AND net > 0', [$pid]);
    q('UPDATE periods SET status = ? WHERE id = ?', [$left ? 'approved' : 'paid', $pid]);
    audit($me['name'], ($done ? 'ยกเลิกโอน' : 'โอนแล้ว') . " งวด $pid บัญชี #$payee");
    go($self);
}

$p = ensure_period($pid);
$locked = in_array($p['status'], ['approved', 'paid'], true);
$rows = $locked ? all("SELECT ps.payee_id, SUM(ps.net) amt, MIN(ps.transferred) done, MAX(ps.transferred_at) at, GROUP_CONCAT(e.name ORDER BY e.id SEPARATOR ' + ') who
    FROM payslips ps JOIN employees e ON e.id = ps.employee_id WHERE ps.period_id = ? AND ps.net > 0 GROUP BY ps.payee_id ORDER BY done, ps.payee_id", [$pid]) : [];
$left = array_filter($rows, fn($r) => !$r['done']);

a_head('โอนเงิน', 'transfers'); ?>
<div class="row" style="justify-content:space-between">
  <div><h1>โอนเงิน</h1><div class="mut">งวด <?= period_label($pid, cutoff()) ?> · จ่ายวันที่ <?= th_date($p['pay_date']) ?></div></div>
  <?= period_picker($pid, '/admin/transfers.php') ?>
</div>
<?php if (!$locked): ?><div class="note">งวดนี้ยังไม่ได้อนุมัติ <a href="<?= url('/admin/period.php?period=' . $pid) ?>">ไปอนุมัติก่อน</a></div>
<?php else: ?>
  <div class="kpis">
    <div class="kpi y"><b><?= count($rows) - count($left) ?>/<?= count($rows) ?></b><span>โอนแล้ว (บัญชี)</span></div>
    <div class="kpi"><b><?= fm(array_sum(array_column($left, 'amt'))) ?></b><span>คงเหลือต้องโอน</span></div>
  </div>
  <div class="scroll"><table>
    <thead><tr><th>บัญชีผู้รับ</th><th>ยอดของ</th><th class="num">ยอดโอน</th><th></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $e = employee((int)$r['payee_id']); ?>
      <tr style="opacity:<?= $r['done'] ? '.55' : '1' ?>">
        <td><b><?= h($e['account_name'] ?: $e['name']) ?></b><div class="sm mut"><?= h($e['bank']) ?> <?= h($e['account_no'] ?: 'ยังไม่มีเลขบัญชี') ?></div></td>
        <td class="sm"><?= h($r['who']) ?></td>
        <td class="num"><b><?= fm($r['amt']) ?></b></td>
        <td><div class="row" style="gap:6px"><?php if ($e['account_no']): ?><button class="btn sm" data-copy="<?= h($e['account_no']) ?>">คัดลอกเลขบัญชี</button><?php endif; ?>
          <button class="btn sm" data-copy="<?= number_format((float)$r['amt'], 2, '.', '') ?>">คัดลอกยอด</button></div></td>
        <td><?= btn_form('/admin/transfers.php', ['period' => $pid, 'payee' => $r['payee_id']], $r['done'] ? 'โอนแล้ว ' . substr((string)$r['at'], 11, 5) . ' (ยกเลิก)' : 'ติ๊กโอนแล้ว', $r['done'] ? 'btn sm' : 'btn sm y') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="sm mut">ใบนำจ่ายรายคนอยู่ในหน้าคำนวณงวด กดชื่อแล้วพิมพ์หรือแคปส่งไลน์</p>
<?php endif; ?>
<?php a_foot();
