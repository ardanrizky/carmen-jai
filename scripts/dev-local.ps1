<#
.SYNOPSIS
  Menjalankan server lokal CARMEN (Backend Laravel + Frontend Next.js) di Windows.

.DESCRIPTION
  Script helper pengembangan lokal:
  1. Memeriksa file environment backend (.env) dan frontend (.env.local).
  2. Memilih binary PHP >= 8.2 (prioritas PHP 8.4 dari WinGet agar tidak bentrok dengan PHP 8.0 XAMPP).
  3. Menjalankan Laravel API server di http://127.0.0.1:8000 pada jendela PowerShell terpisah.
  4. Menjalankan Next.js dev server di http://127.0.0.1:3001 pada terminal saat ini.

.NOTES
  Prasyarat sebelum pertama kali menjalankan script ini:
  - Backend : backend/.env, composer install, php artisan key:generate, php artisan migrate
  - Frontend: frontend/.env.local, npm install
  - Python  : .venv di root monorepo dengan package backend/scripts/requirements.txt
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

# 1. Validasi dasar file .env lokal
if (-not (Test-Path (Join-Path $BackendDir ".env"))) {
    Write-Warning "File backend/.env belum ditemukan. Salin dari backend/.env.example dan sesuaikan DB_* sebelum menggunakan aplikasi."
}

if (-not (Test-Path (Join-Path $FrontendDir ".env.local"))) {
    Write-Warning "File frontend/.env.local belum ditemukan. Atur NEXT_PUBLIC_BASE_PATH= dan NEXT_PUBLIC_API_URL=http://127.0.0.1:8000 di frontend/.env.local."
}

# 2. Resolusi binary PHP >= 8.2 (cari WinGet PHP 8.4+ terlebih dahulu)
$PhpExe = $null
$WinGetPhp = Get-ChildItem "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.8.4*" -Directory -ErrorAction SilentlyContinue | Select-Object -First 1
if ($WinGetPhp -and (Test-Path (Join-Path $WinGetPhp.FullName "php.exe"))) {
    $PhpExe = Join-Path $WinGetPhp.FullName "php.exe"
} else {
    $CmdPhp = Get-Command php -ErrorAction SilentlyContinue
    if ($CmdPhp) { $PhpExe = $CmdPhp.Source }
}

if (-not $PhpExe) {
    throw "Binary PHP >= 8.2 tidak ditemukan. Pastikan PHP 8.4+ terpasang."
}

Write-Host "Menggunakan PHP: $PhpExe" -ForegroundColor Gray

# 3. Jalankan Laravel Backend di jendela PowerShell baru (port 8000)
Write-Host "`n[1/2] Menjalankan Laravel Backend di http://127.0.0.1:8000 ..." -ForegroundColor Green
$BackendCmd = "Set-Location '$BackendDir'; & '$PhpExe' artisan serve --host=127.0.0.1 --port=8000"
Start-Process powershell -ArgumentList "-NoExit", "-Command", $BackendCmd

# 4. Jalankan Next.js Frontend di terminal saat ini (port 3001 sesuai package.json)
Write-Host "[2/2] Menjalankan Next.js Frontend di http://127.0.0.1:3001 ..." -ForegroundColor Green
Write-Host "Tekan Ctrl+C untuk menghentikan Frontend (tutup jendela Backend secara terpisah)." -ForegroundColor Yellow

Push-Location $FrontendDir
try {
    npm run dev -- --hostname 127.0.0.1
}
finally {
    Pop-Location
}
