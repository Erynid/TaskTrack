# TaskTrack - Web Tracker Tugas & Deadline Kuliah

TaskTrack adalah aplikasi visual tracker berbasis Kanban yang dirancang untuk mempermudah mahasiswa mengelola antrean tugas serta mengantisipasi batas waktu pengumpulan (deadline). Dibangun sebagai **Landing Page responsif dan aksesibel** menggunakan **PHP Standar**, **HTML5 Semantik**, **CSS Custom Properties**, **Flexbox & CSS Grid**, serta **Vanilla JavaScript**.

---

## Struktur Halaman & Komponen Reusable

Halaman dibangun menggunakan PHP standar dengan fokus semantik HTML, hierarki heading logis, serta modularitas komponen:

* **Navigasi (`<nav>`):** Navigasi responsif dengan tautan cepat menuju Beranda (`#hero`), Fitur (`#features`), Kanban Board (`#kanban-section`), dan Form Tambah Tugas (`#task-management`), dilengkapi tombol toggle menu untuk layar mobile.
* **Konten Utama (`<main id="main-content">`):** Menampung seluruh konten dan alur kerja aplikasi dengan skip link di posisi teratas.
* **4 Section Semantik:**
  1. **Section Hero (`<section id="hero">`):** Headline persuasif, CTA ganda, banner opt-in notifikasi web push, dan ringkasan metrik statistik.
  2. **Section Fitur Unggulan (`<section id="features">`):** Value proposition aplikasi menampilkan 6 keunggulan utama mahasiswa.
  3. **Section Papan Kanban (`<section id="kanban-section">`):** Workspace visual 3 kolom (To Do, In Progress, Done) dengan filter mata kuliah dan live search.
  4. **Section Form Tambah Tugas (`<section id="task-management">`):** Formulir CRUD tugas lengkap dengan link LMS dan quick paste instruksi e-learning.
* **Minimal 3 Komponen Reusable:**
  1. **`TaskCard` (`components/task-card.php` / `<article class="task-card">`):** Komponen kartu tugas independen dengan header mata kuliah, lencana urgensi waktu, judul tugas `<h4>`, countdown timer, cuplikan instruksi, link pengumpulan LMS, serta tombol aksi alur kerja (move, edit, delete).
  2. **`StatMetricCard` (`components/stat-card.php` / `<div class="metric-card">`):** Komponen kartu metrik ringkasan dengan label metrik, nilai numerik real-time, dan deskripsi konteks.
  3. **`FeatureCard` (`components/feature-card.php` / `<div class="feature-card">`):** Komponen kartu keunggulan fitur landing page dengan gelembung ikon, tag kategori, judul `<h3>`, dan deskripsi manfaat.
* **Article (`<article>`):** Komponen kartu tugas semantik independen dengan informasi mata kuliah, urgensi waktu, dan link pengumpulan.
* **Form (`<form>`):** Formulir penambahan dan pembaruan tugas dengan validasi input standar HTML5.
* **Footer (`<footer>`):** Metadata hak cipta, navigasi sekunder, serta panduan pintasan tombol keyboard.

---

## Pengujian & Dokumentasi Tampilan Multi-Device

TaskTrack telah diuji pada tiga kelompok ukuran layar utama menggunakan **CSS Grid**, **Flexbox**, **CSS Custom Properties (`:root`)**, dan **Media Queries**:

| Ukuran Layar / Viewport | Tata Letak (Grid & Flexbox) | Penyesuaian Komponen & Responsivitas | Status Uji |
| :--- | :--- | :--- | :---: |
| **Desktop**<br>(`> 1024px`, misal 1440x900) | - Header horizontal penuh dengan menu sejajar.<br>- Metrics Grid: 4 kolom sejajar.<br>- Features Grid: 3 kolom sejajar.<br>- Kanban Grid: 3 kolom sejajar (To Do, In Progress, Done).<br>- Footer: 3 kolom (Info, Navigasi, Panduan Keyboard). | Tata letak luas dengan drag-and-drop antar kolom sangat leluasa, tampilan dashboard profesional, dan efisiensi ruang optimal. | Lulus Uji |
| **Tablet**<br>(`768px - 1024px`, misal iPad 768x1024) | - Metrics Grid bertransformasi menjadi 2 kolom x 2 baris.<br>- Features Grid bertransformasi menjadi 2 kolom.<br>- Kanban Grid mengalir vertikal yang nyaman di-scroll.<br>- Footer bertransformasi menjadi 2 kolom. | Padding dan ukuran font otomatis disesuaikan proporsional, target sentuh tombol tetap nyaman tanpa elemen berhimpitan. | Lulus Uji |
| **Mobile**<br>(`< 768px`, misal iPhone/Android 375x667 - 414x896) | - Header dilengkapi tombol hamburger toggle responsif.<br>- Navigasi collapsible dapat dibuka-tutup dengan aksesibilitas `aria-expanded`.<br>- Metrics Grid, Features Grid, dan Kanban Grid bertransformasi menjadi 1 kolom (single-column flow).<br>- Form row dan tombol aksi bertumpuk vertikal (full-width). | Target sentuh tombol memenuhi standar aksesibilitas mobile (minimal 44x44px), tidak ada horizontal overflow (scroll samping tidak diinginkan). | Lulus Uji |

---

## Checklist Aksesibilitas Dasar (Accessibility Audit)

Sesuai standar WCAG 2.1 AA dan rubrik penilaian proyek:

- [x] **Hierarki Heading Teratur:** Penggunaan `<h1>` tunggal pada judul landing page, diikuti `<h2>` untuk setiap section utama, `<h3>` untuk kolom Kanban dan kartu fitur, serta `<h4>` untuk judul kartu tugas `<article>`.
- [x] **Form Labels & Associations:** Semua input form dihubungkan secara eksplisit menggunakan atribut `for` dan `id` berpasangan, dilengkapi bantuan deskripsi `aria-describedby`.
- [x] **Keyboard Navigation & :focus-visible:** Seluruh elemen interaktif (tombol, tautan, input, dan kartu) memiliki indikator visual `:focus-visible` kontras tinggi (outline 3px solid `#facc15` dengan offset 2px) yang jelas bagi pengguna navigasi keyboard (<kbd>Tab</kbd>, <kbd>Enter</kbd>, <kbd>Spasi</kbd>, <kbd>Esc</kbd>).
- [x] **Skip to Content Link:** Tautan `.skip-link` tersedia di paling atas halaman untuk melompati navigasi langsung ke `<main id="main-content">`.
- [x] **ARIA Semantics & Live Region:** Menggunakan landmark semantik (`role="banner"`, `role="contentinfo"`, `role="region"`, `role="list"`, `role="listitem"`), `aria-label`, serta elemen `<div id="a11y-announcer" aria-live="polite">` untuk mengumumkan perubahan status tugas secara real-time ke pembaca layar (screen reader).
- [x] **Kontras Warna & Teks Alternatif:** Rasio kontras teks terhadap latar belakang memenuhi standar WCAG AA (> 4.5:1). Indikator tenggat waktu tidak hanya mengandalkan warna, melainkan dilengkapi label teks eksplisit (Kritis, Perhatian, Aman, Selesai).

---

## Sistem Desain CSS Custom Properties (Dark Mode & Light Mode)

