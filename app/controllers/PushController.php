<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../models/PushSubscriptionModel.php';
require_once __DIR__ . '/../lib/WebPush.php';

class PushController {
    private PDO $db;
    private PushSubscriptionModel $repo;
    private array $vapid;

    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
        $this->repo  = new PushSubscriptionModel($this->db);
        $this->vapid = require __DIR__ . '/../../config/vapid.php';
    }

    private function getUserId(): int {
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['message' => 'Unauthorized']);
            exit;
        }
        return (int)$_SESSION['user_id'];
    }

    // GET /api/push/public-key → trả VAPID public key cho client subscribe.
    public function getPublicKey(): void {
        $pub = $this->vapid['publicKey'] ?? '';
        if ($pub === '') {
            http_response_code(503);
            echo json_encode(['message' => 'VAPID chưa được cấu hình. Chạy `php scripts/generate_vapid.php`.']);
            return;
        }
        echo json_encode(['publicKey' => $pub]);
    }

    // POST /api/push/subscribe   body: { endpoint, keys: { p256dh, auth } }
    public function subscribe(): void {
        $userId = $this->getUserId();
        $body   = json_decode(file_get_contents('php://input'), true) ?: [];

        $endpoint = $body['endpoint']        ?? '';
        $p256dh   = $body['keys']['p256dh']  ?? '';
        $auth     = $body['keys']['auth']    ?? '';
        if (!$endpoint || !$p256dh || !$auth) {
            http_response_code(400);
            echo json_encode(['message' => 'Subscription thiếu trường bắt buộc.']);
            return;
        }

        $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
        $this->repo->upsert($userId, $endpoint, $p256dh, $auth, $ua);
        http_response_code(201);
        echo json_encode(['message' => 'Subscription đã lưu.']);
    }

    // POST /api/push/unsubscribe  body: { endpoint }
    public function unsubscribe(): void {
        $this->getUserId();
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $endpoint = $body['endpoint'] ?? '';
        if (!$endpoint) {
            http_response_code(400);
            echo json_encode(['message' => 'Thiếu endpoint.']);
            return;
        }
        $this->repo->deleteByEndpoint($endpoint);
        echo json_encode(['message' => 'Đã huỷ đăng ký.']);
    }

    // POST /api/push/test  body: { title?, body?, url? }
    // Gửi push thực sự từ server tới mọi subscription của user hiện tại.
    public function sendTest(): void {
        $userId = $this->getUserId();
        $body = json_decode(file_get_contents('php://input'), true) ?: [];

        if (empty($this->vapid['publicKey']) || empty($this->vapid['privateKey'])) {
            http_response_code(503);
            echo json_encode(['message' => 'VAPID chưa cấu hình ở server.']);
            return;
        }

        $payload = json_encode([
            'title' => $body['title'] ?? 'PWA Task Manager',
            'body'  => $body['body']  ?? 'Thông báo thử nghiệm từ server (VAPID).',
            'url'   => $body['url']   ?? '/',
            'tag'   => 'server-push',
        ], JSON_UNESCAPED_UNICODE);

        try {
            $webPush = new WebPush(
                $this->vapid['publicKey'],
                $this->vapid['privateKey'],
                $this->vapid['subject']
            );
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['message' => 'Lỗi khởi tạo WebPush: ' . $e->getMessage()]);
            return;
        }

        $subs = $this->repo->findByUser($userId);
        if (!$subs) {
            echo json_encode(['message' => 'Chưa có thiết bị nào đăng ký push.', 'sent' => 0]);
            return;
        }

        $ok = 0; $fail = 0; $details = [];
        foreach ($subs as $s) {
            try {
                $res = $webPush->send($s, $payload, 60);
            } catch (Throwable $e) {
                $fail++;
                $details[] = ['endpoint' => $s['endpoint'], 'error' => $e->getMessage()];
                continue;
            }
            $status = $res['status'];
            if ($status >= 200 && $status < 300) {
                $ok++;
            } else {
                $fail++;
                // 404 / 410 = subscription chết → dọn dẹp
                if ($status === 404 || $status === 410) {
                    $this->repo->deleteByEndpoint($s['endpoint']);
                }
                $details[] = ['endpoint' => $s['endpoint'], 'status' => $status, 'body' => $res['body']];
            }
        }

        echo json_encode([
            'message' => "Gửi xong: $ok thành công, $fail thất bại.",
            'sent'    => $ok,
            'failed'  => $fail,
            'details' => $details,
        ], JSON_UNESCAPED_UNICODE);
    }
}
