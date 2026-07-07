<?php
/**
 * ajax/_checkout_helper.php
 *
 * Kumpulan fungsi yang dipakai bareng oleh midtrans_token.php dan save_checkout.php.
 *
 * PRINSIP KEAMANAN PENTING:
 * Item & harga TIDAK PERNAH diambil dari data yang dikirim browser (payload JS),
 * karena itu bisa diubah lewat DevTools (harga jadi Rp1, total jadi Rp0, dst).
 * Semua harga dihitung ulang di server dari $_SESSION['checkout_cart'] yang
 * sudah diisi sebelumnya oleh halaman keranjang/toko (sebelum checkout.php dibuka).
 */

/**
 * Ambil cart yang tersimpan di session & hitung subtotal ulang dari sana.
 * Melempar Exception kalau cart kosong / tidak valid.
 */
function checkout_get_trusted_cart(): array {
    if (empty($_SESSION['checkout_cart']) || empty($_SESSION['checkout_cart']['items'])) {
        throw new Exception('Keranjang tidak ditemukan di sesi. Silakan ulangi dari halaman toko.');
    }
    $cart = $_SESSION['checkout_cart'];

    $subtotal = 0;
    foreach ($cart['items'] as $item) {
        if (!isset($item['harga'], $item['qty'])) {
            throw new Exception('Data item pada keranjang tidak lengkap.');
        }
        $subtotal += (int)$item['harga'] * (int)$item['qty'];
    }

    $cart['subtotal'] = $subtotal; // override, jangan percaya subtotal versi lama di session kalau ada drift
    return $cart;
}

/**
 * Ambil alamat customer dari DB, pastikan memang milik user yang sedang login
 * (mencegah orang lain memakai alamat/koordinat orang lain untuk mengakali ongkir).
 */
function checkout_get_owned_address(PDO $pdo, int $userId, int $alamatId): array {
    $stmt = $pdo->prepare("SELECT * FROM washup_alamat WHERE id = ? AND user_id = ?");
    $stmt->execute([$alamatId, $userId]);
    $addr = $stmt->fetch();
    if (!$addr) {
        throw new Exception('Alamat tidak valid atau bukan milik akun ini.');
    }
    return $addr;
}

function checkout_get_toko(PDO $pdo, int $tokoId): array {
    $stmt = $pdo->prepare("SELECT * FROM laundry_toko WHERE id = ?");
    $stmt->execute([$tokoId]);
    $toko = $stmt->fetch();
    if (!$toko) {
        throw new Exception('Toko laundry tidak ditemukan.');
    }
    return $toko;
}

/** Rumus jarak sama persis dengan versi JS di checkout.php, biar ongkir konsisten. */
function checkout_haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $R  = 6371;
    $dL = deg2rad($lat2 - $lat1);
    $dN = deg2rad($lng2 - $lng1);
    $a  = sin($dL / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dN / 2) ** 2;
    return $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

function checkout_hitung_ongkir(?float $tokoLat, ?float $tokoLng, ?float $addrLat, ?float $addrLng): int {
    if (!$tokoLat || !$tokoLng || !$addrLat || !$addrLng) {
        return 2000; // fallback minimum, sama seperti default di JS
    }
    $km  = checkout_haversine_km($tokoLat, $tokoLng, $addrLat, $addrLng);
    $raw = max(2000, round(2000 + max(0, $km - 1) * 1500));
    return (int)(ceil($raw / 500) * 500);
}

const VALID_SESI  = ['PAGI', 'SORE'];
const VALID_BAYAR = ['CASH', 'EWALLET', 'BANK'];

