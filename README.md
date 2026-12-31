# Orders Express — Sistem Logistik & Pelacakan Pengiriman Barang Lokal

Aplikasi web full-stack bergaya **Modern Dark Bento Logistics Dashboard** berbasis **PHP OOP (MVC + Composer PSR-4)**, **MySQL**, **HTML5 Semantik**, **CSS3 Responsif**, dan **Vanilla JavaScript (async/await + fetch)** untuk tugas PjBL Pemrograman Web.

> **Catatan Pembelajaran**: *Orders Express* adalah aplikasi fiktif yang dibuat khusus untuk keperluan pembelajaran. Seluruh data pengiriman, tarif, zona, dan akun petugas bersifat fiktif.

---

## Fitur Utama

1. **Halaman Publik Lengkap (Tanpa Login)**:
   - **Beranda / Landing Page** dengan Hero interaktif, ringkasan layanan, widget pelacakan cepat, dan tautan navigasi responsif.
   - **Cek Resi Publik** (`GET /lacak`, `GET /api/track`) dengan *rate limiting*, progress & timeline kronologis, serta penyamaran privasi nama penerima (`B*** S******`).
   - **Cek Tarif Ongkir** (`GET /cek-ongkir`, `GET /api/public/rates/check`) berbasis data `zones` & `rates`.
   - **Cari Drop Point** (`GET /drop-point`, `GET /api/public/drop-points`) dengan filter zona, pencarian lokasi, jam operasional, dan status Buka/Tutup.
2. **Antarmuka Modern Dark Bento + Light/Dark Switch + Animasi Halus**:
   - Tema default Dark Matte (`#0D0E10` & `#1A1B1E`), aksen **Oranye** (`#FF7A1A`), ambient living background, glass Bento cards, micro-interactions, *animated KPI counter*, *skeleton shimmer loader*, serta dukungan penuh `@media (prefers-reduced-motion: reduce)`.
   - Sidebar kiri dapat di-collapse di desktop dan menjadi slide-out drawer pada layar mobile.
3. **Portal Admin Gudang** (`/admin`):
   - **Overview Bento Dashboard** dengan grafik **Chart.js** (*Distribusi Status*, *Pengiriman Mingguan*, dan *Performa Kurir*).
   - **Buat Paket** (resi acak unik `OE-YYYYMMDD-XXXX`, kalkulasi ongkir otomatis, log awal di `tracking_logs` & `activity_logs`).
   - **Kelola Pengiriman Aktif**, koreksi data penerima, penugasan kurir, **Arsip / Soft Delete**, manajemen **Kurir**, **Tarif & Zona**, serta **Log Aktivitas**.
4. **Portal Kurir** (`/kurir`):
   - **Tugas Saya** khusus paket yang ditugaskan kepada kurir yang sedang login.
   - **State Machine Ketat** (`Diterima Gudang` → `Dikemas` → `Dalam Perjalanan` → `Sedang Diantar` → `Terkirim` / `Gagal Kirim`), alasan wajib untuk `Gagal Kirim`, dan unggahan foto bukti terima tervalidasi untuk `Terkirim`.
   - **Riwayat Antar**.
5. **Portal Member / Seller** (`/seller`):
   - **Overview Statistik** (Total Paket, Dalam Pengiriman, Terkirim, dan rekap COD).
   - **Buat Pengiriman Baru** dengan integrasi *Buku Alamat* (*Address Book*) dan kalkulasi ongkir otomatis.
   - **Riwayat Pengiriman & Cetak Label Resi** siap cetak (`@media print`).

---

## Keamanan Tahap 5 — Autentikasi, Otorisasi, dan File Storage

Seluruh 5 aspek keamanan backend telah diterapkan:

1. **Login & Bearer Token API** (`app/Core/TokenManager.php`, `app/Core/Auth.php`):
   - Mendukung **PHP Session** (`httponly`, `SameSite=Lax`, `session_regenerate_id(true)`) untuk web dan **API Bearer Token** revocable (prefix `oe_`, disimpan sebagai **hash SHA-256** di tabel `auth_tokens`).
   - Token invalid tidak pernah jatuh kembali ke session cookie secara diam-diam.
   - Endpoint API autentikasi:
     - `POST /api/auth/login` — menerbitkan Bearer token (rate-limited 5 percobaan / 5 menit).
     - `GET /api/auth/me` — profil pengguna, metode auth (`bearer` / `session`), metadata token, dan daftar izin.
     - `POST /api/auth/logout` — mencabut Bearer token aktif atau mengakhiri session.
     - `POST /api/auth/revoke-all` — mencabut seluruh Bearer token aktif milik pengguna.
2. **Middleware Proteksi Rute** (`app/Middleware/*`, `app/Core/Router.php`, `public/index.php`):
   - Pipeline middleware PSR-4 dengan dukungan `Router::group()` dan middleware per-rute:
     - `AuthMiddleware` (401 JSON untuk API/file, redirect `/login` untuk web).
     - `RoleMiddleware` (mendukung multi-role RBAC).
     - `CsrfMiddleware` (ketat untuk session; otomatis dilewati untuk stateless Bearer token).
     - `RateLimitMiddleware` (HTTP 429 JSON untuk API, flash + redirect untuk web).
