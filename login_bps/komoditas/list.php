<?php
require_once __DIR__ . '/../auth.php';
require_login('../index.php');
require_role(['admin','operator']);

$pageTitle = "Monitoring Komoditas";
require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../layout/header.php';
?>

<!-- HTML mulai di sini -->
<h1>Monitoring Komoditas</h1>