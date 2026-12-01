<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
require_admin();
$showAll = G('all') === '1';
$emps = all('SELECT * FROM employees ' . ($showAll ? '' : "WHERE status = 'active'") . ' ORDER BY status, id');
$TT = ['sso' => 'เข้า สปส.', 'wht' => 'หัก 3%', 'none' => 'ไม่หัก'];
a_head('ลูกจ้าง', 'employees'); ?>
<div class="row" style="justify-content:space-between">
  <h1>ลูกจ้าง</h1>
  <div class="row"><a class="btn" href="<?= url('/admin/employees.php' . ($showAll ? '' : '?all=1')) ?>"><?= $showAll ? 'เฉพาะที่ทำงานอยู่' : 'รวมคนที่ลาออก' ?></a><a class="btn y" href="<?= url('/admin/employee.php') ?>">+ เพิ่มลูกจ้าง</a></div>
</div>
<div class="scroll"><table>
  <thead><tr><th>ชื่อ</th><th>ตำแหน่ง</th><th>บทบาท</th><th>แบบจ่าย</th><th class="num">ค่าแรง/วัน</th><th class="num">เบี้ยเลี้ยง</th><th>สปส./ภาษี</th><th>บัญชี</th><th>สถานะ</th></tr></thead>
  <tbody>
  <?php foreach ($emps as $e): $t = terms_on((int)$e['id'], today()); ?>
    <tr>
      <td><a href="<?= url('/admin/employee.php?id=' . $e['id']) ?>"><b><?= h($e['name']) ?></b></a> <?= $e['needs_setup'] ? '<span class="tag warn">รอตั้งค่าแรง</span>' : '' ?></td>
      <td class="sm"><?= h($e['position']) ?></td>
      <td class="sm"><?= $e['role'] === 'supervisor' ? 'หัวหน้างาน' : 'พนักงาน' ?><?= $e['can_advance'] ? ' · Advance' : '' ?></td>
      <td class="sm"><?= $e['pay_type'] === 'monthly' ? 'เหมาเดือน' : 'รายวัน' ?></td>
      <td class="num"><?= $e['pay_type'] === 'monthly' ? ($t ? f0($t['monthly']) . '/ด.' : '–') : ($t ? nf($t['rate']) : '–') ?></td>
      <td class="num"><?= $t ? nf($t['allowance']) : '–' ?></td>
      <td class="sm"><?= $TT[$e['tax_type']] ?? '' ?></td>
      <td class="sm"><?= $e['payee_id'] && (int)$e['payee_id'] !== (int)$e['id'] ? 'โอนเข้าบัญชีของ ' . h(employee((int)$e['payee_id'])['name'] ?? '') : h($e['bank'] . ' ' . $e['account_no']) ?></td>
      <td class="sm"><?= $e['status'] === 'active' ? 'ทำงานอยู่' : 'ลาออก ' . ($e['end_date'] ? th_date($e['end_date']) : '') ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php a_foot();
