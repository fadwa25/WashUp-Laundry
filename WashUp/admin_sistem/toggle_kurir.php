<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'ADMIN') {
    header("Location: ../index.php"); exit;
}

$redirect = $_POST['redirect'] ?? 'kurir.php';
if (!preg_match('/^[a-zA-Z0-9_\.\?\=\&]+$/', $redirect)) {
    $redirect = 'kurir.php';
}

$kurir_id = (int)($_POST['kurir_id'] ?? 0);

if (!$kurir_id) {
    $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Kurir tidak valid.'];
    header("Location: $redirect"); exit;
}

try {
    $stmt = $pdo->prepare("SELECT nama FROM users WHERE id = ? AND role = 'KURIR'");
    $stmt->execute([$kurir_id]);
    $nama = $stmt->fetchColumn();

    if (!$nama) {
        $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Kurir tidak ditemukan.'];
        header("Location: $redirect"); exit;
    }

    $upd = $pdo->prepare("UPDATE washup_kurir SET aktif = 1 - aktif WHERE user_id = ?");
    $upd->execute([$kurir_id]);

    $stat = $pdo->prepare("SELECT aktif FROM washup_kurir WHERE user_id = ?");
    $stat->execute([$kurir_id]);
    $aktif_now = $stat->fetchColumn();

    $_SESSION['flash'] = [
        'type' => 'ok',
        'msg'  => 'Kurir ' . $nama . ' berhasil ' . ($aktif_now ? 'diaktifkan' : 'dinonaktifkan') . '.'
    ];
} catch (Exception $e) {
    $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Gagal memproses: ' . $e->getMessage()];
}

header("Location: $redirect");
exit;