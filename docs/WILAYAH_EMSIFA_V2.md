# Profil dan wilayah Emsifa V2

Audit lokal 17 Desember 2026 pada Apache 2.4.62, PHP 8.4.27 dan MySQL 8.4.3. Folder aktif `C:\laragon\www\antrian-php` dikonfirmasi dari konfigurasi Apache dan SHA-256 aset yang disajikan lewat port 8080. ZIP asli tetap utuh.

## Diagnosis

- Sebelum perbaikan, `api/wilayah.php?level=regencies&parent=12` menjawab HTTP 503. Cache V1 memuat 34 provinsi dan hanya tiga berkas kabupaten/kota untuk 32, 35 dan 75. Saat berkas lokal tidak ada, PHP mencoba menghubungi Emsifa.
- `curl.cainfo` mengarah ke berkas yang tidak ada di drive D. PHP menghasilkan cURL 77 pada **kedua versi**. Setelah memakai CA Laragon di drive C, keduanya memberi HTTP 200. Batas waktu lama 2/5 detik terkonfirmasi, namun tidak terbukti menyebabkan kegagalan ini. Kode lama mengabaikan rincian kegagalan cURL.
- Kode lama mengharapkan array langsung dan kode angka 2/4/7/10 digit. V2 menggunakan `data`, `meta.level`, `meta.updated_at` dan ID bertitik. ID desa perlu 13 karakter. Kolom lama membatasi penyimpanan hingga 10 karakter.
- Ekstensi JSON, mbstring, cURL, OpenSSL dan PDO MySQL tersedia. Folder cache dapat ditulis. Integrasi kini memilih CA Laragon relatif terhadap lokasi php.ini hanya saat konfigurasi CA tidak menunjuk berkas yang dapat dibaca. Verifikasi TLS tetap aktif. Konfigurasi global PHP tidak diubah.

## Sumber dan cache

