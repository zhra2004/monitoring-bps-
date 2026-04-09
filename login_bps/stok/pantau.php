<?php
$pageTitle = "Monitoring Stok Bulanan";

require_once __DIR__ . '/../layout/header.php';
require_role(['admin', 'operator']);
require_once __DIR__ . '/../koneksi.php';

function esc($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// ==========================
// SESSION
// ==========================
$user_id   = (int)($_SESSION['user_id'] ?? 0);
$user_role = (string)($_SESSION['role'] ?? '');
$is_admin  = ($user_role === 'admin');

// ==========================
// KONFIG RELASI
// ==========================
$userTable = "users";
$uIdCol    = "id";
$uPerCol   = "perusahaan_id";

$perTable  = "perusahaan";
$pIdCol    = "id";
$pNameCol  = "nama_perusahaan";

// ==========================
// INPUT FILTER
// ==========================
$bulan = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
    $bulan = date('Y-m');
}

$komoditas_l1_id = (int)($_GET['komoditas_l1_id'] ?? 0);

$awal_bulan  = $bulan . '-01';
$daysInMonth = (int)date('t', strtotime($awal_bulan));
$akhir_bulan = $bulan . '-' . str_pad((string)$daysInMonth, 2, '0', STR_PAD_LEFT);

$bulan_sebelumnya = date('Y-m', strtotime($awal_bulan . ' -1 month'));
$awal_bulan_prev  = $bulan_sebelumnya . '-01';
$daysPrevMonth    = (int)date('t', strtotime($awal_bulan_prev));
$akhir_bulan_prev = $bulan_sebelumnya . '-' . str_pad((string)$daysPrevMonth, 2, '0', STR_PAD_LEFT);

$start_date = trim($_GET['start_date'] ?? '');
$end_date   = trim($_GET['end_date'] ?? '');

$start_ok = preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date);
$end_ok   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date);

// default: full bulan
$range_start = $awal_bulan;
$range_end   = $akhir_bulan;

// hanya izinkan tanggal dalam bulan yang dipilih
if ($start_ok && substr($start_date, 0, 7) === $bulan) {
    $range_start = $start_date;
}

if ($end_ok && substr($end_date, 0, 7) === $bulan) {
    $range_end = $end_date;
}

// mode 1 tanggal
if ($start_ok && !$end_ok) {
    $range_end = $range_start;
}

if ($end_ok && !$start_ok) {
    $range_start = $range_end;
}

// pastikan start <= end
if (strtotime($range_start) > strtotime($range_end)) {
    $tmp = $range_start;
    $range_start = $range_end;
    $range_end = $tmp;
}

$start_day = (int)date('j', strtotime($range_start));
$end_day   = (int)date('j', strtotime($range_end));

// ==========================
// MODE TAMPILAN
// ==========================
$mode = $_GET['mode'] ?? 'all';
$allowed_modes = ['all', 'harian', 'awal_akhir'];
if (!in_array($mode, $allowed_modes, true)) {
    $mode = 'all';
}

$show_awal   = 0;
$show_akhir  = 0;
$show_harian = 0;

switch ($mode) {
    case 'harian':
        $show_harian = 1;
        break;

    case 'awal_akhir':
        $show_awal = 1;
        $show_akhir = 1;
        break;

    case 'all':
    default:
        $show_awal = 1;
        $show_akhir = 1;
        $show_harian = 1;
        break;
}

// ==========================
// FILTER PERUSAHAAN (ADMIN)
// ==========================
$perusahaan_id   = 0;
$perusahaan_rows = [];
$perusahaan_name = "Semua Perusahaan";

if ($is_admin) {
    $perusahaan_id = (int)($_GET['perusahaan_id'] ?? 0);
    if ($perusahaan_id < 0) {
        $perusahaan_id = 0;
    }

    $qPer = mysqli_query(
        $conn,
        "SELECT `$pIdCol` AS id, `$pNameCol` AS nama
         FROM `$perTable`
         ORDER BY `$pNameCol` ASC"
    );

    if ($qPer) {
        while ($r = mysqli_fetch_assoc($qPer)) {
            $perusahaan_rows[] = $r;
        }
    }

    if ($perusahaan_id > 0) {
        $pid = (int)$perusahaan_id;
        $qName = mysqli_query(
            $conn,
            "SELECT `$pNameCol` AS nama
             FROM `$perTable`
             WHERE `$pIdCol` = $pid
             LIMIT 1"
        );

        if ($qName) {
            $rr = mysqli_fetch_assoc($qName);
            if ($rr && !empty($rr['nama'])) {
                $perusahaan_name = (string)$rr['nama'];
            }
        }
    }
}

