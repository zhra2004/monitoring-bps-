<?php
session_start();

// helper escape output untuk HTML
function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

// Koneksi ke database
$host = "localhost";
$db   = "login_bps";
$user = "root";
$pass = "";
$conn = new mysqli($host, $user, $pass, $db);

// Cek koneksi
if ($conn->connect_error) {
    die("Koneksi gagal");
}

// Proses login jika tombol ditekan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = "Username atau password salah!";
    } else {
        // Ambil user dari database (ambil id, username, password, role saja)
        $stmt = $conn->prepare("SELECT id, username, password, role FROM users WHERE username = ? LIMIT 1");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        $login_ok = false;
        $row = null;

        if ($result && $result->num_rows === 1) {
            $row = $result->fetch_assoc();

            if ($row && password_verify($password, $row['password'])) {
                $login_ok = true;
            }
        }

        if ($stmt) $stmt->close();

        if ($login_ok) {
            // Anti session fixation
            session_regenerate_id(true);

            // Simpan session (ini penting untuk auth.php)
            $_SESSION['login'] = true;
            $_SESSION['user_id'] = (int)$row['id'];
            $_SESSION['username'] = $row['username'];
            $_SESSION['role'] = $row['role'];

            // Redirect sesuai role
            if ($row['role'] === 'admin') {
                 header("Location: admin/dashboard.php");
            } elseif ($row['role'] === 'operator') {
                header("Location: admin/dashboard.php");
            } else {
                header("Location: admin/dashboard.php");
            }
            exit;

        } else {
            // Samakan pesan agar tidak mudah tebak username valid
            $error = "Username atau password salah!";
        }
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Login</title>
    <link rel="stylesheet" href="admin/style.css">
</head>
<body class="login-page">

<div class="login-box">
    <img src="images/logo.jpg" class="logo">

    <p class="instansi">
        Badan Pusat Statistik<br>
        Kota Ambon
    </p>

    <h2>Login</h2>

    <?php if (isset($error)) : ?>
        <p style="color:red;"><?= e($error) ?></p>
    <?php endif; ?>

    <form action="" method="POST">
        <input type="text" name="username" placeholder="Username" required>
        <input type="password" name="password" placeholder="Password" required>
        <button type="submit" name="login">Masuk</button>
    </form>
</div>

</body>
</html>