Stylesheet utama ([css/style.css](file:///c:/laragon/www/TaskTrack/css/style.css)) dibangun menggunakan design token variabel CSS dengan 2 pilihan tema tampilan:
- **Tema 1: Dark Mode (Default):**
  - Permukaan & Kanvas: `--bg-body: #0d1117;`, `--card-surface: #161b22;`, `--card-border: #30363d;`
  - Tipografi & Aksen: `--text-main: #e6edf3;`, `--accent-yellow: #238636;` (Green Action), `--brand-blue: #2f81f7;`
- **Tema 2: Light Mode:**
  - Permukaan & Kanvas: `--bg-body: #f2f3f5;`, `--card-surface: #ffffff;`, `--card-border: #e3e5e8;`
  - Tipografi & Aksen: `--text-main: #2e3338;`, `--accent-yellow: #5865f2;` (Blurple Action)
- **Indikator Skala Urgensi & Status:**
  - Kritis (< 24 Jam): `--urgency-critical: #f85149;`
  - Perhatian (< 3 Hari): `--urgency-warning: #d29922;`
  - Aman (> 3 Hari): `--urgency-safe: #2f81f7;`
  - Selesai: `--urgency-done: #3fb950;`

---

## Modul Pengolahan Data JavaScript (`js/taskProcessor.js`)

TaskTrack mengimplementasikan modul JavaScript ES6 mandiri ([js/taskProcessor.js](file:///c:/laragon/www/TaskTrack/js/taskProcessor.js)) untuk pemrosesan, transformasi, kalkulasi analitik, dan validasi data tugas perkuliahan:

1. **Array of Objects:**
   - Mengelola kumpulan objek tugas perkuliahan `{ id, title, course, deadline, status, priority, lms_url, lms_label, instructions }`.
   - Menghasilkan array of objects terstruktur pada hasil agregasi matkul (`groupTasksByCourse`) dan tugas terkayakan (`enrichTasks`).
2. **Function & Arrow Function:**
   - Fungsi reguler: `validateTask()`, `validateTaskBatch()`, `filterTasks()`, `enrichTasks()`, `sortTasks()`, `calculateTaskStatistics()`, `groupTasksByCourse()`, `groupTasksByDate()`, `parseTasksFromJSON()`, `exportTasksToJSON()`.
   - Arrow functions: `calculateRemainingHours`, `isDeadlineOverdue`, `getUrgencyLevel`, `getUrgentTasks`, `getOverdueTasks`, `getUniqueCourses`, `findTaskById`, `findTaskIndex`, `hasCriticalDeadlines`, `getTopUrgentTasks`, serta seluruh callback array methods.
3. **Method Array Relevan:**
   - `.filter()`: Pemfilteran dinamis berdasarkan matkul, status, prioritas, pencarian teks bebas, serta isolasi tugas overdue/urgent.
   - `.map()`: Transformasi data tugas terkayakan (*enriched*) dengan penambahan properti sisa jam, badge urgensi, dan ekstraksi daftar matkul unik.
   - `.reduce()`: Agregasi metrik statistik dashboard (total, jumlah per-status, jumlah per-prioritas, rasio tuntas %) dan pengelompokan (*grouping*) beban matkul serta agenda per tanggal.
   - `.find()` & `.findIndex()`: Pencarian objek tugas dan indeks posisi berdasarkan ID unik untuk alur edit dan drag-and-drop.
   - `.some()` & `.every()`: Pengecekan adanya deadline kritis (< 24 jam) menggunakan `.some()`, dan validasi integritas seluruh elemen batch menggunakan `.every()`.
   - `.sort()`: Pengurutan non-mutating berdasarkan deadline terdekat, tingkat prioritas (`high` > `medium` > `low`), atau nama judul/matkul.
   - `.slice()`: Pembatasan kuota daftar Top-N tugas paling mendesak pada ringkasan dashboard.
4. **Error Handling Terstruktur:**
   - Kelas kustom `TaskDataError` yang mewarisi `Error` bawaan JavaScript.
   - Validasi ketat tipe data (array checking, string non-kosong, validitas status & prioritas, serta validitas parsing tanggal).
   - Pengamanan operasi berisiko (parsing JSON dan kalkulasi tanggal) menggunakan blok `try...catch` dengan mekanisme pengembalian fallback aman (*graceful degradation*).
5. **Modularitas ES6 (Export / Import):**
   - Menggunakan sintaks `export` (named exports dan default export) pada `js/taskProcessor.js`.
   - Dimuat menggunakan `import` pada `js/app.js` dan dideklarasikan dengan `<script type="module" src="js/app.js"></script>` pada `index.php`.

---

## Tiga Interaksi Bermakna DOM & Event

TaskTrack menerapkan tiga interaksi bermakna berbasis DOM, Event Listener terstruktur, dan Web Storage (`localStorage`) untuk data non-sensitif sesuai instruksi:

### 1. Interaksi 1: Filter, Pencarian Live, & Sorting Data Proyek
* **Pencarian Real-Time (Live Search):**
  - **Event:** `input` pada `#search-task-input`.
  - **DOM:** Memfilter judul tugas, nama mata kuliah, dan catatan petunjuk tugas secara instan pada tampilan Kanban Board dan List View.
* **Filter Berdasarkan Kategori Mata Kuliah:**
  - **Event:** `change` pada `#filter-course-select`.
  - **DOM:** Membatasi kartu yang ditampilkan hanya untuk mata kuliah yang dipilih atau menampilkan seluruh mata kuliah (`all`). Opsi dropdown di-generate dinamis menggunakan modul `getUniqueCourses(tasks)`.
* **Pengurutan Fleksibel (Multi-Criteria Sorting):**
  - **Event:** `change` pada `#sort-task-select`.
  - **DOM:** Mengurutkan kartu tugas secara non-mutating berdasarkan:
    1. Tenggat Terdekat (`deadline-asc`)
    2. Tenggat Terjauh (`deadline-desc`)
    3. Prioritas Tertinggi (`priority-desc`)
    4. Prioritas Terendah (`priority-asc`)
    5. Judul A-Z (`title-asc`)
    6. Judul Z-A (`title-desc`)
  - **Aksesibilitas:** Setiap pembaruan hasil filter dan pengurutan diumumkan ke pembaca layar melalui elemen `#a11y-announcer`.

### 2. Interaksi 2: Tombol Detail, Pengubah Status, & Ringkasan Analitik
* **Tombol Detail Tugas (`#task-detail-modal`):**
  - **Event:** `click` pada tombol `.btn-detail` kartu tugas atau klik langsung pada judul kartu `.task-card-title`.
  - **DOM:** Membuka dialog modal semantik `<dialog>` yang menyajikan data rincian tugas secara menyeluruh: lencana prioritas, status alur kerja, tautan pengumpulan LMS aktif, hitung mundur sisa waktu, dan catatan instruksi penugasan.
  - **Salin Catatan ke Clipboard:** Tombol `#btn-copy-detail-notes` dengan Clipboard API dan feedback visual otomatis berganti menjadi label *"Tersalin!"*.
* **Aksi Perubahan Status Cepat:**
  - **Event:** `click` pada pill tombol status (`.btn-status-pill` di dalam dialog detail atau `.btn-move` di kartu).
  - **DOM & State:** Langsung memperbarui status tugas (`todo`, `inprogress`, `done`, `overdue`), memindahkan kartu ke dropzone Kanban yang relevan, memperbarui counter angka kolom, dan menyinkronkan data ke `localStorage`.
* **Tombol Ringkasan Cepat (`#summary-modal`):**
  - **Event:** `click` pada `#btn-quick-summary` di toolbar utama.
  - **DOM:** Menghitung dan merender ringkasan analitik akademik: total tugas, tugas selesai, rasio ketuntasan (%), serta grafik progress bar persentase penyelesaian per mata kuliah semester berjalan.

### 3. Interaksi 3: Preferensi Tema & Tampilan Menggunakan Web Storage (`localStorage`)
* **Penyimpanan Data Non-Sensitif:**
  - Seluruh data preferensi disimpan di browser klien tanpa melibatkan data kredensial atau informasi sensitif:
    1. `tasktrack_theme`: Pilihan tema antarmuka (`dark` untuk Dark Mode, `light` untuk Light Mode).
    2. `tasktrack_density`: Kerapatan kartu Kanban (`comfortable` atau `compact`).
    3. `tasktrack_view_mode`: Mode tampilan terakhir (`kanban` atau `list`).
    4. `tasktrack_sound_pref`: Preferensi bunyi notifikasi (`true` atau `false`).
    5. `tasktrack_agro_tasks`: Kumpulan data kartu tugas perkuliahan lokal.
* **Theme Switcher 2 Tema (Dark Mode & Light Mode):**
  - **Event:** `click` pada `#btn-theme-toggle` (header) atau `change` pada `#select-theme` (modal pengaturan).
  - **DOM:** Mengubah atribut `data-theme` pada elemen `<html>` antara `dark` (Dark Mode) dan `light` (Light Mode), yang secara instan mengganti variabel CSS Custom Properties tanpa kedipan (*zero layout shift*).
* **Restorasi State Otomatis:**
  - Saat pengguna membuka atau menyegarkan (*refresh*) halaman, fungsi `initPreferences()` langsung membaca `localStorage` dan menerapkan tema, kerapatan kartu, serta mode tampilan yang dipilih sebelumnya.

---

## Dokumentasi Alur Event & State

```
+---------------------------------------------------------------------------------+
|                                USER INTERACTION                                 |
+---------------------------------------------------------------------------------+
       |                              |                              |
       v                              v                              v
[Input / Change Event]         [Click Event]                  [Click / Change]
Search, Filter, Sort           Detail & Move Status           Theme & Density Toggle
       |                              |                              |
       v                              v                              v
[Update filterState]           [Update tasks state]           [Apply data-theme/density]
- course / search / sort       - findTaskIndex()              - documentElement.setAttribute
- getProcessedTasks()          - update task.status           - localStorage.setItem()
       |                              |                              |
       v                              v                              v
[DOM Re-render]                [DOM Re-render & Storage]      [CSS Token Switch]
- renderBoard()                - saveTasks() -> localStorage  - Instan tanpa reload
- renderListView()             - renderBoard()                - Persisten saat refresh
- update Counters & A11y       - updateDashboard() & Modal    
```

---

## Refleksi Pengerjaan

1. **Pemisahan Logika Data dan Manipulasi DOM:**
   Memisahkan fungsi pemrosesan data murni ke modul `taskProcessor.js` dan logika interaksi DOM ke `app.js` membuat kode jauh lebih terstruktur, mudah diuji, dan modular.
2. **Pengalaman Pengguna (UX) Melalui Web Storage:**
   Penerapan `localStorage` untuk preferensi tema dan kerapatan kartu memberikan pengalaman aplikasi web yang mulus dan personal bagi mahasiswa tanpa membebani penyimpanan server.
3. **Keterbacaan dan Disiplin Kode:**
   Penggunaan komentar singkat terstruktur (seperti `// 1. KONSTANTA & ENUM`, `// 2. ERROR HANDLING`) membuat navigasi kode cepat, rapi, dan to the point tanpa komentar berlebihan.

---

## Fitur Mini Dashboard (Fetch API & Asynchronous JSON Data Feed)

Sesuai instruksi penugasan pengembangan mini dashboard berbasis API/JSON lokal:

### 1. Endpoint & Sumber Data
* **File JSON Lokal (Sumber Data Aktif):** `data/academic-dashboard.json`
* **Catatan Endpoint API (`api/`):** Berkas endpoint PHP pada folder `api/` disimpan secara lokal sebagai cadangan dan dikecualikan dari Git tracking (`.gitignore`), sehingga antarmuka secara penuh mengonsumsi data langsung dari `data/academic-dashboard.json` via Fetch API tanpa ketergantungan API backend.
* **Struktur Data:**
  - `student`: Metadata mahasiswa (Nama, NIM, Program Studi, Semester, Target IPK, Total SKS).
  - `summary`: Agregasi metrik (Total matkul, total tugas, tugas terselesaikan, rasio pemenuhan %, tenggat kritis).
  - `courses`: Array data 6 mata kuliah lengkap dengan kode, nama matkul, kategori (Praktikum, Teori, Proyek), SKS, dosen pengampu, ruang, jadwal, progres penyelesaian tugas, dan rincian tenggat terdekat.

### 2. Implementasi Asinkronus JavaScript
* **Fungsi Utama:** `fetchMiniDashboardData()` pada `js/app.js`.
* **Karakteristik Teknis:**
  - Menggunakan fungsi `async` dan operator `await` untuk pemrosesan asinkronus non-blocking.
  - Memanggil `fetch('data/academic-dashboard.json', { headers: { 'Accept': 'application/json' }, cache: 'no-store' })`.
  - Pemeriksaan eksplisit `response.ok` (status HTTP 200 - 299). Jika `response.ok === false`, melempar error baru menggunakan `throw new Error(...)`.
  - Pengamanan blok `try...catch` lengkap untuk menangkap kegagalan koneksi atau format payload invalid.

### 3. Tiga State Tampilan Mini Dashboard
1. **Loading State (`#mini-dashboard-loading`):**
   - Menampilkan spinner animasi berputar dengan teks status: *"Memuat data ringkasan akademik via Fetch API..."* dan petunjuk endpoint.
   - Dilengkapi atribut aksesibilitas `role="status"` dan `aria-live="polite"`.
2. **Error State (`#mini-dashboard-error`):**
   - Muncul otomatis jika berkas JSON tidak ditemukan, status HTTP di luar 200, atau respon gagal di-parse.
   - Menampilkan kartu peringatan dengan ikon SVG, pesan galat kontekstual, dan tombol **"Coba Muat Ulang"** (`#btn-mini-dashboard-retry`) untuk memicu ulang fungsi `fetchMiniDashboardData()`.
   - Dilengkapi atribut aksesibilitas `role="alert"`.
3. **Data Loaded State (`#mini-dashboard-content`):**
   - Menampilkan bilah informasi mahasiswa (*student metadata bar*) dengan agregasi performa akademik.
   - Menampilkan toolbar pencarian dan filter.
   - Merender data mata kuliah ke dalam 2 format tampilan yang dapat diganti sewaktu-waktu.

### 4. Penyajian Data: Mode Kartu & Mode Tabel Semantik
* **Mode Kartu (Grid Cards):**
  - Grid responsif (`.mini-courses-grid`) bertema Sleek Dark Obsidian.
  - Setiap kartu menampilkan kode matkul, badge kategori (Praktikum, Teori, Proyek), pill status, nama dosen, jadwal/ruang, progress bar persentase penyelesaian tugas, serta kotak pengingat tugas terdekat.
* **Mode Tabel (Data Table):**
  - Tabel semantik `<table>` dengan header terstruktur (`<thead>`) dan baris data (`<tbody>`).
  - Kolom lengkap: Kode & Mata Kuliah, Kategori, SKS, Dosen Pengampu, Progres Tugas, Tenggat Terdekat, dan Status.

### 5. Fitur Pencarian Real-Time & Pemfilteran Ganda
Setelah data berhasil dimuat, pengguna dapat memanipulasi data tanpa memuat ulang halaman:
* **Pencarian Real-Time (`#mini-dash-search`):** Mencari berdasarkan nama mata kuliah, kode matkul, nama dosen, atau ruang kuliah secara instan melalui event `input`.
* **Filter Kategori (`#mini-dash-filter-category`):** Memfilter mata kuliah berdasarkan jenis perkuliahan (Semua Kategori, Praktikum, Teori, Proyek).
* **Filter Status (`#mini-dash-filter-status`):** Memfilter berdasarkan status perkuliahan (Semua Status, Aktif, Perhatian, Tuntas).
* **Indikator Jumlah & Empty State:** Indikator dinamis *"Menampilkan X dari Y mata kuliah"* serta tampilan pesan khusus dan tombol reset jika hasil pencarian tidak ditemukan.

### 6. Dokumentasi Pengujian & Screenshot
* **URL Pengujian Lokal:**
  - Buka halaman web: `http://localhost/TaskTrack`
  - Klik tab navigasi **Dashboard** di bagian atas untuk melihat Mini Dashboard Progres Akademik.
  - Uji pencarian dengan mengetik nama matkul (contoh: "Web" atau "Siber").
  - Uji filter kategori (contoh pilih "Praktikum").
  - Uji pengalihan mode tampilan dengan menekan tombol switcher **Kartu** dan **Tabel**.
  - Uji pemuatan ulang dengan menekan tombol **Muat Ulang**.
* **Screenshot Antarmuka:**
  - Tangkapan layar tampilan kartu, tampilan tabel, dan state pencarian dapat dilihat langsung pada aplikasi saat dibuka di peramban web lokal.

---

## Cara Menjalankan Proyek

### Opsi 1: Menggunakan Laragon (Direkomendasikan)
1. Buka aplikasi **Laragon**.
2. Pastikan folder proyek berada di `C:\laragon\www\TaskTrack`.
3. Klik tombol **Start All** pada Laragon.
4. Buka peramban web dan akses:
   ```
   http://localhost/TaskTrack
   atau
   http://localhost:8080/TaskTrack
   ```

### Opsi 2: Menggunakan PHP Built-in Server
Jalankan perintah berikut pada terminal:
```bash
& "C:\laragon\bin\php\php-8.5.10-Win32-vs17-x64\php.exe" -S 127.0.0.1:8000
```
Buka peramban pada alamat: `http://127.0.0.1:8000`

### 📡 Dokumentasi Endpoint REST API

- **Base URL:** `http://localhost/tasktrack/api`
- **Autentikasi:** Berbasis Sesi Aman (Cookie HttpOnly) & Token CSRF
- **Header Standar:** `Content-Type: application/json`, `X-CSRF-Token: <token>`

#### 1. Tasks Resource (`/api/tasks.php`)
- `GET /api/tasks.php` — Daftar tugas dengan filter (kategori, status, prioritas, pencarian, paginasi).
- `GET /api/tasks.php?id={id}` — Detail tugas tunggal berdasarkan ID.
- `POST /api/tasks.php` — Tambah tugas baru (Validasi judul, tenggat waktu, prioritas, tautan LMS).
- `PUT /api/tasks.php?id={id}` — Pembaruan lengkap data tugas.
- `PATCH /api/tasks.php?id={id}` — Pembaruan parsial status tugas (`todo`, `in_progress`, `done`).
- `DELETE /api/tasks.php?id={id}` — Hapus tugas pengguna.

#### 2. User Profile Resource (`/api/me.php`)
- `GET /api/me.php` — Mengembalikan data profil pengguna aktif (tanpa data sensitif hash kata sandi).

#### 3. WhatsApp Notification Resource (`/api/whatsapp.php`)
- `GET /api/whatsapp.php?action=get_gateway_status` — Cek status koneksi bot WhatsApp (online/offline).
- `GET /api/whatsapp.php?action=get_settings` — Ambil preferensi notifikasi pengguna.
- `POST /api/whatsapp.php?action=save_settings` — Simpan preferensi nomor/grup WhatsApp.
- `POST /api/whatsapp.php?action=send_test` — Kirim pesan uji coba notifikasi.

---

## Sistem Autentikasi & Verifikasi Email

TaskTrack menerapkan alur verifikasi email standar industri untuk pendaftaran akun mahasiswa baru:

### 1. Alur Pendaftaran & Verifikasi Akun
1. **Registrasi Akun Baru (`login.php`):**
   - Pengguna mengisi Nama, Email, dan Kata Sandi.
   - Sistem membuat akun di MySQL dengan status `email_verified_at = NULL` dan membuat token acak kriptografis 64-karakter (`verification_token`) dengan masa berlaku 24 jam (`verification_expires_at`).
   - Sistem memanggil modul pengirim email (`config/mailer.php`) untuk mengirimkan email aktivasi.
   - Akun belum dapat langsung digunakan masuk sampai email berhasil diverifikasi.
2. **Pengiriman Email & Fallback Lokal Aman:**
   - Jika kredensial SMTP (`SMTP_USER` dan `SMTP_PASS`) terkonfigurasi di `.env`, email dikirim langsung melalui server SMTP (STARTTLS / TLS).
   - Pada lingkungan pengujian / pengembangan lokal (*localhost*), jika SMTP belum diatur atau koneksi internet offline, modul mailer secara otomatis merender berkas pratinjau HTML responsif bernuansa Apple HIG di direktori `data/mail_previews/{token}.html`. Pengembang atau pengguna dapat langsung mengklik tautan pratinjau yang muncul di layar login untuk menguji verifikasi.
3. **Aktivasi Akun (`verify.php`):**
   - Mengklik tautan verifikasi pada email akan mengarahkan pengguna ke `verify.php?token=...`.
   - Sistem memverifikasi token dan tanggal kedaluwarsa.
   - Jika valid, `email_verified_at` diisi waktu saat ini (`NOW()`), token dibersihkan, dan pengguna dialihkan ke `login.php?verified=1` dengan lencana sukses.
   - Jika token sudah kedaluwarsa atau tidak valid, sistem menampilkan halaman antarmuka Apple HIG dengan tombol menuju `resend-verification.php`.
4. **Proteksi Login Guard (`login.php`):**
   - Jika pengguna belum memverifikasi email mencoba masuk, form login akan memblokir akses dan menyajikan pesan peringatan ramah serta tautan langsung untuk meminta kirim ulang email aktivasi.
5. **Kirim Ulang Tautan Verifikasi (`resend-verification.php`):**
   - Pengguna yang tautannya kedaluwarsa atau hilang dapat memasukkan email untuk memperoleh token baru dengan masa aktif 24 jam yang baru.
6. **Autentikasi Google OAuth 2.0 (`config/google.php`):**
   - Pengguna yang masuk melalui Google OAuth otomatis berstatus terverifikasi (`email_verified_at = NOW()`) karena identitas email telah divalidasi oleh Google.

### 2. Konfigurasi SMTP di `.env`
```ini
# Mailer / SMTP Configuration
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_ENCRYPTION=tls
SMTP_USER=
SMTP_PASS=
SMTP_FROM_EMAIL=no-reply@tasktrack.local
SMTP_FROM_NAME="TaskTrack Studio"
```

---

## Sistem Tema: Dark, Light, & Ronova (Genshin Impact)

Aplikasi TaskTrack mendukung 3 pilihan tema visual:
1. **Dark Mode (Default):** Nuansa Sleek Dark Obsidian untuk kenyamanan mata saat bekerja malam hari.
2. **Light Mode:** Nuansa bersih, terang, dan minimalis bernuansa Apple macOS.
3. **Ronova Mode (`data-theme="ronova"`):**
   - Terinspirasi dari karakter Ronova (Shade of Death) di Genshin Impact.
   - Palet warna: Obsidian Deep Void (`#080407`), Crimson Shade (`#e11d48`, `#be123c`), Rose Fog, dan aksen emas astral (`#fb7185`).
   - **Ronova Chibi Peeker:** Karakter Chibi Ronova interaktif yang "nyempil" di luar sudut grid Kanban di samping kolom Rencana dengan bubble ucapan interaktif saat disentuh/diklik.
   - **Ronova Corner Character Art:** Sudut kanan bawah kanban board dihiasi portret wajah Ronova dengan efek vignette halus dan lencana *Shade of Death*.

---

## Modul 12: Authentication, Authorization, Session/JWT, & Password Hashing

Modul 12 mengimplementasikan sistem keamanan akun *end-to-end* berbasis kurikulum Outcome-Based Education (OBE) 2026, mencakup hashing adaptif, keamanan siklus hidup sesi, otorisasi berbasis peran (RBAC), dan endpoint profil pengguna.

### 1. Password Hashing & Verifikasi Aman
- **Penyimpanan Password:** Kata sandi pengguna tidak pernah disimpan dalam format teks biasa (*plain text*). Menggunakan fungsi bawaan PHP `password_hash($password, PASSWORD_DEFAULT)` yang menghasilkan hash adaptif standar industri (BCrypt `$2y$`).
- **Verifikasi Login:** Menggunakan `password_verify($password, $hash)` yang kebal terhadap serangan *timing attack*.
- **Pembaruan Hash Otomatis:** Sistem mendeteksi `password_needs_rehash()` saat login berhasil untuk secara otomatis memperbarui *cost factor* algoritma tanpa mengganggu pengguna.

### 2. Manajemen & Keamanan Sesi (Session Security)
Sesuai standar OWASP dan Modul 12 Langkah 3 & 6:
- **Konfigurasi Cookie Sesi (`config/auth.php`):**
  - `HttpOnly = true`: Mencegah pembacaan cookie sesi oleh skrip JavaScript sisi klien (mitigasi serangan XSS).
  - `SameSite = Lax`: Melindungi aplikasi dari serangan Cross-Site Request Forgery (CSRF).
  - `Secure`: Otomatis aktif `true` pada koneksi produksi HTTPS.
- **Pencegahan Session Fixation:** Pemanggilan `session_regenerate_id(true)` setiap kali login berhasil untuk mengganti ID sesi lama dengan ID sesi acak baru.
- **Penyimpanan State:** Menyimpan `$_SESSION['user_id']` dan `$_SESSION['role']` di memori server.
- **Pembersihan Logout Aman (`logout.php`):**
  - Mendukung metode **POST** (dan fallback GET).
  - Mengosongkan memori: `$_SESSION = [];`
  - Menghapus cookie browser dengan masa kedaluwarsa lampau (`time() - 42000`).
  - Menghancurkan file sesi di server menggunakan `session_destroy()`.

### 3. Matriks Otorisasi Berbasis Peran (Role-Based Access Control / RBAC)
Database `users` memiliki kolom `role` dengan tipe data `ENUM('admin', 'mahasiswa', 'viewer')`:

| Aksi / Endpoint | Method | Anonymous (Belum Login) | Role: `viewer` | Role: `mahasiswa` | Role: `admin` |
| :--- | :---: | :---: | :---: | :---: | :---: |
| **Landing Page** (`index.php`) | GET | 200 OK | 200 OK | 200 OK | 200 OK |
| **Halaman Login/Register** (`login.php`) | GET/POST | 200 OK | Alihkan ke Dashboard | Alihkan ke Dashboard | Alihkan ke Dashboard |
| **Dashboard Utama** (`dashboard.php`) | GET | 302 (Redirect ke Login) | 200 OK (Read-only UI) | 200 OK | 200 OK |
| **Profil Pengguna** (`/api/me.php`) | GET | **401 Unauthorized** | 200 OK | 200 OK | 200 OK |
| **Lihat Daftar Tugas** (`/api/tasks.php`) | GET | **401 Unauthorized** | 200 OK | 200 OK | 200 OK |
| **Tambah Tugas Baru** (`/api/tasks.php`) | POST | **401 Unauthorized** | **403 Forbidden** | **201 Created** | **201 Created** |
| **Perbarui Tugas** (`/api/tasks.php?id=`) | PUT/PATCH | **401 Unauthorized** | **403 Forbidden** | **200 OK** | **200 OK** |
| **Hapus Tugas** (`/api/tasks.php?id=`) | DELETE | **401 Unauthorized** | **403 Forbidden** | **200 OK** | **200 OK** |

### 4. Diagram Alur: Session-Based vs JWT-Based Authentication

#### A. Alur Session-Based (Digunakan di TaskTrack)
```
[Client / Browser]                      [TaskTrack Server]                 [MySQL Database]
        |                                       |                                  |
        |--- 1. POST /login (email, pass) ------>|                                  |
        |                                       |--- 2. SELECT WHERE email ------->|
        |                                       |<-- 3. Return user & hash --------|
        |                                       |                                  |
        |                                       |-- 4. password_verify() (Valid)   |
        |                                       |-- 5. session_regenerate_id(true) |
        |                                       |-- 6. Simpan user_id & role di    |
        |                                       |      server session storage      |
        |<-- 7. Set-Cookie: PHPSESSID (HttpOnly)|                                  |
        |                                       |                                  |
        |--- 8. GET /api/me (Cookie: PHPSESSID)->|                                  |
        |                                       |-- 9. Lookup session via ID       |
        |<-- 10. 200 OK (User Profile JSON) ----|                                  |
        |                                       |                                  |
        |--- 11. POST /logout ----------------->|                                  |
        |                                       |-- 12. session_destroy() &        |
        |                                       |       expire-kan cookie          |
        |<-- 13. Sesi berakhir seketika --------|                                  |
```

#### B. Alur Hipotetis Berbasis JWT (JSON Web Token)
```
[Client / Mobile / SPA]                  [Auth Server / API]               [MySQL Database]
        |                                       |                                  |
        |--- 1. POST /api/login --------------->|                                  |
        |                                       |--- 2. Validasi kredensial ------>|
        |<-- 3. Return JWT (Header.Payload.Sign)|                                  |
        |                                       |                                  |
        |-- Simpan JWT di client storage        |                                  |
        |   (Secure Cookie / Memory)            |                                  |
        |                                       |                                  |
        |--- 4. GET /api/data (Bearer Token) -->|                                  |
        |                                       |-- 5. Verifikasi Signature & Exp  |
        |                                       |   (Stateless: tanpa cek database)|
        |<-- 6. 200 OK (Resource JSON) ---------|                                  |
        |                                       |                                  |
        |--- 7. Logout ------------------------>| (Memerlukan Blacklist/Redis atau |
        |                                       |  tunggu expiry token berakhir)   |
```

#### Perbandingan State, Penyimpanan Token, dan Logout/Revocation:
1. **State:**
   - *Session:* **Stateful**. State pengguna disimpan di memori/file server. Server memiliki kontrol penuh atas sesi yang aktif.
   - *JWT:* **Stateless**. Server tidak menyimpan state login; seluruh identitas (*claims*) tersimpan di dalam token terenkripsi/tertanda-tangan yang dibawa klien.
2. **Penyimpanan:**
   - *Session:* Token ID acak (*opaque identifier*) disimpan dalam cookie berbendera `HttpOnly` dan `SameSite`.
   - *JWT:* Token disimpan di client-side (cookie atau memori aplikasi); jika disimpan di `localStorage`, rentan terhadap pencurian via XSS.
3. **Logout & Revocation:**
   - *Session:* **Instan dan pasti**. Cukup panggil `session_destroy()`, maka sesi klien langsung tidak berlaku.
   - *JWT:* **Sulit di-revoke seketika**. Karena server tidak menyimpan state, token tetap sah hingga masa *exp* habis, kecuali server menerapkan *token blacklisting* (misal via Redis database) yang mengorbankan sifat aslinya yang *stateless*.

---

### 5. Jawaban Latihan Mandiri Modul 12

#### Latihan 1: Mengapa UI Hidden Button Tidak Cukup sebagai Authorization?
> **Jawaban:**  
> Menyembunyikan tombol (*hidden button*) di antarmuka pengguna (UI) hanyalah kenyamanan visual sisi klien (*client-side UX*), **bukan mekanisme keamanan**. Siapa pun dapat membuka Developer Tools (F12) untuk memunculkan kembali elemen yang disembunyikan, atau mengirimkan *request* HTTP langsung menggunakan cURL, Postman, Fetch API, atau skrip eksternal.  
> Oleh karena itu, otorisasi **wajib diverifikasi di sisi server (*server-side authorization*)** pada setiap *endpoint* API (seperti penggunaan `requireRole(['admin', 'mahasiswa'])` pada [`api/tasks.php`](file:///c:/laragon/www/TaskTrack/api/tasks.php)) agar setiap *request* yang tidak sah tetap ditolak dengan kode status `403 Forbidden` meskipun tombol di UI dimanipulasi.

#### Latihan 2: Endpoint `/api/me.php`
- **Tujuan:** Mengembalikan data profil pengguna yang sedang login tanpa membocorkan `password_hash` atau `verification_token`.
- **Implementasi:** [`api/me.php`](file:///c:/laragon/www/TaskTrack/api/me.php).
- **Contoh Response 200 OK:**
  ```json
  {
      "status": "success",
      "timestamp": "2026-11-17 18:31:00",
      "data": {
          "id": 2,
          "username": "dzakirdzakwan9",
          "email": "dzakirdzakwan9@gmail.com",
          "role": "admin",
          "avatar_url": "https://lh3.googleusercontent.com/...",
          "email_verified_at": "2026-11-10 16:54:53",
          "created_at": "2026-11-09 13:58:43",
          "updated_at": "2026-11-17 18:11:58"
      }
  }
  ```
- **Contoh Response 401 Unauthorized (Jika belum login):**
  ```json
  {
      "status": "error",
      "error": "Silakan login",
      "code": 401,
      "message": "Autentikasi diperlukan untuk mengakses resource ini."
  }
  ```

#### Latihan 3: Perbedaan Respon HTTP 401 vs 403
- **HTTP 401 Unauthorized:** Pengguna belum terautentikasi (belum login atau sesi telah kedaluwarsa). Menjawab pertanyaan: *"Anda siapa? Silakan masuk terlebih dahulu."*
- **HTTP 403 Forbidden:** Pengguna telah terautentikasi (sudah login), namun peran/hak aksesnya (*role*) tidak mencukupi untuk melakukan operasi tersebut (contoh: akun ber-role `viewer` mencoba menambah tugas baru via `POST /api/tasks.php`). Menjawab pernyataan: *"Kami tahu siapa Anda, namun Anda dilarang melakukan aksi ini."*

---

### 6. Matriks Hasil Pengujian Otomatis Modul 12
Dijalankan melalui skrip pengujian: [`tests/test_modul12_auth.php`](file:///c:/laragon/www/TaskTrack/tests/test_modul12_auth.php)

```text
====================================================================
 TEST SUITE: MODUL 12 AUTHENTICATION & AUTHORIZATION MATRIX
====================================================================

 [PASS] Test #1: Password Hashing (BCrypt/Argon2 & Adaptif)
 [PASS] Test #2: Skema Database Users (Kolom role ENUM/VARCHAR)
 [PASS] Test #3: Session Cookie Security (HttpOnly, SameSite=Lax)
 [PASS] Test #4: Session Fixation Protection (session_regenerate_id)
 [PASS] Test #5: Session State Storage ($_SESSION user_id & role)
 [PASS] Test #6: Endpoint /api/me.php (Mengembalikan Profil Tanpa password_hash)
 [PASS] Test #7: Protected Route Check (401 Unauthorized jika Belum Login)
 [PASS] Test #8: Authorization Check (403 Forbidden jika Role Tidak Memiliki Izin)
 [PASS] Test #9: Authorization Check (200 OK jika Role Mahasiswa / Admin)
 [PASS] Test #10: Secure Logout Lifecycle (Pembersihan $_SESSION & Expire Cookie)

====================================================================
 HASIL PENGUJIAN MODUL 12: 10 / 10 Pengujian Berhasil Lolos!
 STATUS: 100% SUKSES! Seluruh Kriteria Modul 12 OBE Terpenuhi Sempurna.
====================================================================
```

---

### 7. Refleksi Mahasiswa (Bab H)
1. **Konsep yang paling dipahami:**
   * Perbedaan mendasar antara *Authentication* (pemeriksaan identitas login dengan `password_verify`) dan *Authorization* (pembatasan hak akses berbasis *role* di server-side).
   * Pentingnya perlindungan siklus hidup sesi melalui bendera *HttpOnly*, *SameSite*, dan pemanggilan `session_regenerate_id(true)` untuk memitigasi *Session Fixation*.
2. **Masalah yang ditemukan dan solusinya:**
   * *Masalah:* Manipulasi DOM dapat menampilkan kembali tombol aksi yang disembunyikan.
   * *Solusi:* Memasang guard `requireRole(['admin', 'mahasiswa'])` langsung pada layer *router endpoint* API backend (`/api/tasks.php`) sehingga permintaan dari role `viewer` langsung ditolak dengan status HTTP 403.
3. **Bukti bahwa hasil sudah benar:**
   * Seluruh 10/10 pengujian otomatis pada `tests/test_modul12_auth.php` dan 12/12 pengujian CRUD pada `tests/test_crud_api.php` lulus 100% tanpa galat.
4. **Pemanfaatan AI dan verifikasinya:**
   * AI dimanfaatkan untuk merancang skenario uji batas (*edge cases*) dan struktur matriks peran.
   * Verifikasi dilakukan secara independen dengan menjalankan unit test langsung di Laragon CLI dan memverifikasi isi database MySQL secara real-time.

---

### 8. Checklist Pengumpulan Modul 12 (Bab I)
- [x] Register / login / logout berjalan lancar.
- [x] Password tersimpan aman dalam bentuk hash adaptif (`$2y$`).
- [x] *Protected route* dan otorisasi teruji pada layer server.
- [x] Minimal dua level akses diterapkan (`admin`, `mahasiswa`, dan `viewer`).
- [x] Bukti skenario akses berhasil (200/201) dan ditolak (401/403) tersedia lengkap.
- [x] Riwayat *commit* git bersih dan terstruktur.


