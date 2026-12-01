<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
$me = require_supervisor();
$date = G('date') ?: today();
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = today();

if (is_post()) {
    check_csrf();
    $date = P('date') ?: today();
    $back = '/m/index.php?date=' . $date;
    $s = day_state($date);
    if ($s['locked']) fail($back, $s['why']);
    $siteId = (int)P('site_id');
    $newName = (string)P('new_site');
    if (!$siteId && $newName !== '') { $siteId = insert('INSERT INTO sites (name) VALUES (?)', [$newName]); audit($me['name'], "เพิ่มไซต์ใหม่ $newName"); }
    if (!$siteId) fail($back, 'เลือกไซต์ก่อน');
    $existing = one('SELECT * FROM site_days WHERE date = ? AND site_id = ?', [$date, $siteId]);
    if ($existing) {
        if ((int)$existing['checker_id'] !== (int)$me['id']) q('INSERT IGNORE INTO site_day_members VALUES (?,?)', [$existing['id'], $me['id']]);
        go('/m/site.php?id=' . $existing['id']);
    }
    $sdId = tx(function () use ($date, $siteId, $me) {
        $id = insert('INSERT INTO site_days (date, site_id, checker_id, opened_at) VALUES (?,?,?,?)', [$date, $siteId, $me['id'], stamp()]);
        // Start from the people who worked with this supervisor last time; they can be removed with a reason
        $last = val('SELECT MAX(date) FROM attendance WHERE recorded_by = ? AND date < ?', [$me['id'], $date]);
        $crew = [(int)$me['id'] => true];
        if ($last) foreach (all('SELECT DISTINCT employee_id FROM attendance WHERE recorded_by = ? AND date = ?', [$me['id'], $last]) as $r) $crew[(int)$r['employee_id']] = true;
        foreach (array_keys($crew) as $e) {
            if (!val("SELECT 1 FROM employees WHERE id = ? AND status = 'active' AND pay_type = 'daily'", [$e])) continue;
            if (val('SELECT 1 FROM attendance WHERE employee_id = ? AND date = ?', [$e, $date])) continue;
            q("INSERT INTO attendance (employee_id, date, site_day_id, status, fraction, ot, recorded_by, updated_at) VALUES (?,?,?,'work',1,0,?,?)", [$e, $date, $id, $me['id'], stamp()]);
        }
        return $id;
    });
    audit($me['name'], 'เปิดไซต์ ' . val('SELECT name FROM sites WHERE id = ?', [$siteId]) . " วันที่ $date");
    go('/m/site.php?id=' . $sdId);
}

