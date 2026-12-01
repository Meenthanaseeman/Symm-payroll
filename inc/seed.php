<?php
// Sample data so the demo opens mid-use. Names are fictional.
const DEMO_ADMIN = ['แอดมิน', '0800000000', '123456'];
const DEMO_SUP_PIN = '111111';

function seed_demo(): void {
    $s = 20261130;
    $r = function () use (&$s) { $s = ($s * 16807) % 2147483647; return $s / 2147483647; };

    $today = today();
    $cur = period_of($today, 25); $prev = prev_period($cur); $prev2 = prev_period($prev);
    $pr = period_range($prev, 25); $cr = period_range($cur, 25);
    $year = (int)substr($today, 0, 4);
    $pin = password_hash(DEMO_SUP_PIN, PASSWORD_DEFAULT);

    q('INSERT INTO admins (name, phone, pin_hash) VALUES (?,?,?)', [DEMO_ADMIN[0], DEMO_ADMIN[1], password_hash(DEMO_ADMIN[2], PASSWORD_DEFAULT)]);

    // id, name, nick, role, canAdv, pay, tax, rate, allow, position, payee, phone
    $E = [
        [1, 'สมศักดิ์ ใจดี', 'ศักดิ์', 'supervisor', 1, 'daily', 'sso', 700, 80, 'หัวหน้างานติดตั้ง', null, '0811111111'],
        [2, 'วิชัย ทองดี', 'ชัย', 'supervisor', 0, 'daily', 'sso', 520, 80, 'หัวหน้างานติดตั้ง', null, '0822222222'],
        [3, 'Somphone Vang', 'Phone', 'supervisor', 1, 'daily', 'sso', 460, 80, 'หัวหน้าทีม', null, '0833333333'],
        [4, 'Khamla Sisouk', 'Khamla', 'worker', 0, 'daily', 'sso', 430, 80, 'ช่างติดตั้ง', null, '0844444444'],
        [5, 'Bounmy Keo', 'Bounmy', 'worker', 0, 'daily', 'sso', 410, 80, 'ช่างติดตั้ง', null, '0855555555'],
        [6, 'Noy Phanh', 'Noy', 'worker', 0, 'daily', 'wht', 373, 80, 'ผู้ช่วยช่าง', 7, '0866666666'],
        [7, 'นิด แสงทอง', 'นิด', 'worker', 0, 'daily', 'wht', 373, 80, 'ผู้ช่วยช่าง', null, '0877777777'],
        [8, 'Kham Douang', 'Kham', 'worker', 0, 'daily', 'sso', 380, 80, 'ผู้ช่วยช่าง', null, '0888888888'],
        [9, 'สมพร ศรีสุข', 'พร', 'worker', 0, 'daily', 'sso', 373, 80, 'ผู้ช่วยช่าง', null, '0899999999'],
        [10, 'Lat Sayasane', 'Lat', 'worker', 0, 'daily', 'sso', 373, 80, 'ผู้ช่วยช่าง', null, '0810000010'],
        [11, 'กิ๊ก มณีวงศ์', 'กิ๊ก', 'worker', 0, 'daily', 'sso', 320, 40, 'แรงงานทั่วไป', null, '0810000011'],
        [12, 'ธนา ศรีทอง', 'ธนา', 'worker', 0, 'monthly', 'none', 0, 0, 'ธุรการ', null, '0810000012'],
    ];
    $banks = ['SCB', 'SCB', 'KBank', 'SCB', 'SCB', 'SCB', 'SCB', 'SCB', 'KTB', 'SCB', 'SCB', 'SCB'];
    foreach ($E as [$id, $name, $nick, $role, $adv, $pay, $tax, $rate, $allow, $pos, $payee, $phone]) {
        $start = $id === 11 ? add_days($pr['start'], 14) : ($year - 1) . '-03-01';
        q("INSERT INTO employees (id, name, nickname, phone, position, role, can_advance, pin_hash, pay_type, tax_type, bank, account_no, account_name, payee_id, start_date, status, opening_year, sick_used_opening, personal_used_opening, mou_expiry)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'active',?,?,?,?)",
          [$id, $name, $nick, $phone, $pos, $role, $adv, $role === 'supervisor' ? $pin : null, $pay, $tax, $banks[$id - 1], sprintf('40%08d', $id * 73519), $name, $payee ?? $id, $start, $year,
           $id === 9 ? 29 : ($id === 4 ? 3 : 0), $id === 8 ? 3 : 0, $id === 10 ? add_days($today, 18) : ($id === 4 ? ($year + 1) . '-06-30' : null)]);
        if ($pay === 'monthly') q('INSERT INTO employee_terms (employee_id, effective_from, monthly) VALUES (?,?,?)', [$id, ($year - 1) . '-01-01', 5000]);
        elseif ($id === 5) {
            q('INSERT INTO employee_terms (employee_id, effective_from, rate, allowance) VALUES (?,?,?,?)', [$id, ($year - 1) . '-01-01', 390, $allow]);
            q('INSERT INTO employee_terms (employee_id, effective_from, rate, allowance) VALUES (?,?,?,?)', [$id, add_days($pr['start'], 15), $rate, $allow]);
        } else q('INSERT INTO employee_terms (employee_id, effective_from, rate, allowance) VALUES (?,?,?,?)', [$id, ($year - 1) . '-01-01', $rate, $allow]);
    }

    foreach ([[1, 'ไซต์บางนา', 'หมู่บ้านลดาวัลย์ เฟส 2', 0], [2, 'ไซต์รามอินทรา', 'อาคารสำนักงาน 5 ชั้น', 0], [3, 'ไซต์นนทบุรี', 'โกดังสินค้า', 0], [4, 'ไซต์ราชบุรี', 'โรงงานต่างจังหวัด', 50]] as [$id, $n, $p, $x])
        q('INSERT INTO sites (id, name, project, extra_allowance) VALUES (?,?,?,?)', [$id, $n, $p, $x]);
    foreach ([["$year-10-23", 'วันปิยมหาราช'], ["$year-12-05", 'วันพ่อแห่งชาติ'], ["$year-12-10", 'วันรัฐธรรมนูญ'], ["$year-12-31", 'วันสิ้นปี']] as [$d, $n])
        q('INSERT IGNORE INTO holidays VALUES (?,?)', [$d, $n]);

    $crews = [1 => [1, [4, 5, 8]], 2 => [2, [9, 10, 11]], 3 => [3, [6, 7]]];
    $addAtt = fn($emp, $date, $sd, $status, $frac, $ot, $by) =>
        q('INSERT INTO attendance (employee_id, date, site_day_id, status, fraction, ot, recorded_by, updated_at) VALUES (?,?,?,?,?,?,?,?)', [$emp, $date, $sd, $status, $frac, $ot, $by, "$date 17:30:00"]);
    $isOff = fn($d) => weekday($d) === 0 || val('SELECT 1 FROM holidays WHERE date = ?', [$d]);
    $openSite = fn($date, $site, $checker, $confirmed, $late = 0) =>
        insert('INSERT INTO site_days (date, site_id, checker_id, opened_at, confirmed_at, closed_at, late) VALUES (?,?,?,?,?,?,?)',
            [$date, $site, $checker, "$date 07:40:00", $confirmed ? ("$date " . ($late ? '09:20:00' : '08:10:00')) : null, $confirmed ? "$date 18:05:00" : null, $late]);

    foreach (days_between($pr['start'], add_days($today, -1)) as $d) {
        $off = $isOff($d);
        $joined = !$off && $r() < 0.15; // team 2 joins team 1 at Bangna
        foreach ($crews as $sup => [$site, $members]) {
            if ($off && $r() > 0.2) continue;
            if ($joined && $sup === 2) continue;
            $sd = $openSite($d, $site, $sup, true, $r() < 0.06 ? 1 : 0);
            $crew = array_merge([$sup], $members);
            if ($joined && $sup === 1) { $crew = array_merge($crew, [2], $crews[2][1]); q('INSERT INTO site_day_members VALUES (?,?)', [$sd, 2]); }
            foreach ($crew as $e) {
                if ($e === 11 && $d < add_days($pr['start'], 14)) continue;
                $x = $r();
                if (!$off && $x < 0.035 && $e > 3) $addAtt($e, $d, null, 'absent', 0, 0, $sup);
                elseif (!$off && $x < 0.07 && $e > 3) $addAtt($e, $d, null, 'sick', 0, 0, $sup);
                elseif (!$off && $x < 0.085 && $e > 3) $addAtt($e, $d, null, 'personal', 0, 0, $sup);
                else $addAtt($e, $d, $sd, 'work', !$off && $x < 0.12 ? 0.5 : 1, $r() < 0.28 ? ($r() < 0.6 ? 1 : 2) : 0, $sup);
            }
        }
    }
    if (!$isOff($today)) { // team 1 confirmed, team 2 opened only, team 3 not yet
        $sd1 = $openSite($today, 1, 1, false); q('UPDATE site_days SET confirmed_at = ? WHERE id = ?', ["$today 08:05:00", $sd1]);
        foreach ([1, 4, 5] as $e) $addAtt($e, $today, $sd1, 'work', 1, 0, 1);
        $addAtt(8, $today, null, 'sick', 0, 0, 1);
        $sd2 = $openSite($today, 2, 2, false);
        foreach ([2, 9, 10, 11] as $e) $addAtt($e, $today, $sd2, 'work', 1, 0, 2);
    }

    q('INSERT INTO salary_advances (employee_id, period_id, amount, created_at) VALUES (?,?,?,?)', [4, $prev, 2000, $pr['start']]);
    q('INSERT INTO salary_advances (employee_id, period_id, amount, created_at) VALUES (?,?,?,?)', [7, $prev, 1000, $pr['start']]);

    $led = fn($emp, $date, $kind, $amt, $site, $cat, $inv, $note, $orig, $st, $per) =>
        q('INSERT INTO advance_ledger (employee_id, date, kind, amount, site_id, category, tax_invoice, note, original_received, status, period_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$emp, $date, $kind, $amt, $site, $cat, $inv, $note, $orig, $st, $per]);
    $led(1, add_days($pr['start'], 2), 'received', 5000, 1, null, 0, 'ซื้อวัสดุหน้างานบางนา', 1, 'approved', $prev);
    $led(1, add_days($pr['start'], 4), 'bill', 3120, 1, 'วัสดุ', 1, 'รางไฟ + พุก (ไทวัสดุ)', 1, 'approved', $prev);
    $led(1, add_days($pr['start'], 11), 'bill', 2647, 1, 'อุปกรณ์', 1, 'ดอกสว่าน + ใบตัด', 1, 'approved', $prev);
    $led(1, add_days($pr['start'], 20), 'bill', 950, 1, 'อาหาร', 0, 'ข้าวทีมวันเทพื้น', 1, 'approved', $prev);
    $led(1, add_days($cr['start'], 1), 'received', 3000, 1, null, 0, 'ซื้อสายไฟงานบางนา', 1, 'approved', $cur);
    $led(1, add_days($cr['start'], 2), 'bill', 1250, 1, 'วัสดุ', 1, 'สายไฟ VAF 2×2.5', 0, 'approved', $cur);
    $led(1, add_days($today, -1), 'bill', 860, 1, 'อุปกรณ์', 0, 'เทปพันสาย + เคเบิ้ลไทร์', 0, 'pending', $cur);
    $led(3, add_days($today, -1), 'bill', 450, 3, 'อาหาร', 0, 'น้ำดื่มทีมนนทบุรี (ออกเงินเอง)', 0, 'pending', $cur);

    $inst = fn($emp, $name, $total, $per, $start, $paid, $consent) =>
        q('INSERT INTO installments (employee_id, name, total, per_period, start_period, paid_opening, consent) VALUES (?,?,?,?,?,?,?)', [$emp, $name, $total, $per, $start, $paid, $consent]);
    $inst(1, 'ค่าแอร์', 7500, 2000, $prev2, 2000, 1);
    $inst(4, 'เงินกู้', 12513, 3487, $prev2, 6974, 1);
    $inst(5, 'ค่าโทรศัพท์', 6500, 650, $prev2, 3900, 1);
    $inst(10, 'ค่า MOU', 3000, 1500, $prev, 0, 0);
    $inst(7, 'ค่าเสาไฟฟ้า', 10500, 3500, $prev2, 3500, 1);

    foreach ([[1, 'บ้านใหญ่', 200, 1, 0, 1], [2, 'บ้านพัก 1 ห้อง 1', 0, 0, 7697, 4], [3, 'บ้านพัก 1 ห้อง 2', 0, 0, 7890, 5], [4, 'บ้านพัก 2 ห้อง 1', 50, 0, 5120, 7], [5, 'บ้านพัก 2 ห้อง 2', 50, 0, 3300, 10]] as [$id, $n, $w, $flat, $open, $payer]) {
        q('INSERT INTO rooms (id, name, water_fixed, flat, opening_reading) VALUES (?,?,?,?,?)', [$id, $n, $w, $flat, $open]);
        q('INSERT INTO room_payers (room_id, employee_id, effective_from) VALUES (?,?,?)', [$id, $payer, ($year - 1) . '-01-01']);
    }
    q('INSERT INTO meter_readings (room_id, period_id, flat_amount) VALUES (1, ?, 5011)', [$prev]);
    foreach ([[2, 7763], [3, 7923], [4, 5188], [5, 3390]] as [$room, $v]) q('INSERT INTO meter_readings (room_id, period_id, reading) VALUES (?,?,?)', [$room, $prev, $v]);

    foreach ([$prev, $cur] as $id) { $rr = period_range($id, 25); q('INSERT INTO periods (id, start_date, end_date, pay_date) VALUES (?,?,?,?)', [$id, $rr['start'], $rr['end'], "$id-28"]); }
    audit('ระบบ', 'สร้างข้อมูลตัวอย่าง');
}
