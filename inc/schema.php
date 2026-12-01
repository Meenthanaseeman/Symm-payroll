<?php
// Tables. Run by install.php. MySQL / MariaDB, utf8mb4.
const SCHEMA = <<<'SQL'
CREATE TABLE IF NOT EXISTS settings (skey VARCHAR(40) PRIMARY KEY, value VARCHAR(100) NOT NULL, label VARCHAR(200), grp VARCHAR(40), ord INT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS admins (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, phone VARCHAR(20) NOT NULL UNIQUE, pin_hash VARCHAR(255) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS employees (
  id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, nickname VARCHAR(60), phone VARCHAR(20), position VARCHAR(100),
  role VARCHAR(20) NOT NULL DEFAULT 'worker', can_advance TINYINT NOT NULL DEFAULT 0, pin_hash VARCHAR(255),
  pay_type VARCHAR(10) NOT NULL DEFAULT 'daily', tax_type VARCHAR(10) NOT NULL DEFAULT 'sso', sso_registered_on DATE NULL,
  id_number VARCHAR(30), bank VARCHAR(40), account_no VARCHAR(40), account_name VARCHAR(150), payee_id INT NULL,
  mou_expiry DATE NULL, start_date DATE NULL, end_date DATE NULL, status VARCHAR(10) NOT NULL DEFAULT 'active',
  needs_setup TINYINT NOT NULL DEFAULT 0, sick_used_opening INT NOT NULL DEFAULT 0, personal_used_opening INT NOT NULL DEFAULT 0, opening_year INT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS employee_terms (id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, effective_from DATE NOT NULL, rate DOUBLE NOT NULL DEFAULT 0, allowance DOUBLE NOT NULL DEFAULT 0, monthly DOUBLE NOT NULL DEFAULT 0, INDEX (employee_id, effective_from)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS sites (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, project VARCHAR(150), lat DOUBLE NULL, lng DOUBLE NULL, extra_allowance DOUBLE NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS site_days (
  id INT AUTO_INCREMENT PRIMARY KEY, date DATE NOT NULL, site_id INT NOT NULL, checker_id INT NOT NULL,
  opened_at DATETIME NULL, confirmed_at DATETIME NULL, closed_at DATETIME NULL, late TINYINT NOT NULL DEFAULT 0, UNIQUE KEY (date, site_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS site_day_members (site_day_id INT NOT NULL, employee_id INT NOT NULL, PRIMARY KEY (site_day_id, employee_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS attendance (
  id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, date DATE NOT NULL, site_day_id INT NULL,
  status VARCHAR(10) NOT NULL, fraction DOUBLE NOT NULL DEFAULT 1, ot DOUBLE NOT NULL DEFAULT 0,
  recorded_by INT NULL, updated_at DATETIME NULL, INDEX (employee_id, date), INDEX (site_day_id), INDEX (date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS holidays (date DATE PRIMARY KEY, name VARCHAR(100)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS salary_advances (id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, period_id CHAR(7) NOT NULL, amount DOUBLE NOT NULL, created_at DATETIME, UNIQUE KEY (employee_id, period_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS advance_ledger (
  id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, date DATE NOT NULL, kind VARCHAR(10) NOT NULL,
  amount DOUBLE NOT NULL, site_id INT NULL, category VARCHAR(40), tax_invoice TINYINT NOT NULL DEFAULT 0, note VARCHAR(255),
  photo VARCHAR(100), original_received TINYINT NOT NULL DEFAULT 0, status VARCHAR(10) NOT NULL DEFAULT 'pending', period_id CHAR(7) NOT NULL, INDEX (period_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS installments (
  id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, name VARCHAR(100) NOT NULL, total DOUBLE NOT NULL,
  per_period DOUBLE NOT NULL, start_period CHAR(7) NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'active',
  consent TINYINT NOT NULL DEFAULT 0, paid_opening DOUBLE NOT NULL DEFAULT 0, note VARCHAR(255)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS installment_payments (id INT AUTO_INCREMENT PRIMARY KEY, installment_id INT NOT NULL, period_id CHAR(7) NOT NULL, amount DOUBLE NOT NULL, UNIQUE KEY (installment_id, period_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS installment_pauses (installment_id INT NOT NULL, period_id CHAR(7) NOT NULL, PRIMARY KEY (installment_id, period_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rooms (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, water_fixed DOUBLE NOT NULL DEFAULT 0, flat TINYINT NOT NULL DEFAULT 0, opening_reading DOUBLE NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS room_payers (id INT AUTO_INCREMENT PRIMARY KEY, room_id INT NOT NULL, employee_id INT NULL, effective_from DATE NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS meter_readings (
  id INT AUTO_INCREMENT PRIMARY KEY, room_id INT NOT NULL, period_id CHAR(7) NOT NULL, reading DOUBLE NULL, flat_amount DOUBLE NULL,
  skipped TINYINT NOT NULL DEFAULT 0, UNIQUE KEY (room_id, period_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS periods (id CHAR(7) PRIMARY KEY, start_date DATE NOT NULL, end_date DATE NOT NULL, pay_date DATE NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'open', approved_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS payslips (
  period_id CHAR(7) NOT NULL, employee_id INT NOT NULL, gross DOUBLE, deductions DOUBLE, net DOUBLE,
  sso DOUBLE, sso_employer DOUBLE, wht DOUBLE, data MEDIUMTEXT, payee_id INT,
  transferred TINYINT NOT NULL DEFAULT 0, transferred_at DATETIME NULL, PRIMARY KEY (period_id, employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS adjustments (id INT AUTO_INCREMENT PRIMARY KEY, period_id CHAR(7) NOT NULL, employee_id INT NOT NULL, amount DOUBLE NOT NULL, note VARCHAR(255)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS login_attempts (id INT AUTO_INCREMENT PRIMARY KEY, phone VARCHAR(20), at DATETIME, INDEX (phone, at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS audit_log (id INT AUTO_INCREMENT PRIMARY KEY, at DATETIME NOT NULL, who VARCHAR(100), action TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;

const SETTING_DEFS = [
    ['morning_warn', '08:30', 'เตือนหัวหน้าที่ยังไม่เช็คเช้า (แสดงตอนเปิดแอป)', 'เช็คชื่อ'],
    ['morning_close', '09:00', 'ปิดเช็คเช้า (เลยแล้วติดป้าย "เช็คช้า")', 'เช็คชื่อ'],
    ['day_warn', '18:00', 'เตือนให้ปิดวัน (แสดงตอนเปิดแอป)', 'เช็คชื่อ'],
    ['day_close', '22:00', 'ปิดวัน (เลยแล้วล็อก)', 'เช็คชื่อ'],
    ['ot_max_day', '6', 'OT สูงสุดต่อวัน (ชม.)', 'เช็คชื่อ'],
    ['enforce_time', '0', 'ล็อกตามเวลาจริง (1 = เปิด, 0 = ปิดไว้สำหรับทดลอง)', 'เช็คชื่อ'],
    ['ot_mult', '1.5', 'ตัวคูณ OT รายชั่วโมง', 'ค่าแรง'],
    ['holiday_mult', '1', 'OT วันหยุด (เท่าของค่าแรงวัน จ่ายเพิ่มจากค่าแรงปกติ)', 'ค่าแรง'],
    ['hours_per_day', '8', 'ชั่วโมงทำงานต่อวัน', 'ค่าแรง'],
    ['cutoff_day', '25', 'วันตัดยอด', 'ค่าแรง'],
    ['pay_day', '28', 'วันจ่าย (ค่าตั้งต้นของงวดใหม่)', 'ค่าแรง'],
    ['weekly_off_day', '0', 'วันหยุดประจำสัปดาห์ (0 = อาทิตย์ … 6 = เสาร์)', 'ค่าแรง'],
    ['sick_quota', '30', 'ลาป่วยได้ค่าจ้าง (วัน/ปีปฏิทิน)', 'วันลา'],
    ['personal_quota', '3', 'ลากิจได้ค่าจ้าง (วัน/ปีปฏิทิน)', 'วันลา'],
    ['salary_advance_day', '15', 'วันเบิกล่วงหน้า', 'การเบิก'],
    ['salary_advance_limit', '2000', 'วงเงินเบิกล่วงหน้า (บาท)', 'การเบิก'],
    ['bill_deadline_day', '25', 'วันสุดท้ายส่งบิล Advance', 'การเบิก'],
    ['advance_max_outstanding', '0', 'ยอด Advance ค้างสูงสุดต่อคน (0 = ไม่จำกัด)', 'การเบิก'],
    ['sso_rate', '5', 'ประกันสังคม (%)', 'หักเงิน'],
    ['sso_min', '1650', 'ฐาน สปส. ต่ำสุด', 'หักเงิน'],
    ['sso_max', '17500', 'เพดาน สปส.', 'หักเงิน'],
    ['sso_include_ot', '0', 'รวม OT ในฐาน สปส. (1 = รวม)', 'หักเงิน'],
    ['wht_rate', '3', 'หัก ณ ที่จ่าย (%)', 'หักเงิน'],
    ['deduct_cap_pct', '0', 'หักรายการผ่อนรวมไม่เกิน % ของค่าจ้าง (0 = ปิด)', 'หักเงิน'],
    ['min_net_warn', '0', 'เตือนเมื่อยอดสุทธิต่ำกว่า (บาท)', 'หักเงิน'],
    ['elec_rate', '7', 'ค่าไฟต่อหน่วย (บาท)', 'ที่พัก'],
    ['meter_spike_pct', '50', 'เตือนเมื่อใช้ไฟเกินค่าเฉลี่ย 3 งวด (%)', 'ที่พัก'],
    ['change_warn_pct', '30', 'เตือนเมื่อยอดสุทธิเปลี่ยนจากงวดก่อนเกิน (%)', 'ปิดงวด'],
    ['mou_warn_days', '30', 'เตือน MOU/ใบอนุญาตทำงานล่วงหน้า (วัน)', 'ลูกจ้าง'],
];
