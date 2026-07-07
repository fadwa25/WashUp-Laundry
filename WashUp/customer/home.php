<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php"); exit;
}
if ($_SESSION['role'] !== 'CUSTOMER') {
    header("Location: ../index.php"); exit;
}

$user_id  = (int)$_SESSION['user_id'];
$username = $_SESSION['nama'] ?? $_SESSION['email'];

// Ambil data toko yang buka
$stmt = $pdo->query("
    SELECT t.*,
           COUNT(DISTINCT l.id) AS jumlah_layanan
    FROM laundry_toko t
    LEFT JOIN laundry_layanan l ON l.toko_id = t.id AND l.aktif = 1
    WHERE t.status = 'BUKA'
    GROUP BY t.id
    ORDER BY t.rating DESC, t.id DESC
");
$laundry_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ambil pesanan aktif customer
$stmt = $pdo->prepare("
    SELECT p.id, p.kode_pesanan, p.status_pesanan, t.nama AS toko_nama
    FROM washup_pesanan p
    JOIN laundry_toko t ON t.id = p.toko_id
    WHERE p.customer_id = ?
      AND p.status_pesanan NOT IN ('SELESAI','DIBATALKAN')
    ORDER BY p.created_at DESC
    LIMIT 1
");
$stmt->execute([$user_id]);
$pesanan_aktif = $stmt->fetch();

$status_label = [
    'MENUNGGU_KONFIRMASI' => 'Menunggu konfirmasi',
    'DIKONFIRMASI'        => 'Dikonfirmasi laundry',
    'MENUNGGU_JEMPUT'     => 'Menunggu kurir jemput',
    'DIJEMPUT'            => 'Kurir sedang menjemput',
    'TIBA_DI_CUSTOMER'    => 'Kurir tiba di lokasimu',
    'MENUJU_LAUNDRY'      => 'Cucian menuju laundry',
    'DIPROSES'            => 'Sedang dicuci',
    'SELESAI_CUCI'        => 'Cucian selesai',
    'MENUNGGU_ANTAR'      => 'Menunggu kurir antar',
    'DIANTAR'             => 'Kurir sedang mengantarkan',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>WashUp – Home</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --blue:#1a6bbf;
  --blue-d:#155299;
  --blue-l:#4a9de0;
  --blue-hero-start:#1a5fa8;
  --blue-hero-end:#4da6e8;
  --green:#16a34a;
  --green-l:#dcfce7;
  --green-d:#15803d;
  --orange:#f57c00;
  --orange-l:#fff3e0;
  --gray-0:#f8f9fc;
  --gray-1:#f1f3f6;
  --gray-2:#e4e8ef;
  --gray-3:#d1d7e0;
  --gray-4:#94a3b8;
  --gray-5:#64748b;
  --ink:#1e293b;
  --white:#fff;
  --font:'Plus Jakarta Sans',sans-serif;
  --sidebar:240px;
  --topbar-h:64px;
}

html{scroll-behavior:smooth}
body{
  font-family:var(--font);
  background:var(--gray-0);
  color:var(--ink);
  min-height:100vh;
  display:flex;
  flex-direction:column;
}

/* ══════════════════════════════════════
   TOP NAVIGATION BAR
══════════════════════════════════════ */
.topbar{
  position:fixed;top:0;left:0;right:0;z-index:300;
  height:var(--topbar-h);
  background:white;
  border-bottom:1px solid var(--gray-2);
  display:flex;align-items:center;
  padding:0 28px;
  gap:20px;
  box-shadow:0 1px 8px rgba(0,0,0,.06);
}

.logo{display:flex;align-items:center;gap:10px;text-decoration:none}
.logo-text{font-size:18px;font-weight:800;color:var(--ink);letter-spacing:-.4px}
.logo-text span{color:var(--blue)}

.topbar-right{display:flex;align-items:center;gap:12px;margin-left:auto}

.notif-btn{
  width:38px;height:38px;border-radius:10px;
  background:var(--gray-0);border:1.5px solid var(--gray-2);
  display:flex;align-items:center;justify-content:center;
  cursor:pointer;position:relative;transition:all .2s;
}
.notif-btn:hover{background:var(--gray-1);border-color:var(--gray-3)}
.notif-btn svg{width:18px;height:18px;stroke:var(--gray-5);fill:none;
  stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.notif-badge{
  position:absolute;top:6px;right:6px;
  width:7px;height:7px;border-radius:50%;
  background:#ef4444;border:1.5px solid white;
}

.user-chip{
  display:flex;align-items:center;gap:8px;
  padding:6px 12px 6px 6px;
  background:var(--gray-0);border:1.5px solid var(--gray-2);
  border-radius:10px;cursor:pointer;transition:all .2s;
  font-size:13px;font-weight:700;color:var(--ink);
}
.user-chip:hover{background:var(--gray-1)}
.user-avatar{
  width:28px;height:28px;border-radius:8px;
  background:linear-gradient(135deg,var(--blue),var(--blue-l));
  display:flex;align-items:center;justify-content:center;
  font-size:12px;font-weight:800;color:white;
}
.user-role-dot{
  width:8px;height:8px;border-radius:50%;
  background:#22c55e;
  box-shadow:0 0 0 2px #dcfce7;
}

/* ══════════════════════════════════════
   LAYOUT WRAPPER
══════════════════════════════════════ */
.layout{
  margin-top:var(--topbar-h);
  display:flex;
  flex:1;
}

/* ══════════════════════════════════════
   SIDEBAR NAV
══════════════════════════════════════ */
.sidebar{
  width:var(--sidebar);
  flex-shrink:0;
  position:fixed;
  top:var(--topbar-h);
  left:0;
  bottom:0;
  background:white;
  border-right:1px solid var(--gray-2);
  padding:24px 12px;
  display:flex;flex-direction:column;gap:4px;
  overflow-y:auto;
}

.nav-item{
  display:flex;align-items:center;gap:10px;
  padding:10px 14px;border-radius:10px;
  text-decoration:none;font-size:13.5px;font-weight:600;
  color:var(--gray-5);transition:all .2s;
}
.nav-item svg{width:19px;height:19px;stroke:currentColor;fill:none;
  stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;flex-shrink:0}
.nav-item:hover{background:var(--gray-0);color:var(--ink)}
.nav-item.active{background:rgba(26,107,191,.09);color:var(--blue);font-weight:700}
.nav-item.active svg{stroke:var(--blue)}

.nav-label{
  font-size:10px;font-weight:800;color:var(--gray-4);
  padding:16px 14px 6px;letter-spacing:.08em;text-transform:uppercase;
}

/* ══════════════════════════════════════
   MAIN CONTENT
══════════════════════════════════════ */
.main{
  margin-left:var(--sidebar);
  flex:1;
  min-width:0;
  display:flex;flex-direction:column;
}

/* ── HERO BANNER ── */
.hero-banner{
  background:linear-gradient(135deg, var(--blue-hero-start) 0%, #1e7ec8 50%, var(--blue-hero-end) 100%);
  padding:48px 48px 52px;
  position:relative;overflow:hidden;
}
.hero-banner::before{
  content:'';position:absolute;inset:0;
  background:
    radial-gradient(ellipse at 80% 50%,rgba(255,255,255,.08) 0%,transparent 60%),
    radial-gradient(ellipse at 20% 80%,rgba(0,0,0,.08) 0%,transparent 50%);
}
.hero-banner::after{
  content:'';
  position:absolute;right:-60px;top:-60px;
  width:320px;height:320px;
  border-radius:50%;
  background:rgba(255,255,255,.06);
}
.hero-deco{
  position:absolute;right:120px;bottom:-40px;
  width:200px;height:200px;border-radius:50%;
  background:rgba(255,255,255,.04);
}

.hero-inner{position:relative;z-index:1;max-width:600px;}
.hero-greeting{
  font-size:14px;font-weight:600;
  color:rgba(255,255,255,.75);
  margin-bottom:6px;
}
.hero-title{
  font-size:28px;font-weight:800;color:white;
  line-height:1.25;margin-bottom:10px;
  letter-spacing:-.5px;
}
.hero-subtitle{
  font-size:14px;color:rgba(255,255,255,.82);
  line-height:1.6;margin-bottom:28px;
  max-width:440px;
}

/* ── HERO SEARCH ── */
.hero-search{
  display:flex;align-items:center;gap:12px;
  background:white;border-radius:14px;
  padding:14px 20px;max-width:520px;
  box-shadow:0 8px 32px rgba(0,0,0,.18);
}
.hero-search svg{width:18px;height:18px;stroke:var(--gray-4);fill:none;
  stroke-width:2;stroke-linecap:round;flex-shrink:0}
.hero-search input{
  border:none;outline:none;font-family:var(--font);
  font-size:14.5px;color:var(--ink);flex:1;background:none;
}
.hero-search input::placeholder{color:var(--gray-4)}

/* ── BUBBLE ANIMATION ── */
.bub{
  position:absolute;
  border-radius:50%;
  border:1.5px solid rgba(255, 255, 255, .35);
  background:transparent;
  animation:rise linear infinite;
  pointer-events:none;
}
@keyframes rise{
  0%  {transform:translateY(0);opacity:0}
  8%  {opacity:.9}
  92% {opacity:.4}
  100%{transform:translateY(-280px);opacity:0}
}

/* ── STATS BAR ── */
.stats-bar{
  background:white;border-bottom:1px solid var(--gray-2);
  padding:16px 48px;
  display:flex;align-items:center;gap:32px;
}
.stat-item{display:flex;align-items:center;gap:10px}
.stat-icon{
  width:36px;height:36px;border-radius:9px;
  display:flex;align-items:center;justify-content:center;
  font-size:17px;flex-shrink:0;
}
.stat-icon.blue{background:rgba(26,107,191,.1)}
.stat-icon.green{background:var(--green-l)}
.stat-icon.orange{background:var(--orange-l)}
.stat-num{font-size:18px;font-weight:800;color:var(--ink)}
.stat-desc{font-size:11px;color:var(--gray-5);margin-top:1px}
.stat-divider{width:1px;height:36px;background:var(--gray-2)}

/* ── ACTIVE ORDER BANNER ── */
.aob-wrap{padding:24px 48px 0}
.active-order-banner{
  background:white;border-radius:14px;
  border:1.5px solid var(--blue-l);
  overflow:hidden;
  box-shadow:0 2px 12px rgba(26,107,191,.1);
}
.aob-inner{
  display:flex;align-items:center;gap:14px;padding:16px 20px;
  cursor:pointer;transition:background .15s;
}
.aob-inner:hover{background:rgba(26,107,191,.03)}
.aob-icon{
  width:44px;height:44px;border-radius:12px;
  background:rgba(26,107,191,.1);
  display:flex;align-items:center;justify-content:center;
  font-size:22px;flex-shrink:0;
}
.aob-label{
  font-size:10px;font-weight:800;color:var(--blue);
  letter-spacing:.06em;text-transform:uppercase;margin-bottom:2px;
}
.aob-title{font-size:14px;font-weight:700;color:var(--ink)}
.aob-sub{font-size:12px;color:var(--gray-5);margin-top:2px}
.aob-status{
  margin-left:auto;display:flex;align-items:center;gap:8px;
  font-size:12px;font-weight:700;color:var(--green);
  background:var(--green-l);padding:6px 14px;border-radius:20px;
  flex-shrink:0;white-space:nowrap;
}
.status-dot{
  width:7px;height:7px;border-radius:50%;background:var(--green);
  animation:blink 1.2s ease-in-out infinite;
}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.2}}
.aob-arrow{
  font-size:20px;color:var(--gray-3);margin-left:12px;flex-shrink:0;
}

/* ── SECTION ── */
.content-area{padding:24px 48px 40px}
.sec-head{
  display:flex;align-items:center;justify-content:space-between;
  margin-bottom:18px;
}
.sec-title{font-size:16px;font-weight:800;color:var(--ink)}
.sec-meta{display:flex;align-items:center;gap:10px}
.sec-count{
  font-size:12px;font-weight:600;color:var(--gray-5);
  background:var(--gray-1);padding:4px 12px;border-radius:20px;
}

/* ── GRID TOKO ── */
.toko-grid{
  display:grid;
  grid-template-columns:repeat(auto-fill,minmax(300px,1fr));
  gap:18px;
}

.toko-card{
  background:white;border-radius:16px;overflow:hidden;
  cursor:pointer;text-decoration:none;color:inherit;
  display:flex;flex-direction:column;
  border:1.5px solid var(--gray-2);
  transition:transform .2s,box-shadow .2s,border-color .2s;
}
.toko-card:hover{
  transform:translateY(-3px);
  box-shadow:0 8px 28px rgba(0,0,0,.1);
  border-color:var(--gray-3);
}

.toko-banner{position:relative;height:140px;overflow:hidden;background:var(--gray-1)}
.toko-banner img{width:100%;height:100%;object-fit:cover;transition:transform .35s}
.toko-card:hover .toko-banner img{transform:scale(1.05)}
.toko-banner-overlay{
  position:absolute;inset:0;
  background:linear-gradient(to bottom,transparent 35%,rgba(0,0,0,.5));
}
.toko-badge-wrap{
  position:absolute;top:10px;left:12px;
  display:flex;gap:6px;
}
.toko-badge{
  font-size:10px;font-weight:800;padding:3px 10px;
  border-radius:20px;backdrop-filter:blur(6px);
}
.badge-buka{background:rgba(22,163,74,.85);color:white}
.badge-express{background:rgba(245,124,0,.9);color:white}
.badge-rating{
  position:absolute;top:10px;right:12px;
  background:rgba(0,0,0,.55);color:white;
  font-size:11px;font-weight:800;
  padding:3px 10px;border-radius:20px;backdrop-filter:blur(6px);
  display:flex;align-items:center;gap:3px;
}

.toko-info{padding:14px 16px;flex:1}
.toko-name{
  font-size:14.5px;font-weight:800;margin-bottom:5px;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
}
.toko-addr{
  font-size:12px;color:var(--gray-5);margin-bottom:10px;
  display:flex;align-items:flex-start;gap:4px;line-height:1.45;
}
.toko-addr svg{width:12px;height:12px;stroke:var(--gray-4);fill:none;
  stroke-width:2;flex-shrink:0;margin-top:1.5px}
.toko-meta{display:flex;gap:6px;flex-wrap:wrap}
.meta-chip{
  display:inline-flex;align-items:center;gap:4px;
  font-size:11px;font-weight:600;padding:4px 10px;border-radius:20px;
  background:var(--gray-1);color:var(--gray-5);
}
.meta-chip.green{background:var(--green-l);color:var(--green-d)}
.meta-chip svg{width:11px;height:11px;stroke:currentColor;fill:none;
  stroke-width:2;stroke-linecap:round}

.toko-cta{
  display:flex;align-items:center;justify-content:space-between;
  padding:11px 16px;border-top:1px solid var(--gray-1);
  background:var(--gray-0);
}
.toko-cta-left{font-size:11.5px;color:var(--gray-5)}
.toko-cta-left strong{color:var(--blue);font-weight:800;font-size:13px}
.toko-cta-btn{
  background:var(--blue);color:white;border:none;
  border-radius:8px;padding:8px 14px;font-family:var(--font);
  font-size:12px;font-weight:700;cursor:pointer;
  display:flex;align-items:center;gap:5px;
  transition:background .2s,transform .1s;
}
.toko-cta-btn:hover{background:var(--blue-d);transform:scale(1.03)}

.empty-state{
  text-align:center;padding:80px 20px;color:var(--gray-4);
  grid-column:1/-1;
}
.empty-state .ei{font-size:56px;margin-bottom:14px}
.empty-state p{font-size:14px;line-height:1.6}

/* ══════════════════════════════════════
   RESPONSIVE
══════════════════════════════════════ */
@media(max-width:768px){
  :root{--sidebar:0px}
  .sidebar{display:none}
  .main{margin-left:0}
  .topbar-search{display:none}
  .hero-banner{padding:32px 20px 36px}
  .hero-title{font-size:20px}
  .stats-bar{padding:14px 20px;gap:16px;overflow-x:auto}
  .stat-divider{display:none}
  .aob-wrap{padding:16px 14px 0}
  .content-area{padding:16px 14px 40px}
  .toko-grid{grid-template-columns:1fr}
  .bottom-nav{display:flex}
}
@media(min-width:769px){
  .bottom-nav{display:none}
}

.bottom-nav{
  position:fixed;bottom:0;left:0;right:0;z-index:200;
  background:white;border-top:1px solid var(--gray-2);
}
.bottom-nav .nav-item{
  flex:1;flex-direction:column;align-items:center;
  padding:10px 0 14px;font-size:10px;font-weight:700;
  color:var(--gray-5);gap:4px;border-radius:0;
}
.bottom-nav .nav-item svg{width:22px;height:22px}
.bottom-nav .nav-item.active{color:var(--blue);background:none}
</style>
</head>
<body>

<!-- ══ TOP BAR ══ -->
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
    <button class="notif-btn" onclick="window.location.href='notif.php'" title="Notifikasi">
      <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      <div class="notif-badge"></div>
    </button>
    <div class="user-chip" onclick="window.location.href='profil.php'">
      <div class="user-avatar"><?php echo strtoupper(mb_substr($username,0,1)); ?></div>
      CUSTOMER
      <div class="user-role-dot"></div>
    </div>
  </div>
</header>

<!-- ══ LAYOUT ══ -->
<div class="layout">

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="nav-label">Menu</div>
    <a href="home.php" class="nav-item active">
      <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
      Beranda
    </a>
    <a href="status.php" class="nav-item">
      <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="12" cy="12" r="4"/></svg>
      Status Cucian
    </a>
    <a href="riwayat.php" class="nav-item">
      <svg viewBox="0 0 24 24"><polyline points="12 8 12 12 14 14"/><path d="M3.05 11a9 9 0 1 0 .5-4"/><polyline points="3 3 3 7 7 7"/></svg>
      Riwayat Pesanan
    </a>
    <div class="nav-label" style="margin-top:8px">Akun</div>
    <a href="profil.php" class="nav-item">
      <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      Profil Saya
    </a>
    <a href="notif.php" class="nav-item">
      <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      Notifikasi
    </a>
  </aside>

  <!-- MAIN -->
  <main class="main">

    <!-- HERO BANNER -->
    <section class="hero-banner" id="heroBanner">
      <div class="hero-deco"></div>
      <div class="hero-inner">
        <div class="hero-greeting">Halo,<?php echo htmlspecialchars($username); ?>!</div>
        <h1 class="hero-title">WashUp Siap membantumu</h1>
        <p class="hero-subtitle">
          Untuk pengalaman melakukan laundry yang mudah, terpantau, dan terpercaya.<br>
          Sekali klik cucianmu langsung beres!
        </p>
        <div class="hero-search">
          <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          <input type="text" id="searchInput" placeholder="Cari laundry ..." oninput="filterLaundry()">
        </div>
      </div>
    </section>

    <!-- BANNER PESANAN AKTIF -->
    <?php if ($pesanan_aktif): ?>
    <div class="aob-wrap">
      <div class="active-order-banner">
        <div class="aob-inner" onclick="window.location.href='newstatus.php?id=<?php echo $pesanan_aktif['id']; ?>'">
          <div class="aob-icon">🧺</div>
          <div>
            <div class="aob-label">Pesanan Aktif</div>
            <div class="aob-title"><?php echo htmlspecialchars($pesanan_aktif['toko_nama']); ?></div>
            <div class="aob-sub"><?php echo htmlspecialchars($pesanan_aktif['kode_pesanan']); ?></div>
          </div>
          <div class="aob-status">
            <div class="status-dot"></div>
            <?php echo $status_label[$pesanan_aktif['status_pesanan']] ?? $pesanan_aktif['status_pesanan']; ?>
          </div>
          <div class="aob-arrow">›</div>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- LIST TOKO -->
    <div class="content-area">
      <div class="sec-head">
        <div class="sec-title">Laundry Tersedia</div>
        <div class="sec-meta">
          <span class="sec-count" id="tokoCount"><?php echo count($laundry_list); ?> toko buka</span>
        </div>
      </div>

      <div class="toko-grid" id="tokoList">
        <?php if (empty($laundry_list)): ?>
          <div class="empty-state">
            <div class="ei">🧺</div>
            <p>Belum ada laundry tersedia<br>di sekitarmu saat ini.</p>
          </div>
        <?php else: ?>
          <?php foreach ($laundry_list as $t):
            $estimasi = $t['estimasi_min'] && $t['estimasi_max']
              ? $t['estimasi_min'] . '–' . $t['estimasi_max']
              : '24h–48h';
            $is_express = (strpos(strtolower($estimasi), '6h') !== false) || $t['estimasi_min'] === '6h';
            $foto = !empty($t['foto']) ? '../' . $t['foto'] : 'https://placehold.co/400x140/e4e8ef/94a3b8?text=' . urlencode($t['nama']);
          ?>
          <a class="toko-card"
             href="pesan.php?toko=<?php echo $t['id']; ?>"
             data-nama="<?php echo strtolower(htmlspecialchars($t['nama'])); ?>">

            <div class="toko-banner">
              <img src="<?php echo htmlspecialchars($foto); ?>"
                   alt="<?php echo htmlspecialchars($t['nama']); ?>"
                   onerror="this.src='https://placehold.co/400x140/e4e8ef/94a3b8?text=<?php echo urlencode($t['nama']); ?>'">
              <div class="toko-banner-overlay"></div>
              <div class="toko-badge-wrap">
                <span class="toko-badge badge-buka">● BUKA</span>
                <?php if ($is_express): ?>
                  <span class="toko-badge badge-express">⚡ EXPRESS</span>
                <?php endif; ?>
              </div>
              <div class="badge-rating">
                ★ <?php echo number_format($t['rating'], 1); ?>
              </div>
            </div>

            <div class="toko-info">
              <div class="toko-name"><?php echo htmlspecialchars($t['nama']); ?></div>
              <div class="toko-addr">
                <svg viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                <?php echo htmlspecialchars($t['alamat']); ?>
              </div>
              <div class="toko-meta">
                <span class="meta-chip green">
                  <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                  <?php echo htmlspecialchars($estimasi); ?>
                </span>
                <span class="meta-chip">
                  🧺 <?php echo (int)$t['jumlah_layanan']; ?> layanan
                </span>
                <?php if (!empty($t['jam_buka'])): ?>
                <span class="meta-chip">
                  🕐 <?php echo htmlspecialchars($t['jam_buka']); ?>
                </span>
                <?php endif; ?>
              </div>
            </div>

            <div class="toko-cta">
              <div class="toko-cta-left">
                Mulai dari <strong>Rp <?php
                  $stmt_harga = $pdo->prepare("SELECT MIN(harga) FROM laundry_layanan WHERE toko_id=? AND aktif=1");
                  $stmt_harga->execute([$t['id']]);
                  $min_harga = (int)$stmt_harga->fetchColumn();
                  echo number_format($min_harga, 0, ',', '.');
                ?>/pcs</strong>
              </div>
              <button class="toko-cta-btn">Pilih Layanan →</button>
            </div>
          </a>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

  </main>
</div>

<!-- BOTTOM NAV (mobile only) -->
<nav class="bottom-nav">
  <a href="home.php" class="nav-item active">
    <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
    HOME
  </a>
  <a href="status.php" class="nav-item">
    <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="12" cy="12" r="4"/></svg>
    STATUS
  </a>
  <a href="profil.php" class="nav-item">
    <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
    PROFIL
  </a>
</nav>

<script>
function filterLaundry() {
  const kw = document.getElementById('searchInput').value.toLowerCase().trim();
  const cards = document.querySelectorAll('.toko-card');
  let visible = 0;
  cards.forEach(c => {
    const nama = c.getAttribute('data-nama') || '';
    const show = !kw || nama.includes(kw);
    c.style.display = show ? '' : 'none';
    if (show) visible++;
  });
  document.getElementById('tokoCount').textContent = visible + ' toko buka';
}

// ── BUBBLE ANIMATION ──
(function () {
  const banner = document.getElementById('heroBanner');
  if (!banner) return;
  const sizes = [7, 10, 13, 17, 21, 9, 15, 19];
  const durs  = [6, 7, 8, 9, 10, 7.5, 8.5];

  function mkBub() {
    const b   = document.createElement('div');
    b.className = 'bub';
    const sz  = sizes[Math.floor(Math.random() * sizes.length)];
    const dur = durs[Math.floor(Math.random() * durs.length)];
    b.style.cssText =
      'width:'  + sz  + 'px;' +
      'height:' + sz  + 'px;' +
      'left:'   + (5 + Math.random() * 90) + '%;' +
      'bottom:-' + (sz + 2) + 'px;' +
      'animation-duration:' + dur + 's;' +
      'animation-delay:'    + (Math.random() * 4).toFixed(1) + 's;';
    banner.appendChild(b);
    setTimeout(function () { b.remove(); }, (dur + 4.5) * 1000);
  }

  for (var i = 0; i < 16; i++) setTimeout(mkBub, i * 220);
  setInterval(mkBub, 680);
})();
</script>

</body>
</html>