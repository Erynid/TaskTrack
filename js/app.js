// Module Imports & Storage Keys
import taskProcessor, {
    TaskDataError,
    validateTask,
    validateTaskFormData,
    validateTaskTitle,
    validateTaskCourse,
    validateTaskDeadline,
    validateTaskPriority,
    validateTaskStatus,
    validateTaskUrl,
    validateTaskUrlLabel,
    validateTaskNotes,
    sanitizeInput,
    filterTasks,
    sortTasks,
    enrichTasks,
    getUniqueCourses,
    findTaskById,
    findTaskIndex,
    getTopUrgentTasks,
    calculateTaskStatistics,
    groupTasksByCourse,
    groupTasksByDate,
    parseTasksFromJSON
} from './taskProcessor.js?v=2';

const STORAGE_KEY_TASKS = 'tasktrack_agro_tasks';
const STORAGE_KEY_AUTH = 'tasktrack_agro_auth';
const STORAGE_KEY_NOTIF = 'tasktrack_agro_notif';
const STORAGE_KEY_THEME = 'tasktrack_theme';
const STORAGE_KEY_DENSITY = 'tasktrack_density';
const STORAGE_KEY_VIEW_MODE = 'tasktrack_view_mode';
const STORAGE_KEY_SOUND = 'tasktrack_sound_pref';

// SVG Icon Templates
const ICONS = {
    calendar: '<svg class="icon-svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>',
    clock: '<svg class="icon-svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>',
    flag: '<svg class="icon-svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path><line x1="4" y1="22" x2="4" y2="15"></line></svg>',
    check: '<svg class="icon-svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>',
    link: '<svg class="icon-svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>',
    arrowRight: '<svg class="icon-svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>',
    arrowLeft: '<svg class="icon-svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>',
    rotate: '<svg class="icon-svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="1 4 1 10 7 10"></polyline><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path></svg>',
    detail: '<svg class="icon-svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>',
    edit: '<svg class="icon-svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>',
    delete: '<svg class="icon-svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>',
    alertTriangle: '<svg class="icon-svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>'
};

// Default Task Data (Dikosongkan agar murni menggunakan data database)
const defaultTasks = [];

// State & Storage
const API_TASKS_URL = 'api/tasks.php';

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? (meta.getAttribute('content') || '') : '';
}

async function triggerAutoReminders() {
    // 1. Cek & Kirim Pengingat Otomatis via Telegram
    try {
        const resTg = await fetch('api/telegram.php?action=check_due_reminders', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            }
        });
        const dataTg = await resTg.json();
        if (dataTg.status === 'success' && dataTg.sent_count > 0) {
            console.log(`[TaskTrack Auto-Telegram] ${dataTg.sent_count} pengingat tugas otomatis dikirim ke Telegram.`);
        }
    } catch (e) {
        // Background fail-safe
    }

    // 2. Cek & Kirim Pengingat Otomatis via WhatsApp (Khusus Akun Pemilik)
    try {
        const resWa = await fetch('api/whatsapp.php?action=check_due_reminders', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            }
        });
        const dataWa = await resWa.json();
        if (dataWa.status === 'success' && dataWa.sent_count > 0) {
            console.log(`[TaskTrack Auto-WA] ${dataWa.sent_count} pengingat tugas otomatis dikirim ke WhatsApp.`);
        }
    } catch (e) {
        // Background fail-safe
    }

    // 3. Cek & Kirim Pengingat Otomatis via Discord Webhook
    try {
        const resDc = await fetch('api/discord.php?action=check_due_reminders', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            }
        });
        const dataDc = await resDc.json();
        if (dataDc.status === 'success' && dataDc.data?.sent_count > 0) {
            console.log(`[TaskTrack Auto-Discord] ${dataDc.data.sent_count} pengingat tugas otomatis dikirim ke Discord.`);
        }
    } catch (e) {
        // Background fail-safe
    }
}

let tasks = loadTasks();
let filterState = {
    course: 'all',
    search: '',
    sort: 'deadline-asc'
};

function normalizeDeadlineLocal(raw) {
    if (!raw) return '';
    const str = String(raw).trim();
    if (str.length === 10 || str.endsWith('00:00:00')) {
        return str.slice(0, 10) + 'T23:59';
    }
    return str.replace(' ', 'T').slice(0, 16);
}

function normalizeTaskFromApi(apiTask) {
    let deadline = normalizeDeadlineLocal(apiTask.due_date || apiTask.deadline || '');
    let status = apiTask.status || 'todo';
    if (status === 'in_progress') status = 'inprogress';

    return {
        id: String(apiTask.id),
        title: apiTask.title || '',
        course: apiTask.category_name || apiTask.course || 'Umum',
        category_id: apiTask.category_id || null,
        category_color: apiTask.category_color || apiTask.color_code || null,
        deadline: deadline,
        status: status,
        priority: (apiTask.priority || 'medium').toLowerCase(),
        lms_url: apiTask.lms_url || '',
        lms_label: apiTask.lms_label || (apiTask.lms_url ? 'LMS' : ''),
        instructions: apiTask.description || apiTask.instructions || ''
    };
}

async function fetchTasksFromAPI(queryParams = {}) {
    try {
        const url = new URL(API_TASKS_URL, window.location.href);
        Object.entries(queryParams).forEach(([k, v]) => {
            if (v !== null && v !== undefined && v !== '' && v !== 'all') {
                url.searchParams.set(k, v);
            }
        });

        const response = await fetch(url.toString(), {
            headers: { 'Accept': 'application/json' }
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        const json = await response.json();
        if (json.status === 'success' && Array.isArray(json.data)) {
            tasks = json.data.map(normalizeTaskFromApi);
            localStorage.setItem(STORAGE_KEY_TASKS, JSON.stringify(tasks));
            updateFilterOptions();
            renderBoard();
            renderListView();
            updateDashboard();
            renderCalendar();
            return tasks;
        }
    } catch (err) {
        console.warn('Gagal memuat tugas dari API, menggunakan penyimpanan lokal:', err);
    }
}

function loadTasks() {
    if (window.SERVER_INITIAL_TASKS && Array.isArray(window.SERVER_INITIAL_TASKS)) {
        return window.SERVER_INITIAL_TASKS.map(normalizeTaskFromApi);
    }
    const stored = localStorage.getItem(STORAGE_KEY_TASKS);
    if (stored) {
        return parseTasksFromJSON(stored, []);
    }
    return [];
}

function saveTasks() {
    localStorage.setItem(STORAGE_KEY_TASKS, JSON.stringify(tasks));
    updateFilterOptions(); // Perbarui opsi dropdown filter matkul
    renderBoard();         // Render ulang kartu Kanban
    renderListView();      // Render ulang tabel List View
    updateDashboard();     // Perbarui angka metrik di dashboard
    renderCalendar();      // Render ulang titik tugas di kalender
}

// DOM & Accessibility Helpers
function announce(message) {
    const announcer = document.getElementById('a11y-announcer');
    if (announcer) {
        announcer.textContent = '';
        setTimeout(() => { announcer.textContent = message; }, 50);
    }
}

function showToast(message, type = 'info', duration = 3000) {
    const container = document.getElementById('toast-container');
    if (!container) return;

    const toast = document.createElement('div');
    toast.className = `toast-message ${type === 'success' ? 'toast-success' : (type === 'danger' ? 'toast-danger' : '')}`;
    toast.textContent = message;

    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(10px)';
        toast.style.transition = 'all 0.2s ease';
        setTimeout(() => toast.remove(), 200);
    }, duration);
}

function showConfirmModal({
    title = 'Hapus Tugas',
    message = 'Apakah Anda yakin ingin menghapus data ini?',
    confirmText = 'Hapus',
    cancelText = 'Batal',
    danger = true
} = {}) {
    return new Promise((resolve) => {
        const modal = document.getElementById('confirm-modal');
        const titleEl = document.getElementById('confirm-dialog-title');
        const msgEl = document.getElementById('confirm-dialog-message');
        const confirmBtn = document.getElementById('btn-confirm-action');
        const cancelBtn = document.getElementById('btn-confirm-cancel');

        if (!modal || !confirmBtn || !cancelBtn) {
            resolve(window.confirm(message));
            return;
        }

        if (titleEl) titleEl.textContent = title;
        if (msgEl) msgEl.textContent = message;
        confirmBtn.textContent = confirmText;
        cancelBtn.textContent = cancelText;

        if (danger) {
            confirmBtn.className = 'btn-apple-danger';
        } else {
            confirmBtn.className = 'btn-apple-prominent';
        }

        let isHandled = false;

        const cleanup = () => {
            confirmBtn.removeEventListener('click', onConfirm);
            cancelBtn.removeEventListener('click', onCancel);
            modal.removeEventListener('cancel', onCancel);
            modal.removeEventListener('click', onBackdrop);
        };

        const closeDialog = () => {
            try {
                if (typeof modal.close === 'function') modal.close();
            } catch (_) {}
            modal.removeAttribute('open');
        };

        const onConfirm = () => {
            if (isHandled) return;
            isHandled = true;
            cleanup();
            closeDialog();
            resolve(true);
        };

        const onCancel = () => {
            if (isHandled) return;
            isHandled = true;
            cleanup();
            closeDialog();
            resolve(false);
        };

        const onBackdrop = (e) => {
            if (e.target === modal) {
                onCancel();
            }
        };

        confirmBtn.addEventListener('click', onConfirm);
        cancelBtn.addEventListener('click', onCancel);
        modal.addEventListener('cancel', (e) => {
            e.preventDefault();
            onCancel();
        });
        modal.addEventListener('click', onBackdrop);

        if (typeof modal.showModal === 'function') {
            try {
                modal.showModal();
            } catch (_) {
                modal.setAttribute('open', '');
            }
        } else {
            modal.setAttribute('open', '');
        }

        setTimeout(() => cancelBtn.focus(), 50);
    });
}

function escapeHtml(val) {
    if (val === null || val === undefined) return '';
    return String(val)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}
const safeStr = escapeHtml;

function safeUrl(url) {
    if (!url || typeof url !== 'string') return '';
    const clean = url.trim();
    if (/^https?:\/\//i.test(clean)) {
        return clean;
    }
    return '';
}

function formatDeadline(deadlineStr, status) {
    if (!deadlineStr) return { dateStr: 'Belum ditentukan', timeStr: 'Segera', isOverdue: false };

    const normalizedStr = normalizeDeadlineLocal(deadlineStr);
    const deadline = new Date(normalizedStr);
    const now = new Date();
    const diffMs = deadline - now;
    const diffHours = diffMs / (1000 * 60 * 60);

    const options = { month: 'short', day: 'numeric', year: 'numeric' };
    const dateStr = deadline.toLocaleDateString('en-US', options);

    if (status === 'done') {
        return { dateStr, timeStr: 'Selesai', isOverdue: false };
    }

    if (diffMs <= 0) {
        return { dateStr, timeStr: 'Tenggat Lewat', isOverdue: true };
    } else if (diffHours < 24) {
        const h = Math.max(1, Math.floor(diffHours));
        return { dateStr, timeStr: `Sisa ${h} Jam`, isOverdue: true };
    } else {
        const d = Math.round(diffHours / 24);
        return { dateStr, timeStr: `${d} days`, isOverdue: false };
    }
}

// Theme & Density Preferences
const AVAILABLE_THEMES = ['dark', 'light', 'ronova'];

const THEME_LABELS = {
    'dark': 'Dark Appearance',
    'light': 'Light Appearance',
    'ronova': 'Ronova (Genshin Impact)'
};

function initPreferences() {
    let savedTheme = localStorage.getItem(STORAGE_KEY_THEME) || 'dark';
    if (!AVAILABLE_THEMES.includes(savedTheme)) {
        savedTheme = 'dark';
    }
    const savedDensity = localStorage.getItem(STORAGE_KEY_DENSITY) || 'comfortable';
    const savedViewMode = localStorage.getItem(STORAGE_KEY_VIEW_MODE) || 'kanban';
    const savedSound = localStorage.getItem(STORAGE_KEY_SOUND) !== 'false';

    applyTheme(savedTheme);
    applyDensity(savedDensity);

    const themeSelect = document.getElementById('select-theme');
    if (themeSelect) themeSelect.value = savedTheme;

    const densitySelect = document.getElementById('select-density');
    if (densitySelect) densitySelect.value = savedDensity;

    const soundCheck = document.getElementById('check-enable-sound');
    if (soundCheck) soundCheck.checked = savedSound;

    if (savedViewMode === 'list') {
        activateListView();
    }
}

function applyTheme(themeName) {
    if (!AVAILABLE_THEMES.includes(themeName)) {
        themeName = 'dark';
    }
    document.documentElement.setAttribute('data-theme', themeName);
    localStorage.setItem(STORAGE_KEY_THEME, themeName);

    const themeSelect = document.getElementById('select-theme');
    if (themeSelect && themeSelect.value !== themeName) {
        themeSelect.value = themeName;
    }

    const themeToggleBtn = document.getElementById('btn-theme-toggle');
    if (themeToggleBtn) {
        const currentIndex = AVAILABLE_THEMES.indexOf(themeName);
        const nextTheme = AVAILABLE_THEMES[(currentIndex + 1) % AVAILABLE_THEMES.length];
        const nextName = THEME_LABELS[nextTheme] || nextTheme;
        themeToggleBtn.setAttribute('title', `Ganti ke tema ${nextName}`);
        themeToggleBtn.setAttribute('aria-label', `Ganti ke tema ${nextName}`);
    }
}

function cycleTheme() {
    const current = localStorage.getItem(STORAGE_KEY_THEME) || 'dark';
    const currentIndex = AVAILABLE_THEMES.indexOf(current);
    const nextTheme = AVAILABLE_THEMES[(currentIndex + 1) % AVAILABLE_THEMES.length];
    applyTheme(nextTheme);

    const themeSelect = document.getElementById('select-theme');
    if (themeSelect) themeSelect.value = nextTheme;

    const themeLabel = THEME_LABELS[nextTheme] || nextTheme;
    announce(`Tema diubah menjadi ${themeLabel}`);
}

function applyDensity(densityName) {
    const valid = densityName === 'compact' ? 'compact' : 'comfortable';
    document.documentElement.setAttribute('data-density', valid);
    localStorage.setItem(STORAGE_KEY_DENSITY, valid);

    const densitySelect = document.getElementById('select-density');
    if (densitySelect && densitySelect.value !== valid) {
        densitySelect.value = valid;
    }

    const btnComfortable = document.getElementById('btn-density-comfortable');
    const btnCompact = document.getElementById('btn-density-compact');
    if (btnComfortable && btnCompact) {
        if (valid === 'compact') {
            btnCompact.classList.add('active');
            btnCompact.setAttribute('aria-pressed', 'true');
            btnComfortable.classList.remove('active');
            btnComfortable.setAttribute('aria-pressed', 'false');
        } else {
            btnComfortable.classList.add('active');
            btnComfortable.setAttribute('aria-pressed', 'true');
            btnCompact.classList.remove('active');
            btnCompact.setAttribute('aria-pressed', 'false');
        }
    }
}

