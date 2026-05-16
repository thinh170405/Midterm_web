const apiUrl = window.location.origin + (typeof APP_BASE !== 'undefined' ? APP_BASE : '/') + 'api/tasks';
const taskList = document.getElementById('task-list');
const taskInput = document.getElementById('task-input');
const taskDescription = document.getElementById('task-description');
const taskDate = document.getElementById('task-date');
const addBtn = document.getElementById('add-task-btn');
const networkStatus = document.getElementById('network-status'); // có thể không tồn tại sau khi gỡ badge
const filterDateInput = document.getElementById('filter-date');
const clearFilterBtn = document.getElementById('clear-filter-btn');
const toggleInputBtn = document.getElementById('toggle-input-btn');
const cancelTaskBtn = document.getElementById('cancel-task-btn');
const taskInputPanel = document.getElementById('task-input-panel');

let editingTaskId = null; // Lưu ID của Task đang được sửa
let allTasks = []; // Lưu toàn bộ Task từ DB để thực hiện Lọc nhanh
let currentFilterDate = ''; // Giá trị bộ lọc hiện tại của thanh lọc ngày
let sidebarMode = 'all'; // Chế độ hiển thị của Sidebar ('all', 'today', 'upcoming', 'completed')
let searchQuery = ''; // Từ khoá tìm kiếm trên thanh search (C1)

// Hàm lấy chuỗi ngày hôm nay chuẩn định dạng (YYYY-MM-DD)
const getTodayStr = () => new Date().toLocaleDateString('en-CA');

// Khởi tạo mặc định ô nhập ngày là Hôm nay
taskDate.value = getTodayStr();

// --- HỆ THỐNG THÔNG BÁO NỘI BỘ (IN-APP NOTIFICATIONS) ---
let appNotifications = JSON.parse(localStorage.getItem('appNotifications')) || [];

function saveNotifications() {
    localStorage.setItem('appNotifications', JSON.stringify(appNotifications));
    renderNotifications();
}

function addNotification(message, iconClass = 'fas fa-info-circle', color = '#8b5cf6') {
    const id = Date.now() + Math.random(); // ID duy nhất
    appNotifications.unshift({ id, message, iconClass, color, read: false });
    if (appNotifications.length > 20) appNotifications.pop();
    saveNotifications();
    return id; // Trả về ID để có thể update sau này
}

function updateNotification(id, message, iconClass, color) {
    const notif = appNotifications.find(n => n.id === id);
    if (notif) {
        notif.message = message;
        if (iconClass) notif.iconClass = iconClass;
        if (color) notif.color = color;
        notif.read = false; // Hiện lại dấu chấm chưa đọc để user chú ý
        saveNotifications();
    }
}

// Hàm quét và tự động cập nhật các thông báo offline còn sót lại
function clearOfflineNotifications() {
    let changed = false;
    appNotifications.forEach(n => {
        if (n.message.includes('Đang offline') && n.iconClass.includes('fa-sync')) {
            n.message = n.message.replace('Đang offline.', 'Đã đồng bộ.');
            n.iconClass = 'fas fa-check-double';
            n.color = '#10b981';
            changed = true;
        }
    });
    if (changed) saveNotifications();
}

function renderNotifications() {
    const notifList = document.getElementById('notification-list');
    const notifyDot = document.getElementById('notify-dot');
    
    if (!notifList || !notifyDot) return;
    
    const unreadCount = appNotifications.filter(n => !n.read).length;
    
    if (unreadCount > 0) {
        notifyDot.classList.remove('hidden');
    } else {
        notifyDot.classList.add('hidden');
    }
    
    if (appNotifications.length === 0) {
        notifList.innerHTML = `
            <li class="notification-item empty">
                <div class="notification-icon"><i class="fas fa-info-circle" style="color: #94a3b8;"></i></div>
                <div>Chưa có thông báo nào.</div>
            </li>
        `;
        return;
    }
    
    notifList.innerHTML = appNotifications.map(n => `
        <li class="notification-item ${n.read ? 'read' : 'unread'}">
            <div class="notification-icon"><i class="${n.iconClass}" style="color: ${n.color};"></i></div>
            <div class="notification-text">
                <div class="notification-msg">${n.message}</div>
                ${!n.read ? '<div class="unread-dot"></div>' : ''}
            </div>
        </li>
    `).join('');
}

// --- LẮNG NGHE SỰ KIỆN SIDEBAR ---
const navBtns = document.querySelectorAll('.nav-btn');
navBtns.forEach(btn => {
    btn.addEventListener('click', () => {
        // Xóa class active cho tất cả nút
        navBtns.forEach(b => b.classList.remove('active'));
        // Thêm active cho nút vừa click
        btn.classList.add('active');
        
        sidebarMode = btn.dataset.filter;
        
        // Reset thanh lọc ngày cụ thể nếu chọn sidebar
        currentFilterDate = '';
        filterDateInput.value = '';
        
        renderTasks(allTasks);
    });
});

