<?php
/**
 * ajax/get_kurir_location.php
 *
 * Dipanggil setiap 3 detik oleh tracking.php saat kurir sedang bergerak.
 * Hanya aktif saat status pesanan: DIJEMPUT, TIBA_DI_CUSTOMER,
 * MENUJU_LAUNDRY, DIANTAR.
 *
 * Kurir update lokasinya sendiri dari dashboard kurir (file terpisah).
 * Di sini kita cukup baca kolom lat_sekarang & lng_sekarang di washup_kurir.
 *
 * GET params:
 *   id   = pesanan_id
 *   tipe = JEMPUT | ANTAR
 *
 * Response:
 * {
 *   ok: true,
 *   lat: -6.123,
 *   lng: 106.456,
 *   updated_at: "14:32"
 * }
 */

session_start();
header('Content-Type: application/json');
include '../config/koneksi.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['ok'=>false,'msg'=>'Unauthorized']); exit;
}

$user_id    = (int)$_SESSION['user_id'];
$pesanan_id = (int)($_GET['id']   ?? 0);
$tipe       = in_array($_GET['tipe'] ?? '', ['JEMPUT','ANTAR']) ? $_GET['tipe'] : 'JEMPUT';

if (!$pesanan_id) { echo json_encode(['ok'=>false]); exit; }

/* Validasi pesanan milik user ini */
$stmt = $pdo->prepare("SELECT id FROM washup_pesanan WHERE id = ? AND customer_id = ?");
$stmt->execute([$pesanan_id, $user_id]);
if (!$stmt->fetch()) { echo json_encode(['ok'=>false,'msg'=>'Unauthorized']); exit; }

/* Ambil lokasi kurir via join pengiriman → kurir */
$stmt = $pdo->prepare("
    SELECT k.lat_sekarang, k.lng_sekarang, k.updated_at
    FROM washup_pengiriman pg
    JOIN washup_kurir k ON k.id = pg.kurir_id
    WHERE pg.pesanan_id = ? AND pg.tipe = ?
    LIMIT 1
");
$stmt->execute([$pesanan_id, $tipe]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row || !$row['lat_sekarang']) {
    echo json_encode(['ok'=>false,'msg'=>'Lokasi belum tersedia']); exit;
}

echo json_encode([
    'ok'         => true,
    'lat'        => (float)$row['lat_sekarang'],
    'lng'        => (float)$row['lng_sekarang'],
    'updated_at' => date('H:i', strtotime($row['updated_at'])),
]);