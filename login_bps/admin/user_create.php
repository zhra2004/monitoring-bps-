<?php
require_once __DIR__ . '/../index.php';
require_role(['admin']);

header("Location: ../../auth/register.php");
exit;
?>
