<?php
$host = 'sql302.infinityfree.com';
$db   = 'if0_42008812_washup_laundry';
$user = 'if0_42008812';
$password = 'fadwafesu25';
try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;port=3306;charset=utf8mb4", $user, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
} catch(PDOException $e) {
    die("Koneksi gagal: " . $e->getMessage());
}
?>