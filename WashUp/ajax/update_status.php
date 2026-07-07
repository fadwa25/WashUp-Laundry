<?php
session_start();
include '../config/koneksi.php';

header('Content-Type: application/json');

// ── Auth check ──
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['ok' => false, 'msg' => 'Unauthorized']); exit;
}

$role    = $_SESSION['role'] ?? '';
$user_id = (int)$_SESSION['user_id'];

if (!in_array($role, ['KURIR', 'OWNER', 'ADMIN'])) {
    echo json_encode(['ok' => false, 'msg' => 'Akses ditolak']); exit;
}

// ── Input ──
$pesanan_id  = (int)($_POST['pesanan_id']  ?? 0);
$new_status  = strtoupper(trim($_POST['status'] ?? ''));
$keterangan  = trim($_POST['keterangan']   ?? '');   // opsional, dari form

if (!$pesanan_id || !$new_status) {
    echo json_encode(['ok' => false, 'msg' => 'Parameter tidak lengkap']); exit;
}

// ── Whitelist transisi status yang valid per role ──
$allowed = [
    'KURIR' => [
        'MENUNGGU_JEMPUT'  => 'DIJEMPUT',
        'DIJEMPUT'         => 'TIBA_DI_CUSTOMER',
        'TIBA_DI_CUSTOMER' => 'MENUJU_LAUNDRY',
        'MENUJU_LAUNDRY'   => 'DIPROSES',
        'MENUNGGU_ANTAR'   => 'DIANTAR',
        'DIANTAR'          => 'SELESAI',
    ],
    'OWNER' => [
        'MENUNGGU_KONFIRMASI' => 'DIKONFIRMASI',
        'DIKONFIRMASI'        => 'MENUNGGU_JEMPUT',
        'DIPROSES'            => 'SELESAI_CUCI',
        'SELESAI_CUCI'        => 'MENUNGGU_ANTAR',
    ],
    'ADMIN' => [
        'MENUNGGU_KONFIRMASI' => 'DIKONFIRMASI',
        'DIKONFIRMASI'        => 'MENUNGGU_JEMPUT',
        'MENUNGGU_JEMPUT'     => 'DIJEMPUT',
        'DIJEMPUT'            => 'TIBA_DI_CUSTOMER',
        'TIBA_DI_CUSTOMER'    => 'MENUJU_LAUNDRY',
        'MENUJU_LAUNDRY'      => 'DIPROSES',
        'DIPROSES'            => 'SELESAI_CUCI',
        'SELESAI_CUCI'        => 'MENUNGGU_ANTAR',
        'MENUNGGU_ANTAR'      => 'DIANTAR',
        'DIANTAR'             => 'SELESAI',
        'MENUNGGU_KONFIRMASI' => 'DIBATALKAN',
        'DIKONFIRMASI'        => 'DIBATALKAN',
    ],
];

// ── Ambil pesanan dari DB ──
$stmt = $pdo->prepare("
    SELECT p.*, t.user_id AS owner_user_id
    FROM washup_pesanan p
    JOIN laundry_toko t ON t.id = p.toko_id
    WHERE p.id = ?
");
$stmt->execute([$pesanan_id]);
$pesanan = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pesanan) {
    echo json_encode(['ok' => false, 'msg' => 'Pesanan tidak ditemukan']); exit;
}

$current_status = $pesanan['status_pesanan'];

// ── Validasi transisi ──
$role_transitions = $allowed[$role] ?? [];
if (($role_transitions[$current_status] ?? null) !== $new_status) {
    echo json_encode([
        'ok'  => false,
        'msg' => "Transisi $current_status → $new_status tidak diizinkan untuk role $role"
    ]); exit;
}

// ── Kurir hanya boleh update pesanan yang di-assign ke dia ──
if ($role === 'KURIR') {
    // washup_kurir pakai user_id, pesanan pakai kurir_id yang isinya user_id kurir
    if ((int)$pesanan['kurir_id'] !== $user_id) {
        echo json_encode(['ok' => false, 'msg' => 'Pesanan ini bukan milikmu']); exit;
    }
}

// ── Owner hanya boleh update pesanan dari tokonya ──
if ($role === 'OWNER' && (int)$pesanan['owner_user_id'] !== $user_id) {
    echo json_encode(['ok' => false, 'msg' => 'Pesanan ini bukan dari tokomu']); exit;
}

// ── Keterangan otomatis jika tidak diisi ──
$keterangan_map = [
    'DIJEMPUT'         => 'Kurir sedang menuju lokasi penjemputan',
    'TIBA_DI_CUSTOMER' => 'Kurir tiba di lokasi customer',
    'MENUJU_LAUNDRY'   => 'Pakaian sedang dibawa ke laundry',
    'DIPROSES'         => 'Pakaian sedang dicuci',
    'SELESAI_CUCI'     => 'Cucian selesai, menunggu pengiriman',
    'MENUNGGU_ANTAR'   => 'Siap untuk diantarkan',
    'DIANTAR'          => 'Kurir sedang mengantarkan ke customer',
    'SELESAI'          => 'Pesanan selesai',
    'DIKONFIRMASI'     => 'Pesanan dikonfirmasi oleh laundry',
    'MENUNGGU_JEMPUT'  => 'Menunggu kurir menjemput',
    'DIBATALKAN'       => 'Pesanan dibatalkan',
];
if (!$keterangan) {
    $keterangan = $keterangan_map[$new_status] ?? $new_status;
}

// ── Update + log dalam satu transaksi ──
try {
    $pdo->beginTransaction();

    // Update status di washup_pesanan
    $upd = $pdo->prepare("
        UPDATE washup_pesanan
        SET status_pesanan = ?,
            updated_at     = NOW()
        WHERE id = ?
    ");
    $upd->execute([$new_status, $pesanan_id]);

    // Catat ke washup_status_log
    // Kolom: pesanan_id, status, keterangan, changed_by, created_at
    $log = $pdo->prepare("
        INSERT INTO washup_status_log (pesanan_id, status, keterangan, changed_by, created_at)
        VALUES (?, ?, ?, ?, NOW())
    ");
    $log->execute([$pesanan_id, $new_status, $keterangan, $user_id]);

    $pdo->commit();

    echo json_encode([
        'ok'          => true,
        'msg'         => 'Status berhasil diupdate',
        'status_baru' => $new_status,
        'keterangan'  => $keterangan,
    ]);

} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['ok' => false, 'msg' => 'Gagal update: ' . $e->getMessage()]);
}