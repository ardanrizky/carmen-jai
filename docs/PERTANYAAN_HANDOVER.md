# Pertanyaan & Checklist Handover Paket A (Meeting 6 Januari)

Dokumen ini disiapkan sebagai panduan konfirmasi teknis dan bisnis bersama **Mbak Sania**, **Bu Novi**, dan **Mbak Ida** sebelum melanjutkan perbaikan lanjutan (rumus bisnis, migrasi data produksi, dan konfigurasi QR E-Sign / SMTP) pada branch `ardan/fix-linking-carmen`.

---

## A. Kebutuhan Server, Konfigurasi & Data Produksi

1. **File `.env` Produksi (`backend/.env` & `frontend/.env*`)**
   - Mohon salinan `.env` produksi di server `10.62.230.51` — terutama nilai **`APP_KEY`** Laravel.
   - *Catatan:* Password SMTP pada tabel `smtp_config` dienkripsi memakai `APP_KEY` (`Crypt::encryptString()`). Tanpa `APP_KEY` yang sama, dump DB produksi tidak bisa mendekripsi kredensial SMTP lama.
   - Pastikan nilai aktual `PYTHON_BINARY_PATH` / `PYTHON_BINARY`, `CORS_ALLOWED_ORIGINS`, `SANCTUM_STATEFUL_DOMAINS`, dan URL frontend (`APP_URL` / `NEXT_PUBLIC_BASE_PATH`: apakah memakai `/carmen/` atau `/carmen-frontend/` + `/carmen-laravel/`).

2. **Dump Database PostgreSQL Produksi (`.sql` / `.dump`)**
   - Apakah tersedia backup database produksi lengkap (termasuk tabel transaksi harian, `user`, `catering`, `smtp_config`, `laporan_*`, `approval_*`)?
   - Kasus historis data produksi yang perlu ikut dicek bersama: periode & vendor mana pada server eksisting yang sebelumnya memunculkan angka **Kelayakan minus tidak wajar**, untuk direkonsiliasi dengan data di dump SQL produksi.

3. **Folder Media & Lampiran (`backend/storage/app/uploads/`)**
   - Mohon salinan folder `backend/storage/app/uploads/` dari server produksi agar file foto bukti Kalori Minus, foto temuan Audit Dapur, dokumen Excel yang pernah dikirim ke `approvals/`, dan gambar QR E-Sign di `signatures/` tidak broken saat dijalankan di server baru / lokal.

4. **SOP Deploy & Konfigurasi Server Lokal (`10.62.230.51/carmen/`)**
   - Bagaimana konfigurasi Apache (`httpd.conf` / `httpd-vhosts.conf`) serta Windows Service (WinSW `carmen-frontend-service.xml`, Task Scheduler, PostgreSQL service) di server lokal?
   - Saat deploy pembaruan frontend Next.js dan backend Laravel di server `10.62.230.51`, apakah menggunakan static export (`npm run build` + `sync-export.js`) atau Node server (`next start`), serta bagaimana urutan restart service-nya?
   - Apakah server menggunakan Python global atau virtual environment (`.venv`) tertentu?

---

## B. Konfirmasi Rumus Bisnis `Kelayakan` (`Punishment` vs `Reward & Punishment`)

1. **Basis Order Potongan Kelayakan: `SUM ~30 hari` vs `Rata-rata Harian`**
   - Saat ini pada `PunishmentMonthlyService::agregasiKelayakan()`, potongan poin/porsi Kelayakan (`6%` untuk rata-rata `85–90%`, `10%` untuk `< 85%`) dikalikan dengan `resolvePunishmentOrderSource()` yang menjumlahkan seluruh `jumlah_order` selama ~30 hari (**SUM bulanan**).
   - Sebaliknya, pada `RewardPunishmentService::syncOperationalData()`, kolom `jumlah_order_berjalan` dihitung dari **rata-rata order harian** (`SUM(jumlah_order) / jumlah hari operasional`), lalu langsung menjumlahkan `sanksi_kelayakan` dari snapshot Punishment ke rumus `hasil_perhitungan = jumlah_order_berjalan + total_sanksi + reward`.
   - **Contoh hasil verifikasi data dummy Desember 2026 (5 hari):** vendor `ANEKA RASA` (Grup A Pagi) memiliki `order_berjalan = 320` (rata-rata harian), sedangkan `sanksi_kelayakan = 96` dan `total_sanksi = 448` (> `order_berjalan` harian!). Jika dalam produksi ~30 hari, `total_sanksi` dapat jauh lebih besar daripada order harian.
   - **Pertanyaan untuk Bu Novi / Mbak Sania:**
     - Pada lembar Excel **Reward & Punishment** PT JAI yang resmi, basis `sanksi_kelayakan` dan `sanksi_*` lainnya seharusnya memakai **rata-rata harian** (proporsional dengan `jumlah_order_berjalan`), **SUM bulanan**, atau **konversi lain**?

2. **Tampilan Rincian Kelayakan di UI & Excel Punishment (`pengurangan_poin_pagi` vs `total_order`)**
   - Secara default `PunishmentMonthlyService::bangunLaporanPunishmentBulanan()` memakai `shift_basis = 'total_order'` (sehingga potongan Pagi dan Malam sama-sama dihitung dan dijumlahkan ke `total_punishment_pagi` & `total_punishment_malam`).
   - Namun pada UI `laporan-punishment/page.tsx` Tab `2. Menu dan Kelayakan` dan `punishment_monthly_excel_ooxml.py`, kolom rincian hanya menampilkan `pengurangan_poin_pagi` (`Malam` tidak ditampilkan di sub-tabel Kelayakan).
   - **Pertanyaan:** Apakah sub-tabel Kelayakan memang sengaja hanya menampilkan Pagi, perlu menampilkan kolom `Pagi` & `Malam` terpisah, atau memang potongan Kelayakan seharusnya memakai basis `pagi_only`?

