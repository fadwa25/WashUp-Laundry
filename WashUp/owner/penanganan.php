<?php
session_start();
include '../config/koneksi.php';

$toko_id = $_SESSION['toko_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $stmt = $pdo->prepare("
        INSERT INTO laundry_penanganan
        (toko_id,nama,deskripsi,tambahan_harga)
        VALUES (?,?,?,?)
    ");

    $stmt->execute([
        $toko_id,
        $_POST['nama'],
        $_POST['deskripsi'],
        $_POST['harga']
    ]);
}
?>