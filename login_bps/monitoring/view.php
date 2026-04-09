<?php
// ==========================
// AUTH (SEBELUM OUTPUT HTML)
// ==========================
require_once __DIR__ . '/../auth.php';
require_login('../index.php');
require_role(['admin','operator','user']);

$pageTitle = "Monitoring Stok Bulanan";
require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../layout/header.php';

function esc($s){
  return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8');
}

// ==========================
// SESSION
// ==========================
$user_id   = (int)($_SESSION['user_id'] ?? 0);
$user_role = (string)($_SESSION['role'] ?? '');

// ==========================
// BATAS MONTH PICKER
// ==========================
$qMinMonth = mysqli_query($conn, "
  SELECT DATE_FORMAT(MIN(tanggal), '%Y-%m') AS min_bulan
  FROM stok_harian
");
$rowMinMonth = $qMinMonth ? mysqli_fetch_assoc($qMinMonth) : null;

$minMonth = !empty($rowMinMonth['min_bulan'])
  ? $rowMinMonth['min_bulan']
  : date('Y-m', strtotime('-20 years'));

$maxMonth = date('Y-m', strtotime('+20 years'));

// ==========================
// INPUT FILTER (GET)
// ==========================
$bulan = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
  $bulan = date('Y-m');
}

$komoditas_l1_id = (int)($_GET['komoditas_l1_id'] ?? 0);

$awal_bulan  = $bulan . "-01";
$daysInMonth = (int)date('t', strtotime($awal_bulan));
$akhir_bulan = $bulan . "-" . str_pad((string)$daysInMonth, 2, "0", STR_PAD_LEFT);

// ==========================
// FILTER TANGGAL HARIAN
// ==========================
$start_day_sel = (int)($_GET['start_day'] ?? 0);
$end_day_sel   = (int)($_GET['end_day'] ?? 0);

if ($start_day_sel < 1 || $start_day_sel > 31) $start_day_sel = 0;
if ($end_day_sel < 1 || $end_day_sel > 31) $end_day_sel = 0;

if ($start_day_sel === 0 && $end_day_sel === 0) {
  $start_day_sel = 1;
  $end_day_sel   = $daysInMonth;
}

if ($start_day_sel > 0 && $end_day_sel === 0) $end_day_sel = $start_day_sel;
if ($end_day_sel > 0 && $start_day_sel === 0) $start_day_sel = $end_day_sel;

$start_day_sel = max(1, min($daysInMonth, $start_day_sel));
$end_day_sel   = max(1, min($daysInMonth, $end_day_sel));

if ($start_day_sel > $end_day_sel) {
  $tmp = $start_day_sel;
  $start_day_sel = $end_day_sel;
  $end_day_sel   = $tmp;
}

$range_start = $bulan . "-" . str_pad((string)$start_day_sel, 2, "0", STR_PAD_LEFT);
$range_end   = $bulan . "-" . str_pad((string)$end_day_sel, 2, "0", STR_PAD_LEFT);

$start_day = $start_day_sel;
$end_day   = $end_day_sel;

// ==========================
// MODE TAMPILAN
// ==========================
$mode = $_GET['mode'] ?? 'all';
$allowed_modes = ['all','ringkas','awal_akhir','awal','akhir','harian'];
if (!in_array($mode, $allowed_modes, true)) $mode = 'all';

switch ($mode) {
  case 'ringkas':
    $show_konsumsi_bulanan = 1;
    $show_konsumsi_harian  = 1;
    $show_awal = 1;
    $show_harian = 0;
    $show_akhir = 1;
    break;
  case 'awal_akhir':
    $show_konsumsi_bulanan = 0;
    $show_konsumsi_harian  = 0;
    $show_awal = 1;
    $show_harian = 0;
    $show_akhir = 1;
    break;
  case 'awal':
    $show_konsumsi_bulanan = 0;
    $show_konsumsi_harian  = 0;
    $show_awal = 1;
    $show_harian = 0;
    $show_akhir = 0;
    break;
  case 'akhir':
    $show_konsumsi_bulanan = 0;
    $show_konsumsi_harian  = 0;
    $show_awal = 0;
    $show_harian = 0;
    $show_akhir = 1;
    break;
  case 'harian':
    $show_konsumsi_bulanan = 1;
    $show_konsumsi_harian  = 1;
    $show_awal = 1;
    $show_harian = 1;
    $show_akhir = 1;
    break;
  case 'all':
  default:
    $show_konsumsi_bulanan = 1;
    $show_konsumsi_harian  = 1;
    $show_awal = 1;
    $show_harian = 1;
    $show_akhir = 1;
    break;
}

