<?php
$pageTitle = "Input Data Stok";
require_once __DIR__ . '/../layout/header.php';
require_role(['admin','operator']);
require_once __DIR__ . '/../koneksi.php';

$success = '';
$error   = '';

function esc($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

// Session user
$user_id   = (int)($_SESSION['user_id'] ?? 0);
$user_role = (string)($_SESSION['role'] ?? '');
$is_admin  = ($user_role === 'admin');

if ($user_id <= 0) {
  $error = "Sesi login tidak valid. Silakan login ulang.";
}

/* =========================
   HELPER: Prepared + Schema detect
========================= */
function stmt_exec(mysqli $conn, string $sql, string $types, array $params){
  $stmt = mysqli_prepare($conn, $sql);
  if(!$stmt) return [false, "Prepare failed: " . mysqli_error($conn), 0];

  if($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);

  $ok  = mysqli_stmt_execute($stmt);
  $err = $ok ? '' : mysqli_stmt_error($stmt);
  $affected = $ok ? mysqli_stmt_affected_rows($stmt) : 0;

  mysqli_stmt_close($stmt);
  return [$ok, $err, $affected];
}

function fetch_one(mysqli $conn, string $sql, string $types = '', array $params = []){
  $stmt = mysqli_prepare($conn, $sql);
  if(!$stmt) return null;
  if($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);

  mysqli_stmt_execute($stmt);
  $res = mysqli_stmt_get_result($stmt);
  $row = $res ? mysqli_fetch_assoc($res) : null;

  mysqli_stmt_close($stmt);
  return $row;
}

function table_exists(mysqli $conn, string $table): bool {
  $row = fetch_one($conn,
    "SELECT 1 FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1",
    "s",
    [$table]
  );
  return (bool)$row;
}

function pick_column(mysqli $conn, string $table, array $candidates): ?string {
  foreach ($candidates as $col) {
    $row = fetch_one($conn,
      "SELECT 1 FROM information_schema.COLUMNS
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
       LIMIT 1",
      "ss",
      [$table, $col]
    );
    if ($row) return $col;
  }
  return null;
}

/* =========================
   DETECT USER/PERUSAHAAN TABLE+COLS
========================= */
$userTable = null;
foreach (['users','user','tbl_users','pengguna'] as $t) { if (table_exists($conn, $t)) { $userTable = $t; break; } }

$perTable = null;
foreach (['perusahaan','mst_perusahaan','dinas','instansi'] as $t) { if (table_exists($conn, $t)) { $perTable = $t; break; } }

$uNameCol = $userTable ? pick_column($conn, $userTable, ['nama','name','nama_user','full_name','username','usernama','email']) : null;
$uPerCol  = $userTable ? pick_column($conn, $userTable, ['perusahaan_id','dinas_id','instansi_id','company_id']) : null;

$pIdCol   = $perTable ? pick_column($conn, $perTable, ['id','perusahaan_id','dinas_id','instansi_id']) : null;
$pNameCol = $perTable ? pick_column($conn, $perTable, ['nama','name','nama_perusahaan','nama_dinas','instansi']) : null;

$canJoinPer = (bool)($userTable && $perTable && $uPerCol && $pIdCol);

/* =========================
   ADMIN FILTER PERUSAHAAN (GET)
========================= */
$filter_perusahaan_id = 0;
if ($is_admin) {
  $filter_perusahaan_id = (int)($_GET['perusahaan_id'] ?? 0);
  if ($filter_perusahaan_id < 0) $filter_perusahaan_id = 0;
}

// List perusahaan untuk dropdown (admin)
$perusahaan_rows = [];
if ($is_admin && $perTable && $pIdCol && $pNameCol) {
  $qPer = mysqli_query($conn, "SELECT `$pIdCol` AS id, `$pNameCol` AS nama FROM `$perTable` ORDER BY `$pNameCol` ASC");
  if ($qPer) {
    while ($r = mysqli_fetch_assoc($qPer)) $perusahaan_rows[] = $r;
  }
}

/* =========================
   HAPUS DATA STOK (POST)
========================= */
if (isset($_POST['delete_stok']) && !$error) {
  $del_id = (int)($_POST['delete_stok'] ?? 0);

  if ($del_id <= 0) {
    $error = "ID data tidak valid.";
  } else {
    if ($is_admin) {
      [$ok, $err, $aff] = stmt_exec($conn, "DELETE FROM stok_harian WHERE id=?", "i", [$del_id]);
    } else {
      [$ok, $err, $aff] = stmt_exec($conn, "DELETE FROM stok_harian WHERE id=? AND created_by=?", "ii", [$del_id, $user_id]);
    }

    if ($ok) {
      if ($aff > 0) $success = "Data stok berhasil dihapus.";
      else $error = "Data tidak ditemukan / Anda tidak berhak menghapus data ini.";
    } else {
      $error = "Gagal hapus data: " . $err;
    }
  }
}

/* =========================
   MODE EDIT (ambil data)
========================= */
$editRow = null;
if (isset($_GET['edit']) && !$error) {
  $edit_id = (int)$_GET['edit'];
  if ($edit_id > 0) {
    if ($is_admin) {
      $editRow = fetch_one($conn, "
        SELECT sh.id, sh.tanggal, sh.stok_akhir, sh.l1_id, sh.l2_id
        FROM stok_harian sh
        WHERE sh.id = ?
        LIMIT 1
      ", "i", [$edit_id]);
    } else {
      $editRow = fetch_one($conn, "
        SELECT sh.id, sh.tanggal, sh.stok_akhir, sh.l1_id, sh.l2_id
        FROM stok_harian sh
        WHERE sh.id = ? AND sh.created_by = ?
        LIMIT 1
      ", "ii", [$edit_id, $user_id]);
    }

    if (!$editRow) {
      $error = "Data tidak ditemukan / Anda tidak berhak mengedit data ini.";
    }
  }
}

/* =========================
   LOAD MASTER DATA
========================= */
$l1_rows = [];
$qL1 = mysqli_query($conn, "SELECT id, nama FROM komoditas_l1 ORDER BY nama ASC");
if(!$qL1) die("Query L1 gagal: " . mysqli_error($conn));
while($r = mysqli_fetch_assoc($qL1)) $l1_rows[] = $r;

$l2_rows = [];
$qL2 = mysqli_query($conn, "SELECT id, l1_id, nama FROM komoditas_l2 ORDER BY nama ASC");
if(!$qL2) die("Query L2 gagal: " . mysqli_error($conn));
while($r = mysqli_fetch_assoc($qL2)) $l2_rows[] = $r;

/* =========================
   SIMPAN / UPDATE
========================= */
if(isset($_POST['submit']) && !$error) {
  $l1_id   = (int)($_POST['l1_id'] ?? 0);
  $l2_raw  = trim($_POST['l2_id'] ?? '');
  $l2_id   = ($l2_raw === '' || $l2_raw === '0') ? null : (int)$l2_raw;

  $tanggal = trim($_POST['tanggal'] ?? '');
  $stok    = trim($_POST['stok_akhir'] ?? '');
  $edit_id = (int)($_POST['edit_id'] ?? 0);

  if($l1_id <= 0) {
    $error = "Pilih kategori.";
  } elseif($tanggal === '') {
    $error = "Tanggal wajib diisi.";
  } elseif($stok === '' || !is_numeric($stok) || (int)$stok < 0) {
    $error = "Stok harus angka (>= 0).";
  } else {
    $stok_val = (int)$stok;

    $cekL1 = fetch_one($conn, "SELECT id FROM komoditas_l1 WHERE id=? LIMIT 1", "i", [$l1_id]);
    if(!$cekL1){
      $error = "Kategori tidak ditemukan.";
    } else {
      if($l2_id !== null){
        $cekL2 = fetch_one($conn, "SELECT id, l1_id FROM komoditas_l2 WHERE id=? LIMIT 1", "i", [$l2_id]);
        if(!$cekL2){
          $error = "Merk tidak ditemukan.";
        } elseif((int)$cekL2['l1_id'] !== $l1_id){
          $error = "Merk tidak sesuai kategori.";
        }
      }

      if(!$error){
        if($edit_id > 0){

          if(!$is_admin){
            $own = fetch_one($conn, "SELECT id FROM stok_harian WHERE id=? AND created_by=? LIMIT 1", "ii", [$edit_id, $user_id]);
            if(!$own){
              $error = "Anda tidak berhak mengupdate data ini.";
            }
          }

          if(!$error){
            if($l2_id === null){
              if($is_admin){
                $dup = fetch_one($conn, "
                  SELECT id FROM stok_harian
                  WHERE l1_id=? AND tanggal=? AND l2_id IS NULL AND id<>?
                  LIMIT 1
                ", "isi", [$l1_id, $tanggal, $edit_id]);
              } else {
                $dup = fetch_one($conn, "
                  SELECT id FROM stok_harian
                  WHERE l1_id=? AND tanggal=? AND l2_id IS NULL AND created_by=? AND id<>?
                  LIMIT 1
                ", "isii", [$l1_id, $tanggal, $user_id, $edit_id]);
              }
            } else {
              if($is_admin){
                $dup = fetch_one($conn, "
                  SELECT id FROM stok_harian
                  WHERE l1_id=? AND l2_id=? AND tanggal=? AND id<>?
                  LIMIT 1
                ", "iisi", [$l1_id, $l2_id, $tanggal, $edit_id]);
              } else {
                $dup = fetch_one($conn, "
                  SELECT id FROM stok_harian
                  WHERE l1_id=? AND l2_id=? AND tanggal=? AND created_by=? AND id<>?
                  LIMIT 1
                ", "iisii", [$l1_id, $l2_id, $tanggal, $user_id, $edit_id]);
              }
            }

            if($dup){
              $error = "Data untuk kombinasi itu sudah ada.";
            } else {
              if($l2_id === null){
                if($is_admin){
                  [$ok, $err, $aff] = stmt_exec($conn, "
                    UPDATE stok_harian
                    SET l1_id=?, l2_id=NULL, tanggal=?, stok_akhir=?, created_by=?
                    WHERE id=?
                  ", "isiii", [$l1_id, $tanggal, $stok_val, $user_id, $edit_id]);
                } else {
                  [$ok, $err, $aff] = stmt_exec($conn, "
                    UPDATE stok_harian
                    SET l1_id=?, l2_id=NULL, tanggal=?, stok_akhir=?, created_by=?
                    WHERE id=? AND created_by=?
                  ", "isiiii", [$l1_id, $tanggal, $stok_val, $user_id, $edit_id, $user_id]);
                }
              } else {
                if($is_admin){
                  [$ok, $err, $aff] = stmt_exec($conn, "
                    UPDATE stok_harian
                    SET l1_id=?, l2_id=?, tanggal=?, stok_akhir=?, created_by=?
                    WHERE id=?
                  ", "iisiii", [$l1_id, $l2_id, $tanggal, $stok_val, $user_id, $edit_id]);
                } else {
                  [$ok, $err, $aff] = stmt_exec($conn, "
                    UPDATE stok_harian
                    SET l1_id=?, l2_id=?, tanggal=?, stok_akhir=?, created_by=?
                    WHERE id=? AND created_by=?
                  ", "iisiiii", [$l1_id, $l2_id, $tanggal, $stok_val, $user_id, $edit_id, $user_id]);
                }
              }

              if($ok){
                if($aff > 0){ $success = "Data berhasil diupdate."; $editRow = null; }
                else $error = "Tidak ada perubahan / Anda tidak berhak mengupdate data ini.";
              } else {
                $error = "Gagal update: " . $err;
              }
            }
          }
        } else {
          if($l2_id === null){
            if($is_admin){
              $existing = fetch_one($conn, "
                SELECT id FROM stok_harian
                WHERE l1_id=? AND tanggal=? AND l2_id IS NULL
                LIMIT 1
              ", "is", [$l1_id, $tanggal]);
            } else {
              $existing = fetch_one($conn, "
                SELECT id FROM stok_harian
                WHERE l1_id=? AND tanggal=? AND l2_id IS NULL AND created_by=?
                LIMIT 1
              ", "isi", [$l1_id, $tanggal, $user_id]);
            }
          } else {
            if($is_admin){
              $existing = fetch_one($conn, "
                SELECT id FROM stok_harian
                WHERE l1_id=? AND l2_id=? AND tanggal=?
                LIMIT 1
              ", "iis", [$l1_id, $l2_id, $tanggal]);
            } else {
              $existing = fetch_one($conn, "
                SELECT id FROM stok_harian
                WHERE l1_id=? AND l2_id=? AND tanggal=? AND created_by=?
                LIMIT 1
              ", "iisi", [$l1_id, $l2_id, $tanggal, $user_id]);
            }
          }

          if($existing){
            $id = (int)$existing['id'];

            if($is_admin){
              [$ok, $err, $aff] = stmt_exec($conn, "
                UPDATE stok_harian
                SET stok_akhir=?, created_by=?
                WHERE id=?
              ", "iii", [$stok_val, $user_id, $id]);
            } else {
              [$ok, $err, $aff] = stmt_exec($conn, "
                UPDATE stok_harian
                SET stok_akhir=?, created_by=?
                WHERE id=? AND created_by=?
              ", "iiii", [$stok_val, $user_id, $id, $user_id]);
            }

            if($ok){
              if($aff > 0) $success = "Data sudah ada, berhasil diupdate.";
              else $error = "Tidak ada perubahan / Anda tidak berhak mengupdate data ini.";
            } else {
              $error = "Gagal update: " . $err;
            }
          } else {
            if($l2_id === null){
              [$ok, $err] = stmt_exec($conn, "
                INSERT INTO stok_harian (l1_id, l2_id, tanggal, stok_akhir, created_by)
                VALUES (?, NULL, ?, ?, ?)
              ", "isii", [$l1_id, $tanggal, $stok_val, $user_id]);
            } else {
              [$ok, $err] = stmt_exec($conn, "
                INSERT INTO stok_harian (l1_id, l2_id, tanggal, stok_akhir, created_by)
                VALUES (?, ?, ?, ?, ?)
              ", "iisii", [$l1_id, $l2_id, $tanggal, $stok_val, $user_id]);
            }

            if($ok) $success = "Data berhasil disimpan.";
            else $error = "Gagal simpan: " . $err;
          }
        }
      }
    }
  }
}

/* =========================
   SUMMARY CARD
========================= */
$today = date('Y-m-d');

$sum_total_data = 0;
$sum_total_kategori = 0;
$sum_total_merk = 0;
$sum_last_update = '-';
$sum_today_count = 0;

if ($is_admin) {

  if ($filter_perusahaan_id > 0 && $canJoinPer) {
    $pid = (int)$filter_perusahaan_id;

    $qSum = mysqli_query($conn, "
      SELECT
        (SELECT COUNT(*)
         FROM stok_harian sh
         LEFT JOIN {$userTable} u ON u.id = sh.created_by
         LEFT JOIN {$perTable} p ON p.`$pIdCol` = u.`$uPerCol`
         WHERE p.`$pIdCol` = $pid
        ) AS total_data,

        (SELECT COUNT(*) FROM komoditas_l1) AS total_kategori,
        (SELECT COUNT(*) FROM komoditas_l2) AS total_merk,

        (SELECT MAX(sh.tanggal)
         FROM stok_harian sh
         LEFT JOIN {$userTable} u ON u.id = sh.created_by
         LEFT JOIN {$perTable} p ON p.`$pIdCol` = u.`$uPerCol`
         WHERE p.`$pIdCol` = $pid
        ) AS last_update,

        (SELECT COUNT(*)
         FROM stok_harian sh
         LEFT JOIN {$userTable} u ON u.id = sh.created_by
         LEFT JOIN {$perTable} p ON p.`$pIdCol` = u.`$uPerCol`
         WHERE sh.tanggal = '$today' AND p.`$pIdCol` = $pid
        ) AS today_count
    ");
  } else {
    $qSum = mysqli_query($conn, "
      SELECT
        (SELECT COUNT(*) FROM stok_harian) AS total_data,
        (SELECT COUNT(*) FROM komoditas_l1) AS total_kategori,
        (SELECT COUNT(*) FROM komoditas_l2) AS total_merk,
        (SELECT MAX(tanggal) FROM stok_harian) AS last_update,
        (SELECT COUNT(*) FROM stok_harian WHERE tanggal = '$today') AS today_count
    ");
  }

} else {
  $uid = (int)$user_id;
  $qSum = mysqli_query($conn, "
    SELECT
      (SELECT COUNT(*) FROM stok_harian WHERE created_by = $uid) AS total_data,
      (SELECT COUNT(*) FROM komoditas_l1) AS total_kategori,
      (SELECT COUNT(*) FROM komoditas_l2) AS total_merk,
      (SELECT MAX(tanggal) FROM stok_harian WHERE created_by = $uid) AS last_update,
      (SELECT COUNT(*) FROM stok_harian WHERE tanggal = '$today' AND created_by = $uid) AS today_count
  ");
}

if($qSum){
  $s = mysqli_fetch_assoc($qSum);
  $sum_total_data = (int)($s['total_data'] ?? 0);
  $sum_total_kategori = (int)($s['total_kategori'] ?? 0);
  $sum_total_merk = (int)($s['total_merk'] ?? 0);
  $sum_last_update = $s['last_update'] ? $s['last_update'] : '-';
  $sum_today_count = (int)($s['today_count'] ?? 0);
}

/* =========================
   20 INPUT TERAKHIR + perusahaan/operator (admin)
   + filter perusahaan (admin)
========================= */
$joinUser = "";
$joinPer  = "";
$selectOperator   = "'-' AS operator_nama";
$selectPerusahaan = "'-' AS perusahaan_nama";

if ($userTable) {
  $joinUser = "LEFT JOIN {$userTable} u ON u.id = sh.created_by";
  if ($uNameCol) {
    $selectOperator = "COALESCE(u.`$uNameCol`, '-') AS operator_nama";
  }
  if ($canJoinPer) {
    $joinPer = "LEFT JOIN {$perTable} p ON p.`$pIdCol` = u.`$uPerCol`";
    if ($pNameCol) {
      $selectPerusahaan = "COALESCE(p.`$pNameCol`, '-') AS perusahaan_nama";
    }
  }
}

$whereParts = [];
if (!$is_admin) $whereParts[] = "sh.created_by = " . (int)$user_id;
if ($is_admin && $filter_perusahaan_id > 0 && $canJoinPer) $whereParts[] = "p.`$pIdCol` = " . (int)$filter_perusahaan_id;
$whereLast = $whereParts ? ("WHERE " . implode(" AND ", $whereParts)) : "";

$qLast = mysqli_query($conn, "
  SELECT sh.id, sh.tanggal,
         l1.nama AS kategori,
         COALESCE(l2.nama, '-') AS merk,
         sh.stok_akhir,
         sh.l1_id, sh.l2_id,
         $selectPerusahaan,
         $selectOperator
  FROM stok_harian sh
  JOIN komoditas_l1 l1 ON l1.id = sh.l1_id
  LEFT JOIN komoditas_l2 l2 ON l2.id = sh.l2_id
  $joinUser
  $joinPer
  $whereLast
  ORDER BY sh.tanggal DESC, l1.nama, l2.nama
  LIMIT 20
");
?>

<style>
  .stok-page * { box-sizing: border-box; }
  .stok-page .wrap{max-width:1350px;margin:0 auto;padding:0 20px;}
  .stok-page .card{background:#fff;border:1px solid #e6e6e6;border-radius:12px;padding:24px;margin:14px 0;box-shadow:0 2px 10px rgba(0,0,0,0.04);}
  .stok-page .rowx{display:flex;flex-wrap:wrap;gap:24px;align-items:flex-end;}
  .stok-page .colx{flex:1 1 240px;min-width:240px;}
  .stok-page .label{display:block;margin-bottom:8px;font-weight:700;}
  .stok-page .input{width:100%;padding:12px 14px;border:1px solid #cfcfcf;border-radius:12px;outline:none;background:#fff;}
  .stok-page .input:focus{border-color:#1f6feb;box-shadow:0 0 0 3px rgba(31,111,235,0.15);}
  .stok-page .stok-btn{padding:12px 18px;border:0;border-radius:12px;cursor:pointer;background:#1f6feb;color:#fff;font-weight:700;}
  .stok-page .stok-btn-muted{padding:12px 18px;border:0;border-radius:12px;cursor:pointer;background:#eaeaea;color:#111;font-weight:700;text-decoration:none;display:inline-block;}
  .stok-page table{width:100%;border-collapse:collapse;}
  .stok-page th,.stok-page td{border:1px solid #ddd;padding:10px;text-align:left;}
  .stok-page th{background:#f6f6f6;font-weight:700;}
  .stok-page .ok{padding:12px;margin:10px 0;background:#e7f8ee;border:1px solid #b9ebc8;border-radius:10px;}
  .stok-page .err{padding:12px;margin:10px 0;background:#ffecec;border:1px solid #f5b5b5;border-radius:10px;}
  .stok-page .aksi{display:flex;gap:10px;align-items:center;flex-wrap:wrap;}
  .stok-page .link-btn{background:none;border:0;padding:0;color:#1f6feb;cursor:pointer;text-decoration:underline;}

  @media (max-width: 900px){
    .stok-page .wrap{padding:0 12px;}
    .stok-page .card{padding:16px;}
    .stok-page .rowx{gap:14px;}
    .stok-page .colx{min-width:100%;}
  }

  .stok-page .summary-grid{
    display:grid;
    grid-template-columns: repeat(5, minmax(160px, 1fr));
    gap:14px;
    margin:14px 0;
  }
  .stok-page .summary-card{
    background:#fff;
    border:1px solid #e6e6e6;
    border-radius:12px;
    padding:14px;
    box-shadow:0 2px 10px rgba(0,0,0,0.04);
  }
  .stok-page .summary-title{font-size:12px;color:#666;margin-bottom:8px;font-weight:700;}
  .stok-page .summary-value{font-size:22px;font-weight:800;color:#111;line-height:1.2;}
  .stok-page .summary-sub{font-size:12px;color:#666;margin-top:6px;}

  @media (max-width: 1100px){
    .stok-page .summary-grid{grid-template-columns: repeat(2, minmax(160px, 1fr));}
  }

  .stok-page .dropdown{position:relative;width:100%;}
  .stok-page .dropdown-selected{
    width:100%;
    padding:12px 14px;
    border:1px solid #cfcfcf;
    border-radius:12px;
    background:#fff;
    cursor:pointer;
    user-select:none;
  }
  .stok-page .dropdown-selected.open{
    border-color:#1f6feb;
    box-shadow:0 0 0 3px rgba(31,111,235,0.15);
  }
  .stok-page .dropdown-menu{
    display:none;
    position:absolute;
    left:0; right:0;
    margin-top:8px;
    background:#fff;
    border:1px solid #ddd;
    border-radius:12px;
    box-shadow:0 10px 30px rgba(0,0,0,0.08);
    z-index:9999;
    overflow:hidden;
  }
  .stok-page .dropdown-search{
    width:calc(100% - 24px);
    margin:10px 12px;
    padding:10px 12px;
    border:1px solid #cfcfcf;
    border-radius:10px;
    outline:none;
  }
  .stok-page .dropdown-list{max-height:220px;overflow:auto;padding:6px 0;}
  .stok-page .dropdown-item{padding:10px 14px;cursor:pointer;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
  .stok-page .dropdown-item:hover{background:#f3f6ff;}
  .stok-page .dropdown-item.disabled{color:#999;cursor:not-allowed;}
  .stok-page .dropdown-empty{padding:10px 14px;color:#777;}
</style>

<div class="stok-page">
  <div class="container wrap">
    <h2>Input Data Stok Harian</h2>

    <?php if($success): ?><div class="ok"><?= esc($success) ?></div><?php endif; ?>
    <?php if($error): ?><div class="err"><?= esc($error) ?></div><?php endif; ?>

    <div class="summary-grid">
      <div class="summary-card">
        <div class="summary-title">Total Data</div>
        <div class="summary-value"><?= (int)$sum_total_data ?></div>
        <div class="summary-sub">
          <?php if($is_admin): ?>
            <?= ($filter_perusahaan_id > 0) ? 'Filter perusahaan aktif' : 'Seluruh input stok' ?>
          <?php else: ?>
            Input stok Anda
          <?php endif; ?>
        </div>
      </div>
      <div class="summary-card">
        <div class="summary-title">Total Kategori</div>
        <div class="summary-value"><?= (int)$sum_total_kategori ?></div>
        <div class="summary-sub">Komoditas (L1)</div>
      </div>
      <div class="summary-card">
        <div class="summary-title">Total Merk</div>
        <div class="summary-value"><?= (int)$sum_total_merk ?></div>
        <div class="summary-sub">Komoditas (L2)</div>
      </div>
      <div class="summary-card">
        <div class="summary-title">Update Terakhir</div>
        <div class="summary-value"><?= esc($sum_last_update) ?></div>
        <div class="summary-sub">
          <?= $is_admin ? (($filter_perusahaan_id > 0) ? 'Terbaru (perusahaan)' : 'Terbaru (global)') : 'Terbaru (Anda)' ?>
        </div>
      </div>
      <div class="summary-card">
        <div class="summary-title">Input Hari Ini</div>
        <div class="summary-value"><?= (int)$sum_today_count ?></div>
        <div class="summary-sub"><?= esc($today) ?></div>
      </div>
    </div>

    <div class="card">
      <form method="POST" id="stokForm">
        <input type="hidden" name="edit_id" value="<?= $editRow ? (int)$editRow['id'] : 0 ?>">

        <div class="rowx">
          <div class="colx">
            <label class="label">Kategori</label>

            <div class="dropdown" id="l1Dropdown">
              <div class="dropdown-selected" tabindex="0" id="l1Selected">-- Pilih Kategori --</div>
              <div class="dropdown-menu" id="l1Menu">
                <input type="text" class="dropdown-search" id="l1Search" placeholder="Cari kategori...">
                <div class="dropdown-list" id="l1List">
                  <?php foreach($l1_rows as $l1): ?>
                    <div class="dropdown-item"
                         data-value="<?= (int)$l1['id'] ?>"
                         data-text="<?= esc($l1['nama']) ?>">
                      <?= esc($l1['nama']) ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div class="dropdown-empty" id="l1Empty" style="display:none;">Tidak ada hasil</div>
              </div>
            </div>

            <input type="hidden" name="l1_id" id="l1_id" value="<?= (int)($editRow['l1_id'] ?? 0) ?>">
          </div>

          <div class="colx" id="merkColumn">
            <label class="label">Merk</label>

            <div class="dropdown" id="l2Dropdown">
              <div class="dropdown-selected" tabindex="0" id="l2Selected">-- Pilih Merk --</div>
              <div class="dropdown-menu" id="l2Menu">
                <input type="text" class="dropdown-search" id="l2Search" placeholder="Cari merk...">
                <div class="dropdown-list" id="l2List">
                  <?php foreach($l2_rows as $l2): ?>
                    <div class="dropdown-item"
                         data-value="<?= (int)$l2['id'] ?>"
                         data-l1="<?= (int)$l2['l1_id'] ?>"
                         data-text="<?= esc($l2['nama']) ?>">
                      <?= esc($l2['nama']) ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div class="dropdown-empty" id="l2Empty" style="display:none;">Tidak ada hasil</div>
              </div>
            </div>

            <input type="hidden" name="l2_id" id="l2_id" value="<?= esc($editRow['l2_id'] ?? '') ?>">
          </div>

          <div class="colx">
            <label class="label">Tanggal</label>
            <input class="input" type="date" name="tanggal"
                   value="<?= esc($editRow['tanggal'] ?? ($_POST['tanggal'] ?? date('Y-m-d'))) ?>" required>
          </div>

          <div class="colx">
            <label class="label">Stok</label>
            <input class="input" type="number" step="1" min="0" name="stok_akhir"
                   value="<?= esc($editRow['stok_akhir'] ?? '') ?>"
                   placeholder="Masukkan stok hari ini" required>
          </div>
        </div>

        <div style="margin-top:12px;display:flex;gap:10px;">
          <button class="stok-btn" type="submit" name="submit" <?= $error ? 'disabled' : '' ?>>
            <?= $editRow ? 'Update' : 'Simpan' ?>
          </button>
          <?php if($editRow): ?>
            <a class="stok-btn-muted" href="input.php">Batal</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <!-- FILTER BUTTON DI ATAS TABEL (ADMIN) -->
    <?php if($is_admin): ?>
      <div class="card" style="padding:14px;margin-top:0;">
        <form method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap;">
          <div style="min-width:280px;flex:1;">
            <label class="label">Filter Perusahaan</label>

            <?php if(!$perTable || !$pIdCol || !$pNameCol): ?>
              <div class="err" style="margin:0;">Tabel/kolom perusahaan tidak terdeteksi.</div>
            <?php elseif(!$canJoinPer): ?>
              <div class="err" style="margin:0;">Relasi perusahaan dari user tidak terdeteksi (kolom perusahaan_id/dinas_id di tabel user tidak ada).</div>
            <?php else: ?>
              <select class="input" name="perusahaan_id">
                <option value="0">Semua Perusahaan</option>
                <?php foreach($perusahaan_rows as $p): ?>
                  <option value="<?= (int)$p['id'] ?>" <?= ((int)$p['id'] === (int)$filter_perusahaan_id) ? 'selected' : '' ?>>
                    <?= esc($p['nama']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            <?php endif; ?>
          </div>

          <div style="display:flex;gap:10px;">
            <button type="submit" class="stok-btn">Terapkan</button>
            <a class="stok-btn-muted" href="input.php">Reset</a>
          </div>
        </form>
      </div>
    <?php endif; ?>

    <div class="card">
      <table>
        <thead>
          <tr>
            <th>Tanggal</th>
            <th>Kategori</th>
            <th>Merk</th>

            <?php if($is_admin): ?>
              <th>Perusahaan</th>
              <th>Operator</th>
            <?php endif; ?>

            <th>Stok</th>
            <th style="width:180px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if($qLast && mysqli_num_rows($qLast) > 0): ?>
            <?php while($r = mysqli_fetch_assoc($qLast)): ?>
              <tr>
                <td><?= esc($r['tanggal']) ?></td>
                <td><?= esc($r['kategori']) ?></td>
                <td><?= esc($r['merk']) ?></td>

                <?php if($is_admin): ?>
                  <td><?= esc($r['perusahaan_nama'] ?? '-') ?></td>
                  <td><?= esc($r['operator_nama'] ?? '-') ?></td>
                <?php endif; ?>

                <td><?= (int)$r['stok_akhir'] ?></td>
                <td class="aksi">
                  <a href="input.php?edit=<?= (int)$r['id'] ?>">Edit</a>
                  <form method="POST" onsubmit="return confirm('Hapus data ini?');" style="display:inline;margin:0;">
                    <input type="hidden" name="delete_stok" value="<?= (int)$r['id'] ?>">
                    <button type="submit" class="link-btn">Hapus</button>
                  </form>
                </td>
              </tr>
            <?php endwhile; ?>
          <?php else: ?>
            <tr><td colspan="<?= $is_admin ? 7 : 5 ?>" style="text-align:center;">Belum ada data.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

  </div>
</div>

<script>
  function openMenu(selectedEl, menuEl, searchEl){
    document.querySelectorAll('.stok-page .dropdown-menu').forEach(m => m.style.display = 'none');
    document.querySelectorAll('.stok-page .dropdown-selected').forEach(s => s.classList.remove('open'));
    menuEl.style.display = 'block';
    selectedEl.classList.add('open');
    setTimeout(() => { searchEl.focus(); searchEl.select(); }, 0);
  }

  function closeMenu(selectedEl, menuEl){
    menuEl.style.display = 'none';
    selectedEl.classList.remove('open');
  }

  function filterItems(listEl, emptyEl, query){
    const q = (query || '').toLowerCase();
    let shown = 0;
    listEl.querySelectorAll('.dropdown-item').forEach(it => {
      if(it.classList.contains('disabled')){ it.style.display = 'none'; return; }
      const txt = (it.dataset.text || it.textContent || '').toLowerCase();
      const ok = txt.includes(q);
      it.style.display = ok ? 'block' : 'none';
      if(ok) shown++;
    });
    emptyEl.style.display = shown ? 'none' : 'block';
  }

  function initDropdown(cfg){
    const dd = document.getElementById(cfg.dropdownId);
    const selectedEl = document.getElementById(cfg.selectedId);
    const menuEl = document.getElementById(cfg.menuId);
    const searchEl = document.getElementById(cfg.searchId);
    const listEl = document.getElementById(cfg.listId);
    const emptyEl = document.getElementById(cfg.emptyId);
    const hiddenEl = document.getElementById(cfg.hiddenId);

    function resetSearch(){
      searchEl.value = '';
      filterItems(listEl, emptyEl, '');
      listEl.scrollTop = 0;
    }

    selectedEl.addEventListener('click', () => {
      if(menuEl.style.display === 'block') closeMenu(selectedEl, menuEl);
      else { resetSearch(); openMenu(selectedEl, menuEl, searchEl); }
    });

    selectedEl.addEventListener('keydown', (e) => {
      if(e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        if(menuEl.style.display === 'block') closeMenu(selectedEl, menuEl);
        else { resetSearch(); openMenu(selectedEl, menuEl, searchEl); }
      }
      if(e.key === 'Escape') closeMenu(selectedEl, menuEl);
    });

    searchEl.addEventListener('input', () => filterItems(listEl, emptyEl, searchEl.value));

    listEl.querySelectorAll('.dropdown-item').forEach(item => {
      item.addEventListener('click', () => {
        if(item.classList.contains('disabled')) return;
        if(item.style.display === 'none') return;

        selectedEl.textContent = item.textContent.trim();
        hiddenEl.value = item.dataset.value;

        closeMenu(selectedEl, menuEl);

        if(typeof cfg.onSelect === 'function'){
          cfg.onSelect(item.dataset.value, item);
        }
      });
    });

    document.addEventListener('click', (e) => {
      if(!dd.contains(e.target)) closeMenu(selectedEl, menuEl);
    });

    return {
      setValueById: (id) => {
        const it = Array.from(listEl.querySelectorAll('.dropdown-item'))
          .find(x => String(x.dataset.value) === String(id));
        if(it){
          selectedEl.textContent = it.textContent.trim();
          hiddenEl.value = it.dataset.value;
        }
      },
      reset: (placeholderText) => {
        selectedEl.textContent = placeholderText;
        hiddenEl.value = '';
        resetSearch();
      },
      filterBy: (fn) => {
        let enabledCount = 0;
        listEl.querySelectorAll('.dropdown-item').forEach(it => {
          const ok = fn(it);
          it.classList.toggle('disabled', !ok);
          it.style.display = ok ? 'block' : 'none';
          if(ok) enabledCount++;
        });
        emptyEl.style.display = enabledCount ? 'none' : 'block';
      }
    };
  }

  const merkColumn = document.getElementById('merkColumn');

  const l2Controller = initDropdown({
    dropdownId: 'l2Dropdown',
    selectedId: 'l2Selected',
    menuId: 'l2Menu',
    searchId: 'l2Search',
    listId: 'l2List',
    emptyId: 'l2Empty',
    hiddenId: 'l2_id'
  });

  const l1Controller = initDropdown({
    dropdownId: 'l1Dropdown',
    selectedId: 'l1Selected',
    menuId: 'l1Menu',
    searchId: 'l1Search',
    listId: 'l1List',
    emptyId: 'l1Empty',
    hiddenId: 'l1_id',
    onSelect: (l1Id) => {
      l2Controller.reset('-- Pilih Merk --');
      l2Controller.filterBy((it) => String(it.dataset.l1) === String(l1Id));

      const enabledItems = Array.from(document.querySelectorAll('#l2List .dropdown-item'))
        .filter(it => !it.classList.contains('disabled') && it.style.display !== 'none');

      if(enabledItems.length === 0){
        merkColumn.style.display = 'none';
        document.getElementById('l2_id').value = '';
        document.getElementById('l2Selected').textContent = '--';
      } else {
        merkColumn.style.display = 'block';
      }
    }
  });

  merkColumn.style.display = 'none';

  <?php if($editRow): ?>
    (function(){
      const editL1 = "<?= (int)($editRow['l1_id'] ?? 0) ?>";
      const editL2 = "<?= esc($editRow['l2_id'] ?? '') ?>";

      if(editL1 && editL1 !== "0"){
        l1Controller.setValueById(editL1);

        l2Controller.filterBy((it) => String(it.dataset.l1) === String(editL1));

        const enabledItems = Array.from(document.querySelectorAll('#l2List .dropdown-item'))
          .filter(it => !it.classList.contains('disabled') && it.style.display !== 'none');

        if(enabledItems.length === 0){
          merkColumn.style.display = 'none';
          document.getElementById('l2_id').value = '';
          document.getElementById('l2Selected').textContent = '--';
        } else {
          merkColumn.style.display = 'block';
          if(editL2 !== ''){
            l2Controller.setValueById(editL2);
          }
        }
      }
    })();
  <?php endif; ?>

  document.getElementById('stokForm').addEventListener('submit', (e) => {
    const l1 = document.getElementById('l1_id').value;
    const l2 = document.getElementById('l2_id').value;

    if(!l1){ alert('Pilih kategori dulu.'); e.preventDefault(); return; }

    if(merkColumn.style.display !== 'none' && !l2){
      alert('Pilih merk dulu.');
      e.preventDefault();
      return;
    }
  });
</script>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>
