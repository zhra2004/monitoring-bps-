<?php
session_start();
require_once '../auth.php';

// Cek login admin
if (empty($_SESSION['login']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit("Akses ditolak. Hanya admin yang bisa mendaftar user baru.");
}

// Koneksi database
$conn = new mysqli("localhost", "root", "", "login_bps");
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

$error = '';
$success = '';

// =========================
// Helper function
// =========================
function getPerusahaanList(mysqli $conn): array {
    $data = [];
    $res = $conn->query("SELECT id, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $data[] = $row;
        }
    }
    return $data;
}

function tableExists(mysqli $conn, string $table): bool {
    $stmt = $conn->prepare("SHOW TABLES LIKE ?");
    $stmt->bind_param("s", $table);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = $res && $res->num_rows > 0;
    $stmt->close();
    return $exists;
}

// =========================
// Ambil daftar perusahaan
// =========================
$perusahaanList = getPerusahaanList($conn);

// =========================
// Tambah perusahaan
// =========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_perusahaan'])) {
    $namaPerusahaanBaru = trim($_POST['nama_perusahaan_baru'] ?? '');

    if ($namaPerusahaanBaru === '' || strlen($namaPerusahaanBaru) < 3 || strlen($namaPerusahaanBaru) > 150) {
        $error = "Nama perusahaan harus 3-150 karakter.";
    } else {
        $stmt = $conn->prepare("SELECT id FROM perusahaan WHERE nama_perusahaan = ? LIMIT 1");
        $stmt->bind_param("s", $namaPerusahaanBaru);
        $stmt->execute();
        $exists = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($exists) {
            $error = "Nama perusahaan sudah ada.";
        } else {
            $stmt = $conn->prepare("INSERT INTO perusahaan (nama_perusahaan) VALUES (?)");
            $stmt->bind_param("s", $namaPerusahaanBaru);

            if ($stmt->execute()) {
                $success = "Perusahaan berhasil ditambahkan.";
                $perusahaanList = getPerusahaanList($conn);
            } else {
                $error = "Gagal menambahkan perusahaan: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}

// =========================
// Update perusahaan
// =========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_perusahaan'])) {
    $companyId = (int)($_POST['company_id'] ?? 0);
    $namaBaru  = trim($_POST['company_name'] ?? '');

    if ($companyId <= 0) {
        $error = "ID perusahaan tidak valid.";
    } elseif ($namaBaru === '' || strlen($namaBaru) < 3 || strlen($namaBaru) > 150) {
        $error = "Nama perusahaan harus 3-150 karakter.";
    } else {
        $stmt = $conn->prepare("SELECT id FROM perusahaan WHERE id = ? LIMIT 1");
        $stmt->bind_param("i", $companyId);
        $stmt->execute();
        $exists = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$exists) {
            $error = "Perusahaan tidak ditemukan.";
        } else {
            $stmt = $conn->prepare("SELECT id FROM perusahaan WHERE nama_perusahaan = ? AND id <> ? LIMIT 1");
            $stmt->bind_param("si", $namaBaru, $companyId);
            $stmt->execute();
            $duplicate = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($duplicate) {
                $error = "Nama perusahaan sudah ada. Gunakan nama lain.";
            } else {
                $stmt = $conn->prepare("UPDATE perusahaan SET nama_perusahaan = ? WHERE id = ?");
                $stmt->bind_param("si", $namaBaru, $companyId);

                if ($stmt->execute()) {
                    $success = "Nama perusahaan berhasil diperbarui.";
                    $perusahaanList = getPerusahaanList($conn);
                } else {
                    $error = "Gagal memperbarui perusahaan: " . $stmt->error;
                }
                $stmt->close();
            }
        }
    }
}

// =========================
// Delete perusahaan
// =========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_perusahaan'])) {
    $companyId = (int)($_POST['company_id'] ?? 0);

    if ($companyId <= 0) {
        $error = "ID perusahaan tidak valid.";
    } else {
        $stmt = $conn->prepare("SELECT nama_perusahaan FROM perusahaan WHERE id = ? LIMIT 1");
        $stmt->bind_param("i", $companyId);
        $stmt->execute();
        $companyRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$companyRow) {
            $error = "Perusahaan tidak ditemukan.";
        } else {
            $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM users WHERE perusahaan_id = ?");
            $stmt->bind_param("i", $companyId);
            $stmt->execute();
            $usedByUsers = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $stmt->close();

            $usedByStok = 0;

            if (tableExists($conn, 'stok_harian')) {
                $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM stok_harian WHERE perusahaan_id = ?");
                $stmt->bind_param("i", $companyId);
                $stmt->execute();
                $usedByStok = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
                $stmt->close();
            }

            if ($usedByUsers > 0 || $usedByStok > 0) {
                $error = "Perusahaan tidak bisa dihapus karena masih dipakai oleh akun/operator atau data stok.";
            } else {
                $stmt = $conn->prepare("DELETE FROM perusahaan WHERE id = ?");
                $stmt->bind_param("i", $companyId);

                if ($stmt->execute()) {
                    $success = "Perusahaan berhasil dihapus.";
                    $perusahaanList = getPerusahaanList($conn);
                } else {
                    $error = "Gagal menghapus perusahaan: " . $stmt->error;
                }
                $stmt->close();
            }
        }
    }
}