// ==========================
// LIST KOMODITAS
// ==========================
$L1 = [];
$qL1 = mysqli_query($conn, "SELECT id, nama FROM komoditas_l1 ORDER BY nama ASC");
if ($qL1) {
  while ($r = mysqli_fetch_assoc($qL1)) {
    $L1[] = $r;
  }
}

// ==========================
// FILTER QUERY
// ==========================
$whereKom = "";
if ($komoditas_l1_id > 0) {
  $whereKom = " AND l1.id = " . (int)$komoditas_l1_id . " ";
}

$awal_bulan_esc  = mysqli_real_escape_string($conn, $awal_bulan);
$akhir_bulan_esc = mysqli_real_escape_string($conn, $akhir_bulan);
$bulan_esc       = mysqli_real_escape_string($conn, $bulan);

// ==========================
// QUERY UTAMA
// ==========================
$query = "
SELECT
  l1.id AS l1_id,
  l1.nama AS kategori,

  MAX(kb.id) AS kb_id,
  MAX(sh.id) AS sh_id,

  COALESCE(MAX(kb.konsumsi), 0) AS konsumsi_bulanan,
  COALESCE(MAX(kb.satuan), '')  AS satuan_bulanan,

  SUM(CASE WHEN DAY(sh.tanggal)=1 THEN sh.stok_akhir ELSE 0 END) AS stok_awal_tgl1,

  (
    SELECT SUM(sp.stok_akhir)
    FROM stok_harian sp
    WHERE sp.l1_id = l1.id
      AND sp.tanggal = (
        SELECT MAX(sp2.tanggal)
        FROM stok_harian sp2
        WHERE sp2.l1_id = l1.id
          AND sp2.tanggal < '$awal_bulan_esc'
      )
  ) AS stok_akhir_bulan_lalu,

  SUM(sh.stok_akhir) AS stok_akhir_total_bulan,

  SUM(CASE WHEN DAY(sh.tanggal)=1  THEN sh.stok_akhir ELSE 0 END) AS d1,
  SUM(CASE WHEN DAY(sh.tanggal)=2  THEN sh.stok_akhir ELSE 0 END) AS d2,
  SUM(CASE WHEN DAY(sh.tanggal)=3  THEN sh.stok_akhir ELSE 0 END) AS d3,
  SUM(CASE WHEN DAY(sh.tanggal)=4  THEN sh.stok_akhir ELSE 0 END) AS d4,
  SUM(CASE WHEN DAY(sh.tanggal)=5  THEN sh.stok_akhir ELSE 0 END) AS d5,
  SUM(CASE WHEN DAY(sh.tanggal)=6  THEN sh.stok_akhir ELSE 0 END) AS d6,
  SUM(CASE WHEN DAY(sh.tanggal)=7  THEN sh.stok_akhir ELSE 0 END) AS d7,
  SUM(CASE WHEN DAY(sh.tanggal)=8  THEN sh.stok_akhir ELSE 0 END) AS d8,
  SUM(CASE WHEN DAY(sh.tanggal)=9  THEN sh.stok_akhir ELSE 0 END) AS d9,
  SUM(CASE WHEN DAY(sh.tanggal)=10 THEN sh.stok_akhir ELSE 0 END) AS d10,
  SUM(CASE WHEN DAY(sh.tanggal)=11 THEN sh.stok_akhir ELSE 0 END) AS d11,
  SUM(CASE WHEN DAY(sh.tanggal)=12 THEN sh.stok_akhir ELSE 0 END) AS d12,
  SUM(CASE WHEN DAY(sh.tanggal)=13 THEN sh.stok_akhir ELSE 0 END) AS d13,
  SUM(CASE WHEN DAY(sh.tanggal)=14 THEN sh.stok_akhir ELSE 0 END) AS d14,
  SUM(CASE WHEN DAY(sh.tanggal)=15 THEN sh.stok_akhir ELSE 0 END) AS d15,
  SUM(CASE WHEN DAY(sh.tanggal)=16 THEN sh.stok_akhir ELSE 0 END) AS d16,
  SUM(CASE WHEN DAY(sh.tanggal)=17 THEN sh.stok_akhir ELSE 0 END) AS d17,
  SUM(CASE WHEN DAY(sh.tanggal)=18 THEN sh.stok_akhir ELSE 0 END) AS d18,
  SUM(CASE WHEN DAY(sh.tanggal)=19 THEN sh.stok_akhir ELSE 0 END) AS d19,
  SUM(CASE WHEN DAY(sh.tanggal)=20 THEN sh.stok_akhir ELSE 0 END) AS d20,
  SUM(CASE WHEN DAY(sh.tanggal)=21 THEN sh.stok_akhir ELSE 0 END) AS d21,
  SUM(CASE WHEN DAY(sh.tanggal)=22 THEN sh.stok_akhir ELSE 0 END) AS d22,
  SUM(CASE WHEN DAY(sh.tanggal)=23 THEN sh.stok_akhir ELSE 0 END) AS d23,
  SUM(CASE WHEN DAY(sh.tanggal)=24 THEN sh.stok_akhir ELSE 0 END) AS d24,
  SUM(CASE WHEN DAY(sh.tanggal)=25 THEN sh.stok_akhir ELSE 0 END) AS d25,
  SUM(CASE WHEN DAY(sh.tanggal)=26 THEN sh.stok_akhir ELSE 0 END) AS d26,
  SUM(CASE WHEN DAY(sh.tanggal)=27 THEN sh.stok_akhir ELSE 0 END) AS d27,
  SUM(CASE WHEN DAY(sh.tanggal)=28 THEN sh.stok_akhir ELSE 0 END) AS d28,
  SUM(CASE WHEN DAY(sh.tanggal)=29 THEN sh.stok_akhir ELSE 0 END) AS d29,
  SUM(CASE WHEN DAY(sh.tanggal)=30 THEN sh.stok_akhir ELSE 0 END) AS d30,
  SUM(CASE WHEN DAY(sh.tanggal)=31 THEN sh.stok_akhir ELSE 0 END) AS d31

