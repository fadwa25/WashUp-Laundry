<?php
/**
 * WashUp – Notification Helper
 * Include file ini di mana saja kamu mau kirim notif:
 *   require_once __DIR__ . '/../helpers/notif_helper.php';
 *
 * Semua fungsi menerima $pdo (PDO instance) sebagai parameter pertama.
 */

/**
 * CORE – Kirim satu notifikasi
 */
function notif_kirim(PDO $pdo, array $data): bool {
    $sql = "
        INSERT INTO washup_notifikasi
          (user_id, role_target, kategori, judul, pesan, icon, warna,
           aksi_url, aksi_label, ref_tipe, ref_id)
        VALUES
          (:user_id, :role_target, :kategori, :judul, :pesan, :icon, :warna,
           :aksi_url, :aksi_label, :ref_tipe, :ref_id)
    ";
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        'user_id'     => $data['user_id'],
        'role_target' => $data['role_target']  ?? 'CUSTOMER',
        'kategori'    => $data['kategori']     ?? 'SISTEM',
        'judul'       => $data['judul'],
        'pesan'       => $data['pesan'],
        'icon'        => $data['icon']         ?? '🔔',
        'warna'       => $data['warna']        ?? 'blue',
        'aksi_url'    => $data['aksi_url']     ?? null,
        'aksi_label'  => $data['aksi_label']   ?? null,
        'ref_tipe'    => $data['ref_tipe']     ?? null,
        'ref_id'      => $data['ref_id']       ?? null,
    ]);
}

/**
 * Broadcast ke semua user dengan role tertentu
 */
function notif_broadcast(PDO $pdo, string $role, array $data): int {
    $stmt = $pdo->prepare("SELECT id FROM washup_users WHERE role = ?");
    $stmt->execute([$role]);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $sent = 0;
    foreach ($ids as $uid) {
        notif_kirim($pdo, array_merge($data, ['user_id' => $uid, 'role_target' => $role]));
        $sent++;
    }
    return $sent;
}

// ══════════════════════════════════════════════════════════════
// ── PESANAN ───────────────────────────────────────────────────
// ══════════════════════════════════════════════════════════════

