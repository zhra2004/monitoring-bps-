<?php
session_start();
if(!isset($_SESSION['username']) || $_SESSION['role'] != 'admin'){
    header("Location: ../login.php");
    exit;
}

include '../koneksi.php';

if(isset($_POST['create'])) {
    $username = $_POST['username'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role = $_POST['role']; // Bisa user atau operator

    $stmt = $conn->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $username, $password, $role);
    if($stmt->execute()){
        $success = "Akun berhasil dibuat!";
    } else {
        $error = "Gagal membuat akun!";
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kelola User</title>
</head>
<body>
<h1>Kelola User</h1>

<?php if(isset($success)) echo "<p style='color:green;'>$success</p>"; ?>
<?php if(isset($error)) echo "<p style='color:red;'>$error</p>"; ?>

<form method="post">
    Username: <input type="text" name="username" required><br>
    Password: <input type="password" name="password" required><br>
    Role: 
    <select name="role">
        <option value="user">User</option>
        <option value="operator">Operator</option>
    </select><br>
    <button type="submit" name="create">Buat Akun</button>
</form>

<a href="dashboard.php">Kembali ke Dashboard</a>
</body>
</html>