// Ronova Chibi Interaction ("Nyempil" di Luar Grid Samping Angka 3)
function initRonovaChibi() {
    const chibi = document.getElementById('ronova-chibi-peeker');
    const bubble = document.getElementById('ronova-chibi-bubble');
    if (!chibi || !bubble) return;

    const voiceLines = [
        "Semangat nugasnya! ✦",
        "Jangan tunda ya, nanti menumpuk! ✦",
        "Aku mencatat semua tenggatmu... ✦",
        "Tugasmu sedang kupantau~ ✦",
        "Satu tugas selesai, satu beban terangkat! ✦",
        "Ruler of Death percaya padamu! ✦"
    ];

    let lineIndex = 0;
    let timer = null;

    const triggerReaction = () => {
        lineIndex = (lineIndex + 1) % voiceLines.length;
        const textSpan = bubble.querySelector('span');
        if (textSpan) textSpan.textContent = voiceLines[lineIndex];

        bubble.classList.add('show-bubble');
        chibi.classList.remove('chibi-bounce');
        void chibi.offsetWidth;
        chibi.classList.add('chibi-bounce');

        if (timer) clearTimeout(timer);
        timer = setTimeout(() => {
            bubble.classList.remove('show-bubble');
        }, 3000);
    };

    chibi.addEventListener('click', triggerReaction);
    chibi.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            triggerReaction();
        }
    });
}

// Filter, Search & Sorting
function getProcessedTasks() {
    const filtered = filterTasks(tasks, {
        course: filterState.course,
        search: filterState.search
    });

    const [sortField, sortOrder] = filterState.sort.split('-');
    return sortTasks(filtered, sortField, sortOrder);
}

function initFilterAndSortControls() {
    const searchInput = document.getElementById('search-task-input');
    const filterSelect = document.getElementById('filter-course-select');
    const sortSelect = document.getElementById('sort-task-select');
    const filterBtn = document.getElementById('btn-filter-toggle');
    const filterPopover = document.getElementById('filter-popover');
    const filterCurrentLabel = document.getElementById('filter-current-label');

    if (searchInput) {
        searchInput.addEventListener('input', (e) => {
            filterState.search = e.target.value.toLowerCase().trim();
            listPagination.page = 1;
            renderBoard();
            renderListView();
        });
    }

    if (filterBtn && filterPopover) {
        filterBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = filterPopover.classList.toggle('show');
            filterBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });

        document.addEventListener('click', (e) => {
            if (!filterPopover.contains(e.target) && e.target !== filterBtn) {
                filterPopover.classList.remove('show');
                filterBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    if (filterSelect) {
        filterSelect.addEventListener('change', () => {
            filterState.course = filterSelect.value;
            listPagination.page = 1;
            if (filterCurrentLabel) {
                filterCurrentLabel.textContent = filterSelect.value === 'all' ? 'Filter' : filterSelect.value;
            }
            renderBoard();
            renderListView();
            if (filterPopover) filterPopover.classList.remove('show');
            announce(`Filter diterapkan: ${filterSelect.value}`);
        });
    }

    if (sortSelect) {
        sortSelect.addEventListener('change', () => {
            filterState.sort = sortSelect.value;
            renderBoard();
            renderListView();
            announce(`Urutan tugas diubah berdasarkan ${sortSelect.options[sortSelect.selectedIndex].text}`);
        });
    }
}

function updateFilterOptions() {
    const filterSelect = document.getElementById('filter-course-select');
    if (!filterSelect) return;

    const current = filterSelect.value || 'all';
    const courses = getUniqueCourses(tasks);

    filterSelect.innerHTML = '<option value="all">Semua Kategori</option>';
    courses.forEach(c => {
        const opt = document.createElement('option');
        opt.value = c;
        opt.textContent = c;
        if (c === current) opt.selected = true;
        filterSelect.appendChild(opt);
    });

    const datalist = document.getElementById('course-suggestions');
    if (datalist) {
        datalist.innerHTML = courses.map(c => `<option value="${escapeHtml(c)}">`).join('');
    }
}

// Task Detail & Summary
const detailModal = document.getElementById('task-detail-modal');
const closeDetailModalBtn = document.getElementById('btn-close-detail-modal');
const closeDetailSecondaryBtn = document.getElementById('btn-close-detail-secondary');
const copyDetailNotesBtn = document.getElementById('btn-copy-detail-notes');
const editFromDetailBtn = document.getElementById('btn-edit-from-detail');
const deleteFromDetailBtn = document.getElementById('btn-delete-from-detail');
let activeDetailTaskId = null; // Menyimpan ID tugas yang sedang aktif dibuka pada modal detail

function openDetailModal(taskId) {
    const task = findTaskById(tasks, taskId);
    if (!task || !detailModal) return;

    activeDetailTaskId = taskId;
    const timeInfo = formatDeadline(task.deadline, task.status);

    const titleEl = document.getElementById('detail-task-title');
    const courseEl = document.getElementById('detail-course-name');
    const dateEl = document.getElementById('detail-deadline-date');
    const countEl = document.getElementById('detail-countdown');
    const prioEl = document.getElementById('detail-priority-badge');
    const statusEl = document.getElementById('detail-status-badge');
    const lmsEl = document.getElementById('detail-lms-slot');
    const notesEl = document.getElementById('detail-instructions-box');
    const actionsContainer = document.getElementById('detail-status-actions-container');

    if (titleEl) titleEl.textContent = task.title;
    if (courseEl) courseEl.textContent = task.course;
    if (dateEl) dateEl.textContent = timeInfo.dateStr;
    if (countEl) {
        countEl.textContent = timeInfo.timeStr;
        countEl.style.color = timeInfo.isOverdue && task.status !== 'done' ? '#f87171' : 'var(--accent-yellow)';
    }

    if (prioEl) {
        const p = (task.priority || 'medium').toLowerCase();
        prioEl.innerHTML = `<span class="priority-badge priority-${p}">${ICONS.flag} <span>${p.toUpperCase()}</span></span>`;
    }

    if (statusEl) {
        const stLabels = { todo: 'Planned', inprogress: 'In progress', done: 'Completed', overdue: 'Overdue / < 24h' };
        statusEl.innerHTML = `<span class="col-count" style="font-size: 0.8rem; padding: 0.25rem 0.65rem;">${stLabels[task.status] || task.status}</span>`;
    }

    if (lmsEl) {
        const validLmsUrl = safeUrl(task.lms_url);
        if (validLmsUrl) {
            lmsEl.innerHTML = `<a href="${escapeHtml(validLmsUrl)}" target="_blank" rel="noopener noreferrer" class="btn-lms-link">${ICONS.link} <span>${escapeHtml(task.lms_label || 'Buka Link')}</span></a>`;
        } else {
            lmsEl.innerHTML = '<span style="color: var(--text-muted); font-size: 0.8rem;">Tidak ada tautan</span>';
        }
    }

    if (notesEl) {
        notesEl.textContent = task.instructions || 'Tidak ada catatan atau instruksi tambahan pada tugas ini.';
    }

    if (actionsContainer) {
        const statuses = [
            { id: 'todo', label: 'Planned' },
            { id: 'inprogress', label: 'In progress' },
            { id: 'done', label: 'Completed' },
            { id: 'overdue', label: 'Overdue / < 24h' }
        ];

        actionsContainer.innerHTML = statuses.map(s => `
            <button type="button" class="btn-status-pill ${task.status === s.id ? 'active' : ''}" data-status="${s.id}">
                ${task.status === s.id ? ICONS.check : ''}
                <span>${s.label}</span>
            </button>
        `).join('');

        actionsContainer.querySelectorAll('.btn-status-pill').forEach(btn => {
            btn.addEventListener('click', () => {
                const targetStatus = btn.getAttribute('data-status');
                updateTaskStatus(taskId, targetStatus);
                openDetailModal(taskId); // Render ulang modal agar tombol aktif berpindah
            });
        });
    }

    if (typeof detailModal.showModal === 'function') {
        detailModal.showModal();
    } else {
        detailModal.setAttribute('open', '');
    }

    announce(`Membuka rincian tugas "${task.title}"`);
}

function closeDetailModal() {
    if (!detailModal) return;
    if (typeof detailModal.close === 'function') detailModal.close();
    else detailModal.removeAttribute('open');
    activeDetailTaskId = null;
}

async function updateTaskStatus(taskId, newStatus) {
    const task = findTaskById(tasks, taskId);
    if (!task) return;
    task.status = newStatus;
    saveTasks(); // Simpan dan perbarui tampilan kanban
    announce(`Status tugas "${task.title}" diperbarui ke ${newStatus}`);

    try {
        const apiStatus = newStatus === 'inprogress' ? 'in_progress' : newStatus;
        await fetch(`${API_TASKS_URL}?id=${encodeURIComponent(taskId)}`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            },
            body: JSON.stringify({ status: apiStatus })
        });
    } catch (err) {
        console.warn('Gagal sync status ke server:', err);
    }
}

const summaryModal = document.getElementById('summary-modal');
const quickSummaryBtn = document.getElementById('btn-quick-summary');
const closeSummaryBtn = document.getElementById('btn-close-summary-modal');
const closeSummaryBottomBtn = document.getElementById('btn-close-summary-bottom');

function openSummaryModal() {
    if (!summaryModal) return;

    const stats = calculateTaskStatistics(tasks);
    const courseGroups = groupTasksByCourse(tasks);

    const sumTotal = document.getElementById('sum-total-tasks');
    const sumDone = document.getElementById('sum-completed-tasks');
    const sumRate = document.getElementById('sum-rate-tasks');
    const breakdownContainer = document.getElementById('summary-course-breakdown');

    if (sumTotal) sumTotal.textContent = stats.total;
    if (sumDone) sumDone.textContent = stats.completedCount;
    if (sumRate) sumRate.textContent = `${stats.completionRate}%`;

    if (breakdownContainer) {
        if (courseGroups.length === 0) {
            breakdownContainer.innerHTML = '<p style="color: var(--text-muted); font-size: 0.8rem;">Belum ada data tugas terdaftar.</p>';
        } else {
            breakdownContainer.innerHTML = courseGroups.map(cg => `
                <div class="course-progress-row">
                    <div class="course-progress-header">
                        <span style="color: var(--text-main);">${escapeHtml(cg.course)}</span>
                        <span style="color: var(--text-muted); font-size: 0.75rem;">${cg.done}/${cg.total} Selesai (${cg.completionRate}%)</span>
                    </div>
                    <div class="course-progress-bar-bg">
                        <div class="course-progress-bar-fill" style="width: ${cg.completionRate}%;"></div>
                    </div>
                </div>
            `).join('');
        }
    }

    if (typeof summaryModal.showModal === 'function') summaryModal.showModal();
    else summaryModal.setAttribute('open', '');

    announce('Modal ringkasan dan analitik tugas dibuka');
}

function closeSummaryModal() {
    if (!summaryModal) return;
    if (typeof summaryModal.close === 'function') summaryModal.close();
    else summaryModal.removeAttribute('open');
}

// Kanban Board Rendering
const dropzones = {
    todo: document.getElementById('dropzone-todo'),
    inprogress: document.getElementById('dropzone-inprogress'),
    done: document.getElementById('dropzone-done'),
    overdue: document.getElementById('dropzone-overdue')
};

const counters = {
    todo: document.getElementById('count-todo'),
    inprogress: document.getElementById('count-inprogress'),
    done: document.getElementById('count-done'),
    overdue: document.getElementById('count-overdue')
};

function renderBoard() {
    Object.values(dropzones).forEach(z => { if (z) z.innerHTML = ''; });

    const sortedTasks = getProcessedTasks();
    const counts = { todo: 0, inprogress: 0, done: 0, overdue: 0 };

    sortedTasks.forEach(task => {
        const targetStatus = task.status || 'todo';
        counts[targetStatus] = (counts[targetStatus] || 0) + 1;

        const timeInfo = formatDeadline(task.deadline, task.status);

        const card = document.createElement('article');
        card.className = 'task-card';
        card.id = task.id;
        card.draggable = true;
        card.setAttribute('role', 'listitem');
        card.setAttribute('aria-labelledby', `title-${task.id}`);
        card.setAttribute('tabindex', '0');

        if (timeInfo.isOverdue && task.status !== 'done') {
            card.style.borderLeft = '3px solid var(--status-urgent, #f43f5e)';
        }

        let priorityBadgeClass = 'priority-med';
        let priorityBadgeLabel = 'Medium';
        let priorityIconSvg = ICONS.flag;
        const priorityVal = (task.priority || 'medium').toLowerCase();

        if (task.status === 'done') {
            priorityBadgeClass = 'priority-done';
            priorityBadgeLabel = 'Done';
            priorityIconSvg = ICONS.check;
        } else if (priorityVal === 'high' || timeInfo.isOverdue) {
            priorityBadgeClass = 'priority-high';
            priorityBadgeLabel = 'High';
        } else if (priorityVal === 'low') {
            priorityBadgeClass = 'priority-low';
            priorityBadgeLabel = 'Low';
        }

        let lmsButtonHtml = '';
        const validTaskUrl = safeUrl(task.lms_url);
        if (validTaskUrl) {
            const label = escapeHtml((task.lms_label || 'LMS').replace(/[^\x20-\x7E]/g, '').trim());
            const isUrgentLink = timeInfo.isOverdue && task.status !== 'done';
            lmsButtonHtml = `
                <a href="${escapeHtml(validTaskUrl)}" target="_blank" rel="noopener noreferrer" 
                   class="btn-lms-link ${isUrgentLink ? 'btn-lms-urgent' : ''}" 
                   aria-label="Buka pengumpulan untuk ${escapeHtml(task.title)}">
                    ${ICONS.link}
                    <span>${label}</span>
                </a>
            `;
        }

        let moveButtons = '';
        if (task.status === 'todo') {
            moveButtons = `<button type="button" class="btn-action btn-move" data-id="${task.id}" data-next="inprogress" title="Pindah ke In progress" aria-label="Pindah ke In progress">${ICONS.arrowRight}</button>`;
        } else if (task.status === 'inprogress') {
            moveButtons = `
                <button type="button" class="btn-action btn-move" data-id="${task.id}" data-next="todo" title="Kembalikan ke Planned" aria-label="Kembalikan ke Planned">${ICONS.arrowLeft}</button>
                <button type="button" class="btn-action btn-move" data-id="${task.id}" data-next="done" title="Pindah ke Completed" aria-label="Pindah ke Completed">${ICONS.check}</button>
            `;
        } else if (task.status === 'overdue') {
            moveButtons = `
                <button type="button" class="btn-action btn-move" data-id="${task.id}" data-next="inprogress" title="Kerjakan Sekarang" aria-label="Pindah ke In progress">${ICONS.arrowRight}</button>
                <button type="button" class="btn-action btn-move" data-id="${task.id}" data-next="done" title="Tandai Selesai" aria-label="Tandai Selesai">${ICONS.check}</button>
            `;
        } else if (task.status === 'done') {
            moveButtons = `<button type="button" class="btn-action btn-move" data-id="${task.id}" data-next="inprogress" title="Buka Kembali" aria-label="Buka kembali">${ICONS.rotate}</button>`;
        }

        card.innerHTML = `
            <h3 class="task-card-title" id="title-${task.id}" style="cursor: pointer;" title="Klik untuk rincian tugas">${escapeHtml(task.title)}</h3>
            <div class="task-card-meta">
                <span class="meta-item">${ICONS.calendar} <span>${timeInfo.dateStr}</span></span>
                <span class="meta-item ${timeInfo.isOverdue && task.status !== 'done' ? 'meta-urgent' : ''}">${ICONS.clock} <span>${timeInfo.timeStr}</span></span>
            </div>
            <p class="task-course-subtitle">${escapeHtml(task.course)}</p>
            ${task.instructions ? `<p class="task-instructions-preview" title="${escapeHtml(task.instructions)}">${escapeHtml(task.instructions)}</p>` : ''}
            <div class="task-card-footer">
                <div style="display: flex; align-items: center; gap: 0.55rem;">
                    <span class="priority-badge ${priorityBadgeClass}">${priorityIconSvg} <span>${priorityBadgeLabel}</span></span>
                    ${lmsButtonHtml}
                </div>
                <div class="task-actions">
                    ${moveButtons}
                    <button type="button" class="btn-action btn-detail" data-id="${task.id}" title="Lihat Rincian Tugas" aria-label="Lihat rincian tugas">${ICONS.detail}</button>
                    <button type="button" class="btn-action btn-edit" data-id="${task.id}" title="Edit Tugas" aria-label="Edit tugas">${ICONS.edit}</button>
                    <button type="button" class="btn-action btn-delete" data-id="${task.id}" title="Hapus Tugas" aria-label="Hapus tugas">${ICONS.delete}</button>
                </div>
            </div>
        `;

        const titleHeader = card.querySelector('.task-card-title');
        if (titleHeader) {
            titleHeader.addEventListener('click', () => openDetailModal(task.id));
        }

        setupDragAndDrop(card, task.id);

        if (dropzones[targetStatus]) {
            dropzones[targetStatus].appendChild(card);
        }
    });

    if (counters.todo) counters.todo.textContent = counts.todo;
    if (counters.inprogress) counters.inprogress.textContent = counts.inprogress;
    if (counters.done) counters.done.textContent = counts.done;
    if (counters.overdue) counters.overdue.textContent = counts.overdue;

    Object.entries(dropzones).forEach(([key, zone]) => {
        if (zone && zone.children.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'empty-column-notice';
            empty.textContent = 'Belum ada tugas di kolom ini.';
            zone.appendChild(empty);
        }
    });

    attachCardActionListeners();
}