// --- 1. INDEXEDDB SETUP (LƯU TRỮ OFFLINE) ---
const dbName = 'taskManagerDB';
const dbVersion = 1;
let db;

// Mở kết nối Database cục bộ trên trình duyệt
const initDB = () => {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(dbName, dbVersion);
        
        // Tạo bảng (Store) nếu chưa có
        request.onupgradeneeded = (event) => {
            db = event.target.result;
            if (!db.objectStoreNames.contains('tasks')) {
                db.createObjectStore('tasks', { keyPath: 'id' }); // Bảng lưu danh sách để xem Offline
            }
            if (!db.objectStoreNames.contains('sync_queue')) {
                db.createObjectStore('sync_queue', { keyPath: 'temp_id', autoIncrement: true }); // Bảng lưu Thao tác chờ đồng bộ
            }
        };

        request.onsuccess = (event) => {
            db = event.target.result;
            resolve(db);
        };
        request.onerror = (event) => reject(event.target.error);
    });
};

// Cập nhật bản sao danh sách vào IndexedDB khi đang có mạng
const cacheTasksOffline = (tasks) => {
    const tx = db.transaction('tasks', 'readwrite');
    const store = tx.objectStore('tasks');
    store.clear();
    tasks.forEach(task => store.put(task));
};

// Đọc danh sách từ IndexedDB khi mất mạng
const getTasksOffline = () => {
    return new Promise((resolve) => {
        const tx = db.transaction('tasks', 'readonly');
        const request = tx.objectStore('tasks').getAll();
        request.onsuccess = () => resolve(request.result);
    });
};

// Thêm thao tác (Thêm/Sửa/Xóa) vào hàng đợi đồng bộ khi Offline
// Lưu ý: phải resolve sau khi `tx.oncomplete` (đã commit) chứ không phải
// `request.onsuccess` (mới chỉ write trong bộ nhớ tx) — tránh tình huống
// sync chạy ngay sau đó nhưng đọc queue chưa thấy item vừa add.
const addToSyncQueue = (action) => {
    return new Promise((resolve, reject) => {
        const tx = db.transaction('sync_queue', 'readwrite');
        tx.objectStore('sync_queue').put(action);
        tx.oncomplete = () => resolve();
        tx.onerror    = (e) => reject(e.target.error);
        tx.onabort    = (e) => reject(e.target.error);
    });
};

// Yêu cầu Service Worker thực hiện Background Sync (đồng bộ ngay cả khi tab đóng)
const requestBackgroundSync = async () => {
    if (!('serviceWorker' in navigator) || !('SyncManager' in window)) return false;
    try {
        const reg = await navigator.serviceWorker.ready;
        await reg.sync.register('sync-tasks');
        return true;
    } catch (err) {
        console.log('[Sync] Background Sync không khả dụng:', err);
        return false;
    }
};

// Tự động đẩy dữ liệu Offline lên Server khi có mạng lại (fallback nếu SW không hỗ trợ sync)
let _syncInFlight = false; // chống chạy đồng thời nhiều phiên sync khi nhiều event 'online' bắn liên tục
const syncOfflineData = async () => {
    if (!navigator.onLine || !db || _syncInFlight) return;
    _syncInFlight = true;
    try {
        const queue = await new Promise(resolve => {
            const tx = db.transaction('sync_queue', 'readonly');
            const req = tx.objectStore('sync_queue').getAll();
            req.onsuccess = () => resolve(req.result || []);
            req.onerror   = () => resolve([]);
        });
        if (queue.length === 0) {
            // Queue rỗng — vẫn refresh UI từ server để đồng bộ trạng thái
            await fetchTasks();
            return;
        }

        console.log('[Sync] Bắt đầu đồng bộ', queue.length, 'tác vụ offline...');
        let synced = 0;
        for (const item of queue) {
            try {
                const res = await fetch(apiUrl, {
                    method: item.type,
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(item.payload),
                });
                // 5xx → giữ lại để retry; 2xx / 4xx → drop khỏi queue.
                if (res.status >= 500) throw new Error('Server 5xx, retry sau');
                
                await new Promise(r => {
                    const t = db.transaction('sync_queue', 'readwrite');
                    t.objectStore('sync_queue').delete(item.temp_id).onsuccess = () => r();
                });

                if (res.ok) {
                    synced++;
                    if (item.notifId) {
                        let actionText = item.type === 'POST' ? 'Thêm mới' : (item.type === 'DELETE' ? 'Xóa' : 'Cập nhật');
                        let taskName = (item.payload && item.payload.title) ? ` "${item.payload.title}"` : '';
                        updateNotification(item.notifId, `Thành công: ${actionText} task${taskName} đã đồng bộ.`, "fas fa-check-double", "#10b981");
                    }
                } else {
                    if (item.notifId) {
                        updateNotification(item.notifId, `Lỗi đồng bộ: Server phản hồi ${res.status}`, "fas fa-exclamation-circle", "#ef4444");
                    }
                }
            } catch (err) {
                console.warn('[Sync] Dừng vòng đồng bộ để retry:', err);
                // Chỉ set offline nếu thực sự mất kết nối trình duyệt
                if (!navigator.onLine) setNetworkBadge(false);
                break;
            }
        }

        if (synced > 0) {
            addNotification(`Đã đồng bộ ${synced} tác vụ ngoại tuyến lên máy chủ.`, "fas fa-check-circle", "#10b981");
            if ('Notification' in window && Notification.permission === 'granted') {
                new Notification("Đã có kết nối Internet", {
                    body: `Dữ liệu ngoại tuyến (${synced} tác vụ) đã đồng bộ lên server.`,
                    icon: "/public/favicon_io/android-chrome-192x192.png",
                });
            }
            await fetchTasks();
        }
    } finally {
        _syncInFlight = false;
    }
};

