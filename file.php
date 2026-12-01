<?php
// Serves uploaded bill photos to logged-in users only.
require __DIR__ . '/inc/core.php';
if (!current_user()) { http_response_code(403); exit('forbidden'); }
$name = basename((string)G('f'));
$path = __DIR__ . '/uploads/' . $name;
if (!preg_match('/^[a-z0-9\-]+\.(jpg|jpeg|png|webp)$/', $name) || !is_file($path)) { http_response_code(404); exit('not found'); }
$type = ['png' => 'image/png', 'webp' => 'image/webp'][pathinfo($name, PATHINFO_EXTENSION)] ?? 'image/jpeg';
header('Content-Type: ' . $type);
header('Cache-Control: private, max-age=86400');
readfile($path);
