<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php"); exit;
}
if ($_SESSION['role'] !== 'LAUNDRY') {
    header("Location: ../index.php"); exit;
}

$owner_id   = (int)$_SESSION['user_id'];
$owner_name = $_SESSION['nama'] ?? $_SESSION['email'] ?? 'LAUNDRY';

$success = '';
$error   = '';

/* ════════════════════════════════════════════════════════════
   HANDLE POST ACTIONS
════════════════════════════════════════════════════════════ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    /* ── Simpan / Update Toko ── */
    if ($aksi === 'simpan_toko') {
        $nama       = trim($_POST['nama']       ?? '');
        $alamat     = trim($_POST['alamat']     ?? '');
        $telepon    = trim($_POST['telepon']    ?? '');
        $status     = ($_POST['status'] ?? '') === 'TUTUP' ? 'TUTUP' : 'BUKA';
        $estimasi_min = trim($_POST['estimasi_min'] ?? '');
        $estimasi_max = trim($_POST['estimasi_max'] ?? '');
        $jam_buka   = trim($_POST['jam_buka']   ?? '');
        $toko_id    = (int)($_POST['toko_id']   ?? 0);

        if (!$nama || !$alamat) {
            $error = 'Nama toko dan alamat wajib diisi.';
        } else {
            $foto = $_POST['foto_lama'] ?? null;
            if (!empty($_FILES['foto']['name'])) {
                $ext_ok = ['jpg', 'jpeg', 'png', 'webp'];
                $ext    = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, $ext_ok)) {
                    $error = 'Format foto tidak valid (jpg/jpeg/png/webp).';
                } elseif ($_FILES['foto']['size'] > 2 * 1024 * 1024) {
                    $error = 'Ukuran foto maksimal 2 MB.';
                } else {
                    $dir = '../uploads/toko/';
                    if (!is_dir($dir)) mkdir($dir, 0755, true);
                    $filename = 'toko_' . $owner_id . '_' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES['foto']['tmp_name'], $dir . $filename)) {
                        $foto = 'uploads/toko/' . $filename;
                    } else {
                        $error = 'Gagal upload foto.';
                    }
                }
            }
            if (!$error) {
                if ($toko_id) {
                    $stmt = $pdo->prepare("UPDATE laundry_toko SET nama=?,alamat=?,telepon=?,foto=?,status=?,estimasi_min=?,estimasi_max=?,jam_buka=?,updated_at=NOW() WHERE id=? AND owner_id=?");
                    $stmt->execute([$nama,$alamat,$telepon,$foto,$status,$estimasi_min,$estimasi_max,$jam_buka,$toko_id,$owner_id]);
                    $success = 'Data toko berhasil diperbarui!';
                } else {
                    $cek = $pdo->prepare("SELECT id FROM laundry_toko WHERE owner_id=?");
                    $cek->execute([$owner_id]);
                    if ($cek->rowCount() > 0) {
                        $error = 'Anda sudah memiliki toko.';
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO laundry_toko (owner_id,nama,alamat,telepon,foto,status,estimasi_min,estimasi_max,jam_buka,rating,created_at) VALUES (?,?,?,?,?,?,?,?,?,5.0,NOW())");
                        $stmt->execute([$owner_id,$nama,$alamat,$telepon,$foto,$status,$estimasi_min,$estimasi_max,$jam_buka]);
                        $success = 'Toko berhasil didaftarkan!';
                    }
                }
            }
        }
    }

    /* ── Toggle Status Toko ── */
    elseif ($aksi === 'toggle_toko') {
        $toko_id     = (int)($_POST['toko_id']    ?? 0);
        $status_baru = ($_POST['status_baru'] ?? '') === 'BUKA' ? 'BUKA' : 'TUTUP';
        $stmt = $pdo->prepare("UPDATE laundry_toko SET status=?,updated_at=NOW() WHERE id=? AND owner_id=?");
        $stmt->execute([$status_baru,$toko_id,$owner_id]);
        $label = $status_baru === 'BUKA' ? 'dibuka' : 'ditutup';
        $success = "Toko berhasil $label.";
    }

    /* ── Tambah Kategori ── */
    elseif ($aksi === 'tambah_kategori') {
        $toko_id   = (int)($_POST['toko_id']  ?? 0);
        $nama      = trim($_POST['nama_kat']  ?? '');
        $deskripsi = trim($_POST['desk_kat']  ?? '');
        $icon      = trim($_POST['icon_kat']  ?? '');
        $urutan    = (int)($_POST['urutan_kat'] ?? 0);

        $cek = $pdo->prepare("SELECT id FROM laundry_toko WHERE id=? AND owner_id=?");
        $cek->execute([$toko_id,$owner_id]);
        if (!$cek->fetch()) { $error = 'Toko tidak valid.'; }
        elseif (!$nama)     { $error = 'Nama kategori wajib diisi.'; }
        else {
            $stmt = $pdo->prepare("INSERT INTO laundry_kategori (toko_id,nama,deskripsi,icon,urutan,created_at) VALUES (?,?,?,?,?,NOW())");
            $stmt->execute([$toko_id,$nama,$deskripsi,$icon,$urutan]);
            $success = "Kategori \"$nama\" berhasil ditambahkan.";
        }
    }

    /* ── Edit Kategori ── */
    elseif ($aksi === 'edit_kategori') {
        $kat_id    = (int)($_POST['kat_id']     ?? 0);
        $nama      = trim($_POST['nama_kat']    ?? '');
        $deskripsi = trim($_POST['desk_kat']    ?? '');
        $icon      = trim($_POST['icon_kat']    ?? '');
        $urutan    = (int)($_POST['urutan_kat'] ?? 0);

        if (!$nama) { $error = 'Nama kategori wajib diisi.'; }
        else {
            $stmt = $pdo->prepare("UPDATE laundry_kategori lk JOIN laundry_toko lt ON lt.id=lk.toko_id SET lk.nama=?,lk.deskripsi=?,lk.icon=?,lk.urutan=? WHERE lk.id=? AND lt.owner_id=?");
            $stmt->execute([$nama,$deskripsi,$icon,$urutan,$kat_id,$owner_id]);
            $success = 'Kategori berhasil diperbarui.';
        }
    }

    /* ── Hapus Kategori ── */
    elseif ($aksi === 'hapus_kategori') {
        $kat_id = (int)($_POST['kat_id'] ?? 0);
        // Hapus layanan dulu, lalu kategori
        $stmt = $pdo->prepare("DELETE ll FROM laundry_layanan ll JOIN laundry_kategori lk ON lk.id=ll.kategori_id JOIN laundry_toko lt ON lt.id=lk.toko_id WHERE lk.id=? AND lt.owner_id=?");
        $stmt->execute([$kat_id,$owner_id]);
        $stmt2 = $pdo->prepare("DELETE lk FROM laundry_kategori lk JOIN laundry_toko lt ON lt.id=lk.toko_id WHERE lk.id=? AND lt.owner_id=?");
        $stmt2->execute([$kat_id,$owner_id]);
        $success = 'Kategori beserta layanannya berhasil dihapus.';
    }

    /* ── Tambah Layanan ── */
    elseif ($aksi === 'tambah_layanan') {
        $toko_id         = (int)($_POST['toko_id']         ?? 0);
        $kategori_id     = (int)($_POST['kategori_id']     ?? 0);
        $nama            = trim($_POST['nama']             ?? '');
        $deskripsi       = trim($_POST['deskripsi']        ?? '');
        $harga           = (int)preg_replace('/[^0-9]/','',$_POST['harga'] ?? '0');
        $satuan          = trim($_POST['satuan']           ?? 'pcs');
        $icon            = trim($_POST['icon']             ?? '');
        $warna_icon      = trim($_POST['warna_icon']       ?? '');
        $perlu_penanganan= (int)($_POST['perlu_penanganan'] ?? 0);
        $estimasi          = trim($_POST['estimasi']           ?? '');

        $cek = $pdo->prepare("SELECT id FROM laundry_toko WHERE id=? AND owner_id=?");
        $cek->execute([$toko_id,$owner_id]);
        if (!$cek->fetch()) { $error = 'Toko tidak valid.'; }
        elseif (!$nama || !$harga) { $error = 'Nama dan harga layanan wajib diisi.'; }
        else {
            $stmt = $pdo->prepare("INSERT INTO laundry_layanan (toko_id,kategori_id,nama,deskripsi,harga,satuan,icon,warna_icon,perlu_penanganan,estimasi,aktif) VALUES (?,?,?,?,?,?,?,?,?,?,1)");
            $stmt->execute([$toko_id,$kategori_id,$nama,$deskripsi,$harga,$satuan,$icon,$warna_icon,$perlu_penanganan,$estimasi]);
            $success = "Layanan \"$nama\" berhasil ditambahkan.";
        }
    }

    /* ── Edit Layanan ── */
    elseif ($aksi === 'edit_layanan') {
        $layanan_id      = (int)($_POST['layanan_id']      ?? 0);
        $kategori_id     = (int)($_POST['kategori_id']     ?? 0);
        $nama            = trim($_POST['nama']             ?? '');
        $deskripsi       = trim($_POST['deskripsi']        ?? '');
        $harga           = (int)preg_replace('/[^0-9]/','',$_POST['harga'] ?? '0');
        $satuan          = trim($_POST['satuan']           ?? 'pcs');
        $icon            = trim($_POST['icon']             ?? '');
        $warna_icon      = trim($_POST['warna_icon']       ?? '');
        $perlu_penanganan= (int)($_POST['perlu_penanganan'] ?? 0);
        $estimasi          = trim($_POST['estimasi']           ?? '');

        if (!$nama || !$harga) { $error = 'Nama dan harga wajib diisi.'; }
        else {
            $stmt = $pdo->prepare("UPDATE laundry_layanan ll JOIN laundry_toko lt ON lt.id=ll.toko_id SET ll.kategori_id=?,ll.nama=?,ll.deskripsi=?,ll.harga=?,ll.satuan=?,ll.icon=?,ll.warna_icon=?,ll.perlu_penanganan=?,ll.estimasi=? WHERE ll.id=? AND lt.owner_id=?");
            $stmt->execute([$kategori_id,$nama,$deskripsi,$harga,$satuan,$icon,$warna_icon,$perlu_penanganan,$estimasi,$layanan_id,$owner_id]);
            $success = 'Layanan berhasil diperbarui.';
        }
    }

    /* ── Toggle Aktif Layanan ── */
    elseif ($aksi === 'toggle_layanan') {
        $layanan_id = (int)($_POST['layanan_id'] ?? 0);
        $aktif_baru = (int)($_POST['aktif_baru'] ?? 0);
        $stmt = $pdo->prepare("UPDATE laundry_layanan ll JOIN laundry_toko lt ON lt.id=ll.toko_id SET ll.aktif=? WHERE ll.id=? AND lt.owner_id=?");
        $stmt->execute([$aktif_baru,$layanan_id,$owner_id]);
        $success = 'Status layanan diperbarui.';
    }

    /* ── Hapus Layanan ── */
    elseif ($aksi === 'hapus_layanan') {
        $layanan_id = (int)($_POST['layanan_id'] ?? 0);
        $stmt = $pdo->prepare("DELETE ll FROM laundry_layanan ll JOIN laundry_toko lt ON lt.id=ll.toko_id WHERE ll.id=? AND lt.owner_id=?");
        $stmt->execute([$layanan_id,$owner_id]);
        $success = 'Layanan berhasil dihapus.';
    }

    /* ── Update Status Pesanan ── */
    elseif ($aksi === 'update_pesanan') {
        $pesanan_id  = (int)($_POST['pesanan_id']  ?? 0);
        $status_baru = $_POST['status_baru']        ?? '';
        $allowed = ['DIKONFIRMASI','DIPROSES','SELESAI_CUCI','SELESAI','DIBATALKAN'];
        if (!in_array($status_baru,$allowed)) { $error = 'Status tidak valid.'; }
        else {
            $stmt = $pdo->prepare("UPDATE washup_pesanan p JOIN laundry_toko lt ON lt.id=p.toko_id SET p.status_pesanan=?,p.updated_at=NOW() WHERE p.id=? AND lt.owner_id=?");
            $stmt->execute([$status_baru,$pesanan_id,$owner_id]);
            $success = 'Status pesanan diperbarui.';
        }
    }

    // Redirect agar tidak re-submit on refresh
    if (!$error) {
        $page = match($aksi) {
            'tambah_kategori','edit_kategori','hapus_kategori',
            'tambah_layanan','edit_layanan','toggle_layanan','hapus_layanan' => 'layanan',
            'simpan_toko','toggle_toko' => 'toko',
            default => 'dashboard'
        };
        header("Location: dashboard.php?page=$page&msg=" . urlencode($success));
        exit;
    }
}

// Ambil pesan dari redirect
if (!$success && !empty($_GET['msg'])) $success = $_GET['msg'];
$active_page = $_GET['page'] ?? 'dashboard';

/* ════════════════════════════════════════════════════════════
   AMBIL DATA
════════════════════════════════════════════════════════════ */
$stmt_toko = $pdo->prepare("SELECT * FROM laundry_toko WHERE owner_id=? LIMIT 1");
$stmt_toko->execute([$owner_id]);
$toko = $stmt_toko->fetch(PDO::FETCH_ASSOC);

