<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'ADMIN') {
    header("Location: ../index.php"); exit;
}

$nama     = trim($_POST['nama'] ?? '');
$email    = trim($_POST['email'] ?? '');
$no_hp    = trim($_POST['no_hp'] ?? '');
$password = $_POST['password'] ?? '';

if (!$nama || !$email || !$no_hp || strlen($password) < 6) {
    $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Semua field wajib diisi dan password minimal 6 karakter.'];
    header("Location: kurir.php"); exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Format email tidak valid.'];
    header("Location: kurir.php"); exit;
}

try {
    $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $check->execute([$email]);
    if ($check->fetch()) {
        $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Email sudah terdaftar.'];
        header("Location: kurir.php"); exit;
    }

    $pdo->beginTransaction();

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ins = $pdo->prepare("INSERT INTO users (nama, email, no_hp, password, role, created_at) VALUES (?, ?, ?, ?, 'KURIR', NOW())");
    $ins->execute([$nama, $email, $no_hp, $hash]);
    $new_id = $pdo->lastInsertId();

    $ins2 = $pdo->prepare("INSERT INTO washup_kurir (user_id, aktif) VALUES (?, 1)");
    $ins2->execute([$new_id]);

    $pdo->commit();

    $_SESSION['flash'] = ['type' => 'ok', 'msg' => "Kurir $nama berhasil ditambahkan."];
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['flash'] = ['type' => 'err', 'msg' => 'Gagal menambahkan kurir: ' . $e->getMessage()];
}

header("Location: kurir.php");
exit;