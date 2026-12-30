<#
.SYNOPSIS
  Menjalankan server lokal CARMEN (Backend Laravel + Frontend Next.js) di Windows.

.DESCRIPTION
  Script helper ringan untuk pengembangan lokal:
  1. Memeriksa keberadaan file environment backend (.env) dan frontend (.env.local).
  2. Menjalankan Laravel API server di http://127.0.0.1:8000 pada jendela PowerShell terpisah.
  3. Menjalankan Next.js dev server di http://localhost:3001 pada terminal saat ini.

.NOTES
  Prasyarat sebelum pertama kali menjalankan script ini:
  - Backend : cd backend ; copy .env.example .env ; composer install ; php artisan key:generate ; php artisan migrate
  - Frontend: cd frontend ; copy .env.example .env.local ; npm install
  - Python  : siapkan venv di root monorepo (.venv) dan install backend/scripts/requirements.txt untuk export Excel.
#>

$ErrorActionPreference = "Stop"

# Tentukan root monorepo dari lokasi folder scripts/
$RepoRoot = Split-Path -Parent $PSScriptRoot
$BackendDir = Join-Path $RepoRoot "backend"
$FrontendDir = Join-Path $RepoRoot "frontend"

Write-Host "==================================================" -ForegroundColor Cyan
Write-Host " CARMEN JAI - Local Development Launcher" -ForegroundColor Cyan
Write-Host " Root Workspace: $RepoRoot" -ForegroundColor Gray
Write-Host "==================================================" -ForegroundColor Cyan

# 1. Validasi dasar file .env agar pengembang langsung tahu jika ada konfigurasi yang belum dibuat
if (-not (Test-Path (Join-Path $BackendDir ".env"))) {
    Write-Warning "File backend/.env belum ditemukan. Salin dari backend/.env.example dan sesuaikan DB_* sebelum menggunakan aplikasi."
}

if (-not (Test-Path (Join-Path $FrontendDir ".env.local"))) {
    Write-Warning "File frontend/.env.local belum ditemukan. Jika backend lokal berjalan di port 8000, atur NEXT_PUBLIC_API_URL=http://127.0.0.1:8000 di frontend/.env.local."
}

# 2. Jalankan Laravel Backend di jendela PowerShell baru (port 8000)
Write-Host "`n[1/2] Menjalankan Laravel Backend di http://127.0.0.1:8000 ..." -ForegroundColor Green
$BackendCmd = "Set-Location '$BackendDir'; php artisan serve --host=127.0.0.1 --port=8000"
Start-Process powershell -ArgumentList "-NoExit", "-Command", $BackendCmd

# 3. Jalankan Next.js Frontend di terminal saat ini (port 3001 sesuai package.json)
Write-Host "[2/2] Menjalankan Next.js Frontend di http://localhost:3001 ..." -ForegroundColor Green
Write-Host "Tekan Ctrl+C untuk menghentikan Frontend (tutup jendela Backend secara terpisah)." -ForegroundColor Yellow

Push-Location $FrontendDir
try {
    npm run dev
}
finally {
    Pop-Location
}