$state = day_state($date);
$hol = holiday_name($date);
$mine = all("SELECT sd.*, s.name site, (SELECT COALESCE(SUM(fraction),0) FROM attendance a WHERE a.site_day_id = sd.id) n, e.name checker
    FROM site_days sd JOIN sites s ON s.id = sd.site_id JOIN employees e ON e.id = sd.checker_id
    WHERE sd.date = ? AND (sd.checker_id = ? OR sd.id IN (SELECT site_day_id FROM site_day_members WHERE employee_id = ?))", [$date, $me['id'], $me['id']]);
$others = all('SELECT sd.*, s.name site, e.name checker FROM site_days sd JOIN sites s ON s.id = sd.site_id JOIN employees e ON e.id = sd.checker_id
    WHERE sd.date = ? AND sd.checker_id <> ? AND sd.id NOT IN (SELECT site_day_id FROM site_day_members WHERE employee_id = ?)', [$date, $me['id'], $me['id']]);
$sites = all("SELECT id, CONCAT(name, IF(project IS NULL OR project = '', '', CONCAT(' · ', project))) name FROM sites WHERE active = 1 ORDER BY name");
$lastSite = val('SELECT site_id FROM site_days WHERE checker_id = ? AND date < ? ORDER BY date DESC LIMIT 1', [$me['id'], $date]);
$now = now_time();
$reminder = $date === today() && !$state['locked'] ? (
    !$mine && $now >= setting('morning_warn') ? 'ยังไม่ได้แจ้งเข้าไซต์วันนี้ ต้องเช็คเช้าก่อน ' . setting('morning_close') :
    ($mine && $now >= setting('day_warn') && array_filter($mine, fn($s) => (int)$s['checker_id'] === (int)$me['id'] && !$s['closed_at']) ? 'อย่าลืมใส่ OT แล้วกดปิดวันก่อน ' . setting('day_close') : '')) : '';

m_head('สวัสดี ' . ($me['nickname'] ?: $me['name']));
?>
<div class="mpad">
  <div class="row" style="justify-content:space-between;flex-wrap:nowrap">
    <a class="btn sm" href="<?= url('/m/index.php?date=' . add_days($date, -1)) ?>" aria-label="วันก่อน">‹</a>
    <b style="text-align:center"><?= th_day($date) ?></b>
    <a class="btn sm" href="<?= url('/m/index.php?date=' . add_days($date, 1)) ?>" aria-label="วันถัดไป">›</a>
  </div>
  <?php if ($hol): ?><div class="hol"><?= h($hol) ?> · คนที่มาทำงานได้ OT วันหยุด</div><?php endif; ?>
  <?= flash_html() ?>
  <?php if ($reminder): ?><div class="err"><?= h($reminder) ?></div><?php endif; ?>
  <?php if ($state['locked']): ?><div class="note"><?= h($state['why']) ?></div><?php endif; ?>

  <h2>ไซต์ของฉันวันนี้</h2>
  <?php if (!$mine): ?><p class="mut">ยังไม่ได้แจ้งว่าวันนี้เข้าที่ไหน</p><?php endif; ?>
  <?php foreach ($mine as $sd): ?>
    <a href="<?= url('/m/site.php?id=' . $sd['id']) ?>" class="card" style="display:flex;justify-content:space-between;gap:10px;text-decoration:none;margin-bottom:10px">
      <div><b><?= h($sd['site']) ?></b><div class="sm mut"><?= (int)$sd['checker_id'] === (int)$me['id'] ? 'ฉันเป็นผู้เช็ค' : 'ผู้เช็ค: ' . h($sd['checker']) ?> · <?= nf($sd['n']) ?> คน</div></div>
      <div style="text-align:right">
        <?= $sd['closed_at'] ? '<span class="tag ok">ปิดวันแล้ว</span>' : ($sd['confirmed_at'] ? '<span class="tag ok">ยืนยันเช้าแล้ว</span>' : '<span class="tag warn">ยังไม่ยืนยัน</span>') ?>
        <?= $sd['late'] ? '<div><span class="tag red">เช็คช้า</span></div>' : '' ?>
      </div>
    </a>
  <?php endforeach; ?>

  <?php if (!$state['locked']): ?>
  <form method="post" class="panel" style="display:grid;gap:10px;margin-top:8px"><?= csrf() ?>
    <input type="hidden" name="date" value="<?= h($date) ?>">
    <b><?= $mine ? '+ เปิดอีกไซต์ (วิ่งหลายงาน)' : 'วันนี้เข้าที่ไหน' ?></b>
    <select name="site_id"><?= options($sites, $mine ? null : $lastSite, '— เลือกไซต์ —') ?></select>
    <input name="new_site" placeholder="หรือพิมพ์ชื่อไซต์ใหม่">
    <button class="btn y">แจ้งเข้าไซต์</button>
    <span class="xs mut">ถ้าไซต์นี้มีหัวหน้าคนอื่นเปิดแล้ว คุณจะเข้าร่วม และคนนั้นเป็นผู้เช็ค · เช็คเช้าก่อน <?= h(setting('morning_close')) ?></span>
  </form>
  <?php endif; ?>

  <?php if ($others): ?>
    <h2>หัวหน้าคนอื่นวันนี้</h2>
    <?php foreach ($others as $o): ?><div class="sm" style="padding:6px 0;border-bottom:1px solid var(--line)"><?= h($o['site']) ?> · <?= h($o['checker']) ?></div><?php endforeach; ?>
  <?php endif; ?>
</div>
<?php m_foot('home');
