<?php
function page_head(string $title, string $bodyClass = ''): void { ?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> · ระบบค่าแรง</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('/assets/style.css') ?>">
<link rel="manifest" href="<?= url('/manifest.json') ?>">
<meta name="theme-color" content="#161615">
</head>
<body class="<?= h($bodyClass) ?>">
<?php }

function flash_html(): string {
    $o = '';
    if ($e = take_flash('err')) $o .= '<div class="err">' . h($e) . '</div>';
    if ($m = take_flash('ok')) $o .= '<div class="note">' . h($m) . '</div>';
    return $o;
}

// ---------- supervisor (mobile) ----------
function m_head(string $title, ?string $back = null, string $right = ''): void {
    page_head($title); ?>
<div class="m">
  <div class="mbar"><?php if ($back): ?><a class="btn sm" href="<?= url($back) ?>">‹</a><?php endif; ?>
    <b style="flex:1"><?= h($title) ?></b><?= $right ?></div>
<?php }
function m_foot(string $active): void {
    $items = [['/m/index.php', 'เช็คชื่อ', 'home'], ['/m/advance.php', 'บิล / Advance', 'adv'], ['/m/me.php', 'บัญชี', 'me']]; ?>
  <nav class="mnav"><?php foreach ($items as [$href, $label, $k]): ?><a href="<?= url($href) ?>" class="<?= $k === $active ? 'on' : '' ?>"><?= $label ?></a><?php endforeach; ?></nav>
</div>
<script src="<?= url('/assets/app.js') ?>"></script>
</body></html>
<?php }

// ---------- admin ----------
function a_head(string $title, string $active): void {
    page_head($title);
    $items = [['today', 'สรุปวันนี้'], ['attendance', 'ตารางเช็คชื่อ'], ['period', 'คำนวณงวด / ปิดงวด'], ['transfers', 'โอนเงิน'], ['money', 'เบิก / Advance'],
              ['installments', 'รายการผ่อน'], ['meters', 'จดมิเตอร์'], ['employees', 'ลูกจ้าง'], ['settings', 'ตั้งค่า'], ['log', 'ประวัติการแก้ไข']]; ?>
<div class="a">
  <nav class="side"><b>ระบบค่าแรง</b>
    <?php foreach ($items as [$k, $l]): ?><a href="<?= url("/admin/$k.php") ?>" class="<?= $k === $active ? 'on' : '' ?>"><?= $l ?></a><?php endforeach; ?>
    <a href="<?= url('/logout.php') ?>" style="margin-top:16px;color:#9c9b95">ออกจากระบบ</a>
  </nav>
  <main class="main"><?= flash_html() ?>
<?php }
function a_foot(): void { ?>
  </main>
</div>
<script src="<?= url('/assets/app.js') ?>"></script>
</body></html>
<?php }

const PERIOD_STATUS = ['open' => 'เปิด', 'draft' => 'ร่าง', 'approved' => 'อนุมัติแล้ว', 'paid' => 'จ่ายแล้ว'];
function period_picker(string $value, string $path): string {
    $o = '<form action="' . url($path) . '" class="row noprint"><label>งวด<select name="period">';
    foreach (all('SELECT * FROM periods ORDER BY id DESC') as $p)
        $o .= '<option value="' . h($p['id']) . '"' . ($p['id'] === $value ? ' selected' : '') . '>' . h(period_label($p['id'], cutoff())) . ' · ' . PERIOD_STATUS[$p['status']] . '</option>';
    return $o . '</select></label><button class="btn">เปิด</button></form>';
}
function options(array $rows, $selected = null, string $empty = ''): string {
    $o = $empty !== '' ? '<option value="">' . h($empty) . '</option>' : '';
    foreach ($rows as $r) $o .= '<option value="' . h($r['id']) . '"' . ((string)$r['id'] === (string)$selected ? ' selected' : '') . '>' . h($r['name']) . '</option>';
    return $o;
}
// A one-button POST form (status buttons, approve, delete …)
function btn_form(string $action, array $fields, string $label, string $class = 'btn sm', string $extra = ''): string {
    $o = '<form method="post" action="' . url($action) . '" style="display:inline" data-keep>' . csrf();
    foreach ($fields as $k => $v) $o .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    return $o . '<button class="' . h($class) . '" ' . $extra . '>' . $label . '</button></form>';
}
