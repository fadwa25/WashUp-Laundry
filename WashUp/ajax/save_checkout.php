<?php
/**
 * ajax/save_checkout.php
 *
 * Dipanggil terakhir dari checkout.php, SETELAH agreement dicentang & (kalau
 * EWALLET/BANK) setelah Snap popup selesai. Ini yang benar-benar menulis
 * pesanan ke database.
 *
 * Skema tabel di sini disesuaikan dengan struktur ASLI yang sudah ada di DB
 * (dicek lewat phpMyAdmin), BUKAN skema tebakan di schema.sql lagi:
 *
 *   washup_pesanan(id, kode_pesanan, customer_id, toko_id, alamat_id,
 *                  status_pesanan, metode_bayar, status_bayar, bukti_bayar,
 *                  subtotal, ongkir, total, sesi_jemput, tanggal_jemput,
 *                  catatan_customer, created_at, updated_at,
 *                  midtrans_order_id, snap_token, payment_type, va_number,
 *                  payment_time, midtrans_transaction_id, kurir_id, layanan_id)
 *
 *   washup_pesanan_item(id, pesanan_id, layanan_id, nama_item, jenis_cuci,
 *                       penanganan, harga_satuan, jumlah, subtotal, catatan,
 *                       foto_cucian)
 *
 *   washup_pesanan_foto(id, pesanan_id, url_foto)
 *
 * Catatan:
 * - Tidak ada kolom agreed_tnc/agreed_at di tabel asli, jadi persetujuan
 *   T&C divalidasi tapi tidak disimpan sebagai kolom terpisah. Kalau perlu
 *   jejak audit, tambahkan kolom agreed_at (DATETIME) ke washup_pesanan lalu
 *   uncomment baris terkait di bawah.
 * - foto_cucian per-item dibiarkan NULL karena checkout.php mengumpulkan
 *   foto sebagai daftar flat (localStorage 'washup_photos') tanpa keterkaitan
 *   ke item tertentu. Kalau tiap foto sebenarnya milik satu item, beri tahu
 *   saya strukturnya dan saya sesuaikan.
 *
 * KEAMANAN (tidak berubah dari versi sebelumnya):
 * - Harga/total TIDAK diambil dari payload. Untuk CASH, dihitung ulang dari
 *   session cart (checkout_build_trusted_order). Untuk EWALLET/BANK, diambil
 *   dari $_SESSION['pending_orders'][midtrans_order_id] yang dibuat oleh
 *   midtrans_token.php, lalu status pembayarannya di-cross-check langsung ke
 *   Midtrans (bukan percaya status yang dikirim JS/browser).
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

// Agreement wajib sudah dicentang di frontend sebelum endpoint ini dipanggil sama sekali.
// (Tidak ada kolom untuk menyimpan ini di tabel asli, jadi cuma divalidasi di sini.)
if (empty($input['agreed_tnc'])) {
    respond(false, ['msg' => 'Kamu harus menyetujui syarat & ketentuan terlebih dahulu.'], 400);
}

$userId = (int)$_SESSION['user_id'];
$metodeBayar = strtoupper(trim($input['metode_bayar'] ?? ''));

/** Generate kode_pesanan unik format WU-YYYYMMDD-NNNN, urut per hari. */
function generate_kode_pesanan(PDO $pdo): string {
    $today  = date('Ymd');
    $prefix = "WU-{$today}-";

    // Lock baris hari ini biar aman dari race condition kalau ada 2 checkout barengan.
    $stmt = $pdo->prepare("
        SELECT kode_pesanan FROM washup_pesanan
        WHERE kode_pesanan LIKE ?
        ORDER BY kode_pesanan DESC
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();

    $nextSeq = 1;
    if ($last) {
        $lastSeq = (int)substr($last, strlen($prefix));
        $nextSeq = $lastSeq + 1;
    }
    return $prefix . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT);
}

