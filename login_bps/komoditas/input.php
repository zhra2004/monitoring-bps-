<?php
$pageTitle = "Input Komoditas";
require_once __DIR__ . '/../layout/header.php';
require_role(['admin']);
require_once __DIR__ . '/../koneksi.php';

$successL1 = '';
$errorL1   = '';
$successL2 = '';
$errorL2   = '';

function esc($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

/* =========================
   HELPER
========================= */
function stmt_exec(mysqli $conn, string $sql, string $types, array $params){
  $stmt = mysqli_prepare($conn, $sql);
  if(!$stmt) return [false, "Prepare failed: ".mysqli_error($conn)];
  if($types!=='') mysqli_stmt_bind_param($stmt, $types, ...$params);
  $ok  = mysqli_stmt_execute($stmt);
  $err = $ok ? '' : mysqli_stmt_error($stmt);
  mysqli_stmt_close($stmt);
  return [$ok, $err];
}

function fetch_one(mysqli $conn, string $sql, string $types='', array $params=[]){
  $stmt = mysqli_prepare($conn, $sql);
  if(!$stmt) return null;
  if($types!=='') mysqli_stmt_bind_param($stmt, $types, ...$params);
  mysqli_stmt_execute($stmt);
  $res = mysqli_stmt_get_result($stmt);
  $row = $res ? mysqli_fetch_assoc($res) : null;
  mysqli_stmt_close($stmt);
  return $row;
}

/* =========================
   HAPUS KATEGORI (L1)
========================= */
if (isset($_POST['delete_l1'])) {
  $id = (int)($_POST['delete_l1'] ?? 0);

  if ($id <= 0) {
    $errorL1 = "ID kategori tidak valid.";
  } else {
    $cek = fetch_one($conn, "SELECT id FROM komoditas_l2 WHERE l1_id=? LIMIT 1", "i", [$id]);
    if ($cek) {
      $errorL1 = "Kategori tidak bisa dihapus karena masih memiliki merk.";
    } else {
      [$ok, $err] = stmt_exec($conn, "DELETE FROM komoditas_l1 WHERE id=?", "i", [$id]);
      if ($ok) $successL1 = "Kategori berhasil dihapus.";
      else $errorL1 = "Gagal hapus kategori: " . $err;
    }
  }
}

/* =========================
   HAPUS MERK (L2)
========================= */
if (isset($_POST['delete_l2'])) {
  $id = (int)($_POST['delete_l2'] ?? 0);

  if ($id <= 0) {
    $errorL2 = "ID merk tidak valid.";
  } else {
    $cek = fetch_one($conn, "SELECT COUNT(*) AS cnt FROM stok_harian WHERE l2_id=?", "i", [$id]);
    $cnt = (int)($cek['cnt'] ?? 0);

    if ($cnt > 0) {
      [$okNull, $errNull] = stmt_exec($conn, "UPDATE stok_harian SET l2_id=NULL WHERE l2_id=?", "i", [$id]);
      if (!$okNull) $errorL2 = "Gagal melepas relasi stok: " . $errNull;
    }

    if ($errorL2 === '') {
      [$okDel, $errDel] = stmt_exec($conn, "DELETE FROM komoditas_l2 WHERE id=?", "i", [$id]);
      if ($okDel) {
        $successL2 = ($cnt > 0)
          ? "Merk berhasil dihapus. ($cnt data stok jadi Tanpa Merk)"
          : "Merk berhasil dihapus.";
      } else {
        $errorL2 = "Gagal hapus merk: " . $errDel;
      }
    }
  }
}

/* =========================
   TAMBAH KATEGORI (L1)
========================= */
if (isset($_POST['submit_l1'])) {
  $nama = trim($_POST['nama_l1'] ?? '');

  if ($nama === '') {
    $errorL1 = "Nama kategori wajib diisi.";
  } else {
    $cek = fetch_one($conn, "SELECT id FROM komoditas_l1 WHERE nama=? LIMIT 1", "s", [$nama]);
    if ($cek) {
      $errorL1 = "Kategori sudah ada.";
    } else {
      [$ok, $err] = stmt_exec($conn, "INSERT INTO komoditas_l1 (nama) VALUES (?)", "s", [$nama]);
      if ($ok) $successL1 = "Kategori berhasil ditambahkan.";
      else $errorL1 = "Gagal tambah kategori: " . $err;
    }
  }
}

/* =========================
   UPDATE KATEGORI (L1)
========================= */
if (isset($_POST['update_l1'])) {
  $id   = (int)($_POST['edit_l1_id'] ?? 0);
  $nama = trim($_POST['edit_nama_l1'] ?? '');

  if ($id <= 0) {
    $errorL1 = "ID kategori tidak valid.";
  } elseif ($nama === '') {
    $errorL1 = "Nama kategori tidak boleh kosong.";
  } else {
    $cek = fetch_one($conn, "SELECT id FROM komoditas_l1 WHERE nama=? AND id<>? LIMIT 1", "si", [$nama, $id]);
    if ($cek) {
      $errorL1 = "Kategori sudah ada.";
    } else {
      [$ok, $err] = stmt_exec($conn, "UPDATE komoditas_l1 SET nama=? WHERE id=?", "si", [$nama, $id]);
      if ($ok) $successL1 = "Kategori berhasil diupdate.";
      else $errorL1 = "Gagal update kategori: " . $err;
    }
  }
}

/* =========================
   TAMBAH MERK (L2)
========================= */
if (isset($_POST['submit_l2'])) {
  $l1_id = (int)($_POST['l1_id'] ?? 0);
  $nama  = trim($_POST['nama_l2'] ?? '');

  if ($l1_id <= 0) {
    $errorL2 = "Pilih kategori dulu.";
  } elseif ($nama === '') {
    $errorL2 = "Nama merk wajib diisi.";
  } else {
    $cekKategori = fetch_one($conn, "SELECT id FROM komoditas_l1 WHERE id=? LIMIT 1", "i", [$l1_id]);
    if (!$cekKategori) {
      $errorL2 = "Kategori tidak ditemukan.";
    } else {
      $cek = fetch_one($conn, "SELECT id FROM komoditas_l2 WHERE l1_id=? AND nama=? LIMIT 1", "is", [$l1_id, $nama]);
      if ($cek) {
        $errorL2 = "Merk '" . esc($nama) . "' sudah ada pada kategori tersebut.";
      } else {
        [$ok, $err] = stmt_exec($conn, "INSERT INTO komoditas_l2 (l1_id,nama) VALUES (?,?)", "is", [$l1_id, $nama]);
        if ($ok) $successL2 = "Merk berhasil ditambahkan.";
        else $errorL2 = "Gagal tambah merk: " . $err;
      }
    }
  }
}

/* =========================
   UPDATE MERK (L2)
========================= */
if (isset($_POST['update_l2'])) {
  $id    = (int)($_POST['edit_l2_id'] ?? 0);
  $l1_id = (int)($_POST['edit_l2_l1_id'] ?? 0);
  $nama  = trim($_POST['edit_nama_l2'] ?? '');

  if ($id <= 0) {
    $errorL2 = "ID merk tidak valid.";
  } elseif ($l1_id <= 0) {
    $errorL2 = "Kategori wajib dipilih.";
  } elseif ($nama === '') {
    $errorL2 = "Nama merk tidak boleh kosong.";
  } else {
    $cekKategori = fetch_one($conn, "SELECT id FROM komoditas_l1 WHERE id=? LIMIT 1", "i", [$l1_id]);
    if (!$cekKategori) {
      $errorL2 = "Kategori tidak ditemukan.";
    } else {
      $cek = fetch_one($conn, "SELECT id FROM komoditas_l2 WHERE l1_id=? AND nama=? AND id<>? LIMIT 1", "isi", [$l1_id, $nama, $id]);
      if ($cek) {
        $errorL2 = "Merk '" . esc($nama) . "' sudah ada pada kategori tersebut.";
      } else {
        [$ok, $err] = stmt_exec($conn, "UPDATE komoditas_l2 SET l1_id=?, nama=? WHERE id=?", "isi", [$l1_id, $nama, $id]);
        if ($ok) $successL2 = "Merk berhasil diupdate.";
        else $errorL2 = "Gagal update merk: " . $err;
      }
    }
  }
}

/* =========================
   MODE EDIT
========================= */
$editL1 = null;
if (isset($_GET['edit_l1'])) {
  $id = (int)$_GET['edit_l1'];
  if ($id > 0) $editL1 = fetch_one($conn, "SELECT id,nama FROM komoditas_l1 WHERE id=? LIMIT 1", "i", [$id]);
}

$editL2 = null;
if (isset($_GET['edit_l2'])) {
  $id = (int)$_GET['edit_l2'];
  if ($id > 0) $editL2 = fetch_one($conn, "SELECT id,l1_id,nama FROM komoditas_l2 WHERE id=? LIMIT 1", "i", [$id]);
}

/* =========================
   LOAD LIST
========================= */
$l1_rows = [];
$q1 = mysqli_query($conn, "SELECT id,nama FROM komoditas_l1 ORDER BY nama ASC");
if ($q1) while ($r = mysqli_fetch_assoc($q1)) $l1_rows[] = $r;

$qL2 = mysqli_query($conn, "
  SELECT l2.id, l2.nama, l2.l1_id, l1.nama AS kategori
  FROM komoditas_l2 l2
  JOIN komoditas_l1 l1 ON l1.id = l2.l1_id
  ORDER BY l1.nama, l2.nama
");
?>

<!-- SELECT2 -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<style>
  .wrap{max-width:1100px;margin:0 auto;}
  .card{background:#fff;border:1px solid #e6e6e6;border-radius:12px;padding:16px;margin:14px 0;}

  .page-title{font-size:18px;font-weight:700;margin:0 0 14px;}
  .section-title{font-size:16px;font-weight:700;margin:0 0 12px;}

  .row{display:flex;gap:16px;flex-wrap:wrap;align-items:flex-end;}
  .col{flex:1;min-width:250px;}
  .label{display:block;margin-bottom:6px;font-weight:600;}

  .input,.select{
    width:100%;
    padding:10px 12px;
    border:1px solid #cfcfcf;
    border-radius:12px;
    font-size:14px;
    box-sizing:border-box;
  }

  /* ===== FIX SELECT2 (X clear + arrow rapi) ===== */
  .select2-container{ width:100% !important; }

  .select2-container--default .select2-selection--single{
    position:relative !important;
    height:44px !important;
    border:1px solid #cfcfcf !important;
    border-radius:12px !important;
    background:#fff;
    padding:0 !important;
    display:flex !important;
    align-items:center !important;
    box-sizing:border-box;
  }

  .select2-container--default .select2-selection--single .select2-selection__rendered{
    padding-left:12px !important;
    padding-right:70px !important;  /* ruang untuk X + arrow */
    line-height:44px !important;    /* center */
    font-size:14px;
    box-sizing:border-box;
  }

  .select2-container--default .select2-selection--single .select2-selection__placeholder{
    color:#8a8a8a;
  }

  .select2-container--default .select2-selection--single .select2-selection__arrow{
    position:absolute !important;
    right:10px !important;
    top:50% !important;
    transform:translateY(-50%) !important;
    height:auto !important;
  }

  .select2-container--default .select2-selection--single .select2-selection__clear{
    position:absolute !important;
    right:38px !important;
    top:50% !important;
    transform:translateY(-50%) !important;
    margin:0 !important;
    font-size:22px;
    line-height:1 !important;
    color:#000;
  }

  table{width:100%;border-collapse:collapse;}
  th,td{border:1px solid #ddd;padding:10px;text-align:left;}
  th{background:#f6f6f6;}

  .alert-ok{padding:10px;margin:10px 0;background:#e7f8ee;border:1px solid #b9ebc8;}
  .alert-err{padding:10px;margin:10px 0;background:#ffecec;border:1px solid #f5b5b5;}
  .aksi{display:flex;gap:10px;align-items:center;flex-wrap:wrap;}
  .aksi form{display:inline;margin:0;}
  .link-btn{background:none;border:0;padding:0;color:#1f6feb;cursor:pointer;text-decoration:underline;}
</style>

<div class="container wrap">
  <div class="page-title">Input Komoditas</div>

  <!-- KATEGORI -->
  <div class="card">
    <div class="section-title"><?= $editL1 ? 'Edit Kategori' : 'Tambah Kategori' ?></div>

    <?php if ($successL1): ?><div class="alert-ok"><?= esc($successL1) ?></div><?php endif; ?>
    <?php if ($errorL1): ?><div class="alert-err"><?= esc($errorL1) ?></div><?php endif; ?>

    <?php if ($editL1): ?>
      <form method="POST" class="row">
        <input type="hidden" name="edit_l1_id" value="<?= (int)$editL1['id'] ?>">
        <div class="col">
          <label class="label">Nama Kategori</label>
          <input class="input" type="text" name="edit_nama_l1" value="<?= esc($editL1['nama']) ?>" required>
        </div>
        <div class="col" style="display:flex;gap:10px;align-items:flex-end;">
          <button class="btn btn-primary" type="submit" name="update_l1">Update</button>
          <a class="btn btn-secondary" href="input.php">Batal</a>
        </div>
      </form>
    <?php else: ?>
      <form method="POST" class="row">
        <div class="col">
          <label class="label">Nama Kategori</label>
          <input class="input" type="text" name="nama_l1" placeholder="Contoh: Beras" required>
        </div>
        <div style="display:flex;align-items:flex-end;">
          <button class="btn btn-primary" type="submit" name="submit_l1">Tambah</button>
        </div>
      </form>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="section-title">Daftar Kategori</div>
    <table>
      <thead>
        <tr>
          <th style="width:90px;">ID</th>
          <th>Nama</th>
          <th style="width:240px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($l1_rows as $r): ?>
          <tr>
            <td><?= (int)$r['id'] ?></td>
            <td><?= esc($r['nama']) ?></td>
            <td class="aksi">
              <a href="input.php?edit_l1=<?= (int)$r['id'] ?>">Edit</a>
              <form method="POST" onsubmit="return confirm('Hapus kategori ini? (Jika masih ada merk, akan ditolak)');">
                <input type="hidden" name="delete_l1" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="link-btn">Hapus</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (count($l1_rows) === 0): ?>
          <tr><td colspan="3">Belum ada kategori.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- MERK -->
  <div class="card" id="card-merk">
    <div class="section-title"><?= $editL2 ? 'Edit Merk' : 'Tambah Merk' ?></div>

    <?php if ($successL2): ?><div class="alert-ok"><?= esc($successL2) ?></div><?php endif; ?>
    <?php if ($errorL2): ?><div class="alert-err"><?= esc($errorL2) ?></div><?php endif; ?>

    <?php if ($editL2): ?>
      <form method="POST" action="#card-merk" class="row">
        <input type="hidden" name="edit_l2_id" value="<?= (int)$editL2['id'] ?>">

        <div class="col">
          <label class="label">Kategori</label>
          <select class="select js-search-kategori" name="edit_l2_l1_id" required>
            <option value="">-- Pilih Kategori --</option>
            <?php foreach ($l1_rows as $l1): ?>
              <option value="<?= (int)$l1['id'] ?>" <?= ((int)$editL2['l1_id'] === (int)$l1['id']) ? 'selected' : '' ?>>
                <?= esc($l1['nama']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col">
          <label class="label">Nama Merk</label>
          <input class="input" type="text" name="edit_nama_l2" value="<?= esc($editL2['nama']) ?>" required>
        </div>

        <div style="display:flex;gap:10px;align-items:flex-end;">
          <button class="btn btn-primary" type="submit" name="update_l2">Update</button>
          <a class="btn btn-secondary" href="input.php">Batal</a>
        </div>
      </form>
    <?php else: ?>
      <form method="POST" action="#card-merk" class="row">
        <div class="col">
          <label class="label">Kategori</label>
          <select class="select js-search-kategori" name="l1_id" required>
            <option value="">-- Pilih Kategori --</option>
            <?php foreach ($l1_rows as $l1): ?>
              <option value="<?= (int)$l1['id'] ?>"><?= esc($l1['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col">
          <label class="label">Nama Merk</label>
          <input class="input" type="text" name="nama_l2" placeholder="Contoh: Merk A" required>
        </div>

        <div style="display:flex;align-items:flex-end;">
          <button class="btn btn-primary" type="submit" name="submit_l2">Tambah</button>
        </div>
      </form>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="section-title">Daftar Merk</div>
    <table>
      <thead>
        <tr>
          <th style="width:35%;">Kategori</th>
          <th>Merk</th>
          <th style="width:240px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($qL2): ?>
          <?php $currentKategori = null; ?>
          <?php while($row = mysqli_fetch_assoc($qL2)): ?>
            <?php if ($currentKategori !== $row['kategori']): ?>
              <?php $currentKategori = $row['kategori']; ?>
              <tr>
                <td colspan="3" style="background:#f0f6ff;font-weight:700;">
                  <?= esc($currentKategori) ?>
                </td>
              </tr>
            <?php endif; ?>

            <tr>
              <td><?= esc($row['kategori']) ?></td>
              <td><?= esc($row['nama']) ?></td>
              <td class="aksi">
                <a href="input.php?edit_l2=<?= (int)$row['id'] ?>">Edit</a>
                <form method="POST" action="#card-merk" onsubmit="return confirm('Hapus merk ini? Data stok yang memakai merk ini akan menjadi Tanpa Merk.');">
                  <input type="hidden" name="delete_l2" value="<?= (int)$row['id'] ?>">
                  <button type="submit" class="link-btn">Hapus</button>
                </form>
              </td>
            </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="3">Gagal memuat data merk.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

</div>

<script>
  $(document).ready(function () {
    $('.js-search-kategori').select2({
      width: '100%',
      placeholder: 'Pilih Kategori',
      allowClear: true
    });
  });
</script>

<?php if ($successL2 || $errorL2): ?>
<script>
  window.addEventListener("load", function() {
    const el = document.getElementById("card-merk");
    if (el) {
      el.scrollIntoView({ behavior:"smooth", block:"start" });
    }
  });
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>