$kategori_list  = [];
$layanan_by_kat = [];
$pesanan_aktif_list = [];
$pesanan_semua      = [];
$stats = ['aktif'=>0,'menunggu'=>0,'selesai_hari_ini'=>0,'omzet_hari_ini'=>0];
$foto_by_pesanan = [];
$item_by_pesanan = [];
$pesanan_detail_map = [];

if ($toko) {
    /* Kategori */
    $s = $pdo->prepare("SELECT * FROM laundry_kategori WHERE toko_id=? ORDER BY urutan ASC,id ASC");
    $s->execute([$toko['id']]);
    $kategori_list = $s->fetchAll(PDO::FETCH_ASSOC);

    /* Layanan */
    $s = $pdo->prepare("SELECT * FROM laundry_layanan WHERE toko_id=? ORDER BY kategori_id ASC,id ASC");
    $s->execute([$toko['id']]);
    $all_layanan = $s->fetchAll(PDO::FETCH_ASSOC);
    foreach ($all_layanan as $row) {
        $layanan_by_kat[$row['kategori_id']][] = $row;
    }
    // Layanan tanpa kategori
    $layanan_by_kat[0] = $layanan_by_kat[0] ?? [];
    foreach ($all_layanan as $row) {
        if (!$row['kategori_id']) $layanan_by_kat[0][] = $row;
    }

    /* Pesanan aktif (+ alamat lengkap) */
    $s = $pdo->prepare("
        SELECT p.*, u.nama AS customer_nama,
               a.nama_penerima, a.no_hp AS alamat_hp, a.alamat_lengkap, a.kecamatan
        FROM washup_pesanan p
        JOIN users u ON u.id=p.customer_id
        LEFT JOIN washup_alamat a ON a.id=p.alamat_id
        WHERE p.toko_id=? AND p.status_pesanan NOT IN ('SELESAI','DIBATALKAN')
        ORDER BY p.created_at DESC
    ");
    $s->execute([$toko['id']]);
    $pesanan_aktif_list = $s->fetchAll(PDO::FETCH_ASSOC);

    /* Pesanan semua (+ alamat lengkap) */
    $s = $pdo->prepare("
        SELECT p.*, u.nama AS customer_nama,
               a.nama_penerima, a.no_hp AS alamat_hp, a.alamat_lengkap, a.kecamatan
        FROM washup_pesanan p
        JOIN users u ON u.id=p.customer_id
        LEFT JOIN washup_alamat a ON a.id=p.alamat_id
        WHERE p.toko_id=?
        ORDER BY p.created_at DESC LIMIT 100
    ");
    $s->execute([$toko['id']]);
    $pesanan_semua = $s->fetchAll(PDO::FETCH_ASSOC);

    $stats['aktif']    = count($pesanan_aktif_list);
    $stats['menunggu'] = count(array_filter($pesanan_aktif_list, fn($p) => $p['status_pesanan']==='MENUNGGU_KONFIRMASI'));
    $s = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(subtotal),0) AS omzet FROM washup_pesanan WHERE toko_id=? AND status_pesanan='SELESAI' AND DATE(updated_at)=CURDATE()");
    $s->execute([$toko['id']]);
    $dr = $s->fetch(PDO::FETCH_ASSOC);
    $stats['selesai_hari_ini'] = (int)$dr['cnt'];
    $stats['omzet_hari_ini']   = (int)$dr['omzet'];

    /* Foto & item per pesanan, untuk modal detail (semua pesanan milik toko ini) */
    $s = $pdo->prepare("
        SELECT pf.pesanan_id, pf.url_foto
        FROM washup_pesanan_foto pf
        JOIN washup_pesanan p ON p.id = pf.pesanan_id
        WHERE p.toko_id = ?
    ");
    $s->execute([$toko['id']]);
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $foto_by_pesanan[$row['pesanan_id']][] = $row['url_foto'];
    }

    $s = $pdo->prepare("
        SELECT pi.*
        FROM washup_pesanan_item pi
        JOIN washup_pesanan p ON p.id = pi.pesanan_id
        WHERE p.toko_id = ?
    ");
    $s->execute([$toko['id']]);
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $item_by_pesanan[$row['pesanan_id']][] = $row;
    }

    /* Gabungkan jadi satu peta detail (dipakai modal via JSON di JS) */
    foreach (array_merge($pesanan_semua, $pesanan_aktif_list) as $p) {
        if (isset($pesanan_detail_map[$p['id']])) continue; // sudah ada, skip duplikat
        $pesanan_detail_map[$p['id']] = [
            'id'               => (int)$p['id'],
            'kode_pesanan'     => $p['kode_pesanan'],
            'status_pesanan'   => $p['status_pesanan'],
            'status_label'     => null, // diisi di JS dari peta status
            'metode_bayar'     => $p['metode_bayar'],
            'status_bayar'     => $p['status_bayar'],
            'subtotal'         => (int)$p['subtotal'],
            'ongkir'           => (int)$p['ongkir'],
            'total'            => (int)$p['total'],
            'sesi_jemput'      => $p['sesi_jemput'],
            'tanggal_jemput'   => $p['tanggal_jemput'],
            'catatan_customer' => $p['catatan_customer'],
            'created_at'       => $p['created_at'],
            'customer_nama'    => $p['customer_nama'],
            'nama_penerima'    => $p['nama_penerima'],
            'alamat_hp'        => $p['alamat_hp'],
            'alamat_lengkap'   => $p['alamat_lengkap'],
            'kecamatan'        => $p['kecamatan'],
            'va_number'        => $p['va_number'],
            'payment_type'     => $p['payment_type'],
            'items'            => array_map(function($it) {
                return [
                    'nama_item'     => $it['nama_item'],
                    'jenis_cuci'    => $it['jenis_cuci'],
                    'penanganan'    => $it['penanganan'],
                    'harga_satuan'  => (int)$it['harga_satuan'],
                    'jumlah'        => (int)$it['jumlah'],
                    'subtotal'      => (int)$it['subtotal'],
                    'catatan'       => $it['catatan'],
                ];
            }, $item_by_pesanan[$p['id']] ?? []),
            'photos'           => array_map(function($url) {
                // url_foto bisa berupa base64 data URI ("data:image/...") ATAU path relatif
                // ke root project ("uploads/bukti/xxx.jpg"). Cuma yang path relatif yang perlu prefix "../".
                $isFullUrl  = strpos($url, 'http') === 0;
                $isDataUri  = strpos($url, 'data:') === 0;
                return ($isFullUrl || $isDataUri) ? $url : '../' . ltrim($url, '/');
            }, $foto_by_pesanan[$p['id']] ?? []),
        ];
    }
}

/* ════════════ HELPERS ════════════ */
$status_label = [
    'MENUNGGU_KONFIRMASI'=>'Menunggu Konfirmasi','DIKONFIRMASI'=>'Dikonfirmasi',
    'DIPROSES'=>'Sedang Diproses','SELESAI_CUCI'=>'Selesai Dicuci',
    'SELESAI'=>'Selesai','DIBATALKAN'=>'Dibatalkan',
];
$next_status = [
    'MENUNGGU_KONFIRMASI'=>['value'=>'DIKONFIRMASI', 'label'=>'Konfirmasi Pesanan','class'=>'btn-success'],
    'DIKONFIRMASI'       =>['value'=>'DIPROSES',     'label'=>'Mulai Proses',      'class'=>'btn-primary'],
    'DIPROSES'           =>['value'=>'SELESAI_CUCI', 'label'=>'Selesai Dicuci',    'class'=>'btn-info'],
    'SELESAI_CUCI'       =>['value'=>'SELESAI',      'label'=>'Selesai & Kembali', 'class'=>'btn-success'],
];

/* Fungsi tipe kategori (sama seperti pesan.php) */
function tipeKategori(string $nama): string {
    $n = mb_strtolower($nama);
    if (strpos($n,'lipat')   !== false) return 'cuci_lipat';
    if (strpos($n,'setrika') !== false) return 'cuci_setrika';
    return 'lainnya';
}
function iconKategoriDefault(string $nama): string {
    $n = mb_strtolower($nama);
    if (strpos($n,'lipat')   !== false) return '🧺';
    if (strpos($n,'setrika') !== false) return '👔';
    if (strpos($n,'baju')    !== false || strpos($n,'pakaian') !== false) return '👕';
    if (strpos($n,'celana')  !== false) return '👖';
    if (strpos($n,'sprei')   !== false || strpos($n,'lainnya') !== false) return '🛏️';
    if (strpos($n,'express') !== false) return '⚡';
    return '🧺';
}
function iconLayananDefault(string $nama): array {
    $n = mb_strtolower($nama);
    if (strpos($n,'sprei')   !== false || strpos($n,'seprai')  !== false) return ['icon'=>'🛏️','bg'=>'#e0f7fa'];
    if (strpos($n,'selimut') !== false) return ['icon'=>'🌟','bg'=>'#fff8e1'];
    if (strpos($n,'handuk')  !== false) return ['icon'=>'🏖️','bg'=>'#fbe9e7'];
    if (strpos($n,'jaket')   !== false || strpos($n,'hoodie')  !== false || strpos($n,'sweater') !== false) return ['icon'=>'🧥','bg'=>'#e8eaf6'];
    if (strpos($n,'celana')  !== false || strpos($n,'jeans')   !== false || strpos($n,'levis')   !== false) return ['icon'=>'👖','bg'=>'#f3e5f5'];
    if (strpos($n,'kerudung')!== false || strpos($n,'hijab')   !== false) return ['icon'=>'🧕','bg'=>'#fce4ec'];
    if (strpos($n,'setrika') !== false) return ['icon'=>'👔','bg'=>'#fff3e0'];
    if (strpos($n,'lipat')   !== false || strpos($n,'cuci')    !== false) return ['icon'=>'👕','bg'=>'#e8f4fd'];
    if (strpos($n,'express') !== false) return ['icon'=>'⚡','bg'=>'#fffde7'];
    return ['icon'=>'🧺','bg'=>'#f1f8e9'];
}

$JENIS_PAKAIAN = [
    'baju'   => ['label'=>'Baju',   'icon'=>'👕','bg'=>'#e8f4fd'],
    'celana' => ['label'=>'Celana', 'icon'=>'👖','bg'=>'#f3e5f5'],
];

$ICON_OPTIONS = ['👕','👖','🧺','👔','🛏️','🌟','🏖️','🧥','🧕','⚡','🎽','👗','👘','🩲','🩳','🧦','🧤','🎩','🪣','✨'];
$WARNA_OPTIONS = [
    '#e8f4fd'=>'Biru Muda','#f3e5f5'=>'Ungu Muda','#e0f7fa'=>'Cyan Muda',
    '#fff8e1'=>'Kuning Muda','#fbe9e7'=>'Merah Muda','#e8eaf6'=>'Indigo Muda',
    '#fce4ec'=>'Pink Muda','#fff3e0'=>'Oranye Muda','#fffde7'=>'Kuning Pale',
    '#f1f8e9'=>'Hijau Muda','#e8f5e9'=>'Hijau Segar','#fff9c4'=>'Lemon',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Dashboard Owner – WashUp</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --blue:#1a6bbf;--blue-d:#155299;--blue-l:#e8f0fe;
  --green:#16a34a;--green-l:#dcfce7;
  --orange:#f57c00;--orange-l:#fff3e0;
  --red:#dc2626;--red-l:#fee2e2;
  --gray-0:#f8f9fc;--gray-1:#f1f3f6;--gray-2:#e4e8ef;
  --gray-3:#d1d7e0;--gray-4:#94a3b8;--gray-5:#64748b;
  --ink:#1e293b;--white:#fff;
  --font:'Plus Jakarta Sans',sans-serif;
  --topbar-h:64px;--sidebar:240px;
}
body{font-family:var(--font);background:var(--gray-0);color:var(--ink);min-height:100vh}

/* TOPBAR */
.topbar{position:fixed;top:0;left:0;right:0;z-index:300;height:var(--topbar-h);background:var(--white);border-bottom:1px solid var(--gray-2);display:flex;align-items:center;padding:0 28px;gap:16px;box-shadow:0 1px 8px rgba(0,0,0,.06)}
.logo{display:flex;align-items:center;gap:10px;text-decoration:none}
.logo-text{font-size:18px;font-weight:800;color:var(--ink);letter-spacing:-.4px}
.logo-text span{color:var(--blue)}
.topbar-right{display:flex;align-items:center;gap:12px;margin-left:auto}
.notif-btn{width:38px;height:38px;border-radius:10px;background:var(--gray-0);border:1.5px solid var(--gray-2);display:flex;align-items:center;justify-content:center;cursor:pointer;position:relative;transition:all .2s}
.notif-btn:hover{background:var(--gray-1)}
.notif-btn svg{width:18px;height:18px;stroke:var(--gray-5);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.notif-badge{position:absolute;top:6px;right:6px;width:7px;height:7px;border-radius:50%;background:#ef4444;border:1.5px solid white}
.user-chip{display:flex;align-items:center;gap:8px;padding:6px 12px 6px 6px;background:var(--gray-0);border:1.5px solid var(--gray-2);border-radius:10px;cursor:pointer;transition:all .2s;font-size:13px;font-weight:700;color:var(--ink)}
.user-chip:hover{background:var(--gray-1)}
.user-avatar{width:28px;height:28px;border-radius:8px;background:var(--blue);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:800;color:white}
.user-role-dot{width:8px;height:8px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 2px #dcfce7}

/* SIDEBAR */
.sidebar{width:var(--sidebar);flex-shrink:0;position:fixed;top:var(--topbar-h);left:0;bottom:0;background:var(--white);border-right:1px solid var(--gray-2);padding:20px 12px;overflow-y:auto}
.nav-label{font-size:10px;font-weight:800;color:var(--gray-4);padding:14px 14px 6px;letter-spacing:.08em;text-transform:uppercase}
.nav-item{display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:10px;text-decoration:none;font-size:13.5px;font-weight:600;color:var(--gray-5);cursor:pointer;background:none;border:none;width:100%;font-family:var(--font);transition:all .18s}
.nav-item i{font-size:18px;flex-shrink:0}
.nav-item:hover{background:var(--gray-0);color:var(--ink)}
.nav-item.active{background:rgba(26,107,191,.09);color:var(--blue);font-weight:700}
.nav-item.danger{color:var(--red)}
.nav-item.danger:hover{background:var(--red-l)}

/* LAYOUT */
.layout{margin-top:var(--topbar-h);display:flex;flex:1}
.main{margin-left:var(--sidebar);flex:1;min-width:0}
.content-wrap{padding:28px 36px 60px}
.page-section{display:none}
.page-section.active{display:block}

/* PAGE HEADER */
.page-header{margin-bottom:24px}
.page-header h2{font-size:22px;font-weight:800;color:var(--ink);margin-bottom:4px}
.page-header p{font-size:13.5px;color:var(--gray-5)}

/* STAT CARDS */
.stat-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-bottom:28px}
.stat-card{background:var(--white);border:1px solid var(--gray-2);border-radius:14px;padding:18px 20px}
.stat-card .sc-icon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;margin-bottom:12px}
.stat-card .sc-icon i{font-size:20px}
.sc-icon.blue{background:var(--blue-l);color:var(--blue)}.sc-icon.green{background:var(--green-l);color:var(--green)}.sc-icon.orange{background:var(--orange-l);color:var(--orange)}.sc-icon.red{background:var(--red-l);color:var(--red)}
.stat-card .sc-val{font-size:26px;font-weight:800;color:var(--ink);margin-bottom:2px}
.stat-card .sc-val.green{color:var(--green)}
.stat-card .sc-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--gray-4)}

