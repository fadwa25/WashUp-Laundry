<?php
session_start();
include '../config/koneksi.php';

$toko_id = $_SESSION['toko_id'];

$kategori = $pdo->query("
    SELECT *
    FROM laundry_kategori
    WHERE toko_id = $toko_id
")->fetchAll();

$penanganan = $pdo->query("
    SELECT *
    FROM laundry_penanganan
    WHERE toko_id = $toko_id
")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $stmt = $pdo->prepare("
        INSERT INTO laundry_layanan
        (
            toko_id,
            kategori_id,
            nama,
            deskripsi,
            harga,
            satuan,
            perlu_penanganan
        )
        VALUES (?,?,?,?,?,?,?)
    ");

    $stmt->execute([
        $toko_id,
        $_POST['kategori_id'],
        $_POST['nama'],
        $_POST['deskripsi'],
        $_POST['harga'],
        $_POST['satuan'],
        $_POST['perlu_penanganan']
    ]);

    $layanan_id = $pdo->lastInsertId();

    if (!empty($_POST['penanganan'])) {

        foreach ($_POST['penanganan'] as $pid) {

            $s = $pdo->prepare("
                INSERT INTO layanan_penanganan
                (layanan_id,penanganan_id)
                VALUES (?,?)
            ");

            $s->execute([$layanan_id,$pid]);
        }
    }
}
?>

<form method="POST">

    <input type="text" name="nama" placeholder="Nama layanan">

    <textarea name="deskripsi"></textarea>

    <input type="number" name="harga">

    <select name="satuan">
        <option value="pcs">pcs</option>
        <option value="kg">kg</option>
        <option value="set">set</option>
    </select>

    <select name="kategori_id">
        <?php foreach($kategori as $k): ?>
            <option value="<?= $k['id'] ?>">
                <?= $k['nama'] ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label>
        <input type="checkbox" name="perlu_penanganan" value="1">
        Perlu penanganan
    </label>

    <h3>Pilih Penanganan</h3>

    <?php foreach($penanganan as $p): ?>

        <label>
            <input
                type="checkbox"
                name="penanganan[]"
                value="<?= $p['id'] ?>"
            >

            <?= $p['nama'] ?>
        </label>

    <?php endforeach; ?>

    <button type="submit">
        Simpan
    </button>
</form>