// --- 2. GIAO DIỆN & TIỆN ÍCH ---

// Hộp thoại xác nhận tùy chỉnh (Premium Modal)
function showConfirm(title, message) {
    return new Promise((resolve) => {
        const modal = document.getElementById('confirm-modal');
        const titleEl = document.getElementById('modal-title');
        const messageEl = document.getElementById('modal-message');
        const confirmBtn = document.getElementById('modal-confirm');
        const cancelBtn = document.getElementById('modal-cancel');

        if (!modal || !titleEl || !messageEl || !confirmBtn || !cancelBtn) {
            // Fallback nếu DOM chưa sẵn sàng
            resolve(confirm(message));
            return;
        }

        titleEl.innerText = title;
        messageEl.innerText = message;
        modal.classList.add('show');

        const handleConfirm = () => {
            modal.classList.remove('show');
            cleanup();
            resolve(true);
        };

        const handleCancel = () => {
            modal.classList.remove('show');
            cleanup();
            resolve(false);
        };

        const cleanup = () => {
            confirmBtn.removeEventListener('click', handleConfirm);
            cancelBtn.removeEventListener('click', handleCancel);
        };

        confirmBtn.addEventListener('click', handleConfirm);
        cancelBtn.addEventListener('click', handleCancel);
        
        // Đóng khi click ra ngoài
        modal.onclick = (e) => {
            if (e.target === modal) handleCancel();
        };
    });
}

// Hiển thị badge — nhận tham số `effectivelyOnline` để override navigator.onLine
// trong trường hợp SW trả 503 hoặc fetch fail dù navigator báo online.
function setNetworkBadge(isOnline) {
    if (!networkStatus) return;
    if (isOnline) {
        networkStatus.className = 'status-indicator online';
        networkStatus.innerHTML = '<i class="fas fa-wifi"></i> Online';
    } else {
        networkStatus.className = 'status-indicator offline';
        networkStatus.innerHTML = '<i class="fas fa-plane"></i> Offline';
    }
}

function updateNetworkStatus() {
    const online = navigator.onLine;
    setNetworkBadge(online);
    if (online && db) {
        // Chạy đồng bộ MỘT luồng duy nhất để tránh race giữa SW và app.js
        // gây POST/PUT/DELETE bị duplicate hoặc kẹt giữa chừng:
        //   - Ưu tiên Background Sync (chạy được kể cả khi tab đóng).
        //   - Nếu trình duyệt không hỗ trợ SyncManager → fallback syncOfflineData().
        // fetchTasks() được gọi BÊN TRONG syncOfflineData() / handler SYNC_DONE
        // sau khi sync xong → tránh fetch race với queue replay.
        requestBackgroundSync().then(ok => {
            if (!ok) {
                syncOfflineData();
            } else {
                // Vẫn refresh UI ngay từ dữ liệu server hiện tại;
                // SW sẽ flush queue song song và bắn SYNC_DONE khi xong.
                fetchTasks();
            }
        });
    }
}