try {
    if ($metodeBayar === 'CASH') {
        // Tidak ada transaksi Midtrans sama sekali. Hitung ulang dari session cart.
        $order = checkout_build_trusted_order($pdo, $userId, $input);
        $order['status_bayar']            = 'BELUM'; // dibayar tunai nanti ke kurir
        $order['midtrans_order_id']       = null;
        $order['snap_token']              = null;
        $order['midtrans_transaction_id'] = null;
        $order['payment_type']            = null;
        $order['va_number']               = null;
        $order['payment_time']            = null;

    } elseif ($metodeBayar === 'EWALLET' || $metodeBayar === 'BANK') {
        $midtransOrderId = trim($input['midtrans_order_id'] ?? '');
        if ($midtransOrderId === '' || empty($_SESSION['pending_orders'][$midtransOrderId])) {
            throw new Exception('Sesi pembayaran tidak ditemukan atau sudah kedaluwarsa. Silakan ulangi checkout.');
        }

        // Ambil order yang SUDAH divalidasi & disimpan server saat minta Snap token.
        $order = $_SESSION['pending_orders'][$midtransOrderId];

        // Jangan percaya status dari browser — cek langsung ke Midtrans.
        $statusResp = midtrans_get_status($midtransOrderId);
        if (empty($statusResp['transaction_status'])) {
            throw new Exception('Transaksi belum ditemukan di Midtrans. Coba lagi beberapa saat.');
        }

        $statusBayar = midtrans_map_status(
            $statusResp['transaction_status'],
            $statusResp['fraud_status'] ?? null
        );

        if ($statusBayar === 'GAGAL') {
            // Pesanan tidak jadi dibuat kalau pembayaran gagal/batal/expired.
            unset($_SESSION['pending_orders'][$midtransOrderId]);
            throw new Exception('Pembayaran gagal, dibatalkan, atau kedaluwarsa. Pesanan tidak dibuat.');
        }

        $order['status_bayar']            = $statusBayar; // LUNAS atau PENDING
        $order['midtrans_order_id']       = $midtransOrderId;
        $order['midtrans_transaction_id'] = $statusResp['transaction_id'] ?? null;
        $order['payment_type']            = $statusResp['payment_type'] ?? null;
        $order['va_number']               = $statusResp['va_numbers'][0]['va_number'] ?? null;
        $order['payment_time']            = $statusBayar === 'LUNAS'
            ? ($statusResp['settlement_time'] ?? $statusResp['transaction_time'] ?? date('Y-m-d H:i:s'))
            : null;
        // snap_token sudah ikut tersimpan di $order sejak midtrans_token.php

    } else {
        throw new Exception('Metode pembayaran tidak dikenali.');
    }

    // ---------------- Simpan ke database ----------------
    $pdo->beginTransaction();

    $kodePesanan = generate_kode_pesanan($pdo);

    $stmt = $pdo->prepare("
        INSERT INTO washup_pesanan
            (kode_pesanan, customer_id, toko_id, alamat_id, status_pesanan,
             metode_bayar, status_bayar, subtotal, ongkir, total,
             sesi_jemput, tanggal_jemput, catatan_customer,
             midtrans_order_id, snap_token, payment_type, va_number,
             payment_time, midtrans_transaction_id, created_at, updated_at)
        VALUES
            (?, ?, ?, ?, 'MENUNGGU_KONFIRMASI',
             ?, ?, ?, ?, ?,
             ?, ?, ?,
             ?, ?, ?, ?,
             ?, ?, NOW(), NOW())
    ");
    $stmt->execute([
        $kodePesanan,
        $userId,
        $order['toko_id'],
        $order['alamat_id'],
        $metodeBayar,
        $order['status_bayar'],
        $order['subtotal'],
        $order['ongkir'],
        $order['total'],
        $order['sesi_jemput'],
        $order['tanggal_jemput'],
        $order['catatan'],
        $order['midtrans_order_id'],
        $order['snap_token'],
        $order['payment_type'],
        $order['va_number'],
        $order['payment_time'],
        $order['midtrans_transaction_id'],
    ]);
    $pesananId = (int)$pdo->lastInsertId();

    $stmtItem = $pdo->prepare("
        INSERT INTO washup_pesanan_item
            (pesanan_id, nama_item, jenis_cuci, penanganan, harga_satuan, jumlah, subtotal, catatan)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    foreach ($order['items'] as $item) {
        $hargaSatuan = (int)($item['harga'] ?? 0);
        $jumlah      = (int)($item['qty'] ?? 1);
        $stmtItem->execute([
            $pesananId,
            $item['name'] ?? '-',
            $item['cuciMode'] ?? null,
            $item['penanganan'] ?? null,
            $hargaSatuan,
            $jumlah,
            $hargaSatuan * $jumlah,
            $item['catatan'] ?? null,
        ]);
    }

    // Foto opsional (URL yang sebelumnya diupload sebelum masuk checkout, disimpan per-order)
    $photos = is_array($input['photos'] ?? null) ? $input['photos'] : [];
    if ($photos) {
        $stmtFoto = $pdo->prepare("INSERT INTO washup_pesanan_foto (pesanan_id, url_foto) VALUES (?, ?)");
        foreach ($photos as $url) {
            if (is_string($url) && $url !== '') {
                $stmtFoto->execute([$pesananId, $url]);
            }
        }
    }

    $pdo->commit();

    // Bersihkan sesi supaya tidak bisa dipakai submit dobel / order_id dipakai ulang
    unset($_SESSION['checkout_cart']);
    if (!empty($order['midtrans_order_id'])) {
        unset($_SESSION['pending_orders'][$order['midtrans_order_id']]);
    }

    respond(true, ['pesanan_id' => $pesananId, 'kode_pesanan' => $kodePesanan]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[save_checkout] ' . $e->getMessage());
    respond(false, ['msg' => $e->getMessage()], 400);
}
