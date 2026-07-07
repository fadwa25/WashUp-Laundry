<?php
/**
 * ajax/save_rating.php
 *
 * Customer submit rating setelah pesanan SELESAI.
 *
 * POST JSON:
 * {
 *   pesanan_id     : int,
 *   rating_laundry : int (1–5),
 *   ulasan_laundry : string,
 *   rating_kurir   : int (1–5),
 *   ulasan_kurir   : string
 * }
 */

session_start();
header('Content-Type: application/json');
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'CUSTOMER') {
    echo json_encode(['ok'=>false,'msg'=>'Unauthorized']); exit;
}

$user_id = (int)$_SESSION['user_id'];
$raw     = file_get_contents('php://input');
$data    = json_decode($raw, true);

if (!$data || empty($data['pesanan_id'])) {
    echo json_encode(['ok'=>false,'msg'=>'Data tidak lengkap']); exit;
}

$pesanan_id = (int)$data['pesanan_id'];

/* Validasi pesanan milik user dan sudah SELESAI */
$stmt = $pdo->prepare("
    SELECT id FROM washup_pesanan
    WHERE id = ? AND customer_id = ? AND status_pesanan = 'SELESAI'
");
$stmt->execute([$pesanan_id, $user_id]);
if (!$stmt->fetch()) {
    echo json_encode(['ok'=>false,'msg'=>'Pesanan belum selesai atau bukan milik Anda']); exit;
}

/* Cek sudah pernah rating */
$stmt = $pdo->prepare("SELECT id FROM washup_rating WHERE pesanan_id = ?");
$stmt->execute([$pesanan_id]);
if ($stmt->fetch()) {
    echo json_encode(['ok'=>false,'msg'=>'Sudah pernah memberi rating']); exit;
}

/* Simpan */
$stmt = $pdo->prepare("
    INSERT INTO washup_rating
      (pesanan_id, customer_id, rating_laundry, ulasan_laundry, rating_kurir, ulasan_kurir)
    VALUES (?, ?, ?, ?, ?, ?)
");
$stmt->execute([
    $pesanan_id,
    $user_id,
    max(1, min(5, (int)($data['rating_laundry'] ?? 5))),
    trim($data['ulasan_laundry'] ?? ''),
    max(1, min(5, (int)($data['rating_kurir']   ?? 5))),
    trim($data['ulasan_kurir']   ?? ''),
]);

echo json_encode(['ok'=>true]);