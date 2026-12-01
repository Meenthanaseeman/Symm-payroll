<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
require __DIR__ . '/../inc/payroll.php';
require_admin();
$pid = G('period'); $emp = (int)G('emp');
if (!preg_match('/^\d{4}-\d{2}$/', $pid)) go('/admin/period.php');
$s = null;
foreach (period_slips($pid) as $x) if ((int)$x['emp']['id'] === $emp) $s = $x;
a_head('ใบนำจ่าย', 'period');
if (!$s) { echo '<p>ไม่พบ</p>'; a_foot(); exit; }
$payee = employee($s['payee']);
?>
<div class="row noprint" style="margin-bottom:12px"><a class="btn" href="<?= url('/admin/period.php?period=' . $pid) ?>">‹ กลับ</a>
  <button class="btn" onclick="window.print()">พิมพ์ / บันทึก PDF</button><span class="sm mut">หรือแคปหน้าจอส่งไลน์</span></div>
<div class="slip">
  <div class="row" style="justify-content:space-between;border-bottom:1.5px solid var(--ink);padding-bottom:8px"><b>ใบนำจ่ายเงินค่าแรง</b><span class="sm"><?= period_label($pid, cutoff()) ?></span></div>
  <div style="margin:8px 0"><b><?= h($s['emp']['name']) ?></b><div class="sm mut"><?= h($s['emp']['position']) ?> · โอนเข้า <?= h(($payee['bank'] ?? '') . ' ' . ($payee['account_no'] ?? '')) ?><?= $payee && (int)$payee['id'] !== (int)$s['emp']['id'] ? ' (' . h($payee['name']) . ')' : '' ?></div></div>
  <div class="sec">รายการรับ</div>
  <?php foreach ($s['rec'] as $r): ?><div class="ln"><span><?= h($r[0]) ?></span><span class="num"><?= fm($r[1]) ?></span></div><?php endforeach; ?>
  <div class="ln"><b>รวมรับ</b><b class="num"><?= fm($s['gross']) ?></b></div>
  <div class="sec">รายการหัก</div>
  <?php if ($s['ded']): foreach ($s['ded'] as $r): ?><div class="ln"><span><?= h($r[0]) ?></span><span class="num"><?= fm($r[1]) ?></span></div><?php endforeach; else: ?><div class="ln mut">ไม่มี</div><?php endif; ?>
  <div class="ln"><b>รวมหัก</b><b class="num"><?= fm($s['dsum']) ?></b></div>
  <?php if ($s['st']['sick'] || $s['st']['personal'] || $s['st']['absent']): ?>
    <div class="xs mut" style="margin-top:6px">ลาป่วย <?= $s['st']['sick'] ?> (ได้ค่าจ้าง <?= $s['st']['sickPaid'] ?>) · ลากิจ <?= $s['st']['personal'] ?> (ได้ค่าจ้าง <?= $s['st']['personalPaid'] ?>) · ขาด <?= $s['st']['absent'] ?></div>
  <?php endif; ?>
  <div class="net"><span>รับสุทธิ</span><span><?= fm($s['net']) ?></span></div>
</div>
<?php if ($s['warn']): ?><div class="note noprint"><?= h(implode(' · ', $s['warn'])) ?></div><?php endif; ?>
<?php a_foot();
