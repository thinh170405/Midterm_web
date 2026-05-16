<?php
// VAPID keys cho Web Push (RFC 8292).
// Sinh cặp khoá bằng: `php scripts/generate_vapid.php`
// rồi dán kết quả vào dưới đây. KHÔNG commit khoá private lên repo public.
//
// publicKey  : base64url(uncompressed P-256 public key, 65 bytes — bắt đầu 0x04)
// privateKey : base64url(P-256 private scalar, 32 bytes)
// subject    : mailto:<email> hoặc URL trang web (push service yêu cầu định danh).
return [
    'publicKey'  => getenv('VAPID_PUBLIC_KEY')  ?: '',
    'privateKey' => getenv('VAPID_PRIVATE_KEY') ?: '',
    'subject'    => getenv('VAPID_SUBJECT')     ?: 'mailto:admin@example.com',
];