// ==========================
// FILTER USER INPUT (ADMIN)
// ==========================
$created_by_filter = 0;
$operator_rows = [];

if ($is_admin) {
    $created_by_filter = (int)($_GET['created_by'] ?? 0);
    if ($created_by_filter < 0) {
        $created_by_filter = 0;
    }

    $qOp = mysqli_query(
        $conn,
        "SELECT `$uIdCol` AS id, username, role
         FROM `$userTable`
         ORDER BY username ASC"
    );

    if ($qOp) {
        while ($r = mysqli_fetch_assoc($qOp)) {
            $operator_rows[] = $r;
        }
    }
}

// ==========================
// LIST KOMODITAS L1
// ==========================
$L1 = [];
$qL1 = mysqli_query($conn, "SELECT id, nama FROM komoditas_l1 ORDER BY nama ASC");
if ($qL1) {
    while ($r = mysqli_fetch_assoc($qL1)) {
        $L1[] = $r;
    }
}

// ==========================
// SCOPE DATA
// ==========================
$scope_where = "";
$scope_sub   = "";

if (!$is_admin) {
    $scope_where .= " AND sh.created_by = " . (int)$user_id . " ";
    $scope_sub   .= " AND shx.created_by = " . (int)$user_id . " ";
} else {
    if ($perusahaan_id > 0) {
        $pid = (int)$perusahaan_id;

        $scope_where .= " AND u.`$uPerCol` = $pid ";

        $scope_sub .= " AND EXISTS (
            SELECT 1
            FROM `$userTable` ux
            WHERE ux.`$uIdCol` = shx.created_by
              AND ux.`$uPerCol` = $pid
        ) ";
    }

    if ($created_by_filter > 0) {
        $cid = (int)$created_by_filter;

        $scope_where .= " AND sh.created_by = $cid ";
        $scope_sub   .= " AND shx.created_by = $cid ";
    }
}

// ==========================
// FILTER KOMODITAS
// ==========================
$whereKom = "";
if ($komoditas_l1_id > 0) {
    $whereKom = " AND l1.id = " . (int)$komoditas_l1_id . " ";
}

// ==========================
// ESCAPE QUERY
// ==========================
$range_start_esc    = mysqli_real_escape_string($conn, $range_start);
$range_end_esc      = mysqli_real_escape_string($conn, $range_end);
$awal_bulan_esc     = mysqli_real_escape_string($conn, $awal_bulan);
$akhir_bulan_esc    = mysqli_real_escape_string($conn, $akhir_bulan);
$awal_bulan_prev_esc  = mysqli_real_escape_string($conn, $awal_bulan_prev);
$akhir_bulan_prev_esc = mysqli_real_escape_string($conn, $akhir_bulan_prev);

