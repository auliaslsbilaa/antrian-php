# Sistem Manajemen Antrean Pelayanan Pajak

![PHP](https://img.shields.io/badge/PHP-native-555b91) ![Database](https://img.shields.io/badge/MySQL-PDO-12647a) ![Web server](https://img.shields.io/badge/Apache-HTTP_Server-942749)

Aplikasi ini mengatur antrean pelayanan PBB, BPHTB, dan PAD. Pengunjung dapat memilih layanan daring atau datang ke loket, memantau giliran, serta bertukar dokumen dengan petugas.

[Mulai cepat](#mulai-cepat) · [Instalasi](#instalasi) · [Akun demo](#akun-demo) · [Pengujian](#pengujian) · [Pemecahan masalah](#pemecahan-masalah)

## Pengguna dan layanan

| Pengguna | Akses |
|---|---|
| Perorangan | Registrasi, profil, pemilihan layanan, nomor antrean, unggah dokumen, percakapan daring, notifikasi dan riwayat |
| Pegawai perusahaan | Alur pengunjung dengan tambahan identitas perusahaan, jabatan dan tanggal berdiri |
| Petugas CS | Status ketersediaan, pemanggilan loket, sesi daring, pesan, dokumen dan penyelesaian layanan |
| Administrator | Kategori, jenis layanan, durasi sesi, petugas, pemantauan antrean dan laporan |
| Layar antrean | Tampilan panggilan dan pilihan suara untuk ruang tunggu |

### Alur pelayanan

1. Pengunjung masuk, membaca persyaratan, lalu memilih layanan dan metode.
2. Saat **Ambil Nomor** ditekan, server memeriksa profil terbaru. Perorangan memerlukan 10 kelompok data dan pegawai 13. Email wajib bagi keduanya, sedangkan pegawai juga wajib mengisi jabatan.
3. Jika ada data yang perlu diperbaiki, pilih **Lengkapi Profil**. Setelah menyimpan, pengunjung kembali ke layanan yang masih aktif dan menekan **Ambil Nomor** lagi.
4. Satu akun hanya dapat memiliki satu antrean aktif. Setelah nomor terbit, unggah dokumen persyaratan di halaman detail. Mesin antrean menunggu dokumen pengunjung sebelum memasangkan tiket dengan petugas.
5. Pengunjung mengikuti panggilan loket atau sesi daring. Layanan yang selesai tersedia di riwayat.

<details>
<summary>Pratinjau aplikasi dengan data sintetis</summary>

![Pemeriksaan profil saat mengambil nomor](docs/images/ambil-nomor.png)

![Profil pegawai pada layar kecil](docs/images/profil-pegawai.png)

</details>

## Persyaratan

| Komponen | Lingkungan yang diuji dan kegunaannya |
|---|---|
| Sistem | Windows, Apache 2.4.62, Git 2.49.0 |
| Backend | PHP 8.4.27 dengan PDO MySQL, session, JSON, mbstring, ctype dan Fileinfo untuk pemeriksaan tipe berkas |
| Database | MySQL 8.4.3, InnoDB dan utf8mb4 |
| Antarmuka | HTML, CSS dan JavaScript langsung dari proyek. Tidak ada proses build frontend |
| Wilayah | Cache lokal Emsifa V2. Pembaruan memerlukan PHP CLI, cURL, sertifikat CA, ekstensi ZIP dan internet |

Versi di atas adalah versi pengujian. Kode menggunakan fitur PHP 8.1 seperti properti `readonly`. Instalasi aplikasi tidak memerlukan Composer atau npm. Sebagian pengujian JavaScript dijalankan dengan Node.js.

> [!IMPORTANT]
> Skema memakai kolasi `utf8mb4_0900_ai_ci`. XAMPP dapat menyertakan MariaDB. Periksa dukungan kolasi sebelum mengimpor. Panduan ini diuji dengan MySQL 8.4 pada Apache lokal di Windows.

## Mulai cepat

Untuk instalasi demo baru dengan Apache dan MySQL yang sudah aktif, jalankan di **PowerShell** dari direktori web. Gunakan akun MySQL yang berwenang untuk membuat database dan tabel.

```powershell
git clone https://github.com/auliaslsbilaa/antrian-php.git
Set-Location antrian-php
Copy-Item config.example.php config.php
mysql -u root -p
```

Di **klien MySQL**, jalankan perintah berikut hanya pada instalasi baru.

```sql
CREATE DATABASE antrian_demo CHARACTER SET utf8mb4;
USE antrian_demo;
SOURCE database/pelayanan_pajak.sql
SOURCE database/seed_layanan.sql
EXIT
```

Isi koneksi di `config.php` sesuai [konfigurasi](#konfigurasi). Pastikan akun aplikasi memiliki akses ke database tersebut. Kembali ke PowerShell sebelum membuat akun pengunjung pertama.

```powershell
php scripts/sync_wilayah.php --verify
php scripts/demo_staff.php
```

Buka [halaman masuk](http://localhost/antrian-php/login.php). Jika Apache menggunakan port 8080, gunakan [alamat dengan port 8080](http://localhost:8080/antrian-php/login.php).

## Instalasi

### 1. Siapkan Windows dan Apache

Pasang Git dan XAMPP atau lingkungan PHP setara. Aktifkan Apache dan server database yang akan digunakan. Hindari menjalankan dua server pada port yang sama. Buka PowerShell dan periksa program yang terpilih.

```powershell
git --version
php -v
php --ini
php -m
mysql --version
```

Jika perintah belum dikenali, tambahkan direktori executable ke PATH terminal. Pada XAMPP dengan lokasi standar, jalankan `$env:Path = "C:\xampp\php;C:\xampp\mysql\bin;$env:Path"`. Pastikan PHP Apache dan PHP CLI memuat ekstensi yang diperlukan. Mulai ulang Apache setelah mengubah php.ini.

### 2. Ambil kode

Pilih satu metode. Lewati langkah ini bila sudah menjalankan bagian mulai cepat.

**Git melalui PowerShell**

```powershell
Set-Location C:\xampp\htdocs
git clone https://github.com/auliaslsbilaa/antrian-php.git
Set-Location antrian-php
Copy-Item config.example.php config.php
```

**Arsip GitHub**

Buka [repository](https://github.com/auliaslsbilaa/antrian-php), pilih **Code → Download ZIP**, lalu ekstrak. Ubah nama folder hasil ekstraksi menjadi `antrian-php`. Pastikan `index.php` langsung berada di `C:\xampp\htdocs\antrian-php`. Buka terminal di folder itu dan salin `config.example.php` menjadi `config.php`.

Pada Laragon, gunakan direktori web yang dikonfigurasi, misalnya `C:\laragon\www`. Semua perintah selanjutnya dijalankan dari folder yang memuat `index.php`.

### Konfigurasi

Edit salinan lokal [config.example.php](config.example.php) yang bernama `config.php`. Aplikasi membaca konstanta PHP secara langsung.

| Pengaturan | Nilai atau tindakan |
|---|---|
| `DB_HOST` | `localhost` untuk demo lokal. DSN memakai port bawaan PDO MySQL. Untuk port lain tambahkan parameter `port` pada DSN di salinan lokal |
| `DB_NAME` | Gunakan `antrian_demo` untuk mengikuti panduan demo |
| `DB_USER`, `DB_PASS` | Masukkan akun lokal dan kata sandinya. Nama contoh di template tidak membuat akun MySQL |
| Waktu | PHP menggunakan `Asia/Jakarta` dan `DB_TIMEZONE` bernilai `+07:00` |
| Jam layanan | `JAM_BUKA` 08.00 dan `JAM_TUTUP` 16.00. Pembatasan berlaku jika `ENFORCE_JAM_OPERASIONAL` aktif |
| Dokumen | `DOC_STORAGE_DIR` mengarah ke `storage/documents`. `DOC_MAX_MB` membatasi setiap berkas hingga 10 MB. `DOC_ALLOWED_EXT` memuat PDF, JPG, JPEG, PNG, DOC, DOCX, XLS dan XLSX |

Gunakan akun aplikasi dengan akses SELECT, INSERT, UPDATE dan DELETE hanya pada database aplikasi. Gunakan akun pengelola terpisah untuk impor skema. Simpan kredensial di mesin lokal. Jangan commit `config.php`.

### Database baru

Periksa server dan kolasi dengan `SELECT VERSION();` dan `SHOW COLLATION LIKE 'utf8mb4_0900_ai_ci';`. Bila kolasi tidak tersedia, gunakan server MySQL yang mendukungnya sebelum melanjutkan.

- **phpMyAdmin** — Buat database kosong `antrian_demo` dengan utf8mb4. Pilih database tersebut, buka **Import**, pilih [pelayanan_pajak.sql](database/pelayanan_pajak.sql), lalu jalankan. Ulangi **Import** dengan [seed_layanan.sql](database/seed_layanan.sql).
- **MySQL CLI** — Ikuti blok SQL di [Mulai cepat](#mulai-cepat). Gunakan `SOURCE` dari prompt MySQL yang dibuka di direktori proyek. Masukkan kata sandi saat diminta.

Skema sudah mencakup kolom perusahaan, profil, alamat dan kode Emsifa V2. Seed hanya mengisi katalog kosong. Jangan mengulang impor pada database berisi data.

```sql
SHOW TABLES;
SELECT COUNT(*) FROM service_categories;
SELECT COUNT(*) FROM service_types WHERE is_active = 1;
SELECT COUNT(*) FROM customers;
SELECT COUNT(*) FROM users;
```

Hasil awal sebelum demo adalah 10 tabel, 3 kategori, 36 layanan aktif dan tanpa akun. Tabel lainnya mencakup `auth_rate_limits`, `appointments`, `tickets`, `queue_counters`, `ticket_documents` dan `messages`.

<details>
<summary>Upgrade database lama</summary>

Cadangkan database di luar direktori web dan uji pada salinan. Bandingkan `SHOW CREATE TABLE customers;` dengan skema saat ini. Jalankan hanya langkah yang diperlukan dalam urutan berikut.

1. [Jenis akun dan perusahaan](database/migration_pegawai_npwp.sql) jika kolom perusahaan belum tersedia.
2. [Profil, wilayah dan tabel pembatasan autentikasi](database/migration_profile_wilayah_security.sql) jika komponen tersebut belum tersedia.
3. [Kode wilayah V2](database/migration_wilayah_emsifa_v2.sql) jika kolom ID wilayah masih terlalu pendek.

Ketiga migrasi ini hanya menangani bagian tersebut. Periksa tabel dan relasi lain pada database lama secara terpisah. Jangan menimpa katalog atau transaksi dengan skema instalasi baru.

</details>

### Penyimpanan dan wilayah

Pastikan Apache dapat menulis ke `storage/documents` dan cache pemulihan di `storage/cache/wilayah/v2`. Akun CLI yang melakukan sinkronisasi perlu akses tulis ke direktori V2. Batasi izin ke akun proses yang memerlukannya. Pastikan aturan [storage/.htaccess](storage/.htaccess) berlaku atau tolak akses HTTP ke direktori tersebut lewat konfigurasi Apache.

Daftar wilayah berasal dari [Emsifa V2](https://www.emsifa.com/api-wilayah-indonesia/). Periksa cache yang disertakan sebelum mengunduh ulang.

```powershell
php scripts/sync_wilayah.php --verify
```

Jika cache lengkap, pemilihan wilayah tidak memerlukan internet. Gunakan `php scripts/sync_wilayah.php --resume` untuk melengkapi cache yang hilang atau melanjutkan sinkronisasi. Gunakan `php scripts/sync_wilayah.php --refresh` untuk mengambil versi terbaru. Kedua proses dapat memerlukan internet. Jalankan verifikasi kembali setelah pembaruan.

## Akun demo

Jalankan hanya pada instalasi lokal yang terisolasi. Sebelum registrasi pertama, jalankan `php scripts/demo_staff.php`. Skrip CLI memeriksa host lokal, nama database `antrian_demo` dan ketiadaan akun. Kata sandi acak ditampilkan satu kali di terminal. Simpan secara pribadi dan jangan bagikan tangkapan layar terminal.

| Peran | Cara masuk |
|---|---|
| Administrator | Gunakan `demo.admin` dan kata sandi hasil skrip |
| Petugas | Gunakan `demo.cs` dan kata sandi hasil skrip. Atur status tersedia untuk menerima antrean |
| Perorangan | Pilih **Daftar → Perorangan** dan isi data sintetis dengan identitas numerik 15 atau 16 digit |
| Pegawai | Pilih **Pegawai Perusahaan** saat mendaftar. Gunakan identitas sintetis yang berbeda dan lengkapi informasi perusahaan di profil |

Untuk pengujian lokal, gunakan nama fiktif, alamat email berdomain `example.test` dan dokumen uji tanpa data pribadi. Jangan membuka instalasi demo ke jaringan publik.

## Menjalankan aplikasi

Gunakan alamat dasar `http://localhost/antrian-php/` atau `http://localhost:8080/antrian-php/` sesuai pengaturan **Listen** Apache. Tambahkan jalur berikut pada alamat dasar.

| Jalur | Fungsi |
|---|---|
| `index.php`, `login.php`, `register.php` | Pintu masuk pengunjung |
| `beranda.php`, `profil.php`, `ambil-antrian.php`, `riwayat.php` | Portal pengunjung |
| `staff-login.php` | Masuk ke dashboard CS atau administrator sesuai peran |
| `layar.php` | Layar panggilan antrean |

### Struktur proyek

| Direktori | Isi |
|---|---|
| `admin/`, `cs/` | Halaman operasional berdasarkan peran |
| `includes/` | Akses PDO, sesi, validasi, mesin antrean dan komponen tampilan |
| `api/` | Status antrean, percakapan, layar dan pilihan wilayah |
| `assets/` | Gambar, kontrol formulir, pembaruan status dan notifikasi |
| `database/`, `scripts/` | Skema, seed, migrasi, demo dan sinkronisasi |
| `storage/` | Dokumen privat, templat formulir dan cache wilayah |

## Pengujian

- [ ] Buka halaman masuk, daftarkan akun sintetis dan masuk ke beranda.
- [ ] Pastikan tiga kategori tersedia dan daftar wilayah dapat dipilih hingga tingkat desa.
- [ ] Periksa penolakan profil belum lengkap, kemudian lengkapi profil dan ambil nomor.
- [ ] Unggah PDF uji pada detail antrean. Periksa akses petugas dan tampilan layar.
- [ ] Pastikan URL langsung ke `storage/cache/wilayah/v2/metadata.json` ditolak Apache.

## Pemecahan masalah

| Masalah | Kemungkinan penyebab | Tindakan |
|---|---|---|
| Apache gagal aktif | Port 80 atau 8080 dipakai | Periksa log Apache dan proses pemilik port. Sesuaikan Listen serta URL |
| 404 | Folder berlapis atau DocumentRoot berbeda | Periksa lokasi index.php dan nama folder |
| config.php tidak ditemukan | Template belum disalin | Salin template di direktori utama |
| Koneksi database gagal | Server berhenti, port atau akun salah | Aktifkan server lalu uji akun yang sama di klien MySQL |
| Unknown database | Nama belum sesuai | Cocokkan DB_NAME dengan database yang dibuat |
| Table does not exist | Impor belum selesai | Periksa hasil SHOW TABLES dan kesalahan impor pertama |
| Unknown column | Skema lama | Bandingkan kolom dan ikuti panduan upgrade |
| Daftar layanan kosong | Katalog belum terisi | Periksa jumlah kategori dan layanan aktif. Impor seed hanya pada katalog kosong |
| Ekstensi PHP tidak tersedia | CLI dan Apache memakai konfigurasi berbeda | Periksa php --ini dan php -m, aktifkan ekstensi yang diperlukan lalu mulai ulang Apache |
| Storage tidak dapat ditulis | Izin direktori tidak sesuai | Beri akses tulis terbatas kepada akun Apache atau CLI sesuai tugas |
| Unggahan gagal | Jenis, ukuran atau batas PHP | Periksa DOC_ALLOWED_EXT, DOC_MAX_MB, upload_max_filesize dan post_max_size untuk total permintaan |
| Wilayah kosong | Cache hilang atau rusak | Jalankan --verify lalu --resume. Periksa akses baca Apache |
| cURL gagal memverifikasi TLS | Lokasi CA tidak valid | Arahkan curl.cainfo ke berkas CA tepercaya yang dapat dibaca. Pertahankan verifikasi TLS |
| Notifikasi tidak muncul | Izin ditolak atau konteks tidak aman | Buka lewat localhost atau HTTPS, periksa izin browser dan pengaturan notifikasi profil |
| Jam layanan berbeda | Zona waktu tidak selaras | Periksa Asia/Jakarta, DB_TIMEZONE, jam server dan pembatasan operasional |
