<?php
/**
 * ajax/send_chat.php
 *
 * Kirim pesan chat dalam konteks satu pesanan.
 * Bisa dari CUSTOMER, LAUNDRY, atau KURIR.
 *
 * POST JSON:
 * {
 *   pesanan_id : int,
 *   pesan      : string,
 *   foto       : base64 string (opsional)
 * }
 *
 * Response: { ok: true, chat_id: int }
 */

session_start();
header('Content-Type: application/json');
include '../config/koneksi.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['ok'=>false,'msg'=>'Unauthorized']); exit;
}

$user_id = (int)$_SESSION['user_id'];
$role    = $_SESSION['role'] ?? 'CUSTOMER';

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!$data || empty($data['pesanan_id']) || empty(trim($data['pesan'] ?? ''))) {
    echo json_encode(['ok'=>false,'msg'=>'Data tidak lengkap']); exit;
}

$pesanan_id = (int)$data['pesanan_id'];

/* Validasi: user harus terlibat di pesanan ini */
$auth_ok = false;
if ($role === 'CUSTOMER') {
    $stmt = $pdo->prepare("SELECT id FROM washup_pesanan WHERE id=? AND customer_id=?");
    $stmt->execute([$pesanan_id, $user_id]);
    $auth_ok = (bool)$stmt->fetch();
} elseif ($role === 'LAUNDRY') {
    $stmt = $pdo->prepare("
        SELECT p.id FROM washup_pesanan p
        JOIN laundry_toko t ON t.id = p.toko_id
        WHERE p.id=? AND t.user_id=?
    ");
    $stmt->execute([$pesanan_id, $user_id]);
    $auth_ok = (bool)$stmt->fetch();
} elseif ($role === 'KURIR') {
    $stmt = $pdo->prepare("
        SELECT pg.id FROM washup_pengiriman pg
        JOIN washup_kurir k ON k.id = pg.kurir_id
        WHERE pg.pesanan_id=? AND k.user_id=?
    ");
    $stmt->execute([$pesanan_id, $user_id]);
    $auth_ok = (bool)$stmt->fetch();
} elseif ($role === 'ADMIN') {
    $auth_ok = true;
}

if (!$auth_ok) { echo json_encode(['ok'=>false,'msg'=>'Akses ditolak']); exit; }

/* Simpan foto chat kalau ada */
$foto_path = null;
if (!empty($data['foto']) && strpos($data['foto'], 'base64,')!== false) {
    $dir = '../uploads/chat/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $bin  = base64_decode(explode('base64,', $data['foto'])[1]);
    $name = 'chat_' . uniqid() . '.jpg';
    if (file_put_contents($dir . $name, $bin)) {
        $foto_path = 'uploads/chat/' . $name;
    }
}

/* Insert chat */
$stmt = $pdo->prepare("
    INSERT INTO washup_chat (pesanan_id, sender_id, sender_role, pesan, foto)
    VALUES (?, ?, ?, ?, ?)
");
$stmt->execute([
    $pesanan_id,
    $user_id,
    $role,
    trim($data['pesan']),
    $foto_path,
]);
$chat_id = $pdo->lastInsertId();

/* Kirim notifikasi ke pihak lain */
// Tentukan siapa penerima notif (semua yg terlibat kecuali pengirim)
$stmt_p = $pdo->prepare("SELECT customer_id, toko_id FROM washup_pesanan WHERE id=?");
$stmt_p->execute([$pesanan_id]);
$p = $stmt_p->fetch();

$penerima = [];
if ($role !== 'CUSTOMER' && $p) $penerima[] = $p['customer_id'];
if ($role !== 'LAUNDRY' && $p) {
    $stmt_own = $pdo->prepare("SELECT user_id FROM laundry_toko WHERE id=?");
    $stmt_own->execute([$p['toko_id']]);
    $own = $stmt_own->fetch();
    if ($own) $penerima[] = $own['user_id'];
}

$sender_label = ['CUSTOMER'=>'Pelanggan','LAUNDRY'=>'Laundry','KURIR'=>'Kurir','ADMIN'=>'Admin'][$role] ?? $role;
foreach (array_unique($penerima) as $uid) {
    $stmt_n = $pdo->prepare("
        INSERT INTO washup_notifikasi (user_id, tipe, judul, isi, ref_id)
        VALUES (?, 'CHAT_BARU', ?, ?, ?)
    ");
    $stmt_n->execute([
        $uid,
        'Pesan baru dari ' . $sender_label,
        substr(trim($data['pesan']), 0, 80),
        $pesanan_id,
    ]);
}

echo json_encode(['ok'=>true, 'chat_id'=>(int)$chat_id]);