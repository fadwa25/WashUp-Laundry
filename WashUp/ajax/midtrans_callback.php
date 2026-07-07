<?php

header('Content-Type: application/json');

require_once '../config/koneksi.php';
require_once '../config/midtrans.php';

/*
|--------------------------------------------------------------------------
| TERIMA NOTIFIKASI DARI MIDTRANS
|--------------------------------------------------------------------------
*/

try {
    $notif = new \Midtrans\Notification();
} catch (Exception $e) {
    http_response_code(400);
    exit("Invalid Notification");
}

/*
|--------------------------------------------------------------------------
| AMBIL DATA
|--------------------------------------------------------------------------
*/

$order_id            = $notif->order_id;
$status_code         = $notif->status_code;
$gross_amount        = $notif->gross_amount;
$signature_key       = $notif->signature_key;
$transaction_status  = $notif->transaction_status;
$transaction_id      = $notif->transaction_id;
$payment_type        = $notif->payment_type ?? null;
$fraud_status        = $notif->fraud_status ?? null;


/*
|--------------------------------------------------------------------------
| VERIFIKASI SIGNATURE
|--------------------------------------------------------------------------
*/

$localSignature = hash(
    'sha512',
    $order_id .
    $status_code .
    $gross_amount .
    \Midtrans\Config::$serverKey
);

if ($signature_key !== $localSignature) {

    http_response_code(403);
    exit("Invalid Signature");

}


/*
|--------------------------------------------------------------------------
| CARI PESANAN
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT
    p.*,
    t.owner_id
FROM washup_pesanan p
LEFT JOIN laundry_toko t
ON t.id=p.toko_id
WHERE p.midtrans_order_id=?
LIMIT 1
");

$stmt->execute([$order_id]);

$pesanan = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$pesanan){

    http_response_code(404);
    exit("Pesanan tidak ditemukan");

}

$pesanan_id = $pesanan['id'];



/*
|--------------------------------------------------------------------------
| TENTUKAN STATUS
|--------------------------------------------------------------------------
*/

$status_bayar   = $pesanan['status_bayar'];
$status_pesanan = $pesanan['status_pesanan'];

if(

    $transaction_status=="capture"
    &&
    $fraud_status=="accept"

){

    $status_bayar="LUNAS";

}

elseif($transaction_status=="settlement"){

    $status_bayar="LUNAS";

}

elseif($transaction_status=="pending"){

    $status_bayar="PENDING";

}

elseif(

    in_array(
        $transaction_status,
        ["deny","cancel","expire","failure"]
    )

){

    $status_bayar="GAGAL";

}


/*
|--------------------------------------------------------------------------
| UPDATE PESANAN
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("

UPDATE washup_pesanan

SET

status_bayar=?,

midtrans_transaction_id=?,

midtrans_status=?,

updated_at=NOW()

WHERE id=?

");

$stmt->execute([

$status_bayar,

$transaction_id,

$transaction_status,

$pesanan_id

]);


/*
|--------------------------------------------------------------------------
| SIMPAN LOG STATUS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("

INSERT INTO washup_status_log

(

pesanan_id,

status,

keterangan,

changed_by

)

VALUES

(

?,

?,

?,

0

)

");

$stmt->execute([

$pesanan_id,

$status_pesanan,

'Midtrans : '.$transaction_status,

]);


/*
|--------------------------------------------------------------------------
| NOTIFIKASI CUSTOMER
|--------------------------------------------------------------------------
*/

if($status_bayar=="LUNAS"){

$stmt = $pdo->prepare("

INSERT INTO washup_notifikasi

(

user_id,

tipe,

judul,

isi,

ref_id

)

VALUES

(

?,

'PEMBAYARAN',

'Pembayaran Berhasil',

'Pembayaran pesanan Anda berhasil diterima.',

?

)

");

$stmt->execute([

$pesanan['customer_id'],

$pesanan_id

]);

}


/*
|--------------------------------------------------------------------------
| NOTIFIKASI LAUNDRY
|--------------------------------------------------------------------------
*/

if(

$status_bayar=="LUNAS"

&&

!empty($pesanan['owner_id'])

){

$stmt=$pdo->prepare("

INSERT INTO washup_notifikasi

(

user_id,

tipe,

judul,

isi,

ref_id

)

VALUES

(

?,

'PEMBAYARAN',

'Pesanan Sudah Dibayar',

'Customer telah menyelesaikan pembayaran.',

?

)

");

$stmt->execute([

$pesanan['owner_id'],

$pesanan_id

]);

}


/*
|--------------------------------------------------------------------------
| RESPONSE KE MIDTRANS
|--------------------------------------------------------------------------
*/

http_response_code(200);

echo json_encode([

"ok"=>true

]);