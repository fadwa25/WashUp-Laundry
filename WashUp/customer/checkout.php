<?php
/**
 * customer/checkout.php — FINAL (dengan Agreement Modal)
 */

session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'CUSTOMER') {
    header('Location: ../index.php'); exit;
}
if (empty($_SESSION['checkout_cart'])) {
    header('Location: home.php'); exit;
}

$user_id = (int)$_SESSION['user_id'];
$cart    = $_SESSION['checkout_cart'];
$toko_id = $cart['toko_id'];

$stmt = $pdo->prepare("SELECT * FROM laundry_toko WHERE id = ?");
$stmt->execute([$toko_id]);
$toko = $stmt->fetch();
if (!$toko) { header('Location: home.php'); exit; }

$stmt = $pdo->prepare("SELECT * FROM washup_alamat WHERE user_id = ? ORDER BY is_utama DESC, id DESC");
$stmt->execute([$user_id]);
$alamat_list = $stmt->fetchAll();

$cart_json = json_encode($cart, JSON_UNESCAPED_UNICODE);

$dates = [];
for ($i = 0; $i < 7; $i++) {
    $ts = strtotime("+$i day");
    $dates[] = [
        'value' => date('Y-m-d', $ts),
        'label' => ($i === 0 ? 'Hari ini' : ($i === 1 ? 'Besok' : '')),
        'day'   => date('l', $ts),
        'date'  => date('d M', $ts),
    ];
}
$day_id = ['Monday'=>'Sen','Tuesday'=>'Sel','Wednesday'=>'Rab',
           'Thursday'=>'Kam','Friday'=>'Jum','Saturday'=>'Sab','Sunday'=>'Min'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0"/>
<title>Checkout – <?php echo htmlspecialchars($toko['nama']); ?></title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --blue:#1a6bbf;
  --blue-d:#155299;
  --blue-l:#e8f0fe;
  --blue-bg:rgba(26,107,191,.09);
  --green:#16a34a;
  --green-l:#dcfce7;
  --green-d:#15803d;
  --orange:#f57c00;
  --orange-l:#fff3e0;
  --red:#d32f2f;
  --red-l:#fee2e2;
  --gray-0:#f8f9fc;
  --gray-1:#f1f3f6;
  --gray-2:#e4e8ef;
  --gray-3:#d1d7e0;
  --gray-4:#94a3b8;
  --gray-5:#64748b;
  --ink:#1e293b;
  --white:#fff;
  --font:'Plus Jakarta Sans',sans-serif;
}

html{scroll-behavior:smooth}
body{
  font-family:var(--font);
  background:var(--gray-0);
  color:var(--ink);
  min-height:100vh;
  padding-bottom:120px;
}

/* ══ DESKTOP SHELL ══ */
@media(min-width:900px){
  body{padding-bottom:0}
  .desktop-shell{
    display:flex;
    max-width:1100px;
    margin:0 auto;
    gap:0;
    padding:28px 24px 80px;
    align-items:flex-start;
  }
  .left-col{flex:1;min-width:0}
  .right-col{
    width:320px;
    flex-shrink:0;
    position:sticky;
    top:24px;
    margin-left:20px;
  }
}
@media(max-width:899px){
  .desktop-shell{display:block;padding-bottom:130px}
  .right-col{display:none}
}

/* ══ TOKO HEADER ══ */
.toko-header{
  position:relative;
  background:var(--gray-1);
}
@media(min-width:900px){
  .toko-header{border-radius:16px;overflow:hidden;margin-bottom:16px}
}
.toko-hero{width:100%;height:180px;object-fit:cover;display:block}
@media(min-width:900px){.toko-hero{height:200px}}
.toko-hero-overlay{
  position:absolute;inset:0;
  background:linear-gradient(to bottom,rgba(0,0,0,.12) 0%,rgba(0,0,0,.68) 100%);
}
.toko-hero-info{position:absolute;bottom:0;left:0;right:0;padding:16px 20px}
.toko-hero-name{font-size:20px;font-weight:800;color:white;
  text-shadow:0 1px 4px rgba(0,0,0,.4);margin-bottom:3px}
.toko-hero-sub{font-size:12px;color:rgba(255,255,255,.82);
  display:flex;align-items:center;gap:5px}
.toko-hero-sub svg{width:12px;height:12px;stroke:rgba(255,255,255,.8);
  fill:none;stroke-width:2;flex-shrink:0}

.topbar-float{
  position:absolute;top:0;left:0;right:0;z-index:30;
  display:flex;align-items:center;justify-content:space-between;
  padding:14px 18px;
}
.back-btn{
  width:36px;height:36px;border-radius:50%;border:none;
  background:rgba(0,0,0,.35);backdrop-filter:blur(4px);
  display:flex;align-items:center;justify-content:center;
  cursor:pointer;flex-shrink:0;transition:background .2s;
}
.back-btn:hover{background:rgba(0,0,0,.5)}
.back-btn svg{width:20px;height:20px;stroke:white;fill:none;
  stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}
.page-title-float{
  font-size:14px;font-weight:800;color:white;
  background:rgba(0,0,0,.3);backdrop-filter:blur(4px);
  padding:6px 14px;border-radius:20px;
  text-shadow:0 1px 3px rgba(0,0,0,.3);
}

/* ══ SECTION CARD ══ */
.kat-section{margin-bottom:8px}
@media(min-width:900px){
  .kat-section{
    background:white;border-radius:14px;
    border:1.5px solid var(--gray-2);
    margin-bottom:12px;overflow:hidden;
  }
}
.kat-head{
  background:var(--white);
  padding:18px 18px 10px;
  border-top:8px solid var(--gray-0);
}
@media(min-width:900px){.kat-head{border-top:none;border-bottom:1px solid var(--gray-1)}}
.kat-title{
  font-size:13px;font-weight:800;letter-spacing:.5px;
  text-transform:uppercase;display:flex;align-items:center;
  gap:7px;color:var(--ink);
}

