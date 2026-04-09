<?php
$pageTitle = "Input Konsumsi Bulanan";
require_once __DIR__ . '/../layout/header.php';
require_role(['admin']);
require_once __DIR__ . '/../koneksi.php';

$success = '';
$error = '';
$created_by = (int)($_SESSION['user_id'] ?? 0);

function esc($s): string {
    return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =========================
   LIST SATUAN
========================= */
$SATUAN = [
    "mg","g","kg","ons","lb","ton","kwintal",
    "ml","l","liter","cc","m3",
    "mm","cm","m","km",
    "cm2","m2","ha",
    "kcal","kJ",
    "butir","buah","batang","lembar","bungkus","pak","sachet","dus","kotak",
    "botol","kaleng","jerigen","galon","karung","sak","bal","roll",
    "sendok teh","sendok makan","cangkir","gelas","mangkuk",
    "porsi","ekor","set","unit"
];

/* =========================
   LIST KATEGORI (L1)
========================= */
$KOMODITAS = [];
$qKom = mysqli_query($conn, "SELECT id, nama FROM komoditas_l1 ORDER BY nama ASC");
if ($qKom) {
    while ($row = mysqli_fetch_assoc($qKom)) {
        $KOMODITAS[] = $row;
    }
}

/* =========================
   FILTER BULAN LIST
========================= */
$list_bulan = trim($_GET['list_bulan'] ?? date('Y-m'));
if (!preg_match('/^\d{4}\-\d{2}$/', $list_bulan)) {
    $list_bulan = date('Y-m');
}

/* =========================
   HAPUS DATA
========================= */
if (isset($_GET['del'])) {
    $del_id = (int)$_GET['del'];

    if ($del_id > 0) {
        $sqlDelete = "DELETE FROM konsumsi_bulanan WHERE id = $del_id";
        $okDelete = mysqli_query($conn, $sqlDelete);

        if ($okDelete) {
            $success = "Data konsumsi bulanan berhasil dihapus.";
        } else {
            $error = "Gagal hapus: " . mysqli_error($conn);
        }
    }
}

/* =========================
   MODE EDIT
========================= */
$editRow = null;

if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];

    if ($edit_id > 0) {
        $sqlEdit = "
            SELECT
                kb.*,
                l1.nama AS kategori
            FROM konsumsi_bulanan kb
            LEFT JOIN komoditas_l1 l1
                ON l1.id = kb.komoditas_l1_id
            WHERE kb.id = $edit_id
            LIMIT 1
        ";

        $qEdit = mysqli_query($conn, $sqlEdit);
        $editRow = $qEdit ? mysqli_fetch_assoc($qEdit) : null;
    }
}

