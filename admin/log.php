<?php
require __DIR__ . '/../inc/core.php';
require __DIR__ . '/../inc/layout.php';
require_admin();
$rows = all('SELECT * FROM audit_log ORDER BY id DESC LIMIT 300');
a_head('ประวัติการแก้ไข', 'log'); ?>
<h1>ประวัติการแก้ไข</h1>
<table><thead><tr><th>เวลา</th><th>ใคร</th><th>ทำอะไร</th></tr></thead>
<tbody><?php foreach ($rows as $r): ?><tr><td class="sm" style="white-space:nowrap"><?= th_date($r['at']) ?> <?= substr($r['at'], 11, 5) ?></td><td><?= h($r['who']) ?></td><td class="sm"><?= h($r['action']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php a_foot();