/* SECTION CARD */
.sc{background:var(--white);border:1px solid var(--gray-2);border-radius:16px;padding:24px;margin-bottom:20px}
.sc-head{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:20px}
.sc-head h3{font-size:16px;font-weight:800;color:var(--ink);display:flex;align-items:center;gap:8px}
.sc-head h3 i{font-size:18px;color:var(--blue)}

/* FORM */
.form-label{font-size:13px;font-weight:700;color:var(--ink);margin-bottom:5px;display:block}
.form-label .req{color:var(--red);margin-left:2px}
.form-control,.form-select{width:100%;border:1.5px solid var(--gray-2);border-radius:10px;padding:10px 14px;font-size:14px;font-family:var(--font);color:var(--ink);outline:none;background:var(--white);transition:border-color .15s}
.form-control:focus,.form-select:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(26,107,191,.1)}
textarea.form-control{resize:vertical;min-height:80px}
.input-group{display:flex;align-items:center}
.input-group .prefix{border:1.5px solid var(--gray-2);border-right:none;border-radius:10px 0 0 10px;padding:10px 12px;background:var(--gray-1);font-size:14px;color:var(--gray-5);font-weight:600;white-space:nowrap}
.input-group .form-control{border-radius:0 10px 10px 0}

/* BUTTONS */
.btn{display:inline-flex;align-items:center;gap:7px;padding:10px 20px;border-radius:10px;font-size:13.5px;font-weight:700;cursor:pointer;border:none;font-family:var(--font);transition:all .15s;text-decoration:none}
.btn i{font-size:16px}
.btn-primary{background:var(--blue);color:#fff}.btn-primary:hover{background:var(--blue-d);color:#fff}
.btn-success{background:var(--green);color:#fff}.btn-success:hover{background:#15803d;color:#fff}
.btn-danger{background:var(--red);color:#fff}.btn-danger:hover{background:#b91c1c;color:#fff}
.btn-warning{background:#d97706;color:#fff}.btn-warning:hover{background:#b45309;color:#fff}
.btn-outline{background:var(--white);color:var(--ink);border:1.5px solid var(--gray-2)}.btn-outline:hover{background:var(--gray-1)}
.btn-outline-danger{background:var(--white);color:var(--red);border:1.5px solid var(--red-l)}.btn-outline-danger:hover{background:var(--red-l)}
.btn-sm{padding:6px 12px;font-size:12px;border-radius:8px}.btn-sm i{font-size:14px}
.btn-full{width:100%;justify-content:center}

/* STATUS & CHIPS */
.toko-status{display:inline-flex;align-items:center;gap:6px;padding:5px 14px;border-radius:20px;font-size:12px;font-weight:700}
.toko-status.buka{background:var(--green-l);color:#166534}.toko-status.tutup{background:var(--red-l);color:#991b1b}
.dot{width:7px;height:7px;border-radius:50%;background:currentColor;display:inline-block}
.alert{border-radius:12px;padding:14px 18px;font-size:14px;font-weight:600;display:flex;align-items:flex-start;gap:10px;margin-bottom:20px;border:none}
.alert i{font-size:18px;margin-top:1px;flex-shrink:0}
.alert.success{background:var(--green-l);color:#166534}.alert.danger{background:var(--red-l);color:#991b1b}
.alert .close-alert{margin-left:auto;cursor:pointer;opacity:.6;background:none;border:none;font-size:18px;color:inherit;padding:0;line-height:1}
.status-banner{border-radius:12px;padding:14px 18px;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px}
.sb-buka{background:var(--green-l);border:1px solid #bbf7d0}.sb-tutup{background:var(--red-l);border:1px solid #fecaca}
.sb-text{font-size:14px;font-weight:700}
.sb-buka .sb-text{color:#166534}.sb-tutup .sb-text{color:#991b1b}

/* ORDER CARDS */
.order-card{background:var(--gray-0);border:1.5px solid var(--gray-2);border-radius:14px;padding:18px;margin-bottom:14px}
.order-card.waiting{border-left:4px solid #f59e0b}.order-card.proses{border-left:4px solid var(--blue)}.order-card.done{border-left:4px solid var(--green)}
.order-header{display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:12px}
.order-cname{font-size:15px;font-weight:800}
.order-cmeta{font-size:12px;color:var(--gray-5);margin-top:3px;display:flex;flex-direction:column;gap:2px}
.order-cmeta span{display:flex;align-items:center;gap:5px}
.order-id{text-align:right;font-size:12px;color:var(--gray-5);cursor:pointer}
.order-id:hover .oid{text-decoration:underline}
.order-id .oid{color:var(--blue);font-weight:700;font-size:13px}
.status-pill{display:inline-flex;align-items:center;gap:5px;padding:4px 12px;border-radius:20px;font-size:11px;font-weight:700}
.sp-waiting{background:#fef3c7;color:#92400e}.sp-process{background:var(--blue-l);color:#1e40af}
.sp-done{background:var(--green-l);color:#166534}.sp-cancel{background:var(--red-l);color:#991b1b}
.order-detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px}
.odg-item .odg-label{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;color:var(--gray-4);margin-bottom:3px}
.odg-item .odg-val{font-size:14px;font-weight:700;color:var(--ink)}
.odg-item .odg-val.price{color:var(--blue);font-size:16px}
.order-actions{display:flex;gap:8px;margin-top:14px;flex-wrap:wrap}
.order-photo-hint{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;color:var(--blue);margin-top:8px;cursor:pointer}
.order-photo-hint i{font-size:14px}

/* MISC */
.not-registered{text-align:center;padding:60px 20px}
.not-registered i{font-size:56px;color:var(--gray-3);margin-bottom:16px;display:block}
.not-registered h3{font-size:18px;font-weight:800;margin-bottom:8px}
.not-registered p{font-size:14px;color:var(--gray-5);margin-bottom:20px}
.empty{text-align:center;padding:40px 16px;color:var(--gray-4)}
.empty i{font-size:40px;margin-bottom:10px;display:block}
.empty p{font-size:13px}
.filter-bar{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px}
.filter-pill{border:1.5px solid var(--gray-2);background:var(--white);color:var(--gray-5);padding:6px 16px;border-radius:20px;cursor:pointer;font-size:12px;font-weight:700;font-family:var(--font);transition:all .15s}
.filter-pill:hover{border-color:var(--blue);color:var(--blue)}
.filter-pill.active{background:var(--blue);color:#fff;border-color:var(--blue)}
.integration-info{background:linear-gradient(135deg,#eff6ff,#dbeafe);border:1px solid #bfdbfe;border-radius:12px;padding:14px 18px;margin-bottom:20px;font-size:13px;color:#1e40af;font-weight:600;display:flex;align-items:flex-start;gap:10px}
.integration-info i{font-size:18px;flex-shrink:0;margin-top:1px}
.foto-preview{width:100%;max-height:120px;object-fit:cover;border-radius:10px;margin-bottom:8px}
.badge-nonaktif{background:var(--gray-2);color:var(--gray-5);font-size:10px;font-weight:700;padding:2px 8px;border-radius:20px;margin-left:6px}
.divider{border:none;border-top:1px solid var(--gray-2);margin:20px 0}

/* ════════════════════════════════════
   KELOLA LAYANAN
════════════════════════════════════ */

.kat-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px}
.kat-tab{display:inline-flex;align-items:center;gap:6px;padding:8px 18px;border-radius:12px;border:1.5px solid var(--gray-2);background:var(--white);font-size:13px;font-weight:700;color:var(--gray-5);cursor:pointer;font-family:var(--font);transition:all .15s}
.kat-tab:hover{border-color:var(--blue);color:var(--blue);background:var(--blue-l)}
.kat-tab.active{background:var(--blue);color:#fff;border-color:var(--blue)}
.kat-tab .tab-icon{font-size:15px}
.kat-add-tab{border-style:dashed;color:var(--gray-4)}
.kat-add-tab:hover{border-color:var(--green);color:var(--green);background:#f0fdf4}

.lay-editor-wrap{display:grid;grid-template-columns:1fr 400px;gap:20px;align-items:flex-start}
@media(max-width:1100px){.lay-editor-wrap{grid-template-columns:1fr}}

.preview-shell{
  position:sticky;top:90px;
  background:var(--gray-0);
  border-radius:16px;
  border:2px solid var(--blue-l);
  overflow:hidden;
}
.preview-label{
  background:var(--blue);color:white;
  font-size:11px;font-weight:800;letter-spacing:.5px;text-transform:uppercase;
  padding:7px 16px;display:flex;align-items:center;gap:6px;
}
.preview-label i{font-size:14px}
.preview-scroll{max-height:78vh;overflow-y:auto;padding:0}

.pv-kat-head{
  background:#fff;padding:14px 16px 8px;
  border-top:6px solid var(--gray-0);
  display:flex;align-items:flex-start;justify-content:space-between;gap:8px;
}
.pv-kat-title{font-size:12px;font-weight:800;letter-spacing:.5px;text-transform:uppercase;display:flex;align-items:center;gap:6px;color:var(--ink)}
.pv-kat-desc{font-size:11px;color:var(--gray-5);margin-top:2px}
.pv-kat-actions{display:flex;gap:4px;flex-shrink:0}
.pv-paket-info{background:#fff;padding:8px 16px 10px;display:flex;align-items:center;gap:8px;border-bottom:1px solid var(--gray-1)}
.pv-paket-chip{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;padding:4px 10px;border-radius:20px}
.chip-lipat{background:#e8f4fd;color:#1557b0}.chip-setrika{background:#fff3e0;color:#e65100}
.pv-paket-hint{font-size:10px;color:var(--gray-5)}

.pv-item-list{background:#fff}
.pv-item{display:flex;align-items:center;gap:10px;padding:11px 16px;border-bottom:1px solid var(--gray-1);position:relative}
.pv-item:last-child{border-bottom:none}
.pv-icon{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:21px;flex-shrink:0}
.pv-info{flex:1;min-width:0}
.pv-name{font-size:12.5px;font-weight:700;color:var(--ink)}
.pv-desc{font-size:11px;color:var(--gray-5);margin-top:1px}
.pv-price{font-size:12px;font-weight:700;color:var(--green);margin-top:2px}
.pv-badge{display:inline-flex;align-items:center;gap:3px;font-size:9.5px;font-weight:700;padding:2px 7px;border-radius:20px;margin-top:3px}
.badge-blue{background:var(--blue-l);color:var(--blue-d)}.badge-orange{background:var(--orange-l);color:var(--orange)}
.pv-add-btn{width:26px;height:26px;border-radius:50%;border:2px solid var(--blue);background:var(--blue);color:#fff;font-size:15px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.pv-empty-kat{padding:20px 16px;text-align:center;color:var(--gray-4);font-size:12px;background:#fff}
.pv-kat-section{margin-bottom:2px}

.lay-row{display:flex;align-items:center;gap:10px;padding:12px 0;border-bottom:1px solid var(--gray-1)}
.lay-row:last-child{border-bottom:none}
.lay-row-icon{width:36px;height:36px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0}
.lay-row-info{flex:1;min-width:0}
.lay-row-name{font-size:13.5px;font-weight:700;color:var(--ink)}
.lay-row-meta{font-size:11.5px;color:var(--gray-5);margin-top:2px}
.lay-row-price{font-size:13px;font-weight:800;color:var(--blue);white-space:nowrap;margin-right:4px}
.lay-row-actions{display:flex;gap:4px;flex-shrink:0}
.lay-inactive{opacity:.45}

.icon-picker{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.icon-opt{width:36px;height:36px;border-radius:8px;border:2px solid var(--gray-2);background:var(--white);font-size:18px;display:flex;align-items:center;justify-content:center;cursor:pointer;transition:all .12s}
.icon-opt:hover{border-color:var(--blue);background:var(--blue-l)}
.icon-opt.selected{border-color:var(--blue);background:var(--blue-l);box-shadow:0 0 0 3px rgba(26,107,191,.2)}

.color-picker{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.color-opt{width:30px;height:30px;border-radius:8px;border:2px solid transparent;cursor:pointer;transition:all .12s}
.color-opt:hover,.color-opt.selected{border-color:var(--ink);transform:scale(1.15)}

.modal-ov{display:none;position:fixed;inset:0;z-index:600;background:rgba(0,0,0,.45);backdrop-filter:blur(3px);align-items:center;justify-content:center;padding:16px}
.modal-ov.open{display:flex}
.modal-box{background:var(--white);border-radius:18px;padding:28px;width:100%;max-width:560px;max-height:90vh;overflow-y:auto;animation:zoomIn .2s cubic-bezier(.32,1,.23,1)}
@keyframes zoomIn{from{opacity:0;transform:scale(.95)}to{opacity:1;transform:scale(1)}}
.modal-box h4{font-size:17px;font-weight:800;margin-bottom:20px;display:flex;align-items:center;gap:8px}
.modal-box h4 i{color:var(--blue)}
.modal-actions{display:flex;gap:10px;margin-top:20px}
.modal-actions .btn{flex:1;justify-content:center}

.switch{position:relative;display:inline-block;width:42px;height:24px;flex-shrink:0}
.switch input{opacity:0;width:0;height:0}
.slider{position:absolute;cursor:pointer;inset:0;background:#ccc;transition:.3s;border-radius:24px}
.slider:before{position:absolute;content:"";height:18px;width:18px;left:3px;bottom:3px;background:white;transition:.3s;border-radius:50%}
input:checked + .slider{background:var(--blue)}
input:checked + .slider:before{transform:translateX(18px)}

.tipe-badge{font-size:10px;font-weight:700;padding:2px 9px;border-radius:20px;margin-left:6px}
.tipe-lipat{background:#e8f4fd;color:#1557b0}.tipe-setrika{background:#fff3e0;color:#e65100}.tipe-lainnya{background:var(--gray-1);color:var(--gray-5)}

/* ════════════════════════════════════
   MODAL DETAIL PESANAN (BARU)
════════════════════════════════════ */
.dp-section{margin-bottom:18px}
.dp-section:last-child{margin-bottom:0}
.dp-section-title{font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;color:var(--gray-4);margin-bottom:8px;display:flex;align-items:center;gap:6px}
.dp-row{display:flex;justify-content:space-between;gap:12px;padding:6px 0;font-size:13px;border-bottom:1px dashed var(--gray-2)}
.dp-row:last-child{border-bottom:none}
.dp-row .k{color:var(--gray-5)}
.dp-row .v{font-weight:700;color:var(--ink);text-align:right}
.dp-item-row{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;padding:8px 0;border-bottom:1px solid var(--gray-1);font-size:13px}
.dp-item-row:last-child{border-bottom:none}
.dp-item-name{font-weight:700;color:var(--ink)}
.dp-item-meta{font-size:11.5px;color:var(--gray-5);margin-top:2px}
.dp-item-price{font-weight:700;color:var(--blue);white-space:nowrap}
.dp-photo-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.dp-photo-grid img{width:100%;aspect-ratio:1/1;object-fit:cover;border-radius:10px;border:1px solid var(--gray-2);cursor:pointer;transition:transform .15s}
.dp-photo-grid img:hover{transform:scale(1.04)}
.dp-no-photo{text-align:center;padding:20px;color:var(--gray-4);font-size:12.5px;background:var(--gray-0);border-radius:10px}
.dp-no-photo i{font-size:26px;display:block;margin-bottom:6px}
.dp-lightbox{display:none;position:fixed;inset:0;z-index:700;background:rgba(0,0,0,.85);align-items:center;justify-content:center;padding:24px}
.dp-lightbox.open{display:flex}
.dp-lightbox img{max-width:100%;max-height:90vh;border-radius:8px}
.dp-lightbox-close{position:absolute;top:20px;right:24px;color:white;font-size:28px;cursor:pointer;background:none;border:none}

/* Responsive */
@media(max-width:768px){
  :root{--sidebar:0px}
  .sidebar{display:none}.main{margin-left:0}
  .content-wrap{padding:16px 14px 80px}
  .stat-grid{grid-template-columns:1fr 1fr}
  .order-detail-grid{grid-template-columns:1fr}
  .lay-editor-wrap{grid-template-columns:1fr}
  .bottom-nav{display:flex}
  .dp-photo-grid{grid-template-columns:repeat(2,1fr)}
}
@media(min-width:769px){.bottom-nav{display:none}}
.bottom-nav{position:fixed;bottom:0;left:0;right:0;z-index:200;background:var(--white);border-top:1px solid var(--gray-2)}
.bottom-nav .nav-item{flex:1;display:flex;flex-direction:column;align-items:center;padding:10px 0 14px;font-size:10px;font-weight:700;color:var(--gray-5);gap:4px;border-radius:0;background:none;border:none;cursor:pointer;font-family:var(--font);transition:color .15s;text-decoration:none}
.bottom-nav .nav-item i{font-size:22px}
.bottom-nav .nav-item.active{color:var(--blue)}

.help-tip{background:var(--blue-l);border:1px solid #bfdbfe;border-radius:10px;padding:10px 14px;font-size:12px;color:#1e40af;display:flex;gap:8px;margin-bottom:14px}
.help-tip i{flex-shrink:0;font-size:15px;margin-top:1px}

.kat-editor-head{
  display:flex;align-items:center;gap:12px;
  background:var(--gray-0);border-radius:12px;
  padding:14px 16px;margin-bottom:16px;
  border:1.5px solid var(--gray-2);
}
.kat-editor-icon-big{font-size:28px;line-height:1}
.kat-editor-info{flex:1}
.kat-editor-name{font-size:15px;font-weight:800;color:var(--ink)}
.kat-editor-meta{font-size:12px;color:var(--gray-5);margin-top:2px}
.kat-editor-actions{display:flex;gap:6px}
</style>
</head>
<body>

<!-- ══ TOPBAR ══ -->
<header class="topbar">
  <a class="logo" href="home.php">
    <svg width="36" height="36" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg" style="flex-shrink:0">
      <rect width="36" height="36" rx="9" fill="#1a6bbf"/>
      <circle cx="18" cy="19" r="9" stroke="white" stroke-width="2" fill="none"/>
      <circle cx="18" cy="19" r="5.5" stroke="rgba(255,255,255,0.5)" stroke-width="1.5" fill="none"/>
      <circle cx="18" cy="19" r="1.8" fill="white"/>
      <circle cx="14" cy="15.5" r="1" fill="rgba(255,255,255,0.6)"/>
      <circle cx="22" cy="15.5" r="1" fill="rgba(255,255,255,0.6)"/>
      <circle cx="14" cy="22.5" r="1" fill="rgba(255,255,255,0.6)"/>
      <circle cx="22" cy="22.5" r="1" fill="rgba(255,255,255,0.6)"/>
      <rect x="10" y="8" width="16" height="4" rx="1.5" fill="rgba(255,255,255,0.25)"/>
      <circle cx="22.5" cy="10" r="1.2" fill="white"/>
      <rect x="11.5" y="9.2" width="6" height="1.6" rx="0.8" fill="rgba(255,255,255,0.5)"/>
    </svg>
    <span class="logo-text">Wash<span>Up</span></span>
  </a>
  <div class="topbar-right">
    <button class="notif-btn" onclick="window.location.href='notifikasi.php'" title="Notifikasi">
      <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      <div class="notif-badge"></div>
    </button>
    <div class="user-chip" onclick="window.location.href='profil.php'">
      <div class="user-avatar"><?php echo strtoupper(mb_substr($owner_name,0,1)); ?></div>
      LAUNDRY
      <div class="user-role-dot"></div>
    </div>
  </div>
</header>

<div class="layout">

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="nav-label">Kelola Toko</div>
    <button class="nav-item <?php echo $active_page==='dashboard'?'active':''; ?>" onclick="showPage('dashboard',this)">
      <i class="bi bi-speedometer2"></i> Dashboard
    </button>
    <button class="nav-item <?php echo $active_page==='pesanan'?'active':''; ?>" onclick="showPage('pesanan',this)">
      <i class="bi bi-basket"></i> Pesanan Masuk
      <?php if($stats['menunggu']>0): ?>
      <span style="margin-left:auto;background:var(--red);color:#fff;font-size:10px;font-weight:800;padding:2px 7px;border-radius:20px"><?php echo $stats['menunggu']; ?></span>
      <?php endif; ?>
    </button>
    <button class="nav-item <?php echo $active_page==='riwayat'?'active':''; ?>" onclick="showPage('riwayat',this)">
      <i class="bi bi-clock-history"></i> Riwayat Pesanan
    </button>
    <div class="nav-label">Pengaturan</div>
    <button class="nav-item <?php echo $active_page==='toko'?'active':''; ?>" onclick="showPage('toko',this)">
      <i class="bi bi-shop"></i> Info Toko
    </button>
    <button class="nav-item <?php echo $active_page==='layanan'?'active':''; ?>" onclick="showPage('layanan',this)">
      <i class="bi bi-list-check"></i> Kelola Layanan
    </button>
    <div style="margin-top:auto;padding-top:20px">
      <a href="logout.php" class="nav-item danger">
        <i class="bi bi-box-arrow-right"></i> Logout
      </a>
    </div>
  </aside>

  <main class="main">
    <div class="content-wrap">

      <!-- ALERT -->
      <?php if($success): ?>
      <div class="alert success" id="alertBox">
        <i class="bi bi-check-circle-fill"></i>
        <span><?php echo htmlspecialchars($success); ?></span>
        <button class="close-alert" onclick="this.closest('.alert').remove()">×</button>
      </div>
      <?php endif; ?>
      <?php if($error): ?>
      <div class="alert danger" id="alertBox">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <span><?php echo htmlspecialchars($error); ?></span>
        <button class="close-alert" onclick="this.closest('.alert').remove()">×</button>
      </div>
      <?php endif; ?>

      <!-- ══════════════════════ DASHBOARD ══════════════════════ -->
      <div id="page-dashboard" class="page-section <?php echo $active_page==='dashboard'?'active':''; ?>">
        <div class="page-header">
          <h2>Selamat datang, <?php echo htmlspecialchars($owner_name); ?>!</h2>
          <p>Kelola operasional laundry Anda secara real-time.</p>
        </div>
        <?php if(!$toko): ?>
        <div class="not-registered">
          <i class="bi bi-shop-window"></i>
          <h3>Toko belum didaftarkan</h3>
          <p>Daftarkan toko Anda agar tampil di halaman customer WashUp.</p>
          <button class="btn btn-primary" onclick="showPage('toko',null)"><i class="bi bi-plus-circle"></i> Daftarkan Toko</button>
        </div>
        <?php else: ?>
        <div class="status-banner <?php echo strtolower($toko['status'])==='buka'?'sb-buka':'sb-tutup'; ?>">
          <div style="display:flex;align-items:center;gap:10px">
            <i class="bi bi-<?php echo $toko['status']==='BUKA'?'door-open':'door-closed'; ?>" style="font-size:20px"></i>
            <div>
              <div class="sb-text">
                <?php echo htmlspecialchars($toko['nama']); ?>
                <span class="toko-status <?php echo strtolower($toko['status']); ?>" style="margin-left:8px">
                  <span class="dot"></span><?php echo $toko['status']; ?>
                </span>
              </div>
              <div style="font-size:12px;margin-top:2px;opacity:.75"><?php echo htmlspecialchars($toko['alamat']); ?></div>
            </div>
          </div>
          <form method="POST" style="margin:0">
            <input type="hidden" name="aksi" value="toggle_toko">
            <input type="hidden" name="toko_id" value="<?php echo $toko['id']; ?>">
            <input type="hidden" name="status_baru" value="<?php echo $toko['status']==='BUKA'?'TUTUP':'BUKA'; ?>">
            <button type="submit" class="btn btn-sm <?php echo $toko['status']==='BUKA'?'btn-danger':'btn-success'; ?>"
              onclick="return confirm('Yakin ingin <?php echo $toko['status']==='BUKA'?'menutup':'membuka'; ?> toko?')">
              <i class="bi bi-<?php echo $toko['status']==='BUKA'?'pause-fill':'play-fill'; ?>"></i>
              <?php echo $toko['status']==='BUKA'?'Tutup Toko':'Buka Toko'; ?>
            </button>
          </form>
        </div>
        <div class="stat-grid">
          <div class="stat-card"><div class="sc-icon blue"><i class="bi bi-basket"></i></div><div class="sc-val"><?php echo $stats['aktif']; ?></div><div class="sc-label">Pesanan Aktif</div></div>
          <div class="stat-card"><div class="sc-icon orange"><i class="bi bi-hourglass-split"></i></div><div class="sc-val"><?php echo $stats['menunggu']; ?></div><div class="sc-label">Perlu Konfirmasi</div></div>
          <div class="stat-card"><div class="sc-icon green"><i class="bi bi-check-circle"></i></div><div class="sc-val"><?php echo $stats['selesai_hari_ini']; ?></div><div class="sc-label">Selesai Hari Ini</div></div>
          <div class="stat-card"><div class="sc-icon green"><i class="bi bi-cash-stack"></i></div><div class="sc-val green" style="font-size:20px">Rp <?php echo number_format($stats['omzet_hari_ini'],0,',','.'); ?></div><div class="sc-label">Omzet Hari Ini</div></div>
        </div>
        <?php
        $waiting = array_filter($pesanan_aktif_list,fn($p)=>$p['status_pesanan']==='MENUNGGU_KONFIRMASI');
        if(count($waiting)>0): ?>
        <div class="sc">
          <div class="sc-head"><h3><i class="bi bi-bell"></i> Perlu Konfirmasi <span style="background:var(--orange-l);color:var(--orange);font-size:12px;padding:2px 10px;border-radius:20px;font-weight:700;margin-left:4px"><?php echo count($waiting); ?></span></h3></div>
          <?php foreach($waiting as $p): ?>
          <div class="order-card waiting">
            <div class="order-header">
              <div><div class="order-cname"><?php echo htmlspecialchars($p['customer_nama']); ?></div></div>
              <div class="order-id" onclick="openDetailPesanan(<?php echo $p['id']; ?>)">Order ID<div class="oid"><?php echo htmlspecialchars($p['kode_pesanan']); ?></div><div style="font-size:11px;margin-top:2px"><?php echo date('H:i, d M Y',strtotime($p['created_at'])); ?></div></div>
            </div>
            <div class="order-detail-grid">
              <div class="odg-item"><div class="odg-label">Total</div><div class="odg-val price">Rp <?php echo number_format((int)$p['subtotal'],0,',','.'); ?></div></div>
            </div>
            <div class="order-photo-hint" onclick="openDetailPesanan(<?php echo $p['id']; ?>)">
              <i class="bi bi-camera"></i>
              <?php echo count($foto_by_pesanan[$p['id']] ?? []); ?> foto cucian &middot; Lihat detail
            </div>
            <div class="order-actions">
              <form method="POST" style="margin:0"><input type="hidden" name="aksi" value="update_pesanan"><input type="hidden" name="pesanan_id" value="<?php echo $p['id']; ?>"><input type="hidden" name="status_baru" value="DIKONFIRMASI"><button type="submit" class="btn btn-success"><i class="bi bi-check-lg"></i> Konfirmasi</button></form>
              <form method="POST" style="margin:0" onsubmit="return confirm('Tolak pesanan ini?')"><input type="hidden" name="aksi" value="update_pesanan"><input type="hidden" name="pesanan_id" value="<?php echo $p['id']; ?>"><input type="hidden" name="status_baru" value="DIBATALKAN"><button type="submit" class="btn btn-outline" style="color:var(--red)"><i class="bi bi-x-lg"></i> Tolak</button></form>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if(empty($pesanan_aktif_list)): ?>
        <div class="sc"><div class="empty"><i class="bi bi-inbox"></i><p>Tidak ada pesanan aktif.</p></div></div>
        <?php endif; ?>
        <?php endif; ?>
      </div>

      <!-- ══════════════════════ PESANAN MASUK ══════════════════════ -->
      <div id="page-pesanan" class="page-section <?php echo $active_page==='pesanan'?'active':''; ?>">
        <div class="page-header"><h2>Pesanan Masuk</h2><p>Semua pesanan yang sedang berjalan.</p></div>
        <?php if(!$toko||empty($pesanan_aktif_list)): ?>
        <div class="sc"><div class="empty"><i class="bi bi-inbox"></i><p>Tidak ada pesanan aktif.</p></div></div>
        <?php else: foreach($pesanan_aktif_list as $p): $iw=$p['status_pesanan']==='MENUNGGU_KONFIRMASI'; ?>
        <div class="order-card <?php echo $iw?'waiting':'proses'; ?>">
          <div class="order-header">
            <div><div class="order-cname"><?php echo htmlspecialchars($p['customer_nama']); ?> <span class="status-pill <?php echo $iw?'sp-waiting':'sp-process'; ?>" style="margin-left:6px"><?php echo $status_label[$p['status_pesanan']]??$p['status_pesanan']; ?></span></div></div>
            <div class="order-id" onclick="openDetailPesanan(<?php echo $p['id']; ?>)"><div class="oid"><?php echo htmlspecialchars($p['kode_pesanan']); ?></div><div style="font-size:11px;margin-top:2px"><?php echo date('H:i, d M Y',strtotime($p['created_at'])); ?></div></div>
          </div>
          <div class="order-detail-grid">
            <div class="odg-item"><div class="odg-label">Total</div><div class="odg-val price">Rp <?php echo number_format((int)$p['subtotal'],0,',','.'); ?></div></div>
            <?php if(!empty($p['catatan_customer'])): ?><div class="odg-item" style="grid-column:1/-1"><div class="odg-label">Catatan</div><div class="odg-val"><?php echo htmlspecialchars($p['catatan_customer']); ?></div></div><?php endif; ?>
          </div>
          <div class="order-photo-hint" onclick="openDetailPesanan(<?php echo $p['id']; ?>)">
            <i class="bi bi-camera"></i>
            <?php echo count($foto_by_pesanan[$p['id']] ?? []); ?> foto cucian &middot; Lihat detail
          </div>
          <div class="order-actions">
            <?php if(isset($next_status[$p['status_pesanan']])): $ns=$next_status[$p['status_pesanan']]; ?>
            <form method="POST" style="margin:0"><input type="hidden" name="aksi" value="update_pesanan"><input type="hidden" name="pesanan_id" value="<?php echo $p['id']; ?>"><input type="hidden" name="status_baru" value="<?php echo $ns['value']; ?>"><button type="submit" class="btn btn-primary"><i class="bi bi-arrow-right-circle"></i> <?php echo $ns['label']; ?></button></form>
            <?php endif; ?>
            <form method="POST" style="margin:0" onsubmit="return confirm('Batalkan pesanan ini?')"><input type="hidden" name="aksi" value="update_pesanan"><input type="hidden" name="pesanan_id" value="<?php echo $p['id']; ?>"><input type="hidden" name="status_baru" value="DIBATALKAN"><button type="submit" class="btn btn-outline" style="color:var(--red)"><i class="bi bi-x-circle"></i> Batalkan</button></form>
          </div>
        </div>
        <?php endforeach; endif; ?>
      </div>

      <!-- ══════════════════════ RIWAYAT ══════════════════════ -->
      <div id="page-riwayat" class="page-section <?php echo $active_page==='riwayat'?'active':''; ?>">
        <div class="page-header"><h2>Riwayat Pesanan</h2><p>Semua pesanan yang pernah masuk.</p></div>
        <div class="filter-bar">
          <button class="filter-pill active" onclick="filterRiwayat('all',this)">Semua</button>
          <button class="filter-pill" onclick="filterRiwayat('MENUNGGU_KONFIRMASI',this)">Menunggu</button>
          <button class="filter-pill" onclick="filterRiwayat('DIPROSES',this)">Proses</button>
          <button class="filter-pill" onclick="filterRiwayat('SELESAI',this)">Selesai</button>
          <button class="filter-pill" onclick="filterRiwayat('DIBATALKAN',this)">Dibatalkan</button>
        </div>
        <div id="riwayatList">
          <?php if(!$toko||empty($pesanan_semua)): ?>
          <div class="sc"><div class="empty"><i class="bi bi-clock-history"></i><p>Belum ada riwayat.</p></div></div>
          <?php else: foreach($pesanan_semua as $p):
            $id=$p['status_pesanan']==='SELESAI'; $ic=$p['status_pesanan']==='DIBATALKAN';
            $cc=$id?'done':($ic?'':'proses'); $pill=$id?'sp-done':($ic?'sp-cancel':'sp-process');
          ?>
          <div class="order-card <?php echo $cc; ?>" data-status="<?php echo $p['status_pesanan']; ?>">
            <div class="order-header">
              <div><div class="order-cname"><?php echo htmlspecialchars($p['customer_nama']); ?> <span class="status-pill <?php echo $pill; ?>" style="margin-left:6px"><?php echo $status_label[$p['status_pesanan']]??$p['status_pesanan']; ?></span></div></div>
              <div class="order-id" onclick="openDetailPesanan(<?php echo $p['id']; ?>)"><div class="oid"><?php echo htmlspecialchars($p['kode_pesanan']); ?></div><div style="font-size:11px;margin-top:2px"><?php echo date('d M Y H:i',strtotime($p['created_at'])); ?></div></div>
            </div>
            <div class="order-detail-grid">
              <div class="odg-item"><div class="odg-label">Total</div><div class="odg-val price">Rp <?php echo number_format((int)$p['subtotal'],0,',','.'); ?></div></div>
            </div>
            <div class="order-photo-hint" onclick="openDetailPesanan(<?php echo $p['id']; ?>)">
              <i class="bi bi-camera"></i>
              <?php echo count($foto_by_pesanan[$p['id']] ?? []); ?> foto cucian &middot; Lihat detail
            </div>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>

      <!-- ══════════════════════ INFO TOKO ══════════════════════ -->
      <div id="page-toko" class="page-section <?php echo $active_page==='toko'?'active':''; ?>">
        <div class="page-header"><h2><?php echo $toko?'Edit Toko':'Daftarkan Toko'; ?></h2><p>Perubahan langsung tampil real-time di halaman customer.</p></div>
        <div class="sc">
          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="aksi" value="simpan_toko">
            <?php if($toko): ?><input type="hidden" name="toko_id" value="<?php echo $toko['id']; ?>"><input type="hidden" name="foto_lama" value="<?php echo htmlspecialchars($toko['foto']??''); ?>"><?php endif; ?>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
              <div style="grid-column:1/-1"><label class="form-label">Nama Toko <span class="req">*</span></label><input type="text" name="nama" class="form-control" required value="<?php echo htmlspecialchars($toko['nama']??''); ?>"></div>
              <div style="grid-column:1/-1"><label class="form-label">Alamat <span class="req">*</span></label><textarea name="alamat" class="form-control" required><?php echo htmlspecialchars($toko['alamat']??''); ?></textarea></div>
              <div><label class="form-label">Telepon/WA</label><input type="text" name="telepon" class="form-control" value="<?php echo htmlspecialchars($toko['telepon']??''); ?>"></div>
              <div><label class="form-label">Jam Buka</label><input type="text" name="jam_buka" class="form-control" value="<?php echo htmlspecialchars($toko['jam_buka']??''); ?>" placeholder="07.00–21.00"></div>
              <div><label class="form-label">Status</label><select name="status" class="form-select"><option value="BUKA" <?php echo (!$toko||$toko['status']==='BUKA')?'selected':''; ?>>BUKA</option><option value="TUTUP" <?php echo ($toko&&$toko['status']==='TUTUP')?'selected':''; ?>>TUTUP</option></select></div>
              <div><label class="form-label">Estimasi Min</label><input type="text" name="estimasi_min" class="form-control" value="<?php echo htmlspecialchars($toko['estimasi_min']??''); ?>" placeholder="12h"></div>
              <div><label class="form-label">Estimasi Max</label><input type="text" name="estimasi_max" class="form-control" value="<?php echo htmlspecialchars($toko['estimasi_max']??''); ?>" placeholder="24h"></div>
              <div style="grid-column:1/-1">
                <label class="form-label">Foto Toko</label>
                <?php if(!empty($toko['foto'])): ?><div><img src="../<?php echo htmlspecialchars($toko['foto']); ?>" class="foto-preview" onerror="this.style.display='none'"><small style="color:var(--gray-5);font-size:12px">Upload baru untuk mengganti.</small></div><?php endif; ?>
                <input type="file" name="foto" class="form-control" accept="image/jpeg,image/png,image/webp" style="margin-top:8px">
              </div>
            </div>
            <button type="submit" class="btn btn-primary" style="margin-top:20px"><i class="bi bi-save"></i> <?php echo $toko?'Perbarui Toko':'Daftarkan Toko'; ?></button>
          </form>
        </div>
      </div>

      <!-- ══════════════════════ KELOLA LAYANAN ══════════════════════ -->
      <div id="page-layanan" class="page-section <?php echo $active_page==='layanan'?'active':''; ?>">
        <div class="page-header">
          <h2>Kelola Layanan</h2>
          <p>Atur kategori &amp; layanan yang tampil di halaman pemesanan customer.</p>
        </div>

        <?php if(!$toko): ?>
        <div class="sc"><div class="not-registered"><i class="bi bi-shop-window"></i><h3>Toko belum terdaftar</h3><p>Daftarkan toko terlebih dahulu.</p><button class="btn btn-primary" onclick="showPage('toko',null)"><i class="bi bi-plus-circle"></i> Daftarkan Toko</button></div></div>
        <?php else: ?>

        <div class="integration-info">
          <i class="bi bi-link-45deg"></i>
          <span>Semua perubahan di sini <strong>langsung tampil real-time</strong> di halaman pesan customer. Preview di kanan menunjukkan tampilan yang sama persis dengan yang dilihat customer.</span>
        </div>

        <div class="lay-editor-wrap">

          <!-- KOLOM KIRI: EDITOR -->
          <div>

            <!-- TABS KATEGORI -->
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;flex-wrap:wrap;gap:8px">
              <div style="font-size:14px;font-weight:800;color:var(--ink);">
                <i class="bi bi-tags" style="color:var(--blue)"></i> Kategori Layanan
              </div>
              <button class="btn btn-sm btn-primary" onclick="openModalKat()">
                <i class="bi bi-plus-circle"></i> Tambah Kategori
              </button>
            </div>

            <div class="help-tip">
              <i class="bi bi-info-circle"></i>
              <span>Nama kategori menentukan tampilan di customer: <strong>"Cuci Lipat"</strong> → paket baju/celana dengan pilihan penanganan. <strong>"Cuci Setrika"</strong> → sama tapi setrika. Selain itu → item individual bebas.</span>
            </div>

            <?php if(empty($kategori_list)): ?>
            <div class="sc">
              <div class="empty">
                <i class="bi bi-folder-plus"></i>
                <p>Belum ada kategori. Mulai dengan <strong>Tambah Kategori</strong> di atas.</p>
              </div>
            </div>
            <?php endif; ?>

            <?php foreach($kategori_list as $kat):
              $tipe       = tipeKategori($kat['nama']);
              $kat_icon   = !empty($kat['icon']) ? $kat['icon'] : iconKategoriDefault($kat['nama']);
              $items_kat  = $layanan_by_kat[$kat['id']] ?? [];
              $tipe_badge = match($tipe){ 'cuci_lipat'=>['cls'=>'tipe-lipat','lbl'=>'🧺 Cuci Lipat'], 'cuci_setrika'=>['cls'=>'tipe-setrika','lbl'=>'👔 Cuci Setrika'], default=>['cls'=>'tipe-lainnya','lbl'=>'📦 Lainnya'] };
            ?>
            <div class="sc" style="padding:0;overflow:hidden;margin-bottom:16px">

              <!-- Kategori header -->
              <div class="kat-editor-head" style="border-radius:16px 16px 0 0;margin-bottom:0;border-bottom:1.5px solid var(--gray-2);">
                <div class="kat-editor-icon-big"><?php echo $kat_icon; ?></div>
                <div class="kat-editor-info">
                  <div class="kat-editor-name">
                    <?php echo htmlspecialchars($kat['nama']); ?>
                    <span class="tipe-badge <?php echo $tipe_badge['cls']; ?>"><?php echo $tipe_badge['lbl']; ?></span>
                  </div>
                  <div class="kat-editor-meta">
                    <?php echo !empty($kat['deskripsi']) ? htmlspecialchars($kat['deskripsi']) : '<em style="opacity:.6">Tidak ada deskripsi</em>'; ?>
                    &nbsp;·&nbsp; Urutan: <?php echo (int)$kat['urutan']; ?>
                  </div>
                </div>
                <div class="kat-editor-actions">
                  <button class="btn btn-sm btn-outline" title="Edit kategori"
                    onclick="openModalEditKat(<?php echo $kat['id']; ?>,'<?php echo addslashes($kat['nama']); ?>','<?php echo addslashes($kat['deskripsi']??''); ?>','<?php echo addslashes($kat_icon); ?>',<?php echo (int)$kat['urutan']; ?>)">
                    <i class="bi bi-pencil"></i>
                  </button>
                  <form method="POST" style="margin:0" onsubmit="return confirm('Hapus kategori ini beserta semua layanannya?')">
                    <input type="hidden" name="aksi" value="hapus_kategori">
                    <input type="hidden" name="kat_id" value="<?php echo $kat['id']; ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                  </form>
                </div>
              </div>

              <!-- Layanan dalam kategori -->
              <div style="padding:14px 20px">
                <?php if($tipe==='cuci_lipat'||$tipe==='cuci_setrika'): ?>
                <div class="help-tip" style="margin-bottom:12px">
                  <i class="bi bi-lightbulb"></i>
                  <span>Kategori ini otomatis memunculkan pilihan <strong>Baju</strong> &amp; <strong>Celana</strong> di customer. Tambahkan 1 layanan sebagai <strong>harga dasar per pcs</strong>.</span>
                </div>
                <?php endif; ?>

                <?php if(empty($items_kat)): ?>
                <div style="text-align:center;padding:20px;color:var(--gray-4);font-size:13px">
                  <i class="bi bi-box" style="font-size:28px;display:block;margin-bottom:8px"></i>
                  Belum ada layanan dalam kategori ini.
                </div>
                <?php else: ?>
                <?php foreach($items_kat as $lay):
                  $fb   = iconLayananDefault($lay['nama']);
                  $icon = !empty($lay['icon'])       ? $lay['icon']       : $fb['icon'];
                  $bg   = !empty($lay['warna_icon']) ? $lay['warna_icon'] : $fb['bg'];
                ?>
                <div class="lay-row <?php echo !$lay['aktif']?'lay-inactive':''; ?>">
                  <div class="lay-row-icon" style="background:<?php echo htmlspecialchars($bg); ?>"><?php echo $icon; ?></div>
                  <div class="lay-row-info">
                    <div class="lay-row-name">
                      <?php echo htmlspecialchars($lay['nama']); ?>
                      <?php if(!$lay['aktif']): ?><span class="badge-nonaktif">Nonaktif</span><?php endif; ?>
                      <?php if($lay['perlu_penanganan']): ?><span class="tipe-badge badge-blue" style="background:var(--blue-l);color:var(--blue-d)">⚡ Pilih Penanganan</span><?php endif; ?>
                    </div>
                    <div class="lay-row-meta">
                      <?php echo !empty($lay['deskripsi'])?htmlspecialchars($lay['deskripsi']).'&nbsp;·&nbsp;':''; ?>
                      Per <?php echo htmlspecialchars($lay['satuan']??'pcs'); ?>
                      <?php if(!empty($lay['estimasi'])): ?>&nbsp;·&nbsp; <i class="bi bi-clock"></i> <?php echo htmlspecialchars($lay['estimasi']); ?><?php endif; ?>
                    </div>
                  </div>
                  <div class="lay-row-price">Rp <?php echo number_format((int)$lay['harga'],0,',','.'); ?></div>
                  <div class="lay-row-actions">
                    <button class="btn btn-sm btn-outline" title="Edit"
                      onclick="openModalEditLay(<?php echo $lay['id']; ?>,<?php echo $kat['id']; ?>,'<?php echo addslashes($lay['nama']); ?>','<?php echo addslashes($lay['deskripsi']??''); ?>',<?php echo (int)$lay['harga']; ?>,'<?php echo addslashes($lay['satuan']??'pcs'); ?>','<?php echo addslashes($icon); ?>','<?php echo addslashes($bg); ?>',<?php echo (int)$lay['perlu_penanganan']; ?>,'<?php echo addslashes($lay['estimasi']??''); ?>')">
                      <i class="bi bi-pencil"></i>
                    </button>
                    <form method="POST" style="margin:0">
                      <input type="hidden" name="aksi" value="toggle_layanan">
                      <input type="hidden" name="layanan_id" value="<?php echo $lay['id']; ?>">
                      <input type="hidden" name="aktif_baru" value="<?php echo $lay['aktif']?0:1; ?>">
                      <button type="submit" class="btn btn-sm btn-outline" title="<?php echo $lay['aktif']?'Nonaktifkan':'Aktifkan'; ?>" style="color:<?php echo $lay['aktif']?'var(--orange)':'var(--green)'; ?>">
                        <i class="bi bi-<?php echo $lay['aktif']?'eye-slash':'eye'; ?>"></i>
                      </button>
                    </form>
                    <form method="POST" style="margin:0" onsubmit="return confirm('Hapus layanan ini?')">
                      <input type="hidden" name="aksi" value="hapus_layanan">
                      <input type="hidden" name="layanan_id" value="<?php echo $lay['id']; ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                    </form>
                  </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>

                <div style="margin-top:12px">
                  <button class="btn btn-sm btn-outline btn-full" style="color:var(--blue);border-color:var(--blue)"
                    onclick="openModalAddLay(<?php echo $kat['id']; ?>,'<?php echo addslashes($kat['nama']); ?>','<?php echo $tipe; ?>')">
                    <i class="bi bi-plus-circle"></i> Tambah Layanan ke "<?php echo htmlspecialchars($kat['nama']); ?>"
                  </button>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          </div><!-- /kolom kiri -->

          <!-- KOLOM KANAN: PREVIEW CUSTOMER -->
          <div>
            <div class="preview-shell">
              <div class="preview-label">
                <i class="bi bi-eye"></i> Preview Tampilan Customer
              </div>
              <div class="preview-scroll" id="customerPreview">
                <?php if(empty($kategori_list)): ?>
                <div style="padding:32px 16px;text-align:center;color:var(--gray-4);font-size:12px">
                  <div style="font-size:36px;margin-bottom:8px">🧺</div>
                  Belum ada kategori &amp; layanan
                </div>
                <?php endif; ?>

                <?php foreach($kategori_list as $kat):
                  $tipe      = tipeKategori($kat['nama']);
                  $kat_icon  = !empty($kat['icon']) ? $kat['icon'] : iconKategoriDefault($kat['nama']);
                  $items_kat = $layanan_by_kat[$kat['id']] ?? [];
                  if(empty($items_kat)) continue;
                  $base_item = $items_kat[0];
                ?>
                <div class="pv-kat-section">
                  <div class="pv-kat-head">
                    <div>
                      <div class="pv-kat-title"><?php echo $kat_icon; ?> <?php echo htmlspecialchars($kat['nama']); ?></div>
                      <?php if(!empty($kat['deskripsi'])): ?><div class="pv-kat-desc"><?php echo htmlspecialchars($kat['deskripsi']); ?></div><?php endif; ?>
                    </div>
                  </div>

                  <?php if($tipe==='cuci_lipat'||$tipe==='cuci_setrika'):
                    $chip_cls = $tipe==='cuci_lipat' ? 'chip-lipat' : 'chip-setrika';
                    $chip_ico = $tipe==='cuci_lipat' ? '🧺' : '👔';
                    $hf       = number_format((int)$base_item['harga'],0,',','.');
                    $sat      = $base_item['satuan']??'pcs';
                  ?>
                  <div class="pv-paket-info">
                    <span class="pv-paket-chip <?php echo $chip_cls; ?>"><?php echo $chip_ico; ?> Rp <?php echo $hf; ?> / <?php echo htmlspecialchars($sat); ?></span>
                    <span class="pv-paket-hint">Pilih penanganan setelah klik +</span>
                  </div>
                  <div class="pv-item-list">
                    <?php foreach($JENIS_PAKAIAN as $jk=>$jv): ?>
                    <div class="pv-item">
                      <div class="pv-icon" style="background:<?php echo $jv['bg']; ?>"><?php echo $jv['icon']; ?></div>
                      <div class="pv-info">
                        <div class="pv-name"><?php echo $jv['label']; ?></div>
                        <div class="pv-price">Rp <?php echo $hf; ?> / <?php echo htmlspecialchars($sat); ?></div>
                        <span class="pv-badge badge-blue">⚡ Pilih penanganan</span>
                      </div>
                      <div class="pv-add-btn">+</div>
                    </div>
                    <?php endforeach; ?>
                  </div>

                  <?php else: ?>
                  <div class="pv-item-list">
                    <?php foreach($items_kat as $item):
                      if(!$item['aktif']) continue;
                      $fb   = iconLayananDefault($item['nama']);
                      $icon = !empty($item['icon'])       ? $item['icon']       : $fb['icon'];
                      $bg   = !empty($item['warna_icon']) ? $item['warna_icon'] : $fb['bg'];
                      $hf   = number_format((int)$item['harga'],0,',','.');
                    ?>
                    <div class="pv-item">
                      <div class="pv-icon" style="background:<?php echo htmlspecialchars($bg); ?>"><?php echo $icon; ?></div>
                      <div class="pv-info">
                        <div class="pv-name"><?php echo htmlspecialchars($item['nama']); ?></div>
                        <?php if(!empty($item['deskripsi'])): ?><div class="pv-desc"><?php echo htmlspecialchars($item['deskripsi']); ?></div><?php endif; ?>
                        <div class="pv-price">Rp <?php echo $hf; ?> / <?php echo htmlspecialchars($item['satuan']??'pcs'); ?></div>
                        <?php if($item['perlu_penanganan']): ?>
                        <span class="pv-badge badge-blue">⚡ Pilih penanganan</span>
                        <?php else: ?>
                        <span class="pv-badge badge-orange">⚠️ Penanganan otomatis</span>
                        <?php endif; ?>
                      </div>
                      <div class="pv-add-btn">+</div>
                    </div>
                    <?php endforeach; ?>
                  </div>
                  <?php endif; ?>
                </div>
                <?php endforeach; ?>
              </div>
            </div>
          </div><!-- /kolom kanan -->

        </div><!-- /lay-editor-wrap -->
        <?php endif; ?>
      </div><!-- /page-layanan -->

    </div><!-- /content-wrap -->
  </main>
</div>

<!-- BOTTOM NAV -->
<nav class="bottom-nav">
  <button class="nav-item <?php echo $active_page==='dashboard'?'active':''; ?>" onclick="showPage('dashboard',this)"><i class="bi bi-speedometer2"></i>Dashboard</button>
  <button class="nav-item <?php echo $active_page==='pesanan'?'active':''; ?>" onclick="showPage('pesanan',this)"><i class="bi bi-basket"></i>Pesanan</button>
  <button class="nav-item <?php echo $active_page==='toko'?'active':''; ?>" onclick="showPage('toko',this)"><i class="bi bi-shop"></i>Toko</button>
  <button class="nav-item <?php echo $active_page==='layanan'?'active':''; ?>" onclick="showPage('layanan',this)"><i class="bi bi-list-check"></i>Layanan</button>
</nav>

<!-- ════════ MODAL: TAMBAH KATEGORI ════════ -->
<div class="modal-ov" id="modal-kat" onclick="if(event.target.id==='modal-kat')closeModal('modal-kat')">
<div class="modal-box">
  <h4><i class="bi bi-folder-plus"></i> Tambah Kategori Baru</h4>
  <form method="POST">
    <input type="hidden" name="aksi" value="tambah_kategori">
    <input type="hidden" name="toko_id" value="<?php echo $toko['id']??0; ?>">

    <div style="display:grid;gap:14px">
      <div>
        <label class="form-label">Nama Kategori <span class="req">*</span></label>
        <input type="text" name="nama_kat" class="form-control" required
          placeholder="cth: Paket Cuci Lipat / Paket Cuci Setrika / Paket Lainnya">
        <small style="color:var(--gray-5);font-size:11.5px;margin-top:4px;display:block">
          💡 Gunakan kata <strong>"Lipat"</strong> → paket baju/celana cuci lipat &nbsp;|&nbsp;
          <strong>"Setrika"</strong> → cuci setrika &nbsp;|&nbsp; selain itu → item bebas
        </small>
      </div>
      <div>
        <label class="form-label">Deskripsi (Opsional)</label>
        <input type="text" name="desk_kat" class="form-control" placeholder="cth: Cuci, kering, lipat rapi – per pcs">
      </div>
      <div>
        <label class="form-label">Icon Kategori</label>
        <input type="text" name="icon_kat" id="ikAddVal" class="form-control" placeholder="Pilih ikon di bawah atau ketik emoji" style="margin-bottom:8px">
        <div class="icon-picker" id="ikAddPicker">
          <?php foreach($ICON_OPTIONS as $ico): ?>
          <div class="icon-opt" onclick="pickIconKat('<?php echo $ico; ?>','ikAddVal','ikAddPicker')"><?php echo $ico; ?></div>
          <?php endforeach; ?>
        </div>
      </div>
      <div>
        <label class="form-label">Urutan Tampil</label>
        <input type="number" name="urutan_kat" class="form-control" value="0" min="0" max="99">
      </div>
    </div>

    <div class="modal-actions">
      <button type="button" class="btn btn-outline" onclick="closeModal('modal-kat')">Batal</button>
      <button type="submit" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Tambah Kategori</button>
    </div>
  </form>
</div>
</div>

<!-- ════════ MODAL: EDIT KATEGORI ════════ -->
<div class="modal-ov" id="modal-edit-kat" onclick="if(event.target.id==='modal-edit-kat')closeModal('modal-edit-kat')">
<div class="modal-box">
  <h4><i class="bi bi-pencil-square"></i> Edit Kategori</h4>
  <form method="POST">
    <input type="hidden" name="aksi" value="edit_kategori">
    <input type="hidden" name="kat_id" id="editKatId">

    <div style="display:grid;gap:14px">
      <div>
        <label class="form-label">Nama Kategori <span class="req">*</span></label>
        <input type="text" name="nama_kat" id="editKatNama" class="form-control" required>
        <small style="color:var(--gray-5);font-size:11.5px;margin-top:4px;display:block">
          💡 <strong>"Lipat"</strong> → paket cuci lipat &nbsp;|&nbsp; <strong>"Setrika"</strong> → cuci setrika &nbsp;|&nbsp; lainnya → item bebas
        </small>
      </div>
      <div>
        <label class="form-label">Deskripsi</label>
        <input type="text" name="desk_kat" id="editKatDesk" class="form-control">
      </div>
      <div>
        <label class="form-label">Icon</label>
        <input type="text" name="icon_kat" id="editKatIconVal" class="form-control" style="margin-bottom:8px">
        <div class="icon-picker" id="editKatIconPicker">
          <?php foreach($ICON_OPTIONS as $ico): ?>
          <div class="icon-opt" onclick="pickIconKat('<?php echo $ico; ?>','editKatIconVal','editKatIconPicker')"><?php echo $ico; ?></div>
          <?php endforeach; ?>
        </div>
      </div>
      <div>
        <label class="form-label">Urutan</label>
        <input type="number" name="urutan_kat" id="editKatUrutan" class="form-control" min="0" max="99">
      </div>
    </div>

    <div class="modal-actions">
      <button type="button" class="btn btn-outline" onclick="closeModal('modal-edit-kat')">Batal</button>
      <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan Perubahan</button>
    </div>
  </form>
</div>
</div>

<!-- ════════ MODAL: TAMBAH LAYANAN ════════ -->
<div class="modal-ov" id="modal-lay" onclick="if(event.target.id==='modal-lay')closeModal('modal-lay')">
<div class="modal-box">
  <h4><i class="bi bi-plus-circle"></i> Tambah Layanan</h4>
  <div id="layKatHint" style="background:var(--blue-l);border-radius:10px;padding:10px 14px;font-size:12px;color:#1e40af;font-weight:600;margin-bottom:16px;display:flex;gap:8px">
    <i class="bi bi-info-circle" style="flex-shrink:0"></i>
    <span id="layKatHintText">—</span>
  </div>
  <form method="POST">
    <input type="hidden" name="aksi" value="tambah_layanan">
    <input type="hidden" name="toko_id" value="<?php echo $toko['id']??0; ?>">
    <input type="hidden" name="kategori_id" id="layKatId">

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
      <div>
        <label class="form-label">Nama Layanan <span class="req">*</span></label>
        <input type="text" name="nama" class="form-control" required placeholder="cth: Cuci Kering Lipat">
      </div>
      <div>
        <label class="form-label">Harga <span class="req">*</span></label>
        <div class="input-group"><span class="prefix">Rp</span><input type="number" name="harga" class="form-control" required min="0" placeholder="5000"></div>
      </div>
      <div>
        <label class="form-label">Satuan</label>
        <select name="satuan" class="form-select">
          <option value="pcs">Per Pcs</option>
          <option value="kg">Per Kg</option>
          <option value="item">Per Item</option>
          <option value="pasang">Per Pasang</option>
        </select>
      </div>
      <div>
        <label class="form-label">Estimasi Pengerjaan</label>
        <input type="text" name="estimasi" class="form-control" placeholder="cth: 24 Jam">
      </div>
      <div style="grid-column:1/-1">
        <label class="form-label">Deskripsi Singkat</label>
        <input type="text" name="deskripsi" class="form-control" placeholder="cth: Termasuk deterjen, wangi pilihan">
      </div>

      <!-- Icon & Warna -->
      <div style="grid-column:1/-1">
        <label class="form-label">Icon Layanan</label>
        <input type="text" name="icon" id="layIconVal" class="form-control" placeholder="Kosongkan = otomatis sesuai nama" style="margin-bottom:8px">
        <div class="icon-picker" id="layIconPicker">
          <?php foreach($ICON_OPTIONS as $ico): ?>
          <div class="icon-opt" onclick="pickIconLay('<?php echo $ico; ?>','layIconVal','layIconPicker')"><?php echo $ico; ?></div>
          <?php endforeach; ?>
        </div>
      </div>

      <div style="grid-column:1/-1">
        <label class="form-label">Warna Background Icon</label>
        <div class="color-picker" id="layColorPicker">
          <?php foreach($WARNA_OPTIONS as $hex=>$lbl): ?>
          <div class="color-opt" style="background:<?php echo $hex; ?>" title="<?php echo $lbl; ?>"
            onclick="pickColorLay('<?php echo $hex; ?>','layColorVal','layColorPicker')"></div>
          <?php endforeach; ?>
        </div>
        <input type="hidden" name="warna_icon" id="layColorVal">
        <small style="font-size:11px;color:var(--gray-5);margin-top:4px;display:block">Kosongkan = otomatis sesuai nama layanan</small>
      </div>

      <div style="grid-column:1/-1">
        <label class="form-label" style="display:flex;align-items:center;gap:8px;margin-bottom:8px">
          Butuh Pilih Penanganan
          <span style="font-size:11px;color:var(--gray-5);font-weight:500">(Aktifkan jika customer perlu memilih jenis penanganan cucian)</span>
        </label>
        <label class="switch">
          <input type="checkbox" name="perlu_penanganan" value="1" id="layPenanganan">
          <span class="slider"></span>
        </label>
      </div>
    </div>

    <div class="modal-actions">
      <button type="button" class="btn btn-outline" onclick="closeModal('modal-lay')">Batal</button>
      <button type="submit" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Tambah Layanan</button>
    </div>
  </form>
</div>
</div>

<!-- ════════ MODAL: EDIT LAYANAN ════════ -->
<div class="modal-ov" id="modal-edit-lay" onclick="if(event.target.id==='modal-edit-lay')closeModal('modal-edit-lay')">
<div class="modal-box">
  <h4><i class="bi bi-pencil-square"></i> Edit Layanan</h4>
  <form method="POST">
    <input type="hidden" name="aksi" value="edit_layanan">
    <input type="hidden" name="layanan_id" id="editLayId">
    <input type="hidden" name="kategori_id" id="editLayKatId">

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
      <div>
        <label class="form-label">Nama Layanan <span class="req">*</span></label>
        <input type="text" name="nama" id="editLayNama" class="form-control" required>
      </div>
      <div>
        <label class="form-label">Harga <span class="req">*</span></label>
        <div class="input-group"><span class="prefix">Rp</span><input type="number" name="harga" id="editLayHarga" class="form-control" required min="0"></div>
      </div>
      <div>
        <label class="form-label">Satuan</label>
        <select name="satuan" id="editLaySatuan" class="form-select">
          <option value="pcs">Per Pcs</option>
          <option value="kg">Per Kg</option>
          <option value="item">Per Item</option>
          <option value="pasang">Per Pasang</option>
        </select>
      </div>
      <div>
        <label class="form-label">Estimasi</label>
        <input type="text" name="estimasi" id="editLayEstimasi" class="form-control">
      </div>
      <div style="grid-column:1/-1">
        <label class="form-label">Deskripsi</label>
        <input type="text" name="deskripsi" id="editLayDesk" class="form-control">
      </div>

      <div style="grid-column:1/-1">
        <label class="form-label">Icon Layanan</label>
        <input type="text" name="icon" id="editLayIconVal" class="form-control" style="margin-bottom:8px" placeholder="Kosongkan = otomatis">
        <div class="icon-picker" id="editLayIconPicker">
          <?php foreach($ICON_OPTIONS as $ico): ?>
          <div class="icon-opt" onclick="pickIconLay('<?php echo $ico; ?>','editLayIconVal','editLayIconPicker')"><?php echo $ico; ?></div>
          <?php endforeach; ?>
        </div>
      </div>

      <div style="grid-column:1/-1">
        <label class="form-label">Warna Background Icon</label>
        <div class="color-picker" id="editLayColorPicker">
          <?php foreach($WARNA_OPTIONS as $hex=>$lbl): ?>
          <div class="color-opt" style="background:<?php echo $hex; ?>" title="<?php echo $lbl; ?>"
            onclick="pickColorLay('<?php echo $hex; ?>','editLayColorVal','editLayColorPicker')"></div>
          <?php endforeach; ?>
        </div>
        <input type="hidden" name="warna_icon" id="editLayColorVal">
      </div>

      <div style="grid-column:1/-1">
        <label class="form-label" style="display:flex;align-items:center;gap:8px;margin-bottom:8px">
          Butuh Pilih Penanganan
        </label>
        <label class="switch">
          <input type="checkbox" name="perlu_penanganan" value="1" id="editLayPenanganan">
          <span class="slider"></span>
        </label>
      </div>
    </div>

    <div class="modal-actions">
      <button type="button" class="btn btn-outline" onclick="closeModal('modal-edit-lay')">Batal</button>
      <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Simpan Perubahan</button>
    </div>
  </form>
</div>
</div>

<!-- ════════ MODAL: DETAIL PESANAN (BARU) ════════ -->
<div class="modal-ov" id="modal-detail-pesanan" onclick="if(event.target.id==='modal-detail-pesanan')closeModal('modal-detail-pesanan')">
<div class="modal-box" style="max-width:600px">
  <h4><i class="bi bi-receipt"></i> Detail Pesanan <span id="dpKodePesanan" style="color:var(--blue);margin-left:4px"></span></h4>

  <div class="dp-section">
    <div class="dp-section-title"><i class="bi bi-person"></i> Customer &amp; Alamat Jemput</div>
    <div class="dp-row"><span class="k">Nama Customer</span><span class="v" id="dpCustomerNama">—</span></div>
    <div class="dp-row"><span class="k">Penerima</span><span class="v" id="dpNamaPenerima">—</span></div>
    <div class="dp-row"><span class="k">No. HP</span><span class="v" id="dpNoHp">—</span></div>
    <div class="dp-row"><span class="k">Alamat</span><span class="v" id="dpAlamat">—</span></div>
    <div class="dp-row"><span class="k">Jadwal Jemput</span><span class="v" id="dpJadwal">—</span></div>
  </div>

  <div class="dp-section">
    <div class="dp-section-title"><i class="bi bi-basket"></i> Item Cucian</div>
    <div id="dpItemList"></div>
  </div>

  <div class="dp-section">
    <div class="dp-section-title"><i class="bi bi-cash-stack"></i> Pembayaran</div>
    <div class="dp-row"><span class="k">Metode</span><span class="v" id="dpMetodeBayar">—</span></div>
    <div class="dp-row"><span class="k">Status Bayar</span><span class="v" id="dpStatusBayar">—</span></div>
    <div class="dp-row"><span class="k">Subtotal</span><span class="v" id="dpSubtotal">—</span></div>
    <div class="dp-row"><span class="k">Ongkir</span><span class="v" id="dpOngkir">—</span></div>
    <div class="dp-row"><span class="k">Total</span><span class="v" id="dpTotal">—</span></div>
  </div>

  <div class="dp-section" id="dpCatatanWrap" style="display:none">
    <div class="dp-section-title"><i class="bi bi-pencil-square"></i> Catatan Customer</div>
    <div style="font-size:13px;background:var(--gray-0);border-radius:10px;padding:10px 14px" id="dpCatatan"></div>
  </div>

  <div class="dp-section">
    <div class="dp-section-title"><i class="bi bi-camera"></i> Foto Cucian (bukti kondisi awal)</div>
    <div id="dpPhotoArea"></div>
  </div>

  <div class="modal-actions">
    <button type="button" class="btn btn-outline btn-full" onclick="closeModal('modal-detail-pesanan')">Tutup</button>
  </div>
</div>
</div>

<!-- Lightbox foto -->
<div class="dp-lightbox" id="dpLightbox" onclick="if(event.target.id==='dpLightbox')closeLightbox()">
  <button class="dp-lightbox-close" onclick="closeLightbox()">&times;</button>
  <img id="dpLightboxImg" src="" alt="Foto cucian">
</div>

<script>
/* ── Data pesanan (dipakai modal detail) ── */
const PESANAN_DATA = <?php echo json_encode($pesanan_detail_map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const STATUS_LABEL_MAP = <?php echo json_encode($status_label, JSON_UNESCAPED_UNICODE); ?>;
const PENANGANAN_LABEL = {
  reguler:'Reguler', sensitif:'Bahan Sensitif', aksesoris:'Ada Aksesoris',
  tebal:'Bahan Tebal', levis:'Levis/Denim', auto:'Otomatis'
};
const BAYAR_LABEL = { CASH:'Cash', EWALLET:'E-Wallet', BANK:'Transfer Bank' };
const STATUS_BAYAR_LABEL = { BELUM:'Belum Dibayar', PENDING:'Menunggu Pembayaran', LUNAS:'Lunas', GAGAL:'Gagal' };

function fmtRupiah(n) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(n || 0); }

function openDetailPesanan(id) {
  const p = PESANAN_DATA[id];
  if (!p) { alert('Detail pesanan tidak ditemukan.'); return; }

  document.getElementById('dpKodePesanan').textContent = p.kode_pesanan || ('#' + p.id);
  document.getElementById('dpCustomerNama').textContent = p.customer_nama || '-';
  document.getElementById('dpNamaPenerima').textContent = p.nama_penerima || '-';
  document.getElementById('dpNoHp').textContent = p.alamat_hp || '-';
  document.getElementById('dpAlamat').textContent = [p.alamat_lengkap, p.kecamatan].filter(Boolean).join(', ') || '-';
  document.getElementById('dpJadwal').textContent = (p.tanggal_jemput || '-') + ' · Sesi ' + (p.sesi_jemput || '-');

  document.getElementById('dpMetodeBayar').textContent = BAYAR_LABEL[p.metode_bayar] || p.metode_bayar || '-';
  document.getElementById('dpStatusBayar').textContent = STATUS_BAYAR_LABEL[p.status_bayar] || p.status_bayar || '-';
  document.getElementById('dpSubtotal').textContent = fmtRupiah(p.subtotal);
  document.getElementById('dpOngkir').textContent = fmtRupiah(p.ongkir);
  document.getElementById('dpTotal').textContent = fmtRupiah(p.total);

  const catatanWrap = document.getElementById('dpCatatanWrap');
  if (p.catatan_customer) {
    catatanWrap.style.display = '';
    document.getElementById('dpCatatan').textContent = p.catatan_customer;
  } else {
    catatanWrap.style.display = 'none';
  }

  // Item list
  const itemList = document.getElementById('dpItemList');
  if (!p.items || p.items.length === 0) {
    itemList.innerHTML = '<div style="color:var(--gray-4);font-size:12.5px;padding:8px 0">Tidak ada rincian item.</div>';
  } else {
    itemList.innerHTML = p.items.map(it => {
      const namaTampil = it.jenis_cuci ? (it.jenis_cuci + ' – ' + it.nama_item) : it.nama_item;
      const penLabel = PENANGANAN_LABEL[it.penanganan] || it.penanganan || '-';
      return `
        <div class="dp-item-row">
          <div>
            <div class="dp-item-name">${escapeHtml(namaTampil)} &times;${it.jumlah}</div>
            <div class="dp-item-meta">${escapeHtml(penLabel)}${it.catatan ? ' · ' + escapeHtml(it.catatan) : ''}</div>
          </div>
          <div class="dp-item-price">${fmtRupiah(it.subtotal)}</div>
        </div>`;
    }).join('');
  }

  // Foto
  const photoArea = document.getElementById('dpPhotoArea');
  if (!p.photos || p.photos.length === 0) {
    photoArea.innerHTML = `
      <div class="dp-no-photo">
        <i class="bi bi-camera-video-off"></i>
        Customer tidak mengupload foto untuk pesanan ini.
      </div>`;
  } else {
    photoArea.innerHTML = `
      <div class="dp-photo-grid">
        ${p.photos.map(url => `<img src="${url}" onclick="openLightbox('${url}')" alt="Foto cucian">`).join('')}
      </div>`;
  }

  openModal('modal-detail-pesanan');
}

function openLightbox(url) {
  document.getElementById('dpLightboxImg').src = url;
  document.getElementById('dpLightbox').classList.add('open');
}
function closeLightbox() {
  document.getElementById('dpLightbox').classList.remove('open');
  document.getElementById('dpLightboxImg').src = '';
}

function escapeHtml(str) {
  const d = document.createElement('div');
  d.textContent = str == null ? '' : str;
  return d.innerHTML;
}

/* ── Navigasi halaman ── */
function showPage(name, clickedEl) {
  document.querySelectorAll('.page-section').forEach(el => el.classList.remove('active'));
  document.getElementById('page-' + name).classList.add('active');
  document.querySelectorAll('.sidebar .nav-item').forEach(el => el.classList.remove('active'));
  document.querySelectorAll('.bottom-nav button').forEach(el => el.classList.remove('active'));
  if (clickedEl) clickedEl.classList.add('active');
  window.scrollTo(0, 0);
  // Update URL agar reload tetap di halaman yang sama
  history.replaceState(null,'','?page='+name);
}

function filterRiwayat(status, btn) {
  document.querySelectorAll('.filter-pill').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  document.querySelectorAll('#riwayatList .order-card').forEach(card => {
    const s = card.getAttribute('data-status');
    card.style.display = (status === 'all' || s === status) ? '' : 'none';
  });
}

/* ── Modal helpers ── */
function openModal(id)  { document.getElementById(id).classList.add('open'); document.body.style.overflow='hidden'; }
function closeModal(id) { document.getElementById(id).classList.remove('open'); document.body.style.overflow=''; }

/* ── Tambah Kategori ── */
function openModalKat() { openModal('modal-kat'); }

/* ── Edit Kategori ── */
function openModalEditKat(id, nama, desk, icon, urutan) {
  document.getElementById('editKatId').value     = id;
  document.getElementById('editKatNama').value   = nama;
  document.getElementById('editKatDesk').value   = desk;
  document.getElementById('editKatIconVal').value= icon;
  document.getElementById('editKatUrutan').value = urutan;
  // Highlight icon terpilih
  syncIconHighlight('editKatIconPicker','editKatIconVal');
  openModal('modal-edit-kat');
}

/* ── Tambah Layanan ── */
const KAT_HINTS = {
  cuci_lipat  : 'Kategori ini menampilkan pilihan <b>Baju</b> &amp; <b>Celana</b> di customer. Tambahkan 1 layanan sebagai harga dasar (per pcs).',
  cuci_setrika: 'Kategori ini menampilkan pilihan <b>Baju</b> &amp; <b>Celana</b> di customer (modus setrika). Tambahkan 1 layanan sebagai harga dasar.',
  lainnya     : 'Setiap layanan yang Anda tambahkan tampil sebagai item terpisah di halaman customer.',
};
function openModalAddLay(katId, katNama, tipe) {
  document.getElementById('layKatId').value        = katId;
  document.getElementById('layKatHintText').innerHTML = `<b>${katNama}</b> — ` + (KAT_HINTS[tipe] || KAT_HINTS.lainnya);
  document.getElementById('layIconVal').value      = '';
  document.getElementById('layColorVal').value     = '';
  document.getElementById('layPenanganan').checked = false;
  document.querySelectorAll('#layIconPicker .icon-opt').forEach(e=>e.classList.remove('selected'));
  document.querySelectorAll('#layColorPicker .color-opt').forEach(e=>e.classList.remove('selected'));
  openModal('modal-lay');
}

/* ── Edit Layanan ── */
function openModalEditLay(id, katId, nama, desk, harga, satuan, icon, warna, pen, estimasi) {
  document.getElementById('editLayId').value          = id;
  document.getElementById('editLayKatId').value       = katId;
  document.getElementById('editLayNama').value        = nama;
  document.getElementById('editLayDesk').value        = desk;
  document.getElementById('editLayHarga').value       = harga;
  document.getElementById('editLayEstimasi').value      = estimasi;
  document.getElementById('editLayIconVal').value     = icon;
  document.getElementById('editLayColorVal').value    = warna;
  document.getElementById('editLayPenanganan').checked= pen == 1;
  // Satuan
  const sel = document.getElementById('editLaySatuan');
  for(let o of sel.options) { if(o.value===satuan){ o.selected=true; break; } }
  // Highlight
  syncIconHighlight('editLayIconPicker','editLayIconVal');
  syncColorHighlight('editLayColorPicker','editLayColorVal');
  openModal('modal-edit-lay');
}

/* ── Icon & Color pickers ── */
function pickIconKat(ico, inputId, pickerId) {
  document.getElementById(inputId).value = ico;
  document.querySelectorAll('#'+pickerId+' .icon-opt').forEach(e=>e.classList.remove('selected'));
  event.currentTarget.classList.add('selected');
}
function pickIconLay(ico, inputId, pickerId) {
  document.getElementById(inputId).value = ico;
  document.querySelectorAll('#'+pickerId+' .icon-opt').forEach(e=>e.classList.remove('selected'));
  event.currentTarget.classList.add('selected');
}
function pickColorLay(hex, inputId, pickerId) {
  document.getElementById(inputId).value = hex;
  document.querySelectorAll('#'+pickerId+' .color-opt').forEach(e=>e.classList.remove('selected'));
  event.currentTarget.classList.add('selected');
}
function syncIconHighlight(pickerId, inputId) {
  const val = document.getElementById(inputId).value;
  document.querySelectorAll('#'+pickerId+' .icon-opt').forEach(e=>{
    e.classList.toggle('selected', e.textContent.trim()===val);
  });
}
function syncColorHighlight(pickerId, inputId) {
  const val = document.getElementById(inputId).value;
  document.querySelectorAll('#'+pickerId+' .color-opt').forEach(e=>{
    e.classList.toggle('selected', e.style.background===val || e.getAttribute('onclick')?.includes(val));
  });
}

/* ── Auto-dismiss alert ── */
setTimeout(() => {
  const a = document.getElementById('alertBox');
  if (a) { a.style.opacity='0'; a.style.transition='opacity .5s'; setTimeout(()=>a.remove(),500); }
}, 4000);
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>