<?php
/**
 * ajax/get_status.php
 *
 * Dipanggil oleh tracking.php setiap 5 detik via setInterval (long-polling ringan).
 * Mengembalikan:
 *   - status pesanan terkini
 *   - log timeline lengkap
 *   - info pengiriman (kurir jemput & antar)
 *   - jumlah chat belum dibaca
 *
 * GET params:
 *   id = pesanan_id
 *
 * Response JSON:
 * {
 *   ok: true,
 *   status: "DIJEMPUT",
 *   status_label: "Kurir sedang menuju lokasi kamu",
 *   log: [ { status, keterangan, created_at } ],
 *   jemput: { kurir_nama, kurir_foto, kurir_hp, plat, status },
 *   antar:  { kurir_nama, ... },
 *   unread_chat: 3
 * }
 */

session_start();
header('Content-Type: application/json');
include '../config/koneksi.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['ok'=>false,'msg'=>'Unauthorized']); exit;
}

$user_id    = (int)$_SESSION['user_id'];
$pesanan_id = (int)($_GET['id'] ?? 0);
if (!$pesanan_id) { echo json_encode(['ok'=>false,'msg'=>'ID tidak valid']); exit; }

/* ── AMBIL PESANAN (validasi kepemilikan) ── */
$stmt = $pdo->prepare("
    SELECT p.*, t.nama AS toko_nama, t.foto AS toko_foto,
           a.alamat_lengkap, a.nama_penerima, a.no_hp AS hp_penerima
    FROM washup_pesanan p
    JOIN laundry_toko t   ON t.id = p.toko_id
    JOIN washup_alamat a  ON a.id = p.alamat_id
    WHERE p.id = ? AND p.customer_id = ?
");
$stmt->execute([$pesanan_id, $user_id]);
$pesanan = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$pesanan) { echo json_encode(['ok'=>false,'msg'=>'Pesanan tidak ditemukan']); exit; }

/* ── LABEL STATUS ── */
$status_labels = [
    'MENUNGGU_KONFIRMASI' => ['label'=>'Menunggu konfirmasi laundry',    'icon'=>'⏳','color'=>'#f57c00'],
    'DIKONFIRMASI'        => ['label'=>'Pesanan dikonfirmasi laundry',   'icon'=>'✅','color'=>'#1e8c45'],
    'MENUNGGU_JEMPUT'     => ['label'=>'Menunggu penjemputan kurir',     'icon'=>'🛵','color'=>'#1a73e8'],
    'DIJEMPUT'            => ['label'=>'Kurir sedang menuju lokasi kamu','icon'=>'🛵','color'=>'#1a73e8'],
    'TIBA_DI_CUSTOMER'    => ['label'=>'Kurir tiba di lokasi kamu',      'icon'=>'📍','color'=>'#1a73e8'],
    'MENUJU_LAUNDRY'      => ['label'=>'Cucian dibawa ke laundry',       'icon'=>'🧺','color'=>'#9c27b0'],
    'DIPROSES'            => ['label'=>'Cucian sedang diproses',         'icon'=>'🫧','color'=>'#0097a7'],
    'SELESAI_CUCI'        => ['label'=>'Cucian selesai, siap diantar',   'icon'=>'✨','color'=>'#1e8c45'],
    'MENUNGGU_ANTAR'      => ['label'=>'Menunggu kurir pengantaran',     'icon'=>'📦','color'=>'#1a73e8'],
    'DIANTAR'             => ['label'=>'Kurir sedang mengantarkan cucian','icon'=>'🛵','color'=>'#1a73e8'],
    'SELESAI'             => ['label'=>'Pesanan selesai 🎉',             'icon'=>'🎉','color'=>'#1e8c45'],
    'DIBATALKAN'          => ['label'=>'Pesanan dibatalkan',             'icon'=>'❌','color'=>'#d32f2f'],
];