/* =========================
   SIMPAN / UPDATE
========================= */
if (isset($_POST['submit_konsumsi_bulanan'])) {
    $bulan = trim($_POST['bulan'] ?? '');
    $komoditas_l1_id = (int)($_POST['komoditas_l1_id'] ?? 0);
    $konsumsi = trim($_POST['konsumsi'] ?? '');
    $satuan = trim($_POST['satuan'] ?? '');
    $edit_id = (int)($_POST['edit_id'] ?? 0);

    if ($bulan === '') {
        $error = "Bulan wajib diisi.";
    } elseif (!preg_match('/^\d{4}\-\d{2}$/', $bulan)) {
        $error = "Format bulan salah (YYYY-MM).";
    } elseif ($komoditas_l1_id <= 0) {
        $error = "Kategori wajib dipilih.";
    } elseif ($konsumsi === '' || !is_numeric($konsumsi)) {
        $error = "Konsumsi harus angka.";
    } elseif ((float)$konsumsi < 0) {
        $error = "Konsumsi tidak boleh minus.";
    } elseif ($satuan === '' || !in_array($satuan, $SATUAN, true)) {
        $error = "Satuan tidak valid.";
    } else {
        $bulan_esc = mysqli_real_escape_string($conn, $bulan);
        $komoditas_val = (int)$komoditas_l1_id;
        $konsumsi_val = (float)$konsumsi;
        $satuan_esc = mysqli_real_escape_string($conn, $satuan);

        if ($edit_id > 0) {
            $sqlCekDuplikat = "
                SELECT id
                FROM konsumsi_bulanan
                WHERE bulan = '$bulan_esc'
                  AND komoditas_l1_id = $komoditas_val
                  AND id <> $edit_id
                LIMIT 1
            ";
            $qCekDuplikat = mysqli_query($conn, $sqlCekDuplikat);

            if ($qCekDuplikat && mysqli_num_rows($qCekDuplikat) > 0) {
                $error = "Data bulan dan kategori tersebut sudah ada.";
            } else {
                $sqlUpdate = "
                    UPDATE konsumsi_bulanan
                    SET
                        bulan = '$bulan_esc',
                        komoditas_l1_id = $komoditas_val,
                        konsumsi = $konsumsi_val,
                        satuan = '$satuan_esc'
                    WHERE id = $edit_id
                ";

                $okUpdate = mysqli_query($conn, $sqlUpdate);

                if ($okUpdate) {
                    $success = "Data konsumsi bulanan berhasil diupdate.";
                    $editRow = null;
                } else {
                    $error = "Gagal update: " . mysqli_error($conn);
                }
            }
        } else {
            $sqlCek = "
                SELECT id
                FROM konsumsi_bulanan
                WHERE bulan = '$bulan_esc'
                  AND komoditas_l1_id = $komoditas_val
                LIMIT 1
            ";
            $qCek = mysqli_query($conn, $sqlCek);

            if ($qCek && mysqli_num_rows($qCek) > 0) {
                $rowCek = mysqli_fetch_assoc($qCek);
                $existing_id = (int)$rowCek['id'];

                $sqlUpdateExisting = "
                    UPDATE konsumsi_bulanan
                    SET
                        konsumsi = $konsumsi_val,
                        satuan = '$satuan_esc'
                    WHERE id = $existing_id
                ";

                $okUpdateExisting = mysqli_query($conn, $sqlUpdateExisting);

                if ($okUpdateExisting) {
                    $success = "Data bulan $bulan dan kategori tersebut sudah ada, berhasil diupdate.";
                } else {
                    $error = "Gagal update: " . mysqli_error($conn);
                }
            } else {
                $created_by_sql = $created_by > 0 ? (string)$created_by : "NULL";

                $sqlInsert = "
                    INSERT INTO konsumsi_bulanan (
                        bulan,
                        komoditas_l1_id,
                        konsumsi,
                        satuan,
                        created_by
                    ) VALUES (
                        '$bulan_esc',
                        $komoditas_val,
                        $konsumsi_val,
                        '$satuan_esc',
                        $created_by_sql
                    )
                ";

                $okInsert = mysqli_query($conn, $sqlInsert);

                if ($okInsert) {
                    $success = "Data konsumsi bulanan berhasil disimpan.";
                } else {
                    $error = "Gagal simpan: " . mysqli_error($conn);
                }
            }
        }
    }
}

/* =========================
   DATA LIST
========================= */
$list_bulan_esc = mysqli_real_escape_string($conn, $list_bulan);

$sqlList = "
    SELECT
        kb.*,
        l1.nama AS kategori
    FROM konsumsi_bulanan kb
    LEFT JOIN komoditas_l1 l1
        ON l1.id = kb.komoditas_l1_id
    WHERE kb.bulan = '$list_bulan_esc'
    ORDER BY l1.nama ASC
    LIMIT 200
";
$qList = mysqli_query($conn, $sqlList);

/* =========================
   GRAND TOTAL
========================= */
$sqlGrandTotal = "
    SELECT SUM(konsumsi) AS grand_total
    FROM konsumsi_bulanan
    WHERE bulan = '$list_bulan_esc'
";
$qGrandTotal = mysqli_query($conn, $sqlGrandTotal);
$grandTotal = 0;
if ($qGrandTotal) {
    $rowGrand = mysqli_fetch_assoc($qGrandTotal);
    $grandTotal = (float)($rowGrand['grand_total'] ?? 0);
}

/* =========================
   DEFAULT VALUE FORM
========================= */
$selectedKomoditasId = (int)($editRow['komoditas_l1_id'] ?? ($_POST['komoditas_l1_id'] ?? 0));
$selectedKomoditasNama = '';

foreach ($KOMODITAS as $kom) {
    if ((int)$kom['id'] === $selectedKomoditasId) {
        $selectedKomoditasNama = $kom['nama'];
        break;
    }
}

