<?php
class PushSubscriptionModel {
    private PDO $conn;
    private string $table = 'push_subscriptions';

    public function __construct(PDO $db) {
        $this->conn = $db;
        $this->ensureTable();
    }

    // Auto-migrate cho user clone repo cũ chưa chạy lại database.sql.
    private function ensureTable(): void {
        try {
            $this->conn->query("SELECT 1 FROM {$this->table} LIMIT 1");
        } catch (Exception $e) {
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS {$this->table} (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    endpoint VARCHAR(500) NOT NULL,
                    p256dh VARCHAR(255) NOT NULL,
                    auth VARCHAR(255) NOT NULL,
                    user_agent VARCHAR(255) DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_endpoint (endpoint(255)),
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                )
            ");
        }
    }

    // Idempotent: dùng cùng endpoint thì cập nhật keys/user.
    public function upsert(int $userId, string $endpoint, string $p256dh, string $auth, ?string $ua): bool {
        $sql = "INSERT INTO {$this->table} (user_id, endpoint, p256dh, auth, user_agent)
                VALUES (:uid, :ep, :p, :a, :ua)
                ON DUPLICATE KEY UPDATE user_id = VALUES(user_id),
                                        p256dh  = VALUES(p256dh),
                                        auth    = VALUES(auth),
                                        user_agent = VALUES(user_agent)";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([
            ':uid' => $userId,
            ':ep'  => $endpoint,
            ':p'   => $p256dh,
            ':a'   => $auth,
            ':ua'  => $ua,
        ]);
    }

    public function deleteByEndpoint(string $endpoint): bool {
        $stmt = $this->conn->prepare("DELETE FROM {$this->table} WHERE endpoint = :ep");
        return $stmt->execute([':ep' => $endpoint]);
    }

    public function findByUser(int $userId): array {
        $stmt = $this->conn->prepare("SELECT endpoint, p256dh, auth FROM {$this->table} WHERE user_id = :uid");
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
