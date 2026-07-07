<?php
session_start();
include '../config/koneksi.php';
require_once '../helpers/notif_helper.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../index.php"); exit; }
if ($_SESSION['role'] !== 'CUSTOMER') { header("Location: ../index.php"); exit; }

$user_id  = (int)$_SESSION['user_id'];
$username = $_SESSION['nama'] ?? $_SESSION['email'];

// ── AJAX ACTIONS ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $act = $_POST['act'] ?? '';

    if ($act === 'baca_semua') {
        notif_baca_semua($pdo, $user_id);
        echo json_encode(['ok' => true]);
    } elseif ($act === 'baca_satu' && isset($_POST['id'])) {
        notif_baca_satu($pdo, (int)$_POST['id'], $user_id);
        echo json_encode(['ok' => true]);
    } elseif ($act === 'hapus' && isset($_POST['id'])) {
        notif_hapus($pdo, (int)$_POST['id'], $user_id);
        echo json_encode(['ok' => true]);
    } else {
        echo json_encode(['ok' => false, 'msg' => 'Unknown action']);
    }
    exit;
}

// ── FILTER ────────────────────────────────────────────────────
$filter = $_GET['filter'] ?? 'semua';
$valid_filters = ['semua','PESANAN','KEUANGAN','KURIR','PROMO','SISTEM','AKUN'];
if (!in_array($filter, $valid_filters)) $filter = 'semua';

$where = "WHERE n.user_id = :uid AND n.is_deleted = 0";
$params = [':uid' => $user_id];
if ($filter !== 'semua') {
    $where .= " AND n.tipe = :kat";
    $params[':kat'] = $filter;
}