// List View Rendering & Pagination
let listPagination = { page: 1, limit: 5 };

function renderListView() {
    const rowsContainer = document.getElementById('list-view-rows');
    if (!rowsContainer) return;

    const sortedTasks = getProcessedTasks();

    if (sortedTasks.length === 0) {
        rowsContainer.innerHTML = '<div class="empty-column-notice">Tidak ada tugas yang sesuai dengan pencarian atau filter.</div>';
        const oldBar = document.getElementById('list-view-pagination');
        if (oldBar) oldBar.remove();
        return;
    }

    const totalRecords = sortedTasks.length;
    const totalPages = Math.ceil(totalRecords / listPagination.limit) || 1;
    if (listPagination.page > totalPages) listPagination.page = totalPages;
    if (listPagination.page < 1) listPagination.page = 1;

    const startIndex = (listPagination.page - 1) * listPagination.limit;
    const pageTasks = sortedTasks.slice(startIndex, startIndex + listPagination.limit);

    rowsContainer.innerHTML = pageTasks.map(t => {
        const timeInfo = formatDeadline(t.deadline, t.status);
        const validListUrl = safeUrl(t.lms_url);
        const lmsPill = validListUrl ?
            `<a href="${escapeHtml(validListUrl)}" target="_blank" rel="noopener noreferrer" class="btn-lms-link">${ICONS.link} <span>${escapeHtml(t.lms_label || 'LMS')}</span></a>` :
            `<span style="color: var(--text-muted); font-size: 0.75rem;">-</span>`;

        return `
            <div class="task-list-row">
                <div>
                    <div class="list-title" style="cursor: pointer;" onclick="window.openDetailDirect('${t.id}')">${escapeHtml(t.title)}</div>
                    <span style="font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase;">${escapeHtml(t.status)}</span>
                </div>
                <div style="font-size: 0.85rem; color: var(--text-secondary);">${escapeHtml(t.course)}</div>
                <div style="font-size: 0.8rem; color: var(--text-muted);">${timeInfo.dateStr} (${timeInfo.timeStr})</div>
                <div><span class="priority-badge priority-${t.priority || 'med'}">${ICONS.flag} <span>${escapeHtml(t.priority || 'Medium')}</span></span></div>
                <div>${lmsPill}</div>
                <div style="text-align: right; display: flex; justify-content: flex-end; gap: 0.4rem;">
                    <button type="button" class="btn-action btn-detail" data-id="${t.id}" title="Lihat Rincian">${ICONS.detail}</button>
                    <button type="button" class="btn-action btn-edit" data-id="${t.id}" title="Edit">${ICONS.edit}</button>
                    <button type="button" class="btn-action btn-delete" data-id="${t.id}" title="Hapus">${ICONS.delete}</button>
                </div>
            </div>
        `;
    }).join('');

    rowsContainer.querySelectorAll('.btn-detail').forEach(btn => {
        btn.addEventListener('click', () => openDetailModal(btn.getAttribute('data-id')));
    });
    rowsContainer.querySelectorAll('.btn-edit').forEach(btn => {
        btn.addEventListener('click', () => editTask(btn.getAttribute('data-id')));
    });
    rowsContainer.querySelectorAll('.btn-delete').forEach(btn => {
        btn.addEventListener('click', () => deleteTask(btn.getAttribute('data-id')));
    });

    let paginationBar = document.getElementById('list-view-pagination');
    if (!paginationBar) {
        paginationBar = document.createElement('div');
        paginationBar.id = 'list-view-pagination';
        paginationBar.className = 'apple-pagination-bar';
        rowsContainer.parentNode.appendChild(paginationBar);
    }

    const endDisplay = Math.min(startIndex + listPagination.limit, totalRecords);
    paginationBar.innerHTML = `
        <div class="pagination-info">Menampilkan ${startIndex + 1}&ndash;${endDisplay} dari ${totalRecords} tugas</div>
        <div class="pagination-controls">
            <button type="button" class="btn-pagination-nav" id="btn-page-prev" ${listPagination.page <= 1 ? 'disabled' : ''}>
                &larr; Sebelumnya
            </button>
            <span class="pagination-indicator">Halaman ${listPagination.page} / ${totalPages}</span>
            <button type="button" class="btn-pagination-nav" id="btn-page-next" ${listPagination.page >= totalPages ? 'disabled' : ''}>
                Berikutnya &rarr;
            </button>
        </div>
    `;

    const prevBtn = document.getElementById('btn-page-prev');
    const nextBtn = document.getElementById('btn-page-next');
    if (prevBtn) prevBtn.addEventListener('click', () => {
        if (listPagination.page > 1) {
            listPagination.page--;
            renderListView();
        }
    });
    if (nextBtn) nextBtn.addEventListener('click', () => {
        if (listPagination.page < totalPages) {
            listPagination.page++;
            renderListView();
        }
    });
}

window.openDetailDirect = function (id) {
    openDetailModal(id);
};

// Native Drag & Drop
let draggedTaskId = null; // Menyimpan ID kartu yang sedang di-drag

function setupDragAndDrop(cardElement, taskId) {
    cardElement.addEventListener('dragstart', (e) => {
        draggedTaskId = taskId;
        cardElement.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', taskId);
    });

    cardElement.addEventListener('dragend', () => {
        cardElement.classList.remove('dragging');
        draggedTaskId = null;
        document.querySelectorAll('.column-dropzone').forEach(z => z.classList.remove('dragover'));
    });
}

function initDropzones() {
    Object.entries(dropzones).forEach(([statusKey, zone]) => {
        if (!zone) return;

        zone.addEventListener('dragover', (e) => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            zone.classList.add('dragover');
        });

        zone.addEventListener('dragleave', (e) => {
            if (!zone.contains(e.relatedTarget)) {
                zone.classList.remove('dragover');
            }
        });

        zone.addEventListener('drop', (e) => {
            e.preventDefault();
            zone.classList.remove('dragover');
            const id = e.dataTransfer.getData('text/plain') || draggedTaskId;
            if (!id) return;

            const taskIndex = findTaskIndex(tasks, id);
            if (taskIndex > -1 && tasks[taskIndex].status !== statusKey) {
                updateTaskStatus(id, statusKey);
            }
        });
    });
}

function attachCardActionListeners() {
    document.querySelectorAll('.btn-move').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.getAttribute('data-id');
            const nextStatus = btn.getAttribute('data-next');
            if (id && nextStatus) {
                updateTaskStatus(id, nextStatus);
            }
        });
    });

    document.querySelectorAll('.btn-detail').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.getAttribute('data-id');
            openDetailModal(id);
        });
    });

    document.querySelectorAll('.btn-edit').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.getAttribute('data-id');
            editTask(id);
        });
    });

    document.querySelectorAll('.btn-delete').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.getAttribute('data-id');
            deleteTask(id);
        });
    });
}

// Task Form & Validation

const FIELD_MAP = {
    title: { inputId: 'input-judul', errorId: 'error-judul' },
    course: { inputId: 'input-matkul', errorId: 'error-matkul' },
    deadline: { inputId: 'input-deadline', errorId: 'error-deadline' },
    priority: { inputId: 'input-priority', errorId: 'error-priority' },
    status: { inputId: 'input-status', errorId: 'error-status' },
    lms_url: { inputId: 'input-url', errorId: 'error-url' },
    lms_label: { inputId: 'input-url-label', errorId: 'error-url-label' },
    instructions: { inputId: 'input-notes', errorId: 'error-notes' }
};

function showFieldError(fieldKey, message) {
    const map = FIELD_MAP[fieldKey];
    if (!map) return;
    const input = document.getElementById(map.inputId);
    const errorEl = document.getElementById(map.errorId);
    if (input) input.setAttribute('aria-invalid', 'true');
    if (errorEl) {
        errorEl.innerHTML = `${ICONS.alertTriangle} <span>${escapeHtml(message)}</span>`;
        errorEl.classList.add('show');
    }
}

function clearFieldError(fieldKey) {
    const map = FIELD_MAP[fieldKey];
    if (!map) return;
    const input = document.getElementById(map.inputId);
    const errorEl = document.getElementById(map.errorId);
    if (input) input.setAttribute('aria-invalid', 'false');
    if (errorEl) {
        errorEl.innerHTML = '';
        errorEl.classList.remove('show');
    }
}

function clearAllFieldErrors() {
    Object.keys(FIELD_MAP).forEach(key => clearFieldError(key));
}

function showErrorSummary(errors) {
    const summaryEl = document.getElementById('form-error-summary');
    const listEl = document.getElementById('error-summary-list');
    if (!summaryEl || !listEl) return;

    listEl.innerHTML = '';
    Object.entries(errors).forEach(([key, message]) => {
        const map = FIELD_MAP[key];
        const li = document.createElement('li');
        if (map) {
            const a = document.createElement('a');
            a.href = `#${map.inputId}`;
            a.textContent = message;
            a.addEventListener('click', (e) => {
                e.preventDefault();
                const input = document.getElementById(map.inputId);
                if (input) input.focus();
            });
            li.appendChild(a);
        } else {
            li.textContent = message;
        }
        listEl.appendChild(li);
    });

    summaryEl.removeAttribute('hidden');
    summaryEl.focus();
}

function hideErrorSummary() {
    const summaryEl = document.getElementById('form-error-summary');
    if (summaryEl) summaryEl.setAttribute('hidden', '');
}

function collectFormData(isNew) {
    const editId = document.getElementById('task-id').value;
    return {
        id: editId || ('task-' + Date.now()),
        title: document.getElementById('input-judul').value,
        course: document.getElementById('input-matkul').value,
        deadline: document.getElementById('input-deadline').value,
        priority: document.getElementById('input-priority').value,
        status: document.getElementById('input-status').value,
        lms_url: document.getElementById('input-url').value,
        lms_label: document.getElementById('input-url-label').value,
        instructions: document.getElementById('input-notes').value
    };
}

function updateNotesCounter(value) {
    const counter = document.getElementById('notes-char-counter');
    if (!counter) return;
    const len = (value || '').length;
    counter.textContent = `${len} / 500`;
    counter.className = 'char-counter';
    if (len >= 450) counter.classList.add('counter-warning');
    if (len >= 500) counter.classList.add('counter-limit');
}

const taskForm = document.getElementById('task-form');
const resetBtn = document.getElementById('btn-reset-form');
const taskModal = document.getElementById('task-modal');
const closeTaskModalBtn = document.getElementById('btn-close-task-modal');
let lastActiveTrigger = null; // Menyimpan elemen tombol yang aktif sebelum modal dibuka untuk accessibility focus restoration

function openTaskModal(task = null, defaultDateKey = null) {
    if (!taskModal) return;

    disableBrowserAutofill();
    clearAllFieldErrors();
    hideErrorSummary();

    const formTitle = document.getElementById('form-title');
    const saveBtnLabel = document.getElementById('save-btn-label');

    if (task) {
        const taskIdInput = document.getElementById('task-id');
        if (taskIdInput) taskIdInput.value = task.id;
        const inputJudul = document.getElementById('input-judul');
        if (inputJudul) inputJudul.value = task.title;
        const inputMatkul = document.getElementById('input-matkul');
        if (inputMatkul) inputMatkul.value = task.course;
        let dVal = task.deadline || '';
        if (dVal && dVal.length === 10) dVal += 'T23:59';
        const inputDeadline = document.getElementById('input-deadline');
        if (inputDeadline) inputDeadline.value = dVal;
        const inputPriority = document.getElementById('input-priority');
        if (inputPriority) inputPriority.value = task.priority || 'medium';
        const inputStatus = document.getElementById('input-status');
        if (inputStatus) inputStatus.value = task.status || 'todo';
        const inputUrl = document.getElementById('input-url');
        if (inputUrl) inputUrl.value = task.lms_url || '';
        const inputUrlLabel = document.getElementById('input-url-label');
        if (inputUrlLabel) inputUrlLabel.value = task.lms_label || '';
        const inputNotes = document.getElementById('input-notes');
        if (inputNotes) inputNotes.value = task.instructions || '';
        updateNotesCounter(task.instructions || '');

        if (formTitle) formTitle.textContent = 'Perbarui Kartu Tugas';
        if (saveBtnLabel) saveBtnLabel.textContent = 'Perbarui Kartu Tugas';
        announce(`Formulir dibuka untuk menyunting tugas "${task.title}"`);
    } else {
        resetTaskForm();
        if (defaultDateKey) {
            const inputDeadline = document.getElementById('input-deadline');
            if (inputDeadline) inputDeadline.value = `${defaultDateKey}T23:59`;
        }
        if (formTitle) formTitle.textContent = 'Tambah Tugas Kuliah Baru';
        if (saveBtnLabel) saveBtnLabel.textContent = 'Simpan Kartu Tugas';
        announce('Formulir tambah tugas baru dibuka');
    }

    try {
        if (typeof taskModal.showModal === 'function') {
            taskModal.showModal();
        } else {
            taskModal.setAttribute('open', '');
        }
    } catch (_) {
        taskModal.setAttribute('open', '');
    }

    const triggerBtn = document.getElementById('btn-new-task-trigger');
    if (triggerBtn) triggerBtn.setAttribute('aria-expanded', 'true');
    const navFormBtn = document.getElementById('nav-btn-open-form');
    if (navFormBtn) navFormBtn.setAttribute('aria-expanded', 'true');

    setTimeout(() => {
        const inputJudul = document.getElementById('input-judul');
        if (inputJudul) inputJudul.focus();
    }, 60);
}

function closeTaskModal() {
    if (!taskModal) return;

    try {
        if (typeof taskModal.close === 'function') {
            taskModal.close();
        }
    } catch (_) {}
    taskModal.removeAttribute('open');

    const allTriggers = [
        document.getElementById('btn-new-task-trigger'),
        document.getElementById('nav-btn-open-form')
    ];
    allTriggers.forEach(btn => { if (btn) btn.setAttribute('aria-expanded', 'false'); });

    if (lastActiveTrigger) {
        try { lastActiveTrigger.focus(); } catch (_) {}
        lastActiveTrigger = null;
    }
}

function editTask(id) {
    const task = findTaskById(tasks, id);
    if (!task) return;
    lastActiveTrigger = document.activeElement;
    switchView('view-tasks');
    openTaskModal(task);
}

