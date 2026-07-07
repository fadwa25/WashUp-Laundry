<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'CUSTOMER') {
    header('Location: ../index.php'); exit;
}

$user_id = (int)$_SESSION['user_id'];

// Ambil semua pesanan yang sudah selesai atau dibatalkan
$stmt = $pdo->prepare("
    SELECT p.*,
           t.nama AS toko_nama, t.foto AS toko_foto, t.alamat AS toko_alamat
    FROM washup_pesanan p
    JOIN laundry_toko t ON t.id = p.toko_id
    WHERE p.customer_id = ?
      AND p.status_pesanan IN ('SELESAI','DIBATALKAN')
    ORDER BY p.created_at DESC
");
$stmt->execute([$user_id]);
$riwayat_list = $stmt->fetchAll();

// DUMMY DATA — tampil kalau riwayat kosong
$dummy = [
    [
        'id'             => 0,
        'kode_pesanan'   => 'WU-DUMMY-001',
        'toko_nama'      => 'Laundry Bersih Jaya',
        'toko_foto'      => '',
        'toko_alamat'    => 'Jl. Merdeka No. 12, Bandung',
        'status_pesanan' => 'SELESAI',
        'metode_bayar'   => 'EWALLET',
        'status_bayar'   => 'LUNAS',
        'total'          => 35000,
        'catatan'        => 'Tolong dipisah warna gelap & terang',
        'created_at'     => date('Y-m-d H:i:s', strtotime('-2 days')),
        'is_dummy'       => true,
    ]
];

$show_list = !empty($riwayat_list) ? $riwayat_list : $dummy;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0"/>
<title>Riwayat Pesanan – WashUp</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --green:#1e8c45;--green-l:#e6f4ea;--green-d:#166835;
  --blue:#1a73e8;--blue-l:#e8f0fe;--blue-d:#1557b0;
  --orange:#f57c00;--orange-l:#fff3e0;
  --red:#d32f2f;--red-l:#fdecea;
  --gray-0:#f8f9fa;--gray-1:#f1f3f4;--gray-2:#e8eaed;
  --gray-3:#dadce0;--gray-4:#9aa0a6;--gray-5:#5f6368;
  --ink:#202124;--white:#fff;
  --font:'Plus Jakarta Sans',sans-serif;
  --r:14px;
}
html{scroll-behavior:smooth}
body{font-family:var(--font);background:#f0f2f5;color:var(--ink);
  min-height:100vh;padding-bottom:88px}

/* TOPBAR */
.topbar{
  position:sticky;top:0;z-index:300;
  background:var(--white);border-bottom:1px solid var(--gray-2);
  display:flex;align-items:center;gap:12px;padding:14px 18px;
}
.back-btn{
  width:36px;height:36px;border-radius:50%;border:none;
  background:var(--gray-1);display:flex;align-items:center;
  justify-content:center;cursor:pointer;flex-shrink:0;
}
.back-btn svg{width:20px;height:20px;stroke:var(--ink);fill:none;
  stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}
.topbar-info{flex:1}
.topbar h1{font-size:16px;font-weight:800}
.topbar p{font-size:12px;color:var(--gray-5);margin-top:1px}

/* FILTER CHIPS */
.filter-bar{
  display:flex;gap:8px;padding:12px 14px;
  overflow-x:auto;background:var(--white);
  border-bottom:1px solid var(--gray-2);
  position:sticky;top:61px;z-index:200;
}
.filter-bar::-webkit-scrollbar{display:none}
.f-chip{
  flex-shrink:0;padding:7px 14px;border-radius:20px;
  border:1.5px solid var(--gray-3);background:var(--white);
  font-family:var(--font);font-size:12px;font-weight:700;
  color:var(--gray-5);cursor:pointer;transition:all .15s;
  white-space:nowrap;
}
.f-chip.active{background:var(--ink);color:var(--white);border-color:var(--ink)}

/* PANEL */
.panel{max-width:540px;margin:0 auto;padding:14px 12px 8px}

/* DUMMY NOTICE */
.dummy-notice{
  display:flex;align-items:center;gap:8px;
  background:var(--orange-l);border:1.5px solid #ffe0b2;
  border-radius:10px;padding:10px 14px;margin-bottom:14px;
  font-size:12px;font-weight:600;color:#e65100;
}

/* CARD */
.order-card{
  background:var(--white);border-radius:var(--r);
  margin-bottom:12px;overflow:hidden;
  box-shadow:0 1px 6px rgba(0,0,0,.06);
  border:1.5px solid var(--gray-2);
  border-left-width:4px;
}
.order-card.c-green{border-left-color:var(--green)}
.order-card.c-red  {border-left-color:var(--red);opacity:.85}
.order-card.c-gray {border-left-color:var(--gray-3)}