function notif_pesanan_masuk(PDO $pdo, int $toko_owner_id, array $pesanan): bool {
    return notif_kirim($pdo, [
        'user_id'     => $toko_owner_id,
        'role_target' => 'ADMIN_TOKO',
        'kategori'    => 'PESANAN',
        'icon'        => '🧺',
        'warna'       => 'blue',
        'judul'       => 'Pesanan Baru Masuk',
        'pesan'       => "Pesanan #{$pesanan['kode']} dari {$pesanan['customer_nama']} telah diterima. Segera konfirmasi.",
        'aksi_url'    => "detail_pesanan.php?id={$pesanan['id']}",
        'aksi_label'  => 'Lihat Pesanan',
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

function notif_pesanan_dikonfirmasi(PDO $pdo, int $customer_id, array $pesanan): bool {
    return notif_kirim($pdo, [
        'user_id'     => $customer_id,
        'role_target' => 'CUSTOMER',
        'kategori'    => 'PESANAN',
        'icon'        => '✅',
        'warna'       => 'green',
        'judul'       => 'Pesanan Dikonfirmasi',
        'pesan'       => "Laundry \"{$pesanan['toko_nama']}\" telah mengkonfirmasi pesanan {$pesanan['kode']}. Kurir segera dijadwalkan.",
        'aksi_url'    => "newstatus.php?id={$pesanan['id']}",
        'aksi_label'  => 'Lihat Status',
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

function notif_pesanan_dibatalkan(PDO $pdo, int $customer_id, array $pesanan, string $alasan = ''): bool {
    return notif_kirim($pdo, [
        'user_id'     => $customer_id,
        'role_target' => 'CUSTOMER',
        'kategori'    => 'PESANAN',
        'icon'        => '❌',
        'warna'       => 'red',
        'judul'       => 'Pesanan Dibatalkan',
        'pesan'       => "Pesanan {$pesanan['kode']} dibatalkan." . ($alasan ? " Alasan: $alasan." : '') . " Jika ada pembayaran, refund akan diproses.",
        'aksi_url'    => "riwayat.php",
        'aksi_label'  => 'Lihat Riwayat',
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

function notif_pesanan_selesai(PDO $pdo, int $customer_id, array $pesanan): bool {
    return notif_kirim($pdo, [
        'user_id'     => $customer_id,
        'role_target' => 'CUSTOMER',
        'kategori'    => 'PESANAN',
        'icon'        => '🎉',
        'warna'       => 'green',
        'judul'       => 'Cucian Selesai & Terkirim!',
        'pesan'       => "Pesanan {$pesanan['kode']} telah selesai dan diantarkan. Beri ulasan untuk membantu pengguna lain.",
        'aksi_url'    => "ulasan.php?id={$pesanan['id']}",
        'aksi_label'  => 'Beri Ulasan',
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

// ── Status Kurir ──────────────────────────────────────────────

function notif_kurir_dijemput(PDO $pdo, int $customer_id, array $pesanan, string $nama_kurir): bool {
    return notif_kirim($pdo, [
        'user_id'     => $customer_id,
        'role_target' => 'CUSTOMER',
        'kategori'    => 'KURIR',
        'icon'        => '🛵',
        'warna'       => 'blue',
        'judul'       => 'Kurir Sedang Menuju Lokasimu',
        'pesan'       => "$nama_kurir sedang dalam perjalanan untuk menjemput cucianmu. Siapkan pakaian ya!",
        'aksi_url'    => "newstatus.php?id={$pesanan['id']}",
        'aksi_label'  => 'Lacak Kurir',
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

function notif_kurir_tiba(PDO $pdo, int $customer_id, array $pesanan): bool {
    return notif_kirim($pdo, [
        'user_id'     => $customer_id,
        'role_target' => 'CUSTOMER',
        'kategori'    => 'KURIR',
        'icon'        => '📍',
        'warna'       => 'orange',
        'judul'       => 'Kurir Tiba di Lokasimu!',
        'pesan'       => "Kurir sudah tiba di depan. Segera serahkan cucianmu untuk pesanan {$pesanan['kode']}.",
        'aksi_url'    => "newstatus.php?id={$pesanan['id']}",
        'aksi_label'  => 'Lihat Detail',
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

function notif_kurir_diantar(PDO $pdo, int $customer_id, array $pesanan, string $nama_kurir): bool {
    return notif_kirim($pdo, [
        'user_id'     => $customer_id,
        'role_target' => 'CUSTOMER',
        'kategori'    => 'KURIR',
        'icon'        => '🚚',
        'warna'       => 'blue',
        'judul'       => 'Cucianmu Sedang Diantarkan',
        'pesan'       => "$nama_kurir sedang mengantarkan cucianmu. Estimasi tiba sesuai jarak lokasi.",
        'aksi_url'    => "newstatus.php?id={$pesanan['id']}",
        'aksi_label'  => 'Lacak Pengiriman',
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

// ── Penugasan Kurir ───────────────────────────────────────────

function notif_kurir_dapat_tugas(PDO $pdo, int $kurir_id, array $pesanan, string $tipe = 'JEMPUT'): bool {
    $label = $tipe === 'JEMPUT' ? 'Penjemputan' : 'Pengantaran';
    return notif_kirim($pdo, [
        'user_id'     => $kurir_id,
        'role_target' => 'KURIR',
        'kategori'    => 'PESANAN',
        'icon'        => '📋',
        'warna'       => 'blue',
        'judul'       => "Tugas $label Baru",
        'pesan'       => "Kamu mendapat tugas $label untuk pesanan {$pesanan['kode']}. Alamat: {$pesanan['alamat_customer']}.",
        'aksi_url'    => "kurir/detail.php?id={$pesanan['id']}",
        'aksi_label'  => 'Mulai Tugas',
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

// ══════════════════════════════════════════════════════════════
// ── KEUANGAN ─────────────────────────────────────────────────
// ══════════════════════════════════════════════════════════════

function notif_pembayaran_diterima(PDO $pdo, int $customer_id, array $pesanan, int $nominal): bool {
    return notif_kirim($pdo, [
        'user_id'     => $customer_id,
        'role_target' => 'CUSTOMER',
        'kategori'    => 'KEUANGAN',
        'icon'        => '💳',
        'warna'       => 'green',
        'judul'       => 'Pembayaran Berhasil',
        'pesan'       => "Pembayaran Rp " . number_format($nominal,0,',','.') . " untuk pesanan {$pesanan['kode']} telah dikonfirmasi.",
        'aksi_url'    => "newstatus.php?id={$pesanan['id']}",
        'aksi_label'  => 'Lihat Pesanan',
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

function notif_pembayaran_ditolak(PDO $pdo, int $customer_id, array $pesanan, string $alasan = ''): bool {
    return notif_kirim($pdo, [
        'user_id'     => $customer_id,
        'role_target' => 'CUSTOMER',
        'kategori'    => 'KEUANGAN',
        'icon'        => '⚠️',
        'warna'       => 'red',
        'judul'       => 'Pembayaran Gagal',
        'pesan'       => "Pembayaran untuk pesanan {$pesanan['kode']} gagal diverifikasi." . ($alasan ? " $alasan." : '') . " Silakan coba lagi.",
        'aksi_url'    => "bayar.php?id={$pesanan['id']}",
        'aksi_label'  => 'Bayar Ulang',
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

function notif_refund_diproses(PDO $pdo, int $customer_id, array $pesanan, int $nominal): bool {
    return notif_kirim($pdo, [
        'user_id'     => $customer_id,
        'role_target' => 'CUSTOMER',
        'kategori'    => 'KEUANGAN',
        'icon'        => '💰',
        'warna'       => 'green',
        'judul'       => 'Refund Sedang Diproses',
        'pesan'       => "Refund Rp " . number_format($nominal,0,',','.') . " untuk pesanan {$pesanan['kode']} sedang diproses. Estimasi 1-3 hari kerja.",
        'aksi_url'    => null,
        'aksi_label'  => null,
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

function notif_refund_berhasil(PDO $pdo, int $customer_id, array $pesanan, int $nominal): bool {
    return notif_kirim($pdo, [
        'user_id'     => $customer_id,
        'role_target' => 'CUSTOMER',
        'kategori'    => 'KEUANGAN',
        'icon'        => '✅',
        'warna'       => 'green',
        'judul'       => 'Refund Berhasil Dikirim',
        'pesan'       => "Rp " . number_format($nominal,0,',','.') . " telah dikembalikan ke metode pembayaran kamu untuk pesanan {$pesanan['kode']}.",
        'aksi_url'    => null,
        'aksi_label'  => null,
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

function notif_pendapatan_cair(PDO $pdo, int $toko_owner_id, int $nominal, string $periode): bool {
    return notif_kirim($pdo, [
        'user_id'     => $toko_owner_id,
        'role_target' => 'ADMIN_TOKO',
        'kategori'    => 'KEUANGAN',
        'icon'        => '🏦',
        'warna'       => 'green',
        'judul'       => 'Pendapatan Dicairkan',
        'pesan'       => "Pendapatan periode $periode sebesar Rp " . number_format($nominal,0,',','.') . " telah ditransfer ke rekening tokomu.",
        'aksi_url'    => "admin_toko/keuangan.php",
        'aksi_label'  => 'Lihat Laporan',
        'ref_tipe'    => null,
        'ref_id'      => null,
    ]);
}

function notif_komisi_kurir(PDO $pdo, int $kurir_id, int $nominal, array $pesanan): bool {
    return notif_kirim($pdo, [
        'user_id'     => $kurir_id,
        'role_target' => 'KURIR',
        'kategori'    => 'KEUANGAN',
        'icon'        => '💵',
        'warna'       => 'green',
        'judul'       => 'Komisi Diterima',
        'pesan'       => "Komisi Rp " . number_format($nominal,0,',','.') . " dari pesanan {$pesanan['kode']} telah ditambahkan ke dompetmu.",
        'aksi_url'    => "kurir/dompet.php",
        'aksi_label'  => 'Lihat Dompet',
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

// ── Admin / Superadmin keuangan ───────────────────────────────

function notif_transaksi_baru_admin(PDO $pdo, int $admin_id, array $pesanan, int $nominal): bool {
    return notif_kirim($pdo, [
        'user_id'     => $admin_id,
        'role_target' => 'SUPERADMIN',
        'kategori'    => 'KEUANGAN',
        'icon'        => '📊',
        'warna'       => 'blue',
        'judul'       => 'Transaksi Baru',
        'pesan'       => "Pembayaran Rp " . number_format($nominal,0,',','.') . " masuk dari pesanan {$pesanan['kode']} ({$pesanan['toko_nama']}).",
        'aksi_url'    => "superadmin/transaksi.php",
        'aksi_label'  => 'Lihat Transaksi',
        'ref_tipe'    => 'pesanan',
        'ref_id'      => $pesanan['id'],
    ]);
}

// ══════════════════════════════════════════════════════════════
// ── PROMO ─────────────────────────────────────────────────────
// ══════════════════════════════════════════════════════════════

function notif_promo_baru(PDO $pdo, int $customer_id, array $promo): bool {
    return notif_kirim($pdo, [
        'user_id'     => $customer_id,
        'role_target' => 'CUSTOMER',
        'kategori'    => 'PROMO',
        'icon'        => '🎁',
        'warna'       => 'purple',
        'judul'       => 'Promo Untukmu!',
        'pesan'       => $promo['deskripsi'] . " Berlaku hingga " . $promo['berlaku_sampai'] . ".",
        'aksi_url'    => "home.php",
        'aksi_label'  => 'Gunakan Sekarang',
        'ref_tipe'    => 'promo',
        'ref_id'      => $promo['id'],
    ]);
}

// ══════════════════════════════════════════════════════════════
// ── SISTEM ────────────────────────────────────────────────────
// ══════════════════════════════════════════════════════════════

function notif_sistem_broadcast(PDO $pdo, string $judul, string $pesan, string $role = 'CUSTOMER'): int {
    return notif_broadcast($pdo, $role, [
        'kategori'   => 'SISTEM',
        'icon'       => '📢',
        'warna'      => 'gray',
        'judul'      => $judul,
        'pesan'      => $pesan,
        'aksi_url'   => null,
        'aksi_label' => null,
    ]);
}

// ══════════════════════════════════════════════════════════════
// ── AKUN ──────────────────────────────────────────────────────
// ══════════════════════════════════════════════════════════════

function notif_akun_daftar_berhasil(PDO $pdo, int $user_id, string $nama): bool {
    return notif_kirim($pdo, [
        'user_id'     => $user_id,
        'role_target' => 'CUSTOMER',
        'kategori'    => 'AKUN',
        'icon'        => '👋',
        'warna'       => 'blue',
        'judul'       => "Selamat datang, $nama!",
        'pesan'       => "Akun WashUp-mu berhasil dibuat. Mulai temukan laundry terdekat dan nikmati kemudahan mencuci!",
        'aksi_url'    => "home.php",
        'aksi_label'  => 'Jelajahi Laundry',
        'ref_tipe'    => null,
        'ref_id'      => null,
    ]);
}

function notif_ganti_password(PDO $pdo, int $user_id, string $role = 'CUSTOMER'): bool {
    return notif_kirim($pdo, [
        'user_id'     => $user_id,
        'role_target' => $role,
        'kategori'    => 'AKUN',
        'icon'        => '🔐',
        'warna'       => 'orange',
        'judul'       => 'Password Diubah',
        'pesan'       => "Password akunmu baru saja diubah. Jika bukan kamu, segera hubungi support kami.",
        'aksi_url'    => null,
        'aksi_label'  => null,
        'ref_tipe'    => null,
        'ref_id'      => null,
    ]);
}

// ══════════════════════════════════════════════════════════════
// ── UTILITY ───────────────────────────────────────════════════
// ══════════════════════════════════════════════════════════════

/**
 * Jumlah notif yang belum dibaca milik user
 */
function notif_count_unread(PDO $pdo, int $user_id): int {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM washup_notifikasi
        WHERE user_id = ? AND is_read = 0 AND is_deleted = 0
    ");
    $stmt->execute([$user_id]);
    return (int)$stmt->fetchColumn();
}

/**
 * Tandai semua notif user sebagai sudah dibaca
 */
function notif_baca_semua(PDO $pdo, int $user_id): bool {
    $stmt = $pdo->prepare("
        UPDATE washup_notifikasi
        SET is_read = 1, read_at = NOW()
        WHERE user_id = ? AND is_read = 0
    ");
    return $stmt->execute([$user_id]);
}

/**
 * Tandai satu notif sebagai dibaca
 */
function notif_baca_satu(PDO $pdo, int $notif_id, int $user_id): bool {
    $stmt = $pdo->prepare("
        UPDATE washup_notifikasi
        SET is_read = 1, read_at = NOW()
        WHERE id = ? AND user_id = ? AND is_read = 0
    ");
    return $stmt->execute([$notif_id, $user_id]);
}

/**
 * Hapus (soft delete) notif
 */
function notif_hapus(PDO $pdo, int $notif_id, int $user_id): bool {
    $stmt = $pdo->prepare("
        UPDATE washup_notifikasi
        SET is_deleted = 1
        WHERE id = ? AND user_id = ?
    ");
    return $stmt->execute([$notif_id, $user_id]);
}