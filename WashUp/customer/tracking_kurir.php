<?php
/**
 * customer/tracking_kurir.php
 *
 * Halaman tracking KURIR — tampil langsung setelah pembayaran selesai.
 * Alur:
 *   1. Kurir dijadwalkan (MENUNGGU_JEMPUT) — kurir dalam shift belum berangkat
 *   2. Kurir berangkat (DIJEMPUT) — kurir menuju alamat customer
 *   3. Kurir tiba (TIBA_DI_CUSTOMER) — kurir di lokasi customer
 *   4. Cucian dibawa (MENUJU_LAUNDRY) — kurir membawa cucian ke laundry
 *   5. Selesai jemput (SAMPAI_LAUNDRY) — cucian tiba di laundry → lanjut ke tracking.php (status cucian)
 *
 * Polling:
 *   - Status kurir: tiap 5 detik
 *   - Lokasi GPS kurir: tiap 3 detik (aktif saat DIJEMPUT / MENUJU_LAUNDRY)
 *
 * GET params:
 *   id   = pesanan_id
 *   baru = 1  → tampilkan banner "pesanan berhasil dibuat"
 */

session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'CUSTOMER') {
    header('Location: ../index.php'); exit;
}

$user_id    = (int)$_SESSION['user_id'];
$pesanan_id = (int)($_GET['id'] ?? 0);
$is_baru    = isset($_GET['baru']);

if (!$pesanan_id) { header('Location: status.php'); exit; }

