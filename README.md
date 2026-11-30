# Orders Express — Sistem Logistik & Pelacakan Pengiriman Barang Lokal

Aplikasi web full-stack bergaya **Modern Dark Bento Logistics Dashboard** berbasis **PHP OOP (MVC + Composer PSR-4)**, **MySQL**, **HTML5 Semantik**, **CSS3 Responsif**, dan **Vanilla JavaScript (async/await + fetch)** untuk tugas PjBL Pemrograman Web.

> **Catatan Pembelajaran**: *Orders Express* adalah aplikasi fiktif yang dibuat khusus untuk keperluan pembelajaran. Seluruh data pengiriman, tarif, zona, dan akun petugas bersifat fiktif.

---

## Fitur Utama

1. **Antarmuka Modern Dark Bento + Light/Dark Switch**:
   - Tema default Dark Matte (`#0D0E10` & `#1A1B1E`), aksen **Oranye** (`#FF7A1A`), kartu sorotan putih kontras (`#FFFFFF`), serta tombol switch **Light / Dark Mode** di bagian bawah sidebar kiri yang tersimpan di `localStorage`.
   - Sidebar kiri dapat di-collapse di desktop dan menjadi slide-out drawer pada layar mobile.
   - Dilengkapi animasi masuk bertahap (*staggered entrance*), *animated KPI counter*, *skeleton shimmer loader*, serta dukungan penuh `@media (prefers-reduced-motion: reduce)`.
2. **Cek Resi Publik (Tanpa Login)**:
   - Pencarian nomor resi via JSON API (`GET /api/track`) dengan *rate limiting* berbasis session.
   - Menampilkan progress pengiriman, estimasi tiba, dan timeline kronologis.
   - **Privasi Terjaga**: Nama penerima disamarkan (`B*** S******`), serta alamat lengkap, nomor HP, dan foto bukti tidak ditampilkan ke publik.
3. **Portal Admin Gudang**:
   - **Overview Bento Dashboard**: KPI kontras tinggi, grafik **Chart.js** (*Distribusi Status* donut, *Pengiriman Mingguan* bar neon-lime, dan *Performa Kurir*), serta kartu sorotan paket aktif.
   - **Buat Paket**: Nomor resi acak unik (`OE-YYYYMMDD-XXXX`), kalkulasi ongkir & estimasi tiba otomatis dari `zones` & `rates`, status awal `"Diterima Gudang"`, serta pencatatan di `tracking_logs` & `activity_logs`.
   - **Kelola Pengiriman Aktif**: Pill filter tabs, live search, filter tanggal, pagination via `fetch()`, koreksi data penerima (dibatasi server sebelum `"Sedang Diantar"`), penugasan kurir, dan **Arsip / Soft Delete** dengan modal konfirmasi.
   - **Kurir, Tarif & Zona, Arsip, dan Log Aktivitas**: Pengelolaan lengkap lintas halaman.
4. **Portal Kurir**:
   - **Tugas Saya**: Daftar paket aktif yang ditugaskan khusus kepada kurir yang sedang login (RBAC ketat).
   - **State Machine Ketat**: Pembaruan status bertahap (`Diterima Gudang` → `Dikemas` → `Dalam Perjalanan` → `Sedang Diantar` → `Terkirim` / `Gagal Kirim`), append-only `tracking_logs`, alasan wajib untuk `Gagal Kirim`, serta unggahan foto bukti terima (`JPG`/`PNG`, maks. `2 MB`, nama file acak) untuk `Terkirim`.
   - **Riwayat Antar**: Daftar paket selesai yang ditangani kurir.

---

## Cara Menjalankan di Laragon (Apache + PHP + MySQL)

1. Jalankan **Composer** di folder proyek untuk memastikan autoloader PSR-4 siap:
   ```bash
   composer dump-autoload
   ```
2. Nyalakan **Apache** dan **MySQL** di Laragon.
3. Impor file `database.sql` lewat **HeidiSQL** (*File → Run SQL file...*) atau **phpMyAdmin** (*Import*). File ini otomatis membuat database `orders_express`, 7 tabel relasional, serta 6 data paket demo.
4. Periksa `config/database.php` (default: host `127.0.0.1`, database `orders_express`, user `root`, password kosong).
5. Jalankan lewat Laragon (`http://localhost/orders-express/` atau VirtualHost ke folder `public/`) atau jalankan langsung dengan server bawaan PHP:
   ```bash
   php -S localhost:8000 -t public
   ```
   Lalu buka `http://localhost:8000`.

---

## Akun Uji Coba Fiktif

| Peran | Email | Kata Sandi |
| :--- | :--- | :--- |
| **Admin Gudang** | `admin@ordersexpress.test` | `Admin123!` |
| **Kurir 1 (Dimas Saputra)** | `kurir1@ordersexpress.test` | `Kurir123!` |
| **Kurir 2 (Nadia Kusuma)** | `kurir2@ordersexpress.test` | `Kurir123!` |

### Contoh Nomor Resi Uji Coba
- `OE-20261130-A7F9` (`Sedang Diantar`)
- `OE-20261130-B4K2` (`Diterima Gudang`)
- `OE-20261129-C3D8` (`Dikemas`)
- `OE-20261128-D6P5` (`Dalam Perjalanan`)
- `OE-20261127-F9K4` (`Gagal Kirim`)
- `OE-20261126-H2M6` (`Terkirim` — memiliki bukti terima)