/* ══ ITEM LIST ══ */
.item-list{background:var(--white)}
@media(min-width:900px){
  .item-list{display:grid;grid-template-columns:repeat(2,1fr)}
  .item-card{border-right:1px solid var(--gray-1);border-bottom:1px solid var(--gray-1)}
  .item-card:nth-child(2n){border-right:none}
}
.item-card{
  display:flex;align-items:center;gap:12px;
  padding:14px 18px;
  border-bottom:1px solid var(--gray-1);
}
.item-card:last-child{border-bottom:none}
.item-icon{
  width:48px;height:48px;border-radius:12px;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
  font-size:20px;
}
.item-info{flex:1;min-width:0}
.item-name{font-size:13.5px;font-weight:700;color:var(--ink)}
.item-sub{font-size:11.5px;color:var(--gray-5);margin-top:2px;line-height:1.45}
.item-price{font-size:12.5px;font-weight:700;color:var(--blue);margin-top:3px}
.item-pen-tag{
  display:inline-flex;align-items:center;gap:3px;
  font-size:10px;font-weight:700;padding:2px 8px;
  border-radius:20px;margin-top:4px;
  background:var(--gray-1);color:var(--gray-5);
}

/* ══ TOKO INFO ROW ══ */
.toko-info-row{
  background:white;display:flex;border-bottom:1px solid var(--gray-1);
}
@media(min-width:900px){
  .toko-info-row{border-radius:12px;border:1.5px solid var(--gray-2);margin-bottom:12px;overflow:hidden}
}
.toko-info-chip{
  flex:1;display:flex;flex-direction:column;
  align-items:center;padding:12px 8px;gap:3px;
  border-right:1px solid var(--gray-1);
}
.toko-info-chip:last-child{border-right:none}
.tic-icon{font-size:16px}
.tic-val{font-size:12px;font-weight:800;color:var(--ink)}
.tic-lbl{font-size:10px;color:var(--gray-5)}

/* ══ ALAMAT ══ */
.addr-item{
  display:flex;align-items:flex-start;gap:12px;
  padding:14px 18px;border-bottom:1px solid var(--gray-1);
  cursor:pointer;transition:background .15s;background:white;
}
.addr-item:last-child{border-bottom:none}
.addr-item:hover{background:var(--gray-0)}
.addr-item.selected{background:rgba(26,107,191,.05);border-left:3px solid var(--blue)}
.addr-radio{width:18px;height:18px;accent-color:var(--blue);flex-shrink:0;margin-top:2px}
.addr-info{flex:1}
.addr-label{font-size:13px;font-weight:800;display:flex;align-items:center;gap:6px}
.badge-utama{font-size:10px;font-weight:700;background:var(--blue);color:white;padding:2px 8px;border-radius:20px}
.addr-name{font-size:12px;color:var(--gray-5);margin-top:3px}
.addr-full{font-size:12px;color:var(--ink);margin-top:3px;line-height:1.5}
.ongkir-chip{
  display:inline-flex;align-items:center;gap:4px;
  font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;
  background:var(--orange-l);color:var(--orange);margin-top:5px;
}
.addr-empty{padding:32px 18px;text-align:center;color:var(--gray-5);background:white}
.addr-empty .ei{font-size:38px;margin-bottom:8px}
.addr-empty p{font-size:13px;line-height:1.6}
.btn-add-addr{
  display:flex;align-items:center;justify-content:center;gap:8px;
  padding:13px 18px;font-family:var(--font);font-size:14px;font-weight:700;
  color:var(--blue);background:var(--blue-bg);border:none;
  width:100%;cursor:pointer;transition:background .2s;
}
.btn-add-addr:hover{background:rgba(26,107,191,.15)}
.sec-action{
  font-size:12px;font-weight:700;color:var(--blue);
  text-decoration:none;padding:4px 12px;border-radius:8px;
  background:var(--blue-bg);transition:background .2s;
}
.sec-action:hover{background:rgba(26,107,191,.15)}

/* ══ DATE SCROLL ══ */
.date-scroll{
  display:flex;gap:8px;overflow-x:auto;
  padding:14px 18px;scrollbar-width:none;background:white;
}
.date-scroll::-webkit-scrollbar{display:none}
.date-chip{
  flex-shrink:0;padding:10px 13px;border-radius:10px;
  border:1.5px solid var(--gray-2);background:white;
  cursor:pointer;text-align:center;transition:all .2s;min-width:58px;
}
.date-chip:hover{border-color:var(--blue)}
.date-chip.active{border-color:var(--blue);background:var(--blue-bg)}
.dc-day{font-size:10px;font-weight:700;color:var(--gray-5)}
.date-chip.active .dc-day{color:var(--blue)}
.dc-date{font-size:14px;font-weight:800;color:var(--ink);margin-top:3px}
.date-chip.active .dc-date{color:var(--blue)}
.dc-label{font-size:10px;color:var(--blue);font-weight:700;margin-top:2px}

/* ══ SESI ══ */
.sesi-wrap{display:flex;gap:10px;padding:0 18px 16px;background:white}
.sesi-card{
  flex:1;border:1.5px solid var(--gray-2);border-radius:12px;
  padding:14px;cursor:pointer;transition:all .2s;position:relative;
}
.sesi-card:hover{border-color:var(--blue)}
.sesi-card.active{border-color:var(--blue);background:var(--blue-bg)}
.sesi-card input[type=radio]{position:absolute;top:11px;right:11px;
  width:17px;height:17px;accent-color:var(--blue)}
.sesi-icon{font-size:22px;margin-bottom:5px}
.sesi-name{font-size:14px;font-weight:800;color:var(--ink)}
.sesi-card.active .sesi-name{color:var(--blue)}
.sesi-time{font-size:12px;color:var(--gray-5);margin-top:2px}
.sesi-note{font-size:11px;color:var(--gray-4);margin-top:3px;line-height:1.4}

/* ══ PEMBAYARAN ══ */
.pay-opt{
  display:flex;align-items:center;gap:12px;
  padding:14px 18px;border-bottom:1px solid var(--gray-1);
  cursor:pointer;transition:background .15s;background:white;
}
.pay-opt:last-of-type{border-bottom:none}
.pay-opt:hover{background:var(--gray-0)}
.pay-opt.selected{background:rgba(26,107,191,.05);border-left:3px solid var(--blue)}
.pay-icon{width:44px;height:44px;border-radius:12px;
  display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0}
.pay-info{flex:1}
.pay-name{font-size:14px;font-weight:700;color:var(--ink)}
.pay-desc{font-size:12px;color:var(--gray-5);margin-top:2px}
.pay-radio{width:18px;height:18px;accent-color:var(--blue)}

