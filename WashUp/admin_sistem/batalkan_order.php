<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'ADMIN') {
    header("Location: ../index.php"); exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: orders.php"); exit;
}

$pesanan_id = (int)($_POST['pesanan_id'] ?? 0);
$redirect   = $_POST['redirect'] ?? 'orders.php';
// Amankan redirect: hanya boleh file lokal, bukan URL luar
if (!preg_match('/^[a-zA-Z0-9_\-\.]+\.php(\?.*)?$/', $redirect)) {
    $redirect = 'orders.php';
}

if ($pesanan_id <= 0) {
    $_SESSION['flash'] = ['type'=>'err','msg'=>'Data pesanan tidak valid.'];
    header("Location: $redirect"); exit;
}

try {
    $stmt = $pdo->prepare("SELECT id, kode_pesanan, status_pesanan FROM washup_pesanan WHERE id = ?");
    $stmt->execute([$pesanan_id]);
    $pesanan = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pesanan) {
        $_SESSION['flash'] = ['type'=>'err','msg'=>'Pesanan tidak ditemukan.'];
        header("Location: $redirect"); exit;
    }

    if (in_array($pesanan['status_pesanan'], ['SELESAI','DIBATALKAN'])) {
        $_SESSION['flash'] = ['type'=>'err','msg'=>'Pesanan sudah selesai/dibatalkan, tidak bisa diubah lagi.'];
        header("Location: $redirect"); exit;
    }

    $upd = $pdo->prepare("UPDATE washup_pesanan SET status_pesanan='DIBATALKAN', updated_at=NOW() WHERE id = ?");
    $upd->execute([$pesanan_id]);

    $_SESSION['flash'] = ['type'=>'ok','msg'=>"Pesanan #{$pesanan['kode_pesanan']} berhasil dibatalkan."];

} catch (Throwable $e) {
    $_SESSION['flash'] = ['type'=>'err','msg'=>'Terjadi kesalahan sistem, coba lagi.'];
    // error_log($e->getMessage());
}

header("Location: $redirect");
exit;