// =========================
// Registrasi user
// =========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $role     = $_POST['role'] ?? '';
    $perusahaan_id = (int)($_POST['perusahaan_id'] ?? 0);

    $allowedRoles = ['admin', 'operator', 'user'];

    if ($username === '' || strlen($username) < 3 || strlen($username) > 30 || !preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $error = "Username harus 3-30 karakter, hanya huruf/angka/underscore.";
    } elseif (strlen($password) < 8) {
        $error = "Password minimal 8 karakter.";
    } elseif ($password !== $confirm) {
        $error = "Password dan konfirmasi tidak sama.";
    } elseif (!in_array($role, $allowedRoles, true)) {
        $error = "Role tidak valid.";
    } else {
        $final_perusahaan_id = null;

        if ($role === 'operator') {
            if ($perusahaan_id <= 0) {
                $error = "Untuk role operator, wajib pilih perusahaan.";
            } else {
                $stmtCek = $conn->prepare("SELECT id FROM perusahaan WHERE id = ? LIMIT 1");
                $stmtCek->bind_param("i", $perusahaan_id);
                $stmtCek->execute();
                $cek = $stmtCek->get_result()->fetch_assoc();
                $stmtCek->close();

                if (!$cek) {
                    $error = "Perusahaan tidak ditemukan.";
                } else {
                    $final_perusahaan_id = $perusahaan_id;
                }
            }
        }

        if ($error === '') {
            $stmt = $conn->prepare("SELECT 1 FROM users WHERE username = ? LIMIT 1");
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result && $result->num_rows > 0) {
                $error = "Username sudah digunakan.";
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                $stmtIns = $conn->prepare("INSERT INTO users (username, password, role, perusahaan_id) VALUES (?, ?, ?, ?)");
                if (!$stmtIns) {
                    $error = "Gagal prepare insert user: " . $conn->error;
                } else {
                    $pid = $final_perusahaan_id;
                    $stmtIns->bind_param("sssi", $username, $hashed_password, $role, $pid);

                    if ($stmtIns->execute()) {
                        $success = ($role === 'operator')
                            ? "Registrasi berhasil. Operator dibuat dan terhubung ke perusahaan."
                            : "Registrasi berhasil. User baru dengan role '$role' telah dibuat.";

                        $perusahaanList = getPerusahaanList($conn);
                    } else {
                        $error = "Registrasi gagal: " . $stmtIns->error;
                    }
                    $stmtIns->close();
                }
            }
            $stmt->close();
        }
    }
}

