<?php
require_once __DIR__ . '/../auth.php';
require_login('index.php');

$pageTitle = "Dashboard";
require_once __DIR__ . '/../layout/header.php';
require_once __DIR__ . '/../koneksi.php';

$role     = current_role();
$username = $_SESSION['username'] ?? '';

$isAdmin    = ($role === 'admin');
$isOperator = ($role === 'operator');
$isUser     = ($role === 'user');

/* =========================
   KONFIG (sesuaikan jika beda)
   stok_harian kamu: tanggal, stok_awal, stok_akhir
========================= */
$COL_TANGGAL  = 'tanggal';
$COL_STOK_AWAL = 'stok_awal';
$COL_STOK_AKHIR = 'stok_akhir';
$COL_KONSUMSI = 'konsumsi_per_bulan'; // ada di komoditas_l2 (kalau ada)

$bulan = (int)($_GET['bulan'] ?? (int)date('m'));
$tahun = (int)($_GET['tahun'] ?? (int)date('Y'));

$startDate = sprintf('%04d-%02d-01', $tahun, $bulan);
$endDate   = date('Y-m-t', strtotime($startDate));

$daysInMonth = (int)date('t', strtotime($startDate));
$firstDay    = $startDate;
$lastDay     = $endDate;

function j($v){ return json_encode($v, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); }

/* ============================================================
   GRAFIK 1: BAR - Stok Awal vs Stok Akhir per Komoditas (L1)
   stok_awal = SUM(stok_awal) pada tanggal 1
   stok_akhir = SUM(stok_akhir) pada tanggal terakhir
============================================================ */
$labels_sa = [];
$stok_awal_l1 = [];
$stok_akhir_l1 = [];

$sqlA = "
  SELECT
    l1.nama AS komoditas,
    SUM(CASE WHEN sh.$COL_TANGGAL = '$firstDay' THEN sh.$COL_STOK_AWAL ELSE 0 END) AS stok_awal,
    SUM(CASE WHEN sh.$COL_TANGGAL = '$lastDay'  THEN sh.$COL_STOK_AKHIR ELSE 0 END) AS stok_akhir
  FROM komoditas_l1 l1
  LEFT JOIN komoditas_l2 l2 ON l2.l1_id = l1.id
  LEFT JOIN stok_harian sh ON sh.l2_id = l2.id
    AND sh.$COL_TANGGAL BETWEEN '$startDate' AND '$endDate'
  GROUP BY l1.id, l1.nama
  ORDER BY l1.nama ASC
";
$qA = mysqli_query($conn, $sqlA);
if ($qA) {
  while($r = mysqli_fetch_assoc($qA)){
    $labels_sa[]     = $r['komoditas'];
    $stok_awal_l1[]  = (float)($r['stok_awal'] ?? 0);
    $stok_akhir_l1[] = (float)($r['stok_akhir'] ?? 0);
  }
}

/* ============================================================
   GRAFIK 2: LINE - Tren Stok Harian per Komoditas (L1)
   per hari: SUM(stok_akhir) semua L2 yang termasuk L1
============================================================ */
$labels_days = [];
for ($d=1; $d<=$daysInMonth; $d++){
  $labels_days[] = (string)$d;
}

$komoditasList = [];
$seriesByKomoditas = []; // ['Beras' => [day1..dayN], ...]

$sqlB0 = "SELECT id, nama FROM komoditas_l1 ORDER BY nama ASC";
$qB0 = mysqli_query($conn, $sqlB0);
if ($qB0) {
  while($r = mysqli_fetch_assoc($qB0)){
    $komoditasList[] = $r['nama'];
    $seriesByKomoditas[$r['nama']] = array_fill(0, $daysInMonth, 0.0);
  }
}

$sqlB = "
  SELECT
    l1.nama AS komoditas,
    sh.$COL_TANGGAL AS tgl,
    SUM(sh.$COL_STOK_AKHIR) AS total
  FROM stok_harian sh
  JOIN komoditas_l2 l2 ON l2.id = sh.l2_id
  JOIN komoditas_l1 l1 ON l1.id = l2.l1_id
  WHERE sh.$COL_TANGGAL BETWEEN '$startDate' AND '$endDate'
  GROUP BY l1.nama, sh.$COL_TANGGAL
  ORDER BY sh.$COL_TANGGAL ASC
";
$qB = mysqli_query($conn, $sqlB);
if ($qB) {
  while($r = mysqli_fetch_assoc($qB)){
    $kom = $r['komoditas'];
    $tgl = $r['tgl'];
    $idx = (int)date('j', strtotime($tgl)) - 1; // 0-based
    if (isset($seriesByKomoditas[$kom]) && $idx >= 0 && $idx < $daysInMonth) {
      $seriesByKomoditas[$kom][$idx] = (float)($r['total'] ?? 0);
    }
  }
}

$datasetsTrend = [];
foreach ($komoditasList as $kom) {
  $datasetsTrend[] = [
    "label" => $kom,
    "data" => $seriesByKomoditas[$kom],
    "tension" => 0.3
  ];
}

/* ============================================================
   GRAFIK 3: BAR - Konsumsi per Bulan per Komoditas (L1)
   konsumsi = SUM(komoditas_l2.konsumsi_per_bulan) per L1
============================================================ */
$labels_kons = [];
$values_kons = [];

