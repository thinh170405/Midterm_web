<?php
// Cho phép PHP built-in server tự phục vụ file tĩnh có thật trên đĩa
// (ảnh avatar, CSS, JS, icon, manifest, service worker, ...).
// Apache / Nginx đã có rewrite rule riêng nên đoạn này chỉ chạy với `php -S`.
if (php_sapi_name() === 'cli-server') {
    $reqPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $file = __DIR__ . $reqPath;
    if ($reqPath !== '/' && is_file($file)) {
        return false; // báo cho built-in server tự stream file
    }
}

// Cookie session an toàn (chống XSS đọc cookie, CSRF nhờ SameSite,
// chỉ gửi qua HTTPS khi deploy production).
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// Đây là file Router điều hướng mọi truy cập
$base_path = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
if ($base_path === '/') $base_path = '';

$request_uri = $_SERVER['REQUEST_URI'];
$method = $_SERVER['REQUEST_METHOD'];

// Loại bỏ query string (dấu ?) nếu có để lấy đường dẫn chính xác
$path = parse_url($request_uri, PHP_URL_PATH);

// Nếu chạy trong thư mục con (vd XAMPP), loại bỏ prefix thư mục
if ($base_path && str_starts_with($path, $base_path)) {
    $path = substr($path, strlen($base_path));
}
if ($path === '') $path = '/';

// 1. Xử lý Backend (API trả về JSON).
//    Dùng strict prefix match (str_starts_with) thay cho strpos !== false để
//    tránh va chạm với những URL chứa "/api" ở vị trí bất kỳ.
if (str_starts_with($path, '/api/') || $path === '/api') {
    header("Content-Type: application/json; charset=UTF-8");

    // Route test (public): chỉ để kiểm tra backend
    if ($path === '/api/test') {
        echo json_encode(["status" => "success", "message" => "Backend PHP API đang hoạt động!"]);
        exit();
    }

    // Mọi endpoint /api/* còn lại đều yêu cầu user đã đăng nhập
    if (empty($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(["message" => "Unauthorized: vui lòng đăng nhập."]);
        exit();
    }

    // Route: Quản lý Tasks (CRUD)
    if ($path === '/api/tasks' || $path === '/api/tasks/') {
        require_once __DIR__ . '/app/controllers/TaskController.php';
        $controller = new TaskController();
        $controller->handleRequest($method);
    }
    // Route cập nhật Avatar
    elseif ($path === '/api/user/avatar' && $method === 'POST') {
        require_once __DIR__ . '/app/controllers/AuthController.php';
        $controller = new AuthController();
        $controller->updateAvatar();
    }
    // Route: Web Push (VAPID)
    elseif (str_starts_with($path, '/api/push/')) {
        require_once __DIR__ . '/app/controllers/PushController.php';
        $push = new PushController();
        if      ($path === '/api/push/public-key' && $method === 'GET')  { $push->getPublicKey(); }
        elseif  ($path === '/api/push/subscribe'  && $method === 'POST') { $push->subscribe(); }
        elseif  ($path === '/api/push/unsubscribe'&& $method === 'POST') { $push->unsubscribe(); }
        elseif  ($path === '/api/push/test'       && $method === 'POST') { $push->sendTest(); }
        else { http_response_code(404); echo json_encode(["message" => "Push endpoint không tồn tại."]); }
    }
    // Route lấy thông tin người dùng đang đăng nhập
    elseif ($path === '/api/user' || $path === '/api/user/') {
        $defaultAvatar = '/public/favicon_io/android-chrome-192x192.png';
        echo json_encode([
            "id" => $_SESSION['user_id'],
            "username" => $_SESSION['username'] ?? '',
            "name" => $_SESSION['user_name'] ?? '',
            "avatar" => !empty($_SESSION['user_avatar']) ? $_SESSION['user_avatar'] : $defaultAvatar
        ]);
    }
    else {
        http_response_code(404);
        echo json_encode(["message" => "Endpoint API không tồn tại."]);
    }
    exit();
}

// 2. Xử lý luồng Xác thực (Đăng nhập / Đăng xuất)
require_once __DIR__ . '/app/controllers/AuthController.php';
$authController = new AuthController();

if ($path === '/login') {
    $authController->handleLogin();
    exit();
}
if ($path === '/register') {
    $authController->handleRegister();
    exit();
}
if ($path === '/logout') {
    $authController->handleLogout();
    exit();
}

// 3. Bảo vệ giao diện chính: Nếu chưa đăng nhập thì ép chuyển hướng sang /login
if (!isset($_SESSION['user_id'])) {
    header("Location: " . $base_path . "/login");
    exit();
}

// 4. Nếu đã đăng nhập hợp lệ -> Trả về giao diện Frontend (Views)
require_once __DIR__ . '/app/views/index.php';
?>
