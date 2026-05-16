<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../models/UserModel.php';

class AuthController {
    private $db;
    private $userModel;

    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
        $this->userModel = new UserModel($this->db);
    }

    // Xử lý trang Login
    public function handleLogin() {
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $username = trim($_POST['username'] ?? '');
            $password = trim($_POST['password'] ?? '');

            if (!empty($username) && !empty($password)) {
                $user = $this->userModel->login($username, $password);
                if ($user) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['user_name'] = $user['name'];
                    $defaultAvatar = '/public/favicon_io/android-chrome-192x192.png';
                    $avatar = $user['avatar'] ?? '';
                    // Migrate avatar URL Unsplash cũ (đã hỏng) sang ảnh local
                    if ($avatar === '' || strpos($avatar, 'unsplash.com') !== false) {
                        $avatar = $defaultAvatar;
                    }
                    $_SESSION['user_avatar'] = $avatar;
                    $base = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
                    if ($base === '/') $base = '';
                    header("Location: " . $base . "/");
                    exit();
                } else {
                    $error = 'Tên đăng nhập hoặc mật khẩu không chính xác!';
                }
            } else {
                $error = 'Vui lòng điền đầy đủ thông tin!';
            }
        }
        // Trả về view giao diện đăng nhập
        require_once __DIR__ . '/../views/login.php';
    }

    // Xử lý Đăng xuất
    public function handleLogout() {
        session_unset();
        session_destroy();
        $base = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
        if ($base === '/') $base = '';
        header("Location: " . $base . "/login");
        exit();
    }

    // Xử lý trang Đăng ký
    public function handleRegister() {
        $error = '';
        $success = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $username = trim($_POST['username'] ?? '');
            $password = trim($_POST['password'] ?? '');
            $name = trim($_POST['name'] ?? '');

            if (!empty($username) && !empty($password)) {
                if ($this->userModel->register($username, $password, $name)) {
                    $success = 'Đăng ký tài khoản thành công! Vui lòng đăng nhập.';
                } else {
                    $error = 'Tên đăng nhập đã tồn tại, vui lòng chọn tên khác!';
                }
            } else {
                $error = 'Vui lòng điền đầy đủ thông tin bắt buộc!';
            }
        }
        require_once __DIR__ . '/../views/register.php';
    }

    // Xử lý cập nhật Avatar (API)
    public function updateAvatar() {
        if (!isset($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['avatar'])) {
            $file = $_FILES['avatar'];
            $userId = $_SESSION['user_id'];
            
            // Validate file
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!in_array($file['type'], $allowedTypes)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Định dạng file không hỗ trợ.']);
                return;
            }

            // Create uploads directory if not exists
            $uploadDir = __DIR__ . '/../../public/uploads/avatars/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            // Generate unique filename
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'avatar_' . $userId . '_' . time() . '.' . $extension;
            $targetPath = $uploadDir . $filename;

            if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                $avatarUrl = '/public/uploads/avatars/' . $filename;
                
                if ($this->userModel->updateAvatar($userId, $avatarUrl)) {
                    $_SESSION['user_avatar'] = $avatarUrl;
                    echo json_encode(['success' => true, 'avatar' => $avatarUrl]);
                } else {
                    http_response_code(500);
                    echo json_encode(['success' => false, 'message' => 'Lỗi cập nhật database.']);
                }
            } else {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Không thể lưu file.']);
            }
        } else {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy file tải lên.']);
        }
    }
}
?>
