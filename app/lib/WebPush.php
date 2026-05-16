<?php
/**
 * Self-contained Web Push helper (không phụ thuộc Composer).
 *
 * Triển khai:
 *  - VAPID Authorization (RFC 8292): JWT ES256 ký bằng VAPID private key.
 *  - Message Encryption "aes128gcm" (RFC 8291): ECDH P-256 + HKDF + AES-128-GCM.
 *
 * Yêu cầu PHP extension: openssl, curl.
 */
class WebPush {
    private string $vapidPublicRaw;   // 65 bytes uncompressed
    private string $vapidPrivateRaw;  // 32 bytes scalar
    private string $subject;

    public function __construct(string $vapidPublicB64u, string $vapidPrivateB64u, string $subject) {
        $pub  = self::b64uDecode($vapidPublicB64u);
        $priv = self::b64uDecode($vapidPrivateB64u);
        if (strlen($pub) !== 65 || $pub[0] !== "\x04") {
            throw new InvalidArgumentException('VAPID public key phải dài 65 bytes uncompressed (bắt đầu 0x04).');
        }
        if (strlen($priv) !== 32) {
            throw new InvalidArgumentException('VAPID private key phải dài 32 bytes.');
        }
        $this->vapidPublicRaw  = $pub;
        $this->vapidPrivateRaw = $priv;
        $this->subject         = $subject;
    }

    /**
     * Gửi 1 push notification. Trả về ['status' => httpCode, 'body' => string].
     * httpCode 201/200 = OK; 404/410 = subscription đã hết hạn (gọi unsubscribe).
     */
    public function send(array $subscription, string $payload, int $ttl = 60): array {
        $endpoint = $subscription['endpoint'] ?? '';
        $p256dh   = self::b64uDecode($subscription['p256dh'] ?? '');
        $auth     = self::b64uDecode($subscription['auth']   ?? '');
        if ($endpoint === '' || strlen($p256dh) !== 65 || strlen($auth) < 12) {
            throw new InvalidArgumentException('Subscription không hợp lệ.');
        }

        // 1) Mã hoá payload theo aes128gcm
        $encrypted = $this->encryptPayload($payload, $p256dh, $auth);

        // 2) JWT VAPID
        $origin = $this->originOf($endpoint);
        $jwt    = $this->buildVapidJwt($origin);
        $vapidPubB64u = self::b64uEncode($this->vapidPublicRaw);

        // 3) HTTP POST
        $headers = [
            'Authorization: vapid t=' . $jwt . ', k=' . $vapidPubB64u,
            'Content-Encoding: aes128gcm',
            'Content-Type: application/octet-stream',
            'TTL: ' . $ttl,
            'Content-Length: ' . strlen($encrypted),
        ];

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $encrypted,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $body   = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err    = curl_error($ch);
        curl_close($ch);

        return ['status' => (int)$status, 'body' => is_string($body) ? $body : '', 'error' => $err];
    }

