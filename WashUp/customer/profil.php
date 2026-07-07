<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'CUSTOMER') {
    header('Location: ../index.php'); exit;
}

$user_id  = (int)$_SESSION['user_id'];
$back     = ($_GET['back'] ?? '') === 'checkout' ? 'checkout' : 'home';

/* Handle POST (simpan / edit / hapus / utama) */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id    = (int)($_POST['id'] ?? 0);
        $data  = [
            $_POST['label']          ?? 'Rumah',
            $_POST['nama_penerima']  ?? '',
            $_POST['no_hp']          ?? '',
            $_POST['alamat_lengkap'] ?? '',
            $_POST['kecamatan']      ?? null,
            $_POST['kota']           ?? null,
            $_POST['lat']            ?? null,
            $_POST['lng']            ?? null,
            $user_id,
        ];
        if ($id) {
            // Edit
            $data[] = $id;
            $pdo->prepare("
                UPDATE washup_alamat
                SET label=?, nama_penerima=?, no_hp=?, alamat_lengkap=?,
                    kecamatan=?, kota=?, lat=?, lng=?
                WHERE user_id=? AND id=?
            ")->execute($data);
        } else {
            // Tambah baru
            $pdo->prepare("
                INSERT INTO washup_alamat
                  (label, nama_penerima, no_hp, alamat_lengkap, kecamatan, kota, lat, lng, user_id)
                VALUES (?,?,?,?,?,?,?,?,?)
            ")->execute($data);
        }
    } elseif ($action === 'hapus') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM washup_alamat WHERE id=? AND user_id=?")->execute([$id, $user_id]);
    } elseif ($action === 'utama') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE washup_alamat SET is_utama=0 WHERE user_id=?")->execute([$user_id]);
        $pdo->prepare("UPDATE washup_alamat SET is_utama=1 WHERE id=? AND user_id=?")->execute([$id, $user_id]);
    }

    header('Location: profil.php?back=' . $back); exit;
}

/* Ambil semua alamat */
$stmt = $pdo->prepare("SELECT * FROM washup_alamat WHERE user_id=? ORDER BY is_utama DESC, id DESC");
$stmt->execute([$user_id]);
$alamat_list = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0"/>
<title>profil – WashUp</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --green:#1e8c45;--green-l:#e6f4ea;--green-d:#166835;
  --blue:#1a73e8;--blue-l:#e8f0fe;
  --red:#d32f2f;--red-l:#fdecea;
  --gray-0:#f8f9fa;--gray-1:#f1f3f4;--gray-2:#e8eaed;
  --gray-3:#dadce0;--gray-4:#9aa0a6;--gray-5:#5f6368;
  --ink:#202124;--white:#fff;
  --font:'Plus Jakarta Sans',sans-serif;
}
body{font-family:var(--font);background:#f0f2f5;color:var(--ink);
  min-height:100vh;padding-bottom:30px}
.topbar{position:sticky;top:0;z-index:200;background:var(--white);
  border-bottom:1px solid var(--gray-2);display:flex;align-items:center;
  gap:12px;padding:14px 18px}
.back-btn{width:36px;height:36px;border-radius:50%;border:none;
  background:var(--gray-1);display:flex;align-items:center;justify-content:center;
  cursor:pointer;flex-shrink:0}
.back-btn svg{width:20px;height:20px;stroke:var(--ink);fill:none;
  stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}
.topbar h1{font-size:16px;font-weight:800;flex:1}

.page{max-width:540px;margin:0 auto;padding:14px 12px}

/* ADDR CARD */
.addr-card{background:var(--white);border-radius:14px;
  margin-bottom:12px;overflow:hidden;
  box-shadow:0 1px 4px rgba(0,0,0,.06)}
.addr-card-head{padding:14px 16px;display:flex;
  align-items:flex-start;justify-content:space-between;gap:10px}
.addr-main{flex:1}
.addr-label-row{display:flex;align-items:center;gap:8px;margin-bottom:4px}
.addr-label{font-size:14px;font-weight:800}
.badge-utama{font-size:10px;font-weight:800;background:var(--green);
  color:white;padding:2px 8px;border-radius:20px}
