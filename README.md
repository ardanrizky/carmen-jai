# CARMEN (Catering Management System) — JAI Monorepo

Monorepo ini menggabungkan aplikasi **CARMEN** (PT JAI) dari repositori terpisah menjadi satu repositori terpadu tanpa mengubah struktur internal masing-masing aplikasi.

## Struktur Monorepo

```text
carmen-JAI/
├── frontend/   # Aplikasi web Next.js 14 (React 18, TypeScript) + static export
├── backend/    # REST API Laravel 11 (PHP 8.2+) + generator Excel/QR Python 3.10+
├── docs/       # Dokumentasi teknis, peta kode, & laporan audit awal
├── scripts/    # Script bantu pengembangan lokal (Windows PowerShell)
├── samples/    # Folder contoh file Excel rapor, master data, & uji sementara (di-ignore Git)
├── .gitignore  # Aturan ignore gabungan (Node/Next.js, Laravel/PHP, Python, env, storage, samples)
└── README.md
```

## Tech Stack

- **Frontend (`frontend/`)**: Next.js `14.2.35`, React `18`, TypeScript `5`, ExcelJS `4.4.0`, Lucide React `0.383.0`.
- **Backend (`backend/`)**: Laravel Framework `^11.31` (PHP `^8.2`), `chillerlan/php-qrcode` `^6.0`, `simplesoftwareio/simple-qrcode` `^4.2`.
- **Report & QR Generator (`backend/scripts/`)**: Python `3.10+` (`openpyxl`, `pandas`, `Pillow`, `qrcode`, `numpy`).
- **Database**: PostgreSQL (utama/produksi) dengan dukungan SQLite untuk pengujian lokal ringan.

## Variabel Environment yang Dibutuhkan

Salin file contoh pada masing-masing folder sebelum menjalankan aplikasi:

### 1. Backend (`backend/.env` dari `backend/.env.example`)
- **Aplikasi**: `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_TIMEZONE`, `APP_URL`, `APP_LOCALE`, `APP_FALLBACK_LOCALE`
- **Database**: `DB_CONNECTION` (`pgsql`), `DB_HOST`, `DB_PORT` (`5432`), `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- **Session & Security**: `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN`, `SESSION_SECURE_COOKIE`, `SESSION_HTTP_ONLY`, `SESSION_SAME_SITE`
- **CORS & Sanctum**: `CORS_ALLOWED_ORIGINS`, `SANCTUM_STATEFUL_DOMAINS`
- **Storage, Cache & Queue**: `FILESYSTEM_DISK`, `CACHE_STORE`, `QUEUE_CONNECTION`
- **Logging**: `LOG_CHANNEL`, `LOG_LEVEL`, `LOG_DAILY_DAYS`
- **Python Generator**: `PYTHON_PATH` (path ke `python.exe` yang memiliki dependency `backend/scripts/requirements.txt`)
- **SMTP Mail**: `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`

### 2. Frontend (`frontend/.env.local` atau `.env.production` dari `frontend/.env.example`)
- `NEXT_PUBLIC_BASE_PATH`: Subpath aplikasi (misal kosong `""` untuk root lokal, atau subpath server seperti `/catering-ir/public` / `/carmen`)
- `NEXT_PUBLIC_API_URL`: Base URL API backend (misal `http://127.0.0.1:8000` saat dev lokal)
- `BACKEND_API_TARGET`: Target internal backend untuk rewrite (jika digunakan)
- `PORT`: Port server Node Next.js (default script `dev`/`start`: `3001`, contoh env produksi: `3000`)
- `NODE_ENV`: `development` atau `production`

## Cara Menjalankan Secara Lokal

### 1. Jalankan Backend (`backend/`)
```powershell
cd backend
copy .env.example .env
composer install
php artisan key:generate
# Sesuaikan konfigurasi DB_*, PYTHON_PATH, dan CORS_ALLOWED_ORIGINS di backend/.env
php artisan migrate
php artisan db:seed
php artisan serve --port=8000
```

Pastikan juga Python venv untuk generator Excel/QR terpasang:
```powershell
python -m venv backend\scripts\venv
backend\scripts\venv\Scripts\pip install -r backend\scripts\requirements.txt
```

### 2. Jalankan Frontend (`frontend/`)
```powershell
cd frontend
copy .env.example .env.local
# Sesuaikan NEXT_PUBLIC_BASE_PATH= dan NEXT_PUBLIC_API_URL=http://127.0.0.1:8000
npm install
npm run dev
```

Frontend dev server berjalan di `http://localhost:3001` (atau sesuai `NEXT_PUBLIC_BASE_PATH`), terhubung ke backend di `http://127.0.0.1:8000`.

### Menjalankan Cepat dengan Script Helper
Setelah `.env`, `.env.local`, dan dependency terpasang, jalankan backend dan frontend sekaligus dari root monorepo:
```powershell
.\scripts\dev-local.ps1
```

## Dokumentasi

- Peta kode cepat (menu -> frontend -> controller/service -> tabel DB): [docs/PETA_KODE.md](docs/PETA_KODE.md)
- Laporan audit awal & pelacakan akar masalah: [docs/AUDIT_AWAL.md](docs/AUDIT_AWAL.md)
- Panduan folder contoh sementara: [samples/README.md](samples/README.md)

