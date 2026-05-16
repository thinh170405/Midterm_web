# PWA Task Manager

Đồ án giữa kỳ — Lập trình & Ứng dụng Web (503073) — Đề tài 5: Progressive Web Apps. Ứng dụng quản lý công việc offline-first, có Background Sync và Web Push (VAPID) tự cài bằng PHP thuần.

## Cài đặt

Sao chép source code về máy hoặc copy thẳng vào `htdocs` của XAMPP. Kiểm tra cấu hình kết nối trong [config/database.php](config/database.php) — mặc định là `localhost` / `root` / không mật khẩu, khớp với XAMPP gốc, không cần sửa gì nếu đang dùng XAMPP.

Khởi tạo database bằng một lệnh duy nhất:

```bash
php migrate.php
```

Script này sẽ tạo database `pwa_task_db`, ba bảng `users`, `tasks`, `push_subscriptions`, và tài khoản admin demo. Cách thay thế: mở phpMyAdmin, tạo database `pwa_task_db`, vào tab **Import** và chọn file [database.sql](database.sql).

Nếu muốn demo Push Notification thật từ server (đi qua FCM/Mozilla), sinh cặp khoá VAPID bằng `php scripts/generate_vapid.php` rồi dán 3 dòng output vào [config/vapid.php](config/vapid.php), hoặc set làm biến môi trường `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` / `VAPID_SUBJECT` trước khi chạy server. Bỏ qua bước này nếu chỉ test push qua DevTools.

## Chạy server

Đặt project trong `htdocs/Midterm_web/`, mở **XAMPP Control Panel** và Start **Apache** + **MySQL**, sau đó truy cập `http://localhost/Midterm_web/`. File `.htaccess` đã có sẵn rewrite rule và code tự nhận diện subfolder qua biến `$base_path` — không cần cấu hình thêm.

> ⚠️ Bắt buộc mở qua `localhost` hoặc HTTPS — Service Worker không đăng ký được trên IP LAN hay HTTP thuần.

Sau khi truy cập thành công, mở DevTools → Application → Service Workers để xác nhận `sw.js` ở trạng thái *activated*, và Application → IndexedDB → `taskManagerDB` có 2 object store `tasks` và `sync_queue`.

## Tài khoản kiểm thử

Tài khoản admin mặc định được tự seed vào DB ở lần đầu mở app (xem [app/models/UserModel.php](app/models/UserModel.php)):

| Username | Password |
| -------- | -------- |
| `admin`  | `123456` |

Có thể tạo thêm user mới qua trang `/register`.

## Biến môi trường

Hệ thống đọc cấu hình VAPID từ biến môi trường nếu có, mặc định fallback về file `config/vapid.php`. Template:

```env
# Kết nối Database
DB_HOST=127.0.0.1
DB_NAME=pwa_task_db
DB_USER=root
DB_PASS=

# Web Push VAPID (sinh bằng: php scripts/generate_vapid.php)
VAPID_PUBLIC_KEY=BBOz6wz8...
VAPID_PRIVATE_KEY=PaR7xCuO...
VAPID_SUBJECT=mailto:admin@example.com
```

Không commit `VAPID_PRIVATE_KEY` lên repo public — đây là khoá ký JWT, lộ là kẻ xấu có thể giả mạo push từ server.

## Tài liệu

Báo cáo chính thức (Tiếng Anh, IEEE, 17 trang): [report_final.pdf](report_final.pdf) — source LaTeX: [report_final.tex](report_final.tex) (compile `pdflatex report_final.tex`, chạy 2 lần để TOC).

## Thành viên nhóm

| Họ tên          | MSSV     |
| --------------- | -------- |
| Kiều Hữu Thịnh  | 523H0180 |