function checkout_validate_common(array $in): array {
    $tokoId   = (int)($in['toko_id'] ?? 0);
    $alamatId = (int)($in['alamat_id'] ?? 0);
    $sesi     = strtoupper(trim($in['sesi_jemput'] ?? ''));
    $tanggal  = trim($in['tanggal_jemput'] ?? '');
    $bayar    = strtoupper(trim($in['metode_bayar'] ?? ''));
    $catatan  = trim($in['catatan'] ?? '');

    if ($tokoId <= 0)               throw new Exception('Toko tidak valid.');
    if ($alamatId <= 0)             throw new Exception('Pilih alamat penjemputan dulu.');
    if (!in_array($sesi, VALID_SESI, true))   throw new Exception('Sesi penjemputan tidak valid.');
    if (!in_array($bayar, VALID_BAYAR, true)) throw new Exception('Metode pembayaran tidak valid.');

    // Tanggal jemput minimal hari ini, maksimal 7 hari ke depan (samakan dengan generator di checkout.php)
    $today = new DateTime('today');
    $max   = (new DateTime('today'))->modify('+6 days');
    try {
        $d = new DateTime($tanggal);
    } catch (Exception $e) {
        throw new Exception('Format tanggal jemput tidak valid.');
    }
    if ($d < $today || $d > $max) {
        throw new Exception('Tanggal jemput di luar rentang yang diperbolehkan.');
    }

    return [
        'toko_id'        => $tokoId,
        'alamat_id'      => $alamatId,
        'sesi_jemput'    => $sesi,
        'tanggal_jemput' => $tanggal,
        'metode_bayar'   => $bayar,
        'catatan'        => mb_substr($catatan, 0, 500),
    ];
}

/**
 * Susun order yang "dipercaya server": cart dari session + alamat/toko dari DB
 * + ongkir dihitung ulang. Dipakai baik oleh midtrans_token.php maupun save_checkout.php
 * (untuk metode CASH yang tidak melalui midtrans_token.php sama sekali).
 */
function checkout_build_trusted_order(PDO $pdo, int $userId, array $in): array {
    $common = checkout_validate_common($in);
    $cart   = checkout_get_trusted_cart();

    if ((int)$cart['toko_id'] !== $common['toko_id']) {
        throw new Exception('Toko pada keranjang tidak cocok dengan permintaan.');
    }

    $toko  = checkout_get_toko($pdo, $common['toko_id']);
    $addr  = checkout_get_owned_address($pdo, $userId, $common['alamat_id']);
    $ongkir = checkout_hitung_ongkir(
        isset($toko['lat']) ? (float)$toko['lat'] : null,
        isset($toko['lng']) ? (float)$toko['lng'] : null,
        isset($addr['lat']) ? (float)$addr['lat'] : null,
        isset($addr['lng']) ? (float)$addr['lng'] : null
    );

    $subtotal = (int)$cart['subtotal'];
    $total    = $subtotal + $ongkir;

    return array_merge($common, [
        'user_id'  => $userId,
        'items'    => $cart['items'],
        'subtotal' => $subtotal,
        'ongkir'   => $ongkir,
        'total'    => $total,
        'toko'     => $toko,
        'alamat'   => $addr,
    ]);
}

/** POST JSON ke Midtrans, dengan Basic Auth pakai Server Key. */
function midtrans_request(string $url, array $body): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'POST',
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode(MIDTRANS_SERVER_KEY . ':'),
        ],
        CURLOPT_TIMEOUT => 20,
    ]);
    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new Exception('Gagal menghubungi Midtrans: ' . $err);
    }
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $decoded = json_decode($raw, true) ?? [];
    if ($httpCode >= 300) {
        $msg = $decoded['error_messages'][0] ?? ('HTTP ' . $httpCode);
        throw new Exception('Midtrans menolak permintaan: ' . $msg);
    }
    return $decoded;
}

/** GET status transaksi dari Midtrans (server-to-server, tidak bisa dipalsukan dari browser). */
function midtrans_get_status(string $orderId): array {
    $ch = curl_init(MIDTRANS_STATUS_URL . '/' . rawurlencode($orderId) . '/status');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'Authorization: Basic ' . base64_encode(MIDTRANS_SERVER_KEY . ':'),
        ],
        CURLOPT_TIMEOUT => 20,
    ]);
    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new Exception('Gagal cek status Midtrans: ' . $err);
    }
    curl_close($ch);
    return json_decode($raw, true) ?? [];
}

/** Map status transaksi Midtrans -> status_bayar internal kita. */
function midtrans_map_status(string $transactionStatus, ?string $fraudStatus): string {
    if ($transactionStatus === 'capture') {
        return ($fraudStatus === 'challenge') ? 'PENDING' : 'LUNAS';
    }
    if ($transactionStatus === 'settlement') return 'LUNAS';
    if ($transactionStatus === 'pending')    return 'PENDING';
    return 'GAGAL'; // deny, cancel, expire, refund, dll
}
