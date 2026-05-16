# CLAUDE.md — Midterm Web Project (Topic 5: PWA)

## 1. Bối cảnh dự án

- **Môn học:** Web Programming & Applications — 503073, HK2 2025–2026.
- **Đề tài 5 — Progressive Web Apps (PWA):**
  - Key Points: Service Workers, caching strategies, offline-first, Web App Manifest, Push Notifications.
  - Demo bắt buộc: **Task-tracking PWA** chạy hoàn toàn offline, đồng bộ dữ liệu khi có mạng trở lại, có push notifications.
- **Thời gian:** 3–4 tuần. Nhóm 2–3 thành viên.
- **Báo cáo & video bằng tiếng Anh** (nếu không sẽ bị trừ 1.0đ). README.md bắt buộc.

## 2. Tech Stack

- **Backend:** PHP thuần theo mô hình **MVC** (`app/controllers`, `app/models`, `app/views`), entry point `index.php` đóng vai trò router.
- **Database:** MySQL, kết nối qua **PDO** (`config/database.php`). Schema gốc ở `database.sql`, migration ở `migrate.php`. `TaskModel::ensureColumns()` tự thêm cột thiếu khi runtime.
- **Frontend:** **Vanilla JavaScript** (không framework) + CSS, Mobile-first.
- **PWA layer:** `manifest.json` + `sw.js` (Service Worker) + **IndexedDB** ở client cho offline storage.
- **API style:** PHP controllers trả JSON; frontend gọi qua `fetch()`.

## 3. Cấu trúc thư mục

```
/Midterm_web
  /app
    /controllers   # TaskController.php, AuthController.php, ...
    /models        # TaskModel.php — chỉ tương tác DB qua PDO
    /views         # index.php, partials — HTML render server-side
  /config
    database.php   # PDO connection
  /public
    /css, /js      # app.js, idb.js (IndexedDB helper)
    /uploads, /favicon_io
  index.php        # router / entry point
  manifest.json    # Web App Manifest (PWA)
  sw.js            # Service Worker (cache + sync)
  database.sql     # schema gốc
  migrate.php
  docs/DEMO_SCRIPT.md          # kịch bản video ≤15 phút
  report.tex, midterm_report.pdf
```

## 4. Lộ trình triển khai

- **Tuần 1 — Kiến trúc & DB:** thiết kế bảng `tasks`, dựng cấu trúc MVC, PDO connection.
- **Tuần 2 — Backend API + UI cơ bản:** CRUD endpoints (GET/POST/PUT/DELETE) trả JSON, views + CSS, fetch API từ `app.js`.
- **Tuần 3 — Nâng cấp PWA:**
  - `manifest.json` (name, icons 192/512, theme color) → cài được lên home screen.
  - `sw.js`: lắng nghe `install` / `fetch`, **Cache First** cho asset tĩnh.
  - **IndexedDB**: cache danh sách task khi online, đọc lại khi offline.
  - **Background Sync** (hoặc fallback queue trong IndexedDB): khi mất mạng, các thao tác Add/Update/Delete được lưu vào queue → khi có mạng trở lại, đồng bộ lên server.
  - **Push Notifications** qua Service Worker `push` event (demo bằng DevTools).
- **Tuần 4 — Hoàn thiện:** báo cáo (IEEE citation), kiến trúc UML, video ≤15 phút, README + admin credentials.

## 5. Tiêu chí chấm điểm (10đ)

| Phần | Điểm | Ghi chú trọng yếu |
|---|---|---|
| Theoretical & Architecture | 1.5 | Có sơ đồ kiến trúc hệ thống chuyên nghiệp (UML / component diagram). |
| Comparative Analysis | 1.0 | So sánh PWA vs Native vs SPA truyền thống; Cache First vs Network First vs Stale-While-Revalidate. |
| Implementation Detail | 1.5 | Giải thích từng bước build + deploy. |
| Structure & Formatting | 1.0 | Citation IEEE, biểu đồ rõ. |
| Scope & Complexity (Demo) | 3.0 | Offline-first hoạt động thật, push notification, sync queue. |
| Video & Presentation | 2.0 | ≤15 phút, mọi thành viên đều nói, audio/video chất lượng. |

**Phạt:** trễ −1đ/ngày; thiếu README hoặc admin credentials −1đ; không phải tiếng Anh −1đ; team không phải 2–3 người.

## 6. Quy ước làm việc với Claude

- **Ngôn ngữ giao tiếp:** trả lời người dùng bằng **tiếng Việt** (báo cáo và video sẽ bằng tiếng Anh theo yêu cầu của môn).
- **Giữ stack hiện tại:** PHP thuần + Vanilla JS. **Không** đề xuất chuyển sang Laravel/React/Next.js trừ khi được yêu cầu.
- **MVC kỷ luật:** logic DB chỉ nằm trong Models; Controllers điều phối; Views không truy vấn DB trực tiếp.
- **Bảo mật:** dùng prepared statements (PDO), `htmlspecialchars()` khi render, validate input.
- **PWA checklist khi sửa code liên quan:**
  - Asset mới phải được thêm vào danh sách cache trong `sw.js`.
  - Khi thay đổi `sw.js`, **bump cache version** để force update.
  - Mọi mutation API phải có nhánh fallback offline (ghi vào IndexedDB queue).
- **Không tự ý** commit, push, chạy migration phá huỷ dữ liệu, hay xoá file không thuộc task. Hỏi trước.
- File báo cáo `report.tex` / `midterm_report.pdf` chỉ sửa khi được yêu cầu rõ ràng.

## 7. Lệnh thường dùng

```bash
# Khởi tạo schema
php migrate.php

# Chạy local (PHP built-in server)
php -S localhost:8000 index.php
```

Sau đó mở `http://localhost:8000` — Service Worker chỉ đăng ký được trên `localhost` hoặc HTTPS.

## 8. Tham chiếu nhanh

- Kịch bản demo video: [docs/DEMO_SCRIPT.md](docs/DEMO_SCRIPT.md)
- Đề bài gốc: [WEB PROGRAMMING & APPLICATIONS - 503073 - MIDTERM ESSAY.pdf](WEB%20PROGRAMMING%20%26%20APPLICATIONS%20-%20503073%20-%20MIDTERM%20ESSAY.pdf)
- Schema DB: [database.sql](database.sql)
