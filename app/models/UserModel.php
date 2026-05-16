<?php
class UserModel {
    private $conn;
    private $table_name = "users";

    public function __construct($db) {
        $this->conn = $db;
        $this->initTable();
    }

    // Tự động khởi tạo bảng users và tài khoản mặc định nếu chưa có
    private function initTable() {
        $query = "CREATE TABLE IF NOT EXISTS " . $this->table_name . " (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            name VARCHAR(100) DEFAULT 'Josh Mike',
            avatar VARCHAR(255) DEFAULT '/public/favicon_io/android-chrome-192x192.png',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";
        $this->conn->exec($query);

        // Migrate avatar URL cũ (Unsplash, đã hỏng) sang ảnh local cho mọi user hiện có
        try {
            $this->conn->exec("UPDATE " . $this->table_name . "
                               SET avatar = '/public/favicon_io/android-chrome-192x192.png'
                               WHERE avatar LIKE '%unsplash.com%' OR avatar IS NULL OR avatar = ''");
        } catch (Exception $e) { /* bỏ qua nếu DB chưa sẵn sàng */ }

        // Kiểm tra xem đã có tài khoản nào chưa
        $checkStmt = $this->conn->query("SELECT COUNT(*) FROM " . $this->table_name);
        if ($checkStmt->fetchColumn() == 0) {
            // Khởi tạo tài khoản mặc định: admin / 123456
            $insertQuery = "INSERT INTO " . $this->table_name . " (username, password, name) VALUES (:username, :password, :name)";
            $stmt = $this->conn->prepare($insertQuery);
            $defaultUser = "admin";
            $defaultPass = password_hash("123456", PASSWORD_DEFAULT);
            $defaultName = "Josh Mike";
            $stmt->bindParam(":username", $defaultUser);
            $stmt->bindParam(":password", $defaultPass);
            $stmt->bindParam(":name", $defaultName);
            $stmt->execute();
        }
    }

    // Xác thực tài khoản (Login)
    public function login($username, $password) {
        $query = "SELECT id, username, password, name, avatar FROM " . $this->table_name . " WHERE username = :username LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $username = htmlspecialchars(strip_tags($username));
        $stmt->bindParam(":username", $username);
        $stmt->execute();

        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            // Kiểm tra mật khẩu băm
            if (password_verify($password, $row['password'])) {
                return $row;
            }
        }
        return false;
    }

    // Đăng ký tài khoản mới (Register)
    public function register($username, $password, $name) {
        // Kiểm tra xem username đã tồn tại chưa
        $checkQuery = "SELECT id FROM " . $this->table_name . " WHERE username = :username LIMIT 1";
        $checkStmt = $this->conn->prepare($checkQuery);
        $username = htmlspecialchars(strip_tags($username));
        $checkStmt->bindParam(":username", $username);
        $checkStmt->execute();
        if ($checkStmt->fetch()) {
            return false; // Tài khoản đã tồn tại
        }

        // Thêm mới
        $query = "INSERT INTO " . $this->table_name . " (username, password, name) VALUES (:username, :password, :name)";
        $stmt = $this->conn->prepare($query);

        $name = htmlspecialchars(strip_tags($name));
        if (empty($name)) $name = "Người dùng mới";
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $stmt->bindParam(":username", $username);
        $stmt->bindParam(":password", $passwordHash);
        $stmt->bindParam(":name", $name);

        return $stmt->execute();
    }

    // Cập nhật Avatar
    public function updateAvatar($userId, $avatarUrl) {
        $query = "UPDATE " . $this->table_name . " SET avatar = :avatar WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":avatar", $avatarUrl);
        $stmt->bindParam(":id", $userId);
        return $stmt->execute();
    }
}
?>