$stmt = $pdo->prepare("
    SELECT * FROM washup_notifikasi n
    $where
    ORDER BY n.created_at DESC
    LIMIT 100
");
$stmt->execute($params);
$notifs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Hitung unread per tipe (untuk badge filter)
$stmt2 = $pdo->prepare("
    SELECT tipe, COUNT(*) AS total, SUM(is_read=0) AS unread
    FROM washup_notifikasi
    WHERE user_id = ? AND is_deleted = 0
    GROUP BY tipe
");
$stmt2->execute([$user_id]);
$kat_stats = [];
foreach ($stmt2->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $kat_stats[$r['tipe']] = $r;
}

$total_unread = notif_count_unread($pdo, $user_id);

// ── HELPER ────────────────────────────────────────────────────
function relative_time(string $dt): string {
    $diff = time() - strtotime($dt);
    if ($diff < 60)     return 'Baru saja';
    if ($diff < 3600)   return floor($diff/60) . ' menit lalu';
    if ($diff < 86400)  return floor($diff/3600) . ' jam lalu';
    if ($diff < 604800) return floor($diff/86400) . ' hari lalu';
    return date('d M Y', strtotime($dt));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>WashUp – Notifikasi</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --blue:#1a6bbf;--blue-d:#155299;--blue-l:#4a9de0;
  --green:#16a34a;--green-l:#dcfce7;--green-d:#15803d;
  --orange:#f57c00;--orange-l:#fff3e0;
  --red:#dc2626;--red-l:#fee2e2;
  --purple:#7c3aed;--purple-l:#ede9fe;
  --gray-0:#f8f9fc;--gray-1:#f1f3f6;--gray-2:#e4e8ef;
  --gray-3:#d1d7e0;--gray-4:#94a3b8;--gray-5:#64748b;
  --ink:#1e293b;--white:#fff;
  --font:'Plus Jakarta Sans',sans-serif;
  --sidebar:240px;--topbar-h:64px;
}
html{scroll-behavior:smooth}
body{font-family:var(--font);background:var(--gray-0);color:var(--ink);min-height:100vh;display:flex;flex-direction:column;}

/* TOP BAR */
.topbar{position:fixed;top:0;left:0;right:0;z-index:300;height:var(--topbar-h);background:white;border-bottom:1px solid var(--gray-2);display:flex;align-items:center;padding:0 28px;gap:20px;box-shadow:0 1px 8px rgba(0,0,0,.06);}
.logo{display:flex;align-items:center;gap:10px;text-decoration:none}
.logo-text{font-size:18px;font-weight:800;color:var(--ink);letter-spacing:-.4px}
.logo-text span{color:var(--blue)}
.topbar-right{display:flex;align-items:center;gap:12px;margin-left:auto}
.user-chip{display:flex;align-items:center;gap:8px;padding:6px 12px 6px 6px;background:var(--gray-0);border:1.5px solid var(--gray-2);border-radius:10px;cursor:pointer;transition:all .2s;font-size:13px;font-weight:700;color:var(--ink);text-decoration:none;}
.user-chip:hover{background:var(--gray-1)}
.user-avatar{width:28px;height:28px;border-radius:8px;background:linear-gradient(135deg,var(--blue),var(--blue-l));display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:800;color:white;}
.user-role-dot{width:8px;height:8px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 2px #dcfce7;}

/* LAYOUT */
.layout{margin-top:var(--topbar-h);display:flex;flex:1;}

/* SIDEBAR */
.sidebar{width:var(--sidebar);flex-shrink:0;position:fixed;top:var(--topbar-h);left:0;bottom:0;background:white;border-right:1px solid var(--gray-2);padding:24px 12px;display:flex;flex-direction:column;gap:4px;overflow-y:auto;}
.nav-item{display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:10px;text-decoration:none;font-size:13.5px;font-weight:600;color:var(--gray-5);transition:all .2s;}
.nav-item svg{width:19px;height:19px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;flex-shrink:0}
.nav-item:hover{background:var(--gray-0);color:var(--ink)}
.nav-item.active{background:rgba(26,107,191,.09);color:var(--blue);font-weight:700}
.nav-item.active svg{stroke:var(--blue)}
.nav-label{font-size:10px;font-weight:800;color:var(--gray-4);padding:16px 14px 6px;letter-spacing:.08em;text-transform:uppercase;}

/* MAIN */
.main{margin-left:var(--sidebar);flex:1;min-width:0;}

/* PAGE HEADER */
.page-head{
  background:white;border-bottom:1px solid var(--gray-2);
  padding:28px 48px 0;
}
.page-head-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;}
.page-title{font-size:20px;font-weight:800;color:var(--ink);display:flex;align-items:center;gap:10px;}
.unread-pill{
  background:var(--blue);color:white;
  font-size:11px;font-weight:800;
  padding:3px 10px;border-radius:20px;
}
.baca-semua-btn{
  background:none;border:1.5px solid var(--gray-2);
  border-radius:9px;padding:8px 16px;
  font-family:var(--font);font-size:12.5px;font-weight:700;
  color:var(--gray-5);cursor:pointer;transition:all .2s;
  display:flex;align-items:center;gap:6px;
}
.baca-semua-btn:hover{border-color:var(--blue);color:var(--blue);background:rgba(26,107,191,.05);}
.baca-semua-btn svg{width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2;}

/* FILTER TABS */
.filter-tabs{display:flex;gap:6px;overflow-x:auto;padding-bottom:0;}
.filter-tabs::-webkit-scrollbar{display:none}
.ftab{
  display:flex;align-items:center;gap:6px;
  padding:9px 16px;border-radius:10px 10px 0 0;
  font-size:12.5px;font-weight:700;
  color:var(--gray-5);cursor:pointer;
  border:none;background:none;font-family:var(--font);
  text-decoration:none;white-space:nowrap;
  border-bottom:2.5px solid transparent;
  transition:all .15s;
}
.ftab:hover{color:var(--ink);background:var(--gray-0)}
.ftab.active{color:var(--blue);border-bottom-color:var(--blue);}
.ftab-count{
  font-size:10px;font-weight:800;
  padding:2px 7px;border-radius:20px;
  background:var(--gray-1);color:var(--gray-4);
}
.ftab.active .ftab-count{background:rgba(26,107,191,.12);color:var(--blue);}
.ftab-count.has-unread{background:var(--red-l);color:var(--red);}

/* CONTENT */
.content{padding:24px 48px 60px;}

/* NOTIF LIST */
.notif-list{display:flex;flex-direction:column;gap:10px;}

.notif-card{
  background:white;border-radius:14px;
  border:1.5px solid var(--gray-2);
  display:flex;align-items:flex-start;gap:14px;
  padding:16px 18px;
  transition:all .2s;
  position:relative;
  overflow:hidden;
}
.notif-card.unread{border-color:rgba(26,107,191,.3);background:rgba(26,107,191,.02);}
.notif-card.unread::before{
  content:'';position:absolute;left:0;top:0;bottom:0;
  width:3px;background:var(--blue);border-radius:3px 0 0 3px;
}
.notif-card:hover{box-shadow:0 4px 16px rgba(0,0,0,.07);border-color:var(--gray-3);}

/* warna strip */
.notif-card[data-warna="green"].unread::before{background:var(--green);}
.notif-card[data-warna="green"].unread{border-color:rgba(22,163,74,.3);background:rgba(22,163,74,.02);}
.notif-card[data-warna="orange"].unread::before{background:var(--orange);}
.notif-card[data-warna="orange"].unread{border-color:rgba(245,124,0,.3);}
.notif-card[data-warna="red"].unread::before{background:var(--red);}
.notif-card[data-warna="red"].unread{border-color:rgba(220,38,38,.3);background:rgba(220,38,38,.02);}
.notif-card[data-warna="purple"].unread::before{background:var(--purple);}
.notif-card[data-warna="purple"].unread{border-color:rgba(124,58,237,.3);}

.notif-icon-wrap{
  width:44px;height:44px;border-radius:12px;
  display:flex;align-items:center;justify-content:center;
  font-size:20px;flex-shrink:0;
}
.ic-blue  {background:rgba(26,107,191,.1)}
.ic-green {background:var(--green-l)}
.ic-orange{background:var(--orange-l)}
.ic-red   {background:var(--red-l)}
.ic-purple{background:var(--purple-l)}
.ic-gray  {background:var(--gray-1)}

.notif-body{flex:1;min-width:0;}
.notif-header{display:flex;align-items:flex-start;justify-content:space-between;gap:8px;margin-bottom:4px;}
.notif-judul{font-size:13.5px;font-weight:700;color:var(--ink);}
.notif-card.unread .notif-judul{color:var(--ink);}
.notif-waktu{font-size:11px;color:var(--gray-4);white-space:nowrap;flex-shrink:0;margin-top:2px;}
.notif-pesan{font-size:12.5px;color:var(--gray-5);line-height:1.55;}
.notif-card.unread .notif-pesan{color:#475569;}

.notif-footer{display:flex;align-items:center;gap:10px;margin-top:10px;}
.notif-aksi-btn{
  display:inline-flex;align-items:center;gap:4px;
  font-size:11.5px;font-weight:700;color:var(--blue);
  background:rgba(26,107,191,.08);
  padding:6px 14px;border-radius:20px;
  text-decoration:none;transition:background .15s;
}
.notif-aksi-btn:hover{background:rgba(26,107,191,.15);}
.notif-kat-chip{
  font-size:10px;font-weight:800;
  padding:3px 9px;border-radius:20px;
  background:var(--gray-1);color:var(--gray-5);
  letter-spacing:.04em;
}
.notif-actions{
  display:flex;gap:4px;margin-left:auto;
  opacity:0;transition:opacity .15s;
}
.notif-card:hover .notif-actions{opacity:1;}
.act-btn{
  width:30px;height:30px;border-radius:8px;border:none;
  background:var(--gray-0);cursor:pointer;
  display:flex;align-items:center;justify-content:center;
  transition:all .15s;
}
.act-btn:hover{background:var(--gray-1);}
.act-btn svg{width:14px;height:14px;stroke:var(--gray-4);fill:none;stroke-width:2;stroke-linecap:round;}
.act-btn.del:hover{background:var(--red-l);}
.act-btn.del:hover svg{stroke:var(--red);}
.act-btn.read:hover{background:var(--green-l);}
.act-btn.read:hover svg{stroke:var(--green);}

/* UNREAD DOT */
.unread-dot{
  width:8px;height:8px;border-radius:50%;
  background:var(--blue);flex-shrink:0;margin-top:18px;
}
.notif-card[data-warna="green"]  .unread-dot{background:var(--green);}
.notif-card[data-warna="orange"] .unread-dot{background:var(--orange);}
.notif-card[data-warna="red"]    .unread-dot{background:var(--red);}
.notif-card[data-warna="purple"] .unread-dot{background:var(--purple);}

/* EMPTY */
.empty-state{text-align:center;padding:80px 20px;}
.empty-state .ei{font-size:54px;margin-bottom:16px;}
.empty-state h3{font-size:16px;font-weight:800;margin-bottom:8px;color:var(--ink);}
.empty-state p{font-size:13px;color:var(--gray-5);line-height:1.6;}

/* BOTTOM NAV */
@media(max-width:768px){
  :root{--sidebar:0px}
  .sidebar{display:none}
  .main{margin-left:0}
  .page-head{padding:20px 16px 0}
  .content{padding:16px 16px 80px}
  .page-head-top{flex-wrap:wrap;gap:12px}
  .bottom-nav{display:flex!important}
}
.bottom-nav{
  display:none;
  position:fixed;bottom:0;left:0;right:0;z-index:200;
  background:white;border-top:1px solid var(--gray-2);
}
.bottom-nav .nav-item{flex:1;flex-direction:column;align-items:center;padding:10px 0 14px;font-size:10px;font-weight:700;color:var(--gray-5);gap:4px;border-radius:0;}
.bottom-nav .nav-item svg{width:22px;height:22px}
.bottom-nav .nav-item.active{color:var(--blue);background:none}

/* TOAST */
.toast{
  position:fixed;bottom:24px;right:24px;z-index:999;
  background:#1e293b;color:white;
  padding:12px 20px;border-radius:12px;
  font-size:13px;font-weight:600;
  opacity:0;transform:translateY(12px);
  transition:all .3s;pointer-events:none;
}
.toast.show{opacity:1;transform:translateY(0);}
</style>
</head>
<body>

<!-- TOP BAR -->
<header class="topbar">
  <a class="logo" href="home.php">
    <svg width="36" height="36" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg">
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
    <a class="user-chip" href="profil.php">
      <div class="user-avatar"><?php echo strtoupper(mb_substr($username,0,1)); ?></div>
      CUSTOMER
      <div class="user-role-dot"></div>
    </a>
  </div>
</header>

<!-- LAYOUT -->
<div class="layout">

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="nav-label">Menu</div>
    <a href="home.php" class="nav-item">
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
    <a href="notif.php" class="nav-item active">
      <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      Notifikasi
      <?php if ($total_unread > 0): ?>
        <span class="unread-pill" style="margin-left:auto"><?php echo $total_unread; ?></span>
      <?php endif; ?>
    </a>
  </aside>

  <!-- MAIN -->
  <main class="main">

    <div class="page-head">
      <div class="page-head-top">
        <div class="page-title">
          Notifikasi
          <?php if ($total_unread > 0): ?>
            <span class="unread-pill"><?php echo $total_unread; ?> baru</span>
          <?php endif; ?>
        </div>
        <?php if ($total_unread > 0): ?>
        <button class="baca-semua-btn" onclick="bacaSemua()">
          <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
          Tandai semua dibaca
        </button>
        <?php endif; ?>
      </div>

      <!-- FILTER TABS -->
      <div class="filter-tabs">
        <?php
        $tabs = [
          'semua'   => ['label'=>'Semua'],
          'PESANAN' => ['label'=>'Pesanan'],
          'KEUANGAN'=> ['label'=>'Keuangan'],
          'KURIR'   => ['label'=>'Kurir'],
          'PROMO'   => ['label'=>'Promo'],
          'SISTEM'  => ['label'=>'Sistem'],
          'AKUN'    => ['label'=>'Akun'],
        ];
        foreach ($tabs as $key => $tab):
          $is_active = $filter === $key;
          $count = 0;
          $unread_count = 0;
          if ($key === 'semua') {
            foreach ($kat_stats as $k => $s) { $count += $s['total']; $unread_count += $s['unread']; }
          } elseif (isset($kat_stats[$key])) {
            $count = $kat_stats[$key]['total'];
            $unread_count = $kat_stats[$key]['unread'];
          }
        ?>
        <a href="?filter=<?php echo $key; ?>" class="ftab <?php echo $is_active?'active':''; ?>">
          <?php echo $tab['label']; ?>
          <?php if ($count > 0): ?>
            <span class="ftab-count <?php echo $unread_count>0?'has-unread':''; ?>">
              <?php echo $count; ?>
            </span>
          <?php endif; ?>
        </a>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="content">
      <div class="notif-list" id="notifList">
        <?php if (empty($notifs)): ?>
          <div class="empty-state">
            <div class="ei">🔔</div>
            <h3>Belum ada notifikasi</h3>
            <p>Notifikasi pesanan, pembayaran, dan update lainnya<br>akan muncul di sini.</p>
          </div>
        <?php else: ?>
          <?php foreach ($notifs as $n):
            $ic_class = 'ic-' . $n['warna'];
            $is_unread = !$n['is_read'];
          ?>
          <div class="notif-card <?php echo $is_unread?'unread':''; ?>"
               data-warna="<?php echo $n['warna']; ?>"
               data-id="<?php echo $n['id']; ?>"
               id="nc-<?php echo $n['id']; ?>">

            <?php if ($is_unread): ?><div class="unread-dot"></div><?php endif; ?>

            <div class="notif-icon-wrap <?php echo $ic_class; ?>">
              <?php echo $n['icon']; ?>
            </div>

            <div class="notif-body">
              <div class="notif-header">
                <div class="notif-judul"><?php echo htmlspecialchars($n['judul']); ?></div>
                <div class="notif-waktu"><?php echo relative_time($n['created_at']); ?></div>
              </div>
              <div class="notif-pesan"><?php echo htmlspecialchars($n['isi']); ?></div>

              <div class="notif-footer">
                <span class="notif-kat-chip"><?php echo $n['tipe']; ?></span>
                <?php if ($n['aksi_url'] && $n['aksi_label']): ?>
                  <a href="<?php echo htmlspecialchars($n['aksi_url']); ?>"
                     class="notif-aksi-btn"
                     onclick="markRead(<?php echo $n['id']; ?>)">
                    <?php echo htmlspecialchars($n['aksi_label']); ?> →
                  </a>
                <?php endif; ?>

                <div class="notif-actions">
                  <?php if ($is_unread): ?>
                  <button class="act-btn read" title="Tandai dibaca"
                          onclick="markRead(<?php echo $n['id']; ?>)">
                    <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                  </button>
                  <?php endif; ?>
                  <button class="act-btn del" title="Hapus"
                          onclick="hapusNotif(<?php echo $n['id']; ?>)">
                    <svg viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
                  </button>
                </div>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

  </main>
</div>

<!-- BOTTOM NAV (mobile) -->
<nav class="bottom-nav">
  <a href="home.php" class="nav-item">
    <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
    HOME
  </a>
  <a href="status.php" class="nav-item">
    <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="12" cy="12" r="4"/></svg>
    STATUS
  </a>
  <a href="notif.php" class="nav-item active">
    <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
    NOTIF
  </a>
  <a href="profil.php" class="nav-item">
    <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
    PROFIL
  </a>
</nav>

<div class="toast" id="toast"></div>

<script>
function showToast(msg) {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.classList.add('show');
  setTimeout(() => t.classList.remove('show'), 2500);
}

async function postAction(data) {
  const fd = new FormData();
  for (const [k, v] of Object.entries(data)) fd.append(k, v);
  const res = await fetch(location.href.split('?')[0], { method: 'POST', body: fd });
  return res.json();
}

function markRead(id) {
  postAction({ act: 'baca_satu', id });
  const card = document.getElementById('nc-' + id);
  if (card) {
    card.classList.remove('unread');
    const dot = card.querySelector('.unread-dot');
    if (dot) dot.remove();
    const readBtn = card.querySelector('.act-btn.read');
    if (readBtn) readBtn.remove();
  }
  updateUnreadCount(-1);
}

function hapusNotif(id) {
  postAction({ act: 'hapus', id });
  const card = document.getElementById('nc-' + id);
  if (card) {
    const wasUnread = card.classList.contains('unread');
    card.style.transition = 'opacity .3s, transform .3s';
    card.style.opacity = '0';
    card.style.transform = 'translateX(30px)';
    setTimeout(() => card.remove(), 320);
    if (wasUnread) updateUnreadCount(-1);
  }
  showToast('Notifikasi dihapus');
}

function bacaSemua() {
  postAction({ act: 'baca_semua' });
  document.querySelectorAll('.notif-card.unread').forEach(c => {
    c.classList.remove('unread');
    const dot = c.querySelector('.unread-dot');
    if (dot) dot.remove();
    const readBtn = c.querySelector('.act-btn.read');
    if (readBtn) readBtn.remove();
  });
  document.querySelectorAll('.unread-pill').forEach(p => p.remove());
  document.querySelector('.baca-semua-btn')?.remove();
  showToast('Semua notifikasi ditandai dibaca');
}

function updateUnreadCount(delta) {
  const pills = document.querySelectorAll('.unread-pill');
  pills.forEach(p => {
    let count = parseInt(p.textContent) + delta;
    if (count <= 0) { p.remove(); document.querySelector('.baca-semua-btn')?.remove(); }
    else p.textContent = count + (p.textContent.includes('baru') ? ' baru' : '');
  });
}
</script>
</body>
</html>