// ==========================
// QUERY UTAMA
// stok awal = stok tgl 1 atau stok akhir bulan sebelumnya
// stok akhir = total stok selama 1 bulan
// ==========================
$query = "
SELECT
    l1.id AS l1_id,
    l1.nama AS kategori,

    sh.l2_id AS l2_id,
    COALESCE(l2.nama, '') AS merk,
    (sh.l2_id IS NULL) AS is_tanpa_merk,

    COALESCE(p.`$pNameCol`, '-') AS company_name,

    /* stok tanggal 1 bulan berjalan */
    (
        SELECT SUM(shx.stok_akhir)
        FROM stok_harian shx
        WHERE shx.l1_id = sh.l1_id
          AND (
                (sh.l2_id IS NULL AND shx.l2_id IS NULL)
                OR (shx.l2_id = sh.l2_id)
              )
          AND DATE(shx.tanggal) = '$awal_bulan_esc'
          $scope_sub
    ) AS stok_tgl_1,

    /* stok akhir bulan sebelumnya */
    (
        SELECT SUM(shx.stok_akhir)
        FROM stok_harian shx
        WHERE shx.l1_id = sh.l1_id
          AND (
                (sh.l2_id IS NULL AND shx.l2_id IS NULL)
                OR (shx.l2_id = sh.l2_id)
              )
          AND shx.tanggal = (
                SELECT MAX(shx2.tanggal)
                FROM stok_harian shx2
                WHERE shx2.l1_id = sh.l1_id
                  AND (
                        (sh.l2_id IS NULL AND shx2.l2_id IS NULL)
                        OR (shx2.l2_id = sh.l2_id)
                      )
                  AND DATE(shx2.tanggal) BETWEEN '$awal_bulan_prev_esc' AND '$akhir_bulan_prev_esc'
                  $scope_sub
          )
          $scope_sub
    ) AS stok_akhir_bulan_lalu,

    /* stok akhir = total keseluruhan stok selama 1 bulan */
    SUM(sh.stok_akhir) AS stok_akhir,

    /* stok harian = total per hari */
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

FROM stok_harian sh
JOIN komoditas_l1 l1 ON l1.id = sh.l1_id
LEFT JOIN komoditas_l2 l2 ON l2.id = sh.l2_id
LEFT JOIN `$userTable` u ON u.`$uIdCol` = sh.created_by
LEFT JOIN `$perTable` p ON p.`$pIdCol` = u.`$uPerCol`

WHERE DATE(sh.tanggal) BETWEEN '$range_start_esc' AND '$range_end_esc'
  $scope_where
  $whereKom

GROUP BY l1.id, sh.l2_id, company_name
ORDER BY l1.nama ASC, (sh.l2_id IS NULL) DESC, l2.nama ASC, company_name ASC
";

$res = mysqli_query($conn, $query);
$query_error = !$res ? mysqli_error($conn) : "";

// ==========================
// COLSPAN
// ==========================
$stokHarianCols = $show_harian ? (($end_day - $start_day) + 1) : 0;

$totalCols = 1;
if ($is_admin) {
    $totalCols += 1;
}
if ($show_awal) {
    $totalCols += 1;
}
if ($show_harian) {
    $totalCols += $stokHarianCols;
}
if ($show_akhir) {
    $totalCols += 1;
}
?>

