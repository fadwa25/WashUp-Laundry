<?php
/**
 * config/midtrans_config.php
 *
 * JANGAN taruh Server Key di file .php yang di-load browser (mis. checkout.php).
 * Server Key cuma boleh dipakai di sisi server (file di folder ajax/).
 *
 * Ambil Server Key & Client Key di:
 * https://dashboard.midtrans.com/settings/config_info (mode Sandbox dulu untuk testing)
 */

define('MIDTRANS_IS_PRODUCTION', false); // ganti true kalau sudah go-live

define('MIDTRANS_SERVER_KEY', 'Mid-server-xxxxx');
define('MIDTRANS_CLIENT_KEY', 'Mid-client-xxxxx'); // sudah kelihatan di checkout.php, dipakai juga untuk cek status

define('MIDTRANS_SNAP_URL', MIDTRANS_IS_PRODUCTION
    ? 'https://app.midtrans.com/snap/v1/transactions'
    : 'https://app.sandbox.midtrans.com/snap/v1/transactions');

define('MIDTRANS_STATUS_URL', MIDTRANS_IS_PRODUCTION
    ? 'https://api.midtrans.com/v2'
    : 'https://api.sandbox.midtrans.com/v2');
