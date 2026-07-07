<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();
include 'config/koneksi.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email    = trim($_POST['email']);
    $password = $_POST['password'];

    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['nama']    = $user['nama'];
        $_SESSION['email']   = $user['email'];
        $_SESSION['role']    = $user['role'];

        if ($user['role'] === 'CUSTOMER') {
            header("Location: customer/home.php");
        } elseif ($user['role'] === 'LAUNDRY') {
            header("Location: owner/dashboard.php");
        } elseif ($user['role'] === 'KURIR') {
            header("Location: kurir/dashboard.php");
        } elseif ($user['role'] === 'ADMIN') {
            header("Location: admin_sistem/dashboard.php");
        } else {
            header("Location: index.php");
        }
        exit;
    } else {
        $error = "Email atau password salah!";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login – WashUp Laundry</title>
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
      overflow: hidden;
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
      border: 2.5px solid rgba(255,255,255,.35);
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

    .login-wrap {
      position: relative;
      z-index: 10;
      width: 100%;
      max-width: 420px;
      padding: 16px;
    }

    .login-card {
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

    .login-title {
      font-size: 20px;
      font-weight: 800;
      color: #1e293b;
      text-align: center;
      margin-bottom: 4px;
    }
    .login-sub {
      font-size: 13px;
      color: #64748b;
      text-align: center;
      margin-bottom: 24px;
    }

    .form-label {
      font-size: 13px;
      font-weight: 700;
      color: #334155;
      margin-bottom: 6px;
    }

    .input-group-text {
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

    .forgot { font-size: 12px; color: #1a6bbf; text-decoration: none; font-weight: 600; }
    .forgot:hover { text-decoration: underline; }

    .btn-login {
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
    .btn-login:hover { background: #155299; transform: translateY(-1px); }
    .btn-login:active { transform: scale(.98); }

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
    .divider span { font-size: 12px; color: #94a3b8; font-weight: 600; white-space: nowrap; }

    .btn-register {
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
    .btn-register:hover {
      border-color: #1a6bbf;
      color: #1a6bbf;
      background: rgba(26,107,191,.05);
    }

    .alert {
      border-radius: 10px;
      font-size: 13px;
      padding: 10px 14px;
      margin-bottom: 16px;
    }

    @media (max-width: 480px) {
      .login-card { padding: 28px 20px 24px; border-radius: 20px; }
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

<div class="login-wrap">
  <div class="login-card">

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

    <div class="login-title">Selamat Datang!</div>
    <div class="login-sub">Login untuk melanjutkan ke WashUp</div>

    <?php if ($error): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if (isset($_GET['success'])): ?>
      <div class="alert alert-success">Pendaftaran berhasil! Silahkan login.</div>
    <?php endif; ?>

    <form method="POST">
      <div class="mb-3">
        <label class="form-label">Email</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-envelope"></i></span>
          <input type="email" name="email" class="form-control" placeholder="contoh@email.com" required>
        </div>
      </div>

      <div class="mb-2">
        <label class="form-label">Password</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-lock"></i></span>
          <input type="password" name="password" class="form-control" placeholder="masukan password" required>
        </div>
      </div>

      <div class="text-end mb-4">
        <a href="#" class="forgot">Lupa Password?</a>
      </div>

      <button type="submit" class="btn-login">LOGIN</button>
    </form>

    <div class="divider"><span>Belum punya akun?</span></div>

    <a href="daftar.php" class="btn-register">DAFTAR</a>

  </div>
</div>

<script>
(function () {
  var sizes = [6, 9, 12, 16, 20, 8, 11, 15];
  var durs  = [7, 9, 11, 13, 10, 8, 12];

  function mkBub() {
    var b  = document.createElement('div');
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