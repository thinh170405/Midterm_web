<?php
// Sinh cặp khoá VAPID (P-256 / prime256v1) cho Web Push.
// Cách dùng:  php scripts/generate_vapid.php
//
// Dán publicKey + privateKey vào config/vapid.php (hoặc đặt làm biến môi trường
// VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY trước khi chạy server).

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Chỉ chạy qua CLI để tránh lộ private key.\n");
}

if (!extension_loaded('openssl')) {
    fwrite(STDERR, "Thiếu extension openssl.\n"); exit(1);
}

// XAMPP/Windows đôi khi không tìm được openssl.cnf — auto detect.
$opensslArgs = [
    'curve_name'       => 'prime256v1',
    'private_key_type' => OPENSSL_KEYTYPE_EC,
];
foreach ([
    getenv('OPENSSL_CONF'),
    __DIR__ . '/../config/openssl.cnf',
    'C:/xampp/apache/conf/openssl.cnf',
    'D:/Ung dung/Xampp/apache/conf/openssl.cnf',
    'D:/Ung dung/Xampp/php/extras/ssl/openssl.cnf',
] as $cnf) {
    if ($cnf && is_file($cnf)) { $opensslArgs['config'] = $cnf; break; }
}
$pkey = openssl_pkey_new($opensslArgs);
if ($pkey === false) {
    fwrite(STDERR, "openssl_pkey_new thất bại: " . openssl_error_string() . "\n");
    exit(1);
}

$details = openssl_pkey_get_details($pkey);
$ec      = $details['ec'];

// Public key dạng uncompressed: 0x04 || X (32) || Y (32) = 65 bytes
$publicRaw  = "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)
                    . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
$privateRaw = str_pad($ec['d'], 32, "\0", STR_PAD_LEFT);

function b64u(string $bin): string {
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

echo "VAPID_PUBLIC_KEY=" . b64u($publicRaw) . "\n";
echo "VAPID_PRIVATE_KEY=" . b64u($privateRaw) . "\n";
echo "VAPID_SUBJECT=mailto:admin@example.com\n";
echo "\n# Copy 3 dòng trên vào biến môi trường (hoặc dán trực tiếp vào config/vapid.php).\n";
