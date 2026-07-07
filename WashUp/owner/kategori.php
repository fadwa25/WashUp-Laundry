<?php
session_start();
include '../config/koneksi.php';

if ($_SESSION['role'] !== 'OWNER') {
    exit;
}

$toko_id = $_SESSION['toko_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nama = $_POST['nama'];
    $icon = $_POST['icon'];
    $deskripsi = $_POST['deskripsi'];

    $stmt = $pdo->prepare("
        INSERT INTO laundry_kategori
        (toko_id,nama,icon,deskripsi)
        VALUES (?,?,?,?)
    ");

    $stmt->execute([
        $toko_id,
        $nama,
        $icon,
        $deskripsi
    ]);
}
?>

<form method="POST">
    <input type="text" name="nama" placeholder="Nama kategori">

    <input type="text" name="icon" placeholder="Emoji/icon">

    <textarea name="deskripsi"></textarea>

    <button type="submit">
        Simpan
    </button>
</form>