async function deleteTask(id) {
    if (id === null || id === undefined || id === '') return;
    const task = findTaskById(tasks, id);
    const taskTitle = task ? task.title : 'tugas ini';

    const confirmed = await showConfirmModal({
        title: 'Hapus Tugas',
        message: task ? `Apakah Anda yakin ingin menghapus tugas "${taskTitle}"? Tindakan ini tidak dapat dibatalkan.` : 'Apakah Anda yakin ingin menghapus tugas ini?',
        confirmText: 'Hapus Tugas',
        cancelText: 'Batal',
        danger: true
    });

    if (!confirmed) return;

    // Cek apakah tugas ada di database server (ID numerik) atau lokal/demo ('task-1', dll)
    const isServerTask = !isNaN(Number(id)) && !String(id).startsWith('task-');

    if (!isServerTask) {
        tasks = tasks.filter(t => String(t.id) !== String(id));
        saveTasks();
        announce(`Tugas "${taskTitle}" berhasil dihapus`);
        showToast(`Tugas "${taskTitle}" berhasil dihapus`, 'success');
        return;
    }

    try {
        const response = await fetch(`${API_TASKS_URL}?id=${encodeURIComponent(id)}`, {
            method: 'DELETE',
            headers: { 
                'Accept': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            }
        });

        const resData = await response.json().catch(() => ({}));

        if (response.ok || response.status === 404) {
            tasks = tasks.filter(t => String(t.id) !== String(id));
            saveTasks();
            announce(`Tugas "${taskTitle}" berhasil dihapus dari sistem`);
            showToast(`Tugas "${taskTitle}" berhasil dihapus`, 'success');
        } else {
            const errorMsg = resData.error?.message || 'Gagal menghapus tugas dari server.';
            showToast(errorMsg, 'danger');
        }
    } catch (err) {
        console.warn('Gagal koneksi server saat menghapus tugas, hapus offline:', err);
        tasks = tasks.filter(t => String(t.id) !== String(id));
        saveTasks();
        announce(`Tugas "${taskTitle}" dihapus secara lokal`);
        showToast(`Tugas "${taskTitle}" dihapus secara lokal`, 'info');
    }
}

function resetTaskForm() {
    if (!taskForm) return;
    try {
        taskForm.reset();
    } catch (_) {}
    const taskIdInput = document.getElementById('task-id');
    if (taskIdInput) taskIdInput.value = '';

    const saveBtnLabel = document.getElementById('save-btn-label');
    if (saveBtnLabel) saveBtnLabel.textContent = 'Simpan Kartu Tugas';

    const formTitle = document.getElementById('form-title');
    if (formTitle) formTitle.textContent = 'Tambah Tugas Kuliah Baru';

    clearAllFieldErrors();
    hideErrorSummary();
    updateNotesCounter('');
}

function initLiveFieldValidation() {
    const blurValidators = {
        'input-judul': (val) => validateTaskTitle(val),
        'input-matkul': (val) => validateTaskCourse(val),
        'input-deadline': (val) => validateTaskDeadline(val, 'todo', !document.getElementById('task-id').value),
        'input-priority': (val) => validateTaskPriority(val),
        'input-status': (val) => validateTaskStatus(val),
        'input-url': (val) => validateTaskUrl(val),
        'input-url-label': (val) => {
            const url = document.getElementById('input-url').value;
            return validateTaskUrlLabel(val, url);
        },
        'input-notes': (val) => validateTaskNotes(val)
    };

    const fieldKeys = {
        'input-judul': 'title',
        'input-matkul': 'course',
        'input-deadline': 'deadline',
        'input-priority': 'priority',
        'input-status': 'status',
        'input-url': 'lms_url',
        'input-url-label': 'lms_label',
        'input-notes': 'instructions'
    };

    Object.entries(blurValidators).forEach(([inputId, validator]) => {
        const input = document.getElementById(inputId);
        if (!input) return;
        input.addEventListener('blur', () => {
            const error = validator(input.value);
            const fieldKey = fieldKeys[inputId];
            if (error) {
                showFieldError(fieldKey, error);
            } else {
                clearFieldError(fieldKey);
            }
        });
        input.addEventListener('input', () => {
            const error = validator(input.value);
            const fieldKey = fieldKeys[inputId];
            if (!error) clearFieldError(fieldKey);
        });
    });

    const notesInput = document.getElementById('input-notes');
    if (notesInput) {
        notesInput.addEventListener('input', () => updateNotesCounter(notesInput.value));
    }
}

function initDeadlinePresets() {
    document.querySelectorAll('.btn-preset-pill').forEach(btn => {
        btn.addEventListener('click', () => {
            const days = parseInt(btn.getAttribute('data-days'), 10);
            if (!days) return;
            const now = new Date();
            now.setDate(now.getDate() + days);
            now.setHours(23, 59, 0, 0);
            const pad = (n) => String(n).padStart(2, '0');
            const localStr = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
            const deadlineInput = document.getElementById('input-deadline');
            if (deadlineInput) {
                deadlineInput.value = localStr;
                clearFieldError('deadline');
                announce(`Tenggat waktu disetel ke ${days} hari ke depan`);
            }
        });
    });
}

// Dashboard & Calendar

const navTabButtons = document.querySelectorAll('.nav-tab-btn');

function switchView(targetViewId) {
    navTabButtons.forEach(btn => {
        if (btn.getAttribute('data-target') === targetViewId) {
            btn.classList.add('active');
        } else {
            btn.classList.remove('active');
        }
    });

    document.querySelectorAll('.app-view-section').forEach(sec => {
        if (sec.id === targetViewId) {
            sec.classList.add('active-view');
        } else {
            sec.classList.remove('active-view');
        }
    });

    if (targetViewId === 'view-dashboard') {
        updateDashboard();
    }
    if (targetViewId === 'view-calendar') renderCalendar();
}

function updateDashboard() {
    const stats = calculateTaskStatistics(tasks);
    const topUrgentList = getTopUrgentTasks(tasks, 4);

    const statTotal = document.getElementById('stat-total-tasks');
    const statPlanned = document.getElementById('stat-planned-tasks');
    const statProgress = document.getElementById('stat-progress-tasks');
    const statOverdue = document.getElementById('stat-overdue-tasks');

    if (statTotal) statTotal.textContent = stats.total;
    if (statPlanned) statPlanned.textContent = stats.byStatus.todo;
    if (statProgress) statProgress.textContent = stats.byStatus.inprogress;
    if (statOverdue) statOverdue.textContent = stats.overdueCount;

    const urgentContainer = document.getElementById('urgent-tasks-list');
    if (urgentContainer) {
        if (topUrgentList.length === 0) {
            urgentContainer.innerHTML = '<p style="color: var(--text-muted); font-size: 0.85rem;">Tidak ada tugas mendekati batas waktu (< 24 jam). Kondisi aman.</p>';
        } else {
            urgentContainer.innerHTML = topUrgentList.map(t => {
                const time = formatDeadline(t.deadline, t.status);
                return `
                    <div class="urgent-task-row" style="background: var(--input-bg); border: 1px solid var(--border-subtle); padding: 0.85rem 1rem; border-radius: 8px; border-left: 3px solid #f87171; display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                        <div style="min-width: 0; flex: 1 1 180px;">
                            <strong style="color: var(--text-main); font-size: 0.875rem; word-break: break-word;">${escapeHtml(t.title)}</strong>
                            <span class="urgent-task-subtitle" style="display: block; font-size: 0.775rem;">${time.timeStr} | ${escapeHtml(t.course)}</span>
                        </div>
                        <button type="button" class="btn-apple-prominent" style="padding: 0.4rem 0.9rem; font-size: 0.78rem; flex-shrink: 0; white-space: nowrap;" onclick="window.openDetailDirect('${t.id}')">
                            Rincian
                        </button>
                    </div>
                `;
            }).join('');
        }
    }
}

let currentCalendarDate = new Date();
let currentCalendarView = 'month';
let draggedCalendarTaskId = null;

const CALENDAR_MONTH_NAMES = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const CALENDAR_DAY_NAMES = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

const CALENDAR_STATUS_COLORS = {
    done: '#10b981',
    overdue: '#f97316',
    todo: '#d946ef',
    default: '#3b82f6'
};

function getCalendarTaskColor(status) {
    return CALENDAR_STATUS_COLORS[status] || CALENDAR_STATUS_COLORS.default;
}

function isSameDay(date, year, month, day) {
    return date.getFullYear() === year &&
        date.getMonth() === month &&
        date.getDate() === day;
}

