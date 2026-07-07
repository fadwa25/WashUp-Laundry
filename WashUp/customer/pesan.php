<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'CUSTOMER') {
    header("Location: ../index.php");
    exit;
}

$toko_id = (int)($_GET['toko'] ?? 0);
if (!$toko_id) { header("Location: home.php"); exit; }

$stmt = $pdo->prepare("SELECT * FROM laundry_toko WHERE id = ?");
$stmt->execute([$toko_id]);
$toko = $stmt->fetch();
if (!$toko) { header("Location: home.php"); exit; }

$stmt = $pdo->prepare("SELECT * FROM laundry_kategori WHERE toko_id = ? ORDER BY urutan ASC, id ASC");
$stmt->execute([$toko_id]);
$kategori_list = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT * FROM laundry_layanan WHERE toko_id = ? AND aktif = 1 ORDER BY kategori_id ASC, id ASC");
$stmt->execute([$toko_id]);
$layanan_raw = $stmt->fetchAll();

$layanan_group = [];
foreach ($layanan_raw as $row) {
    $layanan_group[$row['kategori_id']][] = $row;
}

function tipeKategori(string $nama): string {
    $n = mb_strtolower($nama);

    if (strpos($n, 'lipat') !== false) {
        return 'cuci_lipat';
    }

    if (strpos($n, 'setrika') !== false) {
        return 'cuci_setrika';
    }

    return 'lainnya';
}

$JENIS_PAKAIAN = [
    'baju'   => ['label' => 'Baju',   'icon' => '👕', 'bg' => '#e8f4fd'],
    'celana' => ['label' => 'Celana', 'icon' => '👖', 'bg' => '#f3e5f5'],
];

function iconFallback(string $nama): array {

    $n = mb_strtolower($nama);

    if (
        strpos($n,'sprei') !== false ||
        strpos($n,'seprai') !== false
    ) {
        return ['icon'=>'🛏️','bg'=>'#e0f7fa'];
    }

    if (strpos($n,'selimut') !== false) {
        return ['icon'=>'🌟','bg'=>'#fff8e1'];
    }

    if (strpos($n,'handuk') !== false) {
        return ['icon'=>'🏖️','bg'=>'#fbe9e7'];
    }

    if (
        strpos($n,'jaket') !== false ||
        strpos($n,'hoodie') !== false ||
        strpos($n,'sweater') !== false
    ) {
        return ['icon'=>'🧥','bg'=>'#e8eaf6'];
    }

    if (
        strpos($n,'celana') !== false ||
        strpos($n,'jeans') !== false ||
        strpos($n,'levis') !== false ||
        strpos($n,'denim') !== false
    ) {
        return ['icon'=>'👖','bg'=>'#f3e5f5'];
    }

    if (
        strpos($n,'kerudung') !== false ||
        strpos($n,'hijab') !== false ||
        strpos($n,'jilbab') !== false
    ) {
        return ['icon'=>'🧕','bg'=>'#fce4ec'];
    }

    if (strpos($n,'setrika') !== false) {
        return ['icon'=>'👔','bg'=>'#fff3e0'];
    }

    if (
        strpos($n,'lipat') !== false ||
        strpos($n,'kering') !== false ||
        strpos($n,'cuci') !== false
    ) {
        return ['icon'=>'👕','bg'=>'#e8f4fd'];
    }

    if (strpos($n,'express') !== false) {
        return ['icon'=>'⚡','bg'=>'#fffde7'];
    }

    return ['icon'=>'🧺','bg'=>'#f1f8e9'];
}

function iconKategori(string $nama): string {

    $n = mb_strtolower($nama);

    if (strpos($n,'lipat') !== false) {
        return '🧺';
    }

    if (strpos($n,'setrika') !== false) {
        return '👔';
    }

    if (
        strpos($n,'baju') !== false ||
        strpos($n,'pakaian') !== false
    ) {
        return '👕';
    }

    if (strpos($n,'celana') !== false) {
        return '👖';
    }

    if (
        strpos($n,'kerudung') !== false ||
        strpos($n,'hijab') !== false
    ) {
        return '🧕';
    }

    if (
        strpos($n,'sprei') !== false ||
        strpos($n,'lainnya') !== false ||
        strpos($n,'lain') !== false
    ) {
        return '🛏️';
    }

    if (strpos($n,'express') !== false) {
        return '⚡';
    }

    return '🧺';
}

$items_js = [];
foreach ($kategori_list as $kat) {
    $tipe  = tipeKategori($kat['nama']);
    $items = $layanan_group[$kat['id']] ?? [];
    if (empty($items)) continue;

    if ($tipe === 'cuci_lipat' || $tipe === 'cuci_setrika') {
        $base_layanan = $items[0];
        $base_harga   = (int)$base_layanan['harga'];
        $base_satuan  = $base_layanan['satuan'] ?? 'pcs';
        foreach ($JENIS_PAKAIAN as $jenis_key => $jenis) {
            $key = $tipe . '-' . $jenis_key . '-kat' . $kat['id'];
            $items_js[$key] = [
                'id'         => 0,
                'layananId'  => (int)$base_layanan['id'],
                'kategoriId' => (int)$kat['id'],
                'name'       => $jenis['label'],
                'paketLabel' => $kat['nama'],
                'tipe'       => $tipe,
                'base'       => $base_harga,
                'unit'       => $base_satuan,
                'butuhPilih' => true,
                'icon'       => $jenis['icon'],
                'bg'         => $jenis['bg'],
            ];
        }
    } else {
        foreach ($items as $item) {
            $key = 'layanan-' . $item['id'];
            $fb   = iconFallback($item['nama']);
            $icon = (!empty($item['icon']))       ? $item['icon']       : $fb['icon'];
            $bg   = (!empty($item['warna_icon'])) ? $item['warna_icon'] : $fb['bg'];
            $items_js[$key] = [
                'id'         => (int)$item['id'],
                'layananId'  => (int)$item['id'],
                'kategoriId' => (int)$kat['id'],
                'name'       => $item['nama'],
                'paketLabel' => $kat['nama'],
                'tipe'       => 'lainnya',
                'base'       => (int)$item['harga'],
                'unit'       => $item['satuan'],
                'butuhPilih' => (int)$item['perlu_penanganan'] === 1,
                'icon'       => $icon,
                'bg'         => $bg,
            ];
        }
    }
}