// =========================
// Ambil daftar users
// =========================
$users = [];
$resultUsers = $conn->query("
    SELECT u.id, u.username, u.role, COALESCE(p.nama_perusahaan, '-') AS perusahaan
    FROM users u
    LEFT JOIN perusahaan p ON p.id = u.perusahaan_id
    ORDER BY u.username ASC
");
if ($resultUsers) {
    while ($row = $resultUsers->fetch_assoc()) {
        $users[] = $row;
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Registrasi User Baru</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .register-page {
            background: #f2f3f7;
            min-height: 100vh;
        }

        .register-page .back-dashboard-wrap {
            padding: 20px 20px 0;
        }

        .register-page .btn-back-dashboard {
            display: inline-block;
            background: #3f76ea;
            color: #fff;
            text-decoration: none;
            padding: 12px 18px;
            border-radius: 14px;
            font-weight: 600;
            font-size: 15px;
        }

        .register-page .btn-back-dashboard:hover {
            background: #2f67dc;
        }

        .register-page .page-content {
            padding: 20px;
        }

        .register-page .register-wrapper {
            display: flex;
            gap: 26px;
            align-items: flex-start;
            justify-content: center;
            flex-wrap: wrap;
            max-width: 1400px;
            margin: 0 auto;
        }

        .register-page .login-box,
        .register-page .user-list-box {
            background: #fff;
            border-radius: 18px;
            box-shadow: 0 1px 6px rgba(0,0,0,0.08);
            padding: 28px;
        }

        .register-page .login-box {
            width: 420px;
        }

        .register-page .user-list-box {
            flex: 1;
            min-width: 680px;
        }

        .register-page .logo {
            width: 95px;
            display: block;
            margin: 0 auto 10px;
        }

        .register-page .instansi {
            text-align: center;
            font-size: 16px;
            color: #666;
            margin: 0 0 12px;
            font-weight: 600;
            line-height: 1.35;
        }

        .register-page .login-box h2,
        .register-page .user-list-box h3 {
            text-align: center;
            margin-top: 8px;
            margin-bottom: 22px;
            font-size: 22px;
            font-weight: 700;
        }

        .register-page form input,
        .register-page form select {
            width: 100%;
            padding: 14px 16px;
            margin-bottom: 14px;
            border: 1px solid #d2d2d2;
            border-radius: 12px;
            font-size: 16px;
            box-sizing: border-box;
            background: #fff;
        }

        .register-page .register-btn {
            width: 100%;
            padding: 14px 16px;
            border: none;
            border-radius: 12px;
            background: #3f76ea;
            color: #fff;
            cursor: pointer;
            font-weight: 600;
            font-size: 16px;
        }

        .register-page .register-btn:hover {
            background: #2f67dc;
        }

        .register-page table {
            margin-top: 15px;
            border-collapse: collapse;
            font-size: 14px;
            width: 100%;
        }

        .register-page th {
            background: #f2f2f2;
            font-weight: 700;
        }

        .register-page td,
        .register-page th {
            text-align: center;
            padding: 12px 10px;
            border: 1px solid #ccc;
            vertical-align: middle;
        }

        .register-page hr {
            margin: 20px 0;
            border: 0;
            border-top: 1px solid #ddd;
        }

        .register-page .hint {
            font-size: 12px;
            color: #666;
            margin-top: 6px;
            text-align: left;
        }

        .register-page .hidden {
            display: none;
        }

        .register-page .section-title {
            margin-top: 30px;
            margin-bottom: 12px;
            font-size: 20px;
            font-weight: 700;
        }

        .register-page .company-actions {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .register-page .company-edit-input {
            width: 100%;
            padding: 8px 10px;
            font-size: 13px;
            margin: 0;
            box-sizing: border-box;
            border: 1px solid #ccc;
            border-radius: 8px;
        }

        .register-page .btn-small {
            padding: 7px 12px;
            font-size: 12px;
            cursor: pointer;
            border: 1px solid #ccc;
            border-radius: 8px;
            background: #f8f8f8;
            width: auto;
            margin: 0;
        }

        .register-page .btn-small:hover {
            background: #ececec;
        }

        .register-page .btn-add-company {
            padding: 10px 16px;
            border: none;
            border-radius: 10px;
            background: #3f76ea;
            color: #fff;
            cursor: pointer;
            width: auto;
            margin: 0;
            white-space: nowrap;
            font-size: 14px;
            font-weight: 600;
        }

        .register-page .btn-add-company:hover {
            background: #2f67dc;
        }

        .register-page .inline-form {
            margin: 0;
        }

        .register-page .message-error {
            color: red;
            text-align: center;
            margin-bottom: 12px;
        }

        .register-page .message-success {
            color: green;
            text-align: center;
            margin-bottom: 12px;
        }

        .register-page .add-company-form {
            margin-bottom: 18px;
        }

        .register-page .add-company-row {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        .register-page .add-company-row input {
            flex: 1;
            min-width: 260px;
            padding: 12px 14px;
            border: 1px solid #ccc;
            border-radius: 10px;
            font-size: 14px;
            margin: 0;
            box-sizing: border-box;
        }

        @media (max-width: 1200px) {
            .register-page .user-list-box {
                min-width: 100%;
            }

            .register-page .login-box {
                width: 100%;
                max-width: 500px;
            }
        }

        @media (max-width: 768px) {
            .register-page .page-content {
                padding: 20px 14px;
            }

            .register-page .add-company-row {
                flex-direction: column;
                align-items: stretch;
            }

            .register-page .btn-add-company {
                width: 100%;
            }

            .register-page .user-list-box,
            .register-page .login-box {
                min-width: unset;
                width: 100%;
                padding: 20px;
            }
        }
    </style>
</head>
<body>

<div class="register-page">
    <div class="back-dashboard-wrap">
        <a href="../admin/dashboard.php" class="btn-back-dashboard">← Kembali ke Dashboard</a>
    </div>

    <div class="page-content">
        <div class="register-wrapper">

            <div class="login-box">
                <img src="../images/logo.jpg" class="logo" alt="Logo">
                <p class="instansi">
                    Badan Pusat Statistik<br>
                    Kota Ambon
                </p>

                <h2>Tambah Akun</h2>

                <?php if ($error): ?>
                    <p class="message-error"><?= e($error) ?></p>
                <?php endif; ?>

                <?php if ($success): ?>
                    <p class="message-success"><?= e($success) ?></p>
                <?php endif; ?>

                <form action="" method="POST" id="regForm" autocomplete="off">
                    <input type="text" name="username" placeholder="Username" required>
                    <input type="password" name="password" placeholder="Password" required>
                    <input type="password" name="confirm_password" placeholder="Konfirmasi Password" required>

                    <select name="role" id="role" required>
                        <option value="">Pilih Role</option>
                        <option value="admin">Admin</option>
                        <option value="operator">Operator</option>
                        <option value="user">User</option>
                    </select>

                    <div id="perusahaanBlock" class="hidden">
                        <hr>
                        <b>Perusahaan untuk Operator</b>
                        <div class="hint">Pilih perusahaan yang sudah terdaftar.</div>

                        <select name="perusahaan_id" id="perusahaan_id">
                            <option value="0">-- Pilih Perusahaan --</option>
                            <?php foreach ($perusahaanList as $p): ?>
                                <option value="<?= (int)$p['id'] ?>"><?= e($p['nama_perusahaan']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" name="register" class="register-btn">Daftar</button>
                </form>
            </div>

            <div class="user-list-box">
                <h3>Daftar Akun Terdaftar</h3>

                <?php if (!empty($users)): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Username</th>
                                <th>Role</th>
                                <th>Perusahaan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $i => $u): ?>
                                <tr>
                                    <td><?= $i + 1 ?></td>
                                    <td><?= e($u['username']) ?></td>
                                    <td><?= e($u['role']) ?></td>
                                    <td><?= e($u['perusahaan']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p style="text-align:center;">Belum ada akun terdaftar.</p>
                <?php endif; ?>

                <div class="section-title">Kelola Perusahaan</div>

                <form method="POST" class="add-company-form">
                    <div class="add-company-row">
                        <input
                            type="text"
                            name="nama_perusahaan_baru"
                            placeholder="Tambah perusahaan baru"
                            required
                            maxlength="150"
                        >
                        <button type="submit" name="tambah_perusahaan" class="btn-add-company">
                            Tambah Perusahaan
                        </button>
                    </div>
                </form>

                <?php if (!empty($perusahaanList)): ?>
                    <table>
                        <thead>
                            <tr>
                                <th style="width: 70px;">No</th>
                                <th>Nama Perusahaan</th>
                                <th style="width: 220px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($perusahaanList as $i => $p): ?>
                                <tr>
                                    <td><?= $i + 1 ?></td>
                                    <td>
                                        <span id="text-<?= (int)$p['id'] ?>">
                                            <?= e($p['nama_perusahaan']) ?>
                                        </span>

                                        <form method="POST" id="form-<?= (int)$p['id'] ?>" class="inline-form hidden">
                                            <input type="hidden" name="company_id" value="<?= (int)$p['id'] ?>">
                                            <input
                                                type="text"
                                                name="company_name"
                                                class="company-edit-input"
                                                value="<?= e($p['nama_perusahaan']) ?>"
                                                required
                                                minlength="3"
                                                maxlength="150"
                                            >
                                        </form>
                                    </td>

                                    <td>
                                        <div class="company-actions">
                                            <button
                                                type="button"
                                                class="btn-small"
                                                id="edit-btn-<?= (int)$p['id'] ?>"
                                                onclick="toggleEdit(<?= (int)$p['id'] ?>)"
                                            >
                                                Edit
                                            </button>

                                            <div id="actions-<?= (int)$p['id'] ?>" class="hidden">
                                                <button
                                                    type="submit"
                                                    name="update_perusahaan"
                                                    form="form-<?= (int)$p['id'] ?>"
                                                    class="btn-small"
                                                    onclick="return confirm('Yakin ingin mengubah nama perusahaan ini?');"
                                                >
                                                    Simpan
                                                </button>

                                                <button
                                                    type="submit"
                                                    name="delete_perusahaan"
                                                    form="form-<?= (int)$p['id'] ?>"
                                                    class="btn-small"
                                                    onclick="return confirm('Yakin ingin menghapus perusahaan ini? Hanya bisa dihapus jika belum dipakai.');"
                                                >
                                                    Hapus
                                                </button>

                                                <button
                                                    type="button"
                                                    class="btn-small"
                                                    onclick="cancelEdit(<?= (int)$p['id'] ?>)"
                                                >
                                                    Batal
                                                </button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div class="hint" style="margin-top:10px;">
                        Catatan: perusahaan hanya bisa dihapus jika belum dipakai oleh akun operator atau data stok.
                    </div>
                <?php else: ?>
                    <p style="text-align:center;">Belum ada perusahaan terdaftar.</p>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>

<script>
    const roleEl = document.getElementById('role');
    const perusahaanBlock = document.getElementById('perusahaanBlock');
    const perusahaanSelect = document.getElementById('perusahaan_id');

    function togglePerusahaan() {
        const role = roleEl.value;
        if (role === 'operator') {
            perusahaanBlock.classList.remove('hidden');
        } else {
            perusahaanBlock.classList.add('hidden');
            perusahaanSelect.value = "0";
        }
    }

    roleEl.addEventListener('change', togglePerusahaan);
    togglePerusahaan();

    document.getElementById('regForm').addEventListener('submit', function(e) {
        const role = roleEl.value;
        if (role === 'operator') {
            const pid = parseInt(perusahaanSelect.value || '0', 10);
            if (pid <= 0) {
                alert('Untuk role operator, wajib pilih perusahaan.');
                e.preventDefault();
            }
        }
    });

    function toggleEdit(id) {
        document.getElementById('text-' + id).classList.add('hidden');
        document.getElementById('form-' + id).classList.remove('hidden');
        document.getElementById('actions-' + id).classList.remove('hidden');
        document.getElementById('edit-btn-' + id).classList.add('hidden');
    }

    function cancelEdit(id) {
        document.getElementById('text-' + id).classList.remove('hidden');
        document.getElementById('form-' + id).classList.add('hidden');
        document.getElementById('actions-' + id).classList.add('hidden');
        document.getElementById('edit-btn-' + id).classList.remove('hidden');
    }
</script>

</body>
</html>