3. **Role Access / RBAC & Ownership** (`app/Core/AccessControl.php`):
   - Kebijakan izin terpusat untuk `admin`, `kurir`, dan `seller`, termasuk pemeriksaan kepemilikan pengiriman, bukti terima, dan buku alamat.
4. **Validasi Upload Diperketat** (`app/Core/FileStorage.php`, `app/Core/Security.php`):
   - Batas ukuran `1 byte` hingga `2 MB`, allowlist ekstensi (`jpg`, `jpeg`, `png`).
   - Menolak null byte, path traversal, dan ekstensi ganda berbahaya (mis. `shell.php.jpg`).
   - Verifikasi **MIME via `finfo`**, kecocokan ekstensi vs MIME, **raw magic bytes** (`FF D8 FF` untuk JPEG, `89 50 4E 47 0D 0A 1A 0A` untuk PNG), serta batas dimensi gambar (`10px–6000px`).
   - Nama berkas diacak (`proof-YYYYMMDD-<32hex>.<ext>`).
5. **Storage Aman di Luar Webroot** (`storage/proofs/`, `app/Controllers/FileController.php`):
   - Seluruh foto bukti terima disimpan di `storage/proofs/` (di luar `public/`) dengan `.htaccess` `Require all denied`.
   - `public/uploads/proofs/.htaccess` ikut diblokir dari akses langsung.
   - Berkas hanya dapat diakses melalui endpoint terproteksi `GET /files/proofs/{filename}` yang memeriksa **autentikasi + RBAC + kepemilikan pengiriman** dan menambahkan header `X-Content-Type-Options: nosniff` serta `Cache-Control: private, no-store, max-age=0`.

---

## Cara Menjalankan di Laragon (Apache + PHP + MySQL)

1. Jalankan **Composer** di folder proyek untuk memastikan autoloader PSR-4 siap:
   ```bash
   composer dump-autoload
   ```
2. Nyalakan **Apache** dan **MySQL** di Laragon.
3. Impor file SQL berikut secara berurutan lewat **HeidiSQL** (*File → Run SQL file...*) atau **phpMyAdmin** (*Import*):
   1. `database.sql` (skema inti & data demo awal)
   2. `database_migration_public_seller.sql` (role `seller`, `drop_points`, `address_book`, dan seed Seller)
   3. `database_migration_tahap5_security.sql` (tabel `auth_tokens` untuk Bearer Token API)
4. Periksa `config/database.php` (default: host `127.0.0.1`, database `orders_express`, user `root`, password kosong).
5. Jalankan lewat Laragon (`http://localhost/orders-express/` atau VirtualHost ke folder `public/`) atau dengan server bawaan PHP (gunakan `public/router.php` agar rute `/files/proofs/{filename}` diproses sama seperti Apache `.htaccess`):
   ```bash
   php -S localhost:8000 -t public public/router.php
   ```
   Lalu buka `http://localhost:8000`.

---

## Akun Uji Coba Fiktif

| Peran | Email | Kata Sandi |
| :--- | :--- | :--- |
| **Admin Gudang** | `admin@ordersexpress.test` | `Admin123!` |
| **Kurir 1 (Dimas Saputra)** | `kurir1@ordersexpress.test` | `Kurir123!` |
| **Kurir 2 (Nadia Kusuma)** | `kurir2@ordersexpress.test` | `Kurir123!` |
| **Seller 1** | `seller1@ordersexpress.test` | `Seller123!` |
| **Seller 2** | `seller2@ordersexpress.test` | `Seller123!` |

### Contoh Nomor Resi Uji Coba
- `OE-20261130-A7F9` (`Sedang Diantar`)
- `OE-20261130-B4K2` (`Diterima Gudang`)
- `OE-20261129-C3D8` (`Dikemas`)
- `OE-20261128-D6P5` (`Dalam Perjalanan`)
- `OE-20261127-F9K4` (`Gagal Kirim`)
- `OE-20261126-H2M6` (`Terkirim` — memiliki bukti terima di `storage/proofs/`)

### Contoh Penggunaan API Bearer Token
```bash
# 1. Login untuk memperoleh Bearer token
curl -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@ordersexpress.test","password":"Admin123!","device_name":"curl-test"}'

# 2. Akses profil & dashboard dengan token
curl http://localhost:8000/api/auth/me \
  -H "Authorization: Bearer oe_TOKEN_ANDA"

# 3. Akses bukti terima privat
curl -I http://localhost:8000/files/proofs/sample-proof-h2m6.png \
  -H "Authorization: Bearer oe_TOKEN_ANDA"

# 4. Logout (mencabut token)
curl -X POST http://localhost:8000/api/auth/logout \
  -H "Authorization: Bearer oe_TOKEN_ANDA"
```

---

