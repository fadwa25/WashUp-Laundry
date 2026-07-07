<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'CUSTOMER') {
    header('Location: ../index.php'); exit;
}

$user_id    = (int)$_SESSION['user_id'];
$pesanan_id = (int)($_GET['id'] ?? 0);
$is_baru    = isset($_GET['baru']);

if (!$pesanan_id) { header('Location: index.php'); exit; }

/* Ambil data awal pesanan (SSR untuk SEO & first paint cepat) */
$stmt = $pdo->prepare("
    SELECT p.*,
           t.nama AS toko_nama,
           a.alamat_lengkap, a.lat AS addr_lat, a.lng AS addr_lng,
           a.nama_penerima
    FROM washup_pesanan p
    JOIN laundry_toko t  ON t.id = p.toko_id
    JOIN washup_alamat a ON a.id = p.alamat_id
    WHERE p.id = ? AND p.customer_id = ?
");
$stmt->execute([$pesanan_id, $user_id]);
$pesanan = $stmt->fetch();
if (!$pesanan) { header('Location: status.php'); exit; }

/* Ambil item pesanan */
$stmt = $pdo->prepare("
    SELECT * FROM washup_pesanan_item WHERE pesanan_id = ?
");
$stmt->execute([$pesanan_id]);
$items = $stmt->fetchAll();

/* Status label */
$status_labels = [
    'MENUNGGU_KONFIRMASI' => ['label'=>'Menunggu konfirmasi laundry',    'icon'=>'⏳','color'=>'#f57c00'],
    'DIKONFIRMASI'        => ['label'=>'Pesanan dikonfirmasi',           'icon'=>'✅','color'=>'#1e8c45'],
    'MENUNGGU_JEMPUT'     => ['label'=>'Menunggu penjemputan kurir',     'icon'=>'🛵','color'=>'#1a73e8'],
    'DIJEMPUT'            => ['label'=>'Kurir menuju lokasi kamu',       'icon'=>'🛵','color'=>'#1a73e8'],
    'TIBA_DI_CUSTOMER'    => ['label'=>'Kurir tiba di lokasi kamu',      'icon'=>'📍','color'=>'#1a73e8'],
    'MENUJU_LAUNDRY'      => ['label'=>'Cucian dibawa ke laundry',       'icon'=>'🧺','color'=>'#9c27b0'],
    'DIPROSES'            => ['label'=>'Cucian sedang diproses',         'icon'=>'🫧','color'=>'#0097a7'],
    'SELESAI_CUCI'        => ['label'=>'Cucian selesai, siap diantar',   'icon'=>'✨','color'=>'#1e8c45'],
    'MENUNGGU_ANTAR'      => ['label'=>'Menunggu kurir pengantaran',     'icon'=>'📦','color'=>'#1a73e8'],
    'DIANTAR'             => ['label'=>'Kurir mengantarkan cucian',      'icon'=>'🛵','color'=>'#1a73e8'],
    'SELESAI'             => ['label'=>'Pesanan selesai 🎉',             'icon'=>'🎉','color'=>'#1e8c45'],
    'DIBATALKAN'          => ['label'=>'Pesanan dibatalkan',             'icon'=>'❌','color'=>'#d32f2f'],
];
$cur_meta = $status_labels[$pesanan['status_pesanan']] ?? ['label'=>$pesanan['status_pesanan'],'icon'=>'📌','color'=>'#5f6368'];

/* Status mana yang aktif tracking map */
$tracking_active_statuses = ['DIJEMPUT','TIBA_DI_CUSTOMER','MENUJU_LAUNDRY','DIANTAR'];
$map_active = in_array($pesanan['status_pesanan'], $tracking_active_statuses);
$tipe_tracking = in_array($pesanan['status_pesanan'], ['DIANTAR']) ? 'ANTAR' : 'JEMPUT';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0"/>
<title>Tracking Pesanan – WashUp</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<!-- Leaflet CSS (peta) -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --green:#1e8c45;--green-l:#e6f4ea;--green-d:#166835;
  --blue:#1a73e8;--blue-l:#e8f0fe;--blue-d:#1557b0;
  --orange:#f57c00;--orange-l:#fff3e0;
  --red:#d32f2f;--red-l:#fdecea;
  --purple:#9c27b0;--purple-l:#f3e5f5;
  --gray-0:#f8f9fa;--gray-1:#f1f3f4;--gray-2:#e8eaed;
  --gray-3:#dadce0;--gray-4:#9aa0a6;--gray-5:#5f6368;
  --ink:#202124;--white:#fff;
  --font:'Plus Jakarta Sans',sans-serif;
  --radius:14px;
}
html{scroll-behavior:smooth}
body{font-family:var(--font);background:#f0f2f5;color:var(--ink);
  min-height:100vh;padding-bottom:80px}

/* TOPBAR */
.topbar{position:sticky;top:0;z-index:300;background:var(--white);
  border-bottom:1px solid var(--gray-2);display:flex;align-items:center;
  gap:12px;padding:14px 18px}
.back-btn{width:36px;height:36px;border-radius:50%;border:none;
  background:var(--gray-1);display:flex;align-items:center;justify-content:center;
  cursor:pointer;flex-shrink:0}
.back-btn svg{width:20px;height:20px;stroke:var(--ink);fill:none;
  stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}
.topbar-info{flex:1}
.topbar-info h1{font-size:15px;font-weight:800}
.topbar-info p{font-size:11px;color:var(--gray-5)}

/* TAB NAV */
.tab-nav{display:flex;background:var(--white);
  border-bottom:1px solid var(--gray-2);position:sticky;top:65px;z-index:200}
.tab-btn{flex:1;padding:12px 6px;border:none;background:none;
  font-family:var(--font);font-size:12px;font-weight:700;
  color:var(--gray-5);cursor:pointer;border-bottom:2px solid transparent;
  transition:all .2s;position:relative}
.tab-btn.active{color:var(--green);border-bottom-color:var(--green)}

/* PANEL */
.panel{display:none;max-width:540px;margin:0 auto;padding:14px 12px}
.panel.active{display:block}

/* BANNER BARU */
.banner-baru{background:var(--green);color:white;border-radius:var(--radius);
  padding:14px 18px;margin-bottom:14px;display:flex;align-items:center;gap:12px}
.banner-baru .bi{font-size:28px}
.banner-baru h3{font-size:14px;font-weight:800;margin-bottom:2px}
.banner-baru p{font-size:12px;opacity:.85}

/* STATUS CARD */
.status-card{background:var(--white);border-radius:var(--radius);
  padding:20px 18px;margin-bottom:14px;text-align:center}
.status-icon-big{font-size:48px;margin-bottom:10px;
  animation:pulse 2s ease-in-out infinite}
@keyframes pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.08)}}
.status-label{font-size:16px;font-weight:800;margin-bottom:4px}
.status-kode{font-size:12px;color:var(--gray-5)}
.status-badge{display:inline-flex;align-items:center;gap:6px;
  padding:6px 16px;border-radius:20px;font-size:12px;font-weight:700;
  margin-top:10px;color:white}