function formatCalendarDateKey(year, month, day) {
    return `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

function extractTaskTime(deadline) {
    if (!deadline || deadline.length < 16) return '23:59';
    return deadline.slice(11, 16);
}

async function rescheduleTaskDate(taskId, newDateKey) {
    const task = findTaskById(tasks, taskId);
    if (!task || !newDateKey) return;

    const timePart = extractTaskTime(task.deadline);
    const newDeadline = `${newDateKey}T${timePart}`;
    if (task.deadline === newDeadline) return;

    task.deadline = newDeadline;
    saveTasks();
    renderCalendar();
    announce(`Tenggat tugas "${task.title}" dipindahkan ke ${newDateKey}`);

    try {
        await fetch(`${API_TASKS_URL}?id=${encodeURIComponent(taskId)}`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            },
            body: JSON.stringify({ due_date: `${newDateKey} ${timePart}:00` })
        });
    } catch (err) {
        console.warn('Gagal menyinkronkan perubahan tanggal ke server:', err);
    }
}

function attachCalendarDropTarget(el, dateKey) {
    el.setAttribute('data-date', dateKey);

    el.addEventListener('dragover', (e) => {
        if (!draggedCalendarTaskId) return;
        e.preventDefault();
        el.classList.add('drag-over');
    });

    el.addEventListener('dragleave', () => {
        el.classList.remove('drag-over');
    });

    el.addEventListener('drop', (e) => {
        e.preventDefault();
        el.classList.remove('drag-over');
        const taskId = draggedCalendarTaskId || e.dataTransfer?.getData('text/plain');
        draggedCalendarTaskId = null;
        if (taskId) {
            rescheduleTaskDate(taskId, dateKey);
        }
    });

    el.addEventListener('click', (e) => {
        if (e.target.closest('.cal-task-pill') || e.target.closest('.cal-more-badge') || e.target.closest('.cal-week-card')) {
            return;
        }
        openTaskModal(null, dateKey);
    });
}

function renderCalendarHeaderTitle(year, month) {
    const titleElement = document.getElementById('calendar-month-year');
    if (!titleElement) return;

    if (currentCalendarView === 'week') {
        const startOfWeek = new Date(currentCalendarDate);
        startOfWeek.setDate(currentCalendarDate.getDate() - currentCalendarDate.getDay());
        const endOfWeek = new Date(startOfWeek);
        endOfWeek.setDate(startOfWeek.getDate() + 6);

        const startMonth = CALENDAR_MONTH_NAMES[startOfWeek.getMonth()].slice(0, 3);
        const endMonth = CALENDAR_MONTH_NAMES[endOfWeek.getMonth()].slice(0, 3);
        if (startOfWeek.getMonth() === endOfWeek.getMonth()) {
            titleElement.textContent = `${startOfWeek.getDate()} – ${endOfWeek.getDate()} ${CALENDAR_MONTH_NAMES[endOfWeek.getMonth()]} ${endOfWeek.getFullYear()}`;
        } else {
            titleElement.textContent = `${startOfWeek.getDate()} ${startMonth} – ${endOfWeek.getDate()} ${endMonth} ${endOfWeek.getFullYear()}`;
        }
        return;
    }

    titleElement.textContent = `${CALENDAR_MONTH_NAMES[month]} ${year}`;
}

function renderCalendarDayNames(grid) {
    CALENDAR_DAY_NAMES.forEach(dayName => {
        const headerCell = document.createElement('div');
        headerCell.className = 'cal-day-name';
        headerCell.textContent = dayName;
        grid.appendChild(headerCell);
    });
}

function renderCalendarLeadingEmptyCells(grid, count) {
    for (let i = 0; i < count; i++) {
        const emptyCell = document.createElement('div');
        emptyCell.className = 'cal-cell cal-cell-empty';
        emptyCell.style.opacity = '0.3';
        grid.appendChild(emptyCell);
    }
}

function createCalendarTaskPillElement(task) {
    const pill = document.createElement('span');
    pill.className = 'cal-task-pill';
    pill.style.background = getCalendarTaskColor(task.status);
    pill.style.cursor = 'pointer';
    pill.draggable = true;
    const timeStr = extractTaskTime(task.deadline);
    pill.title = `${task.title} (${task.course}) • ${timeStr} — Seret untuk pindah tanggal`;
    pill.textContent = `${timeStr !== '23:59' ? timeStr + ' ' : ''}${task.title}`;

    pill.addEventListener('click', (e) => {
        e.stopPropagation();
        window.openDetailDirect(task.id);
    });

    pill.addEventListener('dragstart', (e) => {
        draggedCalendarTaskId = task.id;
        pill.classList.add('is-dragging');
        if (e.dataTransfer) {
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', task.id);
        }
    });

    pill.addEventListener('dragend', () => {
        draggedCalendarTaskId = null;
        pill.classList.remove('is-dragging');
        document.querySelectorAll('.cal-cell.drag-over, .cal-week-col.drag-over').forEach(el => el.classList.remove('drag-over'));
    });

    return pill;
}

function renderCalendarDayCell(year, month, day, dayTasks, today) {
    const dateKey = formatCalendarDateKey(year, month, day);
    const cell = document.createElement('div');
    cell.className = 'cal-cell cal-cell-interactive';
    cell.title = `Klik untuk tambah tugas pada ${day} ${CALENDAR_MONTH_NAMES[month]} ${year}`;

    if (isSameDay(today, year, month, day)) {
        cell.classList.add('today');
    }

    const headerRow = document.createElement('div');
    headerRow.className = 'cal-cell-top';

    const numSpan = document.createElement('span');
    numSpan.className = 'cal-cell-num';
    numSpan.textContent = day;

    const addHint = document.createElement('span');
    addHint.className = 'cal-add-hint';
    addHint.textContent = '+';
    addHint.setAttribute('aria-hidden', 'true');

    headerRow.appendChild(numSpan);
    headerRow.appendChild(addHint);
    cell.appendChild(headerRow);

    if (dayTasks && dayTasks.length > 0) {
        cell.classList.add('has-tasks');
        const wrapper = document.createElement('div');
        wrapper.className = 'cal-tasks-wrapper';

        const maxVisible = 3;
        dayTasks.slice(0, maxVisible).forEach(task => {
            wrapper.appendChild(createCalendarTaskPillElement(task));
        });

        if (dayTasks.length > maxVisible) {
            const moreBtn = document.createElement('button');
            moreBtn.type = 'button';
            moreBtn.className = 'cal-more-badge';
            moreBtn.textContent = `+${dayTasks.length - maxVisible} lainnya`;
            moreBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                currentCalendarDate = new Date(year, month, day);
                setCalendarView('week');
            });
            wrapper.appendChild(moreBtn);
        }

        cell.appendChild(wrapper);
    }

    attachCalendarDropTarget(cell, dateKey);
    return cell;
}

function renderCalendarWeekView(grid, tasksByDate, today) {
    grid.className = 'cal-week-grid';
    const startOfWeek = new Date(currentCalendarDate);
    startOfWeek.setDate(currentCalendarDate.getDate() - currentCalendarDate.getDay());

    for (let i = 0; i < 7; i++) {
        const d = new Date(startOfWeek);
        d.setDate(startOfWeek.getDate() + i);
        const y = d.getFullYear();
        const m = d.getMonth();
        const day = d.getDate();
        const dateKey = formatCalendarDateKey(y, m, day);
        const dayTasks = tasksByDate[dateKey] || [];

        const col = document.createElement('div');
        col.className = 'cal-week-col';
        if (isSameDay(today, y, m, day)) {
            col.classList.add('today');
        }

        const colHeader = document.createElement('div');
        colHeader.className = 'cal-week-col-header';
        colHeader.innerHTML = `
            <div class="cal-week-day-meta">
                <span class="cal-week-day-name">${CALENDAR_DAY_NAMES[i]}</span>
                <span class="cal-week-day-num">${day}</span>
            </div>
            <button type="button" class="cal-week-add-btn" title="Tambah tugas pada ${day} ${CALENDAR_MONTH_NAMES[m]}" aria-label="Tambah tugas">+</button>
        `;
        colHeader.querySelector('.cal-week-add-btn').addEventListener('click', (e) => {
            e.stopPropagation();
            openTaskModal(null, dateKey);
        });
        col.appendChild(colHeader);

        const body = document.createElement('div');
        body.className = 'cal-week-col-body';

        if (dayTasks.length === 0) {
            const emptyHint = document.createElement('div');
            emptyHint.className = 'cal-week-empty';
            emptyHint.textContent = 'Kosong';
            body.appendChild(emptyHint);
        } else {
            dayTasks.forEach(task => {
                const card = document.createElement('div');
                card.className = 'cal-week-card';
                card.style.borderLeftColor = getCalendarTaskColor(task.status);
                card.draggable = true;
                card.innerHTML = `
                    <div class="cal-week-card-time">${escapeHtml(extractTaskTime(task.deadline))}</div>
                    <div class="cal-week-card-title">${escapeHtml(task.title)}</div>
                    <div class="cal-week-card-course">${escapeHtml(task.course)}</div>
                `;
                card.addEventListener('click', (e) => {
                    e.stopPropagation();
                    window.openDetailDirect(task.id);
                });
                card.addEventListener('dragstart', (e) => {
                    draggedCalendarTaskId = task.id;
                    card.classList.add('is-dragging');
                    if (e.dataTransfer) {
                        e.dataTransfer.effectAllowed = 'move';
                        e.dataTransfer.setData('text/plain', task.id);
                    }
                });
                card.addEventListener('dragend', () => {
                    draggedCalendarTaskId = null;
                    card.classList.remove('is-dragging');
                    document.querySelectorAll('.cal-week-col.drag-over').forEach(el => el.classList.remove('drag-over'));
                });
                body.appendChild(card);
            });
        }

        col.appendChild(body);
        attachCalendarDropTarget(col, dateKey);
        grid.appendChild(col);
    }
}

function renderCalendarAgendaView(grid) {
    grid.className = 'cal-agenda-list';
    const year = currentCalendarDate.getFullYear();
    const month = currentCalendarDate.getMonth();
    const monthPrefix = `${year}-${String(month + 1).padStart(2, '0')}`;

    const monthTasks = tasks
        .filter(t => t.deadline && t.deadline.startsWith(monthPrefix))
        .sort((a, b) => a.deadline.localeCompare(b.deadline));

    if (monthTasks.length === 0) {
        grid.innerHTML = `
            <div class="cal-agenda-empty">
                <p>Tidak ada jadwal tugas pada ${CALENDAR_MONTH_NAMES[month]} ${year}.</p>
                <button type="button" class="btn-apple-prominent" id="btn-agenda-add-task">+ Tambah Tugas</button>
            </div>
        `;
        grid.querySelector('#btn-agenda-add-task')?.addEventListener('click', () => {
            openTaskModal(null, formatCalendarDateKey(year, month, currentCalendarDate.getDate()));
        });
        return;
    }

    const grouped = {};
    monthTasks.forEach(t => {
        const key = t.deadline.slice(0, 10);
        if (!grouped[key]) grouped[key] = [];
        grouped[key].push(t);
    });

    Object.keys(grouped).sort().forEach(dateKey => {
        const [y, m, d] = dateKey.split('-').map(Number);
        const dateObj = new Date(y, m - 1, d);
        const dayName = CALENDAR_DAY_NAMES[dateObj.getDay()];

        const groupEl = document.createElement('div');
        groupEl.className = 'cal-agenda-group';

        const dateCol = document.createElement('div');
        dateCol.className = 'cal-agenda-date-col';
        dateCol.innerHTML = `
            <span class="cal-agenda-day">${dayName}</span>
            <span class="cal-agenda-num">${d} ${CALENDAR_MONTH_NAMES[m - 1].slice(0, 3)}</span>
        `;
        dateCol.addEventListener('click', () => openTaskModal(null, dateKey));
        groupEl.appendChild(dateCol);

        const itemsCol = document.createElement('div');
        itemsCol.className = 'cal-agenda-items-col';

        grouped[dateKey].forEach(task => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'cal-agenda-item';
            const color = getCalendarTaskColor(task.status);
            item.innerHTML = `
                <span class="cal-agenda-dot" style="background: ${color};"></span>
                <span class="cal-agenda-time">${escapeHtml(extractTaskTime(task.deadline))}</span>
                <span class="cal-agenda-title">${escapeHtml(task.title)}</span>
                <span class="cal-agenda-course">${escapeHtml(task.course)}</span>
            `;
            item.addEventListener('click', () => window.openDetailDirect(task.id));
            itemsCol.appendChild(item);
        });

        groupEl.appendChild(itemsCol);
        grid.appendChild(groupEl);
    });
}

function setCalendarView(viewName) {
    currentCalendarView = viewName;
    document.querySelectorAll('.cal-view-btn').forEach(btn => {
        const active = btn.getAttribute('data-cal-view') === viewName;
        btn.classList.toggle('active', active);
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    renderCalendar();
}

function renderCalendar() {
    const grid = document.getElementById('calendar-grid-cells');
    if (!grid) return;

    const year = currentCalendarDate.getFullYear();
    const month = currentCalendarDate.getMonth();

    renderCalendarHeaderTitle(year, month);
    grid.innerHTML = '';

    const today = new Date();
    const tasksByDate = groupTasksByDate(tasks);

    if (currentCalendarView === 'week') {
        renderCalendarWeekView(grid, tasksByDate, today);
        return;
    }

    if (currentCalendarView === 'agenda') {
        renderCalendarAgendaView(grid);
        return;
    }

    grid.className = 'calendar-table-grid';
    renderCalendarDayNames(grid);

    const firstDayIndex = new Date(year, month, 1).getDay();
    const totalDays = new Date(year, month + 1, 0).getDate();
    renderCalendarLeadingEmptyCells(grid, firstDayIndex);

    for (let day = 1; day <= totalDays; day++) {
        const dateKey = formatCalendarDateKey(year, month, day);
        const dayTasks = tasksByDate[dateKey] || [];
        const cell = renderCalendarDayCell(year, month, day, dayTasks, today);
        grid.appendChild(cell);
    }
}

// View Switcher

function activateListView() {
    const tabKanban = document.getElementById('tab-view-kanban');
    const tabList = document.getElementById('tab-view-list');
    const kanbanContainer = document.getElementById('kanban-view-container');
    const listContainer = document.getElementById('list-view-container');

    if (tabList && tabKanban) {
        tabList.classList.add('active');
        tabList.setAttribute('aria-selected', 'true');
        tabKanban.classList.remove('active');
        tabKanban.setAttribute('aria-selected', 'false');

        if (kanbanContainer) kanbanContainer.style.display = 'none';
        if (listContainer) listContainer.style.display = 'block';
        localStorage.setItem(STORAGE_KEY_VIEW_MODE, 'list');
        renderListView();
    }
}

function activateKanbanView() {
    const tabKanban = document.getElementById('tab-view-kanban');
    const tabList = document.getElementById('tab-view-list');
    const kanbanContainer = document.getElementById('kanban-view-container');
    const listContainer = document.getElementById('list-view-container');

    if (tabKanban && tabList) {
        tabKanban.classList.add('active');
        tabKanban.setAttribute('aria-selected', 'true');
        tabList.classList.remove('active');
        tabList.setAttribute('aria-selected', 'false');

        if (kanbanContainer) kanbanContainer.style.display = 'block';
        if (listContainer) listContainer.style.display = 'none';
        localStorage.setItem(STORAGE_KEY_VIEW_MODE, 'kanban');
    }
}

// Matikan autofill & form history bawaan browser
function disableBrowserAutofill() {
    document.querySelectorAll('form').forEach(f => {
        f.setAttribute('autocomplete', 'off');
    });
    document.querySelectorAll('input:not([type="checkbox"]):not([type="radio"]), textarea').forEach(el => {
        el.setAttribute('autocomplete', 'off');
        el.setAttribute('autocorrect', 'off');
        el.setAttribute('autocapitalize', 'off');
        el.setAttribute('spellcheck', 'false');
    });
}

// App Initialization

function initApp() {
    disableBrowserAutofill();
    initPreferences();
    initFilterAndSortControls();
    initDropzones();
    initLiveFieldValidation();
    initDeadlinePresets();

    updateFilterOptions();
    renderBoard();
    renderListView();
    updateDashboard();
    renderCalendar();

    // Fetch dynamic tasks dari RESTful API backend
    fetchTasksFromAPI();

    initRonovaChibi();

    // Trigger pemeriksaan pengingat WhatsApp otomatis untuk tugas mendekati tenggat (< 24 jam)
    setTimeout(triggerAutoReminders, 2000);
    setInterval(triggerAutoReminders, 15 * 60 * 1000);

    const themeToggleBtn = document.getElementById('btn-theme-toggle');
    if (themeToggleBtn) {
        themeToggleBtn.addEventListener('click', cycleTheme);
    }

    const themeSelect = document.getElementById('select-theme');
    if (themeSelect) {
        themeSelect.addEventListener('change', (e) => {
            applyTheme(e.target.value);
            announce(`Tema diubah ke ${e.target.value}`);
        });
    }

    const densitySelect = document.getElementById('select-density');
    if (densitySelect) {
        densitySelect.addEventListener('change', (e) => {
            applyDensity(e.target.value);
            announce(`Kerapatan tampilan diubah ke ${e.target.value}`);
        });
    }

    const btnDensityComfortable = document.getElementById('btn-density-comfortable');
    if (btnDensityComfortable) {
        btnDensityComfortable.addEventListener('click', () => {
            applyDensity('comfortable');
            announce('Kerapatan tampilan diubah ke mode Lega (Comfortable)');
        });
    }

    const btnDensityCompact = document.getElementById('btn-density-compact');
    if (btnDensityCompact) {
        btnDensityCompact.addEventListener('click', () => {
            applyDensity('compact');
            announce('Kerapatan tampilan diubah ke mode Padat (Compact)');
        });
    }

    const soundCheck = document.getElementById('check-enable-sound');
    if (soundCheck) {
        soundCheck.addEventListener('change', (e) => {
            localStorage.setItem(STORAGE_KEY_SOUND, e.target.checked ? 'true' : 'false');
        });
    }

    const tabKanban = document.getElementById('tab-view-kanban');
    const tabList = document.getElementById('tab-view-list');
    if (tabKanban) {
        tabKanban.addEventListener('click', () => {
            activateKanbanView();
            announce('Tampilan diubah ke Kanban view');
        });
    }
    if (tabList) {
        tabList.addEventListener('click', () => {
            activateListView();
            announce('Tampilan diubah ke List view');
        });
    }

    navTabButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            const target = btn.getAttribute('data-target');
            if (target) switchView(target);
        });
    });

    const brandLogo = document.querySelector('.brand-logo');
    if (brandLogo) {
        brandLogo.addEventListener('click', (e) => {
            e.preventDefault();
            switchView('view-dashboard');
        });
    }

    const topNewTaskBtn = document.getElementById('btn-new-task-trigger');
    if (topNewTaskBtn) {
        topNewTaskBtn.addEventListener('click', (e) => {
            e.preventDefault();
            lastActiveTrigger = topNewTaskBtn;
            switchView('view-tasks');
            openTaskModal(null);
        });
    }

    const navFormBtn = document.getElementById('nav-btn-open-form');
    if (navFormBtn) {
        navFormBtn.addEventListener('click', (e) => {
            e.preventDefault();
            lastActiveTrigger = navFormBtn;
            switchView('view-tasks');
            openTaskModal(null);
        });
    }

    if (closeTaskModalBtn) closeTaskModalBtn.addEventListener('click', closeTaskModal);
    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            resetTaskForm();
            closeTaskModal();
        });
    }

    if (taskModal) {
        taskModal.addEventListener('click', (e) => {
            if (e.target === taskModal) closeTaskModal();
        });
        taskModal.addEventListener('cancel', () => {
            [document.getElementById('btn-new-task-trigger'),
            document.getElementById('nav-btn-open-form')]
                .forEach(btn => { if (btn) btn.setAttribute('aria-expanded', 'false'); });
        });
    }

    if (taskForm) {
        taskForm.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                taskForm.requestSubmit();
            }
        });
    }

    if (taskForm) {
        taskForm.addEventListener('submit', async (e) => {
            e.preventDefault();

            const rawData = collectFormData();
            const editId = document.getElementById('task-id').value;
            const isNew = !editId;

            clearAllFieldErrors();
            hideErrorSummary();

            const result = validateTaskFormData(rawData, { isNew });

            if (!result.isValid) {
                Object.entries(result.errors).forEach(([key, msg]) => showFieldError(key, msg));
                showErrorSummary(result.errors);
                announce('Formulir mengandung kesalahan. Mohon periksa kembali isian Anda.');
                return;
            }

            const apiPayload = {
                title: result.sanitizedData.title,
                course: result.sanitizedData.course,
                due_date: result.sanitizedData.deadline ? result.sanitizedData.deadline.slice(0, 10) : '',
                priority: result.sanitizedData.priority,
                status: result.sanitizedData.status === 'inprogress' ? 'in_progress' : result.sanitizedData.status,
                description: result.sanitizedData.instructions || '',
                lms_url: result.sanitizedData.lms_url || '',
                lms_label: result.sanitizedData.lms_label || ''
            };

            const submitBtn = taskForm.querySelector('button[type="submit"]');
            const saveBtnLabel = document.getElementById('save-btn-label');
            const defaultBtnText = isNew ? 'Simpan Kartu Tugas' : 'Perbarui Kartu Tugas';

            if (submitBtn) submitBtn.disabled = true;
            if (saveBtnLabel) saveBtnLabel.textContent = 'Menyimpan...';

            let saved = false;

            try {
                const url = isNew ? API_TASKS_URL : `${API_TASKS_URL}?id=${encodeURIComponent(editId)}`;
                const method = isNew ? 'POST' : 'PUT';

                const response = await fetch(url, {
                    method: method,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify(apiPayload)
                });

                const resJson = await response.json().catch(() => ({}));

                if (response.ok && resJson.status === 'success') {
                    saved = true;
                    const savedTask = normalizeTaskFromApi(resJson.data);
                    const successMsg = isNew
                        ? `Tugas baru "${savedTask.title}" berhasil ditambahkan`
                        : `Tugas "${savedTask.title}" berhasil diperbarui`;

                    // 1. Tutup modal & reset form terlebih dahulu
                    closeTaskModal();
                    resetTaskForm();

                    // 2. Perbarui state lokal & render LANGSUNG ke layar (instan)
                    if (isNew) {
                        tasks = tasks.filter(t => String(t.id) !== String(savedTask.id));
                        tasks.unshift(savedTask);
                    } else {
                        const idx = tasks.findIndex(t => String(t.id) === String(editId));
                        if (idx > -1) tasks[idx] = savedTask;
                        else tasks.unshift(savedTask);
                    }

                    saveTasks();
                    announce(successMsg);

                    // 3. Re-sync dari backend di background
                    fetchTasksFromAPI();
                    setTimeout(triggerAutoReminders, 800);

                } else if (response.status === 400 && resJson.error?.fields) {
                    Object.entries(resJson.error.fields).forEach(([fKey, msg]) => {
                        const mappedKey = fKey === 'due_date' ? 'deadline' : (fKey === 'description' ? 'instructions' : fKey);
                        showFieldError(mappedKey, msg);
                    });
                    showErrorSummary(resJson.error.fields);
                    announce('Validasi server gagal. Periksa kolom isian yang bermasalah.');
                } else if (response.status === 404) {
                    showErrorSummary({ _general: 'Tugas tidak ditemukan di server.' });
                    announce('Tugas tidak ditemukan di server.');
                } else {
                    const msg = resJson.error?.message || 'Terjadi kesalahan saat memproses data di server.';
                    showErrorSummary({ _general: msg });
                    announce(`Gagal menyimpan: ${msg}`);
                }
            } catch (networkErr) {
                console.warn('Gagal koneksi API server, fallback ke local storage:', networkErr);
                saved = true;

                closeTaskModal();
                resetTaskForm();

                // Fallback offline
                try {
                    const validatedTask = validateTask(result.sanitizedData);
                    if (!isNew) {
                        const idx = findTaskIndex(tasks, editId);
                        if (idx > -1) tasks[idx] = validatedTask;
                    } else {
                        tasks = tasks.filter(t => String(t.id) !== String(validatedTask.id));
                        tasks.unshift(validatedTask);
                    }
                    const offlineMsg = isNew
                        ? `Tugas baru "${result.sanitizedData.title}" berhasil ditambahkan (offline)`
                        : `Tugas "${result.sanitizedData.title}" berhasil diperbarui (offline)`;
                    saveTasks();
                    announce(offlineMsg);
                } catch (_) { /* silent */ }
            } finally {
                if (submitBtn) submitBtn.disabled = false;
                const labelEl = document.getElementById('save-btn-label');
                if (labelEl) labelEl.textContent = defaultBtnText;
            }
        });
    }

    const pasteBtn = document.getElementById('btn-paste-clipboard');
    if (pasteBtn) {
        pasteBtn.addEventListener('click', async () => {
            try {
                if (navigator.clipboard && navigator.clipboard.readText) {
                    const text = await navigator.clipboard.readText();
                    if (text) {
                        const textarea = document.getElementById('input-notes');
                        textarea.value = (textarea.value ? textarea.value + '\n\n' : '') + text;
                        announce('Teks berhasil ditempel dari clipboard');
                        return;
                    }
                }
                const promptText = prompt('Tempel instruksi e-learning di sini:');
                if (promptText) {
                    const textarea = document.getElementById('input-notes');
                    textarea.value = (textarea.value ? textarea.value + '\n\n' : '') + promptText;
                }
            } catch {
                const promptText = prompt('Tempel instruksi e-learning di sini:');
                if (promptText) {
                    const textarea = document.getElementById('input-notes');
                    textarea.value = (textarea.value ? textarea.value + '\n\n' : '') + promptText;
                }
            }
        });
    }

    if (closeDetailModalBtn) closeDetailModalBtn.addEventListener('click', closeDetailModal);
    if (closeDetailSecondaryBtn) closeDetailSecondaryBtn.addEventListener('click', closeDetailModal);
    if (detailModal) {
        detailModal.addEventListener('click', (e) => {
            if (e.target === detailModal) closeDetailModal();
        });
    }

    if (copyDetailNotesBtn) {
        copyDetailNotesBtn.addEventListener('click', async () => {
            const task = findTaskById(tasks, activeDetailTaskId);
            if (!task || !task.instructions) {
                showToast('Tidak ada instruksi untuk disalin.', 'info');
                return;
            }
            try {
                await navigator.clipboard.writeText(task.instructions);
                const label = document.getElementById('copy-notes-label');
                if (label) {
                    const original = label.textContent;
                    label.textContent = 'Tersalin!';
                    setTimeout(() => { label.textContent = original; }, 1800);
                }
                announce('Catatan tugas berhasil disalin ke clipboard');
                showToast('Catatan tugas berhasil disalin ke clipboard', 'success');
            } catch {
                showToast('Gagal menyalin catatan ke clipboard', 'danger');
            }
        });
    }

    if (editFromDetailBtn) {
        editFromDetailBtn.addEventListener('click', () => {
            const id = activeDetailTaskId;
            closeDetailModal();
            if (id) editTask(id);
        });
    }

    if (deleteFromDetailBtn) {
        deleteFromDetailBtn.addEventListener('click', () => {
            const id = activeDetailTaskId;
            if (id) {
                closeDetailModal();
                deleteTask(id);
            }
        });
    }

    const sendTgFromDetailBtn = document.getElementById('btn-send-tg-from-detail');
    if (sendTgFromDetailBtn) {
        sendTgFromDetailBtn.addEventListener('click', async () => {
            const id = activeDetailTaskId;
            if (!id) return;
            const originalHtml = sendTgFromDetailBtn.innerHTML;
            sendTgFromDetailBtn.innerHTML = '<span>Mengirim...</span>';
            sendTgFromDetailBtn.disabled = true;
            try {
                const res = await fetch('api/telegram.php?action=send_reminder', {
                    method: 'POST',
                    headers: { 
                        'Content-Type': 'application/json', 
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify({ task_id: id })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast(data.message || 'Pengingat Telegram berhasil dikirim!', 'success');
                } else {
                    showToast(data.message || 'Gagal mengirim Telegram.', 'warning');
                }
            } catch (err) {
                showToast('Gagal menghubungi Telegram API.', 'danger');
            } finally {
                sendTgFromDetailBtn.innerHTML = originalHtml;
                sendTgFromDetailBtn.disabled = false;
            }
        });
    }

    const sendDiscordFromDetailBtn = document.getElementById('btn-send-discord-from-detail');
    if (sendDiscordFromDetailBtn) {
        sendDiscordFromDetailBtn.addEventListener('click', async () => {
            const id = activeDetailTaskId;
            if (!id) return;
            const originalHtml = sendDiscordFromDetailBtn.innerHTML;
            sendDiscordFromDetailBtn.innerHTML = '<span>Mengirim...</span>';
            sendDiscordFromDetailBtn.disabled = true;
            try {
                const res = await fetch('api/discord.php?action=send_reminder', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify({ task_id: id })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast(data.message || 'Pengingat Discord berhasil dikirim!', 'success');
                } else {
                    showToast(data.message || 'Gagal mengirim ke Discord.', 'warning');
                }
            } catch (err) {
                showToast('Gagal menghubungi Discord Webhook API.', 'danger');
            } finally {
                sendDiscordFromDetailBtn.innerHTML = originalHtml;
                sendDiscordFromDetailBtn.disabled = false;
            }
        });
    }

    const sendWaFromDetailBtn = document.getElementById('btn-send-wa-from-detail');
    if (sendWaFromDetailBtn) {
        sendWaFromDetailBtn.addEventListener('click', async () => {
            const id = activeDetailTaskId;
            if (!id) return;
            const originalHtml = sendWaFromDetailBtn.innerHTML;
            sendWaFromDetailBtn.innerHTML = '<span>Mengirim...</span>';
            sendWaFromDetailBtn.disabled = true;
            try {
                const res = await fetch('api/whatsapp.php?action=send_reminder', {
                    method: 'POST',
                    headers: { 
                        'Content-Type': 'application/json', 
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify({ task_id: id })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast(data.message || 'Pengingat WhatsApp berhasil dikirim!', 'success');
                } else {
                    showToast(data.message || 'Gagal mengirim WhatsApp.', 'warning');
                }
            } catch (err) {
                showToast('Gagal menghubungi OpenWA Gateway.', 'danger');
            } finally {
                sendWaFromDetailBtn.innerHTML = originalHtml;
                sendWaFromDetailBtn.disabled = false;
            }
        });
    }

    if (quickSummaryBtn) quickSummaryBtn.addEventListener('click', openSummaryModal);
    if (closeSummaryBtn) closeSummaryBtn.addEventListener('click', closeSummaryModal);
    if (closeSummaryBottomBtn) closeSummaryBottomBtn.addEventListener('click', closeSummaryModal);
    if (summaryModal) {
        summaryModal.addEventListener('click', (e) => {
            if (e.target === summaryModal) closeSummaryModal();
        });
    }

    const prevMonthBtn = document.getElementById('btn-prev-month');
    const nextMonthBtn = document.getElementById('btn-next-month');
    const todayMonthBtn = document.getElementById('btn-today-month');

    if (prevMonthBtn) {
        prevMonthBtn.addEventListener('click', () => {
            if (currentCalendarView === 'week') {
                currentCalendarDate.setDate(currentCalendarDate.getDate() - 7);
            } else {
                currentCalendarDate.setMonth(currentCalendarDate.getMonth() - 1);
            }
            renderCalendar();
        });
    }
    if (nextMonthBtn) {
        nextMonthBtn.addEventListener('click', () => {
            if (currentCalendarView === 'week') {
                currentCalendarDate.setDate(currentCalendarDate.getDate() + 7);
            } else {
                currentCalendarDate.setMonth(currentCalendarDate.getMonth() + 1);
            }
            renderCalendar();
        });
    }
    if (todayMonthBtn) {
        todayMonthBtn.addEventListener('click', () => {
            currentCalendarDate = new Date();
            renderCalendar();
        });
    }

    document.querySelectorAll('.cal-view-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const view = btn.getAttribute('data-cal-view');
            if (view) setCalendarView(view);
        });
    });

    const settingsModal = document.getElementById('settings-modal');
    const openSettingsBtn = document.getElementById('btn-open-settings');
    const openProfileBtn = document.getElementById('btn-open-profile');
    const closeSettingsBtn = document.getElementById('btn-close-settings');
    const googleSsoBtn = document.getElementById('btn-google-sso-modal');
    const profileUserName = document.getElementById('profile-user-name');
    const notifBadge = document.getElementById('notif-badge');

    let gatewayPollTimer = null;

    function openSettingsModal() {
        if (settingsModal) {
            if (typeof settingsModal.showModal === 'function') settingsModal.showModal();
            else settingsModal.setAttribute('open', '');
            loadTelegramSettings();
            loadDiscordSettings();
            loadWhatsAppSettings();
        }
    }

    function closeSettingsModal() {
        if (settingsModal) {
            if (typeof settingsModal.close === 'function') settingsModal.close();
            else settingsModal.removeAttribute('open');
            stopGatewayPolling();
        }
    }

    const waGatewayCard = document.getElementById('wa-gateway-status-card');
    const waStatusIndicator = document.getElementById('wa-status-indicator');
    const waStatusLabel = document.getElementById('wa-status-label');
    const btnWaReconnect = document.getElementById('btn-wa-reconnect');
    const waQrContainer = document.getElementById('wa-qr-container');
    const waQrImg = document.getElementById('wa-qr-img');

    const btnTargetPersonal = document.getElementById('btn-target-personal');
    const btnTargetGroup = document.getElementById('btn-target-group');
    const waPersonalPanel = document.getElementById('wa-personal-panel');
    const waGroupPanel = document.getElementById('wa-group-panel');
    const selectWaGroup = document.getElementById('select-wa-group');
    const btnRefreshGroups = document.getElementById('btn-refresh-groups');

    const waPhoneInput = document.getElementById('wa-phone-number');
    const waCheckEnable = document.getElementById('check-enable-wa');
    const waSaveBtn = document.getElementById('btn-save-wa');
    const waTestBtn = document.getElementById('btn-test-wa');
    const waStatusAlert = document.getElementById('wa-status-alert');

    let currentWaTarget = 'personal';
    let cachedWaGroups = [];
    let lastGatewayConnection = '';

    async function checkGatewayStatus() {
        try {
            const res = await fetch('api/whatsapp.php?action=get_gateway_status');
            const json = await res.json();
            const data = json.data || {};

            if (waStatusIndicator && waStatusLabel) {
                waStatusIndicator.className = 'wa-status-dot';

                if (data.connection === 'CONNECTED') {
                    waStatusIndicator.classList.add('wa-dot-connected');
                    const userNum = data.user ? `+${data.user}` : 'Aktif';
                    waStatusLabel.innerHTML = `WhatsApp Terhubung: <strong>${escapeHtml(userNum)}</strong>`;
                    if (waQrContainer) waQrContainer.style.display = 'none';
                    if (btnWaReconnect) {
                        btnWaReconnect.style.display = 'inline-block';
                        btnWaReconnect.textContent = 'Putus Tautan';
                    }

                    // Jika baru saja bertransisi dari scan QR ke connected, muat grup otomatis
                    if (lastGatewayConnection && lastGatewayConnection !== 'CONNECTED') {
                        loadWhatsAppGroups();
                        showToast('WhatsApp berhasil terhubung!', 'success');
                    }
                } else if (data.connection === 'SCAN_QR') {
                    waStatusIndicator.classList.add('wa-dot-scan');
                    waStatusLabel.innerHTML = '<strong>Menunggu Scan QR Code</strong>';
                    if (btnWaReconnect) btnWaReconnect.style.display = 'none';

                    if (data.qr_data_url && waQrImg && waQrContainer) {
                        waQrImg.src = data.qr_data_url;
                        waQrContainer.style.display = 'block';
                    }
                } else if (data.connection === 'INITIALIZING') {
                    waStatusIndicator.classList.add('wa-dot-scan');
                    waStatusLabel.textContent = 'Memulai gateway WhatsApp...';
                    if (waQrContainer) waQrContainer.style.display = 'none';
                    if (btnWaReconnect) btnWaReconnect.style.display = 'none';
                } else {
                    waStatusIndicator.classList.add('wa-dot-offline');
                    waStatusLabel.innerHTML = '<span style="color:#f87171;">Gateway Offline (Port 2785)</span>';
                    if (waQrContainer) waQrContainer.style.display = 'none';
                    if (btnWaReconnect) {
                        btnWaReconnect.style.display = 'inline-block';
                        btnWaReconnect.textContent = 'Cek Ulang';
                    }
                }

                lastGatewayConnection = data.connection || '';
            }
        } catch (err) {
            if (waStatusIndicator && waStatusLabel) {
                waStatusIndicator.className = 'wa-status-dot wa-dot-offline';
                waStatusLabel.innerHTML = '<span style="color:#f87171;">Gateway Offline</span>';
            }
        }
    }

    function startGatewayPolling() {
        stopGatewayPolling();
        checkGatewayStatus();
        gatewayPollTimer = setInterval(checkGatewayStatus, 10000);
    }

    function stopGatewayPolling() {
        if (gatewayPollTimer) {
            clearInterval(gatewayPollTimer);
            gatewayPollTimer = null;
        }
    }

    if (btnWaReconnect) {
        btnWaReconnect.addEventListener('click', async () => {
            if (btnWaReconnect.textContent.includes('Cek')) {
                btnWaReconnect.textContent = 'Memeriksa...';
                await checkGatewayStatus();
                return;
            }

            if (!confirm('Apakah Anda yakin ingin memutus tautan WhatsApp ini untuk menghubungkan nomor baru?')) {
                return;
            }

            btnWaReconnect.textContent = 'Memutus...';
            btnWaReconnect.disabled = true;
            try {
                const res = await fetch('api/whatsapp.php?action=disconnect_gateway', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-Token': getCsrfToken() }
                });
                const data = await res.json();
                showToast(data.message || 'Tautan WhatsApp telah diputus.', 'info');
                setTimeout(checkGatewayStatus, 1500);
            } catch (e) {
                showToast('Gagal memutus tautan WhatsApp.', 'danger');
            } finally {
                btnWaReconnect.disabled = false;
            }
        });
    }

    function setWaTarget(target) {
        currentWaTarget = target;
        if (target === 'group') {
            if (btnTargetPersonal) {
                btnTargetPersonal.classList.remove('active');
                btnTargetPersonal.setAttribute('aria-selected', 'false');
            }
            if (btnTargetGroup) {
                btnTargetGroup.classList.add('active');
                btnTargetGroup.setAttribute('aria-selected', 'true');
            }
            if (waPersonalPanel) waPersonalPanel.style.display = 'none';
            if (waGroupPanel) waGroupPanel.style.display = 'block';

            if (cachedWaGroups.length === 0) {
                loadWhatsAppGroups();
            }
        } else {
            if (btnTargetPersonal) {
                btnTargetPersonal.classList.add('active');
                btnTargetPersonal.setAttribute('aria-selected', 'true');
            }
            if (btnTargetGroup) {
                btnTargetGroup.classList.remove('active');
                btnTargetGroup.setAttribute('aria-selected', 'false');
            }
            if (waPersonalPanel) waPersonalPanel.style.display = 'block';
            if (waGroupPanel) waGroupPanel.style.display = 'none';
        }
    }

    if (btnTargetPersonal) {
        btnTargetPersonal.addEventListener('click', () => setWaTarget('personal'));
    }
    if (btnTargetGroup) {
        btnTargetGroup.addEventListener('click', () => setWaTarget('group'));
    }
    if (btnRefreshGroups) {
        btnRefreshGroups.addEventListener('click', () => {
            const currentSelected = selectWaGroup ? selectWaGroup.value : '';
            loadWhatsAppGroups(currentSelected);
        });
    }

    async function loadWhatsAppGroups(selectedGroupId = '') {
        if (!selectWaGroup) return;
        selectWaGroup.disabled = true;
        selectWaGroup.innerHTML = '<option value="">-- Sedang memuat grup WhatsApp... --</option>';
        try {
            const res = await fetch('api/whatsapp.php?action=get_groups');
            const data = await res.json();
            if (data.status === 'success' && Array.isArray(data.data)) {
                cachedWaGroups = data.data;
                if (cachedWaGroups.length === 0) {
                    selectWaGroup.innerHTML = '<option value="">(Tidak ada grup WhatsApp yang ditemukan)</option>';
                } else {
                    let optionsHtml = '<option value="">-- Pilih Grup WhatsApp --</option>';
                    cachedWaGroups.forEach(g => {
                        const isSel = (g.id === selectedGroupId) ? 'selected' : '';
                        const memberText = g.participants_count ? ` (${g.participants_count} anggota)` : '';
                        optionsHtml += `<option value="${escapeHtml(g.id)}" ${isSel}>${escapeHtml(g.name)}${memberText}</option>`;
                    });
                    selectWaGroup.innerHTML = optionsHtml;
                }
            } else {
                selectWaGroup.innerHTML = '<option value="">-- Gagal memuat grup (Pastikan WhatsApp terhubung) --</option>';
            }
        } catch (e) {
            selectWaGroup.innerHTML = '<option value="">-- Error koneksi gateway WhatsApp --</option>';
        } finally {
            selectWaGroup.disabled = false;
        }
    }

    function showWaAlert(message, type = 'success', extraHtml = '') {
        if (!waStatusAlert) return;
        waStatusAlert.style.display = 'block';
        if (type === 'success') {
            waStatusAlert.style.background = 'rgba(16, 185, 129, 0.15)';
            waStatusAlert.style.border = '1px solid rgba(16, 185, 129, 0.35)';
            waStatusAlert.style.color = '#34d399';
            waStatusAlert.innerHTML = `<div><strong>✓ Berhasil:</strong> ${escapeHtml(message)}</div>${extraHtml}`;
        } else if (type === 'warning') {
            waStatusAlert.style.background = 'rgba(245, 158, 11, 0.15)';
            waStatusAlert.style.border = '1px solid rgba(245, 158, 11, 0.35)';
            waStatusAlert.style.color = '#fbbf24';
            waStatusAlert.innerHTML = `<div><strong>⚠️ Perhatian:</strong> ${escapeHtml(message)}</div>${extraHtml}`;
        } else {
            waStatusAlert.style.background = 'rgba(239, 68, 68, 0.15)';
            waStatusAlert.style.border = '1px solid rgba(239, 68, 68, 0.35)';
            waStatusAlert.style.color = '#f87171';
            waStatusAlert.innerHTML = `<div><strong>✕ Gagal:</strong> ${escapeHtml(message)}</div>${extraHtml}`;
        }
    }

    // =========================================================================
    // Multi-Channel Notification Switcher (Telegram vs Discord vs WhatsApp)
    // =========================================================================
    const tabChannelTelegram = document.getElementById('tab-channel-telegram');
    const tabChannelDiscord = document.getElementById('tab-channel-discord');
    const tabChannelWhatsapp = document.getElementById('tab-channel-whatsapp');
    const panelChannelTelegram = document.getElementById('panel-channel-telegram');
    const panelChannelDiscord = document.getElementById('panel-channel-discord');
    const panelChannelWhatsapp = document.getElementById('panel-channel-whatsapp');

    function switchNotifChannel(channel) {
        const tabs = [
            { name: 'telegram', tab: tabChannelTelegram, panel: panelChannelTelegram },
            { name: 'discord', tab: tabChannelDiscord, panel: panelChannelDiscord },
            { name: 'whatsapp', tab: tabChannelWhatsapp, panel: panelChannelWhatsapp }
        ];
        tabs.forEach(item => {
            const isActive = item.name === channel;
            if (item.tab) {
                item.tab.classList.toggle('active', isActive);
                item.tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
            }
            if (item.panel) {
                item.panel.style.display = isActive ? 'flex' : 'none';
            }
        });
    }

    if (tabChannelTelegram) {
        tabChannelTelegram.addEventListener('click', () => switchNotifChannel('telegram'));
    }
    if (tabChannelDiscord) {
        tabChannelDiscord.addEventListener('click', () => switchNotifChannel('discord'));
    }
    if (tabChannelWhatsapp) {
        tabChannelWhatsapp.addEventListener('click', () => switchNotifChannel('whatsapp'));
    }

    // =========================================================================
    // Telegram Notification Handler (Publik / Seluruh Pengguna)
    // =========================================================================
    const tgChatIdInput = document.getElementById('tg-chat-id');
    const tgPhoneWarning = document.getElementById('tg-phone-warning');
    const tgCheckEnable = document.getElementById('check-enable-tg');
    const tgSaveBtn = document.getElementById('btn-save-tg');
    const tgTestBtn = document.getElementById('btn-test-tg');
    const tgStatusAlert = document.getElementById('tg-status-alert');
    const tgBotNameLabel = document.getElementById('tg-bot-name-label');

    if (tgChatIdInput) {
        tgChatIdInput.addEventListener('input', () => {
            const val = tgChatIdInput.value.trim();
            if (val.startsWith('08') || val.startsWith('628') || val.startsWith('+62')) {
                if (tgPhoneWarning) tgPhoneWarning.style.display = 'block';
            } else {
                if (tgPhoneWarning) tgPhoneWarning.style.display = 'none';
            }
        });
    }

    function showTgAlert(message, type = 'info', extraHtml = '') {
        if (!tgStatusAlert) return;
        tgStatusAlert.style.display = 'block';
        if (type === 'success') {
            tgStatusAlert.style.background = 'rgba(56, 189, 248, 0.12)';
            tgStatusAlert.style.border = '1px solid rgba(56, 189, 248, 0.35)';
            tgStatusAlert.style.color = '#38bdf8';
            tgStatusAlert.innerHTML = `<div><strong>✓ Berhasil:</strong> ${escapeHtml(message)}</div>${extraHtml}`;
        } else if (type === 'warning') {
            tgStatusAlert.style.background = 'rgba(245, 158, 11, 0.12)';
            tgStatusAlert.style.border = '1px solid rgba(245, 158, 11, 0.35)';
            tgStatusAlert.style.color = '#fbbf24';
            tgStatusAlert.innerHTML = `<div><strong>⚠ Perhatian:</strong> ${escapeHtml(message)}</div>${extraHtml}`;
        } else {
            tgStatusAlert.style.background = 'rgba(239, 68, 68, 0.12)';
            tgStatusAlert.style.border = '1px solid rgba(239, 68, 68, 0.35)';
            tgStatusAlert.style.color = '#f87171';
            tgStatusAlert.innerHTML = `<div><strong>✕ Gagal:</strong> ${escapeHtml(message)}</div>${extraHtml}`;
        }
    }

    async function loadTelegramSettings() {
        try {
            const res = await fetch('api/telegram.php?action=get_settings');
            const json = await res.json();
            if (json.status === 'success' && json.data) {
                const d = json.data;
                if (tgChatIdInput) tgChatIdInput.value = d.telegram_chat_id || '';
                if (tgCheckEnable) tgCheckEnable.checked = !!d.telegram_notification_enabled;

                if (d.bot_info && d.bot_info.bot_username && tgBotNameLabel) {
                    tgBotNameLabel.textContent = `@${d.bot_info.bot_username}`;
                }

                if (d.telegram_chat_id && tgStatusAlert) {
                    showTgAlert(`Chat ID aktif: ${d.telegram_chat_id}`, 'success');
                }
            }
        } catch (e) {
            console.warn('Gagal memuat preferensi Telegram', e);
        }
    }

    if (tgSaveBtn) {
        tgSaveBtn.addEventListener('click', async () => {
            const chatId = tgChatIdInput ? tgChatIdInput.value.trim() : '';
            const enabled = tgCheckEnable ? tgCheckEnable.checked : true;

            const originalHtml = tgSaveBtn.innerHTML;
            tgSaveBtn.disabled = true;
            tgSaveBtn.innerHTML = '<span>Menyimpan...</span>';

            try {
                const res = await fetch('api/telegram.php?action=save_settings', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify({
                        telegram_chat_id: chatId,
                        telegram_enabled: enabled ? 1 : 0
                    })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast('Pengaturan Telegram berhasil disimpan!', 'success');
                    showTgAlert(data.message || 'Pengaturan berhasil disimpan!', 'success');
                } else {
                    showToast(data.message || 'Gagal menyimpan pengaturan Telegram.', 'warning');
                    showTgAlert(data.message || 'Gagal menyimpan pengaturan.', 'warning');
                }
            } catch (err) {
                showToast('Terjadi kesalahan jaringan.', 'danger');
                showTgAlert('Gagal menyimpan pengaturan Telegram (kesalahan koneksi).', 'danger');
            } finally {
                tgSaveBtn.disabled = false;
                tgSaveBtn.innerHTML = originalHtml;
            }
        });
    }

    if (tgTestBtn) {
        tgTestBtn.addEventListener('click', async () => {
            const chatId = tgChatIdInput ? tgChatIdInput.value.trim() : '';
            if (!chatId) {
                showTgAlert('Silakan masukkan Chat ID Telegram Anda terlebih dahulu.', 'warning');
                if (tgChatIdInput) tgChatIdInput.focus();
                return;
            }

            if (chatId.startsWith('08') || chatId.startsWith('628') || chatId.startsWith('+62')) {
                showTgAlert('Perhatian: Anda memasukkan nomor telepon HP. Chat ID Telegram bukan nomor HP, melainkan deretan angka ID unik akun. Silakan cari bot @userinfobot di Telegram untuk melihat ID Anda.', 'warning');
                return;
            }

            const originalHtml = tgTestBtn.innerHTML;
            tgTestBtn.disabled = true;
            tgTestBtn.innerHTML = '<span>Mengirim...</span>';

            try {
                const res = await fetch('api/telegram.php?action=send_test', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify({ telegram_chat_id: chatId })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast('Pesan uji coba terkirim ke Telegram!', 'success');
                    showTgAlert('Pesan uji coba berhasil terkirim ke Telegram Anda! Silakan periksa aplikasi Telegram Anda.', 'success');
                } else {
                    showToast(data.message || 'Gagal mengirim pesan uji coba.', 'warning');
                    showTgAlert(data.message || 'Gagal mengirim pesan uji coba.', 'warning');
                }
            } catch (err) {
                showToast('Gagal menghubungi Telegram API.', 'danger');
                showTgAlert('Gagal menghubungi Telegram Bot API.', 'danger');
            } finally {
                tgTestBtn.disabled = false;
                tgTestBtn.innerHTML = originalHtml;
            }
        });
    }

    // =========================================================================
    // Discord Webhook Notification Handler (Publik / Seluruh Pengguna)
    // =========================================================================
    const discordWebhookInput = document.getElementById('discord-webhook-url');
    const discordCheckEnable = document.getElementById('check-enable-discord');
    const discordSaveBtn = document.getElementById('btn-save-discord');
    const discordTestBtn = document.getElementById('btn-test-discord');
    const discordStatusAlert = document.getElementById('discord-status-alert');

    function showDiscordAlert(message, type = 'info') {
        if (!discordStatusAlert) return;
        discordStatusAlert.style.display = 'block';
        if (type === 'success') {
            discordStatusAlert.style.background = 'rgba(88, 101, 242, 0.14)';
            discordStatusAlert.style.border = '1px solid rgba(88, 101, 242, 0.4)';
            discordStatusAlert.style.color = '#a5b4fc';
            discordStatusAlert.innerHTML = `<div><strong>✓ Berhasil:</strong> ${escapeHtml(message)}</div>`;
        } else if (type === 'warning') {
            discordStatusAlert.style.background = 'rgba(245, 158, 11, 0.12)';
            discordStatusAlert.style.border = '1px solid rgba(245, 158, 11, 0.35)';
            discordStatusAlert.style.color = '#fbbf24';
            discordStatusAlert.innerHTML = `<div><strong>⚠ Perhatian:</strong> ${escapeHtml(message)}</div>`;
        } else {
            discordStatusAlert.style.background = 'rgba(239, 68, 68, 0.12)';
            discordStatusAlert.style.border = '1px solid rgba(239, 68, 68, 0.35)';
            discordStatusAlert.style.color = '#f87171';
            discordStatusAlert.innerHTML = `<div><strong>✕ Gagal:</strong> ${escapeHtml(message)}</div>`;
        }
    }

    async function loadDiscordSettings() {
        try {
            const res = await fetch('api/discord.php?action=get_settings');
            const data = await res.json();
            if (data.status === 'success' && data.data) {
                if (discordWebhookInput) discordWebhookInput.value = data.data.discord_webhook_url || '';
                if (discordCheckEnable) discordCheckEnable.checked = !!data.data.discord_notification_enabled;
                if (data.data.discord_webhook_url && discordStatusAlert) {
                    showDiscordAlert('Webhook Discord terhubung & siap menerima pengingat.', 'success');
                }
            }
        } catch (err) {
            console.warn('Gagal memuat pengaturan Discord:', err);
        }
    }

    if (discordSaveBtn) {
        discordSaveBtn.addEventListener('click', async () => {
            const webhookUrl = discordWebhookInput ? discordWebhookInput.value.trim() : '';
            const enabled = discordCheckEnable ? discordCheckEnable.checked : true;

            const originalHtml = discordSaveBtn.innerHTML;
            discordSaveBtn.disabled = true;
            discordSaveBtn.innerHTML = '<span>Menyimpan...</span>';

            try {
                const res = await fetch('api/discord.php?action=save_settings', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify({
                        discord_webhook_url: webhookUrl,
                        discord_notification_enabled: enabled
                    })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast(data.message || 'Pengaturan Discord disimpan!', 'success');
                    showDiscordAlert(data.message || 'Pengaturan Discord disimpan!', 'success');
                } else {
                    showToast(data.message || 'Gagal menyimpan pengaturan Discord.', 'warning');
                    showDiscordAlert(data.message || 'Gagal menyimpan pengaturan Discord.', 'warning');
                }
            } catch (err) {
                showToast('Gagal menghubungi server.', 'danger');
                showDiscordAlert('Gagal menghubungi server.', 'danger');
            } finally {
                discordSaveBtn.disabled = false;
                discordSaveBtn.innerHTML = originalHtml;
            }
        });
    }

    if (discordTestBtn) {
        discordTestBtn.addEventListener('click', async () => {
            const webhookUrl = discordWebhookInput ? discordWebhookInput.value.trim() : '';
            const originalHtml = discordTestBtn.innerHTML;
            discordTestBtn.disabled = true;
            discordTestBtn.innerHTML = '<span>Mengirim...</span>';

            try {
                const res = await fetch('api/discord.php?action=send_test', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify({ discord_webhook_url: webhookUrl })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast(data.message || 'Pesan uji coba terkirim ke Discord!', 'success');
                    showDiscordAlert(data.message || 'Pesan uji coba terkirim ke Discord!', 'success');
                } else {
                    showToast(data.message || 'Gagal mengirim pesan uji coba.', 'warning');
                    showDiscordAlert(data.message || 'Gagal mengirim pesan uji coba.', 'warning');
                }
            } catch (err) {
                showToast('Gagal menghubungi Discord Webhook API.', 'danger');
                showDiscordAlert('Gagal menghubungi Discord Webhook API.', 'danger');
            } finally {
                discordTestBtn.disabled = false;
                discordTestBtn.innerHTML = originalHtml;
            }
        });
    }

    async function loadWhatsAppSettings() {
        try {
            const res = await fetch('api/whatsapp.php?action=get_settings');
            const data = await res.json();
            if (data.status === 'success' && data.data) {
                const d = data.data;
                if (d.restricted) {
                    stopGatewayPolling();
                    return;
                }
                startGatewayPolling();
                if (waPhoneInput) waPhoneInput.value = d.phone_number || '';
                if (waCheckEnable) waCheckEnable.checked = !!d.wa_notification_enabled;

                const targetType = d.wa_target_type || 'personal';
                setWaTarget(targetType);

                if (targetType === 'group' && d.wa_group_id) {
                    await loadWhatsAppGroups(d.wa_group_id);
                    if (waStatusAlert) {
                        showWaAlert(`Tujuan aktif: Grup "${d.wa_group_name || d.wa_group_id}"`, 'success');
                    }
                } else if (d.phone_number && waStatusAlert) {
                    showWaAlert(`Tujuan aktif: Chat Pribadi (${d.phone_number})`, 'success');
                }
            }
        } catch (e) {
            console.warn('Gagal memuat preferensi WhatsApp', e);
        }
    }

    // Panggil saat awal render agar data siap
    loadTelegramSettings();
    loadWhatsAppSettings();

    if (openSettingsBtn) {
        openSettingsBtn.addEventListener('click', () => {
            openSettingsModal();
        });
    }
    if (openProfileBtn) {
        openProfileBtn.addEventListener('click', () => {
            openSettingsModal();
        });
    }
    if (closeSettingsBtn) closeSettingsBtn.addEventListener('click', closeSettingsModal);

    if (waSaveBtn) {
        waSaveBtn.addEventListener('click', async () => {
            const targetType = currentWaTarget;
            const phone = waPhoneInput ? waPhoneInput.value.trim() : '';
            const enabled = waCheckEnable ? waCheckEnable.checked : false;
            let groupId = '';
            let groupName = '';

            if (targetType === 'group' && selectWaGroup) {
                groupId = selectWaGroup.value;
                const selectedOpt = selectWaGroup.options[selectWaGroup.selectedIndex];
                if (selectedOpt && selectedOpt.value) {
                    groupName = selectedOpt.text.replace(/\s\(\d+\sanggota\)$/, '').trim();
                }
                if (!groupId) {
                    showWaAlert('Silakan pilih salah satu Grup WhatsApp dari daftar terlebih dahulu.', 'warning');
                    return;
                }
            }

            waSaveBtn.disabled = true;
            const originalSaveHtml = waSaveBtn.innerHTML;
            waSaveBtn.innerHTML = `
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="spin-anim" aria-hidden="true">
                    <line x1="12" y1="2" x2="12" y2="6"></line>
                    <line x1="12" y1="18" x2="12" y2="22"></line>
                    <line x1="4.93" y1="4.93" x2="7.76" y2="7.76"></line>
                    <line x1="16.24" y1="16.24" x2="19.07" y2="19.07"></line>
                    <line x1="2" y1="12" x2="6" y2="12"></line>
                    <line x1="18" y1="12" x2="22" y2="12"></line>
                    <line x1="4.93" y1="19.07" x2="7.76" y2="16.24"></line>
                    <line x1="16.24" y1="7.76" x2="19.07" y2="4.93"></line>
                </svg>
                <span>Menyimpan...</span>
            `;
            try {
                const res = await fetch('api/whatsapp.php?action=save_settings', {
                    method: 'POST',
                    headers: { 
                        'Content-Type': 'application/json', 
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify({
                        target_type: targetType,
                        wa_target_type: targetType,
                        phone: phone,
                        phone_number: phone,
                        group_id: groupId,
                        wa_group_id: groupId,
                        group_name: groupName,
                        wa_group_name: groupName,
                        wa_enabled: enabled,
                        wa_notification_enabled: enabled
                    })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    const desc = (targetType === 'group') ? `Grup "${groupName}"` : `Nomor WhatsApp ${phone}`;
                    showWaAlert(data.message || `Pengaturan notifikasi ${desc} berhasil disimpan!`, 'success');
                    showToast('Pengaturan WhatsApp berhasil disimpan!', 'success');
                    waSaveBtn.innerHTML = `
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <span>Tersimpan!</span>
                    `;
                    setTimeout(() => {
                        waSaveBtn.disabled = false;
                        waSaveBtn.innerHTML = originalSaveHtml;
                    }, 2200);
                } else {
                    showWaAlert(data.message || 'Gagal menyimpan pengaturan WhatsApp.', 'danger');
                    showToast(data.message || 'Gagal menyimpan pengaturan WhatsApp.', 'warning');
                    waSaveBtn.disabled = false;
                    waSaveBtn.innerHTML = originalSaveHtml;
                }
            } catch (err) {
                showWaAlert('Terjadi kesalahan jaringan saat menyimpan pengaturan.', 'danger');
                showToast('Gagal menyimpan pengaturan WhatsApp.', 'danger');
                waSaveBtn.disabled = false;
                waSaveBtn.innerHTML = originalSaveHtml;
            }
        });
    }

    if (waTestBtn) {
        waTestBtn.addEventListener('click', async () => {
            const targetType = currentWaTarget;
            const phone = waPhoneInput ? waPhoneInput.value.trim() : '';
            let groupId = '';
            let groupName = '';

            if (targetType === 'group' && selectWaGroup) {
                groupId = selectWaGroup.value;
                const selectedOpt = selectWaGroup.options[selectWaGroup.selectedIndex];
                if (selectedOpt && selectedOpt.value) {
                    groupName = selectedOpt.text.replace(/\s\(\d+\sanggota\)$/, '').trim();
                }
                if (!groupId) {
                    showWaAlert('Silakan pilih salah satu Grup WhatsApp sebelum mengirim uji coba.', 'warning');
                    return;
                }
            }

            waTestBtn.disabled = true;
            const originalHtml = waTestBtn.innerHTML;
            waTestBtn.innerHTML = '<span>Mengirim Uji Coba...</span>';
            try {
                const res = await fetch('api/whatsapp.php?action=send_test', {
                    method: 'POST',
                    headers: { 
                        'Content-Type': 'application/json', 
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify({ 
                        target_type: targetType,
                        phone: phone, 
                        phone_number: phone,
                        group_id: groupId,
                        group_name: groupName
                    })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    const destDesc = (targetType === 'group') ? `ke grup "${groupName}"!` : 'ke WhatsApp Anda!';
                    showWaAlert(data.message || `Pesan uji coba berhasil dikirim ${destDesc}`, 'success');
                    showToast('Pesan uji coba terkirim ke WhatsApp!', 'success');
                } else {
                    const extra = '<div style="margin-top:6px; font-size: 0.78rem; opacity: 0.9;"><strong>Catatan Gateway:</strong> Pastikan WhatsApp Gateway &amp; Cloudflare Tunnel aktif dan bot sudah menjadi anggota grup.</div>';
                    showWaAlert(data.message || 'Gagal mengirim pesan uji coba.', 'warning', extra);
                    showToast(data.message || 'Gagal mengirim pesan uji coba.', 'warning');
                }
            } catch (err) {
                const extra = '<div style="margin-top:6px; font-size: 0.78rem; opacity: 0.9;">WhatsApp Gateway tidak merespons. Jalankan gateway &amp; tunnel terlebih dahulu.</div>';
                showWaAlert('Gagal menghubungi WhatsApp Gateway.', 'danger', extra);
                showToast('Gagal menghubungi WhatsApp Gateway.', 'danger');
            } finally {
                waTestBtn.disabled = false;
                waTestBtn.innerHTML = originalHtml;
            }
        });
    }

    if (googleSsoBtn) {
        googleSsoBtn.addEventListener('click', () => {
            window.location.href = 'auth/google.php';
        });
    }

    const notifDashboardBtn = document.getElementById('btn-dashboard-enable-notif');
    if (notifDashboardBtn) {
        notifDashboardBtn.addEventListener('click', async () => {
            if (!('Notification' in window)) {
                showToast('Browser Anda belum mendukung Web Notification API.', 'info');
                return;
            }
            try {
                const perm = await Notification.requestPermission();
                if (perm === 'granted') {
                    localStorage.setItem(STORAGE_KEY_NOTIF, 'granted');
                    if (notifBadge) notifBadge.classList.add('active');
                    new Notification('TaskTrack: Notifikasi Aktif', {
                        body: 'Pengingat deadline otomatis H-1 dan H-3 jam sebelum waktu pengumpulan telah diaktifkan.',
                        icon: 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" rx="8" fill="%23141720"/><path d="M10 16.5L14 20.5L22 11" stroke="%23facc15" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>'
                    });
                    showToast('Izin notifikasi berhasil diaktifkan!', 'success');
                }
            } catch (e) {
                console.error('Izin notifikasi gagal', e);
            }
        });
    }

    if (window.Notification && Notification.permission === 'granted') {
        if (notifBadge) notifBadge.classList.add('active');
    }

    // Inisialisasi Manajemen Portal Perkuliahan Kustom (Default Kosong)
    initPortalManager();

    switchView('view-dashboard');
}

// =========================================================================
// Custom Campus Portals Management (Per-User, Default: Empty)
// =========================================================================
function initPortalManager() {
    const userEmailEl = document.getElementById('profile-user-email');
    const userKey = userEmailEl && userEmailEl.textContent.trim() 
        ? userEmailEl.textContent.trim().toLowerCase().replace(/[^a-z0-9]/g, '_') 
        : 'default';
    const STORAGE_KEY_PORTALS = `tasktrack_portals_${userKey}`;

    const portalListEl = document.getElementById('sidebar-portal-list');
    const portalEmptyEl = document.getElementById('portal-empty-notice');
    const addPortalBtn = document.getElementById('btn-add-portal-trigger');
    const quickAddPortalBtn = document.getElementById('btn-portal-quick-add');
    const portalModal = document.getElementById('portal-modal');
    const closePortalModalBtn = document.getElementById('btn-close-portal-modal');
    const cancelPortalBtn = document.getElementById('btn-cancel-portal');
    const portalForm = document.getElementById('portal-form');

    function loadPortals() {
        const stored = localStorage.getItem(STORAGE_KEY_PORTALS);
        if (!stored) return []; // Default kosong untuk akun baru
        try {
            const parsed = JSON.parse(stored);
            return Array.isArray(parsed) ? parsed : [];
        } catch (_) {
            return [];
        }
    }

    function savePortals(portals) {
        localStorage.setItem(STORAGE_KEY_PORTALS, JSON.stringify(portals));
    }

    function renderPortals() {
        if (!portalListEl) return;
        const portals = loadPortals();

        if (portals.length === 0) {
            portalListEl.innerHTML = '';
            if (portalEmptyEl) portalEmptyEl.style.display = 'flex';
            return;
        }

        if (portalEmptyEl) portalEmptyEl.style.display = 'none';

        portalListEl.innerHTML = portals.map(p => {
            const safeName = escapeHtml(p.name);
            const safePortalUrl = safeUrl(p.url) || '#';
            const color = escapeHtml(p.color || '#3b82f6');
            return `
                <li>
                    <div class="sidebar-portal-item">
                        <a href="${safePortalUrl}" target="_blank" rel="noopener noreferrer" class="sidebar-external-link" title="${safeName} (${safePortalUrl})">
                            <span class="portal-indicator-dot" style="background: ${color};" aria-hidden="true"></span>
                            <span>${safeName}</span>
                            <svg class="ext-arrow" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                        </a>
                        <button type="button" class="btn-delete-portal" data-id="${escapeHtml(p.id)}" title="Hapus portal ${safeName}" aria-label="Hapus portal ${safeName}">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                        </button>
                    </div>
                </li>
            `;
        }).join('');

        portalListEl.querySelectorAll('.btn-delete-portal').forEach(btn => {
            btn.addEventListener('click', async (e) => {
                e.stopPropagation();
                const id = btn.getAttribute('data-id');
                const pList = loadPortals();
                const targetP = pList.find(p => p.id === id);
                const pName = targetP ? targetP.name : 'ini';

                const confirmed = await showConfirmModal({
                    title: 'Hapus Portal Perkuliahan',
                    message: `Hapus tautan portal "${pName}" dari daftar pintasan sidebar?`,
                    confirmText: 'Hapus Portal',
                    cancelText: 'Batal',
                    danger: true
                });

                if (confirmed) {
                    const updated = pList.filter(p => p.id !== id);
                    savePortals(updated);
                    renderPortals();
                    announce('Portal berhasil dihapus');
                    showToast(`Portal "${pName}" berhasil dihapus`, 'success');
                }
            });
        });
    }

    function openPortalModal() {
        if (!portalModal) return;
        if (portalForm) portalForm.reset();
        if (typeof portalModal.showModal === 'function') {
            try { portalModal.showModal(); } catch (_) { portalModal.setAttribute('open', ''); }
        } else {
            portalModal.setAttribute('open', '');
        }
        setTimeout(() => {
            const inputName = document.getElementById('input-portal-name');
            if (inputName) inputName.focus();
        }, 60);
    }

    function closePortalModal() {
        if (!portalModal) return;
        try {
            if (typeof portalModal.close === 'function') portalModal.close();
        } catch (_) {}
        portalModal.removeAttribute('open');
    }

    if (addPortalBtn) addPortalBtn.addEventListener('click', openPortalModal);
    if (quickAddPortalBtn) quickAddPortalBtn.addEventListener('click', openPortalModal);
    if (closePortalModalBtn) closePortalModalBtn.addEventListener('click', closePortalModal);
    if (cancelPortalBtn) cancelPortalBtn.addEventListener('click', closePortalModal);

    if (portalModal) {
        portalModal.addEventListener('click', (e) => {
            if (e.target === portalModal) closePortalModal();
        });
    }

    if (portalForm) {
        portalForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const nameInput = document.getElementById('input-portal-name');
            const urlInput = document.getElementById('input-portal-url');
            const colorSelect = document.getElementById('select-portal-color');

            const name = (nameInput?.value || '').trim();
            let url = (urlInput?.value || '').trim();
            const color = colorSelect?.value || '#3b82f6';

            if (!name) {
                showToast('Nama portal wajib diisi.', 'danger');
                nameInput?.focus();
                return;
            }

            if (!url) {
                showToast('URL tautan wajib diisi.', 'danger');
                urlInput?.focus();
                return;
            }

            // Normalisasi protokol URL jika user tidak mengetikkan http/https
            if (!/^https?:\/\//i.test(url)) {
                url = 'https://' + url;
            }

            const currentPortals = loadPortals();
            currentPortals.push({
                id: 'portal-' + Date.now(),
                name: name,
                url: url,
                color: color
            });

            savePortals(currentPortals);
            renderPortals();
            closePortalModal();
            announce(`Portal "${name}" berhasil ditambahkan`);
        });
    }

    // Render awal
    renderPortals();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initApp);
} else {
    initApp();
}
