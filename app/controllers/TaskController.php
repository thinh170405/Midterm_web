<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../models/TaskModel.php';

class TaskController {
    private $db;
    private $task;

    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
        $this->task = new TaskModel($this->db);
    }

    // Lấy ID người dùng hiện tại từ Session.
    // Nếu chưa đăng nhập -> trả 401 và dừng request (không cho fallback user_id=1).
    private function getUserId() {
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(["message" => "Unauthorized: vui lòng đăng nhập."]);
            exit();
        }
        return $_SESSION['user_id'];
    }

    // Điều hướng các request HTTP (GET, POST, PUT, DELETE)
    public function handleRequest($method) {
        switch($method) {
            case 'GET':
                $this->getTasks();
                break;
            case 'POST':
                $this->createTask();
                break;
            case 'PUT':
                $this->updateTask();
                break;
            case 'DELETE':
                $this->deleteTask();
                break;
            default:
                http_response_code(405);
                echo json_encode(["message" => "Method not allowed"]);
                break;
        }
    }

    // Đọc danh sách Tasks riêng tư của người dùng
    private function getTasks() {
        $user_id = $this->getUserId();
        $stmt = $this->task->read($user_id);
        $tasks_arr = array();
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
            array_push($tasks_arr, $row);
        }
        http_response_code(200);
        echo json_encode($tasks_arr);
    }

    // Tạo Task cho người dùng
    private function createTask() {
        $data = json_decode(file_get_contents("php://input"));
        if(!empty($data->title)) {
            $due_date = !empty($data->due_date) ? $data->due_date : null;
            $description = isset($data->description) ? $data->description : null;
            $user_id = $this->getUserId();
            $id = $this->task->create($data->title, $due_date, $user_id, $description);
            if($id) {
                http_response_code(201);
                echo json_encode(["message" => "Thêm công việc thành công.", "id" => $id]);
            } else {
                http_response_code(503);
                echo json_encode(["message" => "Lỗi server: Không thể thêm công việc."]);
            }
        } else {
            http_response_code(400);
            echo json_encode(["message" => "Lỗi: Tên công việc không được để trống."]);
        }
    }

    // Cập nhật Task của người dùng (Status hoặc Content)
    private function updateTask() {
        $data = json_decode(file_get_contents("php://input"));
        if(!empty($data->id)) {
            $user_id = $this->getUserId();
            // Nếu có gửi lên status -> Cập nhật trạng thái Checkbox
            if(isset($data->status)) {
                if($this->task->updateStatus($data->id, $data->status, $user_id)) {
                    http_response_code(200);
                    echo json_encode(["message" => "Cập nhật trạng thái thành công."]);
                } else {
                    // 404 Not Found, KHÔNG dùng 503 (sẽ làm queue offline xem là lỗi mạng)
                    http_response_code(404);
                    echo json_encode(["message" => "Task không tồn tại hoặc không thuộc về user hiện tại."]);
                }
            }
            // Nếu có gửi lên title -> Cập nhật nội dung (Edit)
            elseif(isset($data->title)) {
                $due_date = !empty($data->due_date) ? $data->due_date : null;
                $description = isset($data->description) ? $data->description : null;
                if($this->task->updateContent($data->id, $data->title, $due_date, $user_id, $description)) {
                    http_response_code(200);
                    echo json_encode(["message" => "Cập nhật nội dung thành công."]);
                } else {
                    http_response_code(404);
                    echo json_encode(["message" => "Task không tồn tại hoặc không thuộc về user hiện tại."]);
                }
            }
        } else {
            http_response_code(400);
            echo json_encode(["message" => "Lỗi: Thiếu ID."]);
        }
    }

    // Xóa Task của người dùng
    private function deleteTask() {
        $data = json_decode(file_get_contents("php://input"));
        if(!empty($data->id)) {
            $user_id = $this->getUserId();
            if($this->task->delete($data->id, $user_id)) {
                http_response_code(200);
                echo json_encode(["message" => "Đã xóa công việc."]);
            } else {
                http_response_code(404);
                echo json_encode(["message" => "Task không tồn tại hoặc đã bị xóa."]);
            }
        } else {
            http_response_code(400);
            echo json_encode(["message" => "Lỗi: Thiếu ID."]);
        }
    }
}
?>
