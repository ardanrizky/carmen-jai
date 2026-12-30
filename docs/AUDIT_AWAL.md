# Laporan Audit Awal Monorepo CARMEN PT JAI

> **Status Dokumen:** Audit statis (*read-only*) terhadap `frontend/` dan `backend/` tanpa mengubah logika aplikasi maupun memindahkan file/folder di dalam kedua direktori tersebut.  
> **Lingkup:** Monorepo `carmen-JAI` (hasil penggabungan `carmen-frontend` dan `carmen-backend`, commit awal `6a12b30`).

---

## 1. Arsitektur & Setup Lokal

### 1.1 Tech Stack & Versi

| Lapisan | Teknologi / Paket | Lokasi Sumber |
| :--- | :--- | :--- |
| **Frontend** | Next.js `14.2.35`, React `^18`, TypeScript `^5`, `exceljs ^4.4.0`, `lucide-react ^0.383.0` | `frontend/package.json` |
| **Mode Build Frontend** | Static Export (`output: "export"`, `trailingSlash: true`) disalin oleh `scripts/sync-export.js` ke root `frontend/` untuk Apache/XAMPP | `frontend/next.config.js`, `frontend/scripts/sync-export.js`, `frontend/.htaccess` |
| **Backend API** | PHP `^8.2`, Laravel Framework `^11.31`, `chillerlan/php-qrcode ^6.0`, `simplesoftwareio/simple-qrcode ^4.2` | `backend/composer.json` |
| **Auth & CSRF** | Custom opaque session cookie (`cms_session`) + Double-Submit CSRF cookie (`cms_csrf` / header `x-csrf-token`) — default web CSRF Laravel dinonaktifkan (`except: ['*']`) | `backend/bootstrap/app.php`, `backend/app/Services/CarmenAuthService.php`, `backend/app/Http/Middleware/CarmenSessionAuth.php` |
| **Export Engine Excel** | Python `openpyxl>=3.1.2`, `pandas>=2.0.0`, `Pillow>=10.0.0`, `qrcode>=7.4.2`, `numpy>=1.24.0` dipanggil dari PHP `ExcelExportService` melalui `scripts/generate_official_excel.py` | `backend/scripts/requirements.txt`, `backend/app/Services/ExcelExportService.php` |
| **Database** | Default fallback Laravel: `sqlite` (`database/carmen_laravel_dev.sqlite`); konfigurasi produksi: PostgreSQL (`pgsql`, port `5432`) | `backend/config/database.php`, `backend/.env.example` |
| **Runtime Service (Windows Server)** | WinSW (`carmen-frontend-service.xml`) menjalankan `next start -p 3000` dengan `workingdirectory` `C:\xampp\htdocs\carmen\frontend` + Apache XAMPP | `frontend/carmen-frontend-service.xml`, `frontend/.htaccess` |

### 1.2 Port Default, Routing & Base URL API

- **Frontend dev/start (`frontend/package.json`):** `npm run dev` dan `npm run start` memakai port **`3001`** (`next dev -p 3001` / `next start -p 3001`), sedangkan `frontend/.env.example` dan `frontend/carmen-frontend-service.xml` mencantumkan `PORT=3000` / `-p 3000`.
- **Frontend basePath & API URL:**
  - `frontend/.env` dan `frontend/.env.production` (ter-commit di repo asli, ter-ignore di monorepo):
    - `NEXT_PUBLIC_BASE_PATH=/carmen-frontend`
    - `NEXT_PUBLIC_API_URL=/carmen-laravel/carmen-backend/public/index.php`
  - Fallback di `frontend/next.config.js` adalah `/carmen-frontend`, sedangkan fallback di `frontend/lib/api.ts` adalah `/catering-ir/public`.
- **Backend routing (`backend/routes/web.php` & `backend/routes/api.php`):**
  - Seluruh endpoint utama CARMEN didaftarkan di `routes/web.php` baik pada root (`/auth/...`, `/performance/...`, dll.) maupun di bawah prefix `/catering-ir/api`.
- **CORS (`backend/config/cors.php`):**
  - Mengizinkan origin `http://localhost`, `http://127.0.0.1`, `http://10.62.230.53`, `https://carmen.perusahaan.co.id`, serta regex `10.*` dan `192.168.*` dengan `supports_credentials => true`.

### 1.3 Daftar Lengkap Variabel `.env`

#### `frontend/` (mengacu pada `frontend/.env.example`, `.env`, `.env.production`)
- `NEXT_PUBLIC_BASE_PATH` — base path aplikasi Next.js (contoh `.env`: `/carmen-frontend`, contoh `.env.example`: `/catering-ir/public`).
- `NEXT_PUBLIC_API_URL` — base URL endpoint backend (contoh `.env`: `/carmen-laravel/carmen-backend/public/index.php`, contoh `.env.example`: `/catering-ir/api`).
- `BACKEND_API_TARGET` — target reverse proxy backend jika memakai Node server (contoh: `http://127.0.0.1:80`).
- `PORT` — port Next.js server (contoh: `3000` di `.env.example`, `3001` di script `package.json`).
- `NODE_ENV` — `development` atau `production`.