/* MAP */
.map-card{background:var(--white);border-radius:var(--radius);
  margin-bottom:14px;overflow:hidden}
.map-card-head{padding:12px 16px;border-bottom:1px solid var(--gray-1);
  display:flex;align-items:center;justify-content:space-between}
.map-card-head h4{font-size:13px;font-weight:800;
  display:flex;align-items:center;gap:6px}
.live-dot{width:8px;height:8px;border-radius:50%;background:var(--green);
  animation:blink 1.2s ease-in-out infinite}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.2}}
.map-updated{font-size:11px;color:var(--gray-5)}
#trackMap{height:240px;width:100%}

/* KURIR CARD */
.kurir-card{background:var(--white);border-radius:var(--radius);
  padding:16px 18px;margin-bottom:14px}
.kurir-head{display:flex;align-items:center;gap:12px;margin-bottom:14px}
.kurir-avatar{width:52px;height:52px;border-radius:50%;object-fit:cover;
  border:2px solid var(--gray-2);flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
  background:var(--gray-1);font-size:24px}
.kurir-name{font-size:15px;font-weight:800}
.kurir-veh{font-size:12px;color:var(--gray-5);margin-top:2px}
.kurir-plat{display:inline-block;font-size:11px;font-weight:800;
  padding:2px 10px;border-radius:6px;background:var(--ink);color:white;
  margin-top:4px;letter-spacing:.5px}
.kurir-actions{display:flex;gap:10px}
.kurir-btn{flex:1;display:flex;align-items:center;justify-content:center;
  gap:6px;padding:11px;border-radius:10px;border:none;font-family:var(--font);
  font-size:13px;font-weight:700;cursor:pointer;text-decoration:none;
  transition:background .2s}
