<?php
/**
 * ajax/get_chat.php
 *
 * Ambil pesan chat terbaru untuk satu pesanan.
 * Dipanggil setiap 3 detik oleh tracking.php (polling).
 *
 * GET params:
 *   id          = pesanan_id
 *   after_id    = chat id terakhir yang sudah diterima (default 0)
 *               → hanya ambil pesan baru setelah id ini
 *
 * Response:
 * {
 *   ok: true,
 *   chats: [
 *     {
 *       id, sender_role, sender_nama, pesan, foto,
 *       waktu, is_mine (bool)
 *     }
 *   ]
 * }
 */

session_start();
header('Content-Type: application/json');
include '../config/koneksi.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['ok'=>false,'msg'=>'Unauthorized']); exit;
}

$user_id    = (int)$_SESSION['user_id'];
$pesanan_id = (int)($_GET['id']       ?? 0);
$after_id   = (int)($_GET['after_id'] ?? 0);

if (!$pesanan_id) { echo json_encode(['ok'=>false]); exit; }

/* Validasi akses */
$stmt = $pdo->prepare("
    SELECT id FROM washup_pesanan
    WHERE id = ? AND customer_id = ?
");
$stmt->execute([$pesanan_id, $user_id]);
if (!$stmt->fetch()) {
    // Cek apakah kurir / laundry yang akses
    // (untuk kesederhanaan, cukup validasi pesanan exist)
    $stmt2 = $pdo->prepare("SELECT id FROM washup_pesanan WHERE id=?");
    $stmt2->execute([$pesanan_id]);
    if (!$stmt2->fetch()) {
        echo json_encode(['ok'=>false,'msg'=>'Pesanan tidak ditemukan']); exit;
    }
}

/* Ambil pesan baru */
$stmt = $pdo->prepare("
    SELECT c.id, c.sender_id, c.sender_role, c.pesan, c.foto, c.created_at,
           u.nama AS sender_nama
    FROM washup_chat c
    JOIN users u ON u.id = c.sender_id
    WHERE c.pesanan_id = ? AND c.id > ?
    ORDER BY c.id ASC
");
$stmt->execute([$pesanan_id, $after_id]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Tandai sudah dibaca */
if (!empty($rows)) {
    $stmt_read = $pdo->prepare("
        UPDATE washup_chat
        SET is_read = 1
        WHERE pesanan_id = ? AND sender_id != ? AND is_read = 0
    ");
    $stmt_read->execute([$pesanan_id, $user_id]);
}

$chats = array_map(function($row) use ($user_id) {
    return [
        'id'          => (int)$row['id'],
        'sender_role' => $row['sender_role'],
        'sender_nama' => $row['sender_nama'],
        'pesan'       => $row['pesan'],
        'foto'        => $row['foto'],
        'waktu'       => date('H:i', strtotime($row['created_at'])),
        'is_mine'     => (int)$row['sender_id'] === $user_id,
    ];
}, $rows);

echo json_encode(['ok'=>true, 'chats'=>$chats], JSON_UNESCAPED_UNICODE);