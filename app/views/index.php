<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PWA Task Manager Dashboard</title>
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#8b5cf6">
    <link rel="apple-touch-icon" sizes="180x180" href="public/favicon_io/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="32x32" href="public/favicon_io/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="public/favicon_io/favicon-16x16.png">
    <link rel="shortcut icon" href="public/favicon_io/favicon.ico">
    <link rel="stylesheet" href="public/css/style.css">
    <!-- Google Fonts & Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        // Định nghĩa đường dẫn gốc của ứng dụng để JS gọi API chính xác
        const APP_BASE = '<?php echo $base_path; ?>'.replace(/\/$/, '') + '/';
    </script>
</head>
<body>
    <div class="app-container">
        <!-- Sidebar / Overview Panel (Trái) -->
        <aside class="sidebar">
            <!-- Header avatar redesigned -->
            <div class="user-profile-header">
                <div class="user-info">
                    <div class="avatar-wrapper" onclick="document.getElementById('avatar-upload').click()">
                        <?php $defaultAvatar = 'public/favicon_io/android-chrome-192x192.png'; ?>
                        <img src="<?php echo htmlspecialchars(!empty($_SESSION['user_avatar']) ? $_SESSION['user_avatar'] : $defaultAvatar); ?>"
                             alt="User Avatar" class="avatar" id="user-avatar-img"
                             onerror="this.onerror=null; this.src='<?php echo $defaultAvatar; ?>';">
                        <div class="avatar-edit-overlay">
                            <i class="fas fa-camera"></i>
                        </div>
                    </div>
                    <input type="file" id="avatar-upload" style="display: none;" accept="image/png, image/jpeg, image/gif, image/webp" onchange="uploadAvatar(event)">
                    <div class="user-titles">
                        <span class="greeting">Welcome back,</span>
                        <h3 class="user-name" id="user-name-display"><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Josh Mike'); ?></h3>
                        <div class="status-indicator online" id="network-status">
                            <i class="fas fa-wifi"></i> Online
                        </div>
                    </div>
                </div>
                
                <div class="header-actions-row">
                    <div class="action-group">
                        <button class="icon-btn" id="theme-toggle" type="button" title="Đổi giao diện sáng/tối">
                            <i class="fas fa-moon"></i>
                        </button>
                        <button class="icon-btn" id="notification-bell" title="Notifications">
                            <i class="far fa-bell"></i>
                            <span class="notify-dot hidden" id="notify-dot"></span>
                        </button>
                        <button class="icon-btn" type="button" title="Gửi push thử từ server (VAPID)" onclick="sendServerPushTest()">
                            <i class="fas fa-paper-plane"></i>
                        </button>
                    </div>

                    <!-- Dropdown Thông Báo -->
                    <div class="notification-dropdown" id="notification-dropdown">
                        <div class="notification-header">
                            <span>Thông báo</span>
                            <button class="clear-notif-btn" id="clear-notif-btn">Đánh dấu đã đọc</button>
                        </div>
                        <ul class="notification-list" id="notification-list">
                            <li class="notification-item empty">
                                <div class="notification-icon"><i class="fas fa-info-circle" style="color: #94a3b8;"></i></div>
                                <div>Chưa có thông báo nào.</div>
                            </li>
                        </ul>
                    </div>

                    <a href="logout" class="icon-btn logout-btn" title="Đăng xuất">
                        <i class="fas fa-sign-out-alt"></i>
                    </a>
                </div>
            </div>

            <!-- 2x2 Statistics Grid được gán ID động -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon icon-blue"><i class="far fa-calendar-check"></i></div>
                    <div class="stat-meta">
                        <span class="stat-label">Hôm nay</span>
                        <span class="stat-value"><span id="stat-today-count">0</span> <small>Task</small></span>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon icon-purple"><i class="fas fa-hourglass-half"></i></div>
                    <div class="stat-meta">
                        <span class="stat-label">Đang chờ</span>
                        <span class="stat-value"><span id="stat-pending-count">0</span> <small>Task</small></span>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon icon-cyan"><i class="fas fa-check-double"></i></div>
                    <div class="stat-meta">
                        <span class="stat-label">Đã xong</span>
                        <span class="stat-value"><span id="stat-completed-count">0</span> <small>Task</small></span>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon icon-orange"><i class="far fa-clock"></i></div>
                    <div class="stat-meta">
                        <span class="stat-label">Quá hạn</span>
                        <span class="stat-value"><span id="stat-overdue-count">0</span> <small>Task</small></span>
                    </div>
                </div>
            </div>

            <!-- Bộ điều hướng danh mục -->
            <div class="nav-section-title">Danh mục Task</div>
            <nav class="sidebar-nav">
                <button class="nav-btn active" data-filter="all">
                    <span class="nav-icon"><i class="fas fa-layer-group"></i></span>
                    <span class="nav-text">Tất cả Task</span>
                </button>
                <button class="nav-btn" data-filter="today">
                    <span class="nav-icon"><i class="fas fa-bolt"></i></span>
                    <span class="nav-text">Hôm nay</span>
                </button>
                <button class="nav-btn" data-filter="upcoming">
                    <span class="nav-icon"><i class="far fa-calendar-plus"></i></span>
                    <span class="nav-text">Sắp tới</span>
                </button>
                <button class="nav-btn" data-filter="completed">
                    <span class="nav-icon"><i class="far fa-check-circle"></i></span>
                    <span class="nav-text">Đã hoàn thành</span>
                </button>
            </nav>
        </aside>

        <!-- Main Content Area (Phải) -->
        <div class="content-area">
            <header class="main-header">
                <div class="header-titles">
                    <h1>My Tasks</h1>
                    <p class="subtitle">Quản lý và theo dõi tiến độ công việc hàng ngày</p>
                </div>
                <div class="header-actions">
                    <button class="btn-primary" id="toggle-input-btn">
                        <i class="fas fa-plus"></i> Thêm Task
                    </button>
                    <div class="date-display" id="live-date">
                        <i class="far fa-calendar"></i> <span id="current-date-str">Hôm nay</span>
                    </div>
                </div>
            </header>

            <main>
                <!-- Form Thêm/Sửa Task -->
                <div class="input-wrapper hidden" id="task-input-panel">
                    <div class="input-row-1">
                        <span class="input-icon"><i class="fas fa-pen"></i></span>
                        <input type="text" id="task-input" placeholder="Tiêu đề công việc..." autocomplete="off">
                    </div>
                    <div class="input-row-desc">
                        <span class="input-icon" style="align-self: flex-start; margin-top: 2px;"><i class="fas fa-align-left"></i></span>
                        <textarea id="task-description" placeholder="Thêm mô tả chi tiết (không bắt buộc)..." rows="2"></textarea>
                    </div>
                    <div class="input-row-2">
                        <div class="date-picker-wrapper">
                            <span class="date-picker-label"><i class="far fa-calendar-alt"></i> Hạn chót:</span>
                            <input type="date" id="task-date">
                        </div>
                        <div class="form-actions">
                            <button id="cancel-task-btn" class="btn-ghost" title="Hủy bỏ">Hủy</button>
                            <button id="add-task-btn" title="Lưu công việc"><i class="fas fa-paper-plane"></i></button>
                        </div>
                    </div>
                </div>

                <!-- Thanh tìm kiếm + lọc ngày -->
                <div class="filter-bar">
                    <div class="search-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" id="task-search" placeholder="Tìm theo tiêu đề hoặc mô tả..." autocomplete="off">
                    </div>
                    <div class="filter-label"><i class="fas fa-sliders-h"></i></div>
                    <input type="date" id="filter-date">
                    <button id="clear-filter-btn" title="Xóa bộ lọc"><i class="fas fa-times"></i></button>
                </div>

                <!-- Container danh sách Task -->
                <div class="task-list-container">
                    <ul id="task-list" class="task-list">
                        <!-- Danh sách công việc render từ JS -->
                    </ul>
                </div>
            </main>
        </div>
    </div>

    <!-- Custom Confirmation Modal -->
    <div class="custom-modal-overlay" id="confirm-modal">
        <div class="custom-modal">
            <div class="modal-icon"><i class="fas fa-question-circle"></i></div>
            <h3 id="modal-title">Xác nhận</h3>
            <p id="modal-message">Bạn có chắc chắn muốn thực hiện hành động này?</p>
            <div class="modal-actions">
                <button class="modal-btn btn-cancel" id="modal-cancel">Hủy bỏ</button>
                <button class="modal-btn btn-confirm" id="modal-confirm">Đồng ý</button>
            </div>
        </div>
    </div>

    <script src="public/js/app.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const options = { weekday: 'long', year: 'numeric', month: 'short', day: 'numeric' };
            document.getElementById('current-date-str').innerText = new Date().toLocaleDateString('vi-VN', options);
        });

        async function uploadAvatar(event) {
            const file = event.target.files[0];
            if (!file) return;

            const formData = new FormData();
            formData.append('avatar', file);

            try {
                // Hiển thị trạng thái đang tải
                const icon = document.querySelector('.avatar-edit-overlay i');
                icon.className = 'fas fa-spinner fa-spin';

                const response = await fetch(APP_BASE + 'api/user/avatar', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                
                icon.className = 'fas fa-camera'; // Khôi phục icon

                if (data.success) {
                    document.getElementById('user-avatar-img').src = data.avatar;
                } else {
                    alert('Lỗi: ' + data.message);
                }
            } catch (error) {
                console.error('Lỗi upload avatar:', error);
                alert('Không thể cập nhật ảnh đại diện lúc này. Bạn đang offline?');
                document.querySelector('.avatar-edit-overlay i').className = 'fas fa-camera';
            }
        }
    </script>
</body>
</html>