.addr-name-row{font-size:12px;color:var(--gray-5);margin-bottom:3px}
.addr-full-text{font-size:13px;line-height:1.5}
.addr-actions{display:flex;gap:6px;border-top:1px solid var(--gray-1);padding:10px 16px}
.addr-act-btn{flex:1;padding:9px;border-radius:8px;border:none;
  font-family:var(--font);font-size:12px;font-weight:700;
  cursor:pointer;transition:background .15s;display:flex;
  align-items:center;justify-content:center;gap:5px}
.btn-edit{background:var(--blue-l);color:var(--blue)}
.btn-hapus{background:var(--red-l);color:var(--red)}
.btn-utama{background:var(--green-l);color:var(--green-d)}

/* TAMBAH BTN */
.btn-tambah{display:flex;align-items:center;justify-content:center;gap:8px;
  width:100%;padding:14px;border-radius:14px;border:2px dashed var(--green);
  background:var(--green-l);font-family:var(--font);
  font-size:14px;font-weight:800;color:var(--green);
  cursor:pointer;transition:background .2s;margin-bottom:14px}
.btn-tambah:hover{background:#c8ecd4}

/* MODAL FORM */
.modal-ov{display:none;position:fixed;inset:0;z-index:500;
  background:rgba(0,0,0,.5);backdrop-filter:blur(3px);
  align-items:flex-end;justify-content:center}
.modal-ov.open{display:flex}
.modal-sheet{width:100%;max-width:540px;background:var(--white);
  border-radius:24px 24px 0 0;max-height:92vh;overflow-y:auto;
  animation:slideUp .3s cubic-bezier(.32,1,.23,1)}
@keyframes slideUp{from{transform:translateY(100%)}to{transform:translateY(0)}}
.modal-handle{width:40px;height:4px;background:var(--gray-3);
  border-radius:4px;margin:14px auto 6px}
.modal-hdr{padding:12px 20px 14px;border-bottom:1px solid var(--gray-1);
  display:flex;align-items:center;justify-content:space-between}
.modal-hdr h3{font-size:16px;font-weight:800}
.modal-close{width:30px;height:30px;border-radius:50%;border:none;
  background:var(--gray-1);font-size:15px;cursor:pointer}

/* FORM */
.form-body{padding:16px 20px}
.form-group{margin-bottom:14px}
.form-label{font-size:12px;font-weight:800;margin-bottom:6px;display:block}
.form-input{width:100%;border:1.5px solid var(--gray-3);border-radius:10px;
  padding:11px 13px;font-family:var(--font);font-size:13px;
  outline:none;transition:border-color .2s}
.form-input:focus{border-color:var(--green)}
.form-row{display:flex;gap:10px}
.form-row .form-group{flex:1}

/* MAP PICKER */
.map-pick-wrap{border:1.5px solid var(--gray-3);border-radius:10px;
  overflow:hidden;margin-top:6px}
.map-pick-head{padding:10px 12px;background:var(--gray-0);
  font-size:12px;font-weight:700;color:var(--gray-5);
  display:flex;align-items:center;gap:6px}
#pickMap{height:200px}
.btn-my-loc{border:none;background:var(--blue-l);color:var(--blue);
  font-family:var(--font);font-size:12px;font-weight:700;
  padding:6px 12px;border-radius:8px;cursor:pointer;margin-left:auto}

/* SUBMIT */
.form-submit{width:100%;background:var(--green);color:white;border:none;
  border-radius:12px;padding:14px;font-family:var(--font);
  font-size:15px;font-weight:800;cursor:pointer;margin-top:4px}
.form-submit:hover{background:var(--green-d)}

/* EMPTY */
.empty-addr{text-align:center;padding:40px 20px;color:var(--gray-5)}
.empty-addr .ei{font-size:48px;margin-bottom:10px}
</style>
</head>
<body>

<div class="topbar">
  <button class="back-btn"
    onclick="window.location.href='<?php echo $back === 'checkout' ? 'checkout.php' : 'home.php'; ?>'">
    <svg viewBox="0 0 24 24"><path d="M15 18L9 12L15 6"/></svg>
  </button>
  <h1>Alamat Saya</h1>
</div>

<div class="page">
  <button class="btn-tambah" onclick="openForm()">
    + Tambah Alamat Baru
  </button>

  <?php if (empty($alamat_list)): ?>
    <div class="empty-addr">
      <div class="ei">📍</div>
      <p>Belum ada alamat tersimpan.<br>Tambahkan alamat penjemputan kamu.</p>
    </div>
  <?php else: ?>
    <?php foreach ($alamat_list as $addr): ?>
    <div class="addr-card">
      <div class="addr-card-head">
        <div class="addr-main">
          <div class="addr-label-row">
            <span class="addr-label"><?php echo htmlspecialchars($addr['label']); ?></span>
            <?php if ($addr['is_utama']): ?><span class="badge-utama">Utama</span><?php endif; ?>
          </div>
          <div class="addr-name-row">
            <?php echo htmlspecialchars($addr['nama_penerima']); ?> · <?php echo htmlspecialchars($addr['no_hp']); ?>
          </div>
          <div class="addr-full-text">
            <?php echo htmlspecialchars($addr['alamat_lengkap']); ?>
            <?php if ($addr['kecamatan']): ?>, <?php echo htmlspecialchars($addr['kecamatan']); ?><?php endif; ?>
            <?php if ($addr['kota']): ?>, <?php echo htmlspecialchars($addr['kota']); ?><?php endif; ?>
          </div>
        </div>
      </div>
      <div class="addr-actions">
        <button class="addr-act-btn btn-edit"
          onclick='openForm(<?php echo json_encode($addr, JSON_UNESCAPED_UNICODE); ?>)'>
          Edit
        </button>
        <?php if (!$addr['is_utama']): ?>
        <form method="POST" style="flex:1">
          <input type="hidden" name="action" value="utama">
          <input type="hidden" name="id" value="<?php echo $addr['id']; ?>">
          <button type="submit" class="addr-act-btn btn-utama" style="width:100%">
            ⭐ Jadikan Utama
          </button>
        </form>
        <?php endif; ?>
        <form method="POST" style="flex:1"
          onsubmit="return confirm('Hapus alamat ini?')">
          <input type="hidden" name="action" value="hapus">
          <input type="hidden" name="id" value="<?php echo $addr['id']; ?>">
          <button type="submit" class="addr-act-btn btn-hapus" style="width:100%">
            Hapus
          </button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php if ($back === 'checkout' && !empty($alamat_list)): ?>
  <div style="margin-top:8px">
    <a href="checkout.php"
      style="display:block;text-align:center;background:var(--green);color:white;
      border-radius:12px;padding:14px;font-size:15px;font-weight:800;
      text-decoration:none">
      ← Kembali ke Checkout
    </a>
  </div>
  <?php endif; ?>
</div>

<!-- MODAL FORM ALAMAT -->
<div class="modal-ov" id="formModal">
  <div class="modal-sheet">
    <div class="modal-handle"></div>
    <div class="modal-hdr">
      <h3 id="formTitle">Tambah Alamat</h3>
      <button class="modal-close" onclick="closeForm()">✕</button>
    </div>
    <div class="form-body">
      <form method="POST" id="addrForm">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" id="fId" value="">
        <input type="hidden" name="lat" id="fLat" value="">
        <input type="hidden" name="lng" id="fLng" value="">

        <div class="form-group">
          <label class="form-label">Label Alamat</label>
          <input type="text" name="label" id="fLabel" class="form-input"
            placeholder="Rumah / Kos / Kantor" required>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Nama Penerima</label>
            <input type="text" name="nama_penerima" id="fNama" class="form-input"
              placeholder="Nama lengkap" required>
          </div>
          <div class="form-group">
            <label class="form-label">No. HP</label>
            <input type="tel" name="no_hp" id="fHp" class="form-input"
              placeholder="08xx" required>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Alamat Lengkap</label>
          <input type="text" name="alamat_lengkap" id="fAlamat" class="form-input"
            placeholder="Jl. ... No. ... RT/RW ..." required>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Kecamatan</label>
            <input type="text" name="kecamatan" id="fKecamatan" class="form-input"
              placeholder="Opsional">
          </div>
          <div class="form-group">
            <label class="form-label">Kota</label>
            <input type="text" name="kota" id="fKota" class="form-input"
              placeholder="Opsional">
          </div>
        </div>

        <!-- MAP PICKER -->
        <div class="form-group">
          <label class="form-label">📍 Pin Lokasi di Peta</label>
          <div class="map-pick-wrap">
            <div class="map-pick-head">
              Tap peta untuk pin lokasi kamu
              <button type="button" class="btn-my-loc" onclick="useMyLocation()">
                📍 Lokasiku
              </button>
            </div>
            <div id="pickMap"></div>
          </div>
          <div id="latLngInfo" style="font-size:11px;color:var(--gray-5);margin-top:4px;text-align:center">
            Belum dipilih
          </div>
        </div>

        <button type="submit" class="form-submit">Simpan Alamat</button>
      </form>
    </div>
  </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
let pickMap = null, pickMarker = null;

function openForm(data) {
  document.getElementById('formModal').classList.add('open');
  document.body.style.overflow = 'hidden';

  if (data) {
    document.getElementById('formTitle').textContent = 'Edit Alamat';
    document.getElementById('fId').value         = data.id;
    document.getElementById('fLabel').value      = data.label;
    document.getElementById('fNama').value        = data.nama_penerima;
    document.getElementById('fHp').value          = data.no_hp;
    document.getElementById('fAlamat').value      = data.alamat_lengkap;
    document.getElementById('fKecamatan').value   = data.kecamatan || '';
    document.getElementById('fKota').value        = data.kota || '';
    document.getElementById('fLat').value         = data.lat || '';
    document.getElementById('fLng').value         = data.lng || '';
  } else {
    document.getElementById('formTitle').textContent = 'Tambah Alamat';
    document.getElementById('addrForm').reset();
    document.getElementById('fId').value = '';
  }

  // Init map setelah modal terbuka
  setTimeout(() => {
    if (!pickMap) {
      pickMap = L.map('pickMap', { zoomControl: false });
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(pickMap);
      pickMap.on('click', e => setPin(e.latlng.lat, e.latlng.lng));
    }
    pickMap.invalidateSize();
    const lat = parseFloat(document.getElementById('fLat').value);
    const lng = parseFloat(document.getElementById('fLng').value);
    if (lat && lng) {
      setPin(lat, lng);
      pickMap.setView([lat, lng], 16);
    } else {
      pickMap.setView([-7.35, 108.2], 13); // Default Tasikmalaya
    }
  }, 200);
}

function closeForm() {
  document.getElementById('formModal').classList.remove('open');
  document.body.style.overflow = '';
}

function setPin(lat, lng) {
  document.getElementById('fLat').value = lat.toFixed(8);
  document.getElementById('fLng').value = lng.toFixed(8);
  document.getElementById('latLngInfo').textContent =
    `📍 ${lat.toFixed(5)}, ${lng.toFixed(5)}`;
  const icon = L.divIcon({html:'<div style="font-size:28px;line-height:1">📍</div>',
    className:'', iconAnchor:[14,28]});
  if (pickMarker) pickMarker.setLatLng([lat, lng]);
  else pickMarker = L.marker([lat, lng], {icon}).addTo(pickMap);
}

function useMyLocation() {
  if (!navigator.geolocation) { alert('Geolokasi tidak didukung browser ini'); return; }
  navigator.geolocation.getCurrentPosition(pos => {
    const lat = pos.coords.latitude;
    const lng = pos.coords.longitude;
    setPin(lat, lng);
    pickMap.setView([lat, lng], 17);
  }, () => alert('Gagal mendapatkan lokasi'));
}
</script>
</body>
</html>