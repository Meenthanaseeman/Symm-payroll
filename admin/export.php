<?php
// Excel export in the same shape as the original บันทึกค่าแรง workbook.
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/payroll.php';
require __DIR__ . '/../inc/xlsx.php';
require_admin();
$pid = G('period');
if (!preg_match('/^\d{4}-\d{2}$/', $pid)) go('/admin/period.php');
$p = ensure_period($pid);
$slips = period_slips($pid);
$days = days_between($p['start_date'], $p['end_date']);
$label = period_label($pid, cutoff());
$x = new Xlsx();

// 1. attendance grid, same shape as บันทึกค่าแรง69
$g = $x->sheet('บันทึกค่าแรง');
$g->set(1, 1, "บันทึกค่าแรง งวด $label", 6);
$hdr = ['ลำดับ', 'ชื่อ', 'รวมวันทำงาน', 'เบี้ยเลี้ยง (วัน)', 'OT (วันหยุด)', 'OT (ชม.)'];
foreach ($days as $d) { $hdr[] = (int)substr($d, 8); $hdr[] = 'OT.'; }
$g->row(2, $hdr, 4);
$att = [];
foreach (all('SELECT employee_id, date, status, fraction, ot FROM attendance WHERE date BETWEEN ? AND ?', [$p['start_date'], $p['end_date']]) as $r) {
    $k = $r['employee_id'] . '|' . $r['date'];
    $att[$k] ??= ['f' => 0, 'ot' => 0, 's' => null];
    if ($r['status'] === 'work') { $att[$k]['f'] += $r['fraction']; $att[$k]['ot'] += $r['ot']; } else $att[$k]['s'] = $r['status'];
}
$row = 3; $i = 0;
foreach ($slips as $s) {
    if ($s['emp']['pay_type'] !== 'daily') continue;
    $g->row($row, [++$i, $s['emp']['name'], $s['st']['work'], $s['st']['work'], $s['st']['holW'], $s['st']['ot']]);
    foreach ($days as $j => $d) {
        $c = $att[$s['emp']['id'] . '|' . $d] ?? null;
        $col = 7 + $j * 2; $st = is_holiday($d) ? 5 : 0;
        $v = $c ? ($c['f'] ?: (['sick' => 'ป', 'personal' => 'ก', 'absent' => 'ข'][$c['s']] ?? '')) : '';
        if ($v !== '' || $st) $g->set($row, $col, $v === '' ? '' : $v, $st);
        if ($c && $c['ot']) $g->set($row, $col + 1, $c['ot'], $st);
    }
    $row++;
}
$g->width(2, 24);

