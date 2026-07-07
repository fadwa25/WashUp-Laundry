<?php 
include 'config/koneksi.php'; 

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $nama     = trim($_POST['nama']);
    $email    = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm  = $_POST['confirm_password'];
    $role     = $_POST['role'] ?? '';

    // Validasi role — hanya boleh CUSTOMER atau LAUNDRY
    $allowed_roles = ['CUSTOMER', 'LAUNDRY'];
    if (!in_array($role, $allowed_roles)) {
        $error = "Pilih role terlebih dahulu!";
    } elseif (empty($nama)) {
        $error = "Nama wajib diisi!";
    } elseif (strlen($password) < 6) {
        $error = "Password minimal 6 karakter!";
    } elseif ($password !== $confirm) {
        $error = "Password tidak cocok!";
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);

        if ($stmt->rowCount() > 0) {
            $error = "Email sudah terdaftar!";
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("
                INSERT INTO users (nama, email, password, role)
                VALUES (?, ?, ?, ?)
            ");

            if ($stmt->execute([$nama, $email, $hashed, $role])) {
                header("Location: index.php?success=1");
                exit;
            } else {
                $error = "Gagal mendaftar, coba lagi!";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Daftar – WashUp Laundry</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: 'Plus Jakarta Sans', sans-serif;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #d6eaf8;
      position: relative;
      overflow-y: auto;
      padding: 24px 0;
    }

    .water-bg {
      position: fixed;
      inset: 0;
      z-index: 0;
      background: linear-gradient(180deg, #b8dff5 0%, #cceeff 40%, #a8d8f0 100%);
    }

    .wave-wrap {
      position: fixed;
      bottom: 0; left: 0; right: 0;
      z-index: 0;
      height: 220px;
      overflow: hidden;
    }
    .wave {
      position: absolute;
      bottom: 0;
      width: 200%;
      height: 100%;
    }
    .wave svg { width: 100%; height: 100%; }
    .wave1 { animation: waveMove 7s linear infinite; opacity: 0.55; }
    .wave2 { animation: waveMove 10s linear infinite reverse; opacity: 0.4; bottom: -10px; }
    .wave3 { animation: waveMove 14s linear infinite; opacity: 0.3; bottom: -20px; }

    @keyframes waveMove {
      0%   { transform: translateX(0); }
      100% { transform: translateX(-50%); }
    }

    .bub {
      position: fixed;
      border-radius: 50%;
      border: 1.5px solid rgba(255,255,255,.35);
      background: radial-gradient(circle at 35% 30%,
        rgba(255,255,255,.55), rgba(255,255,255,.08));
      animation: rise linear infinite;
      pointer-events: none;
      z-index: 1;
    }
    @keyframes rise {
      0%   { transform: translateY(0);    opacity: 0; }
      8%   { opacity: 1; }
      92%  { opacity: .45; }
      100% { transform: translateY(-100vh); opacity: 0; }
    }

    .register-wrap {
      position: relative;
      z-index: 10;
      width: 100%;
      max-width: 440px;
      padding: 16px;
    }

    .register-card {
      background: rgba(255,255,255,.82);
      backdrop-filter: blur(14px);
      -webkit-backdrop-filter: blur(14px);
      border-radius: 24px;
      border: 1px solid rgba(255,255,255,.6);
      padding: 36px 32px 32px;
      box-shadow: 0 8px 40px rgba(26,107,191,.12);
    }

    .brand {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      margin-bottom: 24px;
    }
    .brand-text {
      font-size: 22px;
      font-weight: 800;
      color: #1e293b;
      letter-spacing: -.5px;
    }
    .brand-text span { color: #1a6bbf; }

    .reg-title {
      font-size: 20px;
      font-weight: 800;
      color: #1e293b;
      text-align: center;
      margin-bottom: 4px;
    }
    .reg-sub {
      font-size: 13px;
      color: #64748b;
      text-align: center;
      margin-bottom: 24px;
    }

    .form-label {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: 13px;
      font-weight: 700;
      color: #334155;
      margin-bottom: 6px;
    }

    .input-group-text {
      font-family: 'Plus Jakarta Sans', sans-serif;
      background: #f1f5f9;
      border: 1.5px solid #e2e8f0;
      border-right: none;
      color: #94a3b8;
    }
    .form-control {
      font-family: 'Plus Jakarta Sans', sans-serif;
      border: 1.5px solid #e2e8f0;
      border-left: none;
      font-size: 13.5px;
      color: #1e293b;
      background: #f8fafc;
      transition: border-color .2s, background .2s;
    }
    .form-control:focus {
      border-color: #1a6bbf;
      background: #fff;
      box-shadow: none;
    }
    .input-group:focus-within .input-group-text {
      border-color: #1a6bbf;
    }

    .role-title {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: 11px;
      font-weight: 800;
      color: #94a3b8;
      letter-spacing: .07em;
      text-transform: uppercase;
      margin-bottom: 10px;
    }

    /* Radio role cards */
    .role-card {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 8px;
      padding: 14px 10px;
      border: 1.5px solid #e2e8f0;
      border-radius: 14px;
      background: #f8fafc;
      cursor: pointer;
      transition: border-color .2s, background .2s;
      width: 100%;
      user-select: none;
    }
    .role-card input[type="radio"] {
      display: none;
    }
    .role-card span {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: 12px;
      font-weight: 800;
      color: #64748b;
      transition: color .2s;
    }
    /* Terpilih */
    .role-card.selected {
      border-color: #1a6bbf;
      background: rgba(26,107,191,.06);
    }
    .role-card.selected span {
      color: #1a6bbf;
    }

    .btn-daftar {
      background: #1a6bbf;
      border: none;
      border-radius: 12px;
      color: white;
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: 14px;
      font-weight: 800;
      padding: 13px;
      width: 100%;
      cursor: pointer;
      transition: background .2s, transform .1s;
      letter-spacing: .3px;
    }
    .btn-daftar:hover { background: #155299; transform: translateY(-1px); }
    .btn-daftar:active { transform: scale(.98); }

    .divider {
      display: flex;
      align-items: center;
      gap: 12px;
      margin: 18px 0;
    }
    .divider::before, .divider::after {
      content: '';
      flex: 1;
      height: 1px;
      background: #e2e8f0;
    }
    .divider span {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: 12px;
      color: #94a3b8;
      font-weight: 600;
      white-space: nowrap;
    }

    .btn-login-link {
      display: block;
      width: 100%;
      border: 1.5px solid #cbd5e1;
      border-radius: 12px;
      background: transparent;
      color: #475569;
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: 13.5px;
      font-weight: 700;
      padding: 12px;
      text-align: center;
      text-decoration: none;
      transition: all .2s;
    }
    .btn-login-link:hover {
      border-color: #1a6bbf;
      color: #1a6bbf;
      background: rgba(26,107,191,.05);
    }

    .alert {
      font-family: 'Plus Jakarta Sans', sans-serif;
      border-radius: 10px;
      font-size: 13px;
      padding: 10px 14px;
      margin-bottom: 16px;
    }

    @media (max-width: 480px) {
      .register-card { padding: 28px 20px 24px; border-radius: 20px; }
    }
  </style>
</head>
<body>

<div class="water-bg"></div>

<div class="wave-wrap">
  <div class="wave wave1">
    <svg viewBox="0 0 1440 220" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
      <path d="M0,80 C180,160 360,0 540,80 C720,160 900,0 1080,80 C1260,160 1440,40 1440,80 L1440,220 L0,220 Z" fill="#4a9de0" opacity="0.4"/>
    </svg>
  </div>
  <div class="wave wave2">
    <svg viewBox="0 0 1440 220" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
      <path d="M0,100 C200,40 400,160 600,100 C800,40 1000,160 1200,100 C1320,60 1380,120 1440,100 L1440,220 L0,220 Z" fill="#1a6bbf" opacity="0.35"/>
    </svg>
  </div>
  <div class="wave wave3">
    <svg viewBox="0 0 1440 220" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
      <path d="M0,120 C240,60 480,180 720,120 C960,60 1200,180 1440,120 L1440,220 L0,220 Z" fill="#1e7ec8" opacity="0.3"/>
    </svg>
  </div>
</div>

<div class="register-wrap">
  <div class="register-card">

    <div class="brand">
      <svg width="34" height="34" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg">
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
      <span class="brand-text">Wash<span>Up</span></span>
    </div>

    <div class="reg-title">Buat Akun</div>
    <div class="reg-sub">Isi data di bawah untuk mulai menggunakan WashUp</div>

    <?php if ($error): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" id="formDaftar">

      <div class="mb-3">
        <label class="form-label">Nama Lengkap</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-person"></i></span>
          <input type="text" name="nama" class="form-control" placeholder="Nama Anda"
                 value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>" required>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label">Email</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-envelope"></i></span>
          <input type="email" name="email" class="form-control" placeholder="contoh@email.com"
                 value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label">Password</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-lock"></i></span>
          <input type="password" name="password" class="form-control" placeholder="minimal 6 karakter" required>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label">Konfirmasi Password</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
          <input type="password" name="confirm_password" class="form-control" placeholder="ketik ulang password" required>
        </div>
      </div>

      <!-- ROLE -->
      <div class="role-title mb-2">MASUK SEBAGAI :</div>

      <?php $selectedRole = $_POST['role'] ?? 'CUSTOMER'; ?>

      <div class="row g-3 mb-1">
        <div class="col-6">
          <label class="role-card <?= $selectedRole === 'CUSTOMER' ? 'selected' : '' ?>"
                 id="card-CUSTOMER" onclick="selectRole('CUSTOMER')">
            <input type="radio" name="role" value="CUSTOMER"
                   <?= $selectedRole === 'CUSTOMER' ? 'checked' : '' ?>>
            <img src="assets/image/IconCustomer.png" width="32" onerror="this.style.display='none'">
            <span>CUSTOMER</span>
          </label>
        </div>
        <div class="col-6">
          <label class="role-card <?= $selectedRole === 'LAUNDRY' ? 'selected' : '' ?>"
                 id="card-LAUNDRY" onclick="selectRole('LAUNDRY')">
            <input type="radio" name="role" value="LAUNDRY"
                   <?= $selectedRole === 'LAUNDRY' ? 'checked' : '' ?>>
            <img src="assets/image/IconOwner.png" width="32" onerror="this.style.display='none'">
            <span>LAUNDRY</span>
          </label>
        </div>
      </div>
      <div id="roleError" style="color:#dc2626;font-size:12px;font-weight:700;margin-bottom:10px;display:none">
        Pilih role terlebih dahulu!
      </div>

      <button type="submit" class="btn-daftar mt-3">DAFTAR</button>

    </form>

    <div class="divider"><span>Sudah punya akun?</span></div>

    <a href="index.php" class="btn-login-link">LOGIN</a>

  </div>
</div>

<script>
// Pilih role dan update tampilan card
function selectRole(role) {
  // Uncheck semua dulu
  document.querySelectorAll('.role-card').forEach(c => c.classList.remove('selected'));
  document.querySelectorAll('input[name="role"]').forEach(r => r.checked = false);

  // Check yang dipilih
  var card = document.getElementById('card-' + role);
  var radio = card.querySelector('input[type="radio"]');
  card.classList.add('selected');
  radio.checked = true;

  document.getElementById('roleError').style.display = 'none';
}

// Validasi sebelum submit — pastikan role terpilih
document.getElementById('formDaftar').addEventListener('submit', function(e) {
  var roleChecked = document.querySelector('input[name="role"]:checked');
  if (!roleChecked || !roleChecked.value) {
    e.preventDefault();
    document.getElementById('roleError').style.display = 'block';
  }
});

// Bubble animation
(function () {
  var sizes = [6, 9, 12, 16, 20, 8, 11, 15];
  var durs  = [7, 9, 11, 13, 10, 8, 12];

  function mkBub() {
    var b = document.createElement('div');
    b.className = 'bub';
    var sz  = sizes[Math.floor(Math.random() * sizes.length)];
    var dur = durs[Math.floor(Math.random() * durs.length)];
    b.style.cssText =
      'width:'  + sz + 'px;' +
      'height:' + sz + 'px;' +
      'left:'   + (Math.random() * 98) + '%;' +
      'bottom:-' + (sz + 4) + 'px;' +
      'animation-duration:' + dur + 's;' +
      'animation-delay:'    + (Math.random() * 5).toFixed(1) + 's;';
    document.body.appendChild(b);
    setTimeout(function () { b.remove(); }, (dur + 5.5) * 1000);
  }

  for (var i = 0; i < 20; i++) setTimeout(mkBub, i * 200);
  setInterval(mkBub, 700);
})();
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>