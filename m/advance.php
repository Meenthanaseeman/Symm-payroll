<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
$me = require_supervisor();
$self = '/m/advance.php';
$period = current_period();

if (is_post()) {
    check_csrf();
    $amount = PN('amount');
    if (!($amount > 0)) fail($self, 'ใส่ยอดเงินก่อน');
    if (P('action') === 'bill') {
        $date = today(); $day = (int)substr($date, 8);
        $per = period_of($date, cutoff());
        if ($day > num('bill_deadline_day') && $day <= cutoff()) $per = next_period($per);
        $photo = null;
        $f = $_FILES['photo'] ?? null;
        if ($f && $f['error'] === UPLOAD_ERR_OK && $f['size'] > 0) {
            $info = @getimagesize($f['tmp_name']);
            $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
            if (!$ext) fail($self, 'ไฟล์รูปไม่ถูกต้อง ใช้ JPG หรือ PNG');
            $photo = date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
            move_uploaded_file($f['tmp_name'], __DIR__ . '/../uploads/' . $photo);
        } elseif ($f && $f['error'] === UPLOAD_ERR_INI_SIZE) fail($self, 'รูปใหญ่เกินไป');
        q("INSERT INTO advance_ledger (employee_id, date, kind, amount, site_id, category, tax_invoice, note, photo, status, period_id) VALUES (?,?, 'bill', ?,?,?,?,?,?, 'pending', ?)",
          [$me['id'], $date, $amount, (int)P('site_id') ?: null, P('category') ?: 'อื่นๆ', P('tax_invoice') ? 1 : 0, P('note'), $photo, $per]);
        audit($me['name'], 'ส่งบิล ' . fm($amount));
        flash('ok', 'ส่งบิลแล้ว รอแอดมินอนุมัติ');
    } else {
        if (!$me['can_advance']) fail($self, 'ยังไม่ได้เปิดสิทธิ์รับ Advance');
        $max = num('advance_max_outstanding');
        if ($max > 0) {
            $bal = (float)val("SELECT COALESCE(SUM(IF(kind = 'received', amount, -amount)),0) FROM advance_ledger WHERE employee_id = ? AND period_id = ? AND status <> 'rejected'", [$me['id'], $period]);
            if ($bal + $amount > $max) fail($self, 'ยอดค้างจะเกิน ' . f0($max) . ' บาท เคลียร์บิลก่อน');
        }
        q("INSERT INTO advance_ledger (employee_id, date, kind, amount, site_id, note, status, period_id) VALUES (?,?, 'received', ?,?,?, 'pending', ?)",
          [$me['id'], today(), $amount, (int)P('site_id') ?: null, P('note'), $period]);
        audit($me['name'], 'ขอ Advance ' . fm($amount));
        flash('ok', 'ส่งคำขอแล้ว รอแอดมินอนุมัติ');
    }
    go($self);
}

$L = all('SELECT l.*, s.name site FROM advance_ledger l LEFT JOIN sites s ON s.id = l.site_id WHERE l.employee_id = ? AND l.period_id = ? ORDER BY l.date DESC, l.id DESC', [$me['id'], $period]);
$received = $bills = 0;
foreach ($L as $x) { if ($x['kind'] === 'received' && $x['status'] === 'approved') $received += $x['amount']; if ($x['kind'] === 'bill' && $x['status'] !== 'rejected') $bills += $x['amount']; }
$bal = $received - $bills;
$sites = all('SELECT id, name FROM sites WHERE active = 1 ORDER BY name');
$todaySite = val('SELECT site_id FROM site_days WHERE date = ? AND checker_id = ? ORDER BY id DESC LIMIT 1', [today(), $me['id']]);
$ST = ['pending' => ['รออนุมัติ', 'warn'], 'approved' => ['อนุมัติแล้ว', 'ok'], 'rejected' => ['ไม่อนุมัติ', 'red']];

m_head('บิล / Advance', null, '<span class="xs mut">งวด ' . h(period_label($period, cutoff())) . '</span>');
?>
<div class="mpad">
  <?= flash_html() ?>
  <div class="panel">
    <div class="sm mut"><?= $bal > 0 ? 'ยอดที่ยังต้องเคลียร์ด้วยบิล' : ($bal < 0 ? 'ออกเงินเองเกิน (บริษัทคืนให้ตอนตัดยอด)' : 'เคลียร์ครบแล้ว') ?></div>
    <div class="big"><?= fm(abs($bal)) ?></div>
    <div class="sm mut">รับ Advance <?= fm($received) ?> · ส่งบิล <?= fm($bills) ?></div>
  </div>

  <h2>+ ส่งบิล</h2>
  <form method="post" enctype="multipart/form-data" class="card" style="display:grid;gap:10px"><?= csrf() ?><input type="hidden" name="action" value="bill">
    <label>รูปบิล<input type="file" name="photo" accept="image/*" capture="environment" data-shrink></label>
    <label>ยอดเงิน (บาท)<input name="amount" type="number" inputmode="decimal" step="0.01" min="0" required></label>
    <label>ไซต์<select name="site_id"><?= options($sites, $todaySite, '—') ?></select></label>
    <label>หมวด<select name="category"><option>วัสดุ</option><option>อุปกรณ์</option><option>อาหาร</option><option>อื่นๆ</option></select></label>
    <label>รายละเอียด<input name="note" placeholder="ซื้ออะไร ที่ไหน"></label>
    <label style="display:flex;gap:8px;align-items:center;color:var(--ink)"><input type="checkbox" name="tax_invoice" value="1" style="min-height:0;width:22px;height:22px"> เป็นใบกำกับภาษี</label>
    <button class="btn y">ส่งบิล</button>
    <span class="xs mut">เก็บบิลตัวจริงไว้ส่งแอดมินตอนท้ายเดือน</span>
  </form>

  <?php if ($me['can_advance']): ?>
  <h2>+ ขอ Advance</h2>
  <form method="post" class="card" style="display:grid;gap:10px"><?= csrf() ?><input type="hidden" name="action" value="request">
    <label>ยอดเงิน (บาท)<input name="amount" type="number" inputmode="decimal" min="0" required></label>
    <label>ไซต์<select name="site_id"><?= options($sites, $todaySite, '—') ?></select></label>
    <label>ใช้ทำอะไร<input name="note" required></label>
    <button class="btn">ส่งคำขอ</button>
  </form>
  <?php endif; ?>

  <h2>รายการงวดนี้</h2>
  <?php if (!$L): ?><p class="mut">ยังไม่มีรายการ</p><?php endif; ?>
  <?php foreach ($L as $x): ?>
    <div class="row" style="justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--line);flex-wrap:nowrap">
      <div><b><?= $x['kind'] === 'received' ? 'รับ Advance' : h($x['category']) ?></b> <span class="tag <?= $ST[$x['status']][1] ?>"><?= $ST[$x['status']][0] ?></span>
        <div class="xs mut"><?= th_date($x['date']) ?><?= $x['site'] ? ' · ' . h($x['site']) : '' ?><?= $x['note'] ? ' · ' . h($x['note']) : '' ?></div></div>
      <b class="num"><?= $x['kind'] === 'received' ? '+' : '−' ?><?= fm($x['amount']) ?></b>
    </div>
  <?php endforeach; ?>
</div>
<?php m_foot('adv');