<style>
    :root{
        --blue:#3d8fd9;
        --blue-dark:#2f7fc7;
        --line:rgba(17,24,39,.18);
        --text:#0f172a;
        --muted:#334155;
        --white:#ffffff;
    }

    .container{
        max-width:100% !important;
        width:100% !important;
    }

    .stok-wrap{
        width:90%;
        max-width:90%;
        margin:0;
        padding:20px 30px;
    }

    .stok-card{
        width:100%;
        background:var(--white);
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
        color:var(--white);
        border:0;
        padding:10px 16px;
        border-radius:12px;
        font-weight:800;
        cursor:pointer;
    }

    .search-wrap{
        width:min(620px, 100%);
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
        color:var(--white);
        font-weight:700;
    }

    .search-wrap input::placeholder{
        color:rgba(255,255,255,.95);
    }

    .filter-pop{
        position:absolute;
        top:58px;
        left:0;
        width:min(980px, 95vw);
        background:var(--white);
        border:1px solid rgba(17,24,39,.16);
        border-radius:14px;
        box-shadow:0 18px 40px rgba(0,0,0,.14);
        padding:16px;
        display:none;
        z-index:100;
    }

    .filter-pop.open{
        display:block;
    }

    .filter-pop-grid{
        display:grid;
        grid-template-columns:1fr 1fr;
        gap:16px 18px;
        align-items:start;
    }

    @media (max-width:760px){
        .filter-pop{
            width:min(95vw, 95vw);
        }

        .filter-pop-grid{
            grid-template-columns:1fr;
        }
    }

    .fg{
        display:flex;
        flex-direction:column;
        gap:8px;
    }

    .fg-full{
        grid-column:1 / -1;
    }

    .fg label{
        font-weight:900;
        color:var(--text);
    }

    .fg input,
    .fg select{
        height:44px;
        padding:10px 12px;
        border:1px solid rgba(17,24,39,.25);
        border-radius:12px;
        background:var(--white);
        outline:none;
    }

    .fg .hint{
        margin:0;
        font-size:12px;
        color:var(--muted);
        min-height:16px;
    }

    .pop-actions{
        grid-column:1 / -1;
        display:flex;
        gap:10px;
        justify-content:flex-start;
        margin-top:4px;
    }

    .btn-apply{
        height:44px;
        padding:0 18px;
        border:0;
        border-radius:12px;
        background:var(--blue-dark);
        color:var(--white);
        font-weight:900;
        cursor:pointer;
    }

    .btn-cancel{
        height:44px;
        padding:0 18px;
        border:1px solid rgba(17,24,39,.25);
        border-radius:12px;
        background:var(--white);
        color:var(--text);
        font-weight:900;
        cursor:pointer;
    }

    .range-note{
        grid-column:1 / -1;
        margin-top:4px;
        font-size:13px;
        color:var(--text);
    }

    .error-box{
        margin:0 0 14px;
        padding:12px 14px;
        border-radius:12px;
        background:#fff0f0;
        border:1px solid #f3b2b2;
        color:#991b1b;
        font-size:14px;
    }

    .table-shell{
        width:100%;
        overflow:auto;
        border-radius:14px;
        border:1px solid rgba(17,24,39,.15);
    }

    table.stok{
        width:100%;
        border-collapse:collapse;
        background:var(--white);
        min-width:1600px;
    }

    table.stok th,
    table.stok td{
        border:1px solid var(--line);
        padding:8px 10px;
        font-size:14px;
        white-space:nowrap;
    }

    table.stok thead th{
        background:var(--blue);
        color:var(--white);
        font-weight:600;
        text-align:center;
    }

    .col-komoditas{min-width:260px; text-align:left;}
    .col-perusahaan{min-width:220px; text-align:left;}
    .col-awal,
    .col-akhir{min-width:120px; text-align:right;}

    tr.kategori-row td{
        font-weight:900;
        background:#fff;
    }

    tr.merk-row td:first-child{
        padding-left:28px;
    }
</style>

