<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'ADMIN') {
    header("Location: ../index.php"); exit;
}

$redirect   = $_POST['redirect'] ?? 'dashboard.php';
// Only allow redirecting within this admin folder for safety
if (!preg_match('/^[a-zA-Z0-9_\.\?\=\&]+$/', $redirect)) {
    $redirect = 'dashboard.php';
}

$pesanan_id = (int)($_POST['pesanan_id'] ?? 0);
$kurir_id   = $_POST['kurir_id'] ?? '';

if (!$pesanan_id) {
    $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Pesanan tidak valid.'];
    header("Location: $redirect"); exit;
}

try {
    if ($kurir_id === '' ) {
        // Unassign
        $stmt = $pdo->prepare("UPDATE washup_pesanan SET kurir_id = NULL, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$pesanan_id]);
        $_SESSION['flash'] = ['type' => 'ok', 'msg' => 'Kurir berhasil dilepas dari pesanan.'];
    } else {
        $kurir_id = (int)$kurir_id;

        // Pastikan user tersebut benar kurir
        $check = $pdo->prepare("SELECT u.id FROM users u JOIN washup_kurir kp ON kp.user_id = u.id WHERE u.id = ? AND u.role = 'KURIR'");
        $check->execute([$kurir_id]);
        if (!$check->fetch()) {
            $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Kurir tidak ditemukan.'];
            header("Location: $redirect"); exit;
        }

        // Ambil pesanan saat ini agar status ikut disesuaikan bila masih di tahap awal
        $curr = $pdo->prepare("SELECT status_pesanan FROM washup_pesanan WHERE id = ?");
        $curr->execute([$pesanan_id]);
        $status_now = $curr->fetchColumn();

        $new_status = $status_now;
        if (in_array($status_now, ['MENUNGGU_KONFIRMASI', 'DIKONFIRMASI', 'MENUNGGU_JEMPUT'], true)) {
            $new_status = 'MENUNGGU_JEMPUT';
        }

        $stmt = $pdo->prepare("UPDATE washup_pesanan SET kurir_id = ?, status_pesanan = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$kurir_id, $new_status, $pesanan_id]);

        $_SESSION['flash'] = ['type' => 'ok', 'msg' => 'Kurir berhasil ditugaskan ke pesanan.'];
    }
} catch (Exception $e) {
    $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Gagal memproses: ' . $e->getMessage()];
}

header("Location: $redirect");
exit;