    // ---------- Encryption (RFC 8291 aes128gcm) ----------
    private function encryptPayload(string $plaintext, string $clientPubRaw, string $authSecret): string {
        // a) Sinh cặp khoá ephemeral P-256 cho phía server
        $ephPkey = openssl_pkey_new(self::ecKeygenArgs());
        if ($ephPkey === false) {
            throw new RuntimeException('Không tạo được khoá ephemeral.');
        }
        $ephDetails = openssl_pkey_get_details($ephPkey);
        $ephPubRaw  = "\x04" . str_pad($ephDetails['ec']['x'], 32, "\0", STR_PAD_LEFT)
                              . str_pad($ephDetails['ec']['y'], 32, "\0", STR_PAD_LEFT);

        // b) ECDH với public key của client (cần PEM)
        $clientPubPem = self::rawP256PublicKeyToPem($clientPubRaw);
        $clientPubKey = openssl_pkey_get_public($clientPubPem);
        if ($clientPubKey === false) {
            throw new RuntimeException('Public key client không hợp lệ.');
        }
        $sharedSecret = openssl_pkey_derive($clientPubKey, $ephPkey, 32);
        if ($sharedSecret === false) {
            throw new RuntimeException('ECDH derive thất bại.');
        }

        // c) PRK_key = HKDF(authSecret, sharedSecret, "WebPush: info\0" || clientPub || ephPub, 32)
        $keyInfo = "WebPush: info\x00" . $clientPubRaw . $ephPubRaw;
        $ikm     = self::hkdf($authSecret, $sharedSecret, $keyInfo, 32);

        // d) Salt 16 bytes, CEK 16 bytes, Nonce 12 bytes — cùng dùng HKDF với ikm
        $salt  = random_bytes(16);
        $cek   = self::hkdf($salt, $ikm, "Content-Encoding: aes128gcm\x00", 16);
        $nonce = self::hkdf($salt, $ikm, "Content-Encoding: nonce\x00",     12);

        // e) Padding: payload || 0x02 (last record delimiter), không thêm pad byte để gọn.
        $padded = $plaintext . "\x02";

        // f) AES-128-GCM
        $tag = '';
        $cipher = openssl_encrypt($padded, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) {
            throw new RuntimeException('AES-128-GCM encrypt thất bại.');
        }

        // g) Header binary aes128gcm:
        //    salt(16) || rs(uint32 BE) || idlen(uint8) || keyid(idlen)   -- với Web Push, keyid = ephPubRaw (65)
        $recordSize = 4096;
        $header = $salt
                . pack('N', $recordSize)
                . chr(strlen($ephPubRaw))
                . $ephPubRaw;

        return $header . $cipher . $tag;
    }

