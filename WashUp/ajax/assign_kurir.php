<?php
session_start();
include '../config/koneksi.php';

header('Content-Type: application/json');

// ── Auth: hanya ADMIN ──
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['ok' => false, 'msg' => 'Unauthorized']); exit;
}
if ($_SESSION['role'] !== 'ADMIN') {
    echo json_encode(['ok' => false, 'msg' => 'Akses ditolak — hanya admin']); exit;
}

$admin_id = (int)$_SESSION['user_id'];

// ── Input ──
$pesanan_id = (int)($_POST['pesanan_id'] ?? 0);
$kurir_id   = (int)($_POST['kurir_id']   ?? 0);   // ini user_id si kurir

if (!$pesanan_id || !$kurir_id) {
    echo json_encode(['ok' => false, 'msg' => 'Parameter tidak lengkap']); exit;
}

// ── Validasi pesanan ada ──
$stmt = $pdo->prepare("SELECT id, status_pesanan, kurir_id FROM washup_pesanan WHERE id = ?");
$stmt->execute([$pesanan_id]);
$pesanan = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pesanan) {
    echo json_encode(['ok' => false, 'msg' => 'Pesanan tidak ditemukan']); exit;
}

if (in_array($pesanan['status_pesanan'], ['SELESAI', 'DIBATALKAN'])) {
    echo json_encode(['ok' => false, 'msg' => 'Pesanan sudah selesai atau dibatalkan']); exit;
}

// ── Validasi kurir dari tabel washup_kurir ──
// washup_kurir: id, user_id, nama, no_hp, foto, kendaraan, plat_nomor, aktif, lat_sekarang, lng_sekarang, updated_at
$stmt2 = $pdo->prepare("
    SELECT wk.user_id, wk.nama, wk.kendaraan, wk.plat_nomor, wk.aktif
    FROM washup_kurir wk
    WHERE wk.user_id = ?
");
$stmt2->execute([$kurir_id]);
$kurir = $stmt2->fetch(PDO::FETCH_ASSOC);

if (!$kurir) {
    echo json_encode(['ok' => false, 'msg' => 'Kurir tidak ditemukan di tabel washup_kurir']); exit;
}
if (!$kurir['aktif']) {
    echo json_encode(['ok' => false, 'msg' => 'Kurir tidak aktif']); exit;
}

// ── Status otomatis jadi MENUNGGU_JEMPUT setelah di-assign ──
$status_lama = $pesanan['status_pesanan'];
$status_baru = in_array($status_lama, ['MENUNGGU_KONFIRMASI','DIKONFIRMASI'])
    ? 'MENUNGGU_JEMPUT'
    : $status_lama;  // kalau re-assign saat sudah jalan, status tidak berubah

// ── Simpan ──
try {
    $pdo->beginTransaction();

    // Update pesanan
    $upd = $pdo->prepare("
        UPDATE washup_pesanan
        SET kurir_id       = ?,
            status_pesanan = ?,
            updated_at     = NOW()
        WHERE id = ?
    ");
    $upd->execute([$kurir_id, $status_baru, $pesanan_id]);

    // Catat ke washup_status_log
    // Kolom: pesanan_id, status, keterangan, changed_by, created_at
    $info_kurir   = $kurir['nama'];
    if ($kurir['kendaraan'])  $info_kurir .= ' · ' . $kurir['kendaraan'];
    if ($kurir['plat_nomor']) $info_kurir .= ' (' . $kurir['plat_nomor'] . ')';

    $keterangan = "Kurir di-assign: $info_kurir";

    $log = $pdo->prepare("
        INSERT INTO washup_status_log (pesanan_id, status, keterangan, changed_by, created_at)
        VALUES (?, ?, ?, ?, NOW())
    ");
    $log->execute([$pesanan_id, $status_baru, $keterangan, $admin_id]);

    $pdo->commit();

    echo json_encode([
        'ok'          => true,
        'msg'         => 'Kurir berhasil di-assign',
        'kurir_nama'  => $kurir['nama'],
        'kendaraan'   => trim(($kurir['kendaraan'] ?? '') . ' ' . ($kurir['plat_nomor'] ?? '')),
        'status_baru' => $status_baru,
    ]);

} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['ok' => false, 'msg' => 'Gagal assign: ' . $e->getMessage()]);
}