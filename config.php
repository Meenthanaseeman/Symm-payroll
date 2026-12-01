<?php
// ค่าเริ่มต้นตรงกับ XAMPP (user root ไม่มีรหัสผ่าน) clone ไปเครื่องไหนก็รันได้เลย
// บนเว็บจริง ระบบ deploy (GitHub Actions) จะสร้างไฟล์ config.server.php จาก Secrets มาทับค่าเหล่านี้
$config = [
    'db_host' => 'localhost',
    'db_name' => 'payroll',
    'db_user' => 'root',
    'db_pass' => '',
];
if (is_file(__DIR__ . '/config.server.php')) $config = array_replace($config, require __DIR__ . '/config.server.php');
return $config;