// Helper chung cho mọi mutation /api/tasks. Trả về:
//   { ok: true }                            khi server xác nhận thành công
//   { ok: false, networkFailed: true }      khi mất mạng / SW 503 / fetch throw
//   { ok: false, networkFailed: false, status, message }  khi server lỗi (4xx/5xx khác)
async function apiMutate(method, payload) {
    if (!navigator.onLine) return { ok: false, networkFailed: true };
    try {
        const res = await fetch(apiUrl, {
            method,
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        if (res.ok) return { ok: true };
        
        if (res.status === 401) {
            window.location.href = (typeof APP_BASE !== 'undefined' ? APP_BASE : '/') + 'login';
            return { ok: false, networkFailed: false };
        }

        if (res.status === 503) {
            setNetworkBadge(false);
            return { ok: false, networkFailed: true };
        }
        let msg = `Lỗi server (${res.status})`;
        try { const j = await res.json(); if (j.message) msg = j.message; } catch (_) {}
        return { ok: false, networkFailed: false, status: res.status, message: msg };
    } catch (err) {
        if (!navigator.onLine) setNetworkBadge(false);
        return { ok: false, networkFailed: true };
    }
}

// Lắng nghe message từ Service Worker (sau khi Background Sync hoàn tất)
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.addEventListener('message', (event) => {
        if (event.data && event.data.type === 'SYNC_DONE' && event.data.count > 0) {
            addNotification(
                `Service Worker đã đồng bộ ${event.data.count} tác vụ ngoại tuyến.`,
                'fas fa-check-circle', '#10b981'
            );
            fetchTasks();
        }
    });
}

window.addEventListener('online', updateNetworkStatus);
window.addEventListener('offline', updateNetworkStatus);

async function fetchTasks() {
    try {
        const res = await fetch(apiUrl);
        
        // Nếu Server báo 401 (Hết hạn session) -> Chuyển hướng về Login
        if (res.status === 401) {
            window.location.href = (typeof APP_BASE !== 'undefined' ? APP_BASE : '/') + 'login';
            return;
        }

        if (res.status === 503) {
            // SW báo offline thực sự
            setNetworkBadge(false);
            throw new Error('SW offline');
        }

        if (!res.ok) throw new Error('API Error: ' + res.status);

        const raw = await res.json();
        allTasks = raw.map(t => { const { temp, ...rest } = t; return rest; });
        renderTasks(allTasks);
        if (db) cacheTasksOffline(allTasks);
        
        // fetch thành công -> Chắc chắn là Online
        setNetworkBadge(true);
        clearOfflineNotifications(); // Dọn dẹp/cập nhật các thông báo offline cũ
    } catch (err) {
        // Chỉ set Offline nếu trình duyệt cũng báo mất mạng HOẶC đây là lỗi kết nối thực sự
        if (!navigator.onLine) {
            setNetworkBadge(false);
        }
        
        console.warn('Không thể lấy dữ liệu mới, đang dùng bản cache offline:', err);
        if (db) {
            allTasks = await getTasksOffline();
            renderTasks(allTasks);
        }
    }
}

function renderTasks(tasks) {
    taskList.innerHTML = '';
    
    // --- BỔ SUNG: CẬP NHẬT SỐ LIỆU THỐNG KÊ ĐỘNG LÊN GIAO DIỆN ---
    const todayStr = new Date().toLocaleDateString('en-CA');
    
    const todayCount = allTasks.filter(t => t.due_date === todayStr).length;
    const pendingCount = allTasks.filter(t => t.status !== 'completed').length;
    const completedCount = allTasks.filter(t => t.status === 'completed').length;
    const overdueCount = allTasks.filter(t => t.status !== 'completed' && t.due_date && t.due_date < todayStr).length;
    
    const totalCount = allTasks.length;
    const progressPercent = totalCount > 0 ? Math.round((completedCount / totalCount) * 100) : 0;
    
    if (document.getElementById('stat-today-count')) {
        document.getElementById('stat-today-count').innerText = todayCount;
        document.getElementById('stat-pending-count').innerText = pendingCount;
        document.getElementById('stat-completed-count').innerText = completedCount;
        document.getElementById('stat-overdue-count').innerText = overdueCount;
    }
    // -----------------------------------------------------------
    
    let displayTasks = tasks;
    
    // Áp dụng bộ lọc Sidebar
    if (sidebarMode === 'completed') {
        displayTasks = displayTasks.filter(t => t.status === 'completed');
    } else if (sidebarMode === 'today') {
        displayTasks = displayTasks.filter(t => t.status !== 'completed' && t.due_date === todayStr);
    } else if (sidebarMode === 'upcoming') {
        displayTasks = displayTasks.filter(t => t.status !== 'completed' && t.due_date && t.due_date > todayStr);
    }
    
    // Áp dụng bộ lọc ngày cụ thể (nếu có nhập)
    if (currentFilterDate) {
        displayTasks = displayTasks.filter(t => t.due_date === currentFilterDate);
    }

    // Áp dụng từ khoá tìm kiếm (case-insensitive, khớp title hoặc description) (C1)
    if (searchQuery) {
        const q = searchQuery.toLowerCase();
        displayTasks = displayTasks.filter(t =>
            (t.title || '').toLowerCase().includes(q) ||
            (t.description || '').toLowerCase().includes(q)
        );
    }
    
    // Thuật toán sắp xếp hiển thị:
    // 1. Việc chưa làm (pending) ưu tiên lên trước Việc đã xong (completed).
    // 2. Trong các việc cùng trạng thái, việc nào có ngày đến hạn (due_date) gần hơn sẽ lên trước.
    // 3. Các việc không có ngày đến hạn sẽ nằm sau việc có ngày, xếp theo việc nào mới tạo lên trước (ID giảm dần).
    displayTasks.sort((a, b) => {
        // Ưu tiên 1: Trạng thái (Pending trước, Completed sau)
        if (a.status !== b.status) return a.status === 'pending' ? -1 : 1;
        
        // Ưu tiên 2: Ngày đến hạn (Due Date)
        if (a.due_date && b.due_date) return new Date(a.due_date) - new Date(b.due_date);
        if (a.due_date && !b.due_date) return -1;
        if (!a.due_date && b.due_date) return 1;
        
        // Ưu tiên 3: Mới tạo lên trước (Theo ID)
        return b.id - a.id;
    });

    displayTasks.forEach((task, index) => {
        const li = document.createElement('li');
        li.className = `task-item ${task.status === 'completed' ? 'completed' : ''}`;
        li.style.animationDelay = `${index * 0.05}s`;
        li.dataset.id = task.id;
        li.dataset.temp = task.temp ? '1' : '0';
        li.dataset.dueDate = task.due_date || '';

        // Checkbox
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.className = 'task-checkbox';
        checkbox.dataset.action = 'toggle';
        if (task.status === 'completed') checkbox.checked = true;

        // Content
        const contentWrap = document.createElement('div');
        contentWrap.className = 'task-content';
        const titleSpan = document.createElement('span');
        titleSpan.className = 'task-title';
        titleSpan.textContent = task.title; // textContent => an toàn XSS
        contentWrap.appendChild(titleSpan);
        li.dataset.title = task.title;
        li.dataset.description = task.description || '';

        if (task.description) {
            const desc = document.createElement('div');
            desc.className = 'task-description';
            desc.textContent = task.description; // textContent giữ \n bằng white-space: pre-wrap
            contentWrap.appendChild(desc);
        }

        if (task.temp || task.due_date) {
            const badges = document.createElement('div');
            badges.className = 'task-badges';
            if (task.temp) {
                const b = document.createElement('span');
                b.className = 'badge badge-sync';
                b.innerHTML = '<i class="fas fa-sync fa-spin"></i> Chờ đồng bộ';
                badges.appendChild(b);
            }
            if (task.due_date) {
                const b = document.createElement('span');
                b.className = 'badge badge-date';
                const icon = document.createElement('i');
                icon.className = 'far fa-calendar-alt';
                b.appendChild(icon);
                b.append(' ' + task.due_date);
                badges.appendChild(b);
            }
            contentWrap.appendChild(badges);
        }

        // Action buttons
        const actions = document.createElement('div');
        actions.className = 'action-buttons';
        const editBtn = document.createElement('button');
        editBtn.className = 'edit-btn';
        editBtn.dataset.action = 'edit';
        editBtn.innerHTML = '<i class="fas fa-edit"></i>';
        const delBtn = document.createElement('button');
        delBtn.className = 'delete-btn';
        delBtn.dataset.action = 'delete';
        delBtn.innerHTML = '<i class="fas fa-trash"></i>';
        actions.appendChild(editBtn);
        actions.appendChild(delBtn);

        li.appendChild(checkbox);
        li.appendChild(contentWrap);
        li.appendChild(actions);
        taskList.appendChild(li);
    });
}

// Event delegation cho danh sách task (thay cho onclick inline)
taskList.addEventListener('click', (e) => {
    const actionEl = e.target.closest('[data-action]');
    if (!actionEl) return;
    const li = actionEl.closest('.task-item');
    if (!li) return;
    const id = Number(li.dataset.id);
    const isTemp = li.dataset.temp === '1';
    const action = actionEl.dataset.action;
    if (action === 'edit') {
        startEditTask(id, li.dataset.title || '', li.dataset.dueDate || '', isTemp, li.dataset.description || '');
    } else if (action === 'delete') {
        deleteTask(id, isTemp);
    }
});
taskList.addEventListener('change', (e) => {
    const cb = e.target.closest('input[data-action="toggle"]');
    if (!cb) return;
    const li = cb.closest('.task-item');
    if (!li) return;
    toggleTask(Number(li.dataset.id), cb.checked, li.dataset.temp === '1');
});

// Chuẩn bị sửa Task
function startEditTask(id, currentTitle, currentDate, isTemp, currentDescription = '') {
    if (isTemp) {
        addNotification("Vui lòng đợi mạng đồng bộ xong mới có thể sửa!", "fas fa-exclamation-triangle", "#f59e0b");
        return;
    }
    
    showConfirm("Xác nhận sửa", `Bạn có chắc chắn muốn chỉnh sửa công việc: "${currentTitle}"?`).then(confirmed => {
        if (!confirmed) return;
        
        editingTaskId = id;
        taskInput.value = currentTitle;
        if (taskDescription) taskDescription.value = currentDescription;
        taskDate.value = currentDate || getTodayStr();
        addBtn.innerHTML = '<i class="fas fa-save"></i>';
        addBtn.style.background = 'var(--warning)';
        
        // Hiện bảng nhập khi sửa
        taskInputPanel.classList.remove('hidden');
        taskInput.focus();
    });
}

// Logic Lưu Task (Chung cho cả Thêm và Sửa, xử lý cả Online lẫn Offline)
async function saveTask() {
    const title = taskInput.value.trim();
    const description = (taskDescription && taskDescription.value.trim()) || '';
    let due_date = taskDate.value;

    if (!due_date) due_date = getTodayStr();
    if (!title) return;

    if (editingTaskId) {
        const payload = { id: editingTaskId, title, description, due_date };
        const r = await apiMutate('PUT', payload);

        if (!r.ok && r.networkFailed) {
            const nid = addNotification(`Đang offline. Sửa task "${title}" được đưa vào hàng đợi.`, "fas fa-sync fa-spin", "#f97316");
            await addToSyncQueue({ type: 'PUT', payload, notifId: nid });
            const tx = db.transaction('tasks', 'readwrite');
            const store = tx.objectStore('tasks');
            store.get(editingTaskId).onsuccess = (e) => {
                let task = e.target.result;
                if(task) {
                    task.title = title;
                    task.description = description;
                    task.due_date = due_date;
                    task.temp = true; // Đánh dấu để hiện badge "Chờ đồng bộ"
                    store.put(task);
                    
                    // Cập nhật lại UI ngay lập tức khi offline
                    getTasksOffline().then(tasks => {
                        allTasks = tasks;
                        renderTasks(allTasks);
                    });
                }
            };
        } else if (!r.ok) {
            addNotification(r.message, 'fas fa-times-circle', '#f43f5e');
        }

        editingTaskId = null;
        addBtn.innerHTML = '<i class="fas fa-paper-plane"></i>';
        addBtn.style.background = 'var(--accent-gradient)';

    } else {
        const payload = { title, description, due_date };
        const r = await apiMutate('POST', payload);

        if (!r.ok && r.networkFailed) {
            const nid = addNotification(`Đang offline. Thêm task "${title}" được đưa vào hàng đợi.`, "fas fa-sync fa-spin", "#f97316");
            await addToSyncQueue({ type: 'POST', payload, notifId: nid });
            const tempTask = { id: Date.now(), title, description, due_date, status: 'pending', temp: true };
            const tx = db.transaction('tasks', 'readwrite');
            tx.objectStore('tasks').put(tempTask);
        } else if (!r.ok) {
            addNotification(r.message, 'fas fa-times-circle', '#f43f5e');
        }
    }

    taskInput.value = '';
    if (taskDescription) taskDescription.value = '';
    taskDate.value = getTodayStr();

    // Await để chắc chắn UI hiển thị dữ liệu server mới nhất (không bị kẹt badge "Chờ đồng bộ" từ IDB cũ).
    if (navigator.onLine) {
        await fetchTasks();
    } else {
        const tasks = await getTasksOffline();
        allTasks = tasks;
        renderTasks(allTasks);
    }

    // Ẩn bảng nhập sau khi lưu
    taskInputPanel.classList.add('hidden');
}

async function toggleTask(id, isChecked, isTemp) {
    if (isTemp) return; // Nếu đang chờ đồng bộ thì không cho click update
    const status = isChecked ? 'completed' : 'pending';
    const r = await apiMutate('PUT', { id, status });

    if (r.ok) {
        fetchTasks();
        return;
    }
    if (!r.networkFailed) {
        addNotification(r.message, 'fas fa-times-circle', '#f43f5e');
        return;
    }
    const nid = addNotification(`Đang offline. Cập nhật trạng thái task được đưa vào hàng đợi.`, "fas fa-sync fa-spin", "#f97316");
    await addToSyncQueue({ type: 'PUT', payload: { id, status }, notifId: nid });

    const tx = db.transaction('tasks', 'readwrite');
    const store = tx.objectStore('tasks');
    store.get(id).onsuccess = (e) => {
        let task = e.target.result;
        if (task) {
            task.status = status;
            store.put(task);
            getTasksOffline().then(tasks => {
                allTasks = tasks;
                renderTasks(allTasks);
            });
        }
    };
}

async function deleteTask(id, isTemp) {
    if (isTemp) return;
    
    const confirmed = await showConfirm("Xác nhận xóa", "Bạn có chắc chắn muốn xóa công việc này? Hành động này không thể hoàn tác.");
    if (!confirmed) return;
    const r = await apiMutate('DELETE', { id });

    if (r.ok) {
        fetchTasks();
        return;
    }
    if (!r.networkFailed) {
        addNotification(r.message, 'fas fa-times-circle', '#f43f5e');
        return;
    }
    const nid = addNotification(`Đang offline. Xóa task được đưa vào hàng đợi.`, "fas fa-sync fa-spin", "#f97316");
    await addToSyncQueue({ type: 'DELETE', payload: { id }, notifId: nid });

    const tx = db.transaction('tasks', 'readwrite');
    tx.objectStore('tasks').delete(id);
    getTasksOffline().then(tasks => {
        allTasks = tasks;
        renderTasks(allTasks);
    });
}

// Lắng nghe sự kiện Bộ lọc
filterDateInput.addEventListener('change', (e) => {
    currentFilterDate = e.target.value;
    renderTasks(allTasks);
});

clearFilterBtn.addEventListener('click', () => {
    currentFilterDate = '';
    filterDateInput.value = '';
    renderTasks(allTasks);
});

addBtn.addEventListener('click', saveTask);
taskInput.addEventListener('keypress', (e) => {
    if (e.key === 'Enter') saveTask();
});

// Toggle ẩn hiện bảng nhập
if (toggleInputBtn && taskInputPanel) {
    toggleInputBtn.addEventListener('click', () => {
        taskInputPanel.classList.toggle('hidden');
        if (!taskInputPanel.classList.contains('hidden')) {
            taskInput.focus();
        } else {
            // Nếu đang ẩn mà đang trong mode sửa thì reset
            if (editingTaskId) {
                editingTaskId = null;
                taskInput.value = '';
                if (taskDescription) taskDescription.value = '';
                taskDate.value = getTodayStr();
                addBtn.innerHTML = '<i class="fas fa-paper-plane"></i>';
                addBtn.style.background = ''; // reset color
            }
        }
    });
}

if (cancelTaskBtn && taskInputPanel) {
    cancelTaskBtn.addEventListener('click', () => {
        taskInputPanel.classList.add('hidden');
        if (editingTaskId) {
            editingTaskId = null;
            taskInput.value = '';
            if (taskDescription) taskDescription.value = '';
            taskDate.value = getTodayStr();
            addBtn.innerHTML = '<i class="fas fa-paper-plane"></i>';
            addBtn.style.background = '';
        }
    });
}

// Đồng bộ thông tin tên User đang đăng nhập
async function fetchUserInfo() {
    try {
        const fullUrl = window.location.origin + (typeof APP_BASE !== 'undefined' ? APP_BASE : '/') + 'api/user';
        const res = await fetch(fullUrl);
        if (res.ok) {
            const data = await res.json();
            if (data && data.name && document.getElementById('user-name-display')) {
                document.getElementById('user-name-display').innerText = data.name;
            }
        }
    } catch (err) {
        console.log('Offline: Không thể đồng bộ tên user.');
    }
}

// --- PWA: SETUP BAN ĐẦU ---
// 1. Xin quyền hiển thị Thông báo (Notification)
if ('Notification' in window && Notification.permission !== 'granted' && Notification.permission !== 'denied') {
    Notification.requestPermission();
}

// 2. Khởi chạy App & IndexedDB
initDB().then(() => {
    updateNetworkStatus();
    fetchUserInfo();
    fetchTasks();
});

// 3. Đăng ký Service Worker + Push Subscription (VAPID)
if ('serviceWorker' in navigator) {
    window.addEventListener('load', async () => {
        try {
            const reg = await navigator.serviceWorker.register('/sw.js');
            await setupPushSubscription(reg);
        } catch (err) {
            console.warn('[PWA] Đăng ký SW/Push thất bại:', err);
        }
    });
}

// Helper: chuyển VAPID public key base64url -> Uint8Array cho pushManager.subscribe()
function urlBase64ToUint8Array(b64u) {
    const padding = '='.repeat((4 - b64u.length % 4) % 4);
    const base64 = (b64u + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(base64);
    const arr = new Uint8Array(raw.length);
    for (let i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
    return arr;
}

async function setupPushSubscription(registration) {
    if (!('PushManager' in window)) return;
    if (Notification.permission !== 'granted') {
        // chưa cấp quyền thì bỏ qua, sẽ thử lại khi user bấm "Test push"
        return;
    }
    // Lấy VAPID public key từ server
    let publicKey;
    try {
        const fullUrl = window.location.origin + (typeof APP_BASE !== 'undefined' ? APP_BASE : '/') + 'api/push/public-key';
        const res = await fetch(fullUrl);
        if (!res.ok) return;
        const data = await res.json();
        publicKey = data.publicKey;
        if (!publicKey) return;
    } catch (_) { return; }

    // Đã có subscription rồi? So sánh applicationServerKey để re-subscribe khi key đổi.
    let sub = await registration.pushManager.getSubscription();
    if (sub) {
        // Đối chiếu key — nếu khác, huỷ và subscribe lại với key mới
        try {
            const opts = sub.options || {};
            const currentKey = opts.applicationServerKey
                ? btoa(String.fromCharCode(...new Uint8Array(opts.applicationServerKey)))
                      .replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
                : '';
            if (currentKey && currentKey !== publicKey) {
                await sub.unsubscribe();
                sub = null;
            }
        } catch (_) { /* ignore */ }
    }
    if (!sub) {
        sub = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(publicKey),
        });
    }

    // Gửi subscription lên server
    try {
        const fullUrl = window.location.origin + (typeof APP_BASE !== 'undefined' ? APP_BASE : '/') + 'api/push/subscribe';
        await fetch(fullUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(sub.toJSON()),
        });
    } catch (_) { /* offline cũng không sao, sẽ retry ở lần load sau */ }
}

