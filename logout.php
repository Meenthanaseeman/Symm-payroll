<?php
require __DIR__ . '/inc/core.php';
$_SESSION = [];
session_destroy();
go('/index.php');