// 2. one sheet per person: payslip + year summary
foreach ($slips as $s) {
    $ws = $x->sheet($s['emp']['nickname'] ?: $s['emp']['name']);
    $payee = employee((int)$s['payee']);
    foreach ([2 => 34, 3 => 14, 5 => 34, 6 => 14] as $c => $w) $ws->width($c, $w);
    $ws->set(2, 2, 'ใบนำจ่ายเงินค่าแรง', 6);
    $ws->row(3, ['ชื่อ', $s['emp']['name']], 0, 2);
    $ws->row(4, ['งวด', $label], 0, 2);
    $ws->row(5, [$payee['bank'] ?? 'บัญชี', ($payee['account_no'] ?? '') . ($payee && (int)$payee['id'] !== (int)$s['emp']['id'] ? " ({$payee['name']})" : '')], 0, 2);
    $top = 7;
    $ws->row($top, ['ลำดับ', 'รายการรับ', 'จำนวน', null, 'รายการหัก', 'จำนวน'], 1);
    $n = max(count($s['rec']), count($s['ded']), 4);
    for ($k = 0; $k < $n; $k++) {
        $r = $top + 1 + $k;
        $ws->set($r, 1, $k + 1);
        if (isset($s['rec'][$k])) { $ws->set($r, 2, $s['rec'][$k][0]); $ws->set($r, 3, (float)$s['rec'][$k][1], 2); }
        if (isset($s['ded'][$k])) { $ws->set($r, 5, $s['ded'][$k][0]); $ws->set($r, 6, (float)$s['ded'][$k][1], 2); }
    }
    $tr = $top + $n + 1;
    $ws->set($tr, 2, 'รวมรับ', 1); $ws->set($tr, 3, ['f' => 'SUM(C' . ($top + 1) . ':C' . ($tr - 1) . ')', 'v' => $s['gross']], 3);
    $ws->set($tr, 5, 'รวมหัก', 1); $ws->set($tr, 6, ['f' => 'SUM(F' . ($top + 1) . ':F' . ($tr - 1) . ')', 'v' => $s['dsum']], 3);
    $ws->set($tr + 2, 2, 'รวมยอดรับทั้งหมด', 1); $ws->set($tr + 2, 6, ['f' => "C$tr-F$tr", 'v' => $s['net']], 3);

    // year summary on the right (H..O) from approved periods of this year + this one
    $year = substr($pid, 0, 4);
    $yr = [];
    foreach (all('SELECT period_id, data FROM payslips WHERE employee_id = ? AND period_id LIKE ? AND period_id <> ? ORDER BY period_id', [$s['emp']['id'], "$year-%", $pid]) as $y) $yr[$y['period_id']] = json_decode($y['data'], true);
    $yr[$pid] = $s; ksort($yr);
    $H = ['เดือน', 'ค่าแรง', 'เบี้ยเลี้ยง', 'OT', 'อื่นๆ', 'รายได้รวม', 'ยื่น สปส. (ค่าแรง+เบี้ยเลี้ยง)', 'จ่าย สปส.'];
    foreach ($H as $j => $h) { $ws->set(2, 8 + $j, $h, 1); $ws->width(8 + $j, $j === 6 ? 26 : 13); }
    $r = 3;
    foreach ($yr as $per => $y) {
        $vals = [MON[(int)substr($per, 5) - 1], $y['wage'], $y['allow'], $y['otH'] + $y['otHr'], $y['leave'], $y['income'], $y['wage'] + $y['allow'] + $y['leave'], $y['sso']];
        foreach ($vals as $j => $v) $ws->set($r, 8 + $j, $j ? (float)$v : $v, $j ? 2 : 0);
        $r++;
    }
    $ws->set($r, 8, 'รวม', 1);
    for ($j = 1; $j < count($H); $j++) { $c = Xlsx::col(8 + $j); $ws->set($r, 8 + $j, "=SUM({$c}3:{$c}" . ($r - 1) . ')', 3); }
}

// 3. transfers
$t = $x->sheet('ตารางโอนเงิน');
$t->set(1, 1, "ตารางโอนเงิน งวด $label", 6);
$t->row(2, ['ลำดับ', 'ชื่อบัญชี', 'ธนาคาร', 'เลขบัญชี', 'ยอดโอน', 'ยอดของ'], 4);
$groups = [];
foreach ($slips as $s) { if ($s['net'] <= 0) continue; $groups[$s['payee']]['who'][] = $s['emp']['name']; $groups[$s['payee']]['amt'] = ($groups[$s['payee']]['amt'] ?? 0) + $s['net']; }
$r = 3;
foreach ($groups as $payeeId => $gr) {
    $e = employee((int)$payeeId);
    $t->row($r, [$r - 2, $e['account_name'] ?: $e['name'], (string)$e['bank'], (string)$e['account_no']]);
    $t->set($r, 5, r2($gr['amt']), 2); $t->set($r, 6, implode(' + ', $gr['who']));
    $r++;
}
$t->set($r, 2, 'รวม', 1); $t->set($r, 5, '=SUM(E3:E' . ($r - 1) . ')', 3);
foreach ([6, 28, 10, 16, 14, 40] as $j => $w) $t->width($j + 1, $w);

// 4. social security
$so = $x->sheet('สรุป สปส.');
$so->set(1, 1, "เงินสมทบประกันสังคม งวด $label (ยื่น สปส.1-10 ภายในวันที่ 15 เดือนถัดไป)", 1);
$so->row(2, ['ชื่อ', 'เลขบัตร', 'ค่าจ้างที่ใช้คิด', 'ลูกจ้าง', 'นายจ้าง', 'รวม'], 4);
$r = 3;
foreach ($slips as $s) {
    if ($s['sso'] <= 0) continue;
    $base = min(max($s['wage'] + $s['allow'] + $s['leave'] + (num('sso_include_ot') ? $s['otH'] + $s['otHr'] : 0), num('sso_min')), num('sso_max'));
    $so->row($r, [$s['emp']['name'], (string)$s['emp']['id_number']]);
    $so->set($r, 3, r2($base), 2); $so->set($r, 4, (float)$s['sso'], 2); $so->set($r, 5, (float)$s['ssoEmployer'], 2); $so->set($r, 6, "=D$r+E$r", 2);
    $r++;
}
$so->set($r, 1, 'รวม', 1);
foreach (['C', 'D', 'E', 'F'] as $j => $c) $so->set($r, 3 + $j, "=SUM({$c}3:$c" . ($r - 1) . ')', 3);
foreach ([26, 18, 16, 14, 14, 14] as $j => $w) $so->width($j + 1, $w);

