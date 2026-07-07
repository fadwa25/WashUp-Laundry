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
$search       = trim($_GET['q'] ?? '');
$filter_aktif = $_GET['aktif'] ?? 'SEMUA'; // SEMUA / 1 / 0

$where  = ["u.role = 'KURIR'"];
$params = [];
if ($search)                   { $where[] = '(u.nama LIKE ? OR u.email LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($filter_aktif !== 'SEMUA') { $where[] = 'kp.aktif = ?'; $params[] = (int)$filter_aktif; }
$where_sql = implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT u.id, u.nama, u.email, u.telepon, u.created_at,
           kp.aktif,
           COUNT(DISTINCT CASE WHEN p.status_pesanan NOT IN ('SELESAI','DIBATALKAN') THEN p.id END) AS order_aktif,
           COUNT(DISTINCT CASE WHEN p.status_pesanan = 'SELESAI' THEN p.id END) AS order_selesai
    FROM users u
    JOIN washup_kurir kp ON kp.user_id = u.id
    LEFT JOIN washup_pesanan p ON p.kurir_id = u.id
    WHERE $where_sql
    GROUP BY u.id
    ORDER BY kp.aktif DESC, u.nama
");
$stmt->execute($params);
$kurirs = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_kurir  = count($kurirs);
$total_aktif  = count(array_filter($kurirs, fn($k) => (int)$k['aktif'] === 1));
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>WashUp – Kelola Kurir</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --blue:#1a6bbf;--blue-d:#155299;--blue-l:#e8f1fb;
  --green:#16a34a;--green-l:#dcfce7;--green-d:#15803d;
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
.page-header{background:linear-gradient(135deg,#1a5fa8 0%,#1e7ec8 50%,#4da6e8 100%);padding:28px 40px;position:relative;overflow:hidden;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
.ph-title{font-size:20px;font-weight:800;color:white;margin-bottom:3px}
.ph-sub{font-size:13px;color:rgba(255,255,255,.78)}
.btn-add{background:white;color:var(--blue);border:none;padding:10px 20px;border-radius:9px;font-family:var(--font);font-size:13px;font-weight:800;cursor:pointer;display:inline-flex;align-items:center;gap:6px}
.btn-add:hover{background:#f0f6fd}
.content-area{padding:24px 40px 48px}
.flash{display:flex;align-items:center;gap:10px;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:13px;font-weight:600;border:1.5px solid}
.flash-ok{background:#f0fdf4;border-color:#bbf7d0;color:var(--green-d)}
.flash-err{background:var(--red-l);border-color:#fca5a5;color:var(--red)}
.stat-row{display:flex;gap:14px;margin-bottom:20px;flex-wrap:wrap}
.stat-box{background:var(--white);border:1.5px solid var(--gray-2);border-radius:var(--radius);padding:14px 20px;display:flex;align-items:center;gap:12px;flex:1;min-width:160px}
.stat-box .si{width:38px;height:38px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:17px}
.stat-box .sn{font-size:19px;font-weight:800;color:var(--ink)}
.stat-box .sd{font-size:11px;color:var(--gray-5)}
.filter-bar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;background:var(--white);padding:14px 16px;border-radius:var(--radius);border:1.5px solid var(--gray-2);margin-bottom:20px}
.filter-bar input[type=text]{border:1.5px solid var(--gray-2);border-radius:8px;padding:8px 13px;font-family:var(--font);font-size:13px;color:var(--ink);outline:none;flex:1;min-width:160px;background:var(--gray-0)}
.filter-bar select{border:1.5px solid var(--gray-2);border-radius:8px;padding:8px 13px;font-family:var(--font);font-size:13px;color:var(--ink);outline:none;background:var(--gray-0);cursor:pointer}
.btn-filter{padding:8px 18px;border-radius:8px;background:var(--blue);color:white;border:none;font-family:var(--font);font-size:13px;font-weight:700;cursor:pointer}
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
.kurir-name-cell{display:flex;align-items:center;gap:10px}
.kav{width:34px;height:34px;border-radius:9px;background:var(--blue-l);color:var(--blue-d);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:800;flex-shrink:0}
.badge{display:inline-flex;align-items:center;gap:4px;font-size:10.5px;font-weight:800;padding:3px 10px;border-radius:20px;white-space:nowrap}
.badge::before{content:'';width:5px;height:5px;border-radius:50%;background:currentColor}
.badge-green{background:var(--green-l);color:var(--green-d)}
.badge-gray{background:var(--gray-1);color:var(--gray-5)}
.action-cell{display:flex;gap:6px;flex-wrap:wrap}
.btn-sm{font-size:11px;font-weight:700;padding:5px 11px;border-radius:7px;cursor:pointer;border:1.5px solid transparent;white-space:nowrap;font-family:var(--font)}
.btn-sm-edit{background:var(--blue-l);color:var(--blue-d)}
.btn-sm-edit:hover{background:#cde0f7}
.btn-sm-on{background:var(--orange-l);color:var(--orange-d)}
.btn-sm-on:hover{background:#ffe4b8}
.btn-sm-off{background:var(--green-l);color:var(--green-d)}
.btn-sm-off:hover{background:#bbf7d0}
.btn-sm-del{background:var(--red-l);color:var(--red);border-color:#fca5a5}
.btn-sm-del:hover{background:#fecaca}
.empty-td{text-align:center;padding:52px;color:var(--gray-4);font-size:13px}
.modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:500;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .2s}
.modal-bg.open{opacity:1;pointer-events:all}
.modal{background:var(--white);border-radius:16px;padding:28px;width:400px;max-width:92vw;box-shadow:0 20px 60px rgba(0,0,0,.2)}
.modal-title{font-size:16px;font-weight:800;color:var(--ink);margin-bottom:3px}
.modal-sub{font-size:12px;color:var(--gray-5);margin-bottom:18px}
.modal-label{font-size:10.5px;font-weight:800;color:var(--gray-4);text-transform:uppercase;letter-spacing:.06em;margin-bottom:7px}
.modal input{width:100%;padding:10px 13px;border:1.5px solid var(--gray-2);border-radius:9px;font-family:var(--font);font-size:13px;color:var(--ink);outline:none;margin-bottom:16px;background:var(--gray-0)}
.modal-hint{font-size:11px;color:var(--gray-4);margin:-10px 0 16px}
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
    <a href="orders.php" class="nav-item">
      <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      Semua Order
      <?php if ($stat_proses > 0): ?><span class="nav-badge"><?php echo $stat_proses; ?></span><?php endif; ?>
    </a>
    <a href="kurir.php" class="nav-item active">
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
      <div>
        <div class="ph-title">Kelola Kurir 🚴</div>
        <div class="ph-sub">Tambah, ubah, dan atur status kurir aktif</div>
      </div>
      <button class="btn-add" onclick="openAdd()">+ Tambah Kurir</button>
    </section>

    <div class="content-area">
      <?php if ($flash): ?>
      <div class="flash flash-<?php echo $flash['type']==='ok'?'ok':'err'; ?>">
        <?php echo $flash['type']==='ok'?'✅':'❌'; ?> <?php echo htmlspecialchars($flash['msg']); ?>
      </div>
      <?php endif; ?>

      <div class="stat-row">
        <div class="stat-box">
          <div class="si" style="background:var(--blue-l)">🚴</div>
          <div><div class="sn"><?php echo $total_kurir; ?></div><div class="sd">Total kurir</div></div>
        </div>
        <div class="stat-box">
          <div class="si" style="background:var(--green-l)">🟢</div>
          <div><div class="sn"><?php echo $total_aktif; ?></div><div class="sd">Sedang aktif</div></div>
        </div>
        <div class="stat-box">
          <div class="si" style="background:var(--gray-1)">⚫</div>
          <div><div class="sn"><?php echo $total_kurir - $total_aktif; ?></div><div class="sd">Nonaktif</div></div>
        </div>
      </div>

      <form method="GET" class="filter-bar">
        <input type="text" name="q" placeholder="🔍 Cari nama / email kurir ..." value="<?php echo htmlspecialchars($search); ?>">
        <select name="aktif">
          <option value="SEMUA" <?php echo $filter_aktif==='SEMUA'?'selected':''; ?>>Semua Status</option>
          <option value="1" <?php echo $filter_aktif==='1'?'selected':''; ?>>Aktif</option>
          <option value="0" <?php echo $filter_aktif==='0'?'selected':''; ?>>Nonaktif</option>
        </select>
        <button type="submit" class="btn-filter">Filter</button>
        <?php if ($search || $filter_aktif!=='SEMUA'): ?>
        <a href="kurir.php" class="reset-link">× Reset</a>
        <?php endif; ?>
      </form>

      <div class="card">
        <div class="card-head">
          <div class="card-title">Daftar Kurir</div>
          <span class="count-pill"><?php echo $total_kurir; ?> kurir</span>
        </div>
        <div class="tbl-scroll">
          <table>
            <thead>
              <tr>
                <th>Kurir</th><th>Telepon</th><th>Status</th>
                <th>Order Aktif</th><th>Order Selesai</th><th>Bergabung</th><th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($kurirs)): ?>
              <tr><td class="empty-td" colspan="7">Belum ada kurir yang cocok dengan pencarian</td></tr>
              <?php else: foreach ($kurirs as $k): ?>
              <tr>
                <td>
                  <div class="kurir-name-cell">
                    <div class="kav"><?php echo strtoupper(mb_substr($k['nama'],0,2)); ?></div>
                    <div>
                      <div style="font-weight:700"><?php echo htmlspecialchars($k['nama']); ?></div>
                      <div style="font-size:11px;color:var(--gray-5)"><?php echo htmlspecialchars($k['email']); ?></div>
                    </div>
                  </div>
                </td>
                <td><?php echo htmlspecialchars($k['telepon'] ?? '—'); ?></td>
                <td>
                  <span class="badge <?php echo $k['aktif'] ? 'badge-green' : 'badge-gray'; ?>">
                    <?php echo $k['aktif'] ? 'Aktif' : 'Nonaktif'; ?>
                  </span>
                </td>
                <td><?php echo $k['order_aktif']; ?></td>
                <td><?php echo $k['order_selesai']; ?></td>
                <td style="font-size:12px;color:var(--gray-5)"><?php echo date('d/m/Y', strtotime($k['created_at'] ?? 'now')); ?></td>
                <td>
                  <div class="action-cell">
                    <button class="btn-sm btn-sm-edit"
                      onclick="openEdit(<?php echo (int)$k['id']; ?>, '<?php echo htmlspecialchars(addslashes($k['nama']), ENT_QUOTES); ?>', '<?php echo htmlspecialchars(addslashes($k['email']), ENT_QUOTES); ?>', '<?php echo htmlspecialchars(addslashes($k['telepon'] ?? ''), ENT_QUOTES); ?>')">
                      Edit
                    </button>
                    <form method="POST" action="kurir_action.php" style="margin:0" onsubmit="return confirm('<?php echo $k['aktif'] ? 'Nonaktifkan' : 'Aktifkan'; ?> kurir <?php echo htmlspecialchars(addslashes($k['nama']), ENT_QUOTES); ?>?');">
                      <input type="hidden" name="action" value="toggle">
                      <input type="hidden" name="id" value="<?php echo (int)$k['id']; ?>">
                      <button type="submit" class="btn-sm <?php echo $k['aktif'] ? 'btn-sm-on' : 'btn-sm-off'; ?>">
                        <?php echo $k['aktif'] ? 'Nonaktifkan' : 'Aktifkan'; ?>
                      </button>
                    </form>
                    <?php if ((int)$k['order_aktif'] === 0): ?>
                    <form method="POST" action="kurir_action.php" style="margin:0" onsubmit="return confirm('Hapus kurir <?php echo htmlspecialchars(addslashes($k['nama']), ENT_QUOTES); ?> secara permanen?');">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?php echo (int)$k['id']; ?>">
                      <button type="submit" class="btn-sm btn-sm-del">Hapus</button>
                    </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- MODAL TAMBAH -->
    <div class="modal-bg" id="modalAddBg">
      <div class="modal">
        <div class="modal-title">Tambah Kurir Baru</div>
        <div class="modal-sub">Akun kurir baru akan langsung berstatus aktif</div>
        <form method="POST" action="kurir_action.php">
          <input type="hidden" name="action" value="add">
          <div class="modal-label">Nama Lengkap</div>
          <input type="text" name="nama" required placeholder="cth: Budi Santoso">
          <div class="modal-label">Email</div>
          <input type="email" name="email" required placeholder="cth: budi@email.com">
          <div class="modal-label">No. Telepon</div>
          <input type="text" name="telepon" placeholder="cth: 081234567890">
          <div class="modal-label">Password</div>
          <input type="password" name="password" required minlength="6" placeholder="Minimal 6 karakter">
          <div class="modal-actions">
            <button type="button" class="btn btn-ghost" onclick="closeAdd()">Batal</button>
            <button type="submit" class="btn btn-primary">✓ Tambahkan</button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODAL EDIT -->
    <div class="modal-bg" id="modalEditBg">
      <div class="modal">
        <div class="modal-title">Edit Kurir</div>
        <div class="modal-sub" id="editSub">—</div>
        <form method="POST" action="kurir_action.php">
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="id" id="editId">
          <div class="modal-label">Nama Lengkap</div>
          <input type="text" name="nama" id="editNama" required>
          <div class="modal-label">Email</div>
          <input type="email" name="email" id="editEmail" required>
          <div class="modal-label">No. Telepon</div>
          <input type="text" name="telepon" id="editTelepon">
          <div class="modal-label">Password Baru (opsional)</div>
          <input type="password" name="password" minlength="6" placeholder="Kosongkan jika tidak ingin ubah">
          <div class="modal-hint">Isi hanya jika ingin mengganti password kurir ini.</div>
          <div class="modal-actions">
            <button type="button" class="btn btn-ghost" onclick="closeEdit()">Batal</button>
            <button type="submit" class="btn btn-primary">✓ Simpan</button>
          </div>
        </form>
      </div>
    </div>
  </main>
</div>

<nav class="bottom-nav">
  <a href="dashboard.php" class="nav-item"><svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>Dashboard</a>
  <a href="orders.php" class="nav-item"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>Order</a>
  <a href="kurir.php" class="nav-item active"><svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>Kurir</a>
  <a href="laporan.php" class="nav-item"><svg viewBox="0 0 24 24"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>Laporan</a>
</nav>

<script>
function confirmLogout(e){
  e.preventDefault();
  if (confirm('Yakin ingin keluar dari akun ini?')) window.location.href = '../logout.php';
  return false;
}
function openAdd(){ document.getElementById('modalAddBg').classList.add('open'); }
function closeAdd(){ document.getElementById('modalAddBg').classList.remove('open'); }
function openEdit(id, nama, email, telepon){
  document.getElementById('editId').value = id;
  document.getElementById('editNama').value = nama;
  document.getElementById('editEmail').value = email;
  document.getElementById('editTelepon').value = telepon;
  document.getElementById('editSub').textContent = 'Mengubah data untuk ' + nama;
  document.getElementById('modalEditBg').classList.add('open');
}
function closeEdit(){ document.getElementById('modalEditBg').classList.remove('open'); }
[document.getElementById('modalAddBg'), document.getElementById('modalEditBg')].forEach(function(bg){
  bg.addEventListener('click', function(e){ if (e.target === this) this.classList.remove('open'); });
});
document.addEventListener('keydown', function(e){
  if (e.key === 'Escape') {
    closeAdd(); closeEdit();
  }
});
</script>
</body>
</html>