.rekening-box{
  margin:0 18px 14px;padding:14px;border-radius:12px;
  background:var(--blue-bg);border:1.5px solid rgba(26,107,191,.25);display:none;
}
.rekening-box.show{display:block}
.rek-title{font-size:12px;font-weight:800;color:var(--blue);margin-bottom:8px}
.rek-row{display:flex;justify-content:space-between;align-items:center;
  padding:6px 0;border-bottom:1px solid rgba(26,107,191,.12)}
.rek-row:last-child{border-bottom:none}
.rek-key{font-size:12px;color:var(--gray-5)}
.rek-val{font-size:13px;font-weight:700;color:var(--ink)}
.rek-copy{font-size:11px;color:var(--blue);font-weight:700;cursor:pointer;
  padding:3px 9px;border-radius:6px;background:rgba(26,107,191,.1)}
.rek-copy:hover{background:rgba(26,107,191,.2)}

.catatan-area{padding:0 18px 16px;background:white}
.catatan-area textarea{
  width:100%;border:1.5px solid var(--gray-2);
  border-radius:10px;padding:12px;font-family:var(--font);
  font-size:13px;resize:none;outline:none;transition:border-color .2s;
  color:var(--ink);background:var(--gray-0);
}
.catatan-area textarea:focus{border-color:var(--blue);background:white}

/* ══ BIAYA ROWS ══ */
.biaya-row{
  display:flex;justify-content:space-between;align-items:center;
  padding:10px 18px;font-size:13px;background:white;
}
.biaya-row span:first-child{color:var(--gray-5)}
.biaya-row span:last-child{font-weight:700;color:var(--ink)}
.biaya-row.total{
  font-size:15px;font-weight:800;
  border-top:2px solid var(--gray-1);padding-top:14px;margin-top:2px;
}
.biaya-row.total span:last-child{color:var(--blue)}

/* ══ RIGHT PANEL ══ */
.panel{background:white;border-radius:14px;border:1.5px solid var(--gray-2);overflow:hidden}
.panel-head{padding:14px 18px;border-bottom:1px solid var(--gray-1);
  display:flex;align-items:center;gap:8px}
.panel-head h3{font-size:15px;font-weight:800;color:var(--ink)}
.panel-total-row{
  display:flex;justify-content:space-between;align-items:center;
  padding:14px 18px;border-top:2px solid var(--gray-1);
}
.panel-total-row span:first-child{font-size:13px;color:var(--gray-5)}
.panel-total-row span:last-child{font-size:16px;font-weight:800;color:var(--blue)}
.panel-pay-info{display:flex;align-items:center;gap:10px;padding:10px 18px 14px}
.ppi-icon{width:36px;height:36px;border-radius:10px;background:var(--gray-1);
  display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0}
.ppi-label{font-size:10px;font-weight:700;color:var(--gray-4);text-transform:uppercase;letter-spacing:.04em}
.ppi-val{font-size:13px;font-weight:800;color:var(--ink);margin-top:1px}
.panel-cta{
  display:flex;align-items:center;justify-content:center;gap:8px;
  width:calc(100% - 36px);margin:0 18px 18px;
  background:var(--blue);color:white;border:none;
  border-radius:12px;padding:14px;font-family:var(--font);
  font-size:14px;font-weight:800;cursor:pointer;
  transition:background .2s,transform .1s;
}
.panel-cta:hover{background:var(--blue-d);transform:translateY(-1px)}
.panel-cta:disabled{background:var(--gray-3);cursor:not-allowed;transform:none}
.panel-biaya{padding:4px 0 2px}
.panel-brow{display:flex;justify-content:space-between;padding:8px 18px;font-size:12px}
.panel-brow span:first-child{color:var(--gray-5)}
.panel-brow span:last-child{font-weight:700}

/* ══ MOBILE BOTTOM BAR ══ */
.cart-bar{position:fixed;bottom:0;left:0;right:0;z-index:400;padding:10px 18px 22px}
@media(min-width:900px){.cart-bar{display:none}}
.cart-inner{
  max-width:540px;margin:0 auto;
  background:var(--blue);border-radius:14px;
  display:flex;align-items:center;justify-content:space-between;
  padding:14px 18px;cursor:pointer;
  box-shadow:0 4px 20px rgba(26,107,191,.35);
}
.cart-inner:active{transform:scale(.98)}
.cart-left{display:flex;align-items:center;gap:10px}
.cart-lbl{color:white;font-size:14px;font-weight:700}
.cart-lbl small{display:block;font-size:11px;font-weight:500;opacity:.8}
.cart-total-right{color:white;font-size:15px;font-weight:800}

/* ══ LOADING ══ */
.loading-ov{display:none;position:fixed;inset:0;z-index:999;
  background:rgba(0,0,0,.45);align-items:center;justify-content:center}
.loading-ov.show{display:flex}
.loading-box{background:white;border-radius:16px;padding:32px 40px;
  text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.2)}
.loading-box .spin{font-size:36px;animation:spin 1s linear infinite;
  display:block;margin-bottom:12px}
@keyframes spin{to{transform:rotate(360deg)}}
.loading-box p{font-size:14px;font-weight:700;color:var(--gray-5)}