$sqlC = "
  SELECT
    l1.nama AS komoditas,
    SUM(COALESCE(l2.$COL_KONSUMSI, 0)) AS konsumsi
  FROM komoditas_l1 l1
  LEFT JOIN komoditas_l2 l2 ON l2.l1_id = l1.id
  GROUP BY l1.id, l1.nama
  ORDER BY l1.nama ASC
";
$qC = mysqli_query($conn, $sqlC);
if ($qC) {
  while($r = mysqli_fetch_assoc($qC)){
    $labels_kons[] = $r['komoditas'];
    $values_kons[] = (float)($r['konsumsi'] ?? 0);
  }
}
?>

<style>
  .dash-wrap{max-width:1200px;margin:0 auto;}
  .dash-title{font-size:18px;font-weight:700;margin:10px 0 14px;}
  .card{background:#fff;border:1px solid #e6e6e6;border-radius:12px;padding:14px;margin-bottom:14px;}
  .card-title{font-weight:700;margin:0 0 10px;}
  .muted{color:#666;font-size:13px;margin:0;}
  .grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
  @media(max-width:900px){ .grid{grid-template-columns:1fr;} }
  .btn-sm-terapkan{padding: 4px 10px;font-size: 13px; border-radius: 6px;}
</style>

<div class="container dash-wrap">
  <div class="dash-title">Dashboard Utama</div>

  <?php if ($isAdmin): ?>
    <p class="muted">Selamat datang Admin.</p>
  <?php elseif ($isOperator): ?>
    <p class="muted">Selamat datang Operator.</p>
  <?php else: ?>
    <p class="muted">Selamat datang User.</p>
  <?php endif; ?>

  <!-- Filter bulan/tahun -->
  <div class="card">
    <div class="card-title">Periode Grafik</div>
    <form method="GET" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end;">
      <div>
        <label style="display:block;font-weight:600;margin-bottom:6px;">Bulan</label>
        <select name="bulan" class="form-control" style="min-width:120px;">
          <?php for($m=1;$m<=12;$m++): ?>
            <option value="<?= $m ?>" <?= ($m===$bulan)?'selected':'' ?>><?= $m ?></option>
          <?php endfor; ?>
        </select>
      </div>

      <div>
        <label style="display:block;font-weight:600;margin-bottom:6px;">Tahun</label>
        <input type="number" name="tahun" value="<?= (int)$tahun ?>" class="form-control" style="min-width:120px;">
      </div>

      <div>
        <button class="btn btn-primary btn-sm-terapkan" type="submit">Terapkan</button>
      </div>
    </form>
    <div style="margin-top:8px;color:#666;font-size:12px;">
      Periode: <b><?= htmlspecialchars($startDate) ?></b> s/d <b><?= htmlspecialchars($endDate) ?></b>
    </div>
  </div>

  <div class="grid">
    <!-- Grafik 1 -->
    <div class="card">
      <div class="card-title">Stok Awal vs Stok Akhir per Komoditas</div>
      <canvas id="chartStokAwalAkhir" height="120"></canvas>
    </div>

    <!-- Grafik 3 -->
    <div class="card">
      <div class="card-title">Konsumsi per Bulan per Komoditas</div>
      <div class="muted" style="margin-bottom:8px;">
        *Jika konsumsi = 0, cek kolom <b><?= htmlspecialchars($COL_KONSUMSI) ?></b> pada tabel komoditas_l2 atau ubah konfigurasi.
      </div>
      <canvas id="chartKonsumsi" height="120"></canvas>
    </div>

    <!-- Grafik 2 full width -->
    <div class="card" style="grid-column:1/-1;">
      <div class="card-title">Analisis Tren Stok Harian per Komoditas</div>
      <div class="muted" style="margin-bottom:8px;">
        Menggunakan <b>stok_akhir</b> sebagai nilai stok harian.
      </div>
      <canvas id="chartTrendKomoditas" height="120"></canvas>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
  // ===== Grafik 1: Stok Awal vs Akhir =====
  const labelsSA  = <?= j($labels_sa) ?>;
  const stokAwal  = <?= j($stok_awal_l1) ?>;
  const stokAkhir = <?= j($stok_akhir_l1) ?>;

  new Chart(document.getElementById('chartStokAwalAkhir'), {
    type: 'bar',
    data: {
      labels: labelsSA,
      datasets: [
        { label: 'Stok Awal', data: stokAwal },
        { label: 'Stok Akhir', data: stokAkhir }
      ]
    },
    options: {
      responsive: true,
      scales: { y: { beginAtZero: true } }
    }
  });

  // ===== Grafik 3: Konsumsi per Bulan =====
  const labelsKons = <?= j($labels_kons) ?>;
  const valuesKons = <?= j($values_kons) ?>;

  new Chart(document.getElementById('chartKonsumsi'), {
    type: 'bar',
    data: {
      labels: labelsKons,
      datasets: [{ label: 'Konsumsi per bulan', data: valuesKons }]
    },
    options: {
      responsive: true,
      scales: { y: { beginAtZero: true } }
    }
  });

  // ===== Grafik 2: Tren Harian per Komoditas =====
  const labelsDays = <?= j($labels_days) ?>;
  const datasetsTrend = <?= j($datasetsTrend) ?>;

  new Chart(document.getElementById('chartTrendKomoditas'), {
    type: 'line',
    data: { labels: labelsDays, datasets: datasetsTrend },
    options: {
      responsive: true,
      interaction: { mode: 'index', intersect: false },
      scales: { y: { beginAtZero: true } }
    }
  });
</script>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>