$items_json = json_encode($items_js, JSON_UNESCAPED_UNICODE);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0"/>
<title>Pesan – <?php echo htmlspecialchars($toko['nama']); ?></title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --blue:#1a6bbf;
  --blue-d:#155299;
  --blue-l:#e8f0fe;
  --green:#1e8c45;
  --green-l:#e6f4ea;
  --green-d:#166835;
  --orange:#f57c00;
  --orange-l:#fff3e0;
  --red:#d32f2f;
  --gray-0:#f8f9fc;
  --gray-1:#f1f3f6;
  --gray-2:#e4e8ef;
  --gray-3:#d1d7e0;
  --gray-4:#94a3b8;
  --gray-5:#64748b;
  --ink:#1e293b;
  --white:#fff;
  --font:'Plus Jakarta Sans',sans-serif;
  --sidebar:300px;
  --topbar-h:0px;
}

html{scroll-behavior:smooth}
body{
  font-family:var(--font);
  background:var(--gray-0);
  color:var(--ink);
  min-height:100vh;
}

/* ══ DESKTOP LAYOUT ══ */
@media(min-width:900px){
  body{ display:flex; flex-direction:column; }

  .desktop-shell{
    display:flex;
    flex:1;
    max-width:1200px;
    margin:0 auto;
    width:100%;
    gap:0;
    padding:28px 24px 120px;
    align-items:flex-start;
  }

  /* LEFT — toko info + layanan list */
  .left-col{
    flex:1;
    min-width:0;
  }

  /* RIGHT — sticky panel paket */
  .right-col{
    width:var(--sidebar);
    flex-shrink:0;
    position:sticky;
    top:24px;
    margin-left:20px;
  }
}

@media(max-width:899px){
  .desktop-shell{ display:block; padding-bottom:130px; }
  .right-col{ display:none; }
}

/* ══ TOKO HEADER ══ */
.toko-header{
  position:relative;
  background:var(--gray-1);
  border-radius:0;
}
@media(min-width:900px){
  .toko-header{
    border-radius:16px;
    overflow:hidden;
    margin-bottom:16px;
  }
}
.toko-hero{width:100%;height:200px;object-fit:cover;display:block}
@media(min-width:900px){.toko-hero{height:220px}}

.toko-hero-overlay{
  position:absolute;inset:0;
  background:linear-gradient(to bottom,rgba(0,0,0,.1) 0%,rgba(0,0,0,.65) 100%);
}
.toko-hero-info{position:absolute;bottom:0;left:0;right:0;padding:16px 20px}
.toko-hero-name{font-size:22px;font-weight:800;color:white;
  text-shadow:0 1px 4px rgba(0,0,0,.4);margin-bottom:4px}
.toko-hero-addr{font-size:12px;color:rgba(255,255,255,.85);
  display:flex;align-items:center;gap:4px}
.toko-hero-addr svg{width:12px;height:12px;stroke:rgba(255,255,255,.85);
  fill:none;stroke-width:2;flex-shrink:0}

/* BACK BTN */
.topbar{position:absolute;top:0;left:0;right:0;z-index:30;
  display:flex;align-items:center;padding:14px 18px}
.back-btn{width:36px;height:36px;border-radius:50%;border:none;
  background:rgba(0,0,0,.35);backdrop-filter:blur(4px);
  display:flex;align-items:center;justify-content:center;
  cursor:pointer;flex-shrink:0;transition:background .2s}
.back-btn:hover{background:rgba(0,0,0,.5)}
.back-btn svg{width:20px;height:20px;stroke:white;fill:none;
  stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}

