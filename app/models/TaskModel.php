<?php
class TaskModel {
    private $conn;
    private $table_name = "tasks";

    public function __construct($db) {
        $this->conn = $db;
        $this->ensureColumns();
    }

    // Auto-migrate cho người mới clone: đảm bảo bảng tasks có đủ cột.
    private function ensureColumns() {
        try { $this->conn->query("SELECT user_id FROM " . $this->table_name . " LIMIT 1"); }
        catch (Exception $e) { $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN user_id INT DEFAULT 1"); }

        try { $this->conn->query("SELECT description FROM " . $this->table_name . " LIMIT 1"); }
        catch (Exception $e) { $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN description TEXT DEFAULT NULL"); }
    }

    // Lấy tất cả tasks của người dùng hiện tại.
    // Sắp xếp: pending trước, có due_date sớm trước, mới tạo trước.
    public function read($user_id) {
        $query = "SELECT id, title, description, status, sync_status, due_date, created_at
                  FROM " . $this->table_name . "
                  WHERE user_id = :user_id
                  ORDER BY status ASC, due_date IS NULL, due_date ASC, created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":user_id", (int)$user_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt;
    }

    // Tạo task mới cho người dùng.
    // Lưu raw text vào DB; escape khi render (view dùng textContent → an toàn XSS).
    public function create($title, $due_date = null, $user_id = 1, $description = null) {
        $query = "INSERT INTO " . $this->table_name . "
                  SET title=:title, description=:description, due_date=:due_date, user_id=:user_id";
        $stmt = $this->conn->prepare($query);

        $title = strip_tags((string)$title);
        if ($description !== null) $description = strip_tags((string)$description);

        $stmt->bindValue(":title", $title, PDO::PARAM_STR);
        $stmt->bindValue(":description", $description, $description === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(":due_date", $due_date, $due_date === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(":user_id", (int)$user_id, PDO::PARAM_INT);

        if ($stmt->execute()) {
            return $this->conn->lastInsertId();
        }
        return false;
    }

    // Cập nhật trạng thái task (pending <-> completed).
    public function updateStatus($id, $status, $user_id) {
        // Whitelist trạng thái để chặn injection giá trị enum.
        $status = $status === 'completed' ? 'completed' : 'pending';

        $query = "UPDATE " . $this->table_name . "
                  SET status=:status WHERE id=:id AND user_id=:user_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":status",  $status,         PDO::PARAM_STR);
        $stmt->bindValue(":id",      (int)$id,        PDO::PARAM_INT);
        $stmt->bindValue(":user_id", (int)$user_id,   PDO::PARAM_INT);

        return $stmt->execute() && $stmt->rowCount() > 0;
    }

    // Cập nhật title / description / due_date của task.
    public function updateContent($id, $title, $due_date, $user_id, $description = null) {
        $query = "UPDATE " . $this->table_name . "
                  SET title=:title, description=:description, due_date=:due_date
                  WHERE id=:id AND user_id=:user_id";
        $stmt = $this->conn->prepare($query);

        $title = strip_tags((string)$title);
        if ($description !== null) $description = strip_tags((string)$description);

        $stmt->bindValue(":title",       $title,       PDO::PARAM_STR);
        $stmt->bindValue(":description", $description, $description === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(":due_date",    $due_date,    $due_date === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(":id",          (int)$id,     PDO::PARAM_INT);
        $stmt->bindValue(":user_id",     (int)$user_id, PDO::PARAM_INT);

        return $stmt->execute() && $stmt->rowCount() >= 0;
    }

    // Xóa task của người dùng.
    public function delete($id, $user_id) {
        $query = "DELETE FROM " . $this->table_name . " WHERE id=:id AND user_id=:user_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(":id",      (int)$id,      PDO::PARAM_INT);
        $stmt->bindValue(":user_id", (int)$user_id, PDO::PARAM_INT);

        return $stmt->execute() && $stmt->rowCount() > 0;
    }
}
?>