/* ══ AGREEMENT MODAL ══ */
.agree-ov{
  display:none;position:fixed;inset:0;z-index:700;
  background:rgba(0,0,0,.55);backdrop-filter:blur(3px);
  align-items:center;justify-content:center;padding:16px;
}
.agree-ov.open{display:flex}
.agree-sheet{
  background:#fff;border-radius:18px;
  width:100%;max-width:480px;max-height:92vh;
  display:flex;flex-direction:column;
  box-shadow:0 20px 60px rgba(0,0,0,.22);
  animation:agreeIn .28s cubic-bezier(.32,1,.23,1);
  overflow:hidden;
}
@keyframes agreeIn{
  from{opacity:0;transform:translateY(24px) scale(.97)}
  to{opacity:1;transform:translateY(0) scale(1)}
}
.agree-head{
  display:flex;align-items:center;gap:12px;
  padding:18px 20px 14px;
  border-bottom:1px solid var(--gray-2);flex-shrink:0;
}
.agree-head-icon{
  width:40px;height:40px;border-radius:10px;
  background:var(--orange-l);
  display:flex;align-items:center;justify-content:center;flex-shrink:0;
}
.agree-head-icon i{font-size:20px;color:var(--orange)}
.agree-head-text h4{font-size:15px;font-weight:800;color:var(--ink);margin:0 0 2px}
.agree-head-text p{font-size:12px;color:var(--gray-5);margin:0}
.agree-body{padding:16px 20px;overflow-y:auto;flex:1}
.agree-body::-webkit-scrollbar{width:4px}
.agree-body::-webkit-scrollbar-thumb{background:var(--gray-2);border-radius:4px}
.agree-intro{font-size:12.5px;color:var(--gray-5);margin:0 0 14px;line-height:1.65}
.agree-item{
  display:flex;gap:11px;
  padding:11px 13px;
  background:var(--gray-0);border:1px solid var(--gray-2);
  border-radius:10px;margin-bottom:8px;
}
.agree-item:last-of-type{margin-bottom:0}
.agree-item-icon{
  width:32px;height:32px;border-radius:8px;
  display:flex;align-items:center;justify-content:center;flex-shrink:0;
}
.agree-item-icon i{font-size:16px}
.agree-item-title{font-size:12.5px;font-weight:700;color:var(--ink);margin:0 0 3px}
.agree-item-desc{font-size:11.5px;color:var(--gray-5);margin:0;line-height:1.55}
.agree-foot{
  padding:14px 20px 18px;
  border-top:1px solid var(--gray-2);flex-shrink:0;
}
.agree-checkbox-wrap{
  display:flex;align-items:flex-start;gap:10px;cursor:pointer;
  margin-bottom:14px;padding:11px 13px;
  border:1.5px solid var(--gray-2);border-radius:10px;
  transition:border-color .15s,background .15s;
}
.agree-checkbox-wrap:hover{border-color:var(--blue);background:var(--blue-l)}
.agree-checkbox-wrap.checked{border-color:var(--blue);background:var(--blue-l)}
.agree-checkbox-wrap input[type=checkbox]{
  width:18px;height:18px;accent-color:var(--blue);
  flex-shrink:0;margin-top:1px;cursor:pointer;
}
.agree-checkbox-label{
  font-size:12px;color:var(--ink);line-height:1.6;
  font-weight:600;user-select:none;
}
.agree-actions{display:flex;gap:8px}
.agree-btn-cancel{
  flex:1;padding:11px;border-radius:10px;
  border:1.5px solid var(--gray-2);background:#fff;color:var(--gray-5);
  font-family:var(--font);font-size:13.5px;font-weight:700;
  cursor:pointer;transition:all .15s;
}
.agree-btn-cancel:hover{background:var(--gray-0);border-color:var(--gray-3)}
.agree-btn-proceed{
  flex:2;padding:11px;border-radius:10px;border:none;
  background:var(--blue);color:#fff;
  font-family:var(--font);font-size:13.5px;font-weight:700;
  cursor:not-allowed;opacity:.4;
  transition:opacity .2s,background .15s,transform .1s;
  display:flex;align-items:center;justify-content:center;gap:7px;
}
.agree-btn-proceed.active{cursor:pointer;opacity:1}
.agree-btn-proceed.active:hover{background:var(--blue-d);transform:translateY(-1px)}
.agree-btn-proceed i{font-size:15px}

#snap-midtrans{z-index:9999 !important}
</style>
<script
src="https://app.sandbox.midtrans.com/snap/snap.js"
data-client-key="Mid-client-2HJJXzYq_8nQhZDs">
</script>
</head>
<body>