#### `backend/` (mengacu pada `backend/.env.example`, `config/database.php`, `config/mail.php`, `Services/ExcelExportService.php`, `Services/SignatureService.php`)
- **Aplikasi:** `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `APP_FRONTEND_URL` (dipakai di `SignatureService::getEffectiveAppUrl()`), `APP_TIMEZONE` (`Asia/Jakarta`), `APP_LOCALE` (`id`), `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE`, `APP_MAINTENANCE_DRIVER`.
- **Runtime / Logging / Session / Queue / Cache:** `BCRYPT_ROUNDS`, `LOG_CHANNEL`, `LOG_STACK`, `LOG_DEPRECATIONS_CHANNEL`, `LOG_LEVEL`, `SESSION_DRIVER` (`database`), `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN`, `BROADCAST_CONNECTION`, `FILESYSTEM_DISK`, `QUEUE_CONNECTION`, `CACHE_STORE`, `CACHE_PREFIX`, `MEMCACHED_HOST`, `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT`.
- **Database PostgreSQL:** `DB_CONNECTION` (`pgsql` atau `sqlite`), `DB_HOST`, `DB_PORT` (`5432`), `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_URL`, `DB_FOREIGN_KEYS`.
- **Python Export:**
  - **Ketidaksesuaian env terdeteksi:** `backend/.env.example` mendefinisikan `PYTHON_PATH=C:\Python310\python.exe`, sedangkan `backend/app/Services/ExcelExportService.php` (L21) membaca `env('PYTHON_BINARY_PATH') ?: env('PYTHON_BINARY') ?: config('app.python_binary')`. Variabel `PYTHON_PATH` dari `.env.example` **tidak pernah dibaca** oleh `ExcelExportService.php`. Selain itu, deteksi `.venv` di `ExcelExportService.php` memeriksa `dirname(base_path()) . '/.venv'` (mengarah ke root monorepo `carmen-JAI/.venv`, bukan `backend/.venv`).
- **CORS, Sanctum & Mail:** `CORS_ALLOWED_ORIGINS`, `SANCTUM_STATEFUL_DOMAINS`, `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_URL`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, `AWS_*`, `VITE_APP_NAME`. (Catatan: email operasional `SendReportController` utamanya memakai tabel `smtp_config` di DB via `EmailService`).

### 1.4 Lokasi Path Lama yang Hardcoded (`carmen-frontend` / `carmen-backend`)

| File | Baris | Nilai Hardcoded / Referensi Path Lama |
| :--- | :--- | :--- |
| `frontend/.env` & `frontend/.env.production` | L2–3 | `NEXT_PUBLIC_BASE_PATH=/carmen-frontend` dan `NEXT_PUBLIC_API_URL=/carmen-laravel/carmen-backend/public/index.php` |
| `frontend/.htaccess` | L3 | `RewriteBase /carmen-frontend/` |
| `frontend/next.config.js` | L11 | Fallback `basePath`: `"/carmen-frontend"` |
| `frontend/carmen-frontend-service.xml` | L2, L6, L8 | `<id>carmen-frontend</id>`, `C:\xampp\htdocs\carmen\frontend` |
| `frontend/components/RewardPunishmentView.tsx` | L99 | `const appBase = process.env.NEXT_PUBLIC_BASE_PATH || "/carmen-frontend";` |
| `backend/app/Services/SignatureService.php` | L73, L86 | Suffix `'/carmen-frontend'` dan fallback `'http://127.0.0.1/carmen-frontend'` |
| `backend/app/Services/SignatureService.php` | L1200 | `base_path('../backend/uploads/' . $cleanRel)` (mengarah ke folder saudara `backend/`, bukan `backend/` di dalam `backend/`) |
| `backend/app/Services/ApprovalService.php` | L885 | `base_path('../backend/uploads/...')` |
| `backend/database/seeders/MasterDataSeeder.php` | L49, L74 | `base_path('../backend/bahan_standar.json')` dan `base_path('../backend/standar_berat.json')` (file tsb tidak ada di path tsb; data master resmi ada di `backend/database/data/master_operational/*.json` via `ProductionMasterDataSeeder`) |
| `backend/package-lock.json` | L2 | `"name": "carmen-backend"` |

### 1.5 Langkah Menjalankan Aplikasi di Laptop Lokal

> **Catatan keamanan:** Jangan arahkan `DB_DATABASE` SQLite ke nama file yang mengandung `punishment.db` atau `uat_testing.db` karena `backend/config/database.php` (L34–42) akan melempar `RuntimeException` fail-closed.

1. **Siapkan Python & dependensi Excel (`backend/scripts`):**
   ```powershell
   cd "E:\Project Carmen JAI\carmen-JAI"
   python -m venv .venv
   .\.venv\Scripts\Activate.ps1
   pip install -r backend\scripts\requirements.txt
   ```
   *(Menempatkan `.venv` di root monorepo membuat `ExcelExportService.php` otomatis menemukannya melalui `dirname(base_path()) . '/.venv/Scripts/python.exe'`.)*

2. **Siapkan Backend Laravel (`backend/`):**
   ```powershell
   cd "E:\Project Carmen JAI\carmen-JAI\backend"
   composer install
   Copy-Item .env.example .env
   ```
   Sesuaikan `.env` backend:
   - Untuk PostgreSQL lokal, buat database (mis. `carmen_dev`) dan isi `DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`. *(Alternatif SQLite: `DB_CONNECTION=sqlite` dan kosongkan/hapus `DB_DATABASE` agar memakai `database/carmen_laravel_dev.sqlite`.)*
   - Tambahkan `PYTHON_BINARY_PATH=E:\Project Carmen JAI\carmen-JAI\.venv\Scripts\python.exe` jika ingin eksplisit.
   - Jalankan key, migrasi, dan seeder:
     ```powershell
     php artisan key:generate
     php artisan migrate
     php artisan db:seed --class=ProductionMasterDataSeeder
     php artisan db:seed --class=DatabaseSeeder
     php artisan serve --host=127.0.0.1 --port=8000
     ```
   - *(Opsional pembuatan admin non-dev: `php artisan carmen:create-admin` yang tersedia di `CreateInitialAdminCommand.php`.)*
   - Akun dev bawaan `DatabaseSeeder.php` (password: `12345678`): `admin@jai.com` (`admin`), `staff@jai.com` (`staff`), `approver@jai.com` / `approver1@jai.com` / `approver2@jai.com` (`approver`), dll.

3. **Siapkan Frontend Next.js (`frontend/`):**
   ```powershell
   cd "E:\Project Carmen JAI\carmen-JAI\frontend"
   npm install
   ```
   Sesuaikan `.env.local` agar mengarah ke backend lokal (contoh untuk dev mode: `NEXT_PUBLIC_BASE_PATH=` atau `/carmen-frontend` sesuai konfigurasi, dan `NEXT_PUBLIC_API_URL=http://127.0.0.1:8000`), lalu jalankan:
   ```powershell
   npm run dev
   ```
   Frontend berjalan di `http://localhost:3001` (ditambah `NEXT_PUBLIC_BASE_PATH` bila diset).

---

## 2. Pelacakan Bug Kritis — Data Harian Tidak Nge-Link ke Laporan Bulanan

Alur data standar periode **tgl 20 s.d. 19 bulan berikutnya** dihitung melalui `PerformanceMonthlyService::getPeriodeDates()` (L30–49) dan `PunishmentMonthlyService::bangunLaporanPunishmentBulanan()` (L800–1084), lalu disinkronkan ke modul `RewardPunishmentService::syncOperationalData()` (L370–480). Berikut akar masalah spesifik pada kode untuk setiap gejala:

### 2.a. Mengapa Komponen Kalori, Komplain, Audit Dapur, dan Kebersihan Kantin Tetap "Belum Dinilai" / "Laporan Belum Lengkap"

1. **Ketidakcocokan Kontrak JSON `jumlah_kalori` pada Laporan Punishment Bulanan (Kalori tampil 0 / kosong):**
   - **Backend (`PunishmentMonthlyService::agregasiKalori`, L585–618):**
     - Mengembalikan `minus_tidak_berturut`, `minus_2_berturut`, `minus_berikutnya`, `minus_sidak` di **level atas** objek `jumlah_kalori` (tanpa pembungkus key `pelanggaran`, dan tanpa key `total_pengurangan_poin_pagi` / `total_pengurangan_poin_malam`).
     - Di dalam `pencapaian`, backend mengembalikan key `persentase_mencapai` dan `mencapai_count`.
   - **Frontend (`frontend/lib/punishmentNormalizers.ts`, L280–338, dipanggil oleh `frontend/app/(app)/laporan-punishment/page.tsx`):**
     - `normalizeCateringKalori()` membaca `rawKalori.pelanggaran` (`const rawPelanggaran = (rawKalori.pelanggaran || {})`). Karena backend tidak mengirim key `pelanggaran`, seluruh hitungan pelanggaran kalori minus (`minus_tidak_berturut`, dll.) serta `total_pengurangan_poin_pagi/malam` jatuh ke default `0` / `-`.
     - Pada `pencapaian`, `normalizePencapaianKalori()` mengharapkan `jumlah_mencapai` dan `persentase`, bukan `mencapai_count` dan `persentase_mencapai`.
   - *Catatan tambahan:* `PunishmentMonthlyController::finalize()` (L487–510) juga mengecek key `kelayakan`, `audit`, `kalori`, `komplain` pada snapshot, padahal snapshot `bangunLaporanPunishmentBulanan()` (L945–955) menyimpan dengan key `menu_kelayakan`, `hasil_audit`, `jumlah_kalori`, `jumlah_komplain`.

2. **Ketidakcocokan Key `jumlah_komplain` di Tab Komplain Laporan Punishment:**
   - **Backend (`PunishmentMonthlyService::agregasiKomplain`, L426–435):** mengembalikan ringkasan alasan komplain pada key **`jenis_komplain`**.
   - **Frontend (`frontend/app/(app)/laporan-punishment/page.tsx`, L3271):** membaca **`k?.ringkasan_jenis`**, sehingga kolom "Jenis / Ringkasan Komplain" selalu jatuh ke `"-"`.

3. **Audit Dapur Tidak Terbaca jika Status Masih `draft`:**
   - **Backend (`AuditService::resolveFinalAuditsForPeriod`, L50–90):** baik `PerformanceMonthlyService::agregasiAuditPerf()` maupun `PunishmentMonthlyService::agregasiAudit()` memfilter `whereRaw('LOWER(status) = ?', ['final'])`.
   - Selama audit baru disimpan sebagai `draft` (belum diklik Final oleh Admin/Staff di halaman Audit), kedua modul laporan bulanan menganggap katering tersebut **tidak punya data audit** (`has_data: false`, `is_complete: false`) dan `PunishmentMonthlyController::finalize()` (L429–438) serta `PerformanceMonthlyController::finalize()` (L349–357) memblokir finalisasi.

4. **Kebersihan Kantin Terkunci oleh Syarat Ketat `status = 'final'` per Shift & Ketidakcocokan Snapshot Performance:**
   - **Syarat Finalisasi Harian per Shift (`KebersihanService::upsertDaily`, L95–125):** hanya user ber-role `admin` yang diizinkan menyimpan status `final` (`if ($currentUser->role !== 'admin') throw HttpException(403)`). Staff hanya bisa menyimpan `draft`.
   - **Agregasi di Performance (`PerformanceMonthlyService::agregasiKebersihanPerf`, L300–455):** menggabungkan semua shift yang memiliki `CateringDailyOrder > 0` atau `KaloriHarian` pada periode tgl 20–19. Jika **satu saja** pasangan `(tanggal, shift)` belum diisi atau masih `draft`, fungsi mengembalikan `score: null`, `is_complete: false`, `status: 'belum_lengkap'` / `'draft'`.
   - **Agregasi di Punishment (`PunishmentMonthlyService::resolveKebersihanDailyAggregate`, L651–710 & `PunishmentMonthlyController::store`, L181–190):** hanya membaca `KebersihanKantinDailyAssessment` berstatus `final`. Selain itu, jika draft Punishment disimpan sebelum kebersihan diisi, `PunishmentMonthlyController::store()` menyimpan `kebersihan_kondisi = 'belum_dinilai'` ke `laporan_punishment_catering_order`, dan `PunishmentMonthlyService::bangunLaporanPunishmentBulanan()` (L905–910) hanya menimpa nilai `'belum_dinilai'` jika `dailyAgg['has_data'] === true` (yakni ada log kebersihan berstatus `final`).
   - **Dampak berantai di Performance (`PerformanceMonthlyService::hitungPerformanceCateringSingle`, L473–495):** jika salah satu dari `kelayakan`, `kalori`, `audit`, atau `kebersihan` memiliki `is_complete === false`, maka `total_score = null`, `grade = null`, `is_complete = false`. Akibatnya UI `frontend/app/(app)/performance/page.tsx` (L400) selalu menampilkan **"Laporan Belum Lengkap"** dan menonaktifkan tombol **Finalisasi**.
   - **Gap Kontrak Payload Performance (`PerformanceMonthlyService::bangunPerformanceBulanan`, L501–616 vs `frontend/app/(app)/performance/page.tsx` & `PerformanceMonthlyController.php`):**
     - `PerformanceMonthlyService` memakai key `score_bulan_lalu` & `grade_bulan_lalu`, sedangkan `PerformanceMonthlyController::store()` / `update()` (L205–207, L306–308) dan frontend `performance/page.tsx` (L958–966) membaca `c.periode_lalu.total_score` dan `c.periode_lalu.grade`.
     - `bangunPerformanceBulanan()` juga tidak menghasilkan field `finalization_blocked`, `finalization_block_reason` (yang dibaca `PerformanceMonthlyController::finalize()`, L360–363 — jika tidak ada, `!empty($snapshot['is_complete'])` menjadi guard penentu), maupun `summary`.

### 2.b. Pelacakan Gejala Nilai Kelayakan Memunculkan Angka Minus Tidak Wajar

Dari penelusuran statis pada seluruh kode backend (`KelayakanService`, `KelayakanController`, `PerformanceMonthlyService`, `PunishmentMonthlyService`, `RewardPunishmentService`), frontend (`kelayakan/input`, `kelayakan/export`, `laporan-punishment`, `performance`, `RewardPunishmentView`), dan script Excel Python:

1. **Perhitungan Skor Kelayakan Harian & Performance (Tidak Menghasilkan Bilangan Negatif di Kode):**
   - `KelayakanService::validateAndPrepare()` (L102–104) memvalidasi seluruh 13 kriteria kelayakan bernilai `1..5`, sehingga `KelayakanService::hitungKelayakan()` (L18–33) menghasilkan `total_nilai` antara `13..65` dan `score_presentase` antara `20.00%..100.00%`.
   - `PerformanceMonthlyService::agregasiKelayakanPerf()` (L116–144) menghasilkan skor performa `20`, `10`, atau `5`.
2. **Anomali pada Perhitungan Potongan ("Minus") & Sinkronisasi ke Reward & Punishment:**
   - Di modul **Punishment**, `PunishmentMonthlyService::agregasiKelayakan()` (L252–335) menghitung potongan porsi (`pengurangan_poin_pagi` / `pengurangan_poin_malam`) jika rata-rata kelayakan `<= 90%` (`6%` untuk `85–90%`, `10%` untuk `< 85%`) dikalikan dengan **`resolvePunishmentOrderSource()`** (L783–795).
   - **Ketidakkonsistenan basis order antara Punishment dan Reward & Punishment:**
     - `PunishmentMonthlyService::resolvePunishmentOrderSource()` menjumlahkan seluruh `jumlah_order` selama ~30 hari (**SUM bulanan**, mis. 30 hari × 1.000 porsi = 30.000), sehingga potongan kelayakan 10% menjadi `3.000` porsi.
     - Sebaliknya, `RewardPunishmentService::syncOperationalData()` (L407–423) mengisi `jumlah_order_berjalan` menggunakan **RATA-RATA harian** (`$totalPortion / $distinctDays`, mis. `1.000` porsi), lalu langsung menyalin `sanksi_kelayakan` (`3.000`) dari snapshot Punishment dan menjumlahkannya ke `hasil_perhitungan = jumlah_order_berjalan + total_sanksi + reward` (`RewardPunishmentService::recalculatePeriodTotals()`, L555–565). Akibatnya nilai potongan kelayakan tampak jauh melampaui order berjalan harian.
   - **Tab Kelayakan UI & Excel hanya menampilkan Shift Pagi:** di `laporan-punishment/page.tsx` (L3055–3078) dan `punishment_monthly_excel_ooxml.py` (L495), tabel `2. Menu dan Kelayakan` hanya merender kolom `pengurangan_poin_pagi`, padahal `PunishmentMonthlyService::bangunLaporanPunishmentBulanan()` (L820) secara default memakai `shift_basis = 'total_order'` (sehingga potongan malam juga dihitung dan masuk `total_punishment_malam`, tetapi tersembunyi di rincian Tab Kelayakan).
   - **Catatan:** Karena tidak ada kode dalam repo yang menghasilkan tanda minus literal (`< 0`) pada nilai persentase/skor Kelayakan maupun `sanksi_kelayakan`, apabila di server produksi `10.62.230.51` muncul nilai negatif literal (mis. `< 0`), hal tersebut **perlu diverifikasi langsung pada dump database produksi** (misalnya baris lama di `kelayakanentry`, `laporan_punishment_bulanan.summary_snapshot`, atau `reward_punishment_catering`).

### 2.c. Mengapa Rapor Reward & Punishment Kosong dan Tombol Send Report / Approval Tidak Bisa Dijalankan

1. **Rapor Reward & Punishment Kosong pada Instalasi Awal / Belum Sinkron:**
   - **Tidak ada periode otomatis:** tabel `reward_punishment_period` kosong secara default (`ProductionMasterDataSeeder` hanya mengisi 7 tabel master, tidak membuat periode). Pengguna harus membuat periode baru terlebih dahulu melalui `POST /reward-punishment/periods` (`+ Periode Baru`), yang memanggil `RewardPunishmentService::initializePeriodData()` (L48–95).
   - **Ketergantungan penuh pada grup katering & status FINAL Performance + Punishment:**
     - `RewardPunishmentService::getDefaultCateringsForGroup()` (L19–46) memfilter `catering.reward_punishment_group = 'A'` atau `'B'`. Jika katering dibuat di dev via UI tanpa grup (atau berbeda dengan `catering.json`), daftar katering pada sheet/tabel grup bisa kosong.
     - `RewardPunishmentService::syncOperationalData()` (L385–455) mengambil `performa_katering` dari `LaporanPerformanceItem.total_score` (yang **bernilai `null` selama 6 komponen di Performance belum lengkap!**) dan mengambil `sanksi_*` dari `LaporanPunishmentBulanan.summary_snapshot` (yang **diblokir finalisasinya jika audit/order/kebersihan belum lengkap**).
     - `RewardPunishmentController` / `RewardPunishmentService::verifyPunishmentFinalForPeriod()` (L480–520) **memblokir finalisasi Reward & Punishment** (`"Data Punishment Belum Final"`) jika `LaporanPunishmentBulanan` pada periode tgl 20–19 terkait belum berstatus `final`, serta jika `jumlah_karyawan` pada shift belum diisi.
2. **Alur Send Report / Approval Terputus dari Modul Laporan Bulanan:**
   - Pada modul `performance/page.tsx`, `laporan-punishment/page.tsx`, dan `RewardPunishmentView.tsx`, **tidak ada tombol langsung** untuk mengirim laporan ke Approval. Pengguna wajib mengekspor file `.xlsx` terlebih dahulu, lalu membuka halaman `/send-report` (`frontend/app/(app)/send-report/page.tsx`), memilih mode `APPROVAL`, dan mengunggah ulang file Excel tersebut secara manual ke `POST /send-report`.
   - Selain itu, pada mode `APPROVAL`, `SendReportController::sendReport()` (L314–340) memvalidasi **secara ketat** bahwa setiap email approver yang diinput **harus sudah terdaftar** sebagai user aktif dengan `role = 'approver'` di tabel `user`; jika tidak, API mengembalikan `422: "Email approver belum terdaftar sebagai user approval: ..."`. Pengiriman email notifikasi juga bergantung pada `smtp_config` yang masih berisi placeholder `smtp.company.internal`.

---

## 3. Pelacakan Request Update — Standar Berat Sayur (180g) & UI Input Kalori

### 3.1 Standar Berat Sayur 180g vs Pola Item Lauk

- **Master Data (`backend/database/data/master_operational/standarberat.json`, L90–150 & L883–982):**
  - Contoh batas sayur bersantan `180.0` gram tercatat pada `id: 14`:
    `jenis_masakan: "SAYUR BERSANTAN"`, `item_role: "SAYUR"`, `berat_gram: 180.0`.
  - Untuk **Lauk**, `item_role` sudah dipecah per peran di `standarberat.json`, `WeightStandardTab.tsx` (`CANONICAL_ITEM_ROLES`, L37–54), dan `kalori-harian/input/page.tsx` (`ITEM_ROLES`, L44–60):
    - `"LAUK UTAMA"`
    - `"LAUK PENDAMPING 1"`
    - `"LAUK PENDAMPING 2"`
    - `"LAUK PENDAMPING 1 & 2"`
  - Sebaliknya untuk **Sayur**, hanya ada **satu `item_role`** yaitu `"SAYUR"`.
- **Penguncian & Perhitungan di Frontend (`frontend/app/(app)/kalori-harian/input/page.tsx`):**
  - `calculateCategory()` (L218–350) mengelompokkan bahan berdasarkan `item_role` dan melakukan *capping* (`roleStandardBerat`, mis. `180g`) secara kolektif per `item_role` berdasarkan prioritas `standar_kalori` tertinggi.
  - Pada baris input kategori **Sayur** (L1451–1473), kolom `ITEM ROLE` **dikunci mati (static box, bukan dropdown)**:
    ```tsx
    {kat === "Sayur" || kat === "Buah" ? (
      <div>{row.item_role || (kat === "Sayur" ? "SAYUR" : "BUAH")}</div>
    ) : (
      <CenteredSelect ... options={ITEM_ROLES...} />
    )}
    ```
  - Artinya seluruh bahan di bawah kategori Sayur otomatis digabung ke 1 grup `"SAYUR"` (terkena batas total 180g untuk Sayur Bersantan) dan belum bisa dipecah per item sayur (mis. `SAYUR 1`, `SAYUR 2` / komponen terpisah) seperti Lauk tanpa menambah `item_role` baru di `standarberat` + `StandarBeratController` + `WeightStandardTab.tsx` + membuka dropdown role di `kalori-harian/input/page.tsx`.
- **Backend API & Master CRUD (`backend/app/Http/Controllers/StandarBeratController.php` & `backend/app/Http/Controllers/KaloriHarianController.php`):**
  - `StandarBeratController` mengelola tabel `standarberat` (`jenis_masakan`, `item_role`, `berat_gram`), yang datanya dapat diubah dari UI Pengaturan (`frontend/components/pengaturan/WeightStandardTab.tsx`).
  - `KaloriHarianController::store()` (L180–210) menyimpan `item_role` dan `standar_berat` yang sudah dihitung dari payload `bahan`.

### 3.2 Lokasi Kode UI Input Kalori (`Nama Masakan (Nasi)` & Kontras Warna)

- **Lokasi komponen halaman:** `frontend/app/(app)/kalori-harian/input/page.tsx`
  - **Field `NAMA MASAKAN (NASI)` & `NAMA MASAKAN (SAYUR)` muncul di dua tempat pada halaman ini:**
    1. Panel header `"Jenis & Nama Masakan"` (L1281–1299):
       - `<label>NAMA MASAKAN (NASI)</label>` -> saat ini `<input type="text" placeholder="Mis. Nasi Putih / Nasi Uduk" value={namaMasakanNasi} ... />` (L1282–1289).
       - `<label>NAMA MASAKAN (SAYUR)</label>` -> `<input type="text" value={namaMasakanSayur} ... />` (L1291–1298).
    2. Di dalam masing-masing panel kategori `"Nasi"` dan `"Sayur"` (L1372–1386):
       - `(kat === "Nasi" || kat === "Sayur")` juga merender `<label>NAMA MASAKAN</label>` dengan `<input type="text" ... />` yang terikat ke state `namaMasakanNasi` / `namaMasakanSayur` yang sama.
  - **Backend terkait:** `KaloriHarianController.php` (L183–184, L335–336) menerima `nama_masakan_nasi` & `nama_masakan_sayur` sebagai string bebas. Jika `NAMA MASAKAN (NASI)` diubah menjadi dropdown di frontend, opsi dapat berupa daftar statis pilihan nasi/karbohidrat atau diambil dari endpoint master/menu plan (`activeMenuInfo`), sedangkan `Sayur` tetap `<input type="text">`.
- **Penyebab Kontras Warna Teks / Input Terlalu Samar:**
  - `frontend/app/globals.css`:
    - `--text-muted: #94a3b8` (L16) dan `--text-disabled: #cbd5e1` (L17). Warna `#94a3b8` di atas latar putih `#ffffff` hanya memiliki rasio kontras ~2,56:1 (di bawah standar keterbacaan WCAG AA 4,5:1).
    - Variabel `--text-muted` dipakai untuk semua `<label>` form (L462), `input::placeholder` / `textarea::placeholder` dengan `opacity: 0.85` (L489–492), serta label teks kosong.
    - `input:disabled, select:disabled, textarea:disabled` memakai `background: var(--border-subtle)` (`#f1f5f9`) dan `color: var(--text-disabled)` (`#cbd5e1`) dengan `opacity: 0.7` (L518–525), sehingga teks pada input yang terkunci nyaris tak terbaca.
  - `frontend/app/(app)/kalori-harian/input/page.tsx`:
    - Komponen `CenteredSelect` (L157–184) memaksa warna teks terpilih maupun placeholder menggunakan `color: "#64748b"` secara inline (bukan `#0f172a` saat sudah ada nilai terpilih) dengan border `#cbd5e1`.
    - Kotak role `Sayur` / `Buah` (L1451–1464) memakai `color: "var(--text-secondary)"` di atas `var(--border-subtle)`.

---

## 4. Pelacakan Manajemen Akun, Approval & QR Tanda Tangan Elektronik

### 4.1 Mekanisme Role Admin / "Master Admin" (Pengalihan ke `ida.r@jai.co.id`)

- **Tidak ada role khusus bernama `master_admin` di kode.** Sistem RBAC CARMEN (`backend/app/Services/CarmenPermission.php` dan `backend/app/Http/Controllers/UserController.php`) hanya mengenal 4 role: `admin`, `staff`, `approver`, dan `user` (`vendor`).
- Seluruh hak penuh manajemen pengguna (`CAN_MANAGE_USERS`: tambah user, edit role, aktif/nonaktifkan akun, reset password, kelola QR user lain) berada pada role **`admin`**:
  - `UserController::store()` / `update()` / `destroy()` / `updateStatus()` / `resetPassword()` (`backend/app/Http/Controllers/UserController.php`).
  - Frontend: `frontend/components/pengaturan/UserManagementTab.tsx` hanya tampil dan mengizinkan operasi jika `currentUser?.role === "admin"`.
  - **Proteksi mandiri di `UserController`:** seorang `admin` **tidak boleh** mendemosi role dirinya sendiri (L192–198), menonaktifkan dirinya sendiri (L288–294), atau menghapus akunnya sendiri (L254–260).
- **Cara pengalihan ke Mbak Ida (`ida.r@jai.co.id`):**
  - Melalui UI Pengaturan -> Manajemen User (login sebagai `admin` saat ini) atau CLI `php artisan carmen:create-admin` (`CreateInitialAdminCommand.php`), buatkan akun dengan `email = ida.r@jai.co.id` dan `role = admin` (atau ubah akun Mbak Ida yang sudah ada menjadi `role = admin`). Setelah Mbak Ida bisa login sebagai `admin`, akun admin lama milik Mbak Sania dapat dinonaktifkan/dihapus oleh akun `admin` Mbak Ida (bukan oleh akun lama itu sendiri).
- **Bug terkait role/approval yang perlu dicatat:**
  - `ManagementController.php` (L483) memanggil `$this->approvalService->listRequests($user, ...)`, padahal nama method yang ada di `ApprovalService.php` (L31) adalah `listApprovals(...)`.

### 4.2 Urutan Approval Berjenjang (Bu Novi -> Pak Cahyo -> Pak Teguh)

- **Definisi urutan:** Urutan approver bersifat **dinamis per pengajuan** saat user mengisi form di halaman `/send-report` (`frontend/app/(app)/send-report/page.tsx`) -> disimpan sebagai baris `approval_request_approvers` dengan kolom `sequence` (`1`, `2`, `3`, ...) dan `cycle` (`1`, ...) di `SendReportController::sendReport()` (L385–405).
- **Aturan validasi & penegakan urutan di Backend:**
  1. Saat submit (`SendReportController.php`, L314–340): setiap email approver **harus** ada di tabel `user` dengan `is_active = true` dan `role = 'approver'`. Jadi **Bu Novi, Pak Cahyo, dan Pak Teguh wajib dibuatkan akun ber-role `approver`** dengan email perusahaan masing-masing di Manajemen User sebelum bisa dipilih.
  2. Saat eksekusi (`ApprovalService::approveStep()`, L411–490):
     - Sistem mengunci step yang sedang `PENDING` (`sequence` terendah yang belum selesai).
     - Approver 1 (mis. Bu Novi, `sequence = 1`, `Checked 1`) mendapat status awal `PENDING`, sedangkan Approver 2 (`sequence = 2`, `Checked 2`) dan Approver 3 (`sequence = 3`, `Approved`) berstatus `WAITING`.
     - Ketika Approver 1 menyetujui (`APPROVED`), step berikutnya (`sequence + 1`) berubah dari `WAITING` menjadi `PENDING` (lalu berlanjut hingga step 3 selesai).
     - Untuk 3 tahap (`seq1`, `seq2`, `seq3`), `ApprovalService` (L455–480) mengecek bahwa ketiga tahap berstatus `APPROVED` dan user `seq3` aktif ber-role `approver` sebelum status utama `ApprovalRequest` berubah menjadi `APPROVED`.
  - **Catatan di kode lama/UAT:** Saat ini belum ada preset dropdown daftar default 3 pejabat (Bu Novi -> Pak Cahyo -> Pak Teguh) di `SendReportController` maupun `send-report/page.tsx`; form `/send-report` masih mengharuskan input/pemilihan urutan tiap kali pengajuan.

### 4.3 Konfigurasi Email SMTP

- **Model & Tabel:** `App\Models\SMTPConfig` -> tabel `smtp_config` (`backend/app/Models/SMTPConfig.php`).
- **Controller & Layanan Pengiriman:**
  - `SmtpController.php` (`GET /settings/smtp`, `PUT /settings/smtp`, test connection) + UI di `frontend/components/pengaturan/SmtpSettingsTab.tsx`.
  - Password SMTP dienkripsi menggunakan `Crypt::encryptString()` (`APP_KEY` Laravel!).
  - `EmailService.php` (`configureMailer()`, L31–62) menimpa konfigurasi `mail.mailers.smtp` Laravel secara dinamis dari tabel `smtp_config` setiap kali mengirim email notifikasi `REPORT_ONLY` maupun `APPROVAL` (termasuk link review `{app_url}/approval?id={id}`).
- **Data bawaan repo (`backend/database/data/master_operational/smtp_config.json`):** berisi konfigurasi dummy/internal (`smtp_host: "smtp.company.internal"`, `smtp_port: 587`, `smtp_password_encrypted: null`, `app_url: "http://10.62.230.53/carmen-frontend"`). Untuk mengirim email sungguhan di server lokal/baru, tabel `smtp_config` wajib diisi kredensial SMTP kantor yang valid melalui menu Pengaturan SMTP.

### 4.4 Cara QR E-Sign Ditempelkan ke File Excel

Ada **dua mekanisme** penempelan QR E-Sign di codebase, dan terdapat **inkonsistensi penting** antara modul PHP Laravel dan script generator Python:

1. **Saat Proses Approval Berjalan (PHP `SignatureService::stampXlsxQr()`, L650–739 & L1107–1190):**
   - Setiap `user` dapat memiliki QR verifikasi unik permanen (`/approval/signature/verify/{token}` di `SignatureController.php`, L26–75) yang PNG-nya di-generate oleh `chillerlan/php-qrcode` atau di-upload di Profil Akun / Manajemen User (`AccountSettingsTab.tsx` / `UserManagementTab.tsx`).
   - Saat approver menyetujui satu tahap (`ApprovalService::approveStep()`), `SignatureService::stampAndRecordApprovalArtifact()` (L440) membuka file `.xlsx` dengan `ZipArchive`, menyisipkan PNG QR ke `xl/media/image3.png` (Seq 1), `image2.png` (Seq 2), `image1.png` (Seq 3), menambahkan relasi + DrawingML anchor ke sheet target sesuai prioritas di `resolveTargetSheets()` (L740–815):
     - **Punishment (`RESUM`):** Seq 1 -> `AC4:AC6` (`AC7` initial), Seq 2 -> `AB4:AB6` (`AB7`), Seq 3 -> `AA4:AA6` (`AA7`).
     - **Performance (`RESUME`):** Seq 1 -> `F`, Seq 2 -> `E`, Seq 3 -> `D` (baris 7 untuk initial).
     - **Reward & Punishment (`GRUP A` / `GRUP B`):** Seq 1 -> `H`, Seq 2 -> `G`, Seq 3 -> `F` (baris 45 untuk initial).
     - **Sheet umum (`ESign`):** Seq 1 -> `D9`, Seq 2 -> `C9`, Seq 3 -> `B9`.
   - Inisial dihitung dinamis dari nama user (`$user->nama`) pada `updateSheetCellText()` (L1115–1125), namun fallback `updateSheetCellText` masih menyisakan `'NIA'` / `'CAN'` jika user tidak ditemukan.
   - URL verifikasi di dalam QR berasal dari `SignatureService::getEffectiveAppUrl()` (L44–87), yang membaca `smtp_config.app_url`, lalu fallback ke `.env` (`APP_FRONTEND_URL` / `APP_URL`), dan **masih menempelkan suffix `/carmen-frontend`** pada request host!

2. **Di Generator Python (`backend/scripts/generators/approval_excel_qr.py` & `esign_excel_service.py` & `reward_punishment_excel.py`):**
   - Ketiga file Python ini **masih men-hardcode email dan inisial developer sebelumnya**:
     - `sanianurmirza@gmail.com` -> `"Checked 1"`, inisial `"NIA"`
     - `niamirza521@gmail.com` -> `"Checked 2"`, inisial `"CAN"`
     - Slot `"Approved"` (Seq 3) bertanda `UNCONFIGURED` (`is_active: False` di `approval_excel_qr.py`, L58–75).
   - **Implikasi:** Saat tim JAI beralih ke approver resmi (Bu Novi -> Pak Cahyo -> Pak Teguh), konfigurasi hardcoded di `approval_excel_qr.py`, `esign_excel_service.py`, dan komentar/fallback `reward_punishment_excel.py` harus dibersihkan/disesuaikan agar tidak menampilkan atau men-stamp nama/inisial Mbak Sania (`NIA`) atau `CAN`, sekaligus memastikan QR base-URL mengarah ke domain/path produksi yang benar (`10.62.230.51/carmen/` atau sesuai konfigurasi baru).

---

## 5. Checklist Handover untuk Mbak Sania

Daftar file, data, kredensial, dan informasi operasional yang **tidak tersedia di dalam kedua repository** dan wajib diminta/dikonfirmasi saat serah terima:

1. **File Konfigurasi & Secret Produksi (`10.62.230.51`):**
   - File `.env` produksi di `backend/` (khususnya `APP_KEY` agar enkripsi password SMTP pada database existing tetap bisa didekripsi, kredensial `DB_*` PostgreSQL, `APP_URL` / `APP_FRONTEND_URL`, `PYTHON_BINARY_PATH`, `CORS_ALLOWED_ORIGINS`).
   - Konfigurasi `.env` / `.env.production` aktual yang terpasang di server (untuk memastikan apakah server memakai path `/carmen/` atau `/carmen-frontend/` + `/carmen-laravel/`).
2. **Database Backup & File Media Produksi:**
   - Dump database PostgreSQL produksi (`.sql` / `.dump`) yang berisi data transaksi berjalan, daftar user aktual, `smtp_config`, `catering`, serta `approval_requests`. *(Di repo hanya ada `database/data/master_operational/*.json` tanpa data transaksi dan tanpa tabel `user`.)*
   - Folder `backend/storage/app/uploads/` (foto bukti kalori minus, foto temuan audit, lampiran file `approvals/`, dan gambar QR E-Sign pada `signatures/`).
3. **Konfigurasi Web Server & Proses di Server Lokal (`10.62.230.51/carmen/`):**
   - Konfigurasi Apache VirtualHost / `httpd.conf` / `httpd-vhosts.conf` di `C:\xampp\apache\...` (karena di repo ada `.htaccess` `/carmen-frontend/`, XML WinSW menunjuk `C:\xampp\htdocs\carmen\frontend`, sedangkan URL target yang disebut adalah `10.62.230.51/carmen/`).
   - Cara restart & status Windows Service (`carmen-frontend-service.xml`, Task Scheduler / WinSW / PostgreSQL service) serta lokasi instalasi Python & virtual environment di server produksi.
   - SOP build & deploy di server (apakah upload hasil `npm run build` + `sync-export.js` statis atau menjalankan `next start`).
4. **Master Data & Aturan Bisnis yang Perlu Dikonfirmasi:**
   - **Master data gramasi per item sayur** (apakah sayur tetap digabung maksimal 180g untuk Sayur Bersantan, atau akan dipecah per item sayur seperti `Lauk Pendamping 1`, `Lauk Pendamping 2`, beserta daftar `jenis_masakan` yang terdampak).
   - Daftar resmi item dropdown untuk **Nama Masakan (Nasi)** pada form Input Kalori.
   - Email resmi, nama lengkap, jabatan, dan inisial resmi untuk 3 approver (`Bu Novi`, `Pak Cahyo`, `Pak Teguh`) serta konfirmasi slot posisi di tabel E-Sign Excel (`Checked 1`, `Checked 2`, `Approved`).
   - Kredensial **SMTP relay internal PT JAI** (host, port, TLS/SSL, username, password, `email_sender`) yang aktif dipakai untuk notifikasi email approval.
   - Kasus historis data produksi terkait: akun/periode mana saja yang memunculkan angka Kelayakan minus tidak wajar pada server existing untuk direkonsiliasi dengan data DB produksi.

