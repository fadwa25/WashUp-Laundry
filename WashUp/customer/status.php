<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'CUSTOMER') {
    header('Location: ../index.php'); exit;
}

$user_id = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT p.*,
           t.nama AS toko_nama, t.foto AS toko_foto
    FROM washup_pesanan p
    JOIN laundry_toko t ON t.id = p.toko_id
    WHERE p.customer_id = ?
    ORDER BY p.created_at DESC
");
$stmt->execute([$user_id]);
$pesanan_list = $stmt->fetchAll();

$status_meta = [
    'MENUNGGU_KONFIRMASI' => ['label'=>'Menunggu Kurir',      'color'=>'#f57c00','bg'=>'#fff3e0','icon'=>'⏳'],
    'DIKONFIRMASI'        => ['label'=>'Dikonfirmasi Laundry','color'=>'#1e8c45','bg'=>'#e6f4ea','icon'=>'✅'],
    'DIPROSES'            => ['label'=>'Sedang Diproses',     'color'=>'#0097a7','bg'=>'#e0f7fa','icon'=>'🫧'],
    'SELESAI_CUCI'        => ['label'=>'Selesai Cuci',        'color'=>'#1e8c45','bg'=>'#e6f4ea','icon'=>'✨'],
    'MENUNGGU_JEMPUT'     => ['label'=>'Menunggu Jemput',     'color'=>'#1a73e8','bg'=>'#e8f0fe','icon'=>'🛵'],
    'DIJEMPUT'            => ['label'=>'Kurir Menjemput',     'color'=>'#1a73e8','bg'=>'#e8f0fe','icon'=>'🛵'],
    'TIBA_DI_CUSTOMER'    => ['label'=>'Kurir Tiba',          'color'=>'#1a73e8','bg'=>'#e8f0fe','icon'=>'📍'],
    'MENUJU_LAUNDRY'      => ['label'=>'Menuju Laundry',      'color'=>'#9c27b0','bg'=>'#f3e5f5','icon'=>'🧺'],
    'MENUNGGU_ANTAR'      => ['label'=>'Menunggu Kurir Antar','color'=>'#1a73e8','bg'=>'#e8f0fe','icon'=>'📦'],
    'DIANTAR'             => ['label'=>'Sedang Diantar',      'color'=>'#1a73e8','bg'=>'#e8f0fe','icon'=>'🛵'],
    'SELESAI'             => ['label'=>'Selesai',             'color'=>'#1e8c45','bg'=>'#e6f4ea','icon'=>'🎉'],
    'DIBATALKAN'          => ['label'=>'Dibatalkan',          'color'=>'#d32f2f','bg'=>'#fdecea','icon'=>'❌'],
];

$laundry_statuses = ['DIKONFIRMASI','DIPROSES','SELESAI_CUCI'];
$kurir_statuses   = ['MENUNGGU_KONFIRMASI',
                     'MENUNGGU_JEMPUT','DIJEMPUT','TIBA_DI_CUSTOMER','MENUJU_LAUNDRY',
                     'MENUNGGU_ANTAR','DIANTAR','SELESAI','DIBATALKAN'];

$di_laundry = array_values(array_filter($pesanan_list, fn($p) => in_array($p['status_pesanan'], $laundry_statuses)));
$di_kurir   = array_values(array_filter($pesanan_list, fn($p) => in_array($p['status_pesanan'], $kurir_statuses)));

$active_tab = ($_GET['tab'] ?? 'status') === 'riwayat' ? 'riwayat' : 'status';

$laundry_phases = ['DIKONFIRMASI','DIPROSES','SELESAI_CUCI'];
$laundry_lbl    = ['DIKONFIRMASI'=>'Dikonfirmasi','DIPROSES'=>'Diproses','SELESAI_CUCI'=>'Selesai Cuci'];
$laundry_icon   = ['DIKONFIRMASI'=>'✅','DIPROSES'=>'🫧','SELESAI_CUCI'=>'✨'];