/* CARD HEAD */
.card-head{
  display:flex;align-items:center;gap:12px;
  padding:14px 14px 12px;border-bottom:1px solid var(--gray-1);
}
.toko-img{
  width:44px;height:44px;border-radius:10px;flex-shrink:0;
  background:var(--gray-1);overflow:hidden;
  display:flex;align-items:center;justify-content:center;font-size:22px;
}
.toko-img img{width:100%;height:100%;object-fit:cover}
.toko-info{flex:1;min-width:0}
.toko-name{font-size:14px;font-weight:800;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.order-kode{font-size:11px;color:var(--gray-5);margin-top:1px}
.order-tgl{font-size:11px;color:var(--gray-4);margin-top:1px}
.status-pill{
  font-size:10px;font-weight:800;padding:4px 11px;
  border-radius:20px;white-space:nowrap;flex-shrink:0;
}

/* CARD DETAIL */
.card-detail{padding:12px 14px;border-bottom:1px solid var(--gray-1)}
.detail-row{
  display:flex;justify-content:space-between;
  font-size:12px;color:var(--gray-5);padding:3px 0;
}
.detail-row span:last-child{font-weight:700;color:var(--ink)}
.detail-row.total span:last-child{font-size:15px;font-weight:800;color:var(--green)}
.detail-row.total.dibatal span:last-child{color:var(--gray-4)}

/* CARD NOTE */
.card-note{
  padding:10px 14px;background:var(--gray-0);
  font-size:11px;color:var(--gray-5);
  display:flex;gap:6px;align-items:flex-start;
}
.card-note span{font-style:italic}

/* CARD ACTIONS */
.card-actions{
  display:flex;gap:8px;padding:10px 14px;
  border-top:1px solid var(--gray-1);
}
.act-btn{
  flex:1;padding:9px;border-radius:9px;border:none;
  font-family:var(--font);font-size:12px;font-weight:700;
  cursor:pointer;transition:background .15s;
  display:flex;align-items:center;justify-content:center;gap:5px;
}
.btn-detail{background:var(--gray-1);color:var(--ink)}
.btn-pesan-lagi{background:var(--green-l);color:var(--green-d)}

/* EMPTY */
.empty-state{text-align:center;padding:60px 20px 40px}
.empty-state .ei{font-size:52px;margin-bottom:14px}
.empty-state h3{font-size:16px;font-weight:800;margin-bottom:6px}
.empty-state p{font-size:13px;color:var(--gray-5);line-height:1.7;margin-bottom:22px}
.empty-state a{
  display:inline-block;background:var(--green);color:white;
  border-radius:12px;padding:12px 28px;font-size:14px;font-weight:800;
  text-decoration:none;
}

/* SUMMARY STRIP */
.summary-strip{
  display:flex;gap:0;background:var(--white);
  border-bottom:1px solid var(--gray-2);
}
.sum-item{
  flex:1;padding:12px 8px;text-align:center;
  border-right:1px solid var(--gray-2);
}
.sum-item:last-child{border-right:none}
.sum-num{font-size:18px;font-weight:800;color:var(--ink)}
.sum-lbl{font-size:10px;font-weight:700;color:var(--gray-5);margin-top:2px;text-transform:uppercase;letter-spacing:.4px}
.sum-num.green{color:var(--green)}
.sum-num.red{color:var(--red)}

/* BOTTOM NAV */
.bottom-nav{
  position:fixed;bottom:0;left:0;right:0;z-index:200;
  background:var(--white);border-top:1px solid var(--gray-2);display:flex;
}
.nav-item{
  flex:1;display:flex;flex-direction:column;align-items:center;
  padding:10px 0 14px;font-size:10px;font-weight:700;
  color:var(--gray-5);text-decoration:none;gap:4px;transition:color .15s;
}
.nav-item svg{width:22px;height:22px;stroke:currentColor;fill:none;
  stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.nav-item.active{color:var(--green)}
</style>
</head>
<body>

<div class="topbar">
  <button class="back-btn" onclick="window.location.href='home.php'">
    <svg viewBox="0 0 24 24"><path d="M15 18L9 12L15 6"/></svg>
  </button>
  <div class="topbar-info">
    <h1>Riwayat Pesanan</h1>
    <p>Semua pesanan yang sudah selesai</p>
  </div>
</div>

<?php
// Hitung summary
$total_pesanan = count($show_list);
$total_selesai = count(array_filter($show_list, fn($p) => $p['status_pesanan'] === 'SELESAI'));
$total_batal   = count(array_filter($show_list, fn($p) => $p['status_pesanan'] === 'DIBATALKAN'));
$total_spend   = array_sum(array_column(
    array_filter($show_list, fn($p) => $p['status_pesanan'] === 'SELESAI'), 'total'
));
?>

<!-- FILTER -->
<div class="filter-bar" id="filterBar">
  <button class="f-chip active" onclick="filterStatus('semua',this)">Semua</button>
  <button class="f-chip" onclick="filterStatus('SELESAI',this)">Selesai</button>
  <button class="f-chip" onclick="filterStatus('DIBATALKAN',this)">Dibatalkan</button>
</div>

<div class="panel" id="mainPanel">

<?php if (empty($show_list)): ?>
  <div class="empty-state">
    <div class="ei">📋</div>
    <h3>Belum ada riwayat</h3>
    <p>Pesanan yang sudah selesai atau<br>dibatalkan akan muncul di sini.</p>
    <a href="home.php">Cari Laundry</a>
  </div>

<?php else:
  $pay = ['CASH'=>'🎫 Cash','EWALLET'=>'📱 E-Wallet','BANK'=>'🏦 Bank'];

  foreach ($show_list as $p):
    $is_selesai = $p['status_pesanan'] === 'SELESAI';
    $is_batal   = $p['status_pesanan'] === 'DIBATALKAN';
    $card_cls   = $is_selesai ? 'c-green' : 'c-red';
    $pill_bg    = $is_selesai ? '#e6f4ea' : '#fdecea';
    $pill_color = $is_selesai ? '#1e8c45' : '#d32f2f';
    $pill_icon  = $is_selesai ? '🎉' : '❌';
    $pill_label = $is_selesai ? 'Selesai' : 'Dibatalkan';
    $tgl        = date('d M Y, H:i', strtotime($p['created_at']));
?>
  <div class="order-card <?php echo $card_cls; ?>"
       data-status="<?php echo $p['status_pesanan']; ?>">

    <div class="card-head">
      <div class="toko-img">
        <?php if (!empty($p['toko_foto'])): ?>
          <img src="../<?php echo htmlspecialchars($p['toko_foto']); ?>"
               onerror="this.parentElement.innerHTML='🧺'">
        <?php else: ?>🧺<?php endif; ?>
      </div>
      <div class="toko-info">
        <div class="toko-name"><?php echo htmlspecialchars($p['toko_nama']); ?></div>
        <div class="order-kode">#<?php echo htmlspecialchars($p['kode_pesanan']); ?></div>
        <div class="order-tgl">📅 <?php echo $tgl; ?></div>
      </div>
      <span class="status-pill"
        style="background:<?php echo $pill_bg; ?>;color:<?php echo $pill_color; ?>">
        <?php echo $pill_icon.' '.$pill_label; ?>
      </span>
    </div>

    <div class="card-detail">
      <div class="detail-row">
        <span>Metode Bayar</span>
        <span><?php echo $pay[$p['metode_bayar']] ?? $p['metode_bayar']; ?></span>
      </div>
      <div class="detail-row">
        <span>Status Bayar</span>
        <span><?php echo $p['status_bayar']==='LUNAS' ? '✅ Lunas' : '⏳ Belum Lunas'; ?></span>
      </div>
      <?php if (!empty($p['toko_alamat'])): ?>
      <div class="detail-row">
        <span>Lokasi Laundry</span>
        <span><?php echo htmlspecialchars($p['toko_alamat']); ?></span>
      </div>
      <?php endif; ?>
      <div class="detail-row total <?php echo $is_batal?'dibatal':''; ?>" style="margin-top:6px;padding-top:8px;border-top:1px dashed var(--gray-2)">
        <span>Total Pembayaran</span>
        <span>Rp <?php echo number_format($p['total'], 0, ',', '.'); ?></span>
      </div>
    </div>

    <?php if (!empty($p['catatan'])): ?>
    <div class="card-note">
      💬 <span>"<?php echo htmlspecialchars($p['catatan']); ?>"</span>
    </div>
    <?php endif; ?>

    <div class="card-actions">
      <?php if (!empty($p['id']) && !$p['is_dummy'] ?? true): ?>
      <button class="act-btn btn-detail"
        onclick="window.location.href='tracking_kurir.php?id=<?php echo $p['id']; ?>'">
        🔍 Lihat Detail
      </button>
      <?php endif; ?>
      <?php if ($is_selesai && !empty($p['toko_id'] ?? null)): ?>
      <button class="act-btn btn-pesan-lagi"
        onclick="window.location.href='pesan.php?toko=<?php echo $p['toko_id']; ?>'">
        🔄 Pesan Lagi
      </button>
      <?php endif; ?>
    </div>

  </div>
<?php endforeach; endif; ?>
</div>

<nav class="bottom-nav">
  <a href="home.php" class="nav-item">
    <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
    HOME
  </a>
  <a href="status.php" class="nav-item">
    <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="12" cy="12" r="4"/></svg>
    STATUS
  </a>
  <a href="riwayat.php" class="nav-item active">
    <svg viewBox="0 0 24 24"><polyline points="12 8 12 12 14 14"/><path d="M3.05 11a9 9 0 1 0 .5-4"/><polyline points="3 3 3 7 7 7"/></svg>
    RIWAYAT
  </a>
  <a href="profil.php" class="nav-item">
    <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
    PROFIL
  </a>
</nav>

<script>
function filterStatus(status, el) {
  document.querySelectorAll('.f-chip').forEach(c => c.classList.remove('active'));
  el.classList.add('active');
  document.querySelectorAll('.order-card').forEach(card => {
    const s = card.getAttribute('data-status');
    card.style.display = (status === 'semua' || s === status) ? '' : 'none';
  });
}
</script>
</body>
</html>