// Gọi từ UI để gửi 1 push test thực sự từ server
async function sendServerPushTest() {
    // Xin quyền + đăng ký subscription nếu chưa có
    if ('Notification' in window && Notification.permission === 'default') {
        const perm = await Notification.requestPermission();
        if (perm !== 'granted') {
            alert('Bạn chưa cho phép hiển thị Thông báo.');
            return;
        }
    }
    if ('serviceWorker' in navigator) {
        const reg = await navigator.serviceWorker.ready;
        await setupPushSubscription(reg);
    }

    try {
        const fullUrl = window.location.origin + (typeof APP_BASE !== 'undefined' ? APP_BASE : '/') + 'api/push/test';
        const res = await fetch(fullUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                title: 'PWA Task Manager',
                body: 'Push thật từ server (VAPID) — đã đi qua FCM/Mozilla Push Service.',
            }),
        });
        const data = await res.json();
        if (!res.ok) {
            addNotification('Push thất bại: ' + (data.message || res.status), 'fas fa-times-circle', '#f43f5e');
        } else {
            addNotification(data.message || 'Đã gửi push.', 'fas fa-paper-plane', '#10b981');
        }
    } catch (err) {
        addNotification('Không gọi được /api/push/test (offline?).', 'fas fa-times-circle', '#f43f5e');
    }
}
window.sendServerPushTest = sendServerPushTest;