FROM komoditas_l1 l1

LEFT JOIN stok_harian sh
  ON sh.l1_id = l1.id
 AND sh.tanggal BETWEEN '$awal_bulan_esc' AND '$akhir_bulan_esc'

LEFT JOIN konsumsi_bulanan kb
  ON kb.komoditas_l1_id = l1.id
 AND kb.bulan = '$bulan_esc'

WHERE 1=1
  $whereKom

GROUP BY l1.id, l1.nama
HAVING
  COUNT(DISTINCT kb.id) > 0
  OR COUNT(DISTINCT sh.id) > 0
ORDER BY l1.nama ASC
";

$res = mysqli_query($conn, $query);
if (!$res) {
  echo '<div style="padding:16px;border:1px solid #f00;background:#fff0f0;border-radius:10px;margin:16px;">
          <b>Query Error:</b><br>'.esc(mysqli_error($conn)).'
        </div>';
}

// ==========================
// DATA TABEL + CHART
// ==========================
$rowsData = [];
$chartData = [];
$komoditasMeta = [];

if ($res && mysqli_num_rows($res) > 0) {
  while ($row = mysqli_fetch_assoc($res)) {

    $stokDays = [];
    for ($d = 1; $d <= 31; $d++) {
      $key = 'd' . $d;
      $stokDays[$d] = (isset($row[$key]) && $row[$key] !== '' && $row[$key] !== null)
        ? (int)$row[$key]
        : null;
    }

    $konsumsiBulanan = isset($row['konsumsi_bulanan']) ? (float)$row['konsumsi_bulanan'] : 0;
    $konsumsiHarianAuto = ($daysInMonth > 0) ? round($konsumsiBulanan / $daysInMonth, 2) : 0;

    $stok_awal_tgl1 = isset($row['stok_awal_tgl1']) ? (int)$row['stok_awal_tgl1'] : 0;
    $stok_akhir_bulan_lalu = isset($row['stok_akhir_bulan_lalu']) ? (int)$row['stok_akhir_bulan_lalu'] : 0;
    $stok_akhir_total_bulan = isset($row['stok_akhir_total_bulan']) ? (int)$row['stok_akhir_total_bulan'] : 0;

    $stok_awal_final = ($stok_awal_tgl1 > 0) ? $stok_awal_tgl1 : $stok_akhir_bulan_lalu;
    $stok_akhir_final = $stok_akhir_total_bulan;

    $row['stok_awal_final']      = (int)$stok_awal_final;
    $row['stok_akhir_final']     = (int)$stok_akhir_final;
    $row['stok_days']            = $stokDays;
    $row['konsumsi_harian_auto'] = $konsumsiHarianAuto;

    $rowsData[] = $row;

    $l1id = (int)$row['l1_id'];
    $komoditasMeta[$l1id] = (string)$row['kategori'];
    $chartData[$l1id] = [
      'kategori' => (string)$row['kategori'],
      'days'     => $stokDays
    ];
  }
}

