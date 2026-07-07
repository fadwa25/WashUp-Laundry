<?php
session_start();
include '../config/koneksi.php';

/* ── GUARD ── */
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php"); exit;
}
if ($_SESSION['role'] !== 'KURIR') {
    header("Location: ../index.php"); exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: dashboard.php"); exit;
}

$user_id     = (int)$_SESSION['user_id'];
$pesanan_id  = (int)($_POST['pesanan_id'] ?? 0);
$status_baru = trim($_POST['status'] ?? '');

/* ── WHITELIST TRANSISI STATUS KURIR ──
 * Kunci = status saat ini, Value = status tujuan yang diizinkan.
 * Ini WAJIB dicek di server, jangan percaya input form begitu saja,
 * supaya kurir tidak bisa "lompat" status lewat request manual.
 *
 * Alur kurir: MENUNGGU_JEMPUT -> DIJEMPUT -> TIBA_DI_CUSTOMER
 *             -> MENUJU_LAUNDRY -> DIPROSES (tiba di laundry, serah terima ke laundry)
 *
 * Alur antar (setelah laundry selesai proses) tetap didukung:
 *             MENUNGGU_ANTAR -> DIANTAR -> SELESAI
 */
$allowed_transition = [
    'MENUNGGU_JEMPUT'  => 'DIJEMPUT',
    'DIJEMPUT'         => 'TIBA_DI_CUSTOMER',
    'TIBA_DI_CUSTOMER' => 'MENUJU_LAUNDRY',
    'MENUJU_LAUNDRY'   => 'DIPROSES',
    'MENUNGGU_ANTAR'   => 'DIANTAR',
    'DIANTAR'          => 'SELESAI',
];

/* ── LABEL UTK PESAN SUKSES ── */
$status_label = [
    'DIJEMPUT'         => 'Menuju lokasi jemput',
    'TIBA_DI_CUSTOMER' => 'Tiba di lokasi customer',
    'MENUJU_LAUNDRY'   => 'Menuju laundry',
    'DIPROSES'         => 'Tiba di laundry, cucian diserahkan',
    'DIANTAR'          => 'Sedang mengantar ke customer',
    'SELESAI'          => 'Pesanan selesai diterima customer',
];

if ($pesanan_id <= 0 || $status_baru === '') {
    $_SESSION['flash_error'] = 'Data tidak lengkap.';
    header("Location: dashboard.php"); exit;
}

try {
    $pdo->beginTransaction();

    /* Ambil status saat ini + pastikan pesanan ini milik kurir yang login.
       FOR UPDATE untuk mencegah race condition kalau ada 2 request bersamaan. */
    $stmt = $pdo->prepare("
        SELECT id, status_pesanan
        FROM washup_pesanan
        WHERE id = ? AND kurir_id = ?
        FOR UPDATE
    ");
    $stmt->execute([$pesanan_id, $user_id]);
    $pesanan = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pesanan) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Pesanan tidak ditemukan atau bukan milikmu.';
        header("Location: dashboard.php"); exit;
    }

    $status_saat_ini = $pesanan['status_pesanan'];

    /* Validasi transisi: status tujuan HARUS sesuai whitelist dari status saat ini */
    if (
        !isset($allowed_transition[$status_saat_ini]) ||
        $allowed_transition[$status_saat_ini] !== $status_baru
    ) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Perubahan status tidak valid untuk kondisi pesanan saat ini.';
        header("Location: dashboard.php"); exit;
    }

    /* Eksekusi update */
    $upd = $pdo->prepare("
        UPDATE washup_pesanan
        SET status_pesanan = ?, updated_at = NOW()
        WHERE id = ? AND kurir_id = ?
    ");
    $upd->execute([$status_baru, $pesanan_id, $user_id]);

    $pdo->commit();

    $label = $status_label[$status_baru] ?? $status_baru;
    $_SESSION['flash_success'] = "Status pesanan diperbarui: {$label}.";

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['flash_error'] = 'Terjadi kesalahan sistem, coba lagi.';
    // error_log($e->getMessage()); // aktifkan kalau perlu logging
}

header("Location: dashboard.php");
exit;