Referensi [dokumentasi Emsifa](https://www.emsifa.com/api-wilayah-indonesia/), [repositori](https://github.com/emsifa/api-wilayah-indonesia), [statistik](https://www.emsifa.com/api-wilayah-indonesia/v2/stats.json) dan [arsip resmi yang diuji](https://codeload.github.com/emsifa/api-wilayah-indonesia/zip/0b89ba06f732276fa9291dc0f3b2d1dfef8212bc). Versi 2026-12-13.

| Tingkat | Resmi | Lokal | Gagal |
|---|---:|---:|---:|
| Provinsi | 38 | 38 | 0 |
| Kabupaten/kota | 514 | 514 | 0 |
| Kecamatan | 7.285 | 7.285 | 0 |
| Desa/kelurahan | 83.762 | 83.762 | 0 |

Sinkronisasi mengambil satu ZIP cabang gh-pages yang dipatok ke commit. ZIP sumber sekitar 191 MB pada versi ini. PHP membaca hanya statistik dan daftar yang relevan tanpa mengekstrak isi ZIP ke web. Statistik, versi, format, nama, duplikasi, setiap induk dan semua turunannya diperiksa. Jumlah 7.838 daftar dan 91.599 pasangan ID/nama juga dicocokkan satu per satu dalam uji sumber.

`storage/cache/wilayah/v2/` menyimpan indeks provinsi, satu blok per provinsi dengan kunci ID induk, dan `metadata.json`. Total 40 berkas JSON sekitar 3,96 MB. Metadata mencatat versi, commit, waktu UTC, status lengkap, jumlah dan SHA-256. Berkas baru ditulis lewat berkas sementara dan rename. Metadata aktif diganti paling akhir setelah verifikasi penuh. Blok versi terdahulu dapat tetap ada bila data berubah. Cache V1 tetap terpisah.

Backend mengutamakan blok lokal yang lolos checksum, tanpa masa kedaluwarsa. Browser menerima satu daftar `[{id,name}]` melalui API internal. Jika cache hilang atau rusak, penyedia cadangan mencoba daftar lokal hasil pemulihan lalu satu endpoint V2. Maksimal tiga percobaan untuk gangguan sementara dengan jeda meningkat. Batas koneksi/total 3/7 detik per percobaan daftar, 10/600 detik untuk ZIP. Kegagalan dicatat di log PHP. Klien mendapat HTTP 400, 404, 405 atau 503 tanpa rincian internal.

## Pemasangan dan pemeliharaan

Proyek aktif sudah dimigrasikan. Untuk salinan dari ZIP, sesuaikan konfigurasi database di `config.php` atau tetapkan variabel lingkungan DB_HOST, DB_NAME, DB_USER dan DB_PASS. ZIP tidak memuat kredensial lokal maupun data pengguna. Instalasi kosong menggunakan `database/pelayanan_pajak.sql` yang hanya memuat struktur. Sediakan data referensi layanan dan akun staf secara terpisah.

Untuk database lama, cadangkan dahulu dengan mysqldump di luar document root. Pilih database aplikasi di klien MySQL. Jika kolom profil belum ada, jalankan prasyarat di `migration_profile_wilayah_security.sql` terlebih dahulu.

```sql
SOURCE database/migration_wilayah_emsifa_v2.sql
```

Migrasi hanya memperlebar empat VARCHAR yang lebih pendek dari 20. Profil lama dibuka lewat input manual dengan nama tersimpan. Selama nama tidak berubah, kode asli diambil dari database dan dipertahankan. Mengedit nama manual mengosongkan kode yang sudah tidak sesuai. Tombol **Muat ulang daftar wilayah** membuka pilihan V2. Kode lama tidak dikonversi otomatis.

Jalankan perintah berikut dari folder proyek. Gunakan PHP 8.1+ dengan mbstring, JSON, cURL dan zip. Di Laragon Windows, CLI mencoba memuat php_zip.dll khusus proses sinkronisasi bila tersedia. Berikan izin baca cache untuk Apache dan tulis untuk sinkronisasi serta pemulihan. Pastikan storage tidak dapat diakses publik.

```sh
php scripts/sync_wilayah.php --verify
php scripts/sync_wilayah.php --resume
php scripts/sync_wilayah.php --refresh
```

- `--verify` memeriksa salinan lokal terhadap statistik snapshot tersimpan, tanpa internet.
- `--resume` atau tanpa opsi memeriksa cache aktif, melanjutkan blok yang tersimpan di staging, atau mengunduh ulang bila perlu. Unduhan ZIP yang terputus dimulai ulang dari awal. Proses normalisasi dapat dilanjutkan per provinsi.
- `--refresh` mengambil versi terbaru. Jalankan ketika ingin memperbarui data. Tidak ada pembaruan massal di halaman profil. Jika isi ZIP sumber bermasalah, ulangi dengan `--refresh`. Jangan hapus cache aktif.
- Lock mencegah dua sinkronisasi serentak. Kode keluar 0 berarti lulus, 1 berarti gagal dan 2 berarti opsi atau kebutuhan CLI tidak terpenuhi.

## Pengujian

```sh
php tests/wilayah-test.php
node tests/wilayah-api-test.js
php -d extension=zip tests/wilayah-source-test.php emsifa.zip
```

Uji sumber memakai ZIP commit di atas. Hilangkan `-d extension=zip` bila sudah aktif. Untuk uji simpan/baca, gunakan salinan aplikasi dengan DB_NAME berawalan `antrian_qa_`, lalu jalankan `php tests/wilayah-test.php --db`. Pengujian memakai transaksi dan rollback. Jangan jalankan skrip lama engine-test atau setup.sh terhadap database pengguna karena mengosongkan data.

| Pengujian | Status | Bukti / cakupan |
|---|---|---|
| Sintaks dan log | PASS | PHP dan JavaScript, tanpa warning atau fatal pada pengujian akhir |
| Emsifa online | PASS | stats, provinces, regencies/12, districts/12.71 dan villages/12.71.01 identik dengan lokal |
| Verifikasi penuh, refresh, resume, lock | PASS | Dua blok rusak/hilang terdeteksi dan diperbaiki. Arsip gagal tidak mengubah snapshot aktif |
| Apache utama dan QA offline | PASS | Masing-masing 7.838 daftar dan enam permintaan negatif. cURL dinonaktifkan pada Apache QA, MySQL tetap aktif |
| Parser, hierarki, manual, simpan/baca DB | PASS | 22 pemeriksaan PHP pada salinan QA |
| Timeout, sumber mati, cache rusak | PASS | Simulasi fungsi pengambil data, HTTP 503 pada cache QA rusak tanpa cURL, HTTP 200 setelah dipulihkan |
| Migrasi MySQL | PASS | Dua kali eksekusi, empat VARCHAR(20), isi seluruh baris pelanggan identik |
| Perorangan dan pegawai | PASS | Edge headless desktop 1440×1000 dan viewport mobile 390×844. Medan Kota → Pasar Baru, simpan, muat ulang, login ulang, ubah ke Bali, manual dan pilih kembali |
| Profil lama | PASS | ID desa 3273010001 dan nama GEMPOL SARI tetap setelah edit kontak. Pemilihan ulang berhasil |
| Interaksi dan regresi | PASS | Custom select, pergantian cepat, reset turunan, retry, kontak, email, gender, data perusahaan, ganti password, suara notifikasi, beranda, ambil tiket, detail dan riwayat. Tidak ada error konsol/jaringan pada pengulangan akhir |
| Mesin antrean, live, chat, notify | PASS | 89, 34, 12 pemeriksaan serta suite notifikasi lulus |
| Perangkat fisik dan izin push sistem operasi | NOT TESTED | Pengujian mobile menggunakan emulasi. Izin browser pengguna tidak diubah |

Pengujian penulisan menggunakan database QA terpisah. Database aktif tidak memiliki kategori, layanan maupun akun staf saat audit. Data layanan hanya disiapkan di QA. Riwayat diuji dengan status tiket selesai yang disimulasikan di QA karena tiket aktif memang dikecualikan. Suite mesin antrean dijalankan pada skema baru tanpa bagian reset dan dengan folder temp yang bisa ditulis. Kondisi offline disimulasikan tanpa memutus jaringan laptop.

[Bukti perintah](wilayah-hasil-uji.txt) · [Desktop perorangan](wilayah-perorangan.png) · [Mobile pegawai](wilayah-pegawai.png)

## Berkas

Diubah pada proyek aktif — `profil.php`, `includes/profile-fields.php`, `includes/wilayah.php`, `api/wilayah.php`, `assets/wilayah.js`, `database/pelayanan_pajak.sql`, `database/migration_profile_wilayah_security.sql`.

Ditambahkan — `includes/wilayah-v2.php`, `database/migration_wilayah_emsifa_v2.sql`, `scripts/sync_wilayah.php`, `tests/wilayah-test.php`, `tests/wilayah-api-test.js`, `tests/wilayah-source-test.php`, `storage/cache/wilayah/v2/`, dokumen ini dan tiga berkas bukti di docs. Layout dan CSS tetap.

## Rollback

1. Hentikan sementara penyimpanan profil. Cadangkan versi terkini, database dan cache V2 di luar web root.
2. Untuk masalah dataset, pulihkan folder V2 terverifikasi dari ZIP hasil perbaikan, lalu jalankan `--verify`.
3. Untuk rollback kode, ekstrak backup sebelum perubahan ke folder terpisah. Pulihkan hanya berkas yang diubah setelah mengecek perbedaan lokal. Pertahankan kolom VARCHAR(20) dan data pengguna. Versi V1 tidak memahami kode V2, jadi jangan izinkan penyimpanan profil berkode V2 lewat versi lama.
4. Jika pemulihan DB diperlukan, impor backup ke database terpisah dan rekonsiliasi perubahan baru sebelum beralih. Hindari menimpa data terbaru atau memperpendek kolom secara langsung.