$selectedSatuan = $editRow['satuan'] ?? ($_POST['satuan'] ?? '');
$selectedBulan = $editRow['bulan'] ?? ($_POST['bulan'] ?? date('Y-m'));
$selectedKonsumsi = $editRow['konsumsi'] ?? ($_POST['konsumsi'] ?? '');
?>

<style>
  .konsumsi-page * { box-sizing: border-box; }

  .konsumsi-page .wrap {
    max-width: 1150px;
    margin: 0 auto;
    padding: 0 20px;
  }

  .konsumsi-page .card {
    background: #fff;
    border: 1px solid #e6e6e6;
    border-radius: 12px;
    padding: 24px;
    margin: 14px 0;
    box-shadow: 0 2px 10px rgba(0,0,0,0.04);
  }

  .konsumsi-page .rowx {
    display: flex;
    flex-wrap: wrap;
    gap: 24px;
    align-items: flex-end;
  }

  .konsumsi-page .colx {
    flex: 1 1 240px;
    min-width: 240px;
  }

  .konsumsi-page .label {
    display: block;
    margin-bottom: 8px;
    font-weight: 700;
  }

  .konsumsi-page .input,
  .konsumsi-page .dropdown-selected,
  .konsumsi-page .dropdown-search {
    width: 100%;
    height: 52px;
    padding: 12px 14px;
    border: 1px solid #cfcfcf;
    border-radius: 12px;
    background: #fff;
    font-size: 16px;
    line-height: 1.2;
  }

  .konsumsi-page .dropdown-custom {
    position: relative;
  }

  .konsumsi-page .dropdown-selected {
    cursor: pointer;
    user-select: none;
    display: flex;
    align-items: center;
  }

  .konsumsi-page .dropdown-menu {
    display: none;
    position: absolute;
    left: 0;
    right: 0;
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 12px;
    margin-top: 6px;
    box-shadow: 0 8px 20px rgba(0,0,0,0.08);
    z-index: 9999;
    overflow: hidden;
  }

  .konsumsi-page .dropdown-search {
    width: calc(100% - 20px);
    margin: 10px;
  }

  .konsumsi-page .dropdown-list {
    max-height: 220px;
    overflow: auto;
    padding: 6px 0;
  }

  .konsumsi-page .dropdown-item {
    padding: 10px 14px;
    cursor: pointer;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .konsumsi-page .dropdown-item:hover {
    background: #f3f6ff;
  }

  .konsumsi-page .btn {
    height: 52px;
    padding: 0 18px;
    border: 0;
    border-radius: 12px;
    background: #1f6feb;
    color: #fff;
    font-weight: 700;
    cursor: pointer;
  }

  .konsumsi-page .btn-secondary {
    background: #eef4ff;
    color: #1f6feb;
    border: 1px solid #c9dafc;
  }

  .konsumsi-page .toolbar {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 14px;
  }

  .konsumsi-page table {
    width: 100%;
    border-collapse: collapse;
  }

  .konsumsi-page th,
  .konsumsi-page td {
    border: 1px solid #ddd;
    padding: 10px;
    text-align: left;
  }

  .konsumsi-page th {
    background: #f6f6f6;
    font-weight: 700;
  }

  .konsumsi-page .ok {
    padding: 12px;
    margin: 10px 0;
    background: #e7f8ee;
    border: 1px solid #b9ebc8;
    border-radius: 10px;
  }

  .konsumsi-page .err {
    padding: 12px;
    margin: 10px 0;
    background: #ffecec;
    border: 1px solid #f5b5b5;
    border-radius: 10px;
  }

  .konsumsi-page .aksi a {
    margin-right: 10px;
  }

  .konsumsi-page .summary-box {
    display: inline-block;
    padding: 14px 18px;
    border-radius: 12px;
    background: #f8fbff;
    border: 1px solid #dbeafe;
    margin-bottom: 16px;
    font-weight: 700;
  }

  @media (max-width: 900px) {
    .konsumsi-page .wrap { padding: 0 12px; }
    .konsumsi-page .card { padding: 16px; }
    .konsumsi-page .rowx { gap: 14px; }
    .konsumsi-page .colx { min-width: 100%; }
  }
</style>

<div class="konsumsi-page">
  <div class="container wrap">
    <h2>Input Konsumsi Bulanan</h2>

    <?php if ($success): ?>
      <div class="ok"><?= esc($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="err"><?= esc($error) ?></div>
    <?php endif; ?>

    <div class="card">
      <form method="POST" id="konsumsiBulananForm">
        <input type="hidden" name="edit_id" value="<?= (int)($editRow['id'] ?? 0) ?>">

        <div class="rowx">
          <div class="colx">
            <label class="label">Bulan</label>
            <input
              class="input"
              type="month"
              name="bulan"
              value="<?= esc($selectedBulan) ?>"
              required
            >
          </div>

          <div class="colx">
            <label class="label">Kategori / Komoditas (L1)</label>

            <div class="dropdown-custom" id="konsumsiKomoditasDropdown">
              <div class="dropdown-selected" id="konsumsiKomoditasSelected">
                <?= esc($selectedKomoditasNama !== '' ? $selectedKomoditasNama : '-- Pilih Kategori --') ?>
              </div>

              <div class="dropdown-menu" id="konsumsiKomoditasMenu">
                <input
                  type="text"
                  class="dropdown-search"
                  id="konsumsiKomoditasSearch"
                  placeholder="Cari kategori..."
                >
                <div class="dropdown-list" id="konsumsiKomoditasList">
                  <?php foreach ($KOMODITAS as $kom): ?>
                    <div class="dropdown-item" data-value="<?= (int)$kom['id'] ?>">
                      <?= esc($kom['nama']) ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>

            <input
              type="hidden"
              name="komoditas_l1_id"
              id="konsumsiKomoditasInput"
              value="<?= (int)$selectedKomoditasId ?>"
              required
            >
          </div>

          <div class="colx">
            <label class="label">Konsumsi Per Bulan</label>
            <input
              class="input"
              type="number"
              step="0.01"
              min="0"
              name="konsumsi"
              value="<?= esc($selectedKonsumsi) ?>"
              placeholder="Masukkan konsumsi per bulan"
              required
            >
          </div>

          <div class="colx">
            <label class="label">Satuan</label>

            <div class="dropdown-custom" id="konsumsiSatuanDropdown">
              <div class="dropdown-selected" id="konsumsiSatuanSelected">
                <?= esc($selectedSatuan !== '' ? $selectedSatuan : '-- Pilih Satuan --') ?>
              </div>

              <div class="dropdown-menu" id="konsumsiSatuanMenu">
                <input
                  type="text"
                  class="dropdown-search"
                  id="konsumsiSatuanSearch"
                  placeholder="Cari satuan..."
                >
                <div class="dropdown-list" id="konsumsiSatuanList">
                  <?php foreach ($SATUAN as $satuan): ?>
                    <div class="dropdown-item" data-value="<?= esc($satuan) ?>">
                      <?= esc($satuan) ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>

            <input
              type="hidden"
              name="satuan"
              id="konsumsiSatuanInput"
              value="<?= esc($selectedSatuan) ?>"
              required
            >
          </div>
        </div>

        <div style="margin-top:12px;">
          <button class="btn" type="submit" name="submit_konsumsi_bulanan">
            <?= $editRow ? 'Update' : 'Simpan' ?>
          </button>

          <?php if ($editRow): ?>
            <a href="./input_bulanan.php" class="btn btn-secondary" style="text-decoration:none;display:inline-flex;align-items:center;margin-left:8px;">
              Batal
            </a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <div class="card">
      <div class="toolbar">
        <h3 style="margin:0;">Data Konsumsi Bulanan</h3>

        <form method="GET" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
          <div>
            <label class="label">Tampilkan Bulan</label>
            <input class="input" type="month" name="list_bulan" value="<?= esc($list_bulan) ?>">
          </div>
          <div>
            <button class="btn btn-secondary" type="submit">Filter</button>
          </div>
        </form>
      </div>

      <div class="summary-box">
        Total konsumsi bulan <?= esc($list_bulan) ?>: <?= esc(number_format($grandTotal, 2, ',', '.')) ?>
      </div>

      <table>
        <thead>
          <tr>
            <th>No</th>
            <th>Kategori</th>
            <th>Konsumsi Per Bulan</th>
            <th>Satuan</th>
            <th style="width:180px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($qList && mysqli_num_rows($qList) > 0): ?>
            <?php $no = 1; ?>
            <?php while ($r = mysqli_fetch_assoc($qList)): ?>
              <tr>
                <td><?= $no++ ?></td>
                <td><?= esc($r['kategori'] ?? '-') ?></td>
                <td><?= esc(number_format((float)$r['konsumsi'], 2, ',', '.')) ?></td>
                <td><?= esc($r['satuan']) ?></td>
                <td class="aksi">
                  <a href="?edit=<?= (int)$r['id'] ?>&list_bulan=<?= esc($list_bulan) ?>">Edit</a>
                  <a href="?del=<?= (int)$r['id'] ?>&list_bulan=<?= esc($list_bulan) ?>" onclick="return confirm('Hapus data ini?')">Hapus</a>
                </td>
              </tr>
            <?php endwhile; ?>
          <?php else: ?>
            <tr>
              <td colspan="5" style="text-align:center;">Belum ada data konsumsi pada bulan ini.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const komDropdown = document.getElementById('konsumsiKomoditasDropdown');
  const komSelected = document.getElementById('konsumsiKomoditasSelected');
  const komMenu = document.getElementById('konsumsiKomoditasMenu');
  const komSearch = document.getElementById('konsumsiKomoditasSearch');
  const komItems = Array.from(document.querySelectorAll('#konsumsiKomoditasList .dropdown-item'));
  const komInput = document.getElementById('konsumsiKomoditasInput');

  const satuanDropdown = document.getElementById('konsumsiSatuanDropdown');
  const satuanSelected = document.getElementById('konsumsiSatuanSelected');
  const satuanMenu = document.getElementById('konsumsiSatuanMenu');
  const satuanSearch = document.getElementById('konsumsiSatuanSearch');
  const satuanItems = Array.from(document.querySelectorAll('#konsumsiSatuanList .dropdown-item'));
  const satuanInput = document.getElementById('konsumsiSatuanInput');

  function openMenu(menu, search, items) {
    menu.style.display = 'block';
    search.value = '';
    items.forEach(item => item.style.display = 'block');
    setTimeout(() => search.focus(), 0);
  }

  function closeMenu(menu) {
    menu.style.display = 'none';
  }

  function filterItems(keyword, items) {
    items.forEach(item => {
      item.style.display = item.textContent.toLowerCase().includes(keyword) ? 'block' : 'none';
    });
  }

  komSelected.addEventListener('click', function (e) {
    e.stopPropagation();
    if (komMenu.style.display === 'block') {
      closeMenu(komMenu);
    } else {
      openMenu(komMenu, komSearch, komItems);
    }
  });

  komItems.forEach(item => {
    item.addEventListener('click', function () {
      komSelected.textContent = this.textContent.trim();
      komInput.value = this.dataset.value;
      closeMenu(komMenu);
    });
  });

  komSearch.addEventListener('input', function () {
    filterItems(this.value.toLowerCase(), komItems);
  });

  satuanSelected.addEventListener('click', function (e) {
    e.stopPropagation();
    if (satuanMenu.style.display === 'block') {
      closeMenu(satuanMenu);
    } else {
      openMenu(satuanMenu, satuanSearch, satuanItems);
    }
  });

  satuanItems.forEach(item => {
    item.addEventListener('click', function () {
      satuanSelected.textContent = this.textContent.trim();
      satuanInput.value = this.dataset.value;
      closeMenu(satuanMenu);
    });
  });

  satuanSearch.addEventListener('input', function () {
    filterItems(this.value.toLowerCase(), satuanItems);
  });

  document.addEventListener('click', function (e) {
    if (!komDropdown.contains(e.target)) {
      closeMenu(komMenu);
    }
    if (!satuanDropdown.contains(e.target)) {
      closeMenu(satuanMenu);
    }
  });

  document.getElementById('konsumsiBulananForm').addEventListener('submit', function (e) {
    if (!komInput.value || parseInt(komInput.value, 10) <= 0) {
      alert('Pilih kategori dulu.');
      e.preventDefault();
      return;
    }

    if (!satuanInput.value) {
      alert('Pilih satuan dulu.');
      e.preventDefault();
    }
  });
});
</script>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>