<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
$me = require_supervisor();
$sdId = (int)(G('id') ?: P('id'));
$sd = one('SELECT * FROM site_days WHERE id = ?', [$sdId]);
if (!$sd) go('/m/index.php');
if ((int)$sd['checker_id'] !== (int)$me['id'] && !val('SELECT 1 FROM site_day_members WHERE site_day_id = ? AND employee_id = ?', [$sdId, $me['id']])) go('/m/index.php');
$site = '/m/site.php?id=' . $sdId; $self = '/m/add.php?id=' . $sdId;

if (is_post()) {
    check_csrf();
    $s = day_state($sd['date'], $sd);
    if ($s['locked']) fail($site, $s['why']);
    if (P('action') === 'new') {
        $name = (string)P('name');
        if ($name === '') fail($self, 'ใส่ชื่อก่อน');
        tx(function () use ($name, $sd, $sdId, $me) {
            $id = insert("INSERT INTO employees (name, nickname, phone, position, role, pay_type, tax_type, start_date, status, needs_setup, opening_year) VALUES (?,?,?, 'คนมาใหม่', 'worker', 'daily', 'wht', ?, 'active', 1, ?)",
                [$name, P('nickname'), preg_replace('/\D/', '', (string)P('phone')), $sd['date'], (int)substr($sd['date'], 0, 4)]);
            q('UPDATE employees SET payee_id = ? WHERE id = ?', [$id, $id]);
            q("INSERT INTO attendance (employee_id, date, site_day_id, status, fraction, ot, recorded_by, updated_at) VALUES (?,?,?,'work',1,0,?,?)", [$id, $sd['date'], $sdId, $me['id'], stamp()]);
        });
        audit($me['name'], "เพิ่มคนมาใหม่ $name (รอตั้งค่าแรง)");
    } else {
        $emp = (int)P('employee_id'); $mode = P('mode') === 'half' ? 'half' : 'full';
        if (!$emp) fail($self, 'เลือกคนก่อน');
        tx(function () use ($emp, $mode, $sd, $sdId, $me) {
            $others = all("SELECT * FROM attendance WHERE employee_id = ? AND date = ? AND status = 'work' AND site_day_id IS NOT NULL AND site_day_id <> ?", [$emp, $sd['date'], $sdId]);
            foreach ($others as $o) $mode === 'full' ? q('DELETE FROM attendance WHERE id = ?', [$o['id']]) : q('UPDATE attendance SET fraction = 0.5 WHERE id = ?', [$o['id']]);
            $f = ($mode === 'full' || !$others) ? 1 : 0.5;
            q('DELETE FROM attendance WHERE employee_id = ? AND date = ? AND (site_day_id = ? OR site_day_id IS NULL)', [$emp, $sd['date'], $sdId]);
            q("INSERT INTO attendance (employee_id, date, site_day_id, status, fraction, ot, recorded_by, updated_at) VALUES (?,?,?,'work',?,0,?,?)", [$emp, $sd['date'], $sdId, $f, $me['id'], stamp()]);
        });
    }
    go($site);
}

$qtext = (string)G('q');
$sql = "SELECT e.* FROM employees e WHERE e.status = 'active' AND e.pay_type = 'daily' AND NOT EXISTS (SELECT 1 FROM attendance a WHERE a.employee_id = e.id AND a.site_day_id = ?)";
$params = [$sdId];
if ($qtext !== '') { $sql .= ' AND (e.name LIKE ? OR e.nickname LIKE ?)'; $params[] = "%$qtext%"; $params[] = "%$qtext%"; }
$people = all($sql . ' ORDER BY e.name', $params);
$R = ['sick' => 'ลาป่วย', 'personal' => 'ลากิจ', 'absent' => 'ขาด', 'off' => 'หยุด'];

m_head('เพิ่มคน', $site);
?>
<div class="mpad">
  <?= flash_html() ?>
  <form class="row" style="flex-wrap:nowrap"><input type="hidden" name="id" value="<?= $sdId ?>"><input name="q" value="<?= h($qtext) ?>" placeholder="ค้นชื่อ" style="flex:1"><button class="btn">ค้น</button></form>
  <div style="margin-top:10px">
  <?php foreach ($people as $p):
      $w = all('SELECT a.status, a.fraction, s.name site, c.name checker FROM attendance a LEFT JOIN site_days sd ON sd.id = a.site_day_id LEFT JOIN sites s ON s.id = sd.site_id LEFT JOIN employees c ON c.id = sd.checker_id WHERE a.employee_id = ? AND a.date = ?', [$p['id'], $sd['date']]);
      $busy = current(array_filter($w, fn($x) => $x['status'] === 'work')) ?: null;
      $away = current(array_filter($w, fn($x) => $x['status'] !== 'work')) ?: null; ?>
    <form method="post" class="person" style="opacity:<?= $busy ? '.75' : '1' ?>"><?= csrf() ?>
      <input type="hidden" name="id" value="<?= $sdId ?>"><input type="hidden" name="employee_id" value="<?= $p['id'] ?>">
      <div class="who"><b><?= h($p['name']) ?></b><span class="xs mut"><?= h($p['position']) ?></span></div>
      <?php if ($busy): ?><div class="sm mut">อยู่<?= h($busy['site']) ?> กับ <?= h($busy['checker']) ?><?= (float)$busy['fraction'] === 0.5 ? ' (ครึ่งวัน)' : '' ?></div><?php endif; ?>
      <?php if ($away): ?><div class="sm mut">ถูกลงว่า <?= $R[$away['status']] ?? h($away['status']) ?></div><?php endif; ?>
      <div class="row" style="margin-top:8px">
        <?php if ($busy): ?><button class="btn sm" name="mode" value="full">ย้ายมาทั้งวัน</button><button class="btn sm" name="mode" value="half">มาครึ่งวัน</button>
        <?php else: ?><button class="btn sm y" name="mode" value="full">เพิ่มเข้าไซต์นี้</button><?php endif; ?>
      </div>
    </form>
  <?php endforeach; ?>
  </div>
  <h2>+ คนมาใหม่</h2>
  <form method="post" class="panel" style="display:grid;gap:10px"><?= csrf() ?>
    <input type="hidden" name="id" value="<?= $sdId ?>"><input type="hidden" name="action" value="new">
    <label>ชื่อ-นามสกุล<input name="name" required></label>
    <label>ชื่อเล่น<input name="nickname"></label>
    <label>เบอร์โทร<input name="phone" inputmode="tel"></label>
    <button class="btn y">เพิ่มและเช็คชื่อวันนี้</button>
    <span class="xs mut">แอดมินจะเห็นป้าย "รอตั้งค่าแรง" และกรอกค่าแรง ประเภท และบัญชีให้ครบก่อนปิดงวด</span>
  </form>
</div>
<?php m_foot('home');