<div class="desktop-shell">

  <!-- LEFT COL -->
  <div class="left-col">

    <!-- TOKO HEADER -->
    <div class="toko-header">
      <img class="toko-hero"
        src="<?php
          $foto = !empty($toko['foto']) ? '../' . $toko['foto'] : 'https://placehold.co/900x200/1a6bbf/white?text=' . urlencode($toko['nama']);
          echo htmlspecialchars($foto);
        ?>"
        alt="<?php echo htmlspecialchars($toko['nama']); ?>"
        onerror="this.src='https://placehold.co/900x200/e4e8ef/94a3b8?text=<?php echo urlencode($toko['nama']); ?>'">
      <div class="toko-hero-overlay"></div>
      <div class="topbar-float">
        <button class="back-btn" onclick="history.back()">
          <svg viewBox="0 0 24 24"><path d="M15 18L9 12L15 6"/></svg>
        </button>
        <span class="page-title-float">Konfirmasi Pesanan</span>
      </div>
      <div class="toko-hero-info">
        <div class="toko-hero-name"><?php echo htmlspecialchars($toko['nama']); ?></div>
        <div class="toko-hero-sub">
          <svg viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
          <?php echo htmlspecialchars($toko['alamat']); ?>
        </div>
      </div>
    </div>

    <!-- RINGKASAN PESANAN -->
    <div class="kat-section">
      <div class="kat-head">
        <div class="kat-title">
          <i class="bi bi-basket" style="font-size:16px;color:var(--blue)"></i>
          Ringkasan Item
        </div>
      </div>
      <div class="item-list">
        <?php foreach ($cart['items'] as $item):
          $namaDisplay = $item['name'];
          if (!empty($item['cuciMode'])) $namaDisplay = $item['cuciMode'] . ' – ' . $item['name'];
          $penLabel = [
            'reguler'  => 'Reguler',
            'sensitif' => 'Bahan Sensitif',
            'aksesoris'=> 'Ada Aksesoris',
            'tebal'    => 'Bahan Tebal',
            'levis'    => 'Levis/Denim',
            'auto'     => 'Otomatis',
          ][$item['penanganan']] ?? $item['penanganan'];
          $harga_f = number_format($item['harga'] * $item['qty'], 0, ',', '.');
        ?>
        <div class="item-card">
          <div class="item-icon" style="background:var(--gray-1)">
            <i class="bi bi-bag" style="font-size:22px;color:var(--gray-4)"></i>
          </div>
          <div class="item-info">
            <div class="item-name"><?php echo htmlspecialchars($namaDisplay); ?> ×<?php echo $item['qty']; ?></div>
            <span class="item-pen-tag"><?php echo htmlspecialchars($penLabel); ?><?php echo ($item['penanganan']==='reguler')?' · ⚠️':''; ?></span>
            <?php if (!empty($item['catatan'])): ?>
              <div class="item-sub"><?php echo htmlspecialchars($item['catatan']); ?></div>
            <?php endif; ?>
          </div>
          <div class="item-price" style="white-space:nowrap">Rp <?php echo $harga_f; ?></div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- ALAMAT PENJEMPUTAN -->
    <div class="kat-section">
      <div class="kat-head" style="display:flex;align-items:center;justify-content:space-between">
        <div class="kat-title">
          <i class="bi bi-geo-alt" style="font-size:16px;color:var(--blue)"></i>
          Alamat Penjemputan
        </div>
        <a href="profil_alamat.php?back=checkout" class="sec-action">+ Tambah</a>
      </div>
      <?php if (empty($alamat_list)): ?>
        <div class="addr-empty">
          <div class="ei"><i class="bi bi-geo-alt" style="font-size:38px;color:var(--gray-3)"></i></div>
          <p>Belum ada alamat tersimpan.<br>Tambahkan dulu sebelum checkout.</p>
        </div>
        <button class="btn-add-addr" onclick="window.location.href='profil_alamat.php?back=checkout'">
          + Tambah Alamat Baru
        </button>
      <?php else: ?>
        <?php foreach ($alamat_list as $idx => $addr): ?>
        <div class="addr-item <?php echo $idx === 0 ? 'selected' : ''; ?>"
          id="addr-item-<?php echo $addr['id']; ?>"
          onclick="selectAddr(<?php echo $addr['id']; ?>)">
          <input type="radio" class="addr-radio" name="alamat"
            value="<?php echo $addr['id']; ?>"
            <?php echo $idx === 0 ? 'checked' : ''; ?>>
          <div class="addr-info">
            <div class="addr-label">
              <?php echo htmlspecialchars($addr['label']); ?>
              <?php if ($addr['is_utama']): ?><span class="badge-utama">Utama</span><?php endif; ?>
            </div>
            <div class="addr-name"><?php echo htmlspecialchars($addr['nama_penerima']); ?> · <?php echo htmlspecialchars($addr['no_hp']); ?></div>
            <div class="addr-full"><?php echo htmlspecialchars($addr['alamat_lengkap']); ?><?php if ($addr['kecamatan']): ?>, <?php echo htmlspecialchars($addr['kecamatan']); ?><?php endif; ?></div>
            <div class="ongkir-chip" id="ongkir-<?php echo $addr['id']; ?>">
              <i class="bi bi-bicycle"></i> Hitung ongkir...
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <!-- JADWAL PENJEMPUTAN -->
    <div class="kat-section">
      <div class="kat-head">
        <div class="kat-title">
          <i class="bi bi-calendar3" style="font-size:16px;color:var(--blue)"></i>
          Jadwal Penjemputan
        </div>
      </div>
      <div class="date-scroll">
        <?php foreach ($dates as $i => $d): ?>
        <div class="date-chip <?php echo $i === 0 ? 'active' : ''; ?>"
          id="date-<?php echo $d['value']; ?>"
          onclick="selectDate('<?php echo $d['value']; ?>')">
          <div class="dc-day"><?php echo $day_id[$d['day']] ?? $d['day']; ?></div>
          <div class="dc-date"><?php echo $d['date']; ?></div>
          <?php if ($d['label']): ?><div class="dc-label"><?php echo $d['label']; ?></div><?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <div class="sesi-wrap">
        <div class="sesi-card active" id="sesi-PAGI" onclick="selectSesi('PAGI')">
          <input type="radio" name="sesi" value="PAGI" checked>
          <div class="sesi-icon"><i class="bi bi-sunrise" style="font-size:22px;color:var(--orange)"></i></div>
          <div class="sesi-name">Pagi</div>
          <div class="sesi-time">Pukul 09:00</div>
          <div class="sesi-note">Kurir tiba 08:30–09:30</div>
        </div>
        <div class="sesi-card" id="sesi-SORE" onclick="selectSesi('SORE')">
          <input type="radio" name="sesi" value="SORE">
          <div class="sesi-icon"><i class="bi bi-sunset" style="font-size:22px;color:var(--blue)"></i></div>
          <div class="sesi-name">Sore</div>
          <div class="sesi-time">Pukul 15:00</div>
          <div class="sesi-note">Kurir tiba 14:30–15:30</div>
        </div>
      </div>
    </div>

    <!-- METODE PEMBAYARAN -->
    <div class="kat-section">
      <div class="kat-head">
        <div class="kat-title">
          <i class="bi bi-credit-card" style="font-size:16px;color:var(--blue)"></i>
          Metode Pembayaran
        </div>
      </div>

      <div class="pay-opt selected" id="pay-CASH" onclick="selectPay('CASH')">
        <div class="pay-icon" style="background:#e8f5e9">
          <i class="bi bi-cash-stack" style="font-size:22px;color:var(--green)"></i>
        </div>
        <div class="pay-info">
          <div class="pay-name">Cash</div>
          <div class="pay-desc">Bayar tunai saat kurir jemput atau antar</div>
        </div>
        <input type="radio" class="pay-radio" name="bayar" value="CASH" checked>
      </div>

      <div class="pay-opt" id="pay-EWALLET" onclick="selectPay('EWALLET')">
        <div class="pay-icon" style="background:var(--blue-bg)">
          <i class="bi bi-phone" style="font-size:22px;color:var(--blue)"></i>
        </div>
        <div class="pay-info">
          <div class="pay-name">E-Wallet</div>
          <div class="pay-desc">GoPay, OVO, Dana, ShopeePay, dll</div>
        </div>
        <input type="radio" class="pay-radio" name="bayar" value="EWALLET">
      </div>

      <div class="pay-opt" id="pay-BANK" onclick="selectPay('BANK')">
        <div class="pay-icon" style="background:var(--orange-l)">
          <i class="bi bi-bank" style="font-size:22px;color:var(--orange)"></i>
        </div>
        <div class="pay-info">
          <div class="pay-name">Transfer Bank</div>
          <div class="pay-desc">BCA, Mandiri, BNI, BRI, dll</div>
        </div>
        <input type="radio" class="pay-radio" name="bayar" value="BANK">
      </div>

      <div class="rekening-box" id="rekeningBox">
        <div class="rek-title">
          <i class="bi bi-clipboard-check" style="margin-right:5px"></i>Rekening Tujuan Transfer
        </div>
        <div class="rek-row">
          <span class="rek-key">Bank</span>
          <span class="rek-val">BCA</span>
        </div>
        <div class="rek-row">
          <span class="rek-key">No. Rekening</span>
          <div style="display:flex;align-items:center;gap:8px">
            <span class="rek-val" id="rekNo">1234567890</span>
            <span class="rek-copy" onclick="copyRek()">Salin</span>
          </div>
        </div>
        <div class="rek-row">
          <span class="rek-key">Atas Nama</span>
          <span class="rek-val">WashUp Indonesia</span>
        </div>
      </div>
    </div>

    <!-- CATATAN -->
    <div class="kat-section">
      <div class="kat-head">
        <div class="kat-title">
          <i class="bi bi-pencil-square" style="font-size:16px;color:var(--blue)"></i>
          Catatan (Opsional)
        </div>
      </div>
      <div class="catatan-area" style="padding-top:14px">
        <textarea id="catatanGlobal" rows="3"
          placeholder="cth: pagarnya dikunci, hubungi dulu sebelum datang..."></textarea>
      </div>
    </div>

    <div style="height:16px"></div>

  </div><!-- /left-col -->

  <!-- RIGHT COL -->
  <div class="right-col">
    <div class="panel">
      <div class="panel-head">
        <i class="bi bi-receipt" style="font-size:20px;color:var(--blue)"></i>
        <h3>Ringkasan Biaya</h3>
      </div>
      <div class="panel-biaya">
        <div class="panel-brow">
          <span>Subtotal item</span>
          <span>Rp <span id="subtotalValD"><?php echo number_format($cart['subtotal'],0,',','.'); ?></span></span>
        </div>
        <div class="panel-brow">
          <span>Ongkos kirim</span>
          <span>Rp <span id="ongkirValD">0</span></span>
        </div>
      </div>
      <div class="panel-total-row">
        <span>Total Bayar</span>
        <span id="totalValD">Rp <?php echo number_format($cart['subtotal'],0,',','.'); ?></span>
      </div>
      <div class="panel-pay-info" id="panelPayInfo">
        <div class="ppi-icon">
          <i class="bi bi-cash-stack" style="font-size:18px;color:var(--green)" id="panelPayIcon"></i>
        </div>
        <div class="ppi-text">
          <div class="ppi-label">Metode Pembayaran</div>
          <div class="ppi-val" id="panelPayLabel">Cash</div>
        </div>
      </div>
      <button class="panel-cta" id="submitBtnD" onclick="submitCheckout()">
        <i class="bi bi-bag-check-fill"></i> Pesan Sekarang
      </button>
    </div>
  </div>

</div><!-- /desktop-shell -->

<!-- MOBILE BOTTOM BAR -->
<div class="cart-bar">
  <div class="cart-inner" onclick="submitCheckout()">
    <div class="cart-left">
      <i class="bi bi-bag-check" style="font-size:22px;color:white"></i>
      <div class="cart-lbl">Pesan Sekarang<small id="totalBottom">Rp <?php echo number_format($cart['subtotal'],0,',','.'); ?></small></div>
    </div>
    <div class="cart-total-right"><i class="bi bi-arrow-right" style="font-size:18px"></i></div>
  </div>
</div>

<!-- LOADING -->
<div class="loading-ov" id="loadingOv">
  <div class="loading-box">
    <span class="spin"><i class="bi bi-arrow-repeat" style="font-size:36px;color:var(--blue)"></i></span>
    <p id="loadingMsg">Memproses pesanan...</p>
  </div>
</div>

<!-- ══════════════════════════════════════════════════
     AGREEMENT MODAL
══════════════════════════════════════════════════ -->
<div class="agree-ov" id="agreeModal"
  onclick="if(event.target.id==='agreeModal') closeAgree()">
  <div class="agree-sheet">

    <!-- Header -->
    <div class="agree-head">
      <div class="agree-head-icon">
        <i class="bi bi-shield-exclamation"></i>
      </div>
      <div class="agree-head-text">
        <h4>Syarat &amp; Ketentuan Layanan</h4>
        <p>Baca sebelum melanjutkan pesanan</p>
      </div>
    </div>

    <!-- Body -->
    <div class="agree-body">
      <p class="agree-intro">Dengan melanjutkan, kamu menyetujui bahwa:</p>

      <div class="agree-item">
        <div class="agree-item-icon" style="background:#e8f0fe">
          <i class="bi bi-bag-check" style="color:#1a6bbf"></i>
        </div>
        <div>
          <p class="agree-item-title">Kondisi awal pakaian</p>
          <p class="agree-item-desc">
            LAUNDRY dan PELANGGAN bertanggung jawab atas kondisi pakaian sejak diterima hingga dikembalikan.
            Kerusakan akibat kondisi awal (warna pudar, kain rapuh, jahitan lepas, dll)
            <strong>bukan tanggung jawab WashUp maupun Kurir.</strong>
          </p>
        </div>
      </div>

      <div class="agree-item">
        <div class="agree-item-icon" style="background:#fff3e0">
          <i class="bi bi-exclamation-triangle" style="color:#f57c00"></i>
        </div>
        <div>
          <p class="agree-item-title">Kesalahan pilih penanganan</p>
          <p class="agree-item-desc">
            Jika kamu memilih jenis penanganan yang tidak sesuai bahan pakaian, seluruh kerusakan
            yang timbul menjadi <strong>tanggung jawab pelanggan sepenuhnya.</strong>
            Laundry dan WashUp tidak dapat diminta ganti rugi atas hal ini.
          </p>
        </div>
      </div>

      <div class="agree-item">
        <div class="agree-item-icon" style="background:#fee2e2">
          <i class="bi bi-gem" style="color:#dc2626"></i>
        </div>
        <div>
          <p class="agree-item-title">Barang berharga &amp; kehilangan</p>
          <p class="agree-item-desc">
            Pastikan tidak ada barang berharga (perhiasan, uang, dokumen, dll) yang tertinggal
            di saku atau lipatan pakaian. <strong>WashUp, Kurir dan pihak Laundry tidak bertanggung jawab</strong>
            atas kehilangan barang yang tidak dilaporkan saat penjemputan.
          </p>
        </div>
      </div>

      <div class="agree-item">
        <div class="agree-item-icon" style="background:#f1f3f6">
          <i class="bi bi-bicycle" style="color:#64748b"></i>
        </div>
        <div>
          <p class="agree-item-title">Tanggung jawab kurir</p>
          <p class="agree-item-desc">
            <strong>Kurir menjaga pakaian selama proses jemput dan antar.</strong> Sengketa antara pelanggan
            dan laundry diselesaikan langsung oleh kedua pihak.
            WashUp hanya platform perantara dan tidak terlibat dalam penyelesaian sengketa.
          </p>
        </div>
      </div>

      <div class="agree-item">
        <div class="agree-item-icon" style="background:#dcfce7">
          <i class="bi bi-cash-coin" style="color:#16a34a"></i>
        </div>
        <div>
          <p class="agree-item-title">Batas kompensasi</p>
          <p class="agree-item-desc">
            Bila terjadi kerusakan yang terbukti akibat kelalaian laundry, kompensasi dikenakan kepada laundry yang bersangkutan.
            <strong>WashUp maupun Kurir tidak menanggung kompensasi</strong> dalam bentuk apapun.
          </p>
        </div>
      </div>
    </div>

    <!-- Footer -->
    <div class="agree-foot">
      <label class="agree-checkbox-wrap" id="agreeCheckWrap" onclick="toggleAgreeCheck()">
        <input type="checkbox" id="agreeCheck" onclick="event.stopPropagation()">
        <span class="agree-checkbox-label">
          Saya telah membaca, memahami, dan menyetujui semua ketentuan di atas.
          Saya mengerti bahwa WashUp adalah platform perantara dan tidak bertanggung jawab
          atas sengketa antara pelanggan dan pihak laundry.
        </span>
      </label>

      <div class="agree-actions">
        <button class="agree-btn-cancel" onclick="closeAgree()">
          <i class="bi bi-x-lg" style="margin-right:4px"></i>Batal
        </button>
        <button class="agree-btn-proceed" id="agreeProceedBtn"
          disabled onclick="onAgreeProceed()">
          <i class="bi bi-check-lg"></i> Setuju &amp; Lanjutkan
        </button>
      </div>
    </div>

  </div>
</div>

<script>
const CART     = <?php echo $cart_json; ?>;
const SUBTOTAL = <?php echo (int)$cart['subtotal']; ?>;
const TOKO_LAT = <?php echo json_encode($toko['lat'] ?? null); ?>;
const TOKO_LNG = <?php echo json_encode($toko['lng'] ?? null); ?>;

const ALAMAT_COORDS = {
  <?php foreach ($alamat_list as $addr): ?>
  <?php echo $addr['id']; ?>: { lat: <?php echo json_encode($addr['lat']); ?>, lng: <?php echo json_encode($addr['lng']); ?> },
  <?php endforeach; ?>
};

let selectedAlamat = <?php echo !empty($alamat_list) ? $alamat_list[0]['id'] : 'null'; ?>;
let selectedDate   = '<?php echo $dates[0]['value']; ?>';
let selectedSesi   = 'PAGI';
let selectedPay    = 'CASH';
let ongkirNominal  = 0;
let allPhotos      = [];

try {
  const stored = localStorage.getItem('washup_photos');
  if (stored) { allPhotos = JSON.parse(stored); localStorage.removeItem('washup_photos'); }
} catch(e) {}

document.addEventListener('DOMContentLoaded', () => {
  if (selectedAlamat) hitungOngkir(selectedAlamat);
});

/* ── Alamat ── */
function selectAddr(id) {
  selectedAlamat = id;
  document.querySelectorAll('.addr-item').forEach(el => el.classList.remove('selected'));
  document.querySelectorAll('input[name="alamat"]').forEach(r => r.checked = false);
  const el = document.getElementById('addr-item-' + id);
  if (el) { el.classList.add('selected'); el.querySelector('input').checked = true; }
  hitungOngkir(id);
}

function hitungOngkir(alamatId) {
  const coord = ALAMAT_COORDS[alamatId];
  if (!coord || !coord.lat || !coord.lng || !TOKO_LAT || !TOKO_LNG) { setOngkir(2000); return; }
  const km     = haversine(TOKO_LAT, TOKO_LNG, coord.lat, coord.lng);
  const raw    = Math.max(2000, Math.round(2000 + Math.max(0, km - 1) * 1500));
  const ongkir = Math.ceil(raw / 500) * 500;
  setOngkir(ongkir);
  const chip = document.getElementById('ongkir-' + alamatId);
  if (chip) chip.innerHTML = '<i class="bi bi-bicycle"></i> Ongkir Rp ' + fmt(ongkir);
}

function haversine(lat1,lng1,lat2,lng2){
  const R=6371,dL=(lat2-lat1)*Math.PI/180,dN=(lng2-lng1)*Math.PI/180;
  const a=Math.sin(dL/2)**2+Math.cos(lat1*Math.PI/180)*Math.cos(lat2*Math.PI/180)*Math.sin(dN/2)**2;
  return R*2*Math.atan2(Math.sqrt(a),Math.sqrt(1-a));
}

function setOngkir(nominal) {
  ongkirNominal = nominal;
  const total = SUBTOTAL + nominal;
  const od = document.getElementById('ongkirValD');
  const td = document.getElementById('totalValD');
  const tb = document.getElementById('totalBottom');
  if (od) od.textContent = fmt(nominal);
  if (td) td.textContent = 'Rp ' + fmt(total);
  if (tb) tb.textContent = 'Rp ' + fmt(total);
}

/* ── Tanggal & Sesi ── */
function selectDate(val) {
  selectedDate = val;
  document.querySelectorAll('.date-chip').forEach(c => c.classList.remove('active'));
  const chip = document.getElementById('date-' + val);
  if (chip) chip.classList.add('active');
}

function selectSesi(val) {
  selectedSesi = val;
  ['PAGI','SORE'].forEach(s => {
    const card = document.getElementById('sesi-' + s);
    card.classList.toggle('active', s === val);
    card.querySelector('input').checked = (s === val);
  });
}

/* ── Pembayaran ── */
const PAY_META = {
  CASH   : { icon:'bi-cash-stack',  color:'var(--green)',  label:'Cash' },
  EWALLET: { icon:'bi-phone',       color:'var(--blue)',   label:'E-Wallet' },
  BANK   : { icon:'bi-bank',        color:'var(--orange)', label:'Transfer Bank' },
};

