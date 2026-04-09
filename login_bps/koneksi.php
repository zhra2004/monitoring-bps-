<?php
$conn = mysqli_connect("localhost", "root", "", "login_bps");

if (!$conn) {
    die("Koneksi gagal: " . mysqli_connect_error());
}
