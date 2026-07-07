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

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header("Location: dashboard.php"); exit; }

$stmt = $pdo->prepare("
    SELECT p.*, t.nama AS toko_nama, t.alamat AS toko_alamat,
           u.nama AS customer_nama, u.email AS customer_email, u.no_hp AS customer_hp,
           k.nama AS kurir_nama, k.no_hp AS kurir_hp,
           l.nama AS layanan_nama
    FROM washup_pesanan p
    JOIN laundry_toko t ON t.id = p.toko_id
    JOIN users u ON u.id = p.customer_id
    LEFT JOIN users k ON k.id = p.kurir_id
    LEFT JOIN laundry_layanan l ON l.id = p.layanan_id
    WHERE p.id = ?
");
$stmt->execute([$id]);
$o = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$o) {
    $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Order tidak ditemukan.'];
    header("Location: dashboard.php"); exit;
}

$kurir_list = $pdo->query("
    SELECT u.id, u.nama, kp.aktif
    FROM users u JOIN washup_kurir kp ON kp.user_id = u.id
    WHERE u.role = 'KURIR' ORDER BY kp.aktif DESC, u.nama
")->fetchAll(PDO::FETCH_ASSOC);

$status_flow = ['MENUNGGU_KONFIRMASI','DIKONFIRMASI','MENUNGGU_JEMPUT','DIJEMPUT','TIBA_DI_CUSTOMER','MENUJU_LAUNDRY','DIPROSES','SELESAI_CUCI','MENUNGGU_ANTAR','DIANTAR','SELESAI'];
$status_label = [
    'MENUNGGU_KONFIRMASI' => 'Menunggu konfirmasi', 'DIKONFIRMASI' => 'Dikonfirmasi',
    'MENUNGGU_JEMPUT' => 'Menunggu jemput', 'DIJEMPUT' => 'Dijemput kurir',
    'TIBA_DI_CUSTOMER' => 'Kurir tiba di lokasi', 'MENUJU_LAUNDRY' => 'Menuju laundry',
    'DIPROSES' => 'Sedang diproses', 'SELESAI_CUCI' => 'Selesai cuci',
    'MENUNGGU_ANTAR' => 'Menunggu antar', 'DIANTAR' => 'Sedang diantar',
    'SELESAI' => 'Selesai', 'DIBATALKAN' => 'Dibatalkan',
];
$badge_class = [
    'MENUNGGU_KONFIRMASI' => 'badge-gray', 'DIKONFIRMASI' => 'badge-blue', 'MENUNGGU_JEMPUT' => 'badge-orange',
    'DIJEMPUT' => 'badge-blue', 'TIBA_DI_CUSTOMER' => 'badge-blue', 'MENUJU_LAUNDRY' => 'badge-purple',
    'DIPROSES' => 'badge-purple', 'SELESAI_CUCI' => 'badge-teal', 'MENUNGGU_ANTAR' => 'badge-orange',
    'DIANTAR' => 'badge-blue', 'SELESAI' => 'badge-green', 'DIBATALKAN' => 'badge-red',
];
$current_idx = array_search($o['status_pesanan'], $status_flow);
$is_batal = $o['status_pesanan'] === 'DIBATALKAN';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>WashUp – Detail Order 📋</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
/* ── SHARED DESIGN SYSTEM (sama dengan dashboard.php, orders.php & kurir.php) ── */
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
html{scroll-behavior:smooth}
body{font-family:var(--font);background:var(--gray-0);color:var(--ink);min-height:100vh;display:flex;flex-direction:column}

/* ── TOPBAR ── */
.topbar{
  position:fixed;top:0;left:0;right:0;z-index:300;
  height:var(--topbar-h);background:var(--white);
  border-bottom:1px solid var(--gray-2);
  display:flex;align-items:center;padding:0 24px;gap:16px;
  box-shadow:0 1px 8px rgba(0,0,0,.06);
}
.logo{display:flex;align-items:center;gap:10px;text-decoration:none}
.logo-icon{width:36px;height:36px;background:#1a6bbf;border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.logo-icon svg{width:20px;height:20px;stroke:white;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.logo-text{font-size:18px;font-weight:800;color:var(--ink);letter-spacing:-.4px}
.logo-text span{color:var(--blue)}
.topbar-right{display:flex;align-items:center;gap:10px;margin-left:auto}
.notif-btn{width:38px;height:38px;border-radius:9px;background:var(--gray-0);border:1.5px solid var(--gray-2);display:flex;align-items:center;justify-content:center;cursor:pointer;position:relative;transition:all .2s;text-decoration:none}
.notif-btn:hover{background:var(--gray-1)}
.notif-btn svg{width:18px;height:18px;stroke:var(--gray-5);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.notif-dot{position:absolute;top:7px;right:7px;width:7px;height:7px;border-radius:50%;background:#ef4444;border:1.5px solid white}
.user-chip{display:flex;align-items:center;gap:8px;padding:6px 12px 6px 6px;background:var(--gray-0);border:1.5px solid var(--gray-2);border-radius:9px;cursor:pointer;transition:all .2s;font-size:13px;font-weight:700;color:var(--ink);text-decoration:none}
.user-chip:hover{background:#fee2e2;border-color:#fca5a5;color:var(--red)}
.user-av{width:28px;height:28px;border-radius:7px;background:linear-gradient(135deg,var(--purple),#a78bfa);display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;color:white}

/* ── LAYOUT ── */
.layout{margin-top:var(--topbar-h);display:flex;flex:1}

/* ── SIDEBAR ── */
.sidebar{width:var(--sidebar);flex-shrink:0;position:fixed;top:var(--topbar-h);left:0;bottom:0;background:var(--white);border-right:1px solid var(--gray-2);padding:20px 12px;display:flex;flex-direction:column;gap:2px;overflow-y:auto}
.nav-label{font-size:9.5px;font-weight:800;color:var(--gray-4);padding:14px 12px 6px;letter-spacing:.09em;text-transform:uppercase}
.nav-item{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:9px;text-decoration:none;font-size:13.5px;font-weight:600;color:var(--gray-5);transition:all .18s;position:relative;border:none;background:none;width:100%;text-align:left;cursor:pointer;font-family:var(--font)}
.nav-item svg{width:17px;height:17px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;flex-shrink:0}
.nav-item:hover{background:var(--gray-0);color:var(--ink)}
.nav-item.active{background:var(--blue-l);color:var(--blue);font-weight:700}
.nav-item.active svg{stroke:var(--blue)}
.nav-badge{margin-left:auto;background:var(--orange);color:white;font-size:10px;font-weight:800;padding:1px 7px;border-radius:20px;min-width:20px;text-align:center}
.sidebar-footer{margin-top:auto}
.logout-btn{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:9px;font-size:13.5px;font-weight:600;color:var(--gray-5);cursor:pointer;border:none;background:none;width:100%;text-align:left;transition:all .18s;font-family:var(--font)}
.logout-btn:hover{background:#fee2e2;color:var(--red)}
.logout-btn svg{width:17px;height:17px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}

/* ── MAIN ── */
.main{margin-left:var(--sidebar);flex:1;min-width:0}

/* ── PAGE HEADER ── */
.page-header{background:linear-gradient(135deg,#1a5fa8 0%,#1e7ec8 50%,#4da6e8 100%);padding:28px 40px;position:relative;overflow:hidden}
.page-header::after{content:'';position:absolute;right:-40px;top:-40px;width:220px;height:220px;border-radius:50%;background:rgba(255,255,255,.06);pointer-events:none}
.ph-inner{position:relative;z-index:1}
.ph-title{font-size:20px;font-weight:800;color:white;margin-bottom:3px}
.ph-sub{font-size:13px;color:rgba(255,255,255,.78)}

/* ── METRICS ── */
.metrics-bar{background:var(--white);border-bottom:1px solid var(--gray-2);padding:14px 40px;display:flex;align-items:center;gap:0;overflow-x:auto}
.metric-item{display:flex;align-items:center;gap:12px;padding:0 28px 0 0;flex-shrink:0}
.metric-item:not(:first-child){padding-left:28px;border-left:1px solid var(--gray-2)}
.metric-icon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0}
.m-blue{background:rgba(26,107,191,.1)}
.m-green{background:var(--green-l)}
.m-orange{background:var(--orange-l)}
.m-purple{background:var(--purple-l)}
.m-teal{background:var(--teal-l)}
.m-red{background:var(--red-l)}
.metric-num{font-size:20px;font-weight:800;color:var(--ink)}
.metric-desc{font-size:11px;color:var(--gray-5);margin-top:1px}

/* ── CONTENT ── */
.content-area{padding:24px 40px 48px}

/* ── FLASH ── */
.flash{display:flex;align-items:center;gap:10px;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:13px;font-weight:600;border:1.5px solid}
.flash-ok{background:#f0fdf4;border-color:#bbf7d0;color:var(--green-d)}
.flash-err{background:var(--red-l);border-color:#fca5a5;color:var(--red)}

/* ── FILTER BAR ── */
.filter-bar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;background:var(--white);padding:14px 16px;border-radius:var(--radius);border:1.5px solid var(--gray-2);margin-bottom:20px}
.filter-bar input[type=text],.filter-bar input[type=date]{border:1.5px solid var(--gray-2);border-radius:8px;padding:8px 13px;font-family:var(--font);font-size:13px;color:var(--ink);outline:none;flex:1;min-width:140px;transition:border-color .2s;background:var(--gray-0)}
.filter-bar input[type=text]:focus,.filter-bar input[type=date]:focus{border-color:var(--blue);background:var(--white)}
.filter-bar select{border:1.5px solid var(--gray-2);border-radius:8px;padding:8px 13px;font-family:var(--font);font-size:13px;color:var(--ink);outline:none;background:var(--gray-0);cursor:pointer;transition:border-color .2s}
.filter-bar select:focus{border-color:var(--blue)}
.btn-filter{padding:8px 18px;border-radius:8px;background:var(--blue);color:white;border:none;font-family:var(--font);font-size:13px;font-weight:700;cursor:pointer;transition:background .2s}
.btn-filter:hover{background:var(--blue-d)}
.reset-link{font-size:13px;color:var(--gray-5);text-decoration:none}
.reset-link:hover{color:var(--ink)}

/* ── TWO COL ── */
.two-col{display:grid;grid-template-columns:1fr 310px;gap:20px;align-items:start}

/* ── CARD ── */
.card{background:var(--white);border-radius:var(--radius);border:1.5px solid var(--gray-2);overflow:hidden;box-shadow:var(--shadow)}
.card-head{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--gray-2)}
.card-title{font-size:14px;font-weight:800;color:var(--ink)}
.count-pill{font-size:11.5px;color:var(--gray-5);background:var(--gray-1);padding:3px 12px;border-radius:20px;font-weight:600;border:1px solid var(--gray-2)}

/* ── TABLE ── */
.tbl-scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse}
thead tr{background:var(--gray-0)}
th{text-align:left;padding:9px 14px;font-size:10px;font-weight:800;color:var(--gray-4);text-transform:uppercase;letter-spacing:.07em;border-bottom:1px solid var(--gray-2);white-space:nowrap}
td{padding:11px 14px;font-size:13px;border-bottom:1px solid var(--gray-1);vertical-align:middle;color:var(--ink)}
tr:last-child td{border-bottom:none}
tr:hover td{background:var(--gray-0)}

/* ── BADGES ── */
.badge{display:inline-flex;align-items:center;gap:4px;font-size:10.5px;font-weight:800;padding:3px 10px;border-radius:20px;white-space:nowrap}
.badge::before{content:'';width:5px;height:5px;border-radius:50%;background:currentColor;flex-shrink:0}
.badge-gray{background:var(--gray-1);color:var(--gray-5)}
.badge-blue{background:var(--blue-l);color:var(--blue-d)}
.badge-orange{background:var(--orange-l);color:var(--orange-d)}
.badge-purple{background:var(--purple-l);color:var(--purple)}
.badge-teal{background:var(--teal-l);color:var(--teal)}
.badge-green{background:var(--green-l);color:var(--green-d)}
.badge-red{background:var(--red-l);color:var(--red)}

/* ── TABLE CELLS ── */
.code-id{font-size:12px;font-weight:800;color:var(--ink)}
.code-time{font-size:10px;color:var(--gray-4);margin-top:2px}
.total-val{font-weight:700;white-space:nowrap}

/* ── ASSIGN BUTTON ── */
.btn-assign{font-size:11.5px;font-weight:700;padding:5px 12px;border-radius:7px;cursor:pointer;border:none;transition:all .2s;display:inline-flex;align-items:center;gap:5px;white-space:nowrap}
.btn-assign.unassigned{background:var(--blue-l);color:var(--blue)}
.btn-assign.unassigned:hover{background:#cde0f7}
.btn-assign.assigned{background:var(--gray-1);color:var(--gray-5);border:1px solid var(--gray-2)}
.btn-assign.assigned:hover{background:var(--gray-2);color:var(--ink)}
.link-detail{font-size:12px;color:var(--blue);font-weight:700;text-decoration:none}
.link-detail:hover{text-decoration:underline}
.empty-td{text-align:center;padding:52px;color:var(--gray-4);font-size:13px}

/* ── SIDEBAR WIDGETS ── */
.kurir-row{display:flex;align-items:center;gap:10px;padding:11px 16px;border-bottom:1px solid var(--gray-1);transition:background .15s}
.kurir-row:last-child{border-bottom:none}
.kurir-row:hover{background:var(--gray-0)}
.kurir-av{width:34px;height:34px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;flex-shrink:0}
.kav-blue{background:var(--blue-l);color:var(--blue-d)}
.kav-green{background:var(--green-l);color:var(--green-d)}
.kav-orange{background:var(--orange-l);color:var(--orange-d)}
.kav-purple{background:var(--purple-l);color:var(--purple)}
.kurir-name{font-size:13px;font-weight:700;color:var(--ink)}
.kurir-sub{font-size:11px;color:var(--gray-5);margin-top:1px}
.online-pip{width:8px;height:8px;border-radius:50%;flex-shrink:0}
.pip-on{background:var(--green);box-shadow:0 0 0 2px var(--green-l)}
.pip-off{background:var(--gray-3)}
.kurir-empty{padding:20px 16px;text-align:center;font-size:12px;color:var(--gray-4)}

/* ── CHART ── */
.chart-wrap{padding:14px 16px}
.chart-bars{display:flex;align-items:flex-end;gap:5px;height:72px;margin-bottom:6px}
.bar-col{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px}
.bar{width:100%;border-radius:4px 4px 0 0;background:var(--gray-2);min-height:4px;transition:height .4s}
.bar.today{background:var(--blue)}
.bar-lbl{font-size:9px;color:var(--gray-4);font-weight:600}
.chart-legend{display:flex;align-items:center;gap:8px;margin-top:8px;font-size:11px;color:var(--gray-5)}
.legend-dot{width:8px;height:8px;border-radius:2px}

/* ── MODAL ── */
.modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:500;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .2s;backdrop-filter:blur(2px)}
.modal-bg.open{opacity:1;pointer-events:all}
.modal{background:var(--white);border-radius:16px;padding:28px;width:380px;max-width:92vw;transform:translateY(12px);transition:transform .22s;box-shadow:0 20px 60px rgba(0,0,0,.2);border:1px solid var(--gray-2)}
.modal-bg.open .modal{transform:translateY(0)}
.modal-title{font-size:16px;font-weight:800;color:var(--ink);margin-bottom:3px}
.modal-sub{font-size:12px;color:var(--gray-5);margin-bottom:18px}
.modal-label{font-size:10.5px;font-weight:800;color:var(--gray-4);text-transform:uppercase;letter-spacing:.06em;margin-bottom:7px}
.modal select,.modal input{width:100%;padding:10px 13px;border:1.5px solid var(--gray-2);border-radius:9px;font-family:var(--font);font-size:13px;color:var(--ink);outline:none;margin-bottom:18px;background:var(--gray-0)}
.modal select:focus,.modal input:focus{border-color:var(--blue)}
.modal-actions{display:flex;gap:10px}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 18px;border-radius:9px;font-family:var(--font);font-size:13px;font-weight:700;cursor:pointer;border:none;transition:all .2s;flex:1}
.btn-primary{background:var(--blue);color:white}
.btn-primary:hover{background:var(--blue-d)}
.btn-ghost{background:transparent;color:var(--gray-5);border:1.5px solid var(--gray-2)}
.btn-ghost:hover{background:var(--gray-1);color:var(--ink)}
.btn-danger{background:var(--red-l);color:var(--red);border:1.5px solid #fca5a5}
.btn-danger:hover{background:#fecaca}
.btn-success{background:var(--green-l);color:var(--green-d);border:1.5px solid #bbf7d0}
.btn-success:hover{background:#bbf7d0}

/* ── TIMELINE (detail order) ── */
.timeline{position:relative;padding-left:28px}
.timeline::before{content:'';position:absolute;left:8px;top:4px;bottom:4px;width:2px;background:var(--gray-2)}
.tl-item{position:relative;padding-bottom:20px}
.tl-item:last-child{padding-bottom:0}
.tl-dot{position:absolute;left:-28px;top:2px;width:18px;height:18px;border-radius:50%;background:var(--gray-2);border:3px solid var(--white);box-shadow:0 0 0 1.5px var(--gray-3)}
.tl-item.done .tl-dot{background:var(--green);box-shadow:0 0 0 1.5px var(--green)}
.tl-item.current .tl-dot{background:var(--blue);box-shadow:0 0 0 1.5px var(--blue)}
.tl-title{font-size:13px;font-weight:700;color:var(--ink)}
.tl-item:not(.done):not(.current) .tl-title{color:var(--gray-4);font-weight:600}
.tl-time{font-size:11px;color:var(--gray-4);margin-top:1px}

/* ── INFO GRID (detail order) ── */
.info-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px 24px;padding:18px}
.info-item label{display:block;font-size:10.5px;font-weight:800;color:var(--gray-4);text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px}
.info-item div{font-size:13.5px;font-weight:600;color:var(--ink)}
@media(max-width:600px){.info-grid{grid-template-columns:1fr}}

/* ── NOTIF LIST ── */
.notif-item{display:flex;gap:12px;padding:16px 18px;border-bottom:1px solid var(--gray-1);align-items:flex-start}
.notif-item:last-child{border-bottom:none}
.notif-ic{width:38px;height:38px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0}
.notif-title{font-size:13.5px;font-weight:700;color:var(--ink)}
.notif-desc{font-size:12.5px;color:var(--gray-5);margin-top:2px;line-height:1.4}
.notif-time{font-size:11px;color:var(--gray-4);margin-top:4px}

/* ── RESPONSIVE ── */
@media(max-width:1100px){.two-col{grid-template-columns:1fr}}
@media(max-width:768px){
  :root{--sidebar:0px}
  .sidebar{display:none}
  .main{margin-left:0}
  .page-header,.metrics-bar{padding-left:16px;padding-right:16px}
  .content-area{padding:14px 14px 80px}
  .info-grid{padding:14px}
}
@media(min-width:769px){.bottom-nav{display:none!important}}
.bottom-nav{position:fixed;bottom:0;left:0;right:0;z-index:200;background:var(--white);border-top:1px solid var(--gray-2);display:flex}
.bottom-nav .nav-item{flex:1;flex-direction:column;align-items:center;padding:10px 0 14px;font-size:10px;font-weight:700;color:var(--gray-5);gap:4px;border-radius:0;background:none}
.bottom-nav .nav-item svg{width:22px;height:22px}
.bottom-nav .nav-item.active{color:var(--blue);background:none}
</style>

</head>
<body>

<!-- ══ TOP BAR ══ -->
<header class="topbar">
  <a class="logo" href="dashboard.php">
    <div class="logo-icon">
      <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
    </div>
    <span class="logo-text">Wash<span>Up</span></span>
  </a>
  <div class="topbar-right">
    <a href="notifikasi.php" class="notif-btn" title="Notifikasi">
      <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      <?php if (!empty($notif_unread)): ?><div class="notif-dot"></div><?php endif; ?>
    </a>
    <a href="#" class="user-chip" title="Klik untuk keluar" onclick="return confirmLogout(event)">
      <div class="user-av"><?php echo strtoupper(mb_substr($username, 0, 1)); ?></div>
      <?php echo htmlspecialchars($username); ?>
    </a>
  </div>
</header>

<div class="layout">
<!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="nav-label">Manajemen</div>
    <a href="dashboard.php" class="nav-item">
      <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
      Dashboard
    </a>
    <a href="orders.php" class="nav-item active">
      <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      Semua Order
      <?php if ($stat_proses > 0): ?>
      <span class="nav-badge"><?php echo $stat_proses; ?></span>
      <?php endif; ?>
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
      <div class="ph-inner">
        <div class="ph-title">Detail Order 📋</div>
        <div class="ph-sub">Informasi lengkap dan pengelolaan status pesanan</div>
      </div>
    </section>

    <div class="content-area" style="padding-top:24px">
      <div style="margin-bottom:16px">
        <a href="dashboard.php" class="link-detail">&larr; Kembali ke Dashboard</a>
      </div>

      <?php if ($flash): ?>
      <div class="flash flash-<?php echo $flash['type']==='ok' ? 'ok' : 'err'; ?>">
        <?php echo $flash['type']==='ok' ? '✅' : '❌'; ?>
        <?php echo htmlspecialchars($flash['msg']); ?>
      </div>
      <?php endif; ?>

      <div class="two-col">
        <div>
          <div class="card" style="margin-bottom:16px">
            <div class="card-head">
              <div class="card-title">Pesanan #<?php echo htmlspecialchars($o['kode_pesanan']); ?></div>
              <span class="badge <?php echo $badge_class[$o['status_pesanan']] ?? 'badge-gray'; ?>">
                <?php echo $status_label[$o['status_pesanan']] ?? $o['status_pesanan']; ?>
              </span>
            </div>
            <div class="info-grid">
              <div class="info-item"><label>Pelanggan</label><div><?php echo htmlspecialchars($o['customer_nama']); ?></div></div>
              <div class="info-item"><label>Kontak Pelanggan</label><div><?php echo htmlspecialchars($o['customer_hp'] ?? $o['customer_email']); ?></div></div>
              <div class="info-item"><label>Toko</label><div><?php echo htmlspecialchars($o['toko_nama']); ?></div></div>
              <div class="info-item"><label>Layanan</label><div><?php echo htmlspecialchars($o['layanan_nama'] ?? '—'); ?></div></div>
              <div class="info-item"><label>Kurir</label><div><?php echo htmlspecialchars($o['kurir_nama'] ?? 'Belum ditugaskan'); ?></div></div>
              <div class="info-item"><label>Total</label><div>Rp <?php echo number_format((float)$o['total'],0,',','.'); ?></div></div>
              <div class="info-item"><label>Alamat Jemput</label><div><?php echo htmlspecialchars($o['alamat_jemput'] ?? '—'); ?></div></div>
              <div class="info-item"><label>Alamat Antar</label><div><?php echo htmlspecialchars($o['alamat_antar'] ?? '—'); ?></div></div>
              <div class="info-item"><label>Dibuat</label><div><?php echo date('d M Y, H:i', strtotime($o['created_at'])); ?></div></div>
              <div class="info-item"><label>Terakhir Diperbarui</label><div><?php echo $o['updated_at'] ? date('d M Y, H:i', strtotime($o['updated_at'])) : '—'; ?></div></div>
              <?php if (!empty($o['catatan'])): ?>
              <div class="info-item" style="grid-column:1/-1"><label>Catatan</label><div><?php echo htmlspecialchars($o['catatan']); ?></div></div>
              <?php endif; ?>
            </div>
          </div>

          <div class="card">
            <div class="card-head"><div class="card-title">⚙️ Ubah Status &amp; Kurir</div></div>
            <div style="padding:18px">
              <form method="POST" action="update_status.php" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;margin-bottom:14px">
                <input type="hidden" name="pesanan_id" value="<?php echo $o['id']; ?>">
                <div style="flex:1;min-width:180px">
                  <div class="modal-label">Status Pesanan</div>
                  <select name="status_pesanan" style="width:100%;padding:9px 12px;border:1.5px solid var(--gray-2);border-radius:8px;font-family:var(--font);font-size:13px;background:var(--gray-0)">
                    <?php foreach ($status_label as $key => $lbl): ?>
                    <option value="<?php echo $key; ?>" <?php echo $o['status_pesanan']===$key?'selected':''; ?>><?php echo $lbl; ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <button type="submit" class="btn btn-primary" style="flex:0 0 auto">✓ Update Status</button>
              </form>
              <form method="POST" action="assign_kurir.php" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
                <input type="hidden" name="pesanan_id" value="<?php echo $o['id']; ?>">
                <input type="hidden" name="redirect" value="detail_order.php?id=<?php echo $o['id']; ?>">
                <div style="flex:1;min-width:180px">
                  <div class="modal-label">Assign / Ganti Kurir</div>
                  <select name="kurir_id" style="width:100%;padding:9px 12px;border:1.5px solid var(--gray-2);border-radius:8px;font-family:var(--font);font-size:13px;background:var(--gray-0)">
                    <option value="">— Tidak ada —</option>
                    <?php foreach ($kurir_list as $k): ?>
                    <option value="<?php echo $k['id']; ?>" <?php echo ($o['kurir_id']==$k['id'])?'selected':''; ?>>
                      <?php echo htmlspecialchars($k['nama']); ?> <?php echo $k['aktif']?'🟢':'⚫'; ?>
                    </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <button type="submit" class="btn btn-primary" style="flex:0 0 auto">✓ Assign Kurir</button>
              </form>
              <?php if (!$is_batal && $o['status_pesanan'] !== 'SELESAI'): ?>
              <form method="POST" action="update_status.php" style="margin-top:14px" onsubmit="return confirm('Yakin ingin membatalkan pesanan ini?')">
                <input type="hidden" name="pesanan_id" value="<?php echo $o['id']; ?>">
                <input type="hidden" name="status_pesanan" value="DIBATALKAN">
                <button type="submit" class="btn btn-danger">✕ Batalkan Pesanan</button>
              </form>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-head"><div class="card-title">🕓 Timeline Status</div></div>
          <div style="padding:20px 20px 20px 32px">
            <?php if ($is_batal): ?>
            <div class="timeline">
              <div class="tl-item done">
                <div class="tl-dot"></div>
                <div class="tl-title">Pesanan Dibatalkan</div>
                <div class="tl-time"><?php echo date('d M Y, H:i', strtotime($o['updated_at'] ?? $o['created_at'])); ?></div>
              </div>
            </div>
            <?php else: ?>
            <div class="timeline">
              <?php foreach ($status_flow as $i => $s):
                $cls = $i < $current_idx ? 'done' : ($i === $current_idx ? 'current' : '');
              ?>
              <div class="tl-item <?php echo $cls; ?>">
                <div class="tl-dot"></div>
                <div class="tl-title"><?php echo $status_label[$s]; ?></div>
                <?php if ($i === $current_idx): ?>
                <div class="tl-time">Status saat ini</div>
                <?php endif; ?>
              </div>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

  </main>
</div>
<!-- BOTTOM NAV (mobile) -->
<nav class="bottom-nav">
  <a href="dashboard.php" class="nav-item">
    <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
    Dashboard
  </a>
  <a href="orders.php" class="nav-item active">
    <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
    Order
  </a>
  <a href="kurir.php" class="nav-item">
    <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
    Kurir
  </a>
  <a href="laporan.php" class="nav-item">
    <svg viewBox="0 0 24 24"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
    Laporan
  </a>
</nav>

<script>

function confirmLogout(e){
  e.preventDefault();
  if (confirm('Yakin ingin keluar dari akun ini?')) {
    window.location.href = '../logout.php';
  }
  return false;
}


</script>
</body>
</html>