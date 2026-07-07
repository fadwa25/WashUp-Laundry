<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../index.php"); exit; }
if ($_SESSION['role'] !== 'ADMIN') { header("Location: ../index.php"); exit; }

$user_id  = (int)$_SESSION['user_id'];
$username = $_SESSION['nama'] ?? $_SESSION['email'];

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$stat_proses  = $pdo->query("SELECT COUNT(*) FROM washup_pesanan WHERE status_pesanan NOT IN ('SELESAI','DIBATALKAN')")->fetchColumn();
$notif_unread = $pdo->query("SELECT COUNT(*) FROM washup_pesanan WHERE status_pesanan='MENUNGGU_KONFIRMASI'")->fetchColumn();

/* ── FILTER ── */
$filter_status = $_GET['status'] ?? 'SEMUA';
$filter_toko   = (int)($_GET['toko'] ?? 0);
$filter_kurir  = (int)($_GET['kurir'] ?? 0);
$tgl_dari      = trim($_GET['dari'] ?? '');
$tgl_sampai    = trim($_GET['sampai'] ?? '');
$search        = trim($_GET['q'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));
$per_page      = 20;
$offset        = ($page - 1) * $per_page;

$where  = ['1=1'];
$params = [];
if ($filter_status !== 'SEMUA') { $where[] = 'p.status_pesanan = ?'; $params[] = $filter_status; }
if ($filter_toko)               { $where[] = 'p.toko_id = ?';        $params[] = $filter_toko;   }
if ($filter_kurir)              { $where[] = 'p.kurir_id = ?';       $params[] = $filter_kurir;  }
if ($tgl_dari)                  { $where[] = 'DATE(p.created_at) >= ?'; $params[] = $tgl_dari;   }
if ($tgl_sampai)                { $where[] = 'DATE(p.created_at) <= ?'; $params[] = $tgl_sampai;  }
if ($search)                    { $where[] = '(p.kode_pesanan LIKE ? OR u.nama LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; }
$where_sql = implode(' AND ', $where);

/* ── TOTAL UNTUK PAGINATION ── */
$stmt_count = $pdo->prepare("
    SELECT COUNT(*) FROM washup_pesanan p
    JOIN users u ON u.id = p.customer_id
    WHERE $where_sql
");
$stmt_count->execute($params);
$total_rows  = (int)$stmt_count->fetchColumn();
$total_pages = max(1, (int)ceil($total_rows / $per_page));

/* ── DATA ORDER ── */
$stmt = $pdo->prepare("
    SELECT p.id, p.kode_pesanan, p.status_pesanan, p.total, p.created_at,
           t.nama AS toko_nama,
           u.nama AS customer_nama,
           k.nama AS kurir_nama,
           l.nama AS layanan_nama
    FROM washup_pesanan p
    JOIN laundry_toko t ON t.id = p.toko_id
    JOIN users u ON u.id = p.customer_id
    LEFT JOIN users k ON k.id = p.kurir_id
    LEFT JOIN laundry_layanan l ON l.id = p.layanan_id
    WHERE $where_sql
    ORDER BY p.created_at DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$kurir_list = $pdo->query("
    SELECT u.id, u.nama, kp.aktif, COUNT(p.id) AS order_aktif
    FROM users u
    JOIN washup_kurir kp ON kp.user_id = u.id
    LEFT JOIN washup_pesanan p ON p.kurir_id = u.id AND p.status_pesanan NOT IN ('SELESAI','DIBATALKAN')
    WHERE u.role = 'KURIR'
    GROUP BY u.id
    ORDER BY kp.aktif DESC, u.nama
")->fetchAll(PDO::FETCH_ASSOC);

$toko_list = $pdo->query("SELECT id, nama FROM laundry_toko ORDER BY nama")->fetchAll(PDO::FETCH_ASSOC);

$status_label = [
    'MENUNGGU_KONFIRMASI'=>'Menunggu konfirmasi','DIKONFIRMASI'=>'Dikonfirmasi',
    'MENUNGGU_JEMPUT'=>'Menunggu jemput','DIJEMPUT'=>'Dijemput kurir',
    'TIBA_DI_CUSTOMER'=>'Kurir tiba','MENUJU_LAUNDRY'=>'Menuju laundry',
    'DIPROSES'=>'Sedang diproses','SELESAI_CUCI'=>'Selesai cuci',
    'MENUNGGU_ANTAR'=>'Menunggu antar','DIANTAR'=>'Sedang diantar',
    'SELESAI'=>'Selesai','DIBATALKAN'=>'Dibatalkan',
];
$badge_class = [
    'MENUNGGU_KONFIRMASI'=>'badge-gray','DIKONFIRMASI'=>'badge-blue',
    'MENUNGGU_JEMPUT'=>'badge-orange','DIJEMPUT'=>'badge-blue',
    'TIBA_DI_CUSTOMER'=>'badge-blue','MENUJU_LAUNDRY'=>'badge-purple',
    'DIPROSES'=>'badge-purple','SELESAI_CUCI'=>'badge-teal',
    'MENUNGGU_ANTAR'=>'badge-orange','DIANTAR'=>'badge-blue',
    'SELESAI'=>'badge-green','DIBATALKAN'=>'badge-red',
];

/* helper untuk mempertahankan query string di link pagination */
function qs(array $override = []) {
    $q = array_merge($_GET, $override);
    return htmlspecialchars('?' . http_build_query($q));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>WashUp – Semua Order</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --blue:#1a6bbf;--blue-d:#155299;--blue-l:#e8f1fb;
  --green:#16a34a;--green-l:#dcfce7;--green-d:#15803d;
  --teal:#0d9488;--teal-l:#ccfbf1;
  --orange:#f57c00;--orange-l:#fff3e0;--orange-d:#e65100;
  --purple:#7c3aed;--purple-l:#ede9fe;
  --red:#dc2626;--red-l:#fee2e2;
  --gray-0:#f8f9fc;--gray-1:#f1f3f6;--gray-2:#e4e8ef;--gray-3:#d1d7e0;
  --gray-4:#94a3b8;--gray-5:#64748b;
  --ink:#1e293b;--white:#fff;
  --font:'Plus Jakarta Sans',sans-serif;
  --sidebar:240px;--topbar-h:64px;
  --radius:12px;--shadow:0 2px 12px rgba(0,0,0,.07);
}
body{font-family:var(--font);background:var(--gray-0);color:var(--ink);min-height:100vh;display:flex;flex-direction:column}
.topbar{position:fixed;top:0;left:0;right:0;z-index:300;height:var(--topbar-h);background:var(--white);border-bottom:1px solid var(--gray-2);display:flex;align-items:center;padding:0 24px;gap:16px;box-shadow:0 1px 8px rgba(0,0,0,.06)}
.logo{display:flex;align-items:center;gap:10px;text-decoration:none}
.logo-icon{width:36px;height:36px;background:#1a6bbf;border-radius:9px;display:flex;align-items:center;justify-content:center}
.logo-icon svg{width:20px;height:20px;stroke:white;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.logo-text{font-size:18px;font-weight:800;color:var(--ink)}
.logo-text span{color:var(--blue)}
.topbar-right{display:flex;align-items:center;gap:10px;margin-left:auto}
.notif-btn{width:38px;height:38px;border-radius:9px;background:var(--gray-0);border:1.5px solid var(--gray-2);display:flex;align-items:center;justify-content:center;position:relative;text-decoration:none}
.notif-btn svg{width:18px;height:18px;stroke:var(--gray-5);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.notif-dot{position:absolute;top:7px;right:7px;width:7px;height:7px;border-radius:50%;background:#ef4444;border:1.5px solid white}
.user-chip{display:flex;align-items:center;gap:8px;padding:6px 12px 6px 6px;background:var(--gray-0);border:1.5px solid var(--gray-2);border-radius:9px;font-size:13px;font-weight:700;color:var(--ink);text-decoration:none}
.user-av{width:28px;height:28px;border-radius:7px;background:linear-gradient(135deg,var(--purple),#a78bfa);display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;color:white}
.layout{margin-top:var(--topbar-h);display:flex;flex:1}
.sidebar{width:var(--sidebar);flex-shrink:0;position:fixed;top:var(--topbar-h);left:0;bottom:0;background:var(--white);border-right:1px solid var(--gray-2);padding:20px 12px;display:flex;flex-direction:column;gap:2px;overflow-y:auto}
.nav-label{font-size:9.5px;font-weight:800;color:var(--gray-4);padding:14px 12px 6px;letter-spacing:.09em;text-transform:uppercase}
.nav-item{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:9px;text-decoration:none;font-size:13.5px;font-weight:600;color:var(--gray-5);position:relative;border:none;background:none;width:100%;text-align:left;cursor:pointer;font-family:var(--font)}
.nav-item svg{width:17px;height:17px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;flex-shrink:0}
.nav-item:hover{background:var(--gray-0);color:var(--ink)}
.nav-item.active{background:var(--blue-l);color:var(--blue);font-weight:700}
.nav-item.active svg{stroke:var(--blue)}
.nav-badge{margin-left:auto;background:var(--orange);color:white;font-size:10px;font-weight:800;padding:1px 7px;border-radius:20px;min-width:20px;text-align:center}
.sidebar-footer{margin-top:auto}
.logout-btn{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:9px;font-size:13.5px;font-weight:600;color:var(--gray-5);cursor:pointer;border:none;background:none;width:100%;text-align:left;font-family:var(--font)}
.logout-btn:hover{background:#fee2e2;color:var(--red)}
.logout-btn svg{width:17px;height:17px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.main{margin-left:var(--sidebar);flex:1;min-width:0}
.page-header{background:linear-gradient(135deg,#1a5fa8 0%,#1e7ec8 50%,#4da6e8 100%);padding:28px 40px;position:relative;overflow:hidden}
.ph-title{font-size:20px;font-weight:800;color:white;margin-bottom:3px}
.ph-sub{font-size:13px;color:rgba(255,255,255,.78)}
.content-area{padding:24px 40px 48px}
.flash{display:flex;align-items:center;gap:10px;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:13px;font-weight:600;border:1.5px solid}
.flash-ok{background:#f0fdf4;border-color:#bbf7d0;color:var(--green-d)}
.flash-err{background:var(--red-l);border-color:#fca5a5;color:var(--red)}
.filter-bar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;background:var(--white);padding:14px 16px;border-radius:var(--radius);border:1.5px solid var(--gray-2);margin-bottom:20px}
.filter-bar input[type=text],.filter-bar input[type=date]{border:1.5px solid var(--gray-2);border-radius:8px;padding:8px 13px;font-family:var(--font);font-size:13px;color:var(--ink);outline:none;flex:1;min-width:130px;background:var(--gray-0)}
.filter-bar select{border:1.5px solid var(--gray-2);border-radius:8px;padding:8px 13px;font-family:var(--font);font-size:13px;color:var(--ink);outline:none;background:var(--gray-0);cursor:pointer}
.btn-filter{padding:8px 18px;border-radius:8px;background:var(--blue);color:white;border:none;font-family:var(--font);font-size:13px;font-weight:700;cursor:pointer}
.btn-filter:hover{background:var(--blue-d)}
.reset-link{font-size:13px;color:var(--gray-5);text-decoration:none}
.card{background:var(--white);border-radius:var(--radius);border:1.5px solid var(--gray-2);overflow:hidden;box-shadow:var(--shadow)}
.card-head{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--gray-2)}
.card-title{font-size:14px;font-weight:800;color:var(--ink)}
.count-pill{font-size:11.5px;color:var(--gray-5);background:var(--gray-1);padding:3px 12px;border-radius:20px;font-weight:600;border:1px solid var(--gray-2)}
.tbl-scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse}
thead tr{background:var(--gray-0)}
th{text-align:left;padding:9px 14px;font-size:10px;font-weight:800;color:var(--gray-4);text-transform:uppercase;letter-spacing:.07em;border-bottom:1px solid var(--gray-2);white-space:nowrap}
td{padding:11px 14px;font-size:13px;border-bottom:1px solid var(--gray-1);vertical-align:middle;color:var(--ink)}
tr:last-child td{border-bottom:none}
tr:hover td{background:var(--gray-0)}
.badge{display:inline-flex;align-items:center;gap:4px;font-size:10.5px;font-weight:800;padding:3px 10px;border-radius:20px;white-space:nowrap}
.badge::before{content:'';width:5px;height:5px;border-radius:50%;background:currentColor}
.badge-gray{background:var(--gray-1);color:var(--gray-5)}
.badge-blue{background:var(--blue-l);color:var(--blue-d)}
.badge-orange{background:var(--orange-l);color:var(--orange-d)}
.badge-purple{background:var(--purple-l);color:var(--purple)}
.badge-teal{background:var(--teal-l);color:var(--teal)}
.badge-green{background:var(--green-l);color:var(--green-d)}
.badge-red{background:var(--red-l);color:var(--red)}
.code-id{font-size:12px;font-weight:800;color:var(--ink)}
.code-time{font-size:10px;color:var(--gray-4);margin-top:2px}
.total-val{font-weight:700;white-space:nowrap}
.btn-assign{font-size:11.5px;font-weight:700;padding:5px 12px;border-radius:7px;cursor:pointer;border:none;display:inline-flex;align-items:center;gap:5px;white-space:nowrap}
.btn-assign.unassigned{background:var(--blue-l);color:var(--blue)}
.btn-assign.assigned{background:var(--gray-1);color:var(--gray-5);border:1px solid var(--gray-2)}
.link-detail{font-size:12px;color:var(--blue);font-weight:700;text-decoration:none}
.link-detail:hover{text-decoration:underline}
.btn-cancel{font-size:11px;font-weight:700;padding:5px 10px;border-radius:7px;cursor:pointer;background:var(--red-l);color:var(--red);border:1px solid #fca5a5}
.btn-cancel:hover{background:#fecaca}
.empty-td{text-align:center;padding:52px;color:var(--gray-4);font-size:13px}
.action-cell{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.pagination{display:flex;align-items:center;justify-content:center;gap:6px;padding:16px}
.pg-link{min-width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:12.5px;font-weight:700;color:var(--gray-5);text-decoration:none;border:1.5px solid var(--gray-2);background:var(--white)}
.pg-link:hover{background:var(--gray-0)}
.pg-link.active{background:var(--blue);color:white;border-color:var(--blue)}
.pg-link.disabled{opacity:.4;pointer-events:none}
.modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:500;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .2s}
.modal-bg.open{opacity:1;pointer-events:all}
.modal{background:var(--white);border-radius:16px;padding:28px;width:380px;max-width:92vw;box-shadow:0 20px 60px rgba(0,0,0,.2)}
.modal-title{font-size:16px;font-weight:800;color:var(--ink);margin-bottom:3px}
.modal-sub{font-size:12px;color:var(--gray-5);margin-bottom:18px}
.modal-label{font-size:10.5px;font-weight:800;color:var(--gray-4);text-transform:uppercase;letter-spacing:.06em;margin-bottom:7px}
.modal select,.modal input{width:100%;padding:10px 13px;border:1.5px solid var(--gray-2);border-radius:9px;font-family:var(--font);font-size:13px;color:var(--ink);outline:none;margin-bottom:18px;background:var(--gray-0)}
.modal-actions{display:flex;gap:10px}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 18px;border-radius:9px;font-family:var(--font);font-size:13px;font-weight:700;cursor:pointer;border:none;flex:1}
.btn-primary{background:var(--blue);color:white}
.btn-primary:hover{background:var(--blue-d)}
.btn-ghost{background:transparent;color:var(--gray-5);border:1.5px solid var(--gray-2)}
.btn-ghost:hover{background:var(--gray-1);color:var(--ink)}
@media(max-width:768px){
  :root{--sidebar:0px}
  .sidebar{display:none}
  .main{margin-left:0}
  .page-header,.content-area{padding-left:16px;padding-right:16px}
  .content-area{padding-bottom:80px}
}
@media(min-width:769px){.bottom-nav{display:none!important}}
.bottom-nav{position:fixed;bottom:0;left:0;right:0;z-index:200;background:var(--white);border-top:1px solid var(--gray-2);display:flex}
.bottom-nav .nav-item{flex:1;flex-direction:column;align-items:center;padding:10px 0 14px;font-size:10px;font-weight:700;color:var(--gray-5);gap:4px;border-radius:0;background:none}
.bottom-nav .nav-item svg{width:22px;height:22px}
.bottom-nav .nav-item.active{color:var(--blue)}
</style>
</head>
<body>

<header class="topbar">
  <a class="logo" href="dashboard.php">
    <div class="logo-icon"><svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg></div>
    <span class="logo-text">Wash<span>Up</span></span>
  </a>
  <div class="topbar-right">
    <a href="notifikasi.php" class="notif-btn" title="Notifikasi">
      <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      <?php if (!empty($notif_unread)): ?><div class="notif-dot"></div><?php endif; ?>
    </a>
    <a href="#" class="user-chip" onclick="return confirmLogout(event)">
      <div class="user-av"><?php echo strtoupper(mb_substr($username, 0, 1)); ?></div>
      <?php echo htmlspecialchars($username); ?>
    </a>
  </div>
</header>

<div class="layout">
  <aside class="sidebar">
    <div class="nav-label">Manajemen</div>
    <a href="dashboard.php" class="nav-item">
      <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
      Dashboard
    </a>
    <a href="orders.php" class="nav-item active">
      <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      Semua Order
      <?php if ($stat_proses > 0): ?><span class="nav-badge"><?php echo $stat_proses; ?></span><?php endif; ?>
    </a>
    <a href="kurir.php" class="nav-item">
      <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      Kelola Kurir
    </a>
    <div class="nav-label" style="margin-top:6px">Laporan</div>
    <a href="laporan.php" class="nav-item">
      <svg viewBox="0 0 24 24"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
      Laporan &amp; Statistik
    </a>
    <div class="nav-label" style="margin-top:6px">Info</div>
    <a href="notifikasi.php" class="nav-item">
      <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      Notifikasi
    </a>
    <div class="sidebar-footer">
      <button class="logout-btn" onclick="return confirmLogout(event)">
        <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        Keluar
      </button>
    </div>
  </aside>

  <main class="main">
    <section class="page-header">
      <div class="ph-title">Semua Order 📦</div>
      <div class="ph-sub">Kelola dan pantau seluruh order pelanggan di sini</div>
    </section>

    <div class="content-area">
      <?php if ($flash): ?>
      <div class="flash flash-<?php echo $flash['type']==='ok'?'ok':'err'; ?>">
        <?php echo $flash['type']==='ok'?'✅':'❌'; ?> <?php echo htmlspecialchars($flash['msg']); ?>
      </div>
      <?php endif; ?>

      <form method="GET" class="filter-bar">
        <input type="text" name="q" placeholder="🔍 Cari kode / pelanggan ..." value="<?php echo htmlspecialchars($search); ?>">
        <select name="status">
          <option value="SEMUA" <?php echo $filter_status==='SEMUA'?'selected':''; ?>>Semua Status</option>
          <?php foreach (array_keys($status_label) as $s): ?>
          <option value="<?php echo $s; ?>" <?php echo $filter_status===$s?'selected':''; ?>><?php echo $status_label[$s]; ?></option>
          <?php endforeach; ?>
        </select>
        <select name="toko">
          <option value="0">Semua Toko</option>
          <?php foreach ($toko_list as $t): ?>
          <option value="<?php echo $t['id']; ?>" <?php echo $filter_toko==$t['id']?'selected':''; ?>><?php echo htmlspecialchars($t['nama']); ?></option>
          <?php endforeach; ?>
        </select>
        <select name="kurir">
          <option value="0">Semua Kurir</option>
          <?php foreach ($kurir_list as $k): ?>
          <option value="<?php echo $k['id']; ?>" <?php echo $filter_kurir==$k['id']?'selected':''; ?>><?php echo htmlspecialchars($k['nama']); ?></option>
          <?php endforeach; ?>
        </select>
        <input type="date" name="dari" value="<?php echo htmlspecialchars($tgl_dari); ?>">
        <input type="date" name="sampai" value="<?php echo htmlspecialchars($tgl_sampai); ?>">
        <button type="submit" class="btn-filter">Filter</button>
        <?php if ($search || $filter_status!=='SEMUA' || $filter_toko || $filter_kurir || $tgl_dari || $tgl_sampai): ?>
        <a href="orders.php" class="reset-link">× Reset</a>
        <?php endif; ?>
      </form>

      <div class="card">
        <div class="card-head">
          <div class="card-title">Daftar Order</div>
          <span class="count-pill"><?php echo $total_rows; ?> total order</span>
        </div>
        <div class="tbl-scroll">
          <table>
            <thead>
              <tr>
                <th>Kode</th><th>Pelanggan</th><th>Toko</th><th>Layanan</th>
                <th>Status</th><th>Kurir</th><th>Total</th><th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($orders)): ?>
              <tr><td class="empty-td" colspan="8">Tidak ada order ditemukan</td></tr>
              <?php else: foreach ($orders as $o):
                $badge  = $badge_class[$o['status_pesanan']] ?? 'badge-gray';
                $slabel = $status_label[$o['status_pesanan']] ?? $o['status_pesanan'];
                $bisa_batal = !in_array($o['status_pesanan'], ['SELESAI','DIBATALKAN']);
              ?>
              <tr>
                <td>
                  <div class="code-id"><?php echo htmlspecialchars($o['kode_pesanan']); ?></div>
                  <div class="code-time"><?php echo date('d/m H:i', strtotime($o['created_at'])); ?></div>
                </td>
                <td><?php echo htmlspecialchars($o['customer_nama']); ?></td>
                <td style="font-size:12px;color:var(--gray-5)"><?php echo htmlspecialchars($o['toko_nama']); ?></td>
                <td style="font-size:12px;color:var(--gray-5)"><?php echo htmlspecialchars($o['layanan_nama'] ?? '—'); ?></td>
                <td><span class="badge <?php echo $badge; ?>"><?php echo $slabel; ?></span></td>
                <td>
                  <button class="btn-assign <?php echo $o['kurir_nama'] ? 'assigned' : 'unassigned'; ?>"
                          onclick="openAssign(<?php echo $o['id']; ?>, '<?php echo htmlspecialchars(addslashes($o['kode_pesanan'])); ?>', '<?php echo htmlspecialchars(addslashes($o['kurir_nama'] ?? '')); ?>')">
                    <?php echo $o['kurir_nama'] ? '✎ ' . htmlspecialchars($o['kurir_nama']) : '+ Assign Kurir'; ?>
                  </button>
                </td>
                <td class="total-val">Rp <?php echo number_format((float)$o['total'], 0, ',', '.'); ?></td>
                <td>
                  <div class="action-cell">
                    <a href="detail_order.php?id=<?php echo $o['id']; ?>" class="link-detail">Detail →</a>
                    <?php if ($bisa_batal): ?>
                    <form method="POST" action="batalkan_order.php" onsubmit="return confirm('Batalkan pesanan #<?php echo htmlspecialchars(addslashes($o['kode_pesanan'])); ?>?');" style="margin:0">
                      <input type="hidden" name="pesanan_id" value="<?php echo $o['id']; ?>">
                      <input type="hidden" name="redirect" value="orders.php<?php echo qs(); ?>">
                      <button type="submit" class="btn-cancel">Batalkan</button>
                    </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <div class="pagination">
          <a class="pg-link <?php echo $page<=1?'disabled':''; ?>" href="<?php echo qs(['page'=>$page-1]); ?>">‹</a>
          <?php for ($i=1;$i<=$total_pages;$i++): ?>
          <a class="pg-link <?php echo $i===$page?'active':''; ?>" href="<?php echo qs(['page'=>$i]); ?>"><?php echo $i; ?></a>
          <?php endfor; ?>
          <a class="pg-link <?php echo $page>=$total_pages?'disabled':''; ?>" href="<?php echo qs(['page'=>$page+1]); ?>">›</a>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="modal-bg" id="modalBg">
      <div class="modal">
        <div class="modal-title">Assign Kurir</div>
        <div class="modal-sub" id="modalSub">—</div>
        <form method="POST" action="assign_kurir.php">
          <input type="hidden" name="pesanan_id" id="modalPesananId">
          <input type="hidden" name="redirect" value="orders.php<?php echo qs(); ?>">
          <div class="modal-label">Pilih Kurir</div>
          <select name="kurir_id" id="modalKurirSelect" required>
            <option value="">— Pilih kurir —</option>
            <?php foreach ($kurir_list as $k): ?>
            <option value="<?php echo $k['id']; ?>">
              <?php echo htmlspecialchars($k['nama']); ?>
              <?php echo $k['aktif'] ? ' 🟢 aktif' : ' ⚫ nonaktif'; ?>
              · <?php echo $k['order_aktif']; ?> order aktif
            </option>
            <?php endforeach; ?>
          </select>
          <div class="modal-actions">
            <button type="button" class="btn btn-ghost" onclick="closeModal()">Batal</button>
            <button type="submit" class="btn btn-primary">✓ Assign</button>
          </div>
        </form>
      </div>
    </div>
  </main>
</div>

<nav class="bottom-nav">
  <a href="dashboard.php" class="nav-item"><svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>Dashboard</a>
  <a href="orders.php" class="nav-item active"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>Order</a>
  <a href="kurir.php" class="nav-item"><svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>Kurir</a>
  <a href="laporan.php" class="nav-item"><svg viewBox="0 0 24 24"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>Laporan</a>
</nav>

<script>
function confirmLogout(e){
  e.preventDefault();
  if (confirm('Yakin ingin keluar dari akun ini?')) window.location.href = '../logout.php';
  return false;
}
function openAssign(id, kode, currentKurir) {
  document.getElementById('modalPesananId').value = id;
  document.getElementById('modalSub').textContent =
    'Pesanan #' + kode + (currentKurir ? ' · Kurir saat ini: ' + currentKurir : ' · Belum ada kurir');
  document.getElementById('modalKurirSelect').value = '';
  document.getElementById('modalBg').classList.add('open');
}
function closeModal(){ document.getElementById('modalBg').classList.remove('open'); }
document.getElementById('modalBg').addEventListener('click', function(e){ if (e.target === this) closeModal(); });
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeModal(); });
</script>
</body>
</html>