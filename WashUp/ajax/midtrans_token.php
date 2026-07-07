<?php
/**
 * ajax/midtrans_token.php
 *
 * Dipanggil dari checkout.php saat metode bayar = EWALLET atau BANK.
 * Menghitung ulang total di server (lihat _checkout_helper.php), lalu minta
 * Snap Token ke Midtrans. Detail order "yang dipercaya" disimpan di session
 * (bukan cuma dikirim balik ke browser), supaya save_checkout.php nanti
 * tidak perlu (dan tidak boleh) percaya angka dari client lagi.
 */

session_start();
header('Content-Type: application/json');

require '../config/koneksi.php';
require '../config/midtrans_config.php';
require '_checkout_helper.php';

function respond(bool $ok, array $extra = [], int $httpCode = 200): void {
    http_response_code($httpCode);
    echo json_encode(array_merge(['ok' => $ok], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'CUSTOMER') {
    respond(false, ['msg' => 'Sesi login tidak valid. Silakan login ulang.'], 401);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    respond(false, ['msg' => 'Data permintaan tidak valid.'], 400);
}

$userId = (int)$_SESSION['user_id'];

try {
    $order = checkout_build_trusted_order($pdo, $userId, $input);

    if ($order['total'] <= 0) {
        throw new Exception('Total pembayaran tidak valid.');
    }

    // order_id unik untuk Midtrans. Prefix WU = WashUp, biar gampang dikenali di dashboard Midtrans.
    $orderId = 'WU-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));

    $itemDetails = [];
    foreach ($order['items'] as $item) {
        $itemDetails[] = [
            'id'       => 'ITEM',
            'name'     => mb_substr((string)($item['name'] ?? 'Item Laundry'), 0, 50),
            'price'    => (int)$item['harga'],
            'quantity' => (int)$item['qty'],
        ];
    }
    $itemDetails[] = [
        'id'       => 'ONGKIR',
        'name'     => 'Ongkos Kirim',
        'price'    => (int)$order['ongkir'],
        'quantity' => 1,
    ];

    $addr = $order['alamat'];
    $namaPenerima = trim((string)($addr['nama_penerima'] ?? 'Pelanggan'));
    $parts = explode(' ', $namaPenerima, 2);

    $snapPayload = [
        'transaction_details' => [
            'order_id'     => $orderId,
            'gross_amount' => $order['total'],
        ],
        'item_details' => $itemDetails,
        'customer_details' => [
            'first_name' => $parts[0] ?: 'Pelanggan',
            'last_name'  => $parts[1] ?? '',
            'phone'      => $addr['no_hp'] ?? '',
        ],
        // batasi channel sesuai pilihan pelanggan di UI (E-Wallet vs Transfer Bank)
        'enabled_payments' => $order['metode_bayar'] === 'EWALLET'
            ? ['gopay', 'shopeepay']
            : ['bca_va', 'bni_va', 'bri_va', 'permata_va', 'other_va'],
    ];

    $midtransResponse = midtrans_request(MIDTRANS_SNAP_URL, $snapPayload);

    if (empty($midtransResponse['token'])) {
        throw new Exception('Midtrans tidak mengembalikan token.');
    }

    // Simpan order yang sudah divalidasi di session, dikunci oleh order_id.
    // save_checkout.php WAJIB mengambil data dari sini, bukan dari payload browser.
    $order['snap_token'] = $midtransResponse['token'];
    if (!isset($_SESSION['pending_orders'])) $_SESSION['pending_orders'] = [];
    $_SESSION['pending_orders'][$orderId] = $order;

    respond(true, [
        'token'    => $midtransResponse['token'],
        'order_id' => $orderId,
    ]);
} catch (Throwable $e) {
    error_log('[midtrans_token] ' . $e->getMessage());
    respond(false, ['msg' => $e->getMessage()], 400);
}