/* ── Data pesanan ── */
$stmt = $pdo->prepare("
    SELECT p.*,
           t.nama AS toko_nama, t.alamat AS toko_alamat,
           t.lat AS toko_lat, t.lng AS toko_lng,
           a.alamat_lengkap, a.lat AS addr_lat, a.lng AS addr_lng,
           a.nama_penerima
    FROM washup_pesanan p
    JOIN laundry_toko   t  ON t.id = p.toko_id
    JOIN washup_alamat  a  ON a.id = p.alamat_id
    WHERE p.id = ? AND p.customer_id = ?
");
$stmt->execute([$pesanan_id, $user_id]);
$pesanan = $stmt->fetch();
if (!$pesanan) { header('Location: status.php'); exit; }

/* ── Data kurir jemput (dari washup_pengiriman tipe JEMPUT) ── */
$stmt = $pdo->prepare("
    SELECT pg.*,
           u.nama AS kurir_nama,
           u.foto_profil AS kurir_foto,
           k.kendaraan,
           k.plat_nomor
    FROM washup_pengiriman pg
    JOIN users u
        ON u.id = pg.kurir_id
    LEFT JOIN washup_kurir k
        ON k.user_id = pg.kurir_id
    WHERE pg.pesanan_id = ?
      AND pg.tipe = 'JEMPUT'
    ORDER BY pg.id DESC
    LIMIT 1
");
$stmt->execute([$pesanan_id]);
$kurir = $stmt->fetch();

/* ── Status saat ini ── */
$status_now = $pesanan['status_pesanan'];

/* Kalau sudah sampai laundry (cucian diterima laundry), redirect ke tracking cucian */
if (in_array($status_now, ['DIPROSES','SELESAI_CUCI','MENUNGGU_ANTAR','DIANTAR','SELESAI','DIBATALKAN'])) {
    header("Location: tracking.php?id=$pesanan_id"); exit;
}

/* Status yang aktifkan GPS map */
$map_active_statuses = ['DIJEMPUT','TIBA_DI_CUSTOMER','MENUJU_LAUNDRY'];
$map_active = in_array($status_now, $map_active_statuses);

/* ── Helper: teks per status ── */
$status_copy = [
    'MENUNGGU_KONFIRMASI' => [
        'stage'     => 1,
        'headline'  => 'Mencari kurir untukmu',
        'sub'       => 'Laundry sedang menyiapkan kurir penjemputan.',
        'eta_label' => 'Estimasi',
        'eta_val'   => '–',
        'eta_unit'  => 'menit',
        'anim'      => 'searching',
    ],
    'DIKONFIRMASI' => [
        'stage'     => 1,
        'headline'  => 'Pesanan dikonfirmasi!',
        'sub'       => 'Kurir segera ditugaskan untuk menjemput cucianmu.',
        'eta_label' => 'Estimasi',
        'eta_val'   => '–',
        'eta_unit'  => 'menit',
        'anim'      => 'searching',
    ],
    'MENUNGGU_JEMPUT' => [
        'stage'     => 2,
        'headline'  => 'Kurir sedang menuju lokasimu',
        'sub'       => 'Siapkan cucianmu, kurir akan segera tiba!',
        'eta_label' => 'Estimasi tiba',
        'eta_val'   => '10–20',
        'eta_unit'  => 'menit',
        'anim'      => 'riding',
    ],
    'DIJEMPUT' => [
        'stage'     => 2,
        'headline'  => 'Kurir sedang menuju lokasimu',
        'sub'       => 'Siapkan cucianmu, kurir akan segera tiba!',
        'eta_label' => 'Estimasi tiba',
        'eta_val'   => '10–20',
        'eta_unit'  => 'menit',
        'anim'      => 'riding',
    ],
    'TIBA_DI_CUSTOMER' => [
        'stage'     => 3,
        'headline'  => 'Kurir sudah tiba! 📍',
        'sub'       => 'Kurir menunggu di depan lokasimu.',
        'eta_label' => 'Status',
        'eta_val'   => 'Tiba',
        'eta_unit'  => '',
        'anim'      => 'arrived',
    ],
    'MENUJU_LAUNDRY' => [
        'stage'     => 4,
        'headline'  => 'Cucian dalam perjalanan ke laundry',
        'sub'       => 'Cucianmu sedang dibawa ke ' . htmlspecialchars($pesanan['toko_nama']) . '.',
        'eta_label' => 'Estimasi',
        'eta_val'   => '10–20',
        'eta_unit'  => 'menit',
        'anim'      => 'riding',
    ],
    'SAMPAI_LAUNDRY' => [
        'stage'     => 5,
        'headline'  => 'Cucian tiba di laundry! 🎉',
        'sub'       => 'Cucianmu sudah diterima oleh ' . htmlspecialchars($pesanan['toko_nama']) . '.',
        'eta_label' => 'Status',
        'eta_val'   => 'Selesai',
        'eta_unit'  => '',
        'anim'      => 'done',
    ],
];

$cur = $status_copy[$status_now] ?? $status_copy['MENUNGGU_KONFIRMASI'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0"/>
<title>Tracking Kurir – WashUp</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --green:#1e8c45;--green-l:#e6f4ea;--green-d:#166835;--green-xl:#f0faf3;
  --blue:#1a73e8;--blue-l:#e8f0fe;
  --orange:#f57c00;--orange-l:#fff3e0;
  --red:#d32f2f;
  --gray-0:#f8f9fa;--gray-1:#f1f3f4;--gray-2:#e8eaed;
  --gray-3:#dadce0;--gray-4:#9aa0a6;--gray-5:#5f6368;
  --ink:#202124;--white:#fff;
  --font:'Plus Jakarta Sans',sans-serif;
  --radius:16px;
}
html,body{height:100%}
body{font-family:var(--font);background:#f0f2f5;color:var(--ink);
  min-height:100vh;padding-bottom:80px;overflow-x:hidden}

/* ── TOPBAR ── */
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

/* ── TAB NAV ── */
.tab-nav{display:flex;background:var(--white);
  border-bottom:1px solid var(--gray-2);position:sticky;top:65px;z-index:200}
.tab-btn{flex:1;padding:12px 6px;border:none;background:none;
  font-family:var(--font);font-size:12px;font-weight:700;
  color:var(--gray-5);cursor:pointer;border-bottom:3px solid transparent;
  transition:all .2s;position:relative}
.tab-btn.active{color:var(--green);border-bottom-color:var(--green)}

/* ── PANEL ── */
.panel{display:none;max-width:540px;margin:0 auto;padding:14px 12px}
.panel.active{display:block}

/* ── HERO ILLUSTRATION ── */
.hero-wrap{
  background:var(--white);border-radius:var(--radius);
  margin-bottom:14px;overflow:hidden;
}
.hero-illus{
  position:relative;height:200px;overflow:hidden;
  background:linear-gradient(160deg,#e8f5e9 0%,#c8e6c9 100%);
}

/* Stage progress dots */
.stage-dots{
  position:absolute;top:14px;left:50%;transform:translateX(-50%);
  display:flex;gap:6px;z-index:10;
}
.sdot{width:8px;height:8px;border-radius:50%;background:rgba(255,255,255,.5);
  transition:all .4s}
.sdot.active{background:white;width:22px;border-radius:4px}
.sdot.done{background:rgba(255,255,255,.85)}

/* ETA bubble */
.eta-bubble{
  position:absolute;bottom:-28px;left:50%;transform:translateX(-50%);
  background:var(--green);color:white;
  width:100px;height:100px;border-radius:50%;
  display:flex;flex-direction:column;align-items:center;justify-content:center;
  box-shadow:0 6px 20px rgba(30,140,69,.35);
  z-index:10;transition:all .4s;
}
.eta-lbl{font-size:10px;font-weight:700;opacity:.8;text-align:center;line-height:1.2;padding:0 6px}
.eta-val{font-size:22px;font-weight:800;line-height:1.1;text-align:center}
.eta-unit{font-size:10px;font-weight:600;opacity:.8}

/* Status mini badge di bawah bubble */
.status-chip{
  font-size:11px;font-weight:700;
  background:rgba(30,140,69,.12);color:var(--green-d);
  padding:3px 12px;border-radius:20px;margin-top:6px;
  display:inline-block;
}

/* Hero body */
.hero-body{padding:40px 18px 18px}
.hero-headline{font-size:19px;font-weight:800;text-align:center;margin-bottom:4px}
.hero-sub{font-size:13px;color:var(--gray-5);text-align:center;line-height:1.5;margin-bottom:18px}

/* ── KURIR ROW (dalam hero) ── */
.kurir-row{
  display:flex;align-items:center;gap:12px;
  padding:14px 0;border-top:1px solid var(--gray-1);
}
.kurir-av{
  width:52px;height:52px;border-radius:50%;
  border:2px solid var(--gray-2);flex-shrink:0;
  overflow:hidden;background:var(--gray-1);
  display:flex;align-items:center;justify-content:center;font-size:26px;
}
.kurir-av img{width:100%;height:100%;object-fit:cover}
.kurir-info{flex:1}
.kurir-name{font-size:15px;font-weight:800}
.kurir-veh{font-size:12px;color:var(--gray-5);margin-top:2px}
.kurir-plat{
  display:inline-block;font-size:11px;font-weight:800;
  padding:2px 10px;border-radius:6px;
  background:var(--ink);color:white;margin-top:4px;letter-spacing:.5px;
}
.kurir-no-info{
  padding:16px;text-align:center;color:var(--gray-5);font-size:13px;
  border-top:1px solid var(--gray-1);
  display:flex;align-items:center;justify-content:center;gap:8px;
}

/* Action buttons */
.action-row{display:flex;gap:10px;margin-top:12px}
.act-btn{
  flex:1;display:flex;align-items:center;justify-content:center;
  gap:7px;padding:12px;border-radius:12px;border:none;
  font-family:var(--font);font-size:13px;font-weight:700;
  cursor:pointer;text-decoration:none;transition:background .18s;
}
.act-btn.call{background:var(--green-l);color:var(--green)}
.act-btn.call:hover{background:#c8ecd4}
.act-btn svg{width:16px;height:16px;stroke:currentColor;fill:none;
  stroke-width:2;stroke-linecap:round;stroke-linejoin:round}

/* ── MAP ── */
.map-card{background:var(--white);border-radius:var(--radius);
  margin-bottom:14px;overflow:hidden}
.map-head{padding:12px 16px;border-bottom:1px solid var(--gray-1);
  display:flex;align-items:center;justify-content:space-between}
.map-head h4{font-size:13px;font-weight:800;display:flex;align-items:center;gap:6px}
.live-dot{width:8px;height:8px;border-radius:50%;background:var(--green);
  animation:blink 1.2s ease-in-out infinite}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.2}}
.map-ts{font-size:11px;color:var(--gray-5)}
#trackMap{height:240px;width:100%}

/* ── STEP TRACKER ── */
.steps-card{background:var(--white);border-radius:var(--radius);
  padding:16px 18px;margin-bottom:14px}
.steps-card h4{font-size:13px;font-weight:800;margin-bottom:18px}
.step-row{display:flex;gap:12px;align-items:flex-start;margin-bottom:0}
.step-left{display:flex;flex-direction:column;align-items:center;width:32px;flex-shrink:0}
.step-dot{
  width:32px;height:32px;border-radius:50%;
  display:flex;align-items:center;justify-content:center;font-size:15px;
  border:2px solid var(--gray-2);background:var(--gray-1);flex-shrink:0;
  transition:all .3s;
}
.step-dot.done{border-color:var(--green);background:var(--green-l)}
.step-dot.active{
  border-color:var(--green);background:var(--green);color:white;
  box-shadow:0 0 0 4px rgba(30,140,69,.15);
  animation:pulse-dot 2s ease-in-out infinite;
}
@keyframes pulse-dot{0%,100%{box-shadow:0 0 0 4px rgba(30,140,69,.15)}50%{box-shadow:0 0 0 8px rgba(30,140,69,.05)}}
.step-line{flex:1;width:2px;background:var(--gray-2);margin:3px 0;
  min-height:24px;transition:background .4s}
.step-line.done{background:var(--green)}
.step-content{flex:1;padding-bottom:22px}
.step-title{font-size:13px;font-weight:700;color:var(--gray-4);
  transition:color .3s;margin-bottom:2px}
.step-title.done,.step-title.active{color:var(--ink)}
.step-title.active{color:var(--green-d)}
.step-note{font-size:11px;color:var(--gray-5);line-height:1.45}
.step-time{font-size:11px;color:var(--gray-4);margin-top:3px}

/* ── INFO CARD ── */
.info-card{background:var(--white);border-radius:var(--radius);
  margin-bottom:14px;overflow:hidden}
.info-head{padding:13px 18px;border-bottom:1px solid var(--gray-1);
  font-size:13px;font-weight:800;display:flex;align-items:center;gap:6px}
.info-row{display:flex;justify-content:space-between;
  padding:11px 18px;border-bottom:1px solid var(--gray-1);font-size:13px}
.info-row:last-child{border-bottom:none}
.info-row span:first-child{color:var(--gray-5)}
.info-row span:last-child{font-weight:700;text-align:right;max-width:62%}

/* ── DONE BANNER ── */
.done-banner{
  background:linear-gradient(135deg,var(--green) 0%,var(--green-d) 100%);
  color:white;border-radius:var(--radius);
  padding:24px 20px;margin-bottom:14px;text-align:center;
  display:none;
}
.done-banner .emoji{font-size:48px;margin-bottom:10px}
.done-banner h3{font-size:20px;font-weight:800;margin-bottom:6px}
.done-banner p{font-size:13px;opacity:.85;line-height:1.5;margin-bottom:16px}
.done-banner a{
  display:inline-block;background:white;color:var(--green-d);
  font-weight:800;font-size:14px;padding:12px 28px;
  border-radius:12px;text-decoration:none;
}

/* ── BOTTOM NAV ── */
.bottom-nav{position:fixed;bottom:0;left:0;right:0;z-index:200;
  background:var(--white);border-top:1px solid var(--gray-2);display:flex}
.nav-item{flex:1;display:flex;flex-direction:column;align-items:center;
  padding:10px 0 14px;font-size:10px;font-weight:700;color:var(--gray-5);
  text-decoration:none;transition:color .2s;gap:4px}
.nav-item svg{width:22px;height:22px;stroke:currentColor;fill:none;
  stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.nav-item.active{color:var(--green)}

/* ── BANNER BARU ── */
.banner-baru{background:var(--green);color:white;border-radius:var(--radius);
  padding:14px 18px;margin-bottom:14px;display:flex;align-items:center;gap:12px;
  animation:slideDown .4s cubic-bezier(.32,1,.23,1)}
@keyframes slideDown{from{opacity:0;transform:translateY(-12px)}to{opacity:1;transform:none}}

/* Searching animation (bouncing dots) */
.searching-dots{display:flex;gap:6px;justify-content:center;
  position:absolute;bottom:40px;left:50%;transform:translateX(-50%)}
.sd{width:10px;height:10px;border-radius:50%;background:rgba(30,140,69,.6);
  animation:bounce-dot .9s ease-in-out infinite}
.sd:nth-child(2){animation-delay:.15s}
.sd:nth-child(3){animation-delay:.3s}
@keyframes bounce-dot{0%,80%,100%{transform:scale(.7);opacity:.5}40%{transform:scale(1);opacity:1}}
    @media(min-width:900px){
  .panel{
    max-width:none;
    padding:16px 32px 8px;
  }
}
</style>
</head>
<body>

<!-- TOPBAR -->
<div class="topbar">
  <button class="back-btn" onclick="history.back()">
    <svg viewBox="0 0 24 24"><path d="M15 18L9 12L15 6"/></svg>
  </button>
  <div class="topbar-info">
    <h1><?php echo htmlspecialchars($pesanan['toko_nama']); ?></h1>
    <p>Penjemputan · <?php echo htmlspecialchars($pesanan['kode_pesanan']); ?></p>
  </div>
</div>

<!-- TAB NAV -->
<div class="tab-nav">
  <button class="tab-btn active" id="tab-tracking" onclick="switchTab('tracking')">🛵 Tracking</button>
  <button class="tab-btn" id="tab-detail" onclick="switchTab('detail')">🧾 Detail</button>
</div>

<!-- ══════════════════════════════════════════
     PANEL: TRACKING
══════════════════════════════════════════ -->
<div class="panel active" id="panel-tracking">

  <?php if ($is_baru): ?>
  <div class="banner-baru">
    <div style="font-size:28px">🎉</div>
    <div>
      <div style="font-size:14px;font-weight:800;margin-bottom:2px">Pesanan Berhasil Dibuat!</div>
      <div style="font-size:12px;opacity:.85">Kurir segera menuju lokasimu untuk menjemput cucian.</div>
    </div>
  </div>
  <?php endif; ?>

  <!-- DONE BANNER (muncul saat SAMPAI_LAUNDRY) -->
  <div class="done-banner" id="doneBanner">
    <div class="emoji">🎉</div>
    <h3>Cucian sudah tiba di laundry!</h3>
    <p>Cucianmu diterima oleh <?php echo htmlspecialchars($pesanan['toko_nama']); ?>.<br>
       Pantau proses pencuciannya di halaman status cucian.</p>
    <a href="tracking.php?id=<?php echo $pesanan_id; ?>">Lihat Status Cucian →</a>
  </div>

  <!-- ══ HERO CARD (GoFood-style) ══ -->
  <div class="hero-wrap" id="heroCard">
    <div class="hero-illus" id="heroIllus">

      <!-- Stage dots -->
      <div class="stage-dots">
        <div class="sdot <?php echo $cur['stage'] >= 1 ? ($cur['stage'] === 1 ? 'active' : 'done') : ''; ?>" id="dot1"></div>
        <div class="sdot <?php echo $cur['stage'] >= 2 ? ($cur['stage'] === 2 ? 'active' : 'done') : ''; ?>" id="dot2"></div>
        <div class="sdot <?php echo $cur['stage'] >= 3 ? ($cur['stage'] === 3 ? 'active' : 'done') : ''; ?>" id="dot3"></div>
        <div class="sdot <?php echo $cur['stage'] >= 4 ? ($cur['stage'] === 4 ? 'active' : 'done') : ''; ?>" id="dot4"></div>
        <div class="sdot <?php echo $cur['stage'] >= 5 ? ($cur['stage'] === 5 ? 'active' : 'done') : ''; ?>" id="dot5"></div>
      </div>

      <!-- SVG Ilustrasi — diganti dinamis via JS sesuai anim state -->
      <div id="heroSvgWrap" style="width:100%;height:100%;position:absolute;inset:0">
        <?php /* Ilustrasi default: kurir riding */ ?>
        <svg id="heroSvg" width="100%" height="200" viewBox="0 0 360 200"
          xmlns="http://www.w3.org/2000/svg" style="position:absolute;inset:0">

          <!-- Road -->
          <rect x="0" y="158" width="360" height="42" fill="rgba(30,140,69,.1)"/>
          <!-- Dashes -->
          <line x1="0" y1="179" x2="90" y2="179" stroke="white" stroke-width="3" stroke-dasharray="22,14" opacity=".55"/>
          <line x1="120" y1="179" x2="210" y2="179" stroke="white" stroke-width="3" stroke-dasharray="22,14" opacity=".55"/>
          <line x1="240" y1="179" x2="360" y2="179" stroke="white" stroke-width="3" stroke-dasharray="22,14" opacity=".55"/>

          <!-- Hills -->
          <ellipse cx="60" cy="200" rx="110" ry="55" fill="rgba(30,140,69,.08)"/>
          <ellipse cx="310" cy="200" rx="90" ry="45" fill="rgba(30,140,69,.07)"/>

          <!-- Clouds (decorative) -->
          <ellipse cx="60" cy="38" rx="28" ry="14" fill="rgba(255,255,255,.55)"/>
          <ellipse cx="80" cy="32" rx="22" ry="13" fill="rgba(255,255,255,.55)"/>
          <ellipse cx="45" cy="34" rx="16" ry="11" fill="rgba(255,255,255,.55)"/>
          <ellipse cx="290" cy="50" rx="22" ry="11" fill="rgba(255,255,255,.4)"/>
          <ellipse cx="308" cy="44" rx="18" ry="10" fill="rgba(255,255,255,.4)"/>

          <!-- KURIR MOTOR (animated riding) -->
          <g id="kurirRider">
            <!-- Roda belakang -->
            <circle cx="144" cy="155" r="16" fill="#1e8c45" opacity=".9"/>
            <circle cx="144" cy="155" r="8" fill="white" opacity=".65"/>
            <!-- Roda depan -->
            <circle cx="196" cy="155" r="16" fill="#1e8c45" opacity=".9"/>
            <circle cx="196" cy="155" r="8" fill="white" opacity=".65"/>
            <!-- Body motor -->
            <path d="M134 138 Q170 118 204 138 L208 155 L130 155 Z" fill="#166835"/>
            <path d="M150 132 Q170 119 188 132 L190 142 L148 142 Z" fill="#1e8c45"/>
            <!-- Stang -->
            <line x1="194" y1="126" x2="212" y2="136" stroke="#166835" stroke-width="6" stroke-linecap="round"/>
            <!-- Spion -->
            <circle cx="212" cy="126" r="4" fill="#0d5c2c"/>
            <!-- Knalpot -->
            <path d="M132 150 Q118 152 110 158" stroke="#0d5c2c" stroke-width="4" stroke-linecap="round" fill="none"/>
            <!-- Keranjang cucian di depan -->
            <rect x="156" y="106" width="40" height="32" rx="5" fill="#fff3e0" stroke="#f57c00" stroke-width="2"/>
            <text x="176" y="127" text-anchor="middle" font-size="18" font-family="sans-serif">🧺</text>
            <!-- Kurir body -->
            <rect x="162" y="90" width="28" height="26" rx="5" fill="#1e8c45"/>
            <!-- Helm kurir -->
            <ellipse cx="176" cy="82" rx="14" ry="11" fill="#166835"/>
            <ellipse cx="176" cy="86" rx="12" ry="7" fill="#0d5c2c"/>
            <!-- Muka -->
            <circle cx="176" cy="80" r="11" fill="#ffd54f"/>
            <!-- Kacamata -->
            <rect x="169" y="77" width="7" height="5" rx="2" fill="#1565c0" opacity=".8"/>
            <rect x="178" y="77" width="7" height="5" rx="2" fill="#1565c0" opacity=".8"/>
            <line x1="176" y1="79" x2="178" y2="79" stroke="#1565c0" stroke-width="1.5"/>
            <!-- Tangan -->
            <line x1="164" y1="100" x2="154" y2="110" stroke="#ffd54f" stroke-width="5" stroke-linecap="round"/>
            <line x1="188" y1="100" x2="200" y2="110" stroke="#ffd54f" stroke-width="5" stroke-linecap="round"/>
          </g>

          <!-- Rumah customer -->
          <g transform="translate(302,110)">
            <polygon points="0,-28 26,-6 -26,-6" fill="#1e8c45" opacity=".75"/>
            <rect x="-18" y="-6" width="36" height="28" rx="3" fill="white" opacity=".85"/>
            <rect x="-7" y="4" width="14" height="18" rx="2" fill="#e3f2fd"/>
            <rect x="-16" y="1" width="10" height="8" rx="1" fill="#e3f2fd"/>
            <text x="0" y="-36" text-anchor="middle" font-family="sans-serif" font-size="18">📍</text>
          </g>

          <!-- Dotted path dari kurir ke rumah -->
          <circle cx="220" cy="130" r="2.5" fill="var(--green)" opacity=".4"/>
          <circle cx="242" cy="122" r="2.5" fill="var(--green)" opacity=".4"/>
          <circle cx="264" cy="116" r="2.5" fill="var(--green)" opacity=".4"/>
          <circle cx="285" cy="112" r="2.5" fill="var(--green)" opacity=".4"/>
        </svg>
      </div>

      <!-- Searching dots (tampil saat belum ada kurir) -->
      <div class="searching-dots" id="searchingDots"
        style="<?php echo in_array($status_now, ['MENUNGGU_KONFIRMASI','DIKONFIRMASI']) ? '' : 'display:none'; ?>">
        <div class="sd"></div><div class="sd"></div><div class="sd"></div>
      </div>

      <!-- ETA bubble -->
      <div class="eta-bubble" id="etaBubble">
        <span class="eta-lbl" id="etaLbl"><?php echo $cur['eta_label']; ?></span>
        <span class="eta-val" id="etaVal"><?php echo $cur['eta_val']; ?></span>
        <span class="eta-unit" id="etaUnit"><?php echo $cur['eta_unit']; ?></span>
      </div>
    </div>

    <div class="hero-body">
      <!-- Status chip -->
      <div style="text-align:center;margin-bottom:10px">
        <span class="status-chip" id="statusChip">
          <?php echo htmlspecialchars($status_now); ?>
        </span>
      </div>

      <div class="hero-headline" id="heroHeadline">
        <?php echo $cur['headline']; ?>
      </div>
      <div class="hero-sub" id="heroSub">
        <?php echo $cur['sub']; ?>
      </div>

      <!-- Kurir info row -->
      <?php if ($kurir && $kurir['kurir_nama']): ?>
      <div class="kurir-row" id="kurirRow">
        <div class="kurir-av" id="kurirAv">
          <?php if ($kurir['kurir_foto']): ?>
            <img src="../<?php echo htmlspecialchars($kurir['kurir_foto']); ?>" alt="Kurir">
          <?php else: ?>
            🧑
          <?php endif; ?>
        </div>
        <div class="kurir-info">
          <div class="kurir-name" id="kurirName"><?php echo htmlspecialchars($kurir['kurir_nama']); ?></div>
          <div class="kurir-veh" id="kurirVeh">
            <?php echo htmlspecialchars($kurir['kendaraan'] ?? '–'); ?>
          </div>
          <span class="kurir-plat" id="kurirPlat">
            <?php echo htmlspecialchars($kurir['plat_nomor'] ?? '–'); ?>
          </span>
        </div>
      </div>
      <?php else: ?>
      <div class="kurir-no-info" id="kurirRow">
        <span style="font-size:20px">🔍</span>
        <span>Menunggu penugasan kurir...</span>
      </div>
      <?php endif; ?>

      <!-- Action buttons -->
      <div class="action-row" id="actionRow"
        style="<?php echo $kurir && $kurir['kurir_nama'] ? '' : 'display:none'; ?>">
        <a class="act-btn call" id="btnCall"
          href="<?php echo $kurir ? 'tel:' . htmlspecialchars($kurir['kurir_hp'] ?? '') : '#'; ?>">
          <svg viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.4 2 2 0 0 1 3.6 1.22h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 8.8a16 16 0 0 0 6.29 6.29l.95-.95a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
          Hubungi Kurir
        </a>
      </div>
    </div>
  </div>

  <!-- MAP (aktif saat kurir bergerak) -->
  <div class="map-card" id="mapCard"
    style="<?php echo $map_active ? '' : 'display:none'; ?>">
    <div class="map-head">
      <h4><span class="live-dot"></span> Live Tracking Kurir</h4>
      <span class="map-ts" id="mapTs">–</span>
    </div>
    <div id="trackMap"></div>
  </div>

  <!-- STEP TRACKER -->
  <div class="steps-card">
    <h4>🗺️ Alur Penjemputan</h4>
    <div id="stepsWrap">
      <?php
      $steps = [
        1 => ['icon'=>'✅','label'=>'Pesanan dikonfirmasi',    'note'=>'Laundry menerima pesananmu'],
        2 => ['icon'=>'🛵','label'=>'Kurir menuju lokasimu',   'note'=>'Kurir berangkat dari titik shift'],
        3 => ['icon'=>'📍','label'=>'Kurir tiba di lokasimu', 'note'=>'Serahkan cucian ke kurir'],
        4 => ['icon'=>'🧺','label'=>'Cucian dibawa ke laundry','note'=>'Kurir menuju ' . htmlspecialchars($pesanan['toko_nama'])],
        5 => ['icon'=>'🎉','label'=>'Sampai di laundry',      'note'=>'Laundry mulai memproses cucianmu'],
      ];
      $cur_stage = $cur['stage'];
      foreach ($steps as $n => $s):
        $is_done   = $n < $cur_stage;
        $is_active = $n === $cur_stage;
        $is_last   = $n === count($steps);
        $dot_cls   = $is_done ? 'done' : ($is_active ? 'active' : '');
        $line_cls  = $is_done ? 'done' : '';
        $txt_cls   = $is_done ? 'done' : ($is_active ? 'active' : '');
      ?>
      <div class="step-row">
        <div class="step-left">
          <div class="step-dot <?php echo $dot_cls; ?>"><?php echo $s['icon']; ?></div>
          <?php if (!$is_last): ?>
            <div class="step-line <?php echo $line_cls; ?>"></div>
          <?php endif; ?>
        </div>
        <div class="step-content">
          <div class="step-title <?php echo $txt_cls; ?>"><?php echo $s['label']; ?></div>
          <div class="step-note"><?php echo $s['note']; ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

</div><!-- /panel-tracking -->

<!-- ══════════════════════════════════════════
     PANEL: DETAIL
══════════════════════════════════════════ -->
<div class="panel" id="panel-detail">
  <div class="info-card">
    <div class="info-head">🧾 Info Pesanan</div>
    <div class="info-row"><span>Kode</span><span><?php echo htmlspecialchars($pesanan['kode_pesanan']); ?></span></div>
    <div class="info-row"><span>Laundry</span><span><?php echo htmlspecialchars($pesanan['toko_nama']); ?></span></div>
    <div class="info-row">
      <span>Sesi Jemput</span>
      <span><?php echo $pesanan['sesi_jemput'] === 'PAGI' ? '🌅 Pagi (09:00)' : '🌇 Sore (15:00)'; ?>
        · <?php echo date('d M Y', strtotime($pesanan['tanggal_jemput'])); ?></span>
    </div>
    <div class="info-row"><span>Alamat Jemput</span><span><?php echo htmlspecialchars($pesanan['alamat_lengkap']); ?></span></div>
    <div class="info-row"><span>Laundry Tujuan</span><span><?php echo htmlspecialchars($pesanan['toko_nama']); ?></span></div>
    <div class="info-row"><span>Pembayaran</span>
      <span><?php
        $p = ['CASH'=>'💵 Cash','EWALLET'=>'📱 E-Wallet','BANK'=>'🏦 Transfer Bank'];
        echo $p[$pesanan['metode_bayar']] ?? $pesanan['metode_bayar'];
      ?></span>
    </div>
    <div class="info-row"><span>Status Bayar</span>
      <span style="color:<?php echo $pesanan['status_bayar']==='LUNAS'?'var(--green)':'var(--orange)';?>">
        <?php echo $pesanan['status_bayar']==='LUNAS' ? '✅ Lunas' : '⏳ Belum Lunas'; ?>
      </span>
    </div>
  </div>
</div>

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

<!-- LEAFLET -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
/* ── CONSTANTS ───────────────────────────── */
const PESANAN_ID = <?php echo $pesanan_id; ?>;
const USER_ID    = <?php echo $user_id; ?>;
const ADDR_LAT   = <?php echo json_encode((float)($pesanan['addr_lat'] ?? 0)); ?>;
const ADDR_LNG   = <?php echo json_encode((float)($pesanan['addr_lng'] ?? 0)); ?>;
const TOKO_LAT   = <?php echo json_encode((float)($pesanan['toko_lat'] ?? 0)); ?>;
const TOKO_LNG   = <?php echo json_encode((float)($pesanan['toko_lng'] ?? 0)); ?>;

/* ── STATE ───────────────────────────────── */
let curStatus   = '<?php echo $status_now; ?>';
let map = null, kurirMarker = null, addrMarker = null, tokoMarker = null;
let mapInited   = false;

const MAP_STATUSES = ['DIJEMPUT','TIBA_DI_CUSTOMER','MENUJU_LAUNDRY'];

const STATUS_META = {
  MENUNGGU_KONFIRMASI : { stage:1, headline:'Mencari kurir untukmu',            sub:'Laundry sedang menyiapkan kurir penjemputan.',          etaLbl:'Estimasi', etaVal:'–',     etaUnit:'',       chip:'Menunggu Konfirmasi' },
  DIKONFIRMASI        : { stage:1, headline:'Pesanan dikonfirmasi!',             sub:'Kurir segera ditugaskan untuk menjemput cucianmu.',     etaLbl:'Estimasi', etaVal:'–',     etaUnit:'',       chip:'Dikonfirmasi' },
  MENUNGGU_JEMPUT     : { stage:2, headline:'Kurir sedang menuju lokasimu 🛵',  sub:'Siapkan cucianmu, kurir akan segera tiba!',             etaLbl:'Estimasi', etaVal:'10–20', etaUnit:'menit',  chip:'Kurir Berangkat' },
  DIJEMPUT            : { stage:2, headline:'Kurir sedang menuju lokasimu 🛵',  sub:'Siapkan cucianmu, kurir akan segera tiba!',             etaLbl:'Estimasi', etaVal:'10–20', etaUnit:'menit',  chip:'Kurir Berangkat' },
  TIBA_DI_CUSTOMER    : { stage:3, headline:'Kurir sudah tiba! 📍',              sub:'Kurir menunggu di depan lokasimu.',                     etaLbl:'Status',   etaVal:'Tiba',  etaUnit:'',       chip:'Kurir Tiba' },
  MENUJU_LAUNDRY      : { stage:4, headline:'Cucian dalam perjalanan ke laundry',sub:'Cucianmu sedang dibawa ke laundry tujuan.',             etaLbl:'Estimasi', etaVal:'10–20', etaUnit:'menit',  chip:'Menuju Laundry' },
  SAMPAI_LAUNDRY      : { stage:5, headline:'Cucian tiba di laundry! 🎉',        sub:'Cucianmu sudah diterima oleh laundry.',                 etaLbl:'Status',   etaVal:'✓',     etaUnit:'',       chip:'Selesai Jemput' },
};

/* ── TAB SWITCH ──────────────────────────── */
function switchTab(name) {
  ['tracking','detail'].forEach(t => {
    document.getElementById('tab-' + t).classList.toggle('active', t === name);
    document.getElementById('panel-' + t).classList.toggle('active', t === name);
  });
  if (name === 'tracking' && MAP_STATUSES.includes(curStatus)) {
    setTimeout(() => { if (map) map.invalidateSize(); }, 100);
  }
}

/* ── MAP ─────────────────────────────────── */
function initMap() {
  if (mapInited) return;
  mapInited = true;
  map = L.map('trackMap', { zoomControl:false, attributionControl:false });
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19}).addTo(map);

  /* Marker rumah customer */
  if (ADDR_LAT && ADDR_LNG) {
    addrMarker = L.marker([ADDR_LAT, ADDR_LNG], {
      icon: L.divIcon({ html:'<div style="font-size:24px;line-height:1">🏠</div>', className:'', iconAnchor:[12,24] })
    }).addTo(map).bindPopup('Lokasimu');
    map.setView([ADDR_LAT, ADDR_LNG], 15);
  }

  /* Marker laundry (destinasi MENUJU_LAUNDRY) */
  if (TOKO_LAT && TOKO_LNG) {
    tokoMarker = L.marker([TOKO_LAT, TOKO_LNG], {
      icon: L.divIcon({ html:'<div style="font-size:24px;line-height:1">🏪</div>', className:'', iconAnchor:[12,24] })
    }).addTo(map).bindPopup('Laundry');
  }
}

function updateKurirMarker(lat, lng, ts) {
  if (!map) return;
  const icon = L.divIcon({
    html:'<div style="font-size:28px;line-height:1">🛵</div>',
    className:'', iconAnchor:[14,28]
  });
  if (kurirMarker) {
    kurirMarker.setLatLng([lat, lng]);
  } else {
    kurirMarker = L.marker([lat, lng], {icon}).addTo(map).bindPopup('Kurir');
  }
  document.getElementById('mapTs').textContent = 'Update: ' + ts;

  /* Fit bounds */
  const destMarker = curStatus === 'MENUJU_LAUNDRY' ? tokoMarker : addrMarker;
  if (destMarker) {
    map.fitBounds([kurirMarker.getLatLng(), destMarker.getLatLng()], {padding:[30,30]});
  } else {
    map.setView([lat, lng], 15);
  }
}

/* ── UPDATE UI ───────────────────────────── */
function updateUI(res) {
  curStatus = res.status;
  const meta = STATUS_META[res.status] || STATUS_META['MENUNGGU_KONFIRMASI'];

  /* Jika sudah sampai laundry → redirect ke tracking cucian */
  if (['DIPROSES','SELESAI_CUCI','MENUNGGU_ANTAR','DIANTAR','SELESAI'].includes(res.status)) {
    window.location.href = 'tracking.php?id=' + PESANAN_ID;
    return;
  }

  /* Done banner */
  if (res.status === 'SAMPAI_LAUNDRY') {
    document.getElementById('doneBanner').style.display = 'block';
    document.getElementById('heroCard').style.display   = 'none';
  }

  /* ETA bubble */
  document.getElementById('etaLbl').textContent  = meta.etaLbl;
  document.getElementById('etaVal').textContent  = meta.etaVal;
  document.getElementById('etaUnit').textContent = meta.etaUnit;

  /* Status chip */
  document.getElementById('statusChip').textContent   = meta.chip;
  document.getElementById('heroHeadline').textContent = meta.headline;
  document.getElementById('heroSub').textContent      = meta.sub;

  /* Stage dots */
  for (let i = 1; i <= 5; i++) {
    const d = document.getElementById('dot' + i);
    d.className = 'sdot';
    if (i < meta.stage) d.classList.add('done');
    else if (i === meta.stage) d.classList.add('active');
  }

  /* Steps */
  updateSteps(meta.stage);

  /* Searching dots */
  const searching = ['MENUNGGU_KONFIRMASI','DIKONFIRMASI'].includes(res.status);
  document.getElementById('searchingDots').style.display = searching ? 'flex' : 'none';

  /* Map */
  const needMap = MAP_STATUSES.includes(res.status);
  document.getElementById('mapCard').style.display = needMap ? 'block' : 'none';
  if (needMap) initMap();

  /* Kurir info */
  const kurir = res.kurir || null;
  if (kurir && kurir.kurir_nama) {
    document.getElementById('kurirRow').innerHTML = `
      <div class="kurir-av" id="kurirAv">${kurir.kurir_foto ? `<img src="../${kurir.kurir_foto}" alt="Kurir">` : '🧑'}</div>
      <div class="kurir-info">
        <div class="kurir-name">${escHtml(kurir.kurir_nama)}</div>
        <div class="kurir-veh">${escHtml(kurir.kendaraan || '–')}</div>
        <span class="kurir-plat">${escHtml(kurir.plat_nomor || '–')}</span>
      </div>`;
    document.getElementById('actionRow').style.display = 'flex';
    if (kurir.kurir_hp) document.getElementById('btnCall').href = 'tel:' + kurir.kurir_hp;
  }
}

function updateSteps(curStage) {
  const labels = [
    {icon:'✅',label:'Pesanan dikonfirmasi',    note:'Laundry menerima pesananmu'},
    {icon:'🛵',label:'Kurir menuju lokasimu',   note:'Kurir berangkat dari titik shift'},
    {icon:'📍',label:'Kurir tiba di lokasimu', note:'Serahkan cucian ke kurir'},
    {icon:'🧺',label:'Cucian dibawa ke laundry',note:'Kurir membawa cucian'},
    {icon:'🎉',label:'Sampai di laundry',       note:'Laundry mulai memproses'},
  ];
  let html = '';
  labels.forEach((s, i) => {
    const n       = i + 1;
    const isDone  = n < curStage;
    const isActive= n === curStage;
    const isLast  = n === labels.length;
    html += `<div class="step-row">
      <div class="step-left">
        <div class="step-dot ${isDone?'done':isActive?'active':''}">${s.icon}</div>
        ${!isLast?`<div class="step-line ${isDone?'done':''}"></div>`:''}
      </div>
      <div class="step-content">
        <div class="step-title ${isDone?'done':isActive?'active':''}">${s.label}</div>
        <div class="step-note">${s.note}</div>
      </div>
    </div>`;
  });
  document.getElementById('stepsWrap').innerHTML = html;
}

function escHtml(str) {
  return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

/* ── POLLING STATUS (tiap 5 detik) ──────── */
function pollStatus() {
  fetch('../ajax/get_kurir_status.php?id=' + PESANAN_ID)
    .then(r => r.json())
    .then(res => { if (res.ok) updateUI(res); })
    .catch(() => {});
}

/* ── POLLING GPS (tiap 3 detik) ─────────── */
function pollGps() {
  if (!MAP_STATUSES.includes(curStatus)) return;
  fetch('../ajax/get_kurir_location.php?id=' + PESANAN_ID + '&tipe=JEMPUT')
    .then(r => r.json())
    .then(res => { if (res.ok) updateKurirMarker(res.lat, res.lng, res.updated_at); })
    .catch(() => {});
}

/* ── INIT ────────────────────────────────── */
pollStatus();
setInterval(pollStatus, 5000);
setInterval(pollGps,    3000);
if (<?php echo $map_active ? 'true':'false'; ?>) initMap();
</script>
</body>
</html>