// 4. Lắng nghe sự kiện click chuông thông báo
const bellBtn = document.getElementById('notification-bell');
const notifDropdown = document.getElementById('notification-dropdown');
const clearNotifBtn = document.getElementById('clear-notif-btn');

if (bellBtn && notifDropdown) {
    bellBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        const isShowing = notifDropdown.classList.toggle('show');
        
        // Không tự động đánh dấu đã đọc khi mở, để user thấy cái nào mới
        // Chỉ đánh dấu đã đọc khi user nhấn nút "Đánh dấu đã đọc"
    });
    
    document.addEventListener('click', (e) => {
        if (!notifDropdown.contains(e.target) && e.target !== bellBtn && !bellBtn.contains(e.target)) {
            notifDropdown.classList.remove('show');
        }
    });
    
    clearNotifBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        // Đánh dấu tất cả là đã đọc thay vì xoá sạch (UX tốt hơn)
        appNotifications.forEach(n => n.read = true);
        saveNotifications();
        // addNotification("Đã đánh dấu tất cả thông báo là đã đọc.", "fas fa-check", "#10b981");
    });
}

renderNotifications();

// --- C1: SEARCH ---
const searchInput = document.getElementById('task-search');
if (searchInput) {
    let searchTimer;
    searchInput.addEventListener('input', (e) => {
        clearTimeout(searchTimer);
        // debounce 120ms để khỏi rerender liên tục khi user gõ
        searchTimer = setTimeout(() => {
            searchQuery = e.target.value.trim();
            renderTasks(allTasks);
        }, 120);
    });
}
// Khi xoá bộ lọc ngày cũng xoá luôn search để UX nhất quán
clearFilterBtn.addEventListener('click', () => {
    if (searchInput) searchInput.value = '';
    searchQuery = '';
});