// ==========================
// HELPER TAMPIL
// ==========================
function tampilKonsumsi($v){
  if (!isset($v) || $v === '' || $v === null) {
    return '<span style="font-weight:400;">&minus;</span>';
  }
  return esc(number_format((float)$v, 2, ',', '.'));
}

function tampilKonsumsiAtauMinus($v){
  if (!isset($v) || $v === '' || $v === null || (float)$v == 0) {
    return '<span style="font-weight:400;">&minus;</span>';
  }
  return esc(number_format((float)$v, 2, ',', '.'));
}

function tampilStok($v){
  if (!isset($v) || $v === '' || $v === null) {
    return '<span style="font-weight:400;">&minus;</span>';
  }
  return esc(number_format((int)$v, 0, ',', '.'));
}

function tampilStokAtauMinus($v){
  if (!isset($v) || $v === '' || $v === null || (int)$v === 0) {
    return '<span style="font-weight:400;">&minus;</span>';
  }
  return esc(number_format((int)$v, 0, ',', '.'));
}

function tampilText($v){
  if (!isset($v) || $v === '' || $v === null) {
    return '<span style="font-weight:400;">&minus;</span>';
  }
  return esc($v);
}

// ==========================
// COLSPAN
// ==========================
$stokHarianCols = $show_harian ? (($end_day - $start_day) + 1) : 0;

$totalCols = 1
  + 1
  + ($show_konsumsi_bulanan ? 1 : 0)
  + ($show_konsumsi_harian ? 1 : 0)
  + ($show_awal ? 1 : 0)
  + ($show_harian ? $stokHarianCols : 0)
  + ($show_akhir ? 1 : 0);
?>

