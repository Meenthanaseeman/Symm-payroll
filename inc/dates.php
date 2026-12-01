<?php
// Pure date helpers. Dates are 'Y-m-d' strings in Thai local time.
const MON = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
const WD = ['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'];
const WDL = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];

function today(): string { return date('Y-m-d'); }
function now_time(): string { return date('H:i'); }
function stamp(): string { return date('Y-m-d H:i:s'); }
function add_days(string $d, int $n): string { return date('Y-m-d', strtotime("$d $n day")); }
function weekday(string $d): int { return (int)date('w', strtotime($d)); }
function days_between(string $a, string $b): array { $o = []; for ($d = $a; $d <= $b; $d = add_days($d, 1)) $o[] = $d; return $o; }
function th_date(string $d, bool $year = true): string {
    [$y, $m, $dd] = array_map('intval', explode('-', substr($d, 0, 10)));
    return $dd . ' ' . MON[$m - 1] . ($year ? ' ' . ($y + 543) : '');
}
function th_day(string $d): string { return WDL[weekday($d)] . ' ' . th_date($d); }

// Period id 'YYYY-MM' = the period that ends on the cutoff day of that month.
function period_of(string $date, int $cutoff = 25): string {
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    if ($d <= $cutoff) return sprintf('%04d-%02d', $y, $m);
    return $m === 12 ? sprintf('%04d-01', $y + 1) : sprintf('%04d-%02d', $y, $m + 1);
}
function period_range(string $id, int $cutoff = 25): array {
    [$y, $m] = array_map('intval', explode('-', $id));
    [$py, $pm] = $m === 1 ? [$y - 1, 12] : [$y, $m - 1];
    return ['start' => sprintf('%04d-%02d-%02d', $py, $pm, $cutoff + 1), 'end' => sprintf('%04d-%02d-%02d', $y, $m, $cutoff)];
}
function prev_period(string $id): string { [$y, $m] = array_map('intval', explode('-', $id)); return $m === 1 ? sprintf('%04d-12', $y - 1) : sprintf('%04d-%02d', $y, $m - 1); }
function next_period(string $id): string { [$y, $m] = array_map('intval', explode('-', $id)); return $m === 12 ? sprintf('%04d-01', $y + 1) : sprintf('%04d-%02d', $y, $m + 1); }
function period_label(string $id, int $cutoff = 25): string { $r = period_range($id, $cutoff); return th_date($r['start'], false) . ' – ' . th_date($r['end']); }
