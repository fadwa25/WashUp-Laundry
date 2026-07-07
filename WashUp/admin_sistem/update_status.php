<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'ADMIN') {
    header("Location: ../index.php"); exit;
}

$pesanan_id = (int)($_POST['pesanan_id'] ?? 0);
$status_baru = $_POST['status_pesanan'] ?? '';

$valid_status = [
    'MENUNGGU_KONFIRMASI','DIKONFIRMASI','MENUNGGU_JEMPUT','DIJEMPUT','TIBA_DI_CUSTOMER',
    'MENUJU_LAUNDRY','DIPROSES','SELESAI_CUCI','MENUNGGU_ANTAR','DIANTAR','SELESAI','DIBATALKAN'
];

if (!$pesanan_id || !in_array($status_baru, $valid_status, true)) {
    $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Data tidak valid.'];
    header("Location: detail_order.php?id=$pesanan_id"); exit;
}

try {
    $stmt = $pdo->prepare("UPDATE washup_pesanan SET status_pesanan = ?, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$status_baru, $pesanan_id]);
    $_SESSION['flash'] = ['type' => 'ok', 'msg' => 'Status pesanan berhasil diperbarui.'];
} catch (Exception $e) {
    $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Gagal memperbarui status: ' . $e->getMessage()];
}

header("Location: detail_order.php?id=$pesanan_id");
exit;