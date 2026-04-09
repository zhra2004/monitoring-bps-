<?php
// Koneksi database
$conn = new mysqli("localhost", "root", "", "login_bps");
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

// Data akun
$username = "admin";
$password = "admin123";
$role     = "admin"; // admin / operator / user

// Hash password
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// UPSERT (insert atau update jika username sudah ada)
$sql = "
    INSERT INTO users (username, password, role)
    VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE
        password = VALUES(password),
        role = VALUES(role)
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Prepare gagal: " . $conn->error);
}

$stmt->bind_param("sss", $username, $hashed_password, $role);
$stmt->execute();

if ($stmt->affected_rows > 0) {
    echo "User berhasil dibuat / diperbarui!<br>";
    echo "Username: <b>$username</b><br>";
    echo "Password: <b>$password</b><br>";
    echo "Role: <b>$role</b>";
} else {
    echo "Tidak ada perubahan (data sama persis).";
}

$stmt->close();
$conn->close();
?>