<style>
  :root{--blue:#3d8fd9;--line:rgba(17,24,39,.18);}
  .container{max-width:100% !important;width:100% !important;}
  .stok-wrap{width:90%;max-width:90%;margin:0;padding:20px 30px;}

  .charts-outside{ margin:0 0 18px 0; }
  .charts-grid{ display:grid; grid-template-columns:1fr 1fr; gap:16px; }
  @media (max-width:1000px){ .charts-grid{grid-template-columns:1fr;} }

  .chart-card{ background:#fff; border-radius:16px; padding:18px; box-shadow:none; border:none; }
  .chart-head{ display:flex; align-items:end; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:10px; }
  .chart-title{font-weight:900;color:#0f172a;}
  .chart-note{margin:6px 0 0;font-size:12px;color:#334155;}
  .chart-filters select{
    height:40px;padding:8px 10px;border:1px solid rgba(17,24,39,.22);
    border-radius:12px;background:#fff;outline:none;font-weight:700;
  }
  .chart-canvas-wrap{height:260px;}
  canvas{max-width:100%;}

  .stok-card{
    width:100%;
    background:#fff;
    border:3px solid #4aa3ff;
    border-radius:16px;
    padding:24px;
    box-shadow:0 10px 30px rgba(0,0,0,.08);
  }

  .stok-toolbar{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin-bottom:12px;
    position:relative;
  }

  .btn-filter{
    background:var(--blue);
    color:#fff;
    border:0;
    padding:10px 16px;
    border-radius:12px;
    font-weight:800;
    cursor:pointer;
  }

  .search-wrap{
    width:min(520px,100%);
    display:flex;
    align-items:center;
    gap:10px;
    background:var(--blue);
    padding:9px 12px;
    border-radius:12px;
  }

  .search-wrap input{
    width:100%;
    border:0;
    outline:none;
    background:transparent;
    color:#fff;
    font-weight:700;
  }

  .search-wrap input::placeholder{color:rgba(255,255,255,.95);}

  .filter-pop{
    position:absolute;
    top:56px;
    left:0;
    width:min(900px, 92vw);
    background:#fff;
    border:1px solid rgba(17,24,39,.16);
    border-radius:14px;
    box-shadow:0 18px 40px rgba(0,0,0,.14);
    padding:14px;
    display:none;
    z-index:50;
  }

  .filter-pop.open{display:block;}
  .filter-pop-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:start;}
  @media (max-width:760px){ .filter-pop-grid{grid-template-columns:1fr;} }

  .fg{display:flex;flex-direction:column;gap:8px;}
  .fg label{font-weight:900;color:#0f172a;}
  .fg select,.fg input[type="month"]{
    height:44px;
    padding:10px 12px;
    border:1px solid rgba(17,24,39,.25);
    border-radius:12px;
    background:#fff;
    outline:none;
  }

  .fg .hint{margin:0;font-size:12px;color:#334155;min-height:16px;}
  .filter-pop-grid .fg-full{grid-column:1 / -1;}
  .pop-actions{grid-column:1/-1;display:flex;gap:10px;justify-content:flex-start;margin-top:6px;}
  .btn-apply{height:44px;padding:0 18px;border:0;border-radius:12px;background:#2f7fc7;color:#fff;font-weight:900;cursor:pointer;}
  .btn-cancel{height:44px;padding:0 18px;border:1px solid rgba(17,24,39,.25);border-radius:12px;background:#fff;color:#0f172a;font-weight:900;cursor:pointer;}

  .table-shell{width:100%;overflow:auto;border-radius:14px;border:1px solid rgba(17,24,39,.15);}
  table.stok{width:100%;border-collapse:collapse;background:#fff;min-width:2200px;}
  table.stok th,table.stok td{border:1px solid var(--line);padding:8px 10px;font-size:14px;white-space:nowrap;}
  table.stok thead th{background:var(--blue);color:#fff;font-weight:600;text-align:center;}

  .col-komoditas{min-width:260px;text-align:left;}
  .col-satuan{min-width:100px;text-align:center;}
  .col-konsumsi{min-width:160px;text-align:center;}
  .col-awal{min-width:140px;text-align:right;}
  .col-akhir{min-width:140px;text-align:right;}
</style>

<div class="stok-wrap">

  <div class="charts-outside">
    <div class="charts-grid">

      <div class="chart-card">
        <div class="chart-head">
          <div>
            <div class="chart-title">Δ Total Stok per Hari (per Kategori)</div>
            <div class="chart-note">Δ = total stok hari ini − total stok hari sebelumnya per kategori.</div>
          </div>
          <div class="chart-filters">
            <select id="chartKomoditasDelta"></select>
          </div>
        </div>
        <div class="chart-canvas-wrap">
          <canvas id="deltaKomoditasChart"></canvas>
        </div>
      </div>

      <div class="chart-card">
        <div class="chart-head">
          <div>
            <div class="chart-title">Stok Awal vs Stok Akhir (Semua Kategori)</div>
            <div class="chart-note">Stok awal = tgl 1 atau stok akhir bulan sebelumnya. Stok akhir = total stok selama 1 bulan.</div>
          </div>
        </div>
        <div class="chart-canvas-wrap">
          <canvas id="awalAkhirKomoditasChart"></canvas>
        </div>
      </div>

    </div>
  </div>

  <div class="stok-card">

    <div class="stok-toolbar">
      <button class="btn-filter" type="button" id="btnFilter">Filter</button>

      <div class="filter-pop" id="filterPop">
        <form method="get" id="filterForm">
          <div class="filter-pop-grid">

            <div class="fg fg-full">
              <label>Bulan</label>
              <input type="month" name="bulan" id="bulanSelect"
                     value="<?= esc($bulan) ?>"
                     min="<?= esc($minMonth) ?>"
                     max="<?= esc($maxMonth) ?>">
              <div class="hint">Bisa pilih dari bulan paling awal data stok sampai 20 tahun ke depan.</div>
            </div>

            <div class="fg">
              <label>Dari Tanggal</label>
              <select name="start_day" id="startDaySelect">
                <?php for($d = 1; $d <= $daysInMonth; $d++){ ?>
                  <option value="<?= $d ?>" <?= ($d === $start_day_sel) ? 'selected' : ''; ?>><?= $d ?></option>
                <?php } ?>
              </select>
              <div class="hint">Isi 1 tanggal = per hari.</div>
            </div>

            <div class="fg">
              <label>Sampai Tanggal</label>
              <select name="end_day" id="endDaySelect">
                <?php for($d = 1; $d <= $daysInMonth; $d++){ ?>
                  <option value="<?= $d ?>" <?= ($d === $end_day_sel) ? 'selected' : ''; ?>><?= $d ?></option>
                <?php } ?>
              </select>
              <div class="hint">Harus dalam bulan yang sama.</div>
            </div>

            <div class="fg">
              <label>Komoditas</label>
              <select name="komoditas_l1_id">
                <option value="0">-- Semua Komoditas --</option>
                <?php foreach($L1 as $k){ ?>
                  <option value="<?= (int)$k['id'] ?>" <?= ((int)$k['id'] === $komoditas_l1_id) ? 'selected' : '' ?>>
                    <?= esc($k['nama']) ?>
                  </option>
                <?php } ?>
              </select>
              <div class="hint">Opsional.</div>
            </div>

            <div class="fg">
              <label>Tampilan Kolom</label>
              <select name="mode">
                <option value="all" <?= $mode==='all'?'selected':''; ?>>Semua Kolom</option>
                <option value="ringkas" <?= $mode==='ringkas'?'selected':''; ?>>Ringkas</option>
                <option value="awal_akhir" <?= $mode==='awal_akhir'?'selected':''; ?>>Awal + Akhir saja</option>
                <option value="awal" <?= $mode==='awal'?'selected':''; ?>>Stok Awal saja</option>
                <option value="akhir" <?= $mode==='akhir'?'selected':''; ?>>Stok Akhir saja</option>
                <option value="harian" <?= $mode==='harian'?'selected':''; ?>>Stok Harian</option>
              </select>
              <div class="hint">Pilih tampilan tabel.</div>
            </div>

            <div class="pop-actions">
              <button type="submit" class="btn-apply">Terapkan</button>
              <button type="button" class="btn-cancel" id="btnClose">Tutup</button>
            </div>

          </div>
        </form>
      </div>

      <div class="search-wrap">
        <input type="text" id="searchInput" placeholder="Search komoditas..." autocomplete="off">
      </div>
    </div>

    <div style="margin:10px 0 10px;font-size:13px;color:#0f172a;">
      Menampilkan kolom harian tanggal: <b><?= esc($range_start) ?></b> s/d <b><?= esc($range_end) ?></b><br>
    </div>

    <div class="table-shell">
      <table class="stok" id="stokTable">
        <thead>
          <tr>
            <th class="col-komoditas" rowspan="<?= $show_harian ? 3 : 1 ?>">Komoditas</th>
            <th class="col-satuan" rowspan="<?= $show_harian ? 3 : 1 ?>">Satuan</th>

            <?php if ($show_konsumsi_bulanan) { ?>
              <th class="col-konsumsi" rowspan="<?= $show_harian ? 3 : 1 ?>">Konsumsi per bulan</th>
            <?php } ?>

            <?php if ($show_konsumsi_harian) { ?>
              <th class="col-konsumsi" rowspan="<?= $show_harian ? 3 : 1 ?>">Konsumsi per hari</th>
            <?php } ?>

            <?php if ($show_awal) { ?>
              <th class="col-awal" rowspan="<?= $show_harian ? 3 : 1 ?>">Stok awal</th>
            <?php } ?>

            <?php if ($show_harian) { ?>
              <th colspan="<?= (int)(($end_day - $start_day) + 1) ?>">Stok per hari</th>
            <?php } ?>

            <?php if ($show_akhir) { ?>
              <th class="col-akhir" rowspan="<?= $show_harian ? 3 : 1 ?>">Stok akhir</th>
            <?php } ?>
          </tr>

          <?php if ($show_harian) { ?>
            <tr>
              <th colspan="<?= (int)(($end_day - $start_day) + 1) ?>">Tanggal</th>
            </tr>
            <tr>
              <?php for($d = $start_day; $d <= $end_day; $d++){ ?>
                <th><?= $d ?></th>
              <?php } ?>
            </tr>
          <?php } ?>
        </thead>

        <tbody>
        <?php if (empty($rowsData)) { ?>
          <tr>
            <td colspan="<?= (int)$totalCols ?>" style="text-align:center;padding:16px;">
              Belum ada data stok / konsumsi.
            </td>
          </tr>
        <?php } else { ?>
          <?php $no = 1; ?>
          <?php foreach($rowsData as $r){ ?>
            <tr class="data-row">
              <td class="col-komoditas"><?= $no++ . '. ' . esc($r['kategori']) ?></td>
              <td class="col-satuan" align="center"><?= tampilText($r['satuan_bulanan']) ?></td>

              <?php if ($show_konsumsi_bulanan) { ?>
                <td class="col-konsumsi" align="center"><?= tampilKonsumsiAtauMinus($r['konsumsi_bulanan'] ?? null) ?></td>
              <?php } ?>

              <?php if ($show_konsumsi_harian) { ?>
                <td class="col-konsumsi" align="center"><?= tampilKonsumsiAtauMinus($r['konsumsi_harian_auto'] ?? null) ?></td>
              <?php } ?>

              <?php if ($show_awal) { ?>
                <td class="col-awal" align="center"><?= tampilStokAtauMinus($r['stok_awal_final'] ?? null) ?></td>
              <?php } ?>

              <?php if ($show_harian) { ?>
                <?php for($d = $start_day; $d <= $end_day; $d++){ ?>
                  <td align="center"><?= tampilStok($r['stok_days'][$d] ?? null) ?></td>
                <?php } ?>
              <?php } ?>

              <?php if ($show_akhir) { ?>
                <td class="col-akhir" align="center"><?= tampilStokAtauMinus($r['stok_akhir_final'] ?? null) ?></td>
              <?php } ?>
            </tr>
          <?php } ?>
        <?php } ?>
        </tbody>
      </table>
    </div>

  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function(){
  var btn = document.getElementById('btnFilter');
  var pop = document.getElementById('filterPop');
  var closeBtn = document.getElementById('btnClose');
  var search = document.getElementById('searchInput');

  btn.addEventListener('click', function(e){
    e.stopPropagation();
    pop.classList.toggle('open');
  });

  closeBtn.addEventListener('click', function(){
    pop.classList.remove('open');
  });

  document.addEventListener('click', function(e){
    if (!pop.contains(e.target) && e.target !== btn) {
      pop.classList.remove('open');
    }
  });

  search.addEventListener('input', function(){
    var q = (search.value || '').toLowerCase().trim();

    var rows = document.querySelectorAll('#stokTable tbody tr');
    rows.forEach(function(r){
      r.style.display = q ? ((r.textContent || '').toLowerCase().includes(q) ? '' : 'none') : '';
    });
  });

  const raw = <?= json_encode($chartData ?? [], JSON_UNESCAPED_UNICODE); ?>;
  const meta = <?= json_encode($komoditasMeta ?? [], JSON_UNESCAPED_UNICODE); ?>;
  const startDay = <?= (int)$start_day ?>;
  const endDay   = <?= (int)$end_day ?>;
  const daysInMonth = <?= (int)$daysInMonth ?>;

  const l1Ids = Object.keys(raw || {});
  if (!l1Ids.length) return;

  function carryValue(daysObj, d, lastKnown){
    const v = daysObj && typeof daysObj[d] !== 'undefined' ? daysObj[d] : null;
    if (v === null || v === undefined) return lastKnown;
    return Number(v);
  }

  const komSelDelta = document.getElementById('chartKomoditasDelta');
  const ctxDelta = document.getElementById('deltaKomoditasChart').getContext('2d');
  let chartDelta = null;

  komSelDelta.innerHTML = '';
  l1Ids.forEach(function(l1id){
    const opt = document.createElement('option');
    opt.value = l1id;
    opt.textContent = meta[l1id] || ('Komoditas ' + l1id);
    komSelDelta.appendChild(opt);
  });

  function buildDeltaTotal(l1id){
    const item = raw[l1id] || {};
    const daysObj = item.days || {};
    const labels = [];
    const deltas = [];

    let lastKnown = null;
    for (let d = 1; d < startDay; d++){
      const v = daysObj[d];
      if (v !== null && v !== undefined) lastKnown = Number(v);
    }

    let prevTotal = null;
    for (let d = startDay; d <= endDay; d++){
      labels.push(String(d));
      const cur = carryValue(daysObj, d, lastKnown);
      if (cur !== null && cur !== undefined) lastKnown = cur;

      const currentValue = (cur !== null && cur !== undefined) ? cur : 0;
      deltas.push(prevTotal === null ? 0 : (currentValue - prevTotal));
      prevTotal = currentValue;
    }

    return {labels, deltas};
  }

  function renderDelta(){
    const l1id = komSelDelta.value;
    const data = buildDeltaTotal(l1id);

    if (chartDelta) chartDelta.destroy();
    chartDelta = new Chart(ctxDelta, {
      type: 'bar',
      data: {
        labels: data.labels,
        datasets: [{
          label: 'Δ Total Stok per Hari',
          data: data.deltas
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false
      }
    });
  }

  komSelDelta.value = String(l1Ids[0]);
  renderDelta();
  komSelDelta.addEventListener('change', renderDelta);

  const ctxAA = document.getElementById('awalAkhirKomoditasChart').getContext('2d');
  let chartAA = null;

  function buildAwalAkhirAll(){
    const labels = [];
    const awalArr = [];
    const akhirArr = [];

    l1Ids.forEach(function(l1id){
      labels.push(meta[l1id] || ('Komoditas ' + l1id));
      const row = raw[l1id] || {};
      const daysObj = row.days || {};

      let stokAwalTgl1 = (daysObj[1] !== null && daysObj[1] !== undefined) ? Number(daysObj[1]) : 0;
      let totalBulanan = 0;

      for (let d = 1; d <= daysInMonth; d++){
        const v = daysObj[d];
        if (v !== null && v !== undefined) {
          totalBulanan += Number(v);
        }
      }

      awalArr.push(Math.round(stokAwalTgl1));
      akhirArr.push(Math.round(totalBulanan));
    });

    return {labels, awalArr, akhirArr};
  }

  function renderAA(){
    const result = buildAwalAkhirAll();

    if (chartAA) chartAA.destroy();

    chartAA = new Chart(ctxAA, {
      type: 'bar',
      data: {
        labels: result.labels,
        datasets: [
          {
            label: 'Stok Awal',
            data: result.awalArr,
            backgroundColor: '#3b82f6',
            borderColor: '#2563eb',
            borderWidth: 1
          },
          {
            label: 'Stok Akhir',
            data: result.akhirArr,
            backgroundColor: '#00A859',
            borderColor: '#008C4A',
            borderWidth: 1
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false
      }
    });
  }

  renderAA();
});
</script>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>