// 5. withholding tax
$w = $x->sheet('สรุปหัก 3%');
$w->row(1, ['ชื่อ', 'เลขบัตร', 'รายได้', 'ภาษีหัก ณ ที่จ่าย'], 4);
$r = 2;
foreach ($slips as $s) { if ($s['wht'] <= 0) continue; $w->row($r, [$s['emp']['name'], (string)$s['emp']['id_number']]); $w->set($r, 3, (float)$s['income'], 2); $w->set($r, 4, (float)$s['wht'], 2); $r++; }
$w->set($r, 1, 'รวม', 1); $w->set($r, 3, '=SUM(C2:C' . ($r - 1) . ')', 3); $w->set($r, 4, '=SUM(D2:D' . ($r - 1) . ')', 3);
foreach ([26, 18, 14, 16] as $j => $wd) $w->width($j + 1, $wd);

// 6. advance bills
$b = $x->sheet('บิล Advance');
$b->row(1, ['วันที่', 'หัวหน้า', 'ไซต์', 'หมวด', 'ใบกำกับภาษี', 'รายละเอียด', 'ยอด'], 4);
$r = 2;
foreach (all("SELECT l.*, e.name, s.name site FROM advance_ledger l JOIN employees e ON e.id = l.employee_id LEFT JOIN sites s ON s.id = l.site_id WHERE l.period_id = ? AND l.kind = 'bill' AND l.status = 'approved' ORDER BY l.date", [$pid]) as $l) {
    $b->row($r, [$l['date'], $l['name'], (string)$l['site'], (string)$l['category'], $l['tax_invoice'] ? 'ใช่' : '', (string)$l['note']]);
    $b->set($r, 7, (float)$l['amount'], 2); $r++;
}
foreach ([12, 22, 16, 12, 12, 34, 12] as $j => $wd) $b->width($j + 1, $wd);

// 7. labour cost per site
$c = $x->sheet('ค่าแรงต่อไซต์');
$c->row(1, ['ไซต์', 'คน-วัน', 'OT ชม.', 'ค่าแรง + เบี้ยเลี้ยง + OT (ประมาณ)', 'ค่าของตามบิล'], 4);
$hm = num('holiday_mult'); $om = num('ot_mult'); $hpd = num('hours_per_day') ?: 8;
$r = 2;
foreach (all('SELECT * FROM sites ORDER BY name') as $site) {
    $rows = all("SELECT a.* FROM attendance a JOIN site_days sd ON sd.id = a.site_day_id WHERE sd.site_id = ? AND a.status = 'work' AND a.date BETWEEN ? AND ?", [$site['id'], $p['start_date'], $p['end_date']]);
    if (!$rows) continue;
    $cost = $md = $ot = 0;
    foreach ($rows as $a) {
        $tm = terms_on((int)$a['employee_id'], $a['date']); if (!$tm) continue;
        $md += $a['fraction']; $ot += $a['ot'];
        $cost += $a['fraction'] * ($tm['rate'] + $tm['allowance'] + $site['extra_allowance']) + (is_holiday($a['date']) ? $a['fraction'] * $tm['rate'] * $hm : 0) + $a['ot'] * $tm['rate'] / $hpd * $om;
    }
    $bills = (float)val("SELECT COALESCE(SUM(amount),0) FROM advance_ledger WHERE site_id = ? AND period_id = ? AND kind = 'bill' AND status = 'approved'", [$site['id'], $pid]);
    $c->row($r, [$site['name'], $md, $ot]); $c->set($r, 4, r2($cost), 2); $c->set($r, 5, $bills, 2); $r++;
}
foreach ([22, 10, 10, 30, 16] as $j => $wd) $c->width($j + 1, $wd);

$x->output("payroll-$pid.xlsx");
