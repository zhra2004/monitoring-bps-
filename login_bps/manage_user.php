<?php
session_start();
if($_SESSION['role'] != 'admin'){
    header("Location: ../login.php");
    exit;
}

include "../koneksi.php";

if(isset($_POST['buat'])){
    $username = $_POST['username'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role = $_POST['role'];

    $stmt = $conn->prepare("INSERT INTO users VALUES(NULL, ?, ?, ?)");
    $stmt->bind_param("sss", $username, $password, $role);
    if($stmt->execute()){
        $success = "Akun berhasil dibuat!";
    } else {
        $error = "Gagal membuat akun!";
    }
    $stmt->close();
}
?>
<form method="post">
    <input type="text" name="username" placeholder="Username" required>
    <input type="password" name="password" placeholder="Password" required>
    <select name="role">
        <option value="admin">Admin</option>
        <option value="operator">Operator</option>
        <option value="user">User</option>
    </select>
    <button name="buat">Buat Akun</button>
</form>