<div class="stok-wrap">
    <div class="stok-card">

        <?php if ($query_error !== ''): ?>
            <div class="error-box">
                <strong>Query error:</strong> <?= esc($query_error) ?>
            </div>
        <?php endif; ?>

        <div class="stok-toolbar">
            <button class="btn-filter" type="button" id="btnFilter">Filter</button>

            <div class="filter-pop" id="filterPop">
                <form method="get">
                    <div class="filter-pop-grid">

                        <div class="fg fg-full">
                            <label>Bulan</label>
                            <input type="month" name="bulan" value="<?= esc($bulan) ?>">
                            <div class="hint">Wajib dipilih untuk tampilan per bulan.</div>
                        </div>

                        <div class="fg">
                            <label>Dari Tanggal</label>
                            <input type="date" name="start_date" value="<?= esc($start_ok ? $start_date : '') ?>">
                            <div class="hint">Isi 1 tanggal saja untuk filter per hari.</div>
                        </div>

                        <div class="fg">
                            <label>Sampai Tanggal</label>
                            <input type="date" name="end_date" value="<?= esc($end_ok ? $end_date : '') ?>">
                            <div class="hint">Opsional, harus di bulan yang sama.</div>
                        </div>

                        <div class="fg">
                            <label>Komoditas</label>
                            <select name="komoditas_l1_id">
                                <option value="0">-- Semua Komoditas --</option>
                                <?php foreach ($L1 as $k): ?>
                                    <option
                                        value="<?= (int)$k['id'] ?>"
                                        <?= ((int)$k['id'] === $komoditas_l1_id) ? 'selected' : '' ?>
                                    >
                                        <?= esc($k['nama']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="hint">Opsional.</div>
                        </div>

                        <div class="fg">
                            <label>Tampilan</label>
                            <select name="mode">
                                <option value="all" <?= $mode === 'all' ? 'selected' : '' ?>>Awal + Harian + Akhir</option>
                                <option value="harian" <?= $mode === 'harian' ? 'selected' : '' ?>>Harian saja</option>
                                <option value="awal_akhir" <?= $mode === 'awal_akhir' ? 'selected' : '' ?>>Awal & Akhir saja</option>
                            </select>
                            <div class="hint">Pilih kolom tabel.</div>
                        </div>

                        <?php if ($is_admin): ?>
                            <div class="fg">
                                <label>Perusahaan</label>
                                <select name="perusahaan_id">
                                    <option value="0">-- Semua Perusahaan --</option>
                                    <?php foreach ($perusahaan_rows as $p): ?>
                                        <option
                                            value="<?= (int)$p['id'] ?>"
                                            <?= ((int)$p['id'] === $perusahaan_id) ? 'selected' : '' ?>
                                        >
                                            <?= esc($p['nama']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="hint">Hanya admin.</div>
                            </div>

                            <div class="fg">
                                <label>Diinput oleh</label>
                                <select name="created_by">
                                    <option value="0">-- Semua User --</option>
                                    <?php foreach ($operator_rows as $op): ?>
                                        <option
                                            value="<?= (int)$op['id'] ?>"
                                            <?= ((int)$op['id'] === $created_by_filter) ? 'selected' : '' ?>
                                        >
                                            <?= esc($op['username'] . ' (' . $op['role'] . ')') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="hint">Filter berdasarkan user input.</div>
                            </div>
                        <?php endif; ?>

                        <div class="pop-actions">
                            <button type="submit" class="btn-apply">Terapkan</button>
                            <button type="button" class="btn-cancel" id="btnClose">Tutup</button>
                        </div>

                        <div class="range-note">
                            Menampilkan stok harian tanggal:
                            <b><?= esc($range_start) ?></b> s/d <b><?= esc($range_end) ?></b><br>

                            Stok awal/akhir dihitung dari 1 bulan penuh:
                            <b><?= esc($awal_bulan) ?></b> s/d <b><?= esc($akhir_bulan) ?></b>

                            <?php if ($is_admin): ?>
                                &nbsp; | &nbsp; Filter Perusahaan: <b><?= esc($perusahaan_name) ?></b>
                            <?php else: ?>
                                &nbsp; | &nbsp; <b>Mode Operator:</b> hanya menampilkan data yang Anda input.
                            <?php endif; ?>
                        </div>

                    </div>
                </form>
            </div>

            <div class="search-wrap">
                <input
                    type="text"
                    id="searchInput"
                    placeholder="Search komoditas / merk / perusahaan..."
                    autocomplete="off"
                >
            </div>
        </div>

        <div class="table-shell">
            <table class="stok" id="stokTable">
                <thead>
                    <tr>
                        <th class="col-komoditas" rowspan="<?= $show_harian ? 2 : 1 ?>">Komoditas</th>

                        <?php if ($is_admin): ?>
                            <th class="col-perusahaan" rowspan="<?= $show_harian ? 2 : 1 ?>">Perusahaan</th>
                        <?php endif; ?>

                        <?php if ($show_awal): ?>
                            <th class="col-awal" rowspan="<?= $show_harian ? 2 : 1 ?>">Stok Awal (bulan)</th>
                        <?php endif; ?>

                        <?php if ($show_harian): ?>
                            <th colspan="<?= (int)(($end_day - $start_day) + 1) ?>">Angka stok harian</th>
                        <?php endif; ?>

                        <?php if ($show_akhir): ?>
                            <th class="col-akhir" rowspan="<?= $show_harian ? 2 : 1 ?>">Stok Akhir (bulan)</th>
                        <?php endif; ?>
                    </tr>

                    <?php if ($show_harian): ?>
                        <tr>
                            <?php for ($d = $start_day; $d <= $end_day; $d++): ?>
                                <th><?= $d ?></th>
                            <?php endfor; ?>
                        </tr>
                    <?php endif; ?>
                </thead>

                <tbody>
                    <?php if (!$res || mysqli_num_rows($res) === 0): ?>
                        <tr>
                            <td colspan="<?= (int)$totalCols ?>" style="text-align:center;padding:16px;">
                                Belum ada data stok.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php
                        $noKat = 0;
                        $currKategori = null;

                        while ($row = mysqli_fetch_assoc($res)):
                            $kategori = (string)($row['kategori'] ?? '');
                            $merk     = (string)($row['merk'] ?? '');
                            $company  = (string)($row['company_name'] ?? '-');
                            $stok_awal_fix = ($row['stok_tgl_1'] !== null && $row['stok_tgl_1'] !== '' && (float)$row['stok_tgl_1'] != 0.0)
                                ? $row['stok_tgl_1']
                                : $row['stok_akhir_bulan_lalu'];

                            if ($currKategori !== $kategori):
                                $currKategori = $kategori;
                                $noKat++;
                        ?>
                            <tr class="kategori-row data-row">
                                <td class="col-komoditas kategori-name"><?= (int)$noKat . '. ' . esc($kategori) ?></td>

                                <?php if ($is_admin): ?>
                                    <td class="col-perusahaan"></td>
                                <?php endif; ?>

                                <?php if ($show_awal): ?>
                                    <td class="col-awal"></td>
                                <?php endif; ?>

                                <?php if ($show_harian): ?>
                                    <?php for ($d = $start_day; $d <= $end_day; $d++): ?>
                                        <td></td>
                                    <?php endfor; ?>
                                <?php endif; ?>

                                <?php if ($show_akhir): ?>
                                    <td class="col-akhir"></td>
                                <?php endif; ?>
                            </tr>
                        <?php endif; ?>

                        <tr class="merk-row data-row">
                            <td class="col-komoditas merk-name"><?= esc($merk === '' ? '(Tanpa Merk)' : $merk) ?></td>

                            <?php if ($is_admin): ?>
                                <td class="col-perusahaan perusahaan-name"><?= esc($company) ?></td>
                            <?php endif; ?>

                            <?php if ($show_awal): ?>
                                <td class="col-awal">
                                    <?= ($stok_awal_fix === null || $stok_awal_fix === '' || (float)$stok_awal_fix == 0.0) ? '-' : esc($stok_awal_fix) ?>
                                </td>
                            <?php endif; ?>

                            <?php if ($show_harian): ?>
                                <?php for ($d = $start_day; $d <= $end_day; $d++): ?>
                                    <?php
                                    $key = 'd' . $d;
                                    $v = $row[$key] ?? null;
                                    ?>
                                    <td><?= ($v === null || $v === '' || (float)$v == 0.0) ? '-' : esc($v) ?></td>
                                <?php endfor; ?>
                            <?php endif; ?>

                            <?php if ($show_akhir): ?>
                                <td class="col-akhir">
                                    <?= ($row['stok_akhir'] === null || $row['stok_akhir'] === '' || (float)$row['stok_akhir'] == 0.0) ? '-' : esc($row['stok_akhir']) ?>
                                </td>
                            <?php endif; ?>
                        </tr>

                        <?php endwhile; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var btn = document.getElementById('btnFilter');
    var pop = document.getElementById('filterPop');
    var closeBtn = document.getElementById('btnClose');
    var search = document.getElementById('searchInput');

    if (btn && pop) {
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            pop.classList.toggle('open');
        });

        document.addEventListener('click', function (e) {
            if (!pop.contains(e.target) && e.target !== btn) {
                pop.classList.remove('open');
            }
        });
    }

    if (closeBtn && pop) {
        closeBtn.addEventListener('click', function () {
            pop.classList.remove('open');
        });
    }

    var sp = new URLSearchParams(window.location.search);
    var hasExtra =
        sp.get('start_date') ||
        sp.get('end_date') ||
        ((sp.get('komoditas_l1_id') || '0') !== '0') ||
        ((sp.get('perusahaan_id') || '0') !== '0') ||
        ((sp.get('created_by') || '0') !== '0') ||
        ((sp.get('mode') || 'all') !== 'all');

    if (hasExtra && pop) {
        pop.classList.add('open');
    }

    if (search) {
        search.addEventListener('input', function () {
            var q = (search.value || '').toLowerCase().trim();
            var rows = document.querySelectorAll('#stokTable tbody tr');

            rows.forEach(function (row) {
                row.style.display = q
                    ? ((row.textContent || '').toLowerCase().includes(q) ? '' : 'none')
                    : '';
            });
        });
    }
});
</script>

<?php require_once __DIR__ . '/../layout/footer.php'; ?>