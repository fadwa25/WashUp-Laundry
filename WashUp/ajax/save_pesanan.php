<?php
/**
 * ajax/save_pesanan.php
 * Simpan cart ke SESSION, lalu redirect ke checkout.
 */

// Tangkap semua error PHP supaya tidak merusak JSON output
set_error_handler(function($errno, $errstr) {
    echo json_encode(['ok' => false, 'msg' => 'PHP Error: ' . $errstr]);
    exit;
});

session_start();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'msg' => 'Method tidak valid']);
    exit;
}

// Validasi session DULU sebelum apapun
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'CUSTOMER') {
    echo json_encode(['ok' => false, 'msg' => 'Unauthorized']);
    exit;
}

// Ambil body JSON
$raw = file_get_contents('php://input');
if (!$raw) {
    echo json_encode(['ok' => false, 'msg' => 'Body kosong']);
    exit;
}

$data = json_decode($raw, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode(['ok' => false, 'msg' => 'JSON tidak valid: ' . json_last_error_msg()]);
    exit;
}

if (empty($data['items']) || empty($data['toko_id'])) {
    echo json_encode(['ok' => false, 'msg' => 'Data tidak lengkap']);
    exit;
}

/*
 * STRIP FOTO dari session — foto base64 bisa sangat besar dan
 * bikin session penuh / PHP crash. Foto disimpan terpisah di
 * $_SESSION['checkout_photos'] dan hanya dikirim saat submit checkout.
 *
 * Di session kita simpan flag saja (jumlah foto), foto aslinya
 * tetap di JS (allPhotos) dan dikirim ulang saat submit checkout.
 */
$items_clean = array_map(function($item) {
    unset($item['photos']); // hapus foto per item dari session
    return $item;
}, $data['items']);

$_SESSION['checkout_cart'] = [
    'toko_id'    => (int)$data['toko_id'],
    'items'      => $items_clean,
    'subtotal'   => (int)($data['subtotal'] ?? array_reduce($data['items'], fn($s,$i) => $s + $i['harga'] * $i['qty'], 0)),
    'created_at' => time(),
];

// Simpan jumlah foto sebagai info saja (foto dikirim ulang saat checkout submit)
$_SESSION['checkout_photo_count'] = count($data['photos'] ?? []);

echo json_encode(['ok' => true, 'redirect' => 'checkout.php']);