// --- C5: CROSS-TAB SYNC qua BroadcastChannel ---
// Tab này thay đổi → các tab khác cùng origin cũng cập nhật ngay (không reload).
let notifChannel = null;
let themeChannel = null;
if ('BroadcastChannel' in window) {
    notifChannel = new BroadcastChannel('pwa-notifications');
    themeChannel = new BroadcastChannel('pwa-theme');

    notifChannel.addEventListener('message', (e) => {
        if (e.data && e.data.type === 'NOTIFS' && Array.isArray(e.data.list)) {
            appNotifications = e.data.list;
            renderNotifications();
        }
    });
    themeChannel.addEventListener('message', (e) => {
        if (e.data && e.data.type === 'THEME') applyTheme(e.data.theme);
    });
}

// Wrap saveNotifications gốc để broadcast cho tab khác sau khi lưu.
const _origSaveNotifs = saveNotifications;
saveNotifications = function () {
    _origSaveNotifs();
    if (notifChannel) notifChannel.postMessage({ type: 'NOTIFS', list: appNotifications });
};

// --- C3: DARK MODE ---
// Ưu tiên: lựa chọn lưu localStorage > prefers-color-scheme của OS
const themeToggle = document.getElementById('theme-toggle');
const THEME_KEY = 'pwa-theme';

function applyTheme(theme) {
    document.body.classList.toggle('dark', theme === 'dark');
    if (themeToggle) {
        const icon = themeToggle.querySelector('i');
        if (icon) icon.className = theme === 'dark' ? 'fas fa-sun' : 'fas fa-moon';
    }
    // Đổi cả meta theme-color cho thanh địa chỉ trên mobile
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', theme === 'dark' ? '#0f172a' : '#8b5cf6');
}

const savedTheme = localStorage.getItem(THEME_KEY);
const initialTheme = savedTheme ||
    (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
applyTheme(initialTheme);

if (themeToggle) {
    themeToggle.addEventListener('click', () => {
        const next = document.body.classList.contains('dark') ? 'light' : 'dark';
        localStorage.setItem(THEME_KEY, next);
        applyTheme(next);
        // Phát sự kiện qua BroadcastChannel để các tab khác cũng đổi theo
        if (themeChannel) themeChannel.postMessage({ type: 'THEME', theme: next });
    });
}