    // ---------- VAPID JWT (ES256) ----------
    private function buildVapidJwt(string $audience): string {
        $header  = ['typ' => 'JWT', 'alg' => 'ES256'];
        $payload = [
            'aud' => $audience,
            'exp' => time() + 12 * 3600, // VAPID quy định <= 24h, chọn 12h cho an toàn
            'sub' => $this->subject,
        ];
        $segments = self::b64uEncode(json_encode($header, JSON_UNESCAPED_SLASHES))
                  . '.' . self::b64uEncode(json_encode($payload, JSON_UNESCAPED_SLASHES));

        // Ký bằng VAPID private key (P-256). openssl_sign trả DER ECDSA, cần convert sang raw r||s.
        $vapidPem = self::rawP256PrivateKeyToPem($this->vapidPrivateRaw, $this->vapidPublicRaw);
        $pkey = openssl_pkey_get_private($vapidPem);
        if ($pkey === false) {
            throw new RuntimeException('Không nạp được VAPID private key.');
        }
        $derSig = '';
        if (!openssl_sign($segments, $derSig, $pkey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('openssl_sign thất bại.');
        }
        $rawSig = self::derEcdsaToRaw($derSig, 32);

        return $segments . '.' . self::b64uEncode($rawSig);
    }

    private function originOf(string $url): string {
        $p = parse_url($url);
        if (!$p || empty($p['scheme']) || empty($p['host'])) {
            throw new InvalidArgumentException('Endpoint URL không hợp lệ.');
        }
        $origin = $p['scheme'] . '://' . $p['host'];
        if (!empty($p['port'])) $origin .= ':' . $p['port'];
        return $origin;
    }

    // ---------- HKDF (RFC 5869), output <= 32 bytes là đủ cho mọi trường hợp ở đây ----------
    private static function hkdf(string $salt, string $ikm, string $info, int $length): string {
        if (function_exists('hash_hkdf')) {
            return hash_hkdf('sha256', $ikm, $length, $info, $salt);
        }
        // Fallback thủ công
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $t = '';
        $okm = '';
        $i = 1;
        while (strlen($okm) < $length) {
            $t = hash_hmac('sha256', $t . $info . chr($i), $prk, true);
            $okm .= $t;
            $i++;
        }
        return substr($okm, 0, $length);
    }

    // ---------- Helpers: chuyển raw EC key ↔ PEM ----------
    private static function rawP256PublicKeyToPem(string $rawPub): string {
        // SubjectPublicKeyInfo cho prime256v1 với public key 65 bytes (uncompressed).
        // Đây là 1 DER cố định + 65 bytes public key đính kèm.
        $der = hex2bin(
            '3059301306072a8648ce3d020106082a8648ce3d03010703420000'
        );
        // Lưu ý: spec chuẩn là "03 42 00" + rawPub. Ta build lại đầy đủ:
        $algo = hex2bin('301306072a8648ce3d020106082a8648ce3d030107'); // AlgId
        $bitString = "\x03" . chr(strlen($rawPub) + 1) . "\x00" . $rawPub; // BIT STRING
        $spki = "\x30" . chr(strlen($algo) + strlen($bitString)) . $algo . $bitString;
        $b64  = base64_encode($spki);
        $pem  = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($b64, 64, "\n") . "-----END PUBLIC KEY-----\n";
        return $pem;
    }

    private static function rawP256PrivateKeyToPem(string $rawPriv, string $rawPub): string {
        // RFC 5915 ECPrivateKey: SEQ { INT 1, OCTET STRING priv, [0] OID curve, [1] BIT STRING pub }
        $oidCurve  = hex2bin('06082a8648ce3d030107');
        $tag0      = "\xa0" . chr(strlen($oidCurve)) . $oidCurve;

        $bitString = "\x03" . chr(strlen($rawPub) + 1) . "\x00" . $rawPub;
        $tag1      = "\xa1" . chr(strlen($bitString)) . $bitString;

        $version   = hex2bin('020101');                                  // INT 1
        $privOct   = "\x04" . chr(strlen($rawPriv)) . $rawPriv;          // OCTET STRING (32)

        $seqBody   = $version . $privOct . $tag0 . $tag1;
        $ecPrivDer = "\x30" . self::asn1Len(strlen($seqBody)) . $seqBody;

        $b64 = base64_encode($ecPrivDer);
        return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split($b64, 64, "\n") . "-----END EC PRIVATE KEY-----\n";
    }

    private static function asn1Len(int $n): string {
        if ($n < 0x80) return chr($n);
        $hex = ltrim(dechex($n), '0');
        if (strlen($hex) % 2) $hex = '0' . $hex;
        $bytes = hex2bin($hex);
        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    /**
     * Chuyển chữ ký ECDSA DER (SEQ { INT r, INT s }) sang raw r||s (mỗi phần $size bytes).
     */
    private static function derEcdsaToRaw(string $der, int $size): string {
        // Parser tối thiểu: kỳ vọng SEQ ở vị trí 0.
        $i = 0;
        if ($der[$i++] !== "\x30") throw new RuntimeException('DER sig: thiếu SEQUENCE.');
        // Bỏ qua độ dài SEQ
        $lenByte = ord($der[$i++]);
        if ($lenByte & 0x80) $i += ($lenByte & 0x7f);

        $readInt = function() use (&$der, &$i, $size) {
            if ($der[$i++] !== "\x02") throw new RuntimeException('DER sig: thiếu INTEGER.');
            $l = ord($der[$i++]);
            $val = substr($der, $i, $l);
            $i  += $l;
            $val = ltrim($val, "\x00"); // bỏ padding sign-bit
            if (strlen($val) > $size) throw new RuntimeException('DER sig: integer quá lớn.');
            return str_pad($val, $size, "\x00", STR_PAD_LEFT);
        };
        $r = $readInt();
        $s = $readInt();
        return $r . $s;
    }

    // Tham số sinh khoá EC P-256, auto-detect openssl.cnf trên Windows/XAMPP
    // (PHP openssl ext yêu cầu config file để sinh key).
    private static function ecKeygenArgs(): array {
        $args = [
            'curve_name'       => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ];
        foreach ([
            getenv('OPENSSL_CONF'),
            __DIR__ . '/../../config/openssl.cnf',
            'C:/xampp/apache/conf/openssl.cnf',
            'D:/Ung dung/Xampp/apache/conf/openssl.cnf',
            'D:/Ung dung/Xampp/php/extras/ssl/openssl.cnf',
        ] as $cnf) {
            if ($cnf && is_file($cnf)) { $args['config'] = $cnf; break; }
        }
        return $args;
    }

    public static function b64uEncode(string $bin): string {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }
    public static function b64uDecode(string $s): string {
        $s = strtr($s, '-_', '+/');
        $pad = strlen($s) % 4;
        if ($pad) $s .= str_repeat('=', 4 - $pad);
        $bin = base64_decode($s, true);
        return $bin === false ? '' : $bin;
    }
}