3. **Label Unit Kolom `Performa` di UI Reward & Punishment**
   - Pada `RewardPunishmentView.tsx`, nilai `performa_katering` (skor `0–100` dari `LaporanPerformanceItem.total_score`) dirender dengan akhiran `%` (mis. `100,00%`), sedangkan di modul Performance satuannya berupa poin `0–100`. Apakah di Excel/UI tetap poin atau persen?

---

## C. Konfirmasi Aturan Finalisasi Ketat (`Kebersihan Kantin` & `Audit Dapur`)

1. **Kebersihan Kantin (`KebersihanKantinDailyAssessment`)**
   - Saat ini `PerformanceMonthlyService` & `PunishmentMonthlyService` mewajibkan seluruh shift aktif (`CateringDailyOrder` / `KaloriHarian`) memiliki penilaian Kebersihan Kantin berstatus **`final`**; jika ada 1 saja shift `missing` atau masih `draft`, maka `total_score`, `grade`, dan tombol **Finalisasi** diblokir (dan formula Kebersihan menggunakan *worst-case* / skor terendah, bukan rata-rata).
   - **Pertanyaan:** Apakah untuk periode berjalan atau kondisi darurat (mis. hari libur/tanpa inspeksi) aturan blokir 100% `final` per shift tetap wajib ketat, atau boleh ada pengecualian / batas toleransi kelengkapan?

2. **Audit Dapur (`AuditEntry`)**
   - Saat ini `AuditService::resolveFinalAuditsForPeriod()` mengizinkan *carry-forward* audit `final` dari periode sebelumnya bila belum ada audit baru, tetapi tetap memblokir Finalisasi laporan jika ada audit berstatus `draft` pada rentang periode atau ada vendor yang belum punya audit `final` sama sekali.
   - **Pertanyaan:** Apakah mekanisme blokir finalisasi Audit ini sudah sesuai SOP tim QA/IR?

---

## D. Data Penyesuaian QR E-Sign Excel, Approver & SMTP PT JAI

1. **Data Resmi Approver Berjenjang (Bu Novi -> Pak Cahyo -> Pak Teguh)**
   - Untuk menggantikan konfigurasi developer lama yang masih hardcoded di `backend/scripts/generators/approval_excel_qr.py` (`sanianurmirza@gmail.com` / `"NIA"`, `niamirza521@gmail.com` / `"CAN"`) dan `backend/scripts/generators/esign_excel_service.py`:
     - **Sequence 1 (`Checked 1`)** — Bu Novi: mohon **nama lengkap**, **email resmi `@jai.co.id`**, dan **inisial 3 huruf** untuk kolom template Excel.
     - **Sequence 2 (`Checked 2`)** — Pak Cahyo: mohon **nama lengkap**, **email resmi `@jai.co.id`**, dan **inisial 3 huruf**.
     - **Sequence 3 (`Approved`)** — Pak Teguh: mohon **nama lengkap**, **email resmi `@jai.co.id`**, dan **inisial 3 huruf**.
   - Konfirmasi apakah ketiga akun tersebut akan menggunakan QR verifikasi permanen auto-generate sistem (`SignatureController`) atau gambar QR/stempel khusus yang sudah dimiliki PT JAI.

2. **Verifikasi Posisi Kotak Tanda Tangan (`Approved`, `Checked 2`, `Checked 1`) di Template Excel**
   - Mohon konfirmasi posisi sel QR & inisial di `approval_excel_qr.py` / `SignatureService::resolveTargetSheets()` agar tidak bergeser saat ditimpa QR:
     - **Punishment (`RESUM`):** `AA4:AA6` (`Approved` / Seq 3), `AB4:AB6` (`Checked 2` / Seq 2), `AC4:AC6` (`Checked 1` / Seq 1), baris `7` untuk inisial.
     - **Performance (`RESUME`):** Kolom `D` (`Approved`), `E` (`Checked 2`), `F` (`Checked 1`), baris `4:6` QR & `7` inisial.
     - **Reward & Punishment (`GRUP A` & `GRUP B`):** Kolom `F` (`Approved`), `G` (`Checked 2`), `H` (`Checked 1`), baris `45` untuk inisial.
     - **Laporan Harian/Mingguan (`ESign`):** Kolom `Approved` (Seq 3), `Checked 2` (Seq 2), `Checked 1` (Seq 1), `Prepared`.

3. **Pengalihan Admin Utama (`ida.r@jai.co.id`) & Kredensial SMTP PT JAI**
   - Konfirmasi akun `admin` baru untuk Mbak Ida (`ida.r@jai.co.id`) dan jadwal penonaktifan akun `admin` lama milik Mbak Sania setelah serah terima selesai.
   - Mohon data **SMTP server internal PT JAI** aktif untuk diisikan di menu Pengaturan SMTP (`smtp_config`): `smtp_host`, `smtp_port`, `use_tls` / `use_ssl`, `smtp_username`, `smtp_password`, `email_sender`, `sender_name`, serta `app_url` tujuan link email approval.
