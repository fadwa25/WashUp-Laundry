<?php
session_start();
include '../config/koneksi.php';

// Hanya KURIR yang boleh toggle status dirinya sendiri
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'KURIR') {
    header("Location: ../index.php"); exit;
}

$user_id = (int)$_SESSION['user_id'];

// Flip nilai aktif: 1 → 0, 0 → 1
$stmt = $pdo->prepare("
    UPDATE washup_kurir
    SET aktif      = IF(aktif = 1, 0, 1),
        updated_at = NOW()
    WHERE user_id  = ?
");
$stmt->execute([$user_id]);

// Kembali ke dashboard kurir
header("Location: ../kurir/dashboard.php"); exit;