/* ── LOG TIMELINE ── */
$stmt = $pdo->prepare("
    SELECT sl.status, sl.keterangan, sl.created_at,
           u.nama AS oleh
    FROM washup_status_log sl
    LEFT JOIN users u ON u.id = sl.changed_by
    WHERE sl.pesanan_id = ?
    ORDER BY sl.created_at ASC
");
$stmt->execute([$pesanan_id]);
$log_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);

$log = array_map(function($row) use ($status_labels) {
    $meta = $status_labels[$row['status']] ?? ['label'=>$row['status'],'icon'=>'📌','color'=>'#5f6368'];
    return [
        'status'     => $row['status'],
        'label'      => $meta['label'],
        'icon'       => $meta['icon'],
        'color'      => $meta['color'],
        'keterangan' => $row['keterangan'],
        'oleh'       => $row['oleh'],
        'waktu'      => date('d M H:i', strtotime($row['created_at'])),
        'ts'         => strtotime($row['created_at']),
    ];
}, $log_raw);

/* ── INFO KURIR HELPER ── */
function getKurirInfo(PDO $pdo, int $pesanan_id, string $tipe): ?array {
    $stmt = $pdo->prepare("
        SELECT pg.*,
               k.nama AS kurir_nama, k.no_hp AS kurir_hp,
               k.foto AS kurir_foto, k.kendaraan, k.plat_nomor,
               k.lat_sekarang, k.lng_sekarang
        FROM washup_pengiriman pg
        LEFT JOIN washup_kurir k ON k.id = pg.kurir_id
        WHERE pg.pesanan_id = ? AND pg.tipe = ?
        LIMIT 1
    ");
    $stmt->execute([$pesanan_id, $tipe]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    return [
        'status'      => $row['status'],
        'sesi'        => $row['sesi'],
        'tanggal'     => $row['tanggal'] ? date('d M Y', strtotime($row['tanggal'])) : null,
        'ongkir'      => (int)$row['ongkir'],
        'kurir_nama'  => $row['kurir_nama'],
        'kurir_hp'    => $row['kurir_hp'],
        'kurir_foto'  => $row['kurir_foto'],
        'kendaraan'   => $row['kendaraan'],
        'plat_nomor'  => $row['plat_nomor'],
        'lat'         => $row['lat_sekarang'],
        'lng'         => $row['lng_sekarang'],
        'selesai_at'  => $row['selesai_at'],
    ];
}

$jemput = getKurirInfo($pdo, $pesanan_id, 'JEMPUT');
$antar  = getKurirInfo($pdo, $pesanan_id, 'ANTAR');

/* ── UNREAD CHAT ── */
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM washup_chat
    WHERE pesanan_id = ? AND sender_id != ? AND is_read = 0
");
$stmt->execute([$pesanan_id, $user_id]);
$unread_chat = (int)$stmt->fetchColumn();

/* ── APAKAH SUDAH DIRATING? ── */
$stmt = $pdo->prepare("SELECT id FROM washup_rating WHERE pesanan_id = ?");
$stmt->execute([$pesanan_id]);
$sudah_rating = (bool)$stmt->fetch();

/* ── STATUS META ── */
$cur_status = $pesanan['status_pesanan'];
$cur_meta   = $status_labels[$cur_status] ?? ['label'=>$cur_status,'icon'=>'📌','color'=>'#5f6368'];

echo json_encode([
    'ok'           => true,
    'status'       => $cur_status,
    'status_label' => $cur_meta['label'],
    'status_icon'  => $cur_meta['icon'],
    'status_color' => $cur_meta['color'],
    'log'          => $log,
    'jemput'       => $jemput,
    'antar'        => $antar,
    'unread_chat'  => $unread_chat,
    'sudah_rating' => $sudah_rating,
    'kode'         => $pesanan['kode_pesanan'],
    'total'        => (int)$pesanan['total'],
    'metode_bayar' => $pesanan['metode_bayar'],
    'status_bayar' => $pesanan['status_bayar'],
], JSON_UNESCAPED_UNICODE);