.kurir-btn.call{background:var(--green-l);color:var(--green)}
.kurir-btn.call:hover{background:#c8ecd4}

/* TIMELINE */
.timeline{background:var(--white);border-radius:var(--radius);
  padding:16px 18px;margin-bottom:14px}
.timeline h4{font-size:13px;font-weight:800;margin-bottom:16px}
.tl-item{display:flex;gap:12px;margin-bottom:0;position:relative}
.tl-left{display:flex;flex-direction:column;align-items:center;width:28px;flex-shrink:0}
.tl-dot{width:28px;height:28px;border-radius:50%;display:flex;
  align-items:center;justify-content:center;font-size:14px;flex-shrink:0;
  border:2px solid var(--gray-2)}
.tl-dot.done{border-color:var(--green);background:var(--green-l)}
.tl-dot.current{border-color:var(--green);background:var(--green);
  animation:blink 1.5s ease-in-out infinite}
.tl-line{flex:1;width:2px;background:var(--gray-2);margin:2px 0}
.tl-line.done{background:var(--green)}
.tl-right{flex:1;padding-bottom:20px}
.tl-title{font-size:13px;font-weight:700;margin-bottom:2px}
.tl-note{font-size:11px;color:var(--gray-5);line-height:1.4}
.tl-time{font-size:11px;color:var(--gray-4);margin-top:3px}

/* DETAIL PESANAN */
.detail-card{background:var(--white);border-radius:var(--radius);
  margin-bottom:14px;overflow:hidden}
.detail-head{padding:14px 18px;border-bottom:1px solid var(--gray-1);
  font-size:13px;font-weight:800;display:flex;align-items:center;gap:6px}
.detail-row{display:flex;justify-content:space-between;
  padding:11px 18px;border-bottom:1px solid var(--gray-1);font-size:13px}
.detail-row:last-child{border-bottom:none}
.detail-row span:first-child{color:var(--gray-5)}
.detail-row span:last-child{font-weight:700;text-align:right;max-width:60%}
.detail-total{font-size:15px;font-weight:800}
.detail-total span:last-child{color:var(--green)}

/* ITEM LIST DI DETAIL */
.item-sub-row{padding:10px 18px;border-bottom:1px solid var(--gray-1);
  display:flex;justify-content:space-between;align-items:flex-start}
.item-sub-row:last-child{border-bottom:none}
.isn{font-size:13px;font-weight:700}
.iss{font-size:11px;color:var(--gray-5);margin-top:2px}
.isp{font-size:13px;font-weight:700;color:var(--green);white-space:nowrap}

/* RATING MODAL */
.rating-ov{display:none;position:fixed;inset:0;z-index:600;
  background:rgba(0,0,0,.5);backdrop-filter:blur(3px);
  align-items:flex-end;justify-content:center}
.rating-ov.open{display:flex}
.rating-sheet{width:100%;max-width:540px;background:var(--white);
  border-radius:24px 24px 0 0;padding:20px;
  animation:slideUp .3s cubic-bezier(.32,1,.23,1)}
@keyframes slideUp{from{transform:translateY(100%)}to{transform:translateY(0)}}
.rating-sheet h3{font-size:18px;font-weight:800;text-align:center;margin-bottom:4px}
.rating-sheet p{font-size:13px;color:var(--gray-5);text-align:center;margin-bottom:20px}
.star-row{display:flex;justify-content:center;gap:8px;margin-bottom:8px}
.star{font-size:36px;cursor:pointer;transition:transform .15s;filter:grayscale(1)}
.star.lit{filter:none;transform:scale(1.1)}
.rating-label{font-size:13px;font-weight:800;margin:14px 0 6px}
.rating-textarea{width:100%;border:1.5px solid var(--gray-3);border-radius:10px;
  padding:10px;font-family:var(--font);font-size:13px;resize:none;outline:none}
.rating-submit{width:100%;background:var(--green);color:white;border:none;
  border-radius:12px;padding:14px;font-family:var(--font);
  font-size:15px;font-weight:800;cursor:pointer;margin-top:16px}

/* BOTTOM NAV */
.bottom-nav{position:fixed;bottom:0;left:0;right:0;z-index:200;
  background:var(--white);border-top:1px solid var(--gray-2);
  display:flex}
.nav-item{flex:1;display:flex;flex-direction:column;align-items:center;
  padding:10px 0 14px;font-size:10px;font-weight:700;color:var(--gray-5);
  text-decoration:none;transition:color .2s;gap:4px}
.nav-item svg{width:22px;height:22px;stroke:currentColor;fill:none;
  stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.nav-item.active{color:var(--green)}

/* ── KURIR HERO (gaya GoPay — muncul saat kurir aktif) ── */
.kurir-hero{
  background:var(--white);border-radius:var(--radius);
  margin-bottom:14px;overflow:hidden;
}
.kh-illustration{
  background:linear-gradient(135deg,#e8f5e9 0%,#c8e6c9 100%);
  position:relative;height:180px;
  display:flex;align-items:center;justify-content:center;
  overflow:hidden;
}
.kh-svg-wrap{width:100%;height:100%;position:relative}
/* Lingkaran estimasi di tengah ilustrasi */
.kh-eta-bubble{
  position:absolute;bottom:-20px;left:50%;transform:translateX(-50%);
  background:var(--green);color:white;
  width:96px;height:96px;border-radius:50%;
  display:flex;flex-direction:column;align-items:center;justify-content:center;
  box-shadow:0 4px 16px rgba(30,140,69,.4);
  z-index:10;
}
.kh-eta-label{font-size:10px;font-weight:700;opacity:.85}
.kh-eta-val{font-size:22px;font-weight:800;line-height:1.1}
.kh-eta-unit{font-size:10px;font-weight:600;opacity:.85}
.kh-status-label{
  font-size:11px;font-weight:700;
  background:rgba(30,140,69,.12);color:var(--green-d);
  padding:3px 10px;border-radius:20px;margin-top:4px;
}
/* Konten di bawah ilustrasi */
.kh-body{padding:32px 18px 18px}
.kh-title{font-size:18px;font-weight:800;text-align:center;margin-bottom:4px}
.kh-sub{font-size:13px;color:var(--gray-5);text-align:center;margin-bottom:16px}
/* Kurir info row */
.kh-kurir-row{
  display:flex;align-items:center;gap:12px;
  padding:14px 0;border-top:1px solid var(--gray-1);
}
.kh-avatar{
  width:52px;height:52px;border-radius:50%;border:2px solid var(--gray-2);
  flex-shrink:0;object-fit:cover;background:var(--gray-1);
  display:flex;align-items:center;justify-content:center;font-size:24px;
}
.kh-kurir-info{flex:1}
.kh-kurir-name{font-size:15px;font-weight:800}
.kh-kurir-veh{font-size:12px;color:var(--gray-5);margin-top:2px}
.kh-plat{
  display:inline-block;font-size:11px;font-weight:800;
  padding:2px 10px;border-radius:6px;
  background:var(--ink);color:white;
  margin-top:4px;letter-spacing:.5px;
}
.kh-actions{display:flex;gap:10px;margin-top:14px}
.kh-btn{
  flex:1;display:flex;align-items:center;justify-content:center;
  gap:7px;padding:12px;border-radius:12px;border:none;
  font-family:var(--font);font-size:13px;font-weight:700;
  cursor:pointer;text-decoration:none;transition:background .2s;
}
.kh-btn.call{background:var(--green-l);color:var(--green)}
.kh-btn.call:hover{background:#c8ecd4}
</style>
</head>
<body>

<!-- TOPBAR -->
<div class="topbar">
  <button class="back-btn" onclick="window.location.href='home.php'">
    <svg viewBox="0 0 24 24"><path d="M15 18L9 12L15 6"/></svg>
  </button>
  <div class="topbar-info">
    <h1><?php echo htmlspecialchars($pesanan['toko_nama']); ?></h1>
    <p><?php echo htmlspecialchars($pesanan['kode_pesanan']); ?></p>
  </div>
</div>

<!-- TAB NAV -->
<div class="tab-nav">
  <button class="tab-btn active" id="tab-status" onclick="switchTab('status')">📦 Status</button>
  <button class="tab-btn" id="tab-detail" onclick="switchTab('detail')">🧾 Detail</button>
</div>

<!-- ═══════════════════════════════════════════ -->
<!-- PANEL: STATUS -->
<!-- ═══════════════════════════════════════════ -->
<div class="panel active" id="panel-status">

  <?php if ($is_baru): ?>
  <div class="banner-baru">
    <div class="bi">🎉</div>
    <div>
      <h3>Pesanan Berhasil Dibuat!</h3>
      <p>Laundry akan segera mengkonfirmasi pesananmu.</p>
    </div>
  </div>
  <?php endif; ?>


  <!-- KURIR HERO — muncul saat kurir sedang bergerak (gaya GoPay) -->
  <div class="kurir-hero" id="kurirHero" style="display:none">
    <div class="kh-illustration">
      <!-- Ilustrasi SVG kurir laundry -->
      <svg width="100%" height="180" viewBox="0 0 360 180" xmlns="http://www.w3.org/2000/svg" style="position:absolute;inset:0">
        <!-- Background hills -->
        <ellipse cx="80" cy="180" rx="120" ry="60" fill="rgba(30,140,69,.1)"/>
        <ellipse cx="300" cy="180" rx="100" ry="50" fill="rgba(30,140,69,.08)"/>
        <!-- Road -->
        <rect x="0" y="145" width="360" height="35" rx="0" fill="rgba(30,140,69,.12)"/>
        <!-- Dashed road line -->
        <line x1="0" y1="163" x2="100" y2="163" stroke="white" stroke-width="3" stroke-dasharray="20,15" opacity=".6"/>
        <line x1="130" y1="163" x2="230" y2="163" stroke="white" stroke-width="3" stroke-dasharray="20,15" opacity=".6"/>
        <line x1="260" y1="163" x2="360" y2="163" stroke="white" stroke-width="3" stroke-dasharray="20,15" opacity=".6"/>
        <!-- Kurir motor body -->
        <g transform="translate(195,95)">
          <!-- Roda -->
          <circle cx="-28" cy="48" r="14" fill="#1e8c45" opacity=".9"/>
          <circle cx="-28" cy="48" r="7"  fill="white" opacity=".6"/>
          <circle cx="28"  cy="48" r="14" fill="#1e8c45" opacity=".9"/>
          <circle cx="28"  cy="48" r="7"  fill="white" opacity=".6"/>
          <!-- Body motor -->
          <path d="M-35 30 Q0 10 35 30 L40 48 L-40 48 Z" fill="#166835"/>
          <path d="M-20 25 Q0 12 20 25 L22 35 L-22 35 Z" fill="#1e8c45"/>
          <!-- Stang -->
          <line x1="25" y1="20" x2="40" y2="28" stroke="#166835" stroke-width="5" stroke-linecap="round"/>
          <!-- Keranjang cucian -->
          <rect x="-18" y="0" width="36" height="28" rx="4" fill="#fff3e0" stroke="#f57c00" stroke-width="2"/>
          <text x="0" y="18" text-anchor="middle" font-size="16">🧺</text>
          <!-- Orang (kurir) -->
          <circle cx="5" cy="-15" r="12" fill="#ffd54f"/>
          <rect x="-8" y="-5" width="26" height="22" rx="4" fill="#1e8c45"/>
          <!-- Helm -->
          <path d="M-7 -15 Q5 -32 17 -15" fill="#166835"/>
        </g>
        <!-- Rumah customer di kanan -->
        <g transform="translate(300,100)">
          <polygon points="0,-30 30,-5 -30,-5" fill="#1e8c45" opacity=".7"/>
          <rect x="-20" y="-5" width="40" height="30" rx="2" fill="white" opacity=".8"/>
          <rect x="-8" y="5" width="16" height="20" rx="2" fill="#e8f4fd"/>
          <rect x="-18" y="2" width="10" height="8" rx="1" fill="#e8f4fd"/>
          <!-- Pin lokasi -->
          <text x="0" y="-38" text-anchor="middle" font-size="18">📍</text>
        </g>
        <!-- Titik-titik jalur -->
        <circle cx="240" cy="120" r="3" fill="var(--green)" opacity=".5"/>
        <circle cx="260" cy="115" r="3" fill="var(--green)" opacity=".5"/>
        <circle cx="280" cy="112" r="3" fill="var(--green)" opacity=".5"/>
      </svg>
      <!-- Bubble ETA -->
      <div class="kh-eta-bubble">
        <span class="kh-eta-label">Estimasi</span>
        <span class="kh-eta-val" id="khEtaVal">–</span>
        <span class="kh-eta-unit">menit</span>
        <span class="kh-status-label" id="khStatusLabel">Menuju lokasimu</span>
      </div>
    </div>

    <div class="kh-body">
      <div class="kh-title" id="khTitle">Kurir sedang menuju lokasimu</div>
      <div class="kh-sub" id="khSub">Cucianmu akan segera dijemput</div>

      <div class="kh-kurir-row">
        <div class="kh-avatar" id="khAvatar">🧑</div>
        <div class="kh-kurir-info">
          <div class="kh-kurir-name" id="khNama">–</div>
          <div class="kh-kurir-veh" id="khVeh">–</div>
          <span class="kh-plat" id="khPlat">–</span>
        </div>
      </div>

      <div class="kh-actions">
        <a class="kh-btn call" id="khCall" href="#">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.4 2 2 0 0 1 3.6 1.22h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 8.8a16 16 0 0 0 6.29 6.29l.95-.95a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
          Hubungi Kurir
        </a>
      </div>
    </div>
  </div>

  <!-- STATUS CARD -->
  <div class="status-card">
    <div class="status-icon-big" id="statusIcon"><?php echo $cur_meta['icon']; ?></div>
    <div class="status-label" id="statusLabel"><?php echo $cur_meta['label']; ?></div>
    <div class="status-kode"><?php echo htmlspecialchars($pesanan['kode_pesanan']); ?></div>
    <div class="status-badge" id="statusBadge"
      style="background:<?php echo $cur_meta['color']; ?>">
      <?php echo htmlspecialchars($pesanan['status_pesanan']); ?>
    </div>
  </div>

  <!-- MAP (hanya tampil saat kurir bergerak) -->
  <div class="map-card" id="mapCard" style="<?php echo $map_active ? '' : 'display:none'; ?>">
    <div class="map-card-head">
      <h4><span class="live-dot"></span> Live Tracking Kurir</h4>
      <span class="map-updated" id="mapUpdated">–</span>
    </div>
    <div id="trackMap"></div>
  </div>

  <!-- KURIR CARD (muncul kalau kurir sudah ditugaskan) -->
  <div id="kurirCard" style="display:none">
    <div class="kurir-card">
      <div class="kurir-head">
        <div class="kurir-avatar" id="kurirAvatar">🧑</div>
        <div>
          <div class="kurir-name" id="kurirName">–</div>
          <div class="kurir-veh" id="kurirVeh">–</div>
          <span class="kurir-plat" id="kurirPlat">–</span>
        </div>
      </div>
      <div class="kurir-actions">
        <a class="kurir-btn call" id="kurirCall" href="#">
          📞 Hubungi Kurir
        </a>
      </div>
    </div>
  </div>

  <!-- TIMELINE -->
  <div class="timeline">
    <h4>📋 Riwayat Status</h4>
    <div id="timelineWrap">
      <div style="text-align:center;color:var(--gray-5);font-size:13px;padding:20px">
        Memuat timeline...
      </div>
    </div>
  </div>

  <!-- RATING (muncul setelah SELESAI, belum dirating) -->
  <div id="ratingPrompt" style="display:none;margin-bottom:14px">
    <div style="background:var(--white);border-radius:var(--radius);
      padding:18px;text-align:center">
      <div style="font-size:36px;margin-bottom:8px">⭐</div>
      <div style="font-size:15px;font-weight:800;margin-bottom:4px">Bagaimana pengalamanmu?</div>
      <div style="font-size:13px;color:var(--gray-5);margin-bottom:14px">
        Beri rating untuk layanan ini
      </div>
      <button onclick="openRating()"
        style="background:var(--green);color:white;border:none;
        border-radius:10px;padding:12px 28px;font-family:var(--font);
        font-size:14px;font-weight:800;cursor:pointer">
        Beri Rating
      </button>
    </div>
  </div>

</div><!-- end panel-status -->

<!-- ═══════════════════════════════════════════ -->
<!-- PANEL: DETAIL -->
<!-- ═══════════════════════════════════════════ -->
<div class="panel" id="panel-detail">

  <!-- Info pesanan -->
  <div class="detail-card">
    <div class="detail-head">🧾 Info Pesanan</div>
    <div class="detail-row">
      <span>Kode Pesanan</span>
      <span><?php echo htmlspecialchars($pesanan['kode_pesanan']); ?></span>
    </div>
    <div class="detail-row">
      <span>Laundry</span>
      <span><?php echo htmlspecialchars($pesanan['toko_nama']); ?></span>
    </div>
    <div class="detail-row">
      <span>Sesi Jemput</span>
      <span>
        <?php echo $pesanan['sesi_jemput'] === 'PAGI' ? '🌅 Pagi (09:00)' : '🌇 Sore (15:00)'; ?>
        · <?php echo date('d M Y', strtotime($pesanan['tanggal_jemput'])); ?>
      </span>
    </div>
    <div class="detail-row">
      <span>Alamat</span>
      <span><?php echo htmlspecialchars($pesanan['alamat_lengkap']); ?></span>
    </div>
    <div class="detail-row">
      <span>Pembayaran</span>
      <span><?php
        $pay_label = ['CASH'=>'💵 Cash','EWALLET'=>'📱 E-Wallet','BANK'=>'🏦 Transfer Bank'];
        echo $pay_label[$pesanan['metode_bayar']] ?? $pesanan['metode_bayar'];
      ?></span>
    </div>
    <div class="detail-row">
      <span>Status Bayar</span>
      <span style="color:<?php echo $pesanan['status_bayar']==='LUNAS'?'var(--green)':'var(--orange)'; ?>">
        <?php echo $pesanan['status_bayar']==='LUNAS' ? '✅ Lunas' : '⏳ Belum Lunas'; ?>
      </span>
    </div>
    <?php if (!empty($pesanan['catatan_customer'])): ?>
    <div class="detail-row">
      <span>Catatan</span>
      <span><?php echo htmlspecialchars($pesanan['catatan_customer']); ?></span>
    </div>
    <?php endif; ?>
  </div>

  <!-- Item yang dipesan -->
  <div class="detail-card">
    <div class="detail-head">🧺 Item Cucian</div>
    <?php foreach ($items as $it):
      $jenis_tag = '';
      if ($it['jenis_cuci'] === 'LIPAT')   $jenis_tag = '<span style="font-size:10px;font-weight:700;padding:1px 7px;border-radius:20px;background:#e3f5ec;color:#166835">Cuci Lipat</span> ';
      if ($it['jenis_cuci'] === 'SETRIKA') $jenis_tag = '<span style="font-size:10px;font-weight:700;padding:1px 7px;border-radius:20px;background:#fff3e0;color:#b45309">Cuci Setrika</span> ';
      $pen_map = ['reguler'=>'Reguler','sensitif'=>'Bahan Sensitif','aksesoris'=>'Ada Aksesoris','tebal'=>'Bahan Tebal','levis'=>'Levis/Denim','auto'=>'Penanganan Otomatis'];
    ?>
    <div class="item-sub-row">
      <div>
        <div class="isn"><?php echo htmlspecialchars($it['nama_item']); ?> ×<?php echo $it['jumlah']; ?></div>
        <div class="iss">
          <?php echo $jenis_tag; ?>
          <?php echo $pen_map[$it['penanganan']] ?? $it['penanganan']; ?>
          <?php if ($it['catatan']): ?> · <?php echo htmlspecialchars($it['catatan']); ?><?php endif; ?>
        </div>
      </div>
      <div class="isp">Rp <?php echo number_format($it['subtotal'],0,',','.'); ?></div>
    </div>
    <?php endforeach; ?>
    <!-- Total -->
    <div class="detail-row detail-total" style="margin-top:4px">
      <span>Subtotal</span><span>Rp <?php echo number_format($pesanan['subtotal'],0,',','.'); ?></span>
    </div>
    <div class="detail-row">
      <span>Ongkir</span><span>Rp <?php echo number_format($pesanan['ongkir'],0,',','.'); ?></span>
    </div>
    <div class="detail-row detail-total">
      <span>Total</span><span>Rp <?php echo number_format($pesanan['total'],0,',','.'); ?></span>
    </div>
  </div>

</div><!-- end panel-detail -->

<!-- BOTTOM NAV -->
<nav class="bottom-nav">
  <a href="home.php" class="nav-item">
    <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
    HOME
  </a>
  <a href="status.php" class="nav-item active">
    <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="12" cy="12" r="4"/></svg>
    STATUS
  </a>
  <a href="profil.php" class="nav-item">
    <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
    PROFIL
  </a>
</nav>

<!-- RATING MODAL -->
<div class="rating-ov" id="ratingOv">
  <div class="rating-sheet">
    <h3>Beri Penilaian</h3>
    <p>Seberapa puas kamu dengan layanan ini?</p>

    <div class="rating-label">⭐ Laundry</div>
    <div class="star-row" id="starsLaundry">
      <span class="star lit" data-v="1" onclick="setStars('laundry',1)">⭐</span>
      <span class="star lit" data-v="2" onclick="setStars('laundry',2)">⭐</span>
      <span class="star lit" data-v="3" onclick="setStars('laundry',3)">⭐</span>
      <span class="star lit" data-v="4" onclick="setStars('laundry',4)">⭐</span>
      <span class="star lit" data-v="5" onclick="setStars('laundry',5)">⭐</span>
    </div>
    <textarea class="rating-textarea" id="ulasanLaundry" rows="2"
      placeholder="Ceritakan pengalamanmu..."></textarea>

    <div class="rating-label" style="margin-top:16px">🛵 Kurir</div>
    <div class="star-row" id="starsKurir">
      <span class="star lit" data-v="1" onclick="setStars('kurir',1)">⭐</span>
      <span class="star lit" data-v="2" onclick="setStars('kurir',2)">⭐</span>
      <span class="star lit" data-v="3" onclick="setStars('kurir',3)">⭐</span>
      <span class="star lit" data-v="4" onclick="setStars('kurir',4)">⭐</span>
      <span class="star lit" data-v="5" onclick="setStars('kurir',5)">⭐</span>
    </div>
    <textarea class="rating-textarea" id="ulasanKurir" rows="2"
      placeholder="Ceritakan pengalamanmu..."></textarea>

    <button class="rating-submit" onclick="submitRating()">Kirim Penilaian ⭐</button>
  </div>
</div>

<!-- Leaflet JS -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
/* ── KONSTANTA ────────────────────────────── */
const PESANAN_ID   = <?php echo $pesanan_id; ?>;
const ADDR_LAT     = <?php echo json_encode($pesanan['addr_lat']); ?>;
const ADDR_LNG     = <?php echo json_encode($pesanan['addr_lng']); ?>;
const USER_ID      = <?php echo $user_id; ?>;
let   TIPE_TRACKING = '<?php echo $tipe_tracking; ?>';

/* ── STATE ────────────────────────────────── */
let ratingLaundry = 5, ratingKurir = 5;
let map = null, kurirMarker = null, addrMarker = null;
let mapInited = false;
let curStatus = '<?php echo $pesanan['status_pesanan']; ?>';

/* Status yang butuh map aktif */
const MAP_STATUSES = ['DIJEMPUT','TIBA_DI_CUSTOMER','MENUJU_LAUNDRY','DIANTAR'];

/* ── TAB SWITCH ───────────────────────────── */
function switchTab(name) {
  ['status','detail'].forEach(t => {
    document.getElementById('tab-' + t).classList.toggle('active', t === name);
    document.getElementById('panel-' + t).classList.toggle('active', t === name);
  });
  if (name === 'status' && MAP_STATUSES.includes(curStatus)) {
    setTimeout(() => { if (map) map.invalidateSize(); }, 100);
  }
}

/* ── MAP INIT ─────────────────────────────── */
function initMap() {
  if (mapInited) return;
  mapInited = true;

  map = L.map('trackMap', { zoomControl: false, attributionControl: false });
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19
  }).addTo(map);

  // Marker alamat customer
  if (ADDR_LAT && ADDR_LNG) {
    const icon = L.divIcon({
      html: '<div style="font-size:24px;line-height:1">📍</div>',
      className: '', iconAnchor: [12, 24],
    });
    addrMarker = L.marker([ADDR_LAT, ADDR_LNG], {icon})
      .addTo(map)
      .bindPopup('Lokasi Kamu');
    map.setView([ADDR_LAT, ADDR_LNG], 15);
  }
}

function updateKurirMarker(lat, lng, updatedAt) {
  if (!map) return;
  const icon = L.divIcon({
    html: '<div style="font-size:28px;line-height:1">🛵</div>',
    className: '', iconAnchor: [14, 28],
  });
  if (kurirMarker) {
    kurirMarker.setLatLng([lat, lng]);
  } else {
    kurirMarker = L.marker([lat, lng], {icon}).addTo(map).bindPopup('Kurir');
  }
  document.getElementById('mapUpdated').textContent = 'Update: ' + updatedAt;
  // Fit bounds antara kurir dan customer
  if (addrMarker) {
    map.fitBounds([kurirMarker.getLatLng(), addrMarker.getLatLng()], {padding:[30,30]});
  } else {
    map.setView([lat, lng], 15);
  }
}

/* ── POLLING STATUS (setiap 5 detik) ─────── */
function pollStatus() {
  fetch('../ajax/get_status.php?id=' + PESANAN_ID)
    .then(r => r.json())
    .then(res => {
      if (!res.ok) return;
      curStatus = res.status;
      updateStatusUI(res);
    })
    .catch(() => {});
}


/* ── KURIR HERO UPDATE ───────────────────────── */
const KURIR_HERO_STATUSES = ['DIJEMPUT','TIBA_DI_CUSTOMER','MENUJU_LAUNDRY','DIANTAR'];

const KURIR_HERO_TEXT = {
  DIJEMPUT        : { title:'Kurir sedang menuju lokasimu 🛵',  sub:'Siapkan cucianmu, kurir akan segera tiba!', statusLabel:'Menuju lokasimu', eta:'10–20' },
  TIBA_DI_CUSTOMER: { title:'Kurir sudah tiba! 📍',              sub:'Kurir menunggu di depan lokasimu.',         statusLabel:'Sudah tiba',       eta:'–' },
  MENUJU_LAUNDRY  : { title:'Cucian dalam perjalanan ke laundry', sub:'Cucianmu sedang dibawa ke laundry.',       statusLabel:'Menuju laundry',   eta:'10–20' },
  DIANTAR         : { title:'Cucianmu sedang diantar 🛵',         sub:'Kurir sedang mengantar cucianmu ke rumah.',statusLabel:'Menuju lokasimu',  eta:'10–20' },
};

function updateKurirHero(res) {
  const hero = document.getElementById('kurirHero');
  const showHero = KURIR_HERO_STATUSES.includes(res.status);
  hero.style.display = showHero ? 'block' : 'none';
  if (!showHero) return;

  const txt = KURIR_HERO_TEXT[res.status] || KURIR_HERO_TEXT['DIJEMPUT'];
  document.getElementById('khTitle').textContent       = txt.title;
  document.getElementById('khSub').textContent         = txt.sub;
  document.getElementById('khStatusLabel').textContent = txt.statusLabel;
  document.getElementById('khEtaVal').textContent      = txt.eta;

  // Isi data kurir
  const kurir = res.status === 'DIANTAR' ? res.antar : res.jemput;
  if (kurir && kurir.kurir_nama) {
    document.getElementById('khNama').textContent = kurir.kurir_nama;
    document.getElementById('khVeh').textContent  = kurir.kendaraan || '–';
    document.getElementById('khPlat').textContent = kurir.plat_nomor || '–';
    const callEl = document.getElementById('khCall');
    if (kurir.kurir_hp) callEl.href = 'tel:' + kurir.kurir_hp;
    const av = document.getElementById('khAvatar');
    if (kurir.kurir_foto) {
      av.innerHTML = `<img src="../${kurir.kurir_foto}" style="width:52px;height:52px;border-radius:50%;object-fit:cover">`;
    } else {
      av.textContent = '🧑';
    }
  }
}

function updateStatusUI(res) {
  updateKurirHero(res);

  /* Status card */
  document.getElementById('statusIcon').textContent  = res.status_icon;
  document.getElementById('statusLabel').textContent = res.status_label;
  document.getElementById('statusBadge').textContent = res.status;
  document.getElementById('statusBadge').style.background = res.status_color;

  /* Map */
  const mapCard = document.getElementById('mapCard');
  const needMap = MAP_STATUSES.includes(res.status);
  mapCard.style.display = needMap ? 'block' : 'none';
  if (needMap) {
    initMap();
    TIPE_TRACKING = res.status === 'DIANTAR' ? 'ANTAR' : 'JEMPUT';
  }

  /* Kurir card */
  const kurir = res.status === 'DIANTAR' ? res.antar : res.jemput;
  const kurirCard = document.getElementById('kurirCard');
  if (kurir && kurir.kurir_nama) {
    kurirCard.style.display = 'block';
    document.getElementById('kurirName').textContent = kurir.kurir_nama;
    document.getElementById('kurirVeh').textContent  = kurir.kendaraan || '–';
    document.getElementById('kurirPlat').textContent = kurir.plat_nomor || '–';
    const callEl = document.getElementById('kurirCall');
    if (kurir.kurir_hp) callEl.href = 'tel:' + kurir.kurir_hp;
    // Avatar
    const av = document.getElementById('kurirAvatar');
    if (kurir.kurir_foto) {
      av.innerHTML = `<img src="../${kurir.kurir_foto}" style="width:52px;height:52px;border-radius:50%;object-fit:cover">`;
    }
  } else {
    kurirCard.style.display = 'none';
  }

  /* Timeline */
  renderTimeline(res.log);

  /* Rating prompt */
  if (res.status === 'SELESAI' && !res.sudah_rating) {
    document.getElementById('ratingPrompt').style.display = 'block';
  }
}

function renderTimeline(log) {
  const wrap = document.getElementById('timelineWrap');
  if (!log || !log.length) { wrap.innerHTML = '<p style="color:var(--gray-5);font-size:13px">Belum ada log.</p>'; return; }
  let html = '';
  log.forEach((item, i) => {
    const isLast    = i === log.length - 1;
    const dotClass  = isLast ? 'tl-dot current' : 'tl-dot done';
    const lineClass = isLast ? 'tl-line' : 'tl-line done';
    html += `<div class="tl-item">
      <div class="tl-left">
        <div class="${dotClass}" style="border-color:${item.color};background:${isLast?item.color:'var(--green-l)'}">${item.icon}</div>
        ${!isLast ? `<div class="${lineClass}"></div>` : ''}
      </div>
      <div class="tl-right">
        <div class="tl-title">${item.label}</div>
        ${item.keterangan ? `<div class="tl-note">${item.keterangan}</div>` : ''}
        <div class="tl-time">${item.waktu}${item.oleh ? ' · oleh ' + item.oleh : ''}</div>
      </div>
    </div>`;
  });
  wrap.innerHTML = html;
}

/* ── POLLING LOKASI KURIR (setiap 3 detik) ── */
function pollKurirLocation() {
  if (!MAP_STATUSES.includes(curStatus)) return;
  fetch(`../ajax/get_kurir_location.php?id=${PESANAN_ID}&tipe=${TIPE_TRACKING}`)
    .then(r => r.json())
    .then(res => {
      if (res.ok) updateKurirMarker(res.lat, res.lng, res.updated_at);
    })
    .catch(() => {});
}

/* ── RATING ───────────────────────────────── */
function openRating() {
  document.getElementById('ratingOv').classList.add('open');
}
function setStars(type, val) {
  if (type === 'laundry') ratingLaundry = val;
  else ratingKurir = val;
  const stars = document.querySelectorAll('#stars' + (type==='laundry'?'Laundry':'Kurir') + ' .star');
  stars.forEach((s, i) => s.classList.toggle('lit', i < val));
}
function submitRating() {
  const payload = {
    pesanan_id    : PESANAN_ID,
    rating_laundry: ratingLaundry,
    ulasan_laundry: document.getElementById('ulasanLaundry').value.trim(),
    rating_kurir  : ratingKurir,
    ulasan_kurir  : document.getElementById('ulasanKurir').value.trim(),
  };
  fetch('../ajax/save_rating.php', {
    method:'POST', headers:{'Content-Type':'application/json'},
    body: JSON.stringify(payload),
  })
  .then(r => r.json())
  .then(res => {
    if (res.ok) {
      document.getElementById('ratingOv').classList.remove('open');
      document.getElementById('ratingPrompt').style.display = 'none';
      alert('Terima kasih atas penilaianmu! ⭐');
    }
  });
}

/* ── START POLLING ────────────────────────── */
pollStatus();      // langsung
setInterval(pollStatus,        5000);
setInterval(pollKurirLocation, 3000);

/* ── INIT MAP KALAU SUDAH AKTIF ─────────── */
if (<?php echo $map_active ? 'true' : 'false'; ?>) {
  initMap();
}
</script>
</body>
</html>