$kurir_phases = [
    ['statuses'=>['MENUNGGU_KONFIRMASI'],                  'icon'=>'⏳','label'=>'Menunggu'],
    ['statuses'=>['MENUNGGU_JEMPUT','DIJEMPUT'],           'icon'=>'🛵','label'=>'Jemput'],
    ['statuses'=>['TIBA_DI_CUSTOMER','MENUJU_LAUNDRY'],    'icon'=>'🧺','label'=>'Ke Laundry'],
    ['statuses'=>['MENUNGGU_ANTAR','DIANTAR'],             'icon'=>'🏠','label'=>'Diantar'],
    ['statuses'=>['SELESAI'],                              'icon'=>'🎉','label'=>'Selesai'],
];

function kurirPhaseIdx($status, $phases) {
    foreach ($phases as $i => $ph) {
        if (in_array($status, $ph['statuses'])) return $i;
    }
    return 0;
}

$kurir_aktif_st = ['MENUNGGU_KONFIRMASI','MENUNGGU_JEMPUT','DIJEMPUT','TIBA_DI_CUSTOMER','MENUJU_LAUNDRY','MENUNGGU_ANTAR','DIANTAR'];
$final_st       = ['SELESAI','DIBATALKAN'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0"/>
<title>Pesanan Saya – WashUp</title>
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
body{font-family:var(--font);background:#f0f2f5;color:var(--ink);min-height:100vh;padding-bottom:88px}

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

/* TAB STRIP */
.tab-strip{display:flex;background:var(--white);border-bottom:2px solid var(--gray-2);position:sticky;top:69px;z-index:200}
.tab-btn{flex:1;padding:13px 8px 11px;border:none;background:none;font-family:var(--font);font-size:13px;font-weight:700;color:var(--gray-5);cursor:pointer;border-bottom:3px solid transparent;margin-bottom:-2px;transition:color .18s,border-color .18s;display:flex;align-items:center;justify-content:center;gap:7px}
.tab-btn.active{color:var(--green);border-bottom-color:var(--green)}
.tab-chip{font-size:10px;font-weight:800;padding:2px 8px;border-radius:20px;background:var(--gray-1);color:var(--gray-5);transition:all .18s;min-width:20px;text-align:center}
.tab-btn.active .tab-chip{background:var(--green-l);color:var(--green-d)}
.tab-chip.has-live{background:var(--orange);color:white}

/* PANELS */
.panel{display:none;max-width:540px;margin:0 auto;padding:16px 12px 8px}
.panel.show{display:block}

/* SECTION DIVIDER */
.sec-divider{font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.6px;color:var(--gray-5);margin:0 2px 10px;padding-bottom:10px;border-bottom:1px dashed var(--gray-3);display:flex;align-items:center;gap:8px}

/* CARD BASE */
.order-card{background:var(--white);border-radius:var(--r);margin-bottom:12px;overflow:hidden;cursor:pointer;box-shadow:0 1px 6px rgba(0,0,0,.06);border:1.5px solid var(--gray-2);border-left-width:4px;transition:transform .15s,box-shadow .15s}
.order-card:hover{transform:translateY(-2px);box-shadow:0 5px 18px rgba(0,0,0,.1)}
.order-card.c-green {border-left-color:var(--green)}
.order-card.c-orange{border-left-color:var(--orange)}
.order-card.c-blue  {border-left-color:var(--blue)}
.order-card.c-gray  {border-left-color:var(--gray-3);opacity:.8}
.order-card.c-red   {border-left-color:var(--red);opacity:.8}

/* CARD HEAD */
.card-head{display:flex;align-items:center;gap:12px;padding:14px 14px 13px;border-bottom:1px solid var(--gray-1)}
.toko-img{width:44px;height:44px;border-radius:10px;flex-shrink:0;background:var(--gray-1);overflow:hidden;display:flex;align-items:center;justify-content:center;font-size:22px}
.toko-img img{width:100%;height:100%;object-fit:cover}
.toko-info{flex:1;min-width:0}
.toko-name{font-size:14px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.order-kode{font-size:11px;color:var(--gray-5);margin-top:1px}
.status-pill{font-size:10px;font-weight:800;padding:4px 11px;border-radius:20px;white-space:nowrap;flex-shrink:0}

/* PROGRESS BAR */
.prog-wrap{padding:14px 16px 12px}
.prog-track{display:flex;align-items:center}
.prog-step{display:flex;flex-direction:column;align-items:center;gap:5px;flex-shrink:0}
.prog-icon{width:32px;height:32px;border-radius:50%;font-size:15px;display:flex;align-items:center;justify-content:center;background:var(--gray-1);border:2px solid var(--gray-3);flex-shrink:0;transition:all .3s}
.prog-icon.done   {background:var(--green-l);border-color:var(--green)}
.prog-icon.current{background:#fff3e0;border-color:var(--orange);box-shadow:0 0 0 4px rgba(245,124,0,.15);animation:gpulse 1.6s ease-in-out infinite}
@keyframes gpulse{0%,100%{box-shadow:0 0 0 0 rgba(245,124,0,.3)}50%{box-shadow:0 0 0 5px rgba(245,124,0,0)}}
.prog-connector{flex:1;height:2px;background:var(--gray-3);min-width:0}
.prog-connector.done{background:var(--green)}
.prog-labels{display:flex;margin-top:6px}
.prog-lbl-item{flex:1;font-size:9px;font-weight:700;color:var(--gray-4);text-align:center}
.prog-lbl-item.on{color:var(--green-d)}
.prog-lbl-item:first-child{text-align:left}
.prog-lbl-item:last-child{text-align:right}

/* JOURNEY BAR */
.journey-wrap{padding:14px 16px 12px}
.journey-track{display:flex;align-items:center}
.journey-node{display:flex;flex-direction:column;align-items:center;gap:5px;flex-shrink:0}
.journey-icon{width:32px;height:32px;border-radius:50%;font-size:15px;display:flex;align-items:center;justify-content:center;background:var(--gray-1);border:2px solid var(--gray-3);flex-shrink:0;transition:all .3s}
.journey-icon.done   {background:var(--blue-l);border-color:var(--blue)}
.journey-icon.current{background:var(--orange-l);border-color:var(--orange);box-shadow:0 0 0 4px rgba(245,124,0,.15);animation:jpulse 1.6s ease-in-out infinite}
.journey-icon.selesai{background:var(--green-l);border-color:var(--green)}
@keyframes jpulse{0%,100%{box-shadow:0 0 0 0 rgba(245,124,0,.3)}50%{box-shadow:0 0 0 5px rgba(245,124,0,0)}}
.journey-connector{flex:1;height:2px;background:var(--gray-3);min-width:0}
.journey-connector.done{background:var(--blue)}
.journey-connector.selesai{background:var(--green)}
.journey-labels{display:flex;margin-top:6px}
.journey-lbl-item{flex:1;font-size:9px;font-weight:700;color:var(--gray-4);text-align:center}
.journey-lbl-item.on   {color:var(--blue-d)}
.journey-lbl-item.done {color:var(--blue-d)}
.journey-lbl-item.done-g{color:var(--green-d)}
.journey-lbl-item:first-child{text-align:left}
.journey-lbl-item:last-child{text-align:right}

/* CARD BODY */
.card-body{display:flex;justify-content:space-between;align-items:center;padding:11px 14px}
.order-meta{font-size:12px;color:var(--gray-5);line-height:1.7}
.order-total{font-size:15px;font-weight:800;color:var(--green)}
.order-total.muted{color:var(--gray-4)}

/* EMPTY */
.empty-state{text-align:center;padding:60px 20px 40px}
.empty-state .ei{font-size:52px;margin-bottom:14px}
.empty-state h3{font-size:16px;font-weight:800;margin-bottom:6px}
.empty-state p{font-size:13px;color:var(--gray-5);line-height:1.7;margin-bottom:22px}
.empty-state a{display:inline-block;background:var(--green);color:white;border-radius:12px;padding:12px 28px;font-size:14px;font-weight:800;text-decoration:none;transition:background .15s}
.empty-state a:hover{background:var(--green-d)}

/* BOTTOM NAV */
.bottom-nav{position:fixed;bottom:0;left:0;right:0;z-index:200;background:var(--white);border-top:1px solid var(--gray-2);display:flex}
.nav-item{flex:1;display:flex;flex-direction:column;align-items:center;padding:10px 0 14px;font-size:10px;font-weight:700;color:var(--gray-5);text-decoration:none;gap:4px;transition:color .15s}
.nav-item svg{width:22px;height:22px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.nav-item.active{color:var(--green)}
@media(min-width:900px){
  .panel{
    max-width:none;
    padding:16px 32px 8px;
  }
}
</style>
</head>
<body>

<div class="topbar">
  <button class="back-btn" onclick="window.location.href='home.php'">
    <svg viewBox="0 0 24 24"><path d="M15 18L9 12L15 6"/></svg>
  </button>
  <div class="topbar-text">
    <h1>Pesanan Saya</h1>
    <p>Pantau semua cucianmu di sini</p>
  </div>
</div>

<div class="tab-strip">
  <button class="tab-btn <?php echo $active_tab==='status'?'active':''; ?>"
    id="btn-status" onclick="switchTab('status')">
    🧺 Status Cucian
    <span class="tab-chip <?php echo count($di_laundry)>0?'has-live':''; ?>"
      id="chip-status"><?php echo count($di_laundry); ?></span>
  </button>
  <button class="tab-btn <?php echo $active_tab==='riwayat'?'active':''; ?>"
    id="btn-riwayat" onclick="switchTab('riwayat')">
    🛵 Status Kurir
    <span class="tab-chip" id="chip-riwayat"><?php echo count($di_kurir); ?></span>
  </button>
</div>

<div class="panel <?php echo $active_tab==='status'?'show':''; ?>" id="panel-status">
<?php if (empty($di_laundry)): ?>
  <div class="empty-state">
    <div class="ei">🧺</div>
    <h3>Tidak ada cucian di laundry</h3>
    <p>Pesanan yang sedang dikonfirmasi atau<br>diproses laundry akan muncul di sini.</p>
    <a href="home.php">Cari Laundry</a>
  </div>
<?php else:
  $pay = ['CASH'=>'🎫 Cash','EWALLET'=>'📱 E-Wallet','BANK'=>'🏦 Bank'];
  foreach ($di_laundry as $p):
    $meta  = $status_meta[$p['status_pesanan']] ?? ['label'=>$p['status_pesanan'],'color'=>'#5f6368','bg'=>'#f1f3f4','icon'=>'📌'];
    $tgl   = date('d M Y', strtotime($p['created_at']));
    $cur_i = array_search($p['status_pesanan'], $laundry_phases);
    if ($cur_i === false) $cur_i = 0;
?>
  <div class="order-card c-green"
    onclick="window.location.href='newstatus.php?id=<?php echo $p['id']; ?>'">
    <div class="card-head">
      <div class="toko-img">
        <?php if (!empty($p['toko_foto'])): ?>
          <img src="../<?php echo htmlspecialchars($p['toko_foto']); ?>" onerror="this.parentElement.innerHTML='🧺'">
        <?php else: ?>🧺<?php endif; ?>
      </div>
      <div class="toko-info">
        <div class="toko-name"><?php echo htmlspecialchars($p['toko_nama']); ?></div>
        <div class="order-kode">#<?php echo htmlspecialchars($p['kode_pesanan']); ?> · <?php echo $tgl; ?></div>
      </div>
      <span class="status-pill" style="background:<?php echo $meta['bg']; ?>;color:<?php echo $meta['color']; ?>">
        <?php echo $meta['icon'].' '.$meta['label']; ?>
      </span>
    </div>
    <div class="prog-wrap">
      <div class="prog-track">
        <?php foreach ($laundry_phases as $i => $s):
          $done=$i<$cur_i; $current=$i===$cur_i; ?>
          <?php if ($i>0): ?><div class="prog-connector <?php echo $i<=$cur_i?'done':''; ?>"></div><?php endif; ?>
          <div class="prog-step">
            <div class="prog-icon <?php echo $done?'done':($current?'current':''); ?>"><?php echo $laundry_icon[$s]; ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="prog-labels">
        <?php foreach ($laundry_phases as $i => $s):
          $done=$i<$cur_i; $current=$i===$cur_i; ?>
          <div class="prog-lbl-item <?php echo ($done||$current)?'on':''; ?>"><?php echo $laundry_lbl[$s]; ?></div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card-body">
      <div class="order-meta">
        <?php echo $pay[$p['metode_bayar']] ?? $p['metode_bayar']; ?> &nbsp;·&nbsp;
        <?php echo $p['status_bayar']==='LUNAS'?'✅ Lunas':'⏳ Belum Lunas'; ?>
      </div>
      <div class="order-total">Rp <?php echo number_format($p['total'],0,',','.'); ?></div>
    </div>
  </div>
<?php endforeach; endif; ?>
</div>

<div class="panel <?php echo $active_tab==='riwayat'?'show':''; ?>" id="panel-riwayat">
<?php if (empty($di_kurir)): ?>
  <div class="empty-state">
    <div class="ei">🛵</div>
    <h3>Belum ada aktivitas kurir</h3>
    <p>Pesanan yang menunggu konfirmasi kurir,<br>sedang dijemput/diantar, atau sudah selesai<br>akan muncul di sini.</p>
    <a href="home.php">Cari Laundry</a>
  </div>
<?php else:
  $kurir_aktif = array_values(array_filter($di_kurir, fn($p) => in_array($p['status_pesanan'], $kurir_aktif_st)));
  $final       = array_values(array_filter($di_kurir, fn($p) => in_array($p['status_pesanan'], $final_st)));
  $pay         = ['CASH'=>'🎫 Cash','EWALLET'=>'📱 E-Wallet','BANK'=>'🏦 Bank'];
?>
  <?php if (!empty($kurir_aktif)): ?>
  <div class="sec-divider">🛵 Proses Kurir</div>
  <?php foreach ($kurir_aktif as $p):
    $meta      = $status_meta[$p['status_pesanan']] ?? ['label'=>$p['status_pesanan'],'color'=>'#5f6368','bg'=>'#f1f3f4','icon'=>'🛵'];
    $tgl       = date('d M Y', strtotime($p['created_at']));
    $cur_phase = kurirPhaseIdx($p['status_pesanan'], $kurir_phases);
    $is_waiting = $p['status_pesanan'] === 'MENUNGGU_KONFIRMASI';
    $card_color = $is_waiting ? 'c-orange' : 'c-blue';
  ?>
  <div class="order-card <?php echo $card_color; ?>"
    onclick="window.location.href='tracking_kurir.php?id=<?php echo $p['id']; ?>'">
    <div class="card-head">
      <div class="toko-img">
        <?php if (!empty($p['toko_foto'])): ?>
          <img src="../<?php echo htmlspecialchars($p['toko_foto']); ?>" onerror="this.parentElement.innerHTML='🧺'">
        <?php else: ?>🧺<?php endif; ?>
      </div>
      <div class="toko-info">
        <div class="toko-name"><?php echo htmlspecialchars($p['toko_nama']); ?></div>
        <div class="order-kode">#<?php echo htmlspecialchars($p['kode_pesanan']); ?> · <?php echo $tgl; ?></div>
      </div>
      <span class="status-pill" style="background:<?php echo $meta['bg']; ?>;color:<?php echo $meta['color']; ?>">
        <?php echo $meta['icon'].' '.$meta['label']; ?>
      </span>
    </div>
    <div class="journey-wrap">
      <div class="journey-track">
        <?php foreach ($kurir_phases as $pi => $phase):
          $done=$pi<$cur_phase; $current=$pi===$cur_phase;
          $selesai=$p['status_pesanan']==='SELESAI'&&$pi===count($kurir_phases)-1;
          $icon_cls=$selesai?'selesai':($done?'done':($current?'current':''));
          $line_cls=($done||$selesai)?'done':'';
        ?>
          <?php if ($pi>0): ?><div class="journey-connector <?php echo $line_cls; ?>"></div><?php endif; ?>
          <div class="journey-node">
            <div class="journey-icon <?php echo $icon_cls; ?>"><?php echo $phase['icon']; ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="journey-labels">
        <?php foreach ($kurir_phases as $pi => $phase):
          $done=$pi<$cur_phase; $current=$pi===$cur_phase;
          $selesai=$p['status_pesanan']==='SELESAI'&&$pi===count($kurir_phases)-1;
          $lbl_cls=$selesai?'done-g':($done?'done':($current?'on':''));
        ?>
          <div class="journey-lbl-item <?php echo $lbl_cls; ?>"><?php echo $phase['label']; ?></div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card-body">
      <div class="order-meta">
        <?php echo $pay[$p['metode_bayar']] ?? $p['metode_bayar']; ?> &nbsp;·&nbsp;
        <?php echo $p['status_bayar']==='LUNAS'?'✅ Lunas':'⏳ Belum Lunas'; ?>
      </div>
      <div class="order-total">Rp <?php echo number_format($p['total'],0,',','.'); ?></div>
    </div>
  </div>
  <?php endforeach; endif; ?>

  <?php if (!empty($final)): ?>
  <div class="sec-divider" style="<?php echo !empty($kurir_aktif)?'margin-top:6px':''; ?>">
    📦 Selesai &amp; Dibatalkan
  </div>
  <?php foreach ($final as $p):
    $meta     = $status_meta[$p['status_pesanan']] ?? ['label'=>$p['status_pesanan'],'color'=>'#5f6368','bg'=>'#f1f3f4','icon'=>'📌'];
    $is_cancel= $p['status_pesanan']==='DIBATALKAN';
    $tgl      = date('d M Y', strtotime($p['created_at']));
  ?>
  <div class="order-card <?php echo $is_cancel?'c-red':'c-gray'; ?>"
    onclick="window.location.href='tracking_kurir.php?id=<?php echo $p['id']; ?>'">
    <div class="card-head">
      <div class="toko-img">
        <?php if (!empty($p['toko_foto'])): ?>
          <img src="../<?php echo htmlspecialchars($p['toko_foto']); ?>" onerror="this.parentElement.innerHTML='🧺'">
        <?php else: ?>🧺<?php endif; ?>
      </div>
      <div class="toko-info">
        <div class="toko-name"><?php echo htmlspecialchars($p['toko_nama']); ?></div>
        <div class="order-kode">#<?php echo htmlspecialchars($p['kode_pesanan']); ?> · <?php echo $tgl; ?></div>
      </div>
      <span class="status-pill" style="background:<?php echo $meta['bg']; ?>;color:<?php echo $meta['color']; ?>">
        <?php echo $meta['icon'].' '.$meta['label']; ?>
      </span>
    </div>
    <div class="card-body">
      <div class="order-meta">
        <?php echo $pay[$p['metode_bayar']] ?? $p['metode_bayar']; ?> &nbsp;·&nbsp;
        <?php echo $p['status_bayar']==='LUNAS'?'✅ Lunas':'⏳ Belum Lunas'; ?>
      </div>
      <div class="order-total <?php echo $is_cancel?'muted':''; ?>">
        Rp <?php echo number_format($p['total'],0,',','.'); ?>
      </div>
    </div>
  </div>
  <?php endforeach; endif; ?>
<?php endif; ?>
</div>

<nav class="bottom-nav">
  <a href="home.php" class="nav-item">
    <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
    HOME
  </a>
  <a href="status.php" class="nav-item active">
    <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="12" cy="12" r="4"/></svg>
    STATUS
  </a>
  <a href="riwayat.php" class="nav-item">
    <svg viewBox="0 0 24 24"><polyline points="12 8 12 12 14 14"/><path d="M3.05 11a9 9 0 1 0 .5-4"/><polyline points="3 3 3 7 7 7"/></svg>
    RIWAYAT
  </a>
  <a href="profil.php" class="nav-item">
    <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
    PROFIL
  </a>
</nav>
<script>
function switchTab(name) {
  document.getElementById('panel-status').classList.toggle('show', name==='status');
  document.getElementById('panel-riwayat').classList.toggle('show', name==='riwayat');
  document.getElementById('btn-status').classList.toggle('active', name==='status');
  document.getElementById('btn-riwayat').classList.toggle('active', name==='riwayat');
  history.replaceState(null,'','?tab='+name);
  window.scrollTo(0,0);
}
</script>
</body>
</html>