## Integrasi Full-Stack, Deployment Production & Rollback (Tahap 6)

### 1. Build & Persiapan Production
1. Optimalkan autoloader Composer PSR-4 tanpa dependensi dev:
   ```bash
   composer dump-autoload --optimize --no-dev
   ```
2. Verifikasi seluruh sintaks PHP & JavaScript bersih:
   ```bash
   node --check public/js/app.js
   php -l public/index.php
   ```
3. Pastikan konfigurasi database memakai **environment variable** (tanpa hardcode kredensial production) sesuai [config/database.php](config/database.php):
   - `DB_HOST` (host MySQL production)
   - `DB_PORT` (default `3306`)
   - `DB_NAME` (default `orders_express`)
   - `DB_USER` & `DB_PASS` (akun MySQL khusus aplikasi)

### 2. Langkah Deployment ke Server Production (Apache + PHP 8.1+ + MySQL)
1. **Deploy kode dari GitHub** (`main`) ke server hosting.
2. **Arahkan DocumentRoot** virtual host/domain ke folder **`public/`** (sehingga `config/`, `app/`, dan `storage/` berada di luar webroot publik).
3. **Impor database secara berurutan**:
   - `database.sql`
   - `database_migration_public_seller.sql`
   - `database_migration_tahap5_security.sql`
4. **Atur izin tulis folder** `storage/proofs/` agar PHP dapat menyimpan unggahan foto bukti terima secara aman (tetap tertutup dari akses langsung melalui `storage/.htaccess`).
5. **Aktifkan HTTPS** agar cookie session otomatis menggunakan flag `Secure`, `HttpOnly`, dan `SameSite=Lax`.
6. **CORS & Same-Origin**: Frontend (`public/js/app.js`) dan JSON API (`ApiController.php`) berjalan dalam satu origin yang sama (`credentials: 'same-origin'`), sehingga tidak membuka wildcard CORS lintas domain.
7. **Smoke Test** setelah deploy: buka `/`, `/lacak`, `/cek-ongkir`, `/drop-point`, `/login`, `/admin`, `/kurir`, `/seller`, dan cek akses terproteksi `/files/proofs/{filename}`.

### 3. Rencana Rollback
- **Backup sebelum rilis**: ekspor snapshot database MySQL (`mysqldump`) sebelum menjalankan skrip migrasi.
- **Rollback kode**: tandai setiap rilis dengan Git tag; bila terjadi kendala di production, kembalikan ke tag/commit stabil sebelumnya (`git checkout <tag-stabil>` / redeploy arsip rilis sebelumnya) dan jalankan kembali `composer dump-autoload --optimize --no-dev`.
- **Rollback database**: pulihkan snapshot SQL terakhir bila migrasi gagal atau merusak konsistensi data.

---

## Ringkasan Pengujian End-to-End

| Kategori | Skenario Uji | Hasil |
| :--- | :--- | :---: |
| **Fungsional — Publik** | Beranda, Cek Resi (`GET /api/track`), Cek Ongkir (`GET /api/public/rates/check`), Cari Drop Point | Lulus |
| **Fungsional — Admin** | Login, Dashboard Chart.js, Buat Paket (resi acak `OE-...` + hitung ongkir otomatis), Edit sebelum `Sedang Diantar`, Tugaskan Kurir, Arsip *soft delete* (`deleted_at`), Log Aktivitas | Lulus |
| **Fungsional — Kurir** | Lihat khusus paket milik sendiri, update status berurutan (*state machine*), wajib alasan saat `Gagal Kirim`, wajib nama penerima & foto bukti saat `Terkirim`, Riwayat Antar | Lulus |
| **Fungsional — Seller** | Dashboard COD & non-COD, Buku Alamat (*Address Book*), Buat Pengiriman otomatis, Cetak Label Resi | Lulus |
| **Keamanan & Privasi** | RBAC + Ownership (`401`/`403`), Bearer Token revocable (`SHA-256`), CSRF `hash_equals()`, PDO Prepared Statements, Rate Limiting (`429`), Validasi Upload MIME + magic bytes, Storage di luar webroot (`/files/proofs/`), Masking nama penerima publik | Lulus |
| **Performa & Responsivitas** | Pagination server-side, debounced live search, skeleton shimmer loader, indeks SQL (`no_resi`, `status_terakhir`, `deleted_at`, `kurir_id`), responsif desktop & mobile + Dark/Light Mode | Lulus |

---

## Video Penjelasan Sistem (YouTube — Publik)

- **File video lokal (hasil build)**: `Video_Penjelasan_Orders_Express.mp4` *(diabaikan di `.gitignore`, diunggah ke YouTube sebagai video **Publik**)*
- **Link YouTube**: `*(Tempelkan link YouTube Publik Anda di sini setelah selesai upload)*`
- **Tim Kelompok ORDER — PjBL Pemrograman Web**:
  - Farrel Maulana Anshari
  - Dikha Krisnanda Hafizd
  - Fa'al Ithaf Nida Nibras

