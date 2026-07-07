<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'ADMIN') {
    header("Location: ../index.php"); exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: kurir.php"); exit;
}

$action = $_POST['action'] ?? '';

function back($msg, $type = 'ok') {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
    header("Location: kurir.php");
    exit;
}

switch ($action) {

    /* ── TAMBAH KURIR BARU ── */
    case 'add': {
        $nama     = trim($_POST['nama'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $telepon  = trim($_POST['telepon'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($nama === '' || $email === '' || strlen($password) < 6) {
            back('Nama, email, dan password (min. 6 karakter) wajib diisi.', 'err');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            back('Format email tidak valid.', 'err');
        }

        try {
            $pdo->beginTransaction();

            $cek = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $cek->execute([$email]);
            if ($cek->fetch()) {
                $pdo->rollBack();
                back('Email sudah terdaftar, gunakan email lain.', 'err');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins  = $pdo->prepare("INSERT INTO users (nama, email, password, telepon, role, created_at) VALUES (?, ?, ?, ?, 'KURIR', NOW())");
            $ins->execute([$nama, $email, $hash, $telepon ?: null]);
            $new_id = (int)$pdo->lastInsertId();

            $insk = $pdo->prepare("INSERT INTO washup_kurir (user_id, aktif) VALUES (?, 1)");
            $insk->execute([$new_id]);

            $pdo->commit();
            back("Kurir \"$nama\" berhasil ditambahkan.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            back('Gagal menambahkan kurir, coba lagi.', 'err');
        }
        break;
    }

    /* ── EDIT DATA KURIR ── */
    case 'edit': {
        $id       = (int)($_POST['id'] ?? 0);
        $nama     = trim($_POST['nama'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $telepon  = trim($_POST['telepon'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($id <= 0 || $nama === '' || $email === '') {
            back('Data tidak lengkap.', 'err');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            back('Format email tidak valid.', 'err');
        }
        if ($password !== '' && strlen($password) < 6) {
            back('Password baru minimal 6 karakter.', 'err');
        }

        try {
            $cek = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'KURIR'");
            $cek->execute([$id]);
            if (!$cek->fetch()) {
                back('Kurir tidak ditemukan.', 'err');
            }

            $dupe = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $dupe->execute([$email, $id]);
            if ($dupe->fetch()) {
                back('Email sudah dipakai akun lain.', 'err');
            }

            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $upd = $pdo->prepare("UPDATE users SET nama=?, email=?, telepon=?, password=? WHERE id=?");
                $upd->execute([$nama, $email, $telepon ?: null, $hash, $id]);
            } else {
                $upd = $pdo->prepare("UPDATE users SET nama=?, email=?, telepon=? WHERE id=?");
                $upd->execute([$nama, $email, $telepon ?: null, $id]);
            }

            back("Data kurir \"$nama\" berhasil diperbarui.");
        } catch (Throwable $e) {
            back('Gagal menyimpan perubahan, coba lagi.', 'err');
        }
        break;
    }

    /* ── TOGGLE AKTIF / NONAKTIF ── */
    case 'toggle': {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) back('Data tidak valid.', 'err');

        try {
            $stmt = $pdo->prepare("SELECT u.nama, kp.aktif FROM users u JOIN washup_kurir kp ON kp.user_id = u.id WHERE u.id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) back('Kurir tidak ditemukan.', 'err');

            $baru = $row['aktif'] ? 0 : 1;
            $upd  = $pdo->prepare("UPDATE washup_kurir SET aktif = ? WHERE user_id = ?");
            $upd->execute([$baru, $id]);

            back("Kurir \"{$row['nama']}\" sekarang " . ($baru ? 'aktif' : 'nonaktif') . ".");
        } catch (Throwable $e) {
            back('Gagal mengubah status, coba lagi.', 'err');
        }
        break;
    }

    /* ── HAPUS KURIR (hanya jika tidak ada order aktif) ── */
    case 'delete': {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) back('Data tidak valid.', 'err');

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT nama FROM users WHERE id = ? AND role = 'KURIR'");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $pdo->rollBack();
                back('Kurir tidak ditemukan.', 'err');
            }

            $cekAktif = $pdo->prepare("SELECT COUNT(*) FROM washup_pesanan WHERE kurir_id = ? AND status_pesanan NOT IN ('SELESAI','DIBATALKAN')");
            $cekAktif->execute([$id]);
            if ((int)$cekAktif->fetchColumn() > 0) {
                $pdo->rollBack();
                back("Kurir \"{$row['nama']}\" masih punya order aktif, tidak bisa dihapus.", 'err');
            }

            $pdo->prepare("DELETE FROM washup_kurir WHERE user_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);

            $pdo->commit();
            back("Kurir \"{$row['nama']}\" berhasil dihapus.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            back('Gagal menghapus kurir, coba lagi.', 'err');
        }
        break;
    }

    default:
        back('Aksi tidak dikenali.', 'err');
}