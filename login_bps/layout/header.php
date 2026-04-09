<?php
require_once __DIR__ . '/../auth.php';
require_login('index.php');

$role = current_role();
$username = $_SESSION['username'] ?? '';

$isAdmin    = ($role === 'admin');
$isOperator = ($role === 'operator');
$isUser     = ($role === 'user');

$BASE_URL = '/login_bps';

/* =========================
   DETEKSI HALAMAN DASHBOARD
========================= */
$curPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';

$isOnDashboard = (
  $curPath === $BASE_URL.'/dashboard.php' ||
  $curPath === $BASE_URL.'/dashboard/index.php' ||
  preg_match('~/dashboard\.php$~', $curPath)
);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= isset($pageTitle) ? e($pageTitle) : 'Dashboard' ?></title>

  <link rel="stylesheet" href="<?= $BASE_URL ?>/admin/dashboard.css">

  <style>
    body{
      margin:0;
      background:#f3f4f6;
      font-family:'Segoe UI', Tahoma, sans-serif;
    }

    /* ================= HEADER ================= */
    .app-header{
      display:flex;
      justify-content:space-between;
      align-items:center;
      gap:14px;
      padding:14px 32px;
      background:#ffffff;
      border-bottom:1px solid #e5e7eb;
      box-shadow:0 2px 6px rgba(0,0,0,0.05);
    }

    .header-left{
      display:flex;
      align-items:flex-start;
      gap:14px;
      min-width:260px;
    }

    /* wrapper kiri agar bisa taruh tombol dibawah */
    .header-left-stack{
      display:flex;
      flex-direction:column;
      gap:10px;
    }

    .header-left-top{
      display:flex;
      align-items:center;
      gap:14px;
    }

    .logo{ width:75px; height:auto; display:block; }

    .title{ line-height:1.2; }

    .title-main{
      font-size:22px;
      font-weight:800;
      margin:0;
      color:#2563eb;
    }

    .title-sub{
      font-size:17px;
      font-weight:700;
      margin:0;
      color:#3b82f6;
    }

    /* ================= RIGHT SIDE ================= */
    .header-right{
      display:flex;
      align-items:center;
      justify-content:flex-end;
      gap:14px;
      flex-wrap:wrap;
    }

    /* ================= BUTTON ================= */
    .btn{
      padding:10px 18px;
      border-radius:14px;
      border:none;
      cursor:pointer;
      font-weight:500;
      white-space:nowrap;
    }

    .btn-secondary{ background:#3b82f6; color:#fff; }
    .btn-primary{ background:#2563eb; color:#fff; }

    /* tombol kecil dibawah logo */
    .btn-back-under{
      display:inline-flex;
      align-items:center;
      gap:8px;
      padding:6px 14px;
      background:#2563eb;
      color:#fff;
      border-radius:10px;
      font-size:13px;
      font-weight:600;
      text-decoration:none;
      width:max-content;
    }
    .btn-back-under:hover{ filter:brightness(0.95); }

    /* ================= DROPDOWN ================= */
    .dropdown{ position:relative; }

    .dropdown-menu{
      position:absolute;
      top:48px;
      left:0;
      background:#fff;
      border:1px solid #e5e7eb;
      border-radius:10px;
      padding:8px 0;
      display:none;
      min-width:200px;
      box-shadow:0 8px 20px rgba(0,0,0,0.08);
      z-index:2000;
    }

    .dropdown-menu a{
      display:block;
      padding:8px 16px;
      text-decoration:none;
      color:#111827;
    }

    .dropdown-menu a:hover{ background:#f3f4f6; }
    .dropdown-menu.show{ display:block; }

    /* ================= USER BOX ================= */
    .user-box{
      display:flex;
      align-items:center;
      gap:10px;
      background:#3b82f6;
      padding:8px 10px;
      border-radius:14px;
      color:#fff;
      white-space:nowrap;
      flex:0 0 auto;
    }

    .user-text{
      display:flex;
      flex-direction:column;
      align-items:flex-start;
      justify-content:center;
      line-height:1.1;
    }

    .user-name{
      font-size:13px;
      font-weight:800;
      color:#fff;
    }

    .user-divider{
      width:100%;
      height:1px;
      background:rgba(255,255,255,0.75);
      margin:4px 0;
      border-radius:2px;
    }

    .user-role{
      font-size:12px;
      font-weight:700;
      color:#fff;
      text-transform:lowercase;
    }

    .avatar{
      width:30px;
      height:30px;
      border-radius:999px;
      display:flex;
      align-items:center;
      justify-content:center;
      background:rgba(255,255,255,0.18);
      text-decoration:none;
      color:#fff;
      font-size:16px;
      flex:0 0 auto;
    }

    .logout-pill{
      padding:6px 10px;
      border-radius:12px;
      background:rgba(255,255,255,0.18);
      color:#fff;
      text-decoration:none;
      font-weight:700;
      font-size:12px;
      flex:0 0 auto;
    }

    .logout-pill:hover{
      background:rgba(255,255,255,0.28);
    }

    /* ================= RESPONSIVE ================= */
    @media (max-width: 900px){
      .app-header{ align-items:flex-start; }
      .header-right{ gap:10px; }
    }

    @media (max-width: 768px){
      .app-header{
        flex-direction:column;
        align-items:flex-start;
      }

      .header-right{
        width:100%;
        justify-content:flex-start;
        flex-wrap:wrap;
      }
    }

    .container{
      padding:28px 36px;
    }
  </style>
</head>

<body>

<header class="app-header">

  <!-- LEFT: logo + title + tombol dashboard dibawah -->
  <div class="header-left">
    <div class="header-left-stack">

      <div class="header-left-top">
        <img src="<?= $BASE_URL ?>/images/logo.jpg" class="logo" alt="Logo">
        <div class="title">
          <div class="title-main">Badan Pusat Statistik</div>
          <div class="title-sub">Kota Ambon</div>
        </div>
      </div>

      <?php if (!$isOnDashboard): ?>
        <a href="<?= $BASE_URL ?>../admin/dashboard.php" class="btn-back-under">← Kembali ke Dashboard</a>
      <?php endif; ?>

    </div>
  </div>

  <!-- RIGHT: menu -->
  <div class="header-right">

     <!-- KOMODITAS: hanya admin dan user, operator tidak bisa akses -->
    <?php if ($isAdmin || $isUser): ?>
    <div class="dropdown">
      <button class="btn btn-secondary" id="komoditasBtn">
        Komoditas ▾
      </button>

      <div class="dropdown-menu" id="komoditasMenu">
        <a href="<?= $BASE_URL ?>/monitoring/view.php">📋 Monitoring</a>
        <?php if ($isAdmin): ?>
          <a href="<?= $BASE_URL ?>/komoditas/input.php">➕ Tambah Komoditas</a>
          <a href="<?= $BASE_URL ?>/konsumsi/input.php">➕ Input Konsumsi</a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>


    <!-- STOK -->
    <?php if ($isAdmin || $isOperator): ?>
    <div class="dropdown">
      <button class="btn btn-secondary" id="stokBtn">
        Stok ▾
      </button>
      <div class="dropdown-menu" id="stokMenu">
        <a href="<?= $BASE_URL ?>/stok/input.php">➕ Input Data</a>
        <a href="<?= $BASE_URL ?>/stok/pantau.php">📦 Pantau Stok</a>
      </div>
    </div>
    <?php endif; ?>

    <!-- TAMBAH AKUN -->
    <?php if ($isAdmin): ?>
      <a href="<?= $BASE_URL ?>/admin/register.php" class="btn btn-primary">
        + Tambah Akun
      </a>
    <?php endif; ?>

    <!-- USER -->
    <div class="user-box">
      <div class="user-text">
        <div class="user-name"><?= e($username) ?></div>
        <div class="user-divider"></div>
        <div class="user-role"><?= e($role) ?></div>
      </div>

      <a class="avatar" href="<?= $BASE_URL ?>/dashboard.php" title="Dashboard">👤</a>
      <a href="<?= $BASE_URL ?>/logout.php" class="logout-pill" title="Logout">Logout</a>
    </div>

  </div>

</header>

<script>
document.addEventListener('DOMContentLoaded', function(){

  function setupDropdown(btnId, menuId) {
    const btn = document.getElementById(btnId);
    const menu = document.getElementById(menuId);
    if (!btn || !menu) return;

    btn.addEventListener('click', function(e){
      e.stopPropagation();
      document.querySelectorAll('.dropdown-menu.show')
        .forEach(m => { if(m !== menu) m.classList.remove('show'); });
      menu.classList.toggle('show');
    });
  }

  setupDropdown('komoditasBtn','komoditasMenu');
  setupDropdown('stokBtn','stokMenu');

  document.addEventListener('click', function(){
    document.querySelectorAll('.dropdown-menu.show')
      .forEach(m => m.classList.remove('show'));
  });

});
</script>

<div class="container">