<?php
session_start();
$flash_success = $_SESSION['flash_success'] ?? null;
$flash_error   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
include '../config/koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php"); exit;
}
if ($_SESSION['role'] !== 'KURIR') {
    header("Location: ../index.php"); exit;
}

$user_id  = (int)$_SESSION['user_id'];
$username = $_SESSION['nama'] ?? $_SESSION['email'];

/* ── STATUS ONLINE/OFFLINE KURIR ── */
$stmt = $pdo->prepare("SELECT aktif FROM washup_kurir WHERE user_id = ?");
$stmt->execute([$user_id]);
$row_kurir = $stmt->fetch(PDO::FETCH_ASSOC);
$is_online = (int)($row_kurir['aktif'] ?? 0);

$stmt = $pdo->prepare("
    SELECT
        p.id,
        p.kode_pesanan,
        p.status_pesanan,
        p.subtotal,
        p.catatan_customer,
        p.created_at,
        t.nama    AS toko_nama,
        t.alamat  AS toko_alamat,
        t.telepon AS toko_telp,
        u.nama    AS customer_nama,
        u.telepon AS customer_hp,
        a.alamat_lengkap AS alamat_lengkap,
        a.nama_penerima  AS alamat_penerima
    FROM washup_pesanan p
    JOIN laundry_toko   t ON t.id = p.toko_id
    JOIN users          u ON u.id = p.customer_id
    LEFT JOIN washup_alamat a ON a.id = p.alamat_id
    WHERE p.kurir_id = ?
      AND p.status_pesanan NOT IN ('SELESAI','DIBATALKAN')
    ORDER BY p.created_at DESC
");
$stmt->execute([$user_id]);
$orders_aktif = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ── RIWAYAT HARI INI ── */
$stmt2 = $pdo->prepare("
    SELECT
        p.id,
        p.kode_pesanan,
        p.status_pesanan,
        p.subtotal,
        p.updated_at,
        u.nama AS customer_nama,
        t.nama AS toko_nama
    FROM washup_pesanan p
    JOIN users        u ON u.id = p.customer_id
    JOIN laundry_toko t ON t.id = p.toko_id
    WHERE p.kurir_id = ?
      AND p.status_pesanan IN ('SELESAI','DIBATALKAN')
      AND DATE(p.updated_at) = CURDATE()
    ORDER BY p.updated_at DESC
");
$stmt2->execute([$user_id]);
$riwayat = $stmt2->fetchAll(PDO::FETCH_ASSOC);

/* ── STATUS LABEL ── */
$status_label = [
    'MENUNGGU_KONFIRMASI' => 'Menunggu Konfirmasi',
    'MENUNGGU_JEMPUT'     => 'Menunggu Jemput',
    'DIJEMPUT'            => 'Menjemput',
    'TIBA_DI_CUSTOMER'    => 'Tiba di Customer',
    'MENUJU_LAUNDRY'      => 'Menuju Laundry',
    'SELESAI_CUCI'        => 'Selesai Cuci',
    'MENUNGGU_ANTAR'      => 'Menunggu Antar',
    'DIANTAR'             => 'Sedang Diantar',
    'SELESAI'             => 'Selesai',
    'DIBATALKAN'          => 'Dibatalkan',
];

/* ── NEXT ACTION PER STATUS ──
 * Alur kurir:
 *   MENUNGGU_JEMPUT → DIJEMPUT → TIBA_DI_CUSTOMER → MENUJU_LAUNDRY
 *   (laundry proses) → MENUNGGU_ANTAR → DIANTAR → SELESAI
 */
$next_status = [
    'MENUNGGU_JEMPUT'  => ['status'=>'DIJEMPUT',         'label'=>'Mulai Jemput',     'cls'=>'btn-blue'],
    'DIJEMPUT'         => ['status'=>'TIBA_DI_CUSTOMER', 'label'=>'Tiba di Customer', 'cls'=>'btn-blue'],
    'TIBA_DI_CUSTOMER' => ['status'=>'MENUJU_LAUNDRY',   'label'=>'Menuju Laundry',   'cls'=>'btn-purple'],
    'MENUJU_LAUNDRY'   => ['status'=>'DIPROSES',         'label'=>'Tiba di Laundry',  'cls'=>'btn-green'],
    'MENUNGGU_ANTAR'   => ['status'=>'DIANTAR',          'label'=>'Mulai Antar',      'cls'=>'btn-blue'],
    'DIANTAR'          => ['status'=>'SELESAI',          'label'=>'Sudah Diterima',   'cls'=>'btn-green'],
];

/* ── BADGE STYLE PER STATUS ── */
$badge_map = [
    'MENUNGGU_KONFIRMASI' => ['bg'=>'#fff3e0','color'=>'#e65100','dot'=>'#f57c00'],
    'MENUNGGU_JEMPUT'     => ['bg'=>'#fff3e0','color'=>'#e65100','dot'=>'#f57c00'],
    'DIJEMPUT'            => ['bg'=>'#e8f0fe','color'=>'#1557b0','dot'=>'#1a6bbf'],
    'TIBA_DI_CUSTOMER'    => ['bg'=>'#e8f0fe','color'=>'#1557b0','dot'=>'#1a6bbf'],
    'MENUJU_LAUNDRY'      => ['bg'=>'#ede9fe','color'=>'#5b21b6','dot'=>'#7c3aed'],
    'SELESAI_CUCI'        => ['bg'=>'#dcfce7','color'=>'#15803d','dot'=>'#16a34a'],
    'MENUNGGU_ANTAR'      => ['bg'=>'#fff3e0','color'=>'#e65100','dot'=>'#f57c00'],
    'DIANTAR'             => ['bg'=>'#e8f0fe','color'=>'#1557b0','dot'=>'#1a6bbf'],
    'SELESAI'             => ['bg'=>'#f1f5f9','color'=>'#64748b','dot'=>'#94a3b8'],
    'DIBATALKAN'          => ['bg'=>'#fee2e2','color'=>'#b91c1c','dot'=>'#dc2626'],
];

/* ── HELPER: alamat yang dituju tergantung fase ──
 * Fase jemput (ke laundry): tampilkan alamat toko
 * Fase antar  (ke customer): tampilkan washup_alamat.detail
 */
$antar_statuses = ['MENUNGGU_ANTAR','DIANTAR'];

function getAlamat(array $o, array $antarSt): string {
    if (in_array($o['status_pesanan'], $antarSt)) {
        $alamat = $o['alamat_lengkap'] ?? '';
        $penerima = $o['alamat_penerima'] ?? '';
        return ($penerima ? $penerima.' — ' : '') . ($alamat ?: '—');
    }
    return $o['toko_alamat'] ?? '—';
}
function getMapsQ(array $o, array $antarSt): string {
    return urlencode(in_array($o['status_pesanan'], $antarSt)
        ? ($o['alamat_lengkap'] ?? '')
        : ($o['toko_alamat'] ?? ''));
}

/* ── PROGRESS PHASES (5 node) ── */
$prog_phases = [
    ['st'=>['MENUNGGU_JEMPUT'],               'emoji'=>'🛵','label'=>'Jemput'],
    ['st'=>['DIJEMPUT','TIBA_DI_CUSTOMER'],   'emoji'=>'📍','label'=>'Di Sana'],
    ['st'=>['MENUJU_LAUNDRY'],                'emoji'=>'🧺','label'=>'Laundry'],
    ['st'=>['MENUNGGU_ANTAR','DIANTAR'],      'emoji'=>'🏠','label'=>'Antar'],
    ['st'=>['SELESAI'],                       'emoji'=>'✅','label'=>'Selesai'],
];

function curFase(string $status, array $phases): int {
    foreach ($phases as $i => $p) {
        if (in_array($status, $p['st'])) return $i;
    }
    return -1;
}

$total_selesai = count(array_filter($riwayat, fn($r) => $r['status_pesanan'] === 'SELESAI'));
?>
<?php

?>

<?php if (!empty($flash_success)): ?>
<div style="
  background:#dcfce7;border:1px solid #86efac;border-radius:10px;
  padding:12px 16px;margin-bottom:16px;
  display:flex;align-items:center;gap:10px;
  font-size:13px;font-weight:600;color:#15803d;
">
  ✅ <?php echo htmlspecialchars($flash_success); ?>
</div>
<?php endif; ?>

<?php if (!empty($flash_error)): ?>
<div style="
  background:#fee2e2;border:1px solid #fca5a5;border-radius:10px;
  padding:12px 16px;margin-bottom:16px;
  display:flex;align-items:center;gap:10px;
  font-size:13px;font-weight:600;color:#b91c1c;
">
  ❌ <?php echo htmlspecialchars($flash_error); ?>
</div>
<?php endif; ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Dashboard Kurir – WashUp</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --blue:#1a6bbf;--blue-d:#155299;--blue-l:#e8f0fe;
  --green:#16a34a;--green-d:#15803d;--green-l:#dcfce7;
  --orange:#f57c00;--orange-d:#e65100;--orange-l:#fff3e0;
  --purple:#7c3aed;--purple-l:#ede9fe;
  --red:#dc2626;--red-l:#fee2e2;
  --gray-0:#f8f9fc;--gray-1:#f1f3f6;--gray-2:#e4e8ef;
  --gray-3:#d1d7e0;--gray-4:#94a3b8;--gray-5:#64748b;
  --ink:#1e293b;--white:#fff;
  --font:'Plus Jakarta Sans',sans-serif;
  --sidebar:240px;--topbar-h:64px;
  --r:14px;
}
html{scroll-behavior:smooth}
body{font-family:var(--font);background:var(--gray-0);color:var(--ink);min-height:100vh}

/* ══ TOPBAR ══ */
.topbar{
  position:fixed;top:0;left:0;right:0;z-index:300;
  height:var(--topbar-h);background:var(--white);
  border-bottom:1px solid var(--gray-2);
  display:flex;align-items:center;padding:0 24px;gap:14px;
  box-shadow:0 1px 8px rgba(0,0,0,.05);
}
.logo{display:flex;align-items:center;gap:10px;text-decoration:none}
.logo-text{font-size:18px;font-weight:800;color:var(--ink);letter-spacing:-.4px}
.logo-text span{color:var(--blue)}
.topbar-right{display:flex;align-items:center;gap:10px;margin-left:auto}

.toggle-online{
  display:flex;align-items:center;gap:8px;
  padding:7px 14px;border-radius:10px;
  border:1.5px solid var(--gray-2);
  background:var(--white);
  font-size:13px;font-weight:700;
  cursor:pointer;font-family:var(--font);
  transition:all .2s;
}
.toggle-online.on{border-color:#86efac;background:#f0fdf4;color:var(--green-d)}
.toggle-online.off{color:var(--gray-5)}
.tog-dot{
  width:8px;height:8px;border-radius:50%;
  background:var(--gray-4);flex-shrink:0;transition:background .2s;
}
.toggle-online.on .tog-dot{
  background:var(--green);
  animation:pdot 1.4s ease-in-out infinite;
}
@keyframes pdot{0%,100%{opacity:1}50%{opacity:.3}}

.notif-btn{
  width:38px;height:38px;border-radius:10px;
  background:var(--gray-0);border:1.5px solid var(--gray-2);
  display:flex;align-items:center;justify-content:center;
  cursor:pointer;position:relative;transition:all .2s;
}
.notif-btn:hover{background:var(--gray-1)}
.notif-btn svg{width:18px;height:18px;stroke:var(--gray-5);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.notif-badge{position:absolute;top:6px;right:6px;width:7px;height:7px;border-radius:50%;background:#ef4444;border:1.5px solid white}

.user-chip{
  display:flex;align-items:center;gap:8px;
  padding:6px 12px 6px 6px;
  background:var(--gray-0);border:1.5px solid var(--gray-2);
  border-radius:10px;cursor:pointer;
  font-size:13px;font-weight:700;color:var(--ink);
  transition:all .2s;
}
.user-chip:hover{background:var(--gray-1)}
.user-avatar{
  width:28px;height:28px;border-radius:8px;
  background:linear-gradient(135deg,#f57c00,#ffb74d);
  display:flex;align-items:center;justify-content:center;
  font-size:12px;font-weight:800;color:#fff;
}

/* ══ LAYOUT ══ */
.layout{margin-top:var(--topbar-h);display:flex}

/* ══ SIDEBAR ══ */
.sidebar{
  width:var(--sidebar);flex-shrink:0;
  position:fixed;top:var(--topbar-h);left:0;bottom:0;
  background:var(--white);border-right:1px solid var(--gray-2);
  padding:16px 10px;overflow-y:auto;display:flex;flex-direction:column;
}
.nav-lbl{
  font-size:10px;font-weight:800;color:var(--gray-4);
  padding:12px 14px 4px;letter-spacing:.08em;text-transform:uppercase;
}
.nav-link{
  display:flex;align-items:center;gap:10px;padding:10px 14px;
  border-radius:10px;text-decoration:none;
  font-size:13.5px;font-weight:600;color:var(--gray-5);transition:all .18s;
}
.nav-link svg{width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;flex-shrink:0}
.nav-link:hover{background:var(--gray-0);color:var(--ink)}
.nav-link.active{background:rgba(26,107,191,.09);color:var(--blue);font-weight:700}
.nav-badge{
  margin-left:auto;background:var(--blue);color:#fff;
  font-size:10px;font-weight:800;min-width:20px;height:20px;
  border-radius:10px;display:flex;align-items:center;
  justify-content:center;padding:0 5px;
}

/* ══ MAIN ══ */
.main{margin-left:var(--sidebar);flex:1;min-width:0}

/* ── HERO ── */
.hero{
  background:linear-gradient(135deg,var(--blue) 0%,#1e7ec8 100%);
  padding:28px 36px;position:relative;overflow:hidden;
}
.hero::after{
  content:'';position:absolute;right:-50px;top:-50px;
  width:200px;height:200px;border-radius:50%;
  background:rgba(255,255,255,.06);
}
.hero-title{font-size:21px;font-weight:800;color:#fff;margin-bottom:3px;position:relative;z-index:1}
.hero-sub{font-size:13px;color:rgba(255,255,255,.78);position:relative;z-index:1}

/* ── STAT STRIP ── */
.stat-strip{
  background:var(--white);border-bottom:1px solid var(--gray-2);
  padding:14px 36px;display:flex;align-items:center;
  gap:28px;flex-wrap:wrap;
}
.stat-item{display:flex;align-items:center;gap:10px}
.stat-icon{
  width:36px;height:36px;border-radius:9px;
  display:flex;align-items:center;justify-content:center;font-size:17px;
}
.si-blue{background:var(--blue-l)}
.si-green{background:var(--green-l)}
.si-orange{background:var(--orange-l)}
.stat-num{font-size:18px;font-weight:800;color:var(--ink);line-height:1}
.stat-desc{font-size:11px;color:var(--gray-5);margin-top:2px}
.stat-sep{width:1px;height:32px;background:var(--gray-2)}

/* ══ CONTENT ══ */
.content{padding:24px 36px 60px}

/* ── TAB ── */
.tabs{
  display:flex;gap:2px;background:var(--gray-1);
  border-radius:12px;padding:3px;
  margin-bottom:20px;width:fit-content;
}
.tab-btn{
  padding:9px 22px;border-radius:9px;border:none;
  background:transparent;font-family:var(--font);
  font-size:13px;font-weight:700;color:var(--gray-5);
  cursor:pointer;transition:all .18s;
  display:flex;align-items:center;gap:6px;
}
.tab-btn.active{background:var(--white);color:var(--ink);box-shadow:0 1px 4px rgba(0,0,0,.08)}
.tab-cnt{
  font-size:10px;font-weight:800;padding:2px 7px;
  border-radius:20px;background:var(--gray-2);color:var(--gray-5);
}
.tab-btn.active .tab-cnt{background:var(--blue);color:#fff}

/* ══ ORDER CARD (gaya pesan.php) ══ */
.order-card{
  background:var(--white);border-radius:var(--r);
  border:1.5px solid var(--gray-2);
  border-left-width:4px;
  margin-bottom:14px;overflow:hidden;
  transition:box-shadow .2s;
}
.order-card:hover{box-shadow:0 4px 20px rgba(0,0,0,.07)}
.order-card.c-orange{border-left-color:var(--orange)}
.order-card.c-blue  {border-left-color:var(--blue)}
.order-card.c-purple{border-left-color:var(--purple)}
.order-card.c-green {border-left-color:var(--green)}

/* Card head */
.card-head{
  display:flex;align-items:center;justify-content:space-between;
  padding:14px 18px 12px;border-bottom:1px solid var(--gray-1);gap:10px;
}
.head-left{}
.card-kode{font-size:13.5px;font-weight:800;color:var(--ink)}
.card-toko{font-size:11.5px;color:var(--gray-5);margin-top:2px}
.status-badge{
  display:inline-flex;align-items:center;gap:5px;
  font-size:11px;font-weight:700;
  padding:4px 11px;border-radius:20px;
  white-space:nowrap;flex-shrink:0;
}
.badge-dot{width:6px;height:6px;border-radius:50%;flex-shrink:0}

/* Progress bar — sama persis gaya pesan.php .progress-wrap */
.progress-wrap{
  padding:14px 18px 10px;
  background:var(--gray-0);
  border-bottom:1px solid var(--gray-1);
}
.progress-track{display:flex;align-items:center}
.prog-node{display:flex;flex-direction:column;align-items:center;flex:1;min-width:0}
.prog-circle{
  width:28px;height:28px;border-radius:50%;
  display:flex;align-items:center;justify-content:center;
  font-size:13px;flex-shrink:0;
  border:2px solid var(--gray-3);background:var(--white);
  position:relative;z-index:1;transition:all .25s;
}
.prog-circle.done{background:var(--blue);border-color:var(--blue)}
.prog-circle.done svg{stroke:#fff}
.prog-circle.active{
  background:var(--white);border-color:var(--blue);border-width:2.5px;
  box-shadow:0 0 0 4px rgba(26,107,191,.14);
  animation:ring 1.6s ease-in-out infinite;
}
@keyframes ring{
  0%,100%{box-shadow:0 0 0 0 rgba(26,107,191,.3)}
  50%    {box-shadow:0 0 0 5px rgba(26,107,191,.0)}
}
.prog-line{
  flex:1;height:2px;background:var(--gray-2);
  margin:0 -1px;position:relative;top:-14px;z-index:0;
}
.prog-line.done{background:var(--blue)}
.prog-lbl{
  font-size:9.5px;font-weight:700;color:var(--gray-4);
  text-align:center;margin-top:5px;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:52px;
}
.prog-lbl.active,.prog-lbl.done{color:var(--blue-d)}

/* Info grid — sama gaya pesan.php .card-body grid */
.card-grid{
  display:grid;grid-template-columns:1fr 1fr;gap:0;
}
.card-field{
  padding:11px 18px;border-bottom:1px solid var(--gray-1);
}
.card-field:nth-child(odd){border-right:1px solid var(--gray-1)}
.card-field:nth-last-child(-n+2){border-bottom:none}
.field-lbl{font-size:10px;font-weight:800;color:var(--gray-4);text-transform:uppercase;letter-spacing:.05em;margin-bottom:3px}
.field-val{font-size:13px;font-weight:600;color:var(--ink)}
.field-val a{color:var(--blue);text-decoration:none}
.field-val a:hover{text-decoration:underline}
.field-val.green{color:var(--green);font-weight:800}

/* Alamat row */
.alamat-row{
  display:flex;align-items:flex-start;gap:10px;
  padding:12px 18px;border-top:1px solid var(--gray-1);
}
.alamat-icon{
  width:32px;height:32px;border-radius:8px;
  background:var(--gray-1);flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
}
.alamat-icon svg{width:15px;height:15px;stroke:var(--gray-5);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.alamat-lbl{font-size:11px;font-weight:700;color:var(--gray-5);margin-bottom:2px}
.alamat-val{font-size:13px;font-weight:600;color:var(--ink);line-height:1.45}

/* Catatan */
.catatan-row{
  margin:0 18px 12px;padding:9px 12px;
  background:var(--orange-l);border-radius:8px;
  font-size:12px;color:var(--orange-d);
  border-left:3px solid var(--orange);
}

/* Actions */
.card-actions{
  padding:12px 18px;background:var(--gray-0);
  border-top:1px solid var(--gray-1);
  display:flex;gap:8px;flex-wrap:wrap;
}
.btn{
  display:inline-flex;align-items:center;gap:6px;
  padding:9px 16px;border-radius:9px;
  font-family:var(--font);font-size:13px;font-weight:700;
  cursor:pointer;border:none;transition:all .18s;
  text-decoration:none;white-space:nowrap;
}
.btn svg{width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round;flex-shrink:0}
.btn-blue  {background:var(--blue);color:#fff}
.btn-blue:hover  {background:var(--blue-d)}
.btn-green {background:var(--green);color:#fff}
.btn-green:hover {background:var(--green-d)}
.btn-purple{background:var(--purple);color:#fff}
.btn-purple:hover{background:#6d28d9}
.btn-outline{background:var(--white);color:var(--gray-5);border:1.5px solid var(--gray-2)}
.btn-outline:hover{border-color:var(--gray-3);color:var(--ink)}
.btn-ghost{background:transparent;color:var(--gray-5);border:1.5px solid var(--gray-2)}
.btn-ghost:hover{background:var(--gray-1)}

/* ── RIWAYAT ITEM ── */
.riwayat-item{
  background:var(--white);border-radius:12px;
  border:1.5px solid var(--gray-2);
  padding:13px 16px;margin-bottom:10px;
  display:flex;align-items:center;gap:12px;
  transition:box-shadow .15s;
}
.riwayat-item:hover{box-shadow:0 2px 12px rgba(0,0,0,.06)}
.ri-icon{
  width:38px;height:38px;border-radius:10px;
  display:flex;align-items:center;justify-content:center;
  font-size:18px;flex-shrink:0;
}
.ri-selesai{background:var(--green-l)}
.ri-batal  {background:var(--red-l)}
.ri-info{flex:1;min-width:0}
.ri-kode{font-size:13px;font-weight:700;color:var(--ink)}
.ri-sub{font-size:11.5px;color:var(--gray-5);margin-top:2px;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ri-right{text-align:right;flex-shrink:0}
.ri-time{font-size:11px;color:var(--gray-4)}
.ri-total{font-size:13px;font-weight:800;color:var(--green);margin-top:2px}

/* ── OFFLINE / EMPTY ── */
.offline-box{
  background:var(--white);border-radius:var(--r);
  border:2px dashed var(--gray-2);
  text-align:center;padding:52px 20px;
}
.offline-box .oi{font-size:48px;margin-bottom:14px}
.offline-box p{font-size:13.5px;color:var(--gray-5);line-height:1.6;margin-bottom:20px}

.empty-box{text-align:center;padding:60px 20px;color:var(--gray-4)}
.empty-box .ei{font-size:48px;margin-bottom:12px}
.empty-box p{font-size:13.5px;line-height:1.6}

/* ══ RESPONSIVE ══ */
@media(max-width:768px){
  :root{--sidebar:0px}
  .sidebar{display:none}.main{margin-left:0}
  .hero{padding:20px 16px}
  .stat-strip{padding:12px 16px;gap:14px}
  .stat-sep{display:none}
  .content{padding:14px 12px 100px}
  .card-grid{grid-template-columns:1fr}
  .card-field:nth-child(odd){border-right:none}
  .card-field{border-bottom:1px solid var(--gray-1)}
  .card-field:last-child{border-bottom:none}
  .bottom-nav{display:flex!important}
}
.bottom-nav{
  position:fixed;bottom:0;left:0;right:0;z-index:200;
  background:var(--white);border-top:1px solid var(--gray-2);
  display:none;
}
.bottom-nav .nav-link{
  flex:1;flex-direction:column;align-items:center;
  padding:10px 0 14px;font-size:10px;font-weight:700;
  border-radius:0;gap:4px;
}
.bottom-nav .nav-link svg{width:22px;height:22px}
.bottom-nav .nav-link.active{color:var(--blue);background:none}
</style>
</head>
<body>

<!-- TOPBAR -->
<header class="topbar">
  <a class="logo" href="#">
    <svg width="34" height="34" viewBox="0 0 36 36" fill="none" style="flex-shrink:0">
      <rect width="36" height="36" rx="9" fill="#1a6bbf"/>
      <circle cx="18" cy="19" r="9" stroke="white" stroke-width="2" fill="none"/>
      <circle cx="18" cy="19" r="5.5" stroke="rgba(255,255,255,0.5)" stroke-width="1.5" fill="none"/>
      <circle cx="18" cy="19" r="1.8" fill="white"/>
      <rect x="10" y="8" width="16" height="4" rx="1.5" fill="rgba(255,255,255,0.25)"/>
      <circle cx="22.5" cy="10" r="1.2" fill="white"/>
    </svg>
    <span class="logo-text">Wash<span>Up</span></span>
  </a>
  <div class="topbar-right">
    <!-- Toggle Online/Offline -->
    <form method="POST" action="toggle_status.php" style="margin:0">
      <button type="submit" class="toggle-online <?php echo $is_online?'on':'off'; ?>">
        <div class="tog-dot"></div>
        <?php echo $is_online ? 'Online' : 'Offline'; ?>
      </button>
    </form>
    <button class="notif-btn" onclick="window.location.href='notifikasi.php'" title="Notifikasi">
      <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      <div class="notif-badge"></div>
    </button>
    <div class="user-chip" onclick="window.location.href='profil.php'">
      <div class="user-avatar"><?php echo strtoupper(mb_substr($username,0,1)); ?></div>
      KURIR
    </div>
  </div>
</header>

<div class="layout">
  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="nav-lbl">Menu</div>
    <a href="dashboard.php" class="nav-link active">
      <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
      Dashboard
      <?php if (count($orders_aktif) > 0): ?>
      <span class="nav-badge"><?php echo count($orders_aktif); ?></span>
      <?php endif; ?>
    </a>
    <a href="riwayat.php" class="nav-link">
      <svg viewBox="0 0 24 24"><polyline points="12 8 12 12 14 14"/><path d="M3.05 11a9 9 0 1 0 .5-4"/><polyline points="3 3 3 7 7 7"/></svg>
      Riwayat
    </a>
    <div class="nav-lbl">Akun</div>
    <a href="profil.php" class="nav-link">
      <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      Profil
    </a>
    <a href="notifikasi.php" class="nav-link">
      <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      Notifikasi
    </a>
  </aside>

  <main class="main">
    <!-- HERO -->
    <div class="hero">
      <div class="hero-title">Halo, <?php echo htmlspecialchars($username); ?>! 👋</div>
      <div class="hero-sub">
        <?php if ($is_online): ?>
          Kamu sedang online · <?php echo count($orders_aktif); ?> order aktif
        <?php else: ?>
          Kamu offline — aktifkan untuk menerima order
        <?php endif; ?>
      </div>
    </div>

    <!-- STAT STRIP -->
    <div class="stat-strip">
      <div class="stat-item">
        <div class="stat-icon si-blue">📦</div>
        <div>
          <div class="stat-num"><?php echo count($orders_aktif); ?></div>
          <div class="stat-desc">Order aktif</div>
        </div>
      </div>
      <div class="stat-sep"></div>
      <div class="stat-item">
        <div class="stat-icon si-green">✅</div>
        <div>
          <div class="stat-num"><?php echo $total_selesai; ?></div>
          <div class="stat-desc">Selesai hari ini</div>
        </div>
      </div>
      <div class="stat-sep"></div>
      <div class="stat-item">
        <div class="stat-icon si-orange">📡</div>
        <div>
          <div class="stat-num" style="color:<?php echo $is_online?'var(--green)':'var(--gray-5)'; ?>">
            <?php echo $is_online ? 'Online' : 'Offline'; ?>
          </div>
          <div class="stat-desc">Status kamu</div>
        </div>
      </div>
    </div>

    <!-- CONTENT -->
    <div class="content">
      <div class="tabs">
        <button class="tab-btn active" id="btn-aktif" onclick="switchTab('aktif',this)">
          Order Aktif
          <span class="tab-cnt"><?php echo count($orders_aktif); ?></span>
        </button>
        <button class="tab-btn" id="btn-riwayat" onclick="switchTab('riwayat',this)">
          Riwayat Hari Ini
          <span class="tab-cnt"><?php echo count($riwayat); ?></span>
        </button>
      </div>

      <!-- ══ TAB ORDER AKTIF ══ -->
      <div id="tab-aktif">

        <?php if (!$is_online && empty($orders_aktif)): ?>
        <div class="offline-box">
          <div class="oi">😴</div>
          <p>Kamu sedang offline.<br>Aktifkan status untuk mulai menerima order.</p>
          <form method="POST" action="toggle_status.php" style="margin:0">
            <button type="submit" class="btn btn-green">
              <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="10 15 15 12 10 9"/></svg>
              Aktifkan Sekarang
            </button>
          </form>
        </div>

        <?php elseif (empty($orders_aktif)): ?>
        <div class="empty-box">
          <div class="ei">📭</div>
          <p>Belum ada order yang di-assign kepadamu.</p>
        </div>

        <?php else:
          foreach ($orders_aktif as $o):
            $st    = $o['status_pesanan'];
            $badge = $badge_map[$st] ?? ['bg'=>'#f1f5f9','color'=>'#64748b','dot'=>'#94a3b8'];
            $lbl   = $status_label[$st] ?? $st;
            $next  = $next_status[$st] ?? null;
            $is_antar = in_array($st, $antar_statuses);
            $fase     = curFase($st, $prog_phases);
            $alamat   = getAlamat($o, $antar_statuses);
            $mapsq    = getMapsQ($o, $antar_statuses);

            // Warna border kiri card
            $card_cls = match(true) {
              in_array($st, ['MENUNGGU_JEMPUT','MENUNGGU_ANTAR']) => 'c-orange',
              in_array($st, ['DIJEMPUT','TIBA_DI_CUSTOMER','DIANTAR']) => 'c-blue',
              $st === 'MENUJU_LAUNDRY' => 'c-purple',
              in_array($st, ['SELESAI_CUCI','MENUNGGU_KONFIRMASI']) => 'c-green',
              default => 'c-blue',
            };
        ?>
        <div class="order-card <?php echo $card_cls; ?>">

          <!-- Head -->
          <div class="card-head">
            <div class="head-left">
              <div class="card-kode">#<?php echo htmlspecialchars($o['kode_pesanan']); ?></div>
              <div class="card-toko">
                <?php echo htmlspecialchars($o['toko_nama']); ?>
                &nbsp;·&nbsp;
                <?php echo date('H:i', strtotime($o['created_at'])); ?>
              </div>
            </div>
            <span class="status-badge"
              style="background:<?php echo $badge['bg']; ?>;color:<?php echo $badge['color']; ?>">
              <span class="badge-dot" style="background:<?php echo $badge['dot']; ?>"></span>
              <?php echo $lbl; ?>
            </span>
          </div>

          <!-- Progress bar -->
          <?php if ($fase >= 0): ?>
          <div class="progress-wrap">
            <div class="progress-track">
              <?php foreach ($prog_phases as $fi => $fp):
                $done    = $fi < $fase;
                $active  = $fi === $fase;
                $cc      = $done ? 'done' : ($active ? 'active' : '');
                $lc      = $done ? 'done' : '';
                $llc     = ($done || $active) ? ($active ? 'active' : 'done') : '';
              ?>
              <div class="prog-node">
                <div class="prog-circle <?php echo $cc; ?>">
                  <?php if ($done): ?>
                    <svg viewBox="0 0 24 24" style="width:12px;height:12px;stroke:#fff;fill:none;stroke-width:3;stroke-linecap:round;stroke-linejoin:round">
                      <polyline points="20 6 9 17 4 12"/>
                    </svg>
                  <?php else: ?>
                    <span style="font-size:12px;line-height:1"><?php echo $fp['emoji']; ?></span>
                  <?php endif; ?>
                </div>
                <div class="prog-lbl <?php echo $llc; ?>"><?php echo $fp['label']; ?></div>
              </div>
              <?php if ($fi < count($prog_phases) - 1): ?>
              <div class="prog-line <?php echo $lc; ?>"></div>
              <?php endif; ?>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>

          <!-- Info grid -->
          <div class="card-grid">
            <div class="card-field">
              <div class="field-lbl">Pelanggan</div>
              <div class="field-val"><?php echo htmlspecialchars($o['customer_nama']); ?></div>
            </div>
            <div class="card-field">
              <div class="field-lbl">No. HP</div>
              <div class="field-val">
                <?php if (!empty($o['customer_hp'])): ?>
                  <a href="tel:<?php echo htmlspecialchars($o['customer_hp']); ?>">
                    <?php echo htmlspecialchars($o['customer_hp']); ?>
                  </a>
                <?php else: ?>—<?php endif; ?>
              </div>
            </div>
            <div class="card-field">
              <div class="field-lbl">Total Cucian</div>
              <div class="field-val green">
                Rp <?php echo number_format((int)($o['subtotal'] ?? 0), 0, ',', '.'); ?>
              </div>
            </div>
            <div class="card-field">
              <div class="field-lbl">Tujuan</div>
              <div class="field-val"><?php echo $is_antar ? '🏠 Ke Customer' : '🧺 Ke Laundry'; ?></div>
            </div>
          </div>

          <!-- Alamat -->
          <div class="alamat-row">
            <div class="alamat-icon">
              <svg viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
            </div>
            <div>
              <div class="alamat-lbl">
                <?php echo $is_antar ? 'Alamat Antar (Customer)' : 'Alamat Tujuan (Laundry)'; ?>
              </div>
              <div class="alamat-val"><?php echo htmlspecialchars($alamat); ?></div>
            </div>
          </div>

          <!-- Catatan -->
          <?php if (!empty($o['catatan_customer'])): ?>
          <div class="catatan-row">
            📝 <?php echo htmlspecialchars($o['catatan_customer']); ?>
          </div>
          <?php endif; ?>

          <!-- Actions -->
          <div class="card-actions">
            <?php if ($next): ?>
            <form method="POST" action="update_status.php" style="flex:1;margin:0">
              <input type="hidden" name="pesanan_id" value="<?php echo $o['id']; ?>">
              <input type="hidden" name="status"     value="<?php echo $next['status']; ?>">
              <button type="submit" class="btn <?php echo $next['cls']; ?>" style="width:100%;justify-content:center">
                <svg viewBox="0 0 24 24">
                  <?php if ($next['cls'] === 'btn-green'): ?>
                    <polyline points="20 6 9 17 4 12"/>
                  <?php else: ?>
                    <polyline points="9 18 15 12 9 6"/>
                  <?php endif; ?>
                </svg>
                <?php echo $next['label']; ?>
              </button>
            </form>
            <?php endif; ?>

            <?php if (!empty($mapsq)): ?>
            <a href="https://maps.google.com/?q=<?php echo $mapsq; ?>"
               target="_blank" class="btn btn-outline">
              <svg viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
              Peta
            </a>
            <?php endif; ?>

            <?php if (!empty($o['customer_hp'])): ?>
            <a href="tel:<?php echo htmlspecialchars($o['customer_hp']); ?>" class="btn btn-ghost">
              <svg viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 13a19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 3.6 2.18h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 9.91a16 16 0 0 0 6.18 6.18l1.88-1.88a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
              Hubungi
            </a>
            <?php endif; ?>
          </div>

        </div>
        <?php endforeach; endif; ?>
      </div>

      <!-- ══ TAB RIWAYAT ══ -->
      <div id="tab-riwayat" style="display:none">
        <?php if (empty($riwayat)): ?>
        <div class="empty-box">
          <div class="ei">📋</div>
          <p>Belum ada order selesai hari ini.</p>
        </div>
        <?php else: ?>
        <?php foreach ($riwayat as $r):
          $is_batal = $r['status_pesanan'] === 'DIBATALKAN';
        ?>
        <div class="riwayat-item">
          <div class="ri-icon <?php echo $is_batal ? 'ri-batal' : 'ri-selesai'; ?>">
            <?php echo $is_batal ? '❌' : '✅'; ?>
          </div>
          <div class="ri-info">
            <div class="ri-kode">#<?php echo htmlspecialchars($r['kode_pesanan']); ?></div>
            <div class="ri-sub">
              <?php echo htmlspecialchars($r['customer_nama']); ?>
              &nbsp;·&nbsp;
              <?php echo htmlspecialchars($r['toko_nama']); ?>
            </div>
          </div>
          <div class="ri-right">
            <div class="ri-time"><?php echo date('H:i', strtotime($r['updated_at'])); ?></div>
            <?php if (!$is_batal): ?>
            <div class="ri-total">Rp <?php echo number_format((int)($r['subtotal'] ?? 0), 0, ',', '.'); ?></div>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>

    </div><!-- /content -->
  </main>
</div>

<!-- BOTTOM NAV mobile -->
<nav class="bottom-nav">
  <a href="dashboard.php" class="nav-link active">
    <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
    ORDER
  </a>
  <a href="riwayat.php" class="nav-link">
    <svg viewBox="0 0 24 24"><polyline points="12 8 12 12 14 14"/><path d="M3.05 11a9 9 0 1 0 .5-4"/><polyline points="3 3 3 7 7 7"/></svg>
    RIWAYAT
  </a>
  <a href="profil.php" class="nav-link">
    <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
    PROFIL
  </a>
</nav>

<script>
function switchTab(name, btn) {
  document.getElementById('tab-aktif').style.display   = name === 'aktif'   ? '' : 'none';
  document.getElementById('tab-riwayat').style.display = name === 'riwayat' ? '' : 'none';
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
}
</script>
</body>
</html>