/* INFO CHIPS */
.toko-info-row{
  background:white;
  display:flex;
  border-bottom:1px solid var(--gray-1);
}
@media(min-width:900px){
  .toko-info-row{
    border-radius:12px;
    border:1.5px solid var(--gray-2);
    margin-bottom:16px;
    overflow:hidden;
  }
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

/* ══ KATEGORI + ITEM CARDS ══ */
.kat-section{margin-bottom:8px}
@media(min-width:900px){
  .kat-section{
    background:white;
    border-radius:14px;
    border:1.5px solid var(--gray-2);
    margin-bottom:12px;
    overflow:hidden;
  }
}

.kat-head{
  background:var(--white);
  padding:18px 18px 10px;
  border-top:8px solid var(--gray-0);
}
@media(min-width:900px){
  .kat-head{border-top:none;border-bottom:1px solid var(--gray-1)}
}

.kat-title{
  font-size:13px;font-weight:800;letter-spacing:.5px;
  text-transform:uppercase;display:flex;align-items:center;
  gap:7px;color:var(--ink)
}
.kat-desc{font-size:12px;color:var(--gray-5);margin-top:3px;padding-bottom:4px}

/* PAKET INFO */
.paket-info{
  background:var(--white);padding:10px 18px 12px;
  display:flex;align-items:center;gap:8px;
  border-bottom:1px solid var(--gray-1);
}
.paket-chip{display:inline-flex;align-items:center;gap:5px;font-size:11px;
  font-weight:700;padding:4px 10px;border-radius:20px}
.chip-lipat{background:#e8f4fd;color:#1557b0}
.chip-setrika{background:#fff3e0;color:#e65100}
.paket-hint{font-size:11px;color:var(--gray-5)}

/* ══ ITEM LIST — grid di desktop ══ */
.item-list{background:var(--white)}

@media(min-width:900px){
  .item-list{
    display:grid;
    grid-template-columns:repeat(2,1fr);
  }
  .item-card{
    border-right:1px solid var(--gray-1);
    border-bottom:1px solid var(--gray-1);
  }
  .item-card:nth-child(2n){border-right:none}
}

.item-card{
  display:flex;align-items:center;gap:12px;padding:14px 18px;
  border-bottom:1px solid var(--gray-1);
  transition:background .15s;position:relative;
}
.item-card:last-child{border-bottom:none}
.item-card:hover{background:var(--gray-0)}

.item-icon{
  width:48px;height:48px;border-radius:12px;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
  font-size:24px;line-height:1;
}
.item-info{flex:1;min-width:0;cursor:pointer}
.item-name{font-size:13.5px;font-weight:700;color:var(--ink)}
.item-desc{font-size:11.5px;color:var(--gray-5);line-height:1.45;margin-top:2px}
.item-price{font-size:12.5px;font-weight:700;color:var(--green);margin-top:3px}
.item-badge{
  display:inline-flex;align-items:center;gap:3px;font-size:10px;
  font-weight:700;padding:2px 8px;border-radius:20px;margin-top:4px;
}
.badge-blue{background:var(--blue-l);color:var(--blue-d)}
.badge-orange{background:var(--orange-l);color:var(--orange)}

/* QTY INLINE */
.qty-wrap{flex-shrink:0;display:flex;align-items:center;gap:4px}
.qty-sm{
  width:28px;height:28px;border-radius:50%;
  border:2px solid var(--blue);
  background:var(--white);color:var(--blue);
  font-size:16px;font-weight:700;
  display:flex;align-items:center;justify-content:center;
  cursor:pointer;transition:background .15s;flex-shrink:0;
}
.qty-sm.fill,.qty-sm:hover{background:var(--blue);color:var(--white)}
.qty-num{width:22px;text-align:center;font-size:14px;font-weight:800}

/* ══ RIGHT PANEL (desktop only) ══ */
.panel{
  background:white;
  border-radius:16px;
  border:1.5px solid var(--gray-2);
  overflow:hidden;
}
.panel-head{
  padding:16px 18px;
  border-bottom:1px solid var(--gray-1);
  display:flex;align-items:center;gap:8px;
}
.panel-head h3{font-size:15px;font-weight:800;color:var(--ink)}
.panel-count{
  width:22px;height:22px;border-radius:6px;
  background:var(--blue);color:white;
  font-size:11px;font-weight:800;
  display:flex;align-items:center;justify-content:center;
}
.panel-empty{
  padding:32px 18px;
  text-align:center;
  color:var(--gray-4);
  font-size:13px;
  line-height:1.6;
}
.panel-empty .pe-icon{font-size:36px;margin-bottom:8px}
.panel-items{max-height:320px;overflow-y:auto}
.panel-item{
  display:flex;align-items:flex-start;gap:10px;
  padding:12px 16px;
  border-bottom:1px solid var(--gray-1);
}
.pi-icon{font-size:20px;flex-shrink:0;margin-top:2px}
.pi-info{flex:1;min-width:0}
.pi-name{font-size:13px;font-weight:700;color:var(--ink)}
.pi-sub{font-size:11px;color:var(--gray-5);margin-top:1px}
.pi-price{font-size:12px;font-weight:700;color:var(--green);margin-top:2px}
.pi-qty{
  display:flex;flex-direction:column;align-items:flex-end;gap:4px;
  flex-shrink:0;
}
.pi-q{font-size:12px;font-weight:800;color:var(--ink)}
.pi-del{
  font-size:10px;color:var(--gray-4);cursor:pointer;
  border:none;background:none;padding:0;font-family:var(--font);
}
.pi-del:hover{color:var(--red)}
.panel-footer{padding:14px 16px;border-top:1px solid var(--gray-1)}
.panel-total-row{
  display:flex;justify-content:space-between;
  font-size:13px;color:var(--gray-5);margin-bottom:10px;
}
.panel-total-row strong{font-size:15px;font-weight:800;color:var(--ink)}
.panel-total-row span:last-child{font-weight:800;color:var(--green);font-size:15px}
.panel-cta{
  width:100%;background:var(--blue);color:white;border:none;
  border-radius:12px;padding:13px;font-family:var(--font);
  font-size:14px;font-weight:800;cursor:pointer;
  transition:background .2s,transform .1s;
  display:flex;align-items:center;justify-content:center;gap:8px;
}
.panel-cta:hover{background:var(--blue-d);transform:translateY(-1px)}
.panel-cta:disabled{background:var(--gray-3);cursor:not-allowed;transform:none}

/* ══ CART BAR (mobile) ══ */
.cart-bar{
  position:fixed;bottom:0;left:0;right:0;z-index:400;
  padding:10px 18px 22px;pointer-events:none;
}
@media(min-width:900px){.cart-bar{display:none}}
.cart-inner{
  max-width:540px;margin:0 auto;
  background:var(--blue);
  border-radius:14px;
  display:flex;align-items:center;justify-content:space-between;
  padding:14px 18px;pointer-events:all;cursor:pointer;
  box-shadow:0 4px 20px rgba(26,107,191,.35);
  transition:opacity .25s,transform .25s;
  opacity:0;transform:translateY(20px);
}
.cart-inner.visible{opacity:1;transform:translateY(0)}
.cart-left{display:flex;align-items:center;gap:10px}
.cart-count{
  background:rgba(255,255,255,.25);color:var(--white);
  width:26px;height:26px;border-radius:8px;
  display:flex;align-items:center;justify-content:center;
  font-size:13px;font-weight:800;
}
.cart-lbl{color:var(--white);font-size:14px;font-weight:700}
.cart-lbl small{display:block;font-size:11px;font-weight:500;opacity:.8}
.cart-total{color:var(--white);font-size:15px;font-weight:800}

/* ══ MODAL ══ */
.modal-ov{
  display:none;position:fixed;inset:0;z-index:500;
  background:rgba(0,0,0,.5);backdrop-filter:blur(3px);
  align-items:flex-end;justify-content:center;
}
@media(min-width:900px){
  .modal-ov{align-items:center}
}
.modal-ov.open{display:flex}
.modal-sheet{
  width:100%;max-width:560px;
  background:var(--white);
  border-radius:24px 24px 0 0;
  max-height:92vh;overflow-y:auto;
  animation:slideUp .3s cubic-bezier(.32,1,.23,1);
}
@media(min-width:900px){
  .modal-sheet{
    border-radius:20px;
    max-height:85vh;
  }
}
@keyframes slideUp{from{transform:translateY(100%)}to{transform:translateY(0)}}
.modal-handle{width:40px;height:4px;background:var(--gray-2);
  border-radius:4px;margin:14px auto 0}
@media(min-width:900px){.modal-handle{display:none}}

.modal-hdr{padding:16px 20px 12px;border-bottom:1px solid var(--gray-1);position:relative}
.modal-hdr h3{font-size:17px;font-weight:800;margin-bottom:3px;padding-right:36px}
.modal-hdr .price-tag{font-size:14px;font-weight:700;color:var(--green)}
.modal-hdr .paket-tag{
  font-size:11px;font-weight:700;display:inline-flex;
  align-items:center;gap:4px;padding:3px 10px;border-radius:20px;margin-bottom:5px;
}
.modal-close{
  position:absolute;right:18px;top:16px;
  width:30px;height:30px;border-radius:50%;border:none;
  background:var(--gray-1);color:var(--gray-5);
  display:flex;align-items:center;justify-content:center;
  cursor:pointer;font-size:15px;font-weight:700;
}
.modal-close:hover{background:var(--gray-2)}

.msec{padding:16px 20px 0}
.msec-title{font-size:12px;font-weight:800;text-transform:uppercase;
  letter-spacing:.4px;color:var(--ink);margin-bottom:2px}
.msec-sub{font-size:11px;color:var(--gray-5);margin-bottom:10px}
.msec-sub.req{color:var(--green);font-weight:700}

.opt-row{
  display:flex;align-items:center;gap:10px;
  padding:11px 0;border-bottom:1px solid var(--gray-1);
  cursor:pointer;border-radius:6px;transition:background .12s;
}
.opt-row:last-child{border-bottom:none}
.opt-row.selected{background:#f0fdf4}
.opt-info{flex:1}
.opt-name{font-size:14px;font-weight:600;color:var(--ink)}
.opt-note{font-size:11px;color:var(--gray-5);line-height:1.4;margin-top:2px}
.opt-price{font-size:13px;font-weight:700;color:var(--gray-5);white-space:nowrap}
.opt-price.add{color:var(--green)}
.opt-row input[type=radio]{width:20px;height:20px;accent-color:var(--blue);
  flex-shrink:0;cursor:pointer}

.warn-box{
  margin:10px 20px 0;padding:12px 14px;border-radius:10px;
  background:var(--orange-l);border-left:3px solid var(--orange);
  font-size:12px;color:#7c4400;line-height:1.5;
}
.warn-box strong{color:var(--orange);display:block;margin-bottom:2px}

.cam-area{
  border:2px dashed var(--gray-3);border-radius:14px;min-height:100px;
  display:flex;flex-direction:column;align-items:center;
  justify-content:center;gap:6px;cursor:pointer;
  transition:border-color .2s,background .2s;
}
.cam-area:hover{border-color:var(--blue);background:var(--blue-l)}
.cam-area .ci{font-size:28px}
.cam-area .ct{font-size:13px;font-weight:600;color:var(--gray-5)}
.cam-area .cs{font-size:11px;color:var(--gray-4)}
#cameraInput{display:none}
.photo-grid{display:flex;gap:8px;flex-wrap:wrap;padding:10px 0 0}
.photo-wrap{position:relative;width:72px;height:72px}
.photo-thumb{width:72px;height:72px;border-radius:10px;object-fit:cover;
  border:2px solid var(--gray-2)}
.del-photo{position:absolute;top:-6px;right:-6px;width:20px;height:20px;
  border-radius:50%;background:var(--red);color:white;border:none;
  font-size:10px;cursor:pointer;display:flex;align-items:center;
  justify-content:center;font-weight:700}
.add-more{width:72px;height:72px;border-radius:10px;
  border:2px dashed var(--gray-3);display:flex;flex-direction:column;
  align-items:center;justify-content:center;gap:3px;
  font-size:10px;color:var(--gray-5);font-weight:600;
  background:var(--gray-0);cursor:pointer}
.add-more span{font-size:20px}

.catatan textarea{
  width:100%;border:1.5px solid var(--gray-3);border-radius:10px;
  padding:11px;font-family:var(--font);font-size:13px;resize:none;
  outline:none;transition:border-color .2s;
}
.catatan textarea:focus{border-color:var(--blue)}
.catatan textarea::placeholder{color:var(--gray-4)}

.modal-ftr{
  padding:14px 20px 20px;border-top:1px solid var(--gray-1);margin-top:16px;
  display:flex;align-items:center;gap:12px;
  position:sticky;bottom:0;background:var(--white);
}
.qty-ctrl{display:flex;align-items:center;gap:8px}
.qc-btn{
  width:34px;height:34px;border-radius:50%;
  border:2px solid var(--blue);
  background:var(--white);color:var(--blue);
  font-size:20px;font-weight:700;
  display:flex;align-items:center;justify-content:center;
  cursor:pointer;transition:background .15s;flex-shrink:0;
}
.qc-btn.fill,.qc-btn:hover{background:var(--blue);color:var(--white)}
.qc-num{width:28px;text-align:center;font-size:16px;font-weight:800}
.add-btn{
  flex:1;background:var(--blue);color:white;border:none;
  border-radius:12px;padding:14px;font-family:var(--font);
  font-size:15px;font-weight:800;cursor:pointer;transition:background .2s;
}
.add-btn:hover{background:var(--blue-d)}
.add-btn:disabled{background:var(--gray-3);cursor:not-allowed}

.toast{
  position:fixed;top:24px;left:50%;
  transform:translateX(-50%) translateY(-16px);
  background:var(--ink);color:white;padding:9px 20px;
  border-radius:100px;font-size:13px;font-weight:600;
  opacity:0;transition:all .3s;z-index:999;
  pointer-events:none;white-space:nowrap;
}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}

.empty{text-align:center;padding:56px 24px;color:var(--gray-5)}
.empty .ei{font-size:52px;margin-bottom:12px}
.empty p{font-size:14px;line-height:1.6}

.modal-sheet::-webkit-scrollbar{width:4px}
.modal-sheet::-webkit-scrollbar-thumb{background:var(--gray-3);border-radius:4px}
</style>
</head>
<body>

<div class="desktop-shell">

  <!-- LEFT COL -->
  <div class="left-col">

    <!-- TOKO HEADER -->
    <div class="toko-header">
      <img class="toko-hero"
        src="<?php
          $foto = !empty($toko['foto']) ? '../' . $toko['foto'] : 'https://placehold.co/900x220/1a6bbf/white?text=' . urlencode($toko['nama']);
          echo htmlspecialchars($foto);
        ?>"
        alt="<?php echo htmlspecialchars($toko['nama']); ?>"
        onerror="this.src='https://placehold.co/900x220/e4e8ef/94a3b8?text=<?php echo urlencode($toko['nama']); ?>'">
      <div class="toko-hero-overlay"></div>
      <div class="topbar">
        <button class="back-btn" onclick="window.location.href='home.php'">
          <svg viewBox="0 0 24 24"><path d="M15 18L9 12L15 6"/></svg>
        </button>
      </div>
      <div class="toko-hero-info">
        <div class="toko-hero-name"><?php echo htmlspecialchars($toko['nama']); ?></div>
        <div class="toko-hero-addr">
          <svg viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
          <?php echo htmlspecialchars($toko['alamat']); ?>
        </div>
      </div>
    </div>

    <!-- INFO ROW -->
    <div class="toko-info-row">
      <div class="toko-info-chip">
        <span class="tic-icon">⭐</span>
        <span class="tic-val"><?php echo number_format($toko['rating'],1); ?></span>
        <span class="tic-lbl">Rating</span>
      </div>
      <div class="toko-info-chip">
        <span class="tic-icon">⏱️</span>
        <span class="tic-val"><?php echo htmlspecialchars($toko['estimasi_min'] ?? '–'); ?>–<?php echo htmlspecialchars($toko['estimasi_max'] ?? '–'); ?></span>
        <span class="tic-lbl">Estimasi</span>
      </div>
      <div class="toko-info-chip">
        <span class="tic-icon"><?php echo $toko['status'] === 'BUKA' ? '🟢' : '🔴'; ?></span>
        <span class="tic-val"><?php echo htmlspecialchars($toko['status']); ?></span>
        <span class="tic-lbl">Status</span>
      </div>
      <?php if (!empty($toko['jam_buka'])): ?>
      <div class="toko-info-chip">
        <span class="tic-icon">🕐</span>
        <span class="tic-val" style="font-size:10px"><?php echo htmlspecialchars($toko['jam_buka']); ?></span>
        <span class="tic-lbl">Jam Buka</span>
      </div>
      <?php endif; ?>
    </div>

    <!-- LAYANAN -->
    <?php if (empty($kategori_list)): ?>
      <div class="empty"><div class="ei">🧺</div><p>Belum ada layanan tersedia<br>untuk toko ini.</p></div>
    <?php else: ?>
      <?php foreach ($kategori_list as $kat):
            $tipe  = tipeKategori($kat['nama']);
            $items = $layanan_group[$kat['id']] ?? [];
            if (empty($items)) continue;
            $kat_icon = (!empty($kat['icon'])) ? $kat['icon'] : iconKategori($kat['nama']);
      ?>
      <div class="kat-section">
        <div class="kat-head">
          <div class="kat-title"><?php echo $kat_icon; ?> <?php echo htmlspecialchars($kat['nama']); ?></div>
          <?php if (!empty($kat['deskripsi'])): ?>
            <div class="kat-desc"><?php echo htmlspecialchars($kat['deskripsi']); ?></div>
          <?php endif; ?>
        </div>

        <?php if ($tipe === 'cuci_lipat' || $tipe === 'cuci_setrika'):
              $base_layanan = $items[0];
              $harga_f      = number_format($base_layanan['harga'],0,',','.');
              $satuan       = $base_layanan['satuan'] ?? 'pcs';
              $chip_class   = $tipe === 'cuci_lipat' ? 'chip-lipat' : 'chip-setrika';
              $chip_icon    = $tipe === 'cuci_lipat' ? '🧺' : '👔';
        ?>
        <div class="paket-info">
          <span class="paket-chip <?php echo $chip_class; ?>"><?php echo $chip_icon; ?> Rp <?php echo $harga_f; ?> / <?php echo htmlspecialchars($satuan); ?></span>
          <span class="paket-hint">Pilih penanganan setelah klik +</span>
        </div>
        <div class="item-list">
          <?php foreach ($JENIS_PAKAIAN as $jenis_key => $jenis):
                $key = $tipe . '-' . $jenis_key . '-kat' . $kat['id'];
          ?>
          <div class="item-card">
            <div class="item-icon" style="background:<?php echo $jenis['bg']; ?>"><?php echo $jenis['icon']; ?></div>
            <div class="item-info" onclick="openModal('<?php echo $key; ?>')">
              <div class="item-name"><?php echo $jenis['label']; ?></div>
              <div class="item-price">Rp <?php echo $harga_f; ?> / <?php echo htmlspecialchars($satuan); ?></div>
              <span class="item-badge badge-blue">⚡ Pilih penanganan</span>
            </div>
            <div class="qty-wrap" id="qty-wrap-<?php echo $key; ?>" style="display:none">
              <button class="qty-sm" onclick="changeInlineQty('<?php echo $key; ?>',-1)">−</button>
              <span class="qty-num" id="qty-num-<?php echo $key; ?>">0</span>
              <button class="qty-sm fill" onclick="openModal('<?php echo $key; ?>')">+</button>
            </div>
            <button class="qty-sm fill" id="add-btn-<?php echo $key; ?>" onclick="openModal('<?php echo $key; ?>')">+</button>
          </div>
          <?php endforeach; ?>
        </div>

        <?php else: ?>
        <div class="item-list">
          <?php foreach ($items as $item):
                $key = 'layanan-' . $item['id'];
                $fb  = iconFallback($item['nama']);
                $icon = (!empty($item['icon']))       ? $item['icon']       : $fb['icon'];
                $bg   = (!empty($item['warna_icon'])) ? $item['warna_icon'] : $fb['bg'];
                $harga_f     = number_format($item['harga'],0,',','.');
                $butuh_pilih = (int)$item['perlu_penanganan'] === 1;
          ?>
          <div class="item-card">
            <div class="item-icon" style="background:<?php echo htmlspecialchars($bg); ?>"><?php echo $icon; ?></div>
            <div class="item-info" onclick="openModal('<?php echo $key; ?>')">
              <div class="item-name"><?php echo htmlspecialchars($item['nama']); ?></div>
              <div class="item-desc"><?php echo htmlspecialchars($item['deskripsi']); ?></div>
              <div class="item-price">Rp <?php echo $harga_f; ?> / <?php echo htmlspecialchars($item['satuan']); ?></div>
              <?php if ($butuh_pilih): ?>
                <span class="item-badge badge-blue">⚡ Pilih penanganan</span>
              <?php else: ?>
                <span class="item-badge badge-orange">⚠️ Penanganan otomatis</span>
              <?php endif; ?>
            </div>
            <div class="qty-wrap" id="qty-wrap-<?php echo $key; ?>" style="display:none">
              <button class="qty-sm" onclick="changeInlineQty('<?php echo $key; ?>',-1)">−</button>
              <span class="qty-num" id="qty-num-<?php echo $key; ?>">0</span>
              <button class="qty-sm fill" onclick="openModal('<?php echo $key; ?>')">+</button>
            </div>
            <button class="qty-sm fill" id="add-btn-<?php echo $key; ?>" onclick="openModal('<?php echo $key; ?>')">+</button>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    <?php endif; ?>
    <div style="height:16px"></div>

  </div><!-- /left-col -->

  <!-- RIGHT COL (desktop sticky panel) -->
  <div class="right-col">
    <div class="panel">
      <div class="panel-head">
        <div class="panel-count" id="panelCount">0</div>
        <h3>Pesanan Kamu</h3>
      </div>
      <div id="panelEmpty" class="panel-empty">
        <div class="pe-icon">🧺</div>
        Belum ada item dipilih.<br>Klik <strong>+</strong> pada layanan.
      </div>
      <div class="panel-items" id="panelItems" style="display:none"></div>
      <div class="panel-footer" id="panelFooter" style="display:none">
        <div class="panel-total-row">
          <span>Total</span>
          <span id="panelTotal">Rp 0</span>
        </div>
        <button class="panel-cta" id="panelCta" onclick="openCheckout()" disabled>
          Lanjut Checkout →
        </button>
      </div>
    </div>
  </div>

</div><!-- /desktop-shell -->

<!-- CART BAR mobile -->
<div class="cart-bar">
  <div class="cart-inner" id="cartBar" onclick="openCheckout()">
    <div class="cart-left">
      <div class="cart-count" id="cartCount">0</div>
      <div class="cart-lbl">Lihat Pesanan<small id="cartDesc">0 item</small></div>
    </div>
    <div class="cart-total" id="cartTotal">Rp 0</div>
  </div>
</div>

<div class="toast" id="toast"></div>

<!-- MODAL ITEM -->
<div class="modal-ov" id="itemModal" onclick="if(event.target.id==='itemModal')closeModal()">
<div class="modal-sheet">
  <div class="modal-handle"></div>
  <div class="modal-hdr">
    <div class="paket-tag" id="mPaketTag" style="display:none"></div>
    <h3 id="mTitle">—</h3>
    <div class="price-tag" id="mBasePrice">—</div>
    <button class="modal-close" onclick="closeModal()">✕</button>
  </div>

  <div class="msec" id="penSection" style="display:none">
    <div class="msec-title">Penanganan Cucian</div>
    <div class="msec-sub req">Wajib dipilih · Pilih 1</div>
    <?php
    $pen_opts = [
      'reguler'   => ['label'=>'Reguler (Standar)',           'note'=>'Mesin cuci normal. Kerusakan akibat salah pilih tidak ditanggung laundry.','extra'=>0],
      'sensitif'  => ['label'=>'Khusus – Bahan Sensitif',    'note'=>'Kain tipis, renda, sifon, sutra — cuci tangan / gentle cycle.',           'extra'=>3000],
      'aksesoris' => ['label'=>'Khusus – Ada Aksesoris',     'note'=>'Manik, payet, bordir, resleting banyak — penanganan ekstra hati-hati.',    'extra'=>4000],
      'tebal'     => ['label'=>'Khusus – Bahan Tebal',       'note'=>'Jaket, hoodie tebal, sweater — proses pengeringan lebih lama.',            'extra'=>3000],
      'levis'     => ['label'=>'Khusus – Bahan Levis/Denim', 'note'=>'Denim tebal, jeans gelap — cuci dingin agar warna tidak luntur.',          'extra'=>3000],
    ];
    foreach ($pen_opts as $val => $opt):
      $pl = $opt['extra'] > 0 ? '+Rp '.number_format($opt['extra'],0,',','.') : 'Gratis';
      $pc = $opt['extra'] > 0 ? 'opt-price add' : 'opt-price';
    ?>
    <div class="opt-row" id="opt-<?php echo $val; ?>" onclick="pickPen('<?php echo $val; ?>')">
      <div class="opt-info">
        <div class="opt-name"><?php echo $opt['label']; ?></div>
        <div class="opt-note"><?php echo $opt['note']; ?></div>
      </div>
      <span class="<?php echo $pc; ?>"><?php echo $pl; ?></span>
      <input type="radio" name="pen" value="<?php echo $val; ?>">
    </div>
    <?php endforeach; ?>
  </div>

  <div class="warn-box" id="warnBox" style="display:none">
    <strong>⚠️ Perhatian – Penanganan Reguler</strong>
    Jika terjadi kerusakan akibat kesalahan pemilihan penanganan oleh pelanggan,
    laundry <strong>tidak bertanggung jawab</strong>.
  </div>

  <div class="msec">
    <div class="msec-title">📸 Foto Cucian</div>
    <div class="msec-sub">Bukti kondisi awal</div>
    <div class="cam-area" onclick="document.getElementById('cameraInput').click()">
      <div class="ci">📷</div>
      <div class="ct">Pilih dari Galeri</div>
      <div class="cs">JPG / PNG ·</div>
    </div>
    <input type="file" id="cameraInput" accept="image/*" capture="environment"
      multiple onchange="handlePhotos(event)">
    <div class="photo-grid" id="photoGrid"></div>
  </div>

  <div class="msec catatan">
    <div class="msec-title">Catatan (Opsional)</div>
    <div style="height:8px"></div>
    <textarea id="modalCatatan" rows="3"
      placeholder="cth: jangan pakai pewangi, ada noda di bagian depan..."></textarea>
  </div>

  <div class="modal-ftr">
    <div class="qty-ctrl">
      <button class="qc-btn" onclick="mChangeQty(-1)">−</button>
      <span class="qc-num" id="mQtyNum">1</span>
      <button class="qc-btn fill" onclick="mChangeQty(1)">+</button>
    </div>
    <button class="add-btn" id="addBtn" onclick="addToCart()" disabled>
      Tambah &nbsp;–&nbsp; Rp <span id="mTotal">0</span>
    </button>
  </div>
</div>
</div>

<script>
const ITEMS = <?php echo $items_json; ?>;
const EXTRA = {reguler:0,sensitif:3000,aksesoris:4000,tebal:3000,levis:3000};

let cart = {}, allPhotos = [];
let curKey = null, mQtyVal = 1, curPen = null, mPhotos = [];

function openModal(key) {
  const item = ITEMS[key];
  if (!item) return;
  curKey = key; mQtyVal = 1; curPen = null; mPhotos = [];

  const tagEl = document.getElementById('mPaketTag');
  if (item.tipe === 'cuci_lipat') {
    tagEl.textContent = '🧺 ' + item.paketLabel;
    tagEl.style.display = 'inline-flex';
    tagEl.style.background = '#e8f4fd'; tagEl.style.color = '#1557b0';
  } else if (item.tipe === 'cuci_setrika') {
    tagEl.textContent = '👔 ' + item.paketLabel;
    tagEl.style.display = 'inline-flex';
    tagEl.style.background = '#fff3e0'; tagEl.style.color = '#e65100';
  } else { tagEl.style.display = 'none'; }

  document.getElementById('mTitle').textContent     = item.name;
  document.getElementById('mBasePrice').textContent = 'Rp ' + fmt(item.base) + ' / ' + item.unit;
  document.getElementById('mQtyNum').textContent    = 1;
  document.getElementById('modalCatatan').value     = '';
  document.getElementById('photoGrid').innerHTML    = '';
  document.getElementById('warnBox').style.display  = 'none';
  document.getElementById('cameraInput').value      = '';
  document.querySelectorAll('.opt-row').forEach(r => {
    r.classList.remove('selected');
    r.querySelector('input').checked = false;
  });

  const penSec = document.getElementById('penSection');
  const addBtn = document.getElementById('addBtn');
  if (item.butuhPilih) { penSec.style.display='block'; addBtn.disabled=true; }
  else { penSec.style.display='none'; curPen='auto'; addBtn.disabled=false; }

  updateMTotal();
  document.getElementById('itemModal').classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeModal() {
  document.getElementById('itemModal').classList.remove('open');
  document.body.style.overflow = '';
  curKey = null;
}

function pickPen(val) {
  document.querySelectorAll('.opt-row').forEach(r => r.classList.remove('selected'));
  const row = document.getElementById('opt-' + val);
  if (row) { row.classList.add('selected'); row.querySelector('input').checked = true; }
  curPen = val;
  document.getElementById('addBtn').disabled = false;
  document.getElementById('warnBox').style.display = val === 'reguler' ? 'block' : 'none';
  updateMTotal();
}

function mChangeQty(d) {
  mQtyVal = Math.max(1, mQtyVal + d);
  document.getElementById('mQtyNum').textContent = mQtyVal;
  updateMTotal();
}
function updateMTotal() {
  if (!curKey) return;
  const ex = (curPen && EXTRA[curPen]) ? EXTRA[curPen] : 0;
  document.getElementById('mTotal').textContent = fmt((ITEMS[curKey].base + ex) * mQtyVal);
}

function handlePhotos(e) {
  const files = Array.from(e.target.files).slice(0, 4 - mPhotos.length);
  files.forEach(f => {
    const r = new FileReader();
    r.onload = ev => { mPhotos.push(ev.target.result); renderPhotoGrid(); };
    r.readAsDataURL(f);
  });
  e.target.value = '';
}
function renderPhotoGrid() {
  const g = document.getElementById('photoGrid');
  g.innerHTML = '';
  mPhotos.forEach((src, i) => {
    const w = document.createElement('div');
    w.className = 'photo-wrap';
    w.innerHTML = '<img class="photo-thumb" src="'+src+'"><button class="del-photo" onclick="removePhoto('+i+')">✕</button>';
    g.appendChild(w);
  });
  if (mPhotos.length < 4) {
    const a = document.createElement('div');
    a.className = 'add-more';
    a.innerHTML = '<span>+</span>Tambah';
    a.onclick = () => document.getElementById('cameraInput').click();
    g.appendChild(a);
  }
}
function removePhoto(i) { mPhotos.splice(i,1); renderPhotoGrid(); }

function addToCart() {
  const item = ITEMS[curKey];
  const ex   = (curPen && EXTRA[curPen]) ? EXTRA[curPen] : 0;
  const harga = item.base + ex;
  const ck    = curKey + '|' + curPen;

  if (cart[ck]) { cart[ck].qty += mQtyVal; }
  else {
    cart[ck] = {
      itemKey: curKey, layananId: item.layananId, kategoriId: item.kategoriId,
      tipe: item.tipe, name: item.name, paketLabel: item.paketLabel,
      penanganan: curPen, harga, qty: mQtyVal,
      catatan: document.getElementById('modalCatatan').value.trim(),
      photos: [...mPhotos], unit: item.unit, icon: item.icon,
    };
  }
  mPhotos.forEach(p => { if (!allPhotos.includes(p)) allPhotos.push(p); });
  refreshCartUI(curKey);
  closeModal();
  showToast('✓ Ditambahkan ke pesanan');
}

function changeInlineQty(key, d) {
  const keys = Object.keys(cart).filter(k => k.startsWith(key + '|'));
  if (!keys.length) return;
  cart[keys[0]].qty += d;
  if (cart[keys[0]].qty <= 0) delete cart[keys[0]];
  refreshCartUI(key);
}
function totalQtyFor(key) {
  return Object.keys(cart).filter(k => k.startsWith(key+'|')).reduce((s,k)=>s+cart[k].qty,0);
}

function refreshCartUI(key) {
  const qty  = totalQtyFor(key);
  const wrap = document.getElementById('qty-wrap-'+key);
  const num  = document.getElementById('qty-num-'+key);
  const abtn = document.getElementById('add-btn-'+key);
  if (wrap && num && abtn) {
    if (qty > 0) { num.textContent=qty; wrap.style.display='flex'; abtn.style.display='none'; }
    else { wrap.style.display='none'; abtn.style.display='flex'; }
  }

  const total = Object.values(cart).reduce((s,v)=>s+v.harga*v.qty,0);
  const count = Object.values(cart).reduce((s,v)=>s+v.qty,0);

  // Mobile cart bar
  document.getElementById('cartCount').textContent = count;
  document.getElementById('cartDesc').textContent  = count+' item';
  document.getElementById('cartTotal').textContent = 'Rp '+fmt(total);
  const bar = document.getElementById('cartBar');
  count > 0 ? bar.classList.add('visible') : bar.classList.remove('visible');

  // Desktop panel
  const panelCount = document.getElementById('panelCount');
  const panelEmpty = document.getElementById('panelEmpty');
  const panelItemsEl = document.getElementById('panelItems');
  const panelFooter = document.getElementById('panelFooter');
  const panelTotal  = document.getElementById('panelTotal');
  const panelCta    = document.getElementById('panelCta');

  panelCount.textContent = count;

  if (count === 0) {
    panelEmpty.style.display = 'block';
    panelItemsEl.style.display = 'none';
    panelFooter.style.display = 'none';
    panelCta.disabled = true;
  } else {
    panelEmpty.style.display = 'none';
    panelItemsEl.style.display = 'block';
    panelFooter.style.display = 'block';
    panelCta.disabled = false;
    panelTotal.textContent = 'Rp '+fmt(total);

    // Render panel items
    panelItemsEl.innerHTML = '';
    Object.values(cart).forEach(v => {
      const PEN_LABEL = {
        reguler:'Reguler',sensitif:'Sensitif',aksesoris:'Aksesoris',
        tebal:'Tebal',levis:'Levis/Denim',auto:'Otomatis',
      };
      const div = document.createElement('div');
      div.className = 'panel-item';
      div.innerHTML =
        '<div class="pi-icon">'+(v.icon||'🧺')+'</div>'+
        '<div class="pi-info">'+
          '<div class="pi-name">'+v.name+'</div>'+
          '<div class="pi-sub">'+v.paketLabel+(v.penanganan&&v.penanganan!=='auto'?' · '+(PEN_LABEL[v.penanganan]||v.penanganan):'')+'</div>'+
          '<div class="pi-price">Rp '+fmt(v.harga)+' × '+v.qty+'</div>'+
        '</div>'+
        '<div class="pi-qty">'+
          '<span class="pi-q">'+fmt(v.harga*v.qty)+'</span>'+
        '</div>';
      panelItemsEl.appendChild(div);
    });
  }
}

function openCheckout() {
  if (!Object.keys(cart).length) return;
  const bar = document.getElementById('cartBar');
  bar.style.opacity='.6'; bar.style.pointerEvents='none';
  bar.querySelector('.cart-lbl').innerHTML='Memproses...<small>mohon tunggu</small>';

  const panelCta = document.getElementById('panelCta');
  if(panelCta){ panelCta.disabled=true; panelCta.textContent='Memproses...'; }

  if (allPhotos.length > 0) {
    try { localStorage.setItem('washup_photos', JSON.stringify(allPhotos)); } catch(e) {}
  }

  const itemsClean = Object.values(cart).map(v => ({
    name:v.name, penanganan:v.penanganan, cuciMode:v.cuciMode||null,
    harga:v.harga, qty:v.qty, catatan:v.catatan||'', unit:v.unit,
  }));

  const payload = {
    toko_id : <?php echo $toko_id; ?>,
    items   : itemsClean,
    photos  : [],
    subtotal: Object.values(cart).reduce((s,v)=>s+v.harga*v.qty,0),
  };

  fetch('../ajax/save_pesanan.php',{
    method:'POST',
    headers:{'Content-Type':'application/json'},
    body:JSON.stringify(payload),
  })
  .then(r=>{ if(!r.ok) throw new Error('HTTP '+r.status); return r.json(); })
  .then(res=>{
    if (res.ok) { window.location.href='checkout.php'; }
    else {
      alert('Gagal: '+(res.msg||'Coba lagi'));
      bar.style.opacity='1'; bar.style.pointerEvents='all';
      bar.querySelector('.cart-lbl').innerHTML='Lihat Pesanan<small id="cartDesc">'+Object.values(cart).reduce((s,v)=>s+v.qty,0)+' item</small>';
      if(panelCta){ panelCta.disabled=false; panelCta.textContent='Lanjut Checkout →'; }
    }
  })
  .catch(err=>{
    console.error(err);
    alert('Gagal terhubung ke server.\n\nDetail: '+err.message);
    bar.style.opacity='1'; bar.style.pointerEvents='all';
    bar.querySelector('.cart-lbl').innerHTML='Lihat Pesanan<small id="cartDesc">'+Object.values(cart).reduce((s,v)=>s+v.qty,0)+' item</small>';
    if(panelCta){ panelCta.disabled=false; panelCta.textContent='Lanjut Checkout →'; }
  });
}

function fmt(n){ return new Intl.NumberFormat('id-ID').format(n); }
function showToast(msg){
  const t=document.getElementById('toast');
  t.textContent=msg; t.classList.add('show');
  setTimeout(()=>t.classList.remove('show'),2000);
}
</script>
</body>
</html>