function selectPay(val) {
  selectedPay = val;
  ['CASH','EWALLET','BANK'].forEach(p => {
    const el = document.getElementById('pay-' + p);
    el.classList.toggle('selected', p === val);
    el.querySelector('input').checked = (p === val);
  });
  document.getElementById('rekeningBox').classList.toggle('show', val === 'BANK');
  const meta = PAY_META[val];
  const iconEl = document.getElementById('panelPayIcon');
  if (iconEl && meta) {
    iconEl.className = 'bi ' + meta.icon;
    iconEl.style.color = meta.color;
  }
  const lblEl = document.getElementById('panelPayLabel');
  if (lblEl && meta) lblEl.textContent = meta.label;
}

function copyRek() {
  navigator.clipboard.writeText(document.getElementById('rekNo').textContent)
    .then(() => alert('Nomor rekening disalin!'));
}

/* ── Agreement Modal ── */
function submitCheckout() {
  if (!selectedAlamat) { alert('Pilih alamat penjemputan dulu.'); return; }
  openAgree();
}

function openAgree() {
  const chk  = document.getElementById('agreeCheck');
  const btn  = document.getElementById('agreeProceedBtn');
  const wrap = document.getElementById('agreeCheckWrap');
  chk.checked = false;
  btn.disabled = true;
  btn.classList.remove('active');
  wrap.classList.remove('checked');
  document.getElementById('agreeModal').classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeAgree() {
  document.getElementById('agreeModal').classList.remove('open');
  document.body.style.overflow = '';
}

function toggleAgreeCheck() {
  const chk  = document.getElementById('agreeCheck');
  const btn  = document.getElementById('agreeProceedBtn');
  const wrap = document.getElementById('agreeCheckWrap');
  chk.checked = !chk.checked;
  if (chk.checked) {
    btn.disabled = false;
    btn.classList.add('active');
    wrap.classList.add('checked');
  } else {
    btn.disabled = true;
    btn.classList.remove('active');
    wrap.classList.remove('checked');
  }
}

function onAgreeProceed() {
  if (!document.getElementById('agreeCheck').checked) return;
  closeAgree();
  _doSubmitCheckout();
}

/* ── Proses Submit ── */
function _doSubmitCheckout() {
  const payload = {
    toko_id        : CART.toko_id,
    items          : CART.items,
    photos         : allPhotos,
    subtotal       : SUBTOTAL,
    ongkir         : ongkirNominal,
    total          : SUBTOTAL + ongkirNominal,
    alamat_id      : selectedAlamat,
    sesi_jemput    : selectedSesi,
    tanggal_jemput : selectedDate,
    metode_bayar   : selectedPay,
    bukti_bayar    : null,
    catatan        : document.getElementById('catatanGlobal').value.trim(),
    agreed_tnc     : true,
    agreed_at      : new Date().toISOString(),
  };

  if (selectedPay === 'EWALLET' || selectedPay === 'BANK') {
    dokSimpan(payload, true);
  } else {
    dokSimpan(payload, false);
  }
}

function dokSimpan(payload, pakai_midtrans){

    if(pakai_midtrans){

        setLoading(true,'Menyiapkan pembayaran...');

        fetch('../ajax/midtrans_token.php',{

            method:'POST',

            headers:{
                'Content-Type':'application/json'
            },

            body:JSON.stringify(payload)

        })

        .then(res=>res.json())

        .then(res=>{

            setLoading(false);

            if(!res.ok){

                alert(res.msg || 'Gagal membuat transaksi.');

                return;

            }

            snap.pay(res.token,{

                onSuccess:function(result){

                    payload.snap_token = res.token;

                    payload.midtrans_order_id = res.order_id;

                    payload.transaction_id = result.transaction_id;

                    payload.payment_type = result.payment_type ?? null;

                    payload.va_number =
                        (result.va_numbers && result.va_numbers.length)
                        ? result.va_numbers[0].va_number
                        : null;

                    payload.status_bayar = 'LUNAS';

                    kirimPesanan(payload);

                },

                onPending:function(result){

                    payload.snap_token = res.token;

                    payload.midtrans_order_id = res.order_id;

                    payload.transaction_id = result.transaction_id;

                    payload.payment_type = result.payment_type ?? null;

                    payload.va_number =
                        (result.va_numbers && result.va_numbers.length)
                        ? result.va_numbers[0].va_number
                        : null;

                    payload.status_bayar = 'PENDING';

                    kirimPesanan(payload);

                },

                onError:function(result){

                    console.error(result);

                    alert('Pembayaran gagal.');

                },

                onClose:function(){

                    alert('Pembayaran dibatalkan.');

                }

            });

        })

        .catch(function(err){

            console.error(err);

            setLoading(false);

            alert('Koneksi ke server gagal.');

        });

    }else{

        payload.status_bayar='BELUM';

        payload.snap_token=null;

        payload.midtrans_order_id=null;

        payload.transaction_id=null;

        payload.payment_type=null;

        payload.va_number=null;

        kirimPesanan(payload);

    }

}

function kirimPesanan(payload) {
  setLoading(true, 'Menyimpan pesanan...');
  fetch('../ajax/save_checkout.php', {
    method : 'POST',
    headers: { 'Content-Type': 'application/json' },
    body   : JSON.stringify(payload),
  })
  .then(r => r.json())
  .then(res => {
    if (res.ok) {
      window.location.href = 'tracking_kurir.php?id=' + res.pesanan_id + '&baru=1';
    } else {
      alert('Gagal: ' + (res.msg || 'Coba lagi'));
      setLoading(false);
    }
  })
  .catch(() => { alert('Koneksi bermasalah, coba lagi.'); setLoading(false); });
}

function setLoading(show, msg) {
  const ov = document.getElementById('loadingOv');
  const bd = document.getElementById('submitBtnD');
  if (show) {
    ov.classList.add('show');
    if (msg) document.getElementById('loadingMsg').textContent = msg;
    if (bd) bd.disabled = true;
  } else {
    ov.classList.remove('show');
    document.getElementById('loadingMsg').textContent = 'Memproses pesanan...';
    if (bd) bd.disabled = false;
  }
}

function fmt(n) { return new Intl.NumberFormat('id-ID').format(n); }
</script>
</body>
</html>