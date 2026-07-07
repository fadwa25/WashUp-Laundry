<?php
/**
 * ajax/get_kurir_status.php
 *
 * Dipakai oleh customer/tracking_kurir.php (polling tiap 5 detik).
 * Mengembalikan status terkini pesanan + data kurir jemput.
 *
 * GET: id = pesanan_id
 */

session_start();
include '../config/koneksi.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'CUSTOMER') {
    echo json_encode(['ok'=>false,'msg'=>'Unauthorized']); exit;
}

$user_id    = (int)$_SESSION['user_id'];
$pesanan_id = (int)($_GET['id'] ?? 0);
if (!$pesanan_id) { echo json_encode(['ok'=>false]); exit; }

/* ── Pesanan ── */
$stmt = $pdo->prepare("
    SELECT p.status_pesanan, p.toko_id, p.customer_id
    FROM washup_pesanan p
    WHERE p.id = ? AND p.customer_id = ?
");
$stmt->execute([$pesanan_id, $user_id]);
$pesanan = $stmt->fetch();
if (!$pesanan) { echo json_encode(['ok'=>false,'msg'=>'Not found']); exit; }

/* ── Kurir JEMPUT ── */
$stmt = $pdo->prepare("
    SELECT pg.kurir_id, pg.status AS pengiriman_status,
           u.nama AS kurir_nama, u.no_hp AS kurir_hp, u.foto AS kurir_foto,
           k.kendaraan, k.plat_nomor
    FROM washup_pengiriman pg
    JOIN users             u  ON u.id       = pg.kurir_id
    JOIN washup_kurir_data k  ON k.user_id  = pg.kurir_id
    WHERE pg.pesanan_id = ? AND pg.tipe = 'JEMPUT'
    ORDER BY pg.id DESC LIMIT 1
");
$stmt->execute([$pesanan_id]);
$kurir = $stmt->fetch() ?: null;

/* ── Unread chat ── */
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM washup_chat
    WHERE pesanan_id=? AND sender_id!=? AND is_read=0
");
$stmt->execute([$pesanan_id, $user_id]);
$unread = (int)$stmt->fetchColumn();

echo json_encode([
    'ok'          => true,
    'status'      => $pesanan['status_pesanan'],
    'kurir'       => $kurir,
    'unread_chat' => $unread,
]);