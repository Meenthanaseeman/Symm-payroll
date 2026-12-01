<?php
// Payroll engine: every number on a payslip comes from here.
require_once __DIR__ . '/core.php';

function leave_paid_on(array $emp, string $kind, string $date): bool {
    $y = substr($date, 0, 4);
    $opening = (int)$emp['opening_year'] === (int)$y ? (int)($kind === 'sick' ? $emp['sick_used_opening'] : $emp['personal_used_opening']) : 0;
    $before = (int)val('SELECT COUNT(*) FROM attendance WHERE employee_id = ? AND status = ? AND date >= ? AND date < ?', [$emp['id'], $kind, "$y-01-01", $date]);
    return $opening + $before < num($kind === 'sick' ? 'sick_quota' : 'personal_quota');
}

function employees_in_period(array $p): array {
    return all("SELECT * FROM employees WHERE (start_date IS NULL OR start_date <= ?) AND (end_date IS NULL OR end_date >= ?)
                AND (status = 'active' OR end_date IS NOT NULL) ORDER BY id", [$p['end_date'], $p['start_date']]);
}

function installment_state(array $i, string $pid): array {
    $paid = (float)$i['paid_opening'] + (float)val('SELECT COALESCE(SUM(amount),0) FROM installment_payments WHERE installment_id = ? AND period_id <> ?', [$i['id'], $pid]);
    $remaining = r2($i['total'] - $paid);
    $paused = (bool)val('SELECT 1 FROM installment_pauses WHERE installment_id = ? AND period_id = ?', [$i['id'], $pid]);
    $of = (int)ceil($i['total'] / $i['per_period']);
    $n = (int)round($paid / $i['per_period']) + 1;
    $amt = ($paused || $i['status'] !== 'active' || $i['start_period'] > $pid) ? 0 : max(0, min((float)$i['per_period'], $remaining));
    return ['paid' => $paid, 'remaining' => $remaining, 'paused' => $paused, 'amt' => $amt, 'n' => $n, 'of' => $of, 'after' => r2($remaining - $amt)];
}

function room_payer(int $room, string $date): ?int {
    $v = val('SELECT employee_id FROM room_payers WHERE room_id = ? AND effective_from <= ? ORDER BY effective_from DESC, id DESC LIMIT 1', [$room, $date]);
    return $v === null ? null : (int)$v;
}
function room_usage(array $room, string $pid): array {
    $cur = one('SELECT * FROM meter_readings WHERE room_id = ? AND period_id = ?', [$room['id'], $pid]);
    $prev = val('SELECT reading FROM meter_readings WHERE room_id = ? AND period_id < ? AND reading IS NOT NULL ORDER BY period_id DESC LIMIT 1', [$room['id'], $pid]);
    $prevReading = $prev !== null ? (float)$prev : (float)$room['opening_reading'];
    $out = ['cur' => $cur, 'prev' => $prevReading, 'units' => null, 'amt' => 0, 'spike' => false, 'negative' => false, 'avg' => null];
    if (!$cur || $cur['skipped']) return $out;
    if ($room['flat']) { $out['amt'] = r2((float)$cur['flat_amount'] + $room['water_fixed']); return $out; }
    if ($cur['reading'] === null) return $out;
    $units = r2($cur['reading'] - $prevReading);
    $out['units'] = $units;
    $out['amt'] = r2(max(0, $units) * num('elec_rate') + $room['water_fixed']);
    $hist = array_map(fn($x) => (float)$x['reading'], all('SELECT reading FROM meter_readings WHERE room_id = ? AND period_id < ? AND reading IS NOT NULL ORDER BY period_id DESC LIMIT 4', [$room['id'], $pid]));
    $diffs = []; for ($i = 0; $i < count($hist) - 1; $i++) $diffs[] = $hist[$i] - $hist[$i + 1];
    if ($diffs) { $out['avg'] = array_sum($diffs) / count($diffs); $out['spike'] = $out['avg'] > 0 && $units > $out['avg'] * (1 + num('meter_spike_pct') / 100); }
    $out['negative'] = $units < 0;
    return $out;
}

function compute_employee(array $emp, array $p): array {
    unset($emp['pin_hash']);
    $holMult = num('holiday_mult'); $otMult = num('ot_mult'); $hpd = num('hours_per_day') ?: 8;
    $from = ($emp['start_date'] && $emp['start_date'] > $p['start_date']) ? $emp['start_date'] : $p['start_date'];
    $to = ($emp['end_date'] && $emp['end_date'] < $p['end_date']) ? $emp['end_date'] : $p['end_date'];
    $st = ['work' => 0, 'holW' => 0, 'ot' => 0, 'sick' => 0, 'personal' => 0, 'absent' => 0, 'sickPaid' => 0, 'personalPaid' => 0];
    $wage = $allow = $otH = $otHr = $leave = 0;
    $rec = []; $ded = []; $warn = [];

    if ($emp['pay_type'] === 'monthly') {
        $t = terms_on($emp['id'], $to);
        $total = count(days_between($p['start_date'], $p['end_date'])); $worked = count(days_between($from, $to));
        $wage = r2(($t['monthly'] ?? 0) * $worked / $total);
        $rec[] = [$worked < $total ? "เงินเดือน ($worked/$total วัน)" : 'เงินเดือน', $wage];
        if (!$t) $warn[] = 'ยังไม่ได้ตั้งเงินเดือน';
    } else {
        $rows = all('SELECT a.*, s.extra_allowance FROM attendance a LEFT JOIN site_days sd ON sd.id = a.site_day_id LEFT JOIN sites s ON s.id = sd.site_id
                     WHERE a.employee_id = ? AND a.date BETWEEN ? AND ? ORDER BY a.date', [$emp['id'], $from, $to]);
        $rates = [];
        foreach ($rows as $a) {
            $t = terms_on($emp['id'], $a['date']);
            if (!$t) { $warn[] = 'ไม่มีค่าแรงวันที่ ' . th_date($a['date']); continue; }
            $rates[(string)$t['rate']] = true;
            if ($a['status'] === 'work') {
                $st['work'] += $a['fraction']; $st['ot'] += $a['ot'];
                $wage += $a['fraction'] * $t['rate'];
                $allow += $a['fraction'] * ($t['allowance'] + (float)$a['extra_allowance']);
                if (is_holiday($a['date'])) { $st['holW'] += $a['fraction']; $otH += $a['fraction'] * $t['rate'] * $holMult; }
                $otHr += $a['ot'] * ($t['rate'] / $hpd) * $otMult;
            } elseif ($a['status'] === 'sick' || $a['status'] === 'personal') {
                $st[$a['status']]++;
                if (leave_paid_on($emp, $a['status'], $a['date'])) { $st[$a['status'] . 'Paid']++; $leave += $t['rate']; }
            } elseif ($a['status'] === 'absent') $st['absent']++;
        }
        $rk = array_keys($rates);
        $rec[] = ['ค่าแรง ' . nf($st['work']) . ' วัน' . (count($rk) === 1 ? ' × ' . nf($rk[0]) : (count($rk) > 1 ? ' (ปรับค่าแรงระหว่างงวด)' : '')), r2($wage)];
        if ($allow) $rec[] = ['เบี้ยเลี้ยง ' . nf($st['work']) . ' วัน', r2($allow)];
        if ($otH) $rec[] = ['OT วันหยุด ' . nf($st['holW']) . ' วัน', r2($otH)];
        if ($otHr) $rec[] = ['OT ' . nf($st['ot']) . ' ชม. × ' . nf($otMult) . ' เท่า', r2($otHr)];
        if ($leave) $rec[] = ['ลาที่ได้ค่าจ้าง ' . ($st['sickPaid'] + $st['personalPaid']) . ' วัน', r2($leave)];
        if ($st['sick'] > $st['sickPaid']) $warn[] = 'ลาป่วยเกินโควตา ' . ($st['sick'] - $st['sickPaid']) . ' วัน (ไม่ได้ค่าจ้าง)';
        if ($st['personal'] > $st['personalPaid']) $warn[] = 'ลากิจเกินโควตา ' . ($st['personal'] - $st['personalPaid']) . ' วัน (ไม่ได้ค่าจ้าง)';
    }
    $wage = r2($wage); $allow = r2($allow); $otH = r2($otH); $otHr = r2($otHr); $leave = r2($leave);
    $income = r2($wage + $allow + $otH + $otHr + $leave);

    // Advance of supervisors must clear to zero every period
    $L = all('SELECT kind, amount, status FROM advance_ledger WHERE employee_id = ? AND period_id = ?', [$emp['id'], $p['id']]);
    $received = $bills = 0; $pend = 0;
    foreach ($L as $x) {
        if ($x['status'] === 'pending') $pend++;
        if ($x['status'] !== 'approved') continue;
        if ($x['kind'] === 'received') $received += $x['amount']; else $bills += $x['amount'];
    }
    if ($pend) $warn[] = "มีบิล/คำขอ Advance รออนุมัติ $pend รายการ";
    $adv = r2($received - $bills);
    if ($adv < 0) $rec[] = ['คืน Advance (บิล ' . fm($bills) . ' − รับ ' . fm($received) . ')', -$adv];

    foreach (all('SELECT * FROM adjustments WHERE period_id = ? AND employee_id = ?', [$p['id'], $emp['id']]) as $a) {
        if ($a['amount'] >= 0) $rec[] = ['ปรับปรุง: ' . $a['note'], (float)$a['amount']]; else $ded[] = ['ปรับปรุง: ' . $a['note'], -$a['amount']];
    }

    $base = $wage + $allow + $leave + (num('sso_include_ot') ? $otH + $otHr : 0);
    $sso = ($emp['tax_type'] === 'sso' && $base > 0) ? (float)round(min(max($base, num('sso_min')), num('sso_max')) * num('sso_rate') / 100) : 0.0;
    $wht = $emp['tax_type'] === 'wht' ? r2($income * num('wht_rate') / 100) : 0.0;
    if ($sso) $ded[] = ['ประกันสังคม ' . nf(num('sso_rate')) . '%', $sso];
    if ($wht) $ded[] = ['หัก ณ ที่จ่าย ' . nf(num('wht_rate')) . '%', $wht];
    $sal = val('SELECT amount FROM salary_advances WHERE employee_id = ? AND period_id = ?', [$emp['id'], $p['id']]);
    if ($sal) $ded[] = ['เบิกล่วงหน้าวันที่ ' . nf(num('salary_advance_day')), (float)$sal];
    if ($adv > 0) $ded[] = ['คืน Advance (รับ ' . fm($received) . ' − บิล ' . fm($bills) . ')', $adv];

    $instSum = 0;
    foreach (all("SELECT * FROM installments WHERE employee_id = ? AND status = 'active' AND start_period <= ?", [$emp['id'], $p['id']]) as $i) {
        $s = installment_state($i, $p['id']);
        if ($s['paused']) { $warn[] = $i['name'] . ': พักงวดนี้'; continue; }
        if (!$s['amt']) continue;
        $instSum += $s['amt'];
        $ded[] = [$i['name'] . " งวด {$s['n']}/{$s['of']} (เหลือ " . fm($s['after']) . ')', $s['amt'], ['installment' => (int)$i['id']]];
        if (!$i['consent']) $warn[] = $i['name'] . ': ยังไม่มีหนังสือยินยอมหักค่าจ้าง';
    }
    $cap = num('deduct_cap_pct');
    if ($cap > 0 && $instSum > $income * $cap / 100) $warn[] = 'รายการผ่อนรวม ' . fm($instSum) . " เกิน $cap% ของค่าจ้าง";

    foreach (all('SELECT * FROM rooms') as $room) {
        if (room_payer((int)$room['id'], $p['end_date']) !== (int)$emp['id']) continue;
        $u = room_usage($room, $p['id']);
        if (!$u['cur']) { $warn[] = $room['name'] . ': ยังไม่ได้จดมิเตอร์'; continue; }
        if ($u['cur']['skipped']) continue;
        $ded[] = [$room['flat'] ? "ค่าไฟ+น้ำ {$room['name']} (ตามบิล)" : "ค่าไฟ {$room['name']} " . nf($u['units']) . ' หน่วย' . ($room['water_fixed'] ? ' + ค่าน้ำ' : ''), $u['amt']];
    }

    $gross = r2(array_sum(array_column($rec, 1)));
    $dsum = r2(array_sum(array_column($ded, 1)));
    $net = r2($gross - $dsum);
    if ($net < 0) $warn[] = 'ยอดสุทธิติดลบ';
    elseif ($net < num('min_net_warn')) $warn[] = 'ยอดสุทธิต่ำกว่า ' . fm(num('min_net_warn'));
    $last = val('SELECT net FROM payslips WHERE employee_id = ? AND period_id = ?', [$emp['id'], prev_period($p['id'])]);
    if ($last !== null && $last > 0 && abs($net - $last) / $last * 100 > num('change_warn_pct'))
        $warn[] = 'ยอดสุทธิ' . ($net > $last ? 'เพิ่ม' : 'ลด') . ' ' . round(abs($net - $last) / $last * 100) . '% จากงวดก่อน';

    return ['emp' => $emp, 'st' => $st, 'rec' => $rec, 'ded' => $ded, 'gross' => $gross, 'dsum' => $dsum, 'net' => $net,
            'sso' => $sso, 'ssoEmployer' => $sso, 'wht' => $wht, 'income' => $income, 'wage' => $wage, 'allow' => $allow,
            'otH' => $otH, 'otHr' => $otHr, 'leave' => $leave, 'warn' => $warn, 'payee' => (int)($emp['payee_id'] ?: $emp['id'])];
}

function compute_period(string $pid): array {
    $p = ensure_period($pid);
    return array_map(fn($e) => compute_employee($e, $p), employees_in_period($p));
}

// Snapshot of an approved period, or a live calculation for an open one
function period_slips(string $pid): array {
    $p = ensure_period($pid);
    if (in_array($p['status'], ['approved', 'paid'], true)) {
        return array_map(fn($s) => json_decode($s['data'], true) + ['transferred' => (int)$s['transferred'], 'transferred_at' => $s['transferred_at']],
            all('SELECT * FROM payslips WHERE period_id = ? ORDER BY employee_id', [$pid]));
    }
    return compute_period($pid);
}

function readiness(string $pid): array {
    $p = ensure_period($pid);
    $last = $p['end_date'] < today() ? $p['end_date'] : today();
    $emps = array_filter(employees_in_period($p), fn($e) => $e['pay_type'] === 'daily');
    $have = [];
    foreach (all('SELECT DISTINCT employee_id, date FROM attendance WHERE date BETWEEN ? AND ?', [$p['start_date'], $last]) as $r) $have[$r['employee_id'] . '|' . $r['date']] = true;
    $missing = [];
    foreach (days_between($p['start_date'], $last) as $d) {
        if (is_holiday($d)) continue;
        foreach ($emps as $e) {
            if (($e['start_date'] && $e['start_date'] > $d) || ($e['end_date'] && $e['end_date'] < $d)) continue;
            if (!isset($have[$e['id'] . '|' . $d])) $missing[] = ['date' => $d, 'emp' => $e];
        }
    }
    $setup = all("SELECT * FROM employees WHERE status = 'active' AND (start_date IS NULL OR start_date <= ?) AND (needs_setup = 1 OR NOT EXISTS (SELECT 1 FROM employee_terms t WHERE t.employee_id = employees.id))", [$p['end_date']]);
    $rooms = array_filter(all('SELECT * FROM rooms'), fn($r) => room_payer((int)$r['id'], $p['end_date']) && !val('SELECT 1 FROM meter_readings WHERE room_id = ? AND period_id = ?', [$r['id'], $pid]));
    $pending = (int)val("SELECT COUNT(*) FROM advance_ledger WHERE period_id = ? AND status = 'pending'", [$pid]);
    $slips = in_array($p['status'], ['open', 'draft'], true) ? compute_period($pid) : [];
    $negative = array_filter($slips, fn($s) => $s['net'] < 0);
    $items = [
        ['ok' => !$missing, 'title' => 'เช็คชื่อครบทุกคนทุกวัน', 'detail' => $missing ? 'ยังไม่มีบันทึก ' . count($missing) . ' คน-วัน' : 'ครบ', 'href' => '/admin/today.php?date=' . ($missing[0]['date'] ?? $last)],
        ['ok' => !$setup, 'title' => 'ลูกจ้างตั้งค่าแรงครบ', 'detail' => $setup ? implode(', ', array_column($setup, 'name')) : 'ครบ', 'href' => '/admin/employees.php'],
        ['ok' => !$rooms, 'title' => 'จดมิเตอร์ครบทุกห้อง', 'detail' => $rooms ? 'ยังไม่จด ' . count($rooms) . ' ห้อง' : 'ครบ', 'href' => '/admin/meters.php?period=' . $pid],
        ['ok' => !$pending, 'title' => 'บิล/คำขอ Advance ตรวจครบ', 'detail' => $pending ? "รออนุมัติ $pending รายการ" : 'ครบ', 'href' => '/admin/money.php?period=' . $pid],
        ['ok' => !$negative, 'title' => 'ไม่มียอดสุทธิติดลบ', 'detail' => $negative ? implode(', ', array_map(fn($s) => $s['emp']['name'], $negative)) : 'ไม่มี', 'href' => '/admin/installments.php'],
    ];
    return ['items' => $items, 'ready' => !in_array(false, array_column($items, 'ok'), true)];
}

function approve_period(string $pid, string $who): void {
    $slips = compute_period($pid);
    tx(function () use ($slips, $pid) {
        q('DELETE FROM payslips WHERE period_id = ?', [$pid]);
        q('DELETE FROM installment_payments WHERE period_id = ?', [$pid]);
        foreach ($slips as $s) {
            q('INSERT INTO payslips (period_id, employee_id, gross, deductions, net, sso, sso_employer, wht, data, payee_id) VALUES (?,?,?,?,?,?,?,?,?,?)',
              [$pid, $s['emp']['id'], $s['gross'], $s['dsum'], $s['net'], $s['sso'], $s['ssoEmployer'], $s['wht'], json_encode($s, JSON_UNESCAPED_UNICODE), $s['payee']]);
            foreach ($s['ded'] as $d) if (!empty($d[2]['installment'])) {
                q('INSERT INTO installment_payments (installment_id, period_id, amount) VALUES (?,?,?)', [$d[2]['installment'], $pid, $d[1]]);
                $i = one('SELECT * FROM installments WHERE id = ?', [$d[2]['installment']]);
                if (installment_state($i, '9999-99')['remaining'] <= 0) q("UPDATE installments SET status = 'closed' WHERE id = ?", [$i['id']]);
            }
        }
        q("UPDATE periods SET status = 'approved', approved_at = ? WHERE id = ?", [stamp(), $pid]);
    });
    audit($who, "อนุมัติงวด $pid (" . count($slips) . ' คน)');
    ensure_period(next_period($pid));
}
function unapprove_period(string $pid, string $who, string $reason): void {
    tx(function () use ($pid) {
        foreach (all('SELECT installment_id FROM installment_payments WHERE period_id = ?', [$pid]) as $ip)
            q("UPDATE installments SET status = 'active' WHERE id = ? AND status = 'closed'", [$ip['installment_id']]);
        q('DELETE FROM installment_payments WHERE period_id = ?', [$pid]);
        q('DELETE FROM payslips WHERE period_id = ?', [$pid]);
        q("UPDATE periods SET status = 'open', approved_at = NULL WHERE id = ?", [$pid]);
    });
    audit($who, "ยกเลิกอนุมัติงวด $pid: $reason");
}
