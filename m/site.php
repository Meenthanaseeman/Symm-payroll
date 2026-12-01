<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
$me = require_supervisor();
$sdId = (int)(G('id') ?: P('id'));
$sd = one('SELECT sd.*, s.name site, e.name checker FROM site_days sd JOIN sites s ON s.id = sd.site_id JOIN employees e ON e.id = sd.checker_id WHERE sd.id = ?', [$sdId]);
if (!$sd) go('/m/index.php');
$isChecker = (int)$sd['checker_id'] === (int)$me['id'];
if (!$isChecker && !val('SELECT 1 FROM site_day_members WHERE site_day_id = ? AND employee_id = ?', [$sdId, $me['id']])) go('/m/index.php');
$self = '/m/site.php?id=' . $sdId;

if (is_post()) {
    check_csrf();
    $s = day_state($sd['date'], $sd);
    if ($s['locked']) fail($self, $s['why']);
    $a = P('action'); $emp = (int)P('emp');
    $elsewhere = fn($e) => (float)val("SELECT COALESCE(SUM(fraction),0) FROM attendance WHERE employee_id = ? AND date = ? AND status = 'work' AND site_day_id IS NOT NULL AND site_day_id <> ?", [$e, $sd['date'], $sdId]);
    if ($a === 'status') {
        $st = P('status');
        tx(function () use ($st, $emp, $sd, $sdId, $me, $elsewhere, $self) {
            if ($st === 'work' || $st === 'half') {
                $f = $st === 'work' ? 1 : 0.5;
                if ($elsewhere($emp) + $f > 1) fail($self, 'คนนี้ถูกเช็คที่ไซต์อื่นแล้ว รวมเกิน 1 วัน');
                q('DELETE FROM attendance WHERE employee_id = ? AND date = ? AND site_day_id IS NULL', [$emp, $sd['date']]);
                $row = val('SELECT id FROM attendance WHERE employee_id = ? AND date = ? AND site_day_id = ?', [$emp, $sd['date'], $sdId]);
                if ($row) q("UPDATE attendance SET status = 'work', fraction = ?, recorded_by = ?, updated_at = ? WHERE id = ?", [$f, $me['id'], stamp(), $row]);
                else q("INSERT INTO attendance (employee_id, date, site_day_id, status, fraction, ot, recorded_by, updated_at) VALUES (?,?,?,'work',?,0,?,?)", [$emp, $sd['date'], $sdId, $f, $me['id'], stamp()]);
            } elseif (in_array($st, ['sick', 'personal', 'absent'], true)) {
                q('DELETE FROM attendance WHERE employee_id = ? AND date = ? AND (site_day_id = ? OR site_day_id IS NULL)', [$emp, $sd['date'], $sdId]);
                if (!$elsewhere($emp)) q('INSERT INTO attendance (employee_id, date, site_day_id, status, fraction, ot, recorded_by, updated_at) VALUES (?,?,NULL,?,0,0,?,?)', [$emp, $sd['date'], $st, $me['id'], stamp()]);
            } elseif ($st === 'elsewhere') {
                q('DELETE FROM attendance WHERE employee_id = ? AND date = ? AND site_day_id = ?', [$emp, $sd['date'], $sdId]);
            }
        });
    } elseif ($a === 'ot') {
        $row = one("SELECT * FROM attendance WHERE employee_id = ? AND date = ? AND site_day_id = ? AND status = 'work'", [$emp, $sd['date'], $sdId]);
        if ($row) q('UPDATE attendance SET ot = ?, recorded_by = ?, updated_at = ? WHERE id = ?', [max(0, min(num('ot_max_day'), $row['ot'] + PN('delta'))), $me['id'], stamp(), $row['id']]);
    } elseif ($a === 'confirm' || $a === 'close') {
        if (!$isChecker) fail($self, 'เฉพาะผู้เช็คของไซต์นี้ที่กดได้');
        if ($a === 'confirm') {
            $late = ($sd['date'] < today() || ($sd['date'] === today() && now_time() > setting('morning_close'))) ? 1 : 0;
            if (!$sd['confirmed_at']) q('UPDATE site_days SET confirmed_at = ?, late = ? WHERE id = ?', [stamp(), $late, $sdId]);
            audit($me['name'], "ยืนยันเช็คชื่อ {$sd['site']} วันที่ {$sd['date']}");
        } else {
            q('UPDATE site_days SET closed_at = ?, confirmed_at = COALESCE(confirmed_at, ?) WHERE id = ?', [stamp(), stamp(), $sdId]);
            audit($me['name'], "ปิดวัน {$sd['site']} วันที่ {$sd['date']}");
        }
    }
    go($self);
}

$state = day_state($sd['date'], $sd);
$dis = $state['locked'] ? 'disabled' : '';
$hol = holiday_name($sd['date']);
$members = array_column(all('SELECT e.name FROM site_day_members m JOIN employees e ON e.id = m.employee_id WHERE m.site_day_id = ?', [$sdId]), 'name');
$crew = all("SELECT a.*, e.name, e.needs_setup FROM attendance a JOIN employees e ON e.id = a.employee_id WHERE a.site_day_id = ? ORDER BY e.role = 'supervisor' DESC, e.id", [$sdId]);
$away = all('SELECT a.*, e.name FROM attendance a JOIN employees e ON e.id = a.employee_id
             WHERE a.date = ? AND a.site_day_id IS NULL AND (a.recorded_by = ? OR a.recorded_by IN (SELECT employee_id FROM site_day_members WHERE site_day_id = ?))', [$sd['date'], $sd['checker_id'], $sdId]);
$came = array_sum(array_column($crew, 'fraction'));
$BTN = [['work', 'มา', 'work'], ['half', '½ วัน', 'half'], ['sick', 'ป่วย', 'leave'], ['personal', 'กิจ', 'leave'], ['absent', 'ขาด', 'absent']];
$REASON = ['sick' => 'ลาป่วย', 'personal' => 'ลากิจ', 'absent' => 'ขาด (หยุดไม่แจ้ง)'];
$tag = $sd['closed_at'] ? '<span class="tag ok">ปิดวันแล้ว</span>' : ($sd['confirmed_at'] ? '<span class="tag ok">ยืนยันแล้ว</span>' : '<span class="tag warn">ยังไม่ยืนยัน</span>');
$hidden = fn($extra) => csrf() . '<input type="hidden" name="id" value="' . $sdId . '">' . $extra;

m_head($sd['site'], '/m/index.php?date=' . $sd['date'], $tag);
?>
<div class="mpad">
  <div class="sm mut"><?= th_day($sd['date']) ?> · ผู้เช็ค <?= h($sd['checker']) ?><?= $members ? ' · เข้าร่วม: ' . h(implode(', ', $members)) : '' ?></div>
  <?php if ($hol): ?><div class="hol"><?= h($hol) ?> · คนที่มาได้ OT วันหยุด</div><?php endif; ?>
  <?= flash_html() ?>
  <?php if ($state['locked']): ?><div class="note"><?= h($state['why']) ?></div><?php endif; ?>
  <?php if (!empty($state['late'])): ?><div class="note">เลยเวลาเช็คเช้า <?= h(setting('morning_close')) ?> แล้ว ยืนยันได้แต่จะติดป้าย "เช็คช้า"</div><?php endif; ?>
  <div class="row" style="justify-content:space-between;margin:10px 0">
    <span class="big">มา <?= nf($came) ?></span>
    <?php if (!$dis): ?><a class="btn" href="<?= url('/m/add.php?id=' . $sdId) ?>">+ เพิ่มคน / คนใหม่</a><?php endif; ?>
  </div>

  <?php foreach ($crew as $a): $cur = (float)$a['fraction'] === 0.5 ? 'half' : 'work'; ?>
    <div class="person">
      <div class="who"><b><?= h($a['name']) ?></b><?= $a['needs_setup'] ? '<span class="tag warn">รอตั้งค่าแรง</span>' : '' ?></div>
      <form method="post" class="seg" style="grid-template-columns:repeat(5,1fr)" data-keep><?= $hidden('<input type="hidden" name="action" value="status"><input type="hidden" name="emp" value="' . $a['employee_id'] . '">') ?>
        <?php foreach ($BTN as [$k, $l, $cls]): ?><button name="status" value="<?= $k ?>" class="<?= $cls . ($cur === $k ? ' on' : '') ?>" <?= $dis ?>><?= $l ?></button><?php endforeach; ?>
      </form>
      <div class="ot"><span>OT</span>
        <form method="post" class="step" data-keep><?= $hidden('<input type="hidden" name="action" value="ot"><input type="hidden" name="emp" value="' . $a['employee_id'] . '">') ?>
          <button name="delta" value="-1" aria-label="ลด OT" <?= $dis ?>>−</button>
          <b style="min-width:3.5em;text-align:center"><?= nf($a['ot']) ?> ชม.</b>
          <button name="delta" value="1" aria-label="เพิ่ม OT" <?= $dis ?>>+</button>
        </form>
      </div>
      <?php if (!$dis): ?><form method="post" data-keep><?= $hidden('<input type="hidden" name="action" value="status"><input type="hidden" name="emp" value="' . $a['employee_id'] . '">') ?>
        <button name="status" value="elsewhere" class="btn sm" style="margin-top:8px;border:0;padding:0;min-height:0;color:var(--mut)">เอาออก: ไปไซต์อื่น</button></form><?php endif; ?>
    </div>
  <?php endforeach; ?>

  <?php if ($away): ?>
    <h2>ไม่มาวันนี้</h2>
    <?php foreach ($away as $a): ?>
      <form method="post" class="row" style="justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--line)" data-keep>
        <?= $hidden('<input type="hidden" name="action" value="status"><input type="hidden" name="emp" value="' . $a['employee_id'] . '">') ?>
        <span><b><?= h($a['name']) ?></b> · <span class="mut"><?= $REASON[$a['status']] ?? h($a['status']) ?></span></span>
        <?php if (!$dis): ?><button class="btn sm" name="status" value="work">มาแล้ว</button><?php endif; ?>
      </form>
    <?php endforeach; ?>
  <?php endif; ?>

  <div class="dock">
    <?php if ($isChecker): ?>
      <form method="post"><?= $hidden('') ?>
        <?php if (!$sd['confirmed_at']): ?><button class="btn y" name="action" value="confirm" <?= $dis ?>>ยืนยันเช็คชื่อเช้า <?= count($crew) ?> คน</button>
        <?php else: ?><button class="btn dark" name="action" value="close" <?= $dis ?>><?= $sd['closed_at'] ? 'ปิดวันอีกครั้ง (หลังแก้ OT)' : 'ปิดวัน (ใส่ OT แล้ว) ก่อน ' . h(setting('day_close')) ?></button><?php endif; ?>
      </form>
    <?php else: ?><div class="note">ผู้เช็คของไซต์นี้คือ <?= h($sd['checker']) ?> คุณเพิ่มคนได้ แต่ <?= h($sd['checker']) ?> เป็นคนกดยืนยัน</div><?php endif; ?>
  </div>
</div>
<?php m_foot('home');
