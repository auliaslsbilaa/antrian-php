# Validasi profil sebelum penerbitan antrean

17 Desember 2026 · PHP 8.4.27 · Apache 2.4.62 · MySQL 8.4.3

## Perubahan

Sebelumnya, pemeriksaan pada halaman layanan hanya mencakup nama, identitas, telepon dan nama perusahaan pegawai. Pengingat profil memakai aturan lain. Email dan jabatan kosong dapat disimpan sebagai NULL. Fungsi penerbitan hanya mengunci ID pelanggan tanpa memeriksa kelengkapan data.

Sekarang `validateCustomerProfile()` menghasilkan status lengkap, daftar kosong, daftar tidak valid, kesalahan per kolom, hitungan, persentase dan data untuk penyimpanan. Identitas serta jenis akun selalu diambil dari database. Persentase dibulatkan ke bilangan bulat terdekat dari 100 × jumlah kelompok valid / jumlah kelompok wajib. Satu tingkat wilayah dihitung sekali.

- Perorangan wajib melengkapi nama, NIK/NPWP, jenis kelamin, kontak, email, provinsi, kabupaten/kota, kecamatan, kelurahan/desa dan detail alamat. Total 10.
- Pegawai wajib melengkapi 10 kelompok tersebut sesuai konteks PIC dan NPWP perusahaan, ditambah nama perusahaan, tanggal berdiri dan jabatan/bagian. Total 13.
- Email diperiksa setelah spasi luar dibuang, maksimal 150 karakter. Jabatan maksimal 100 karakter dan harus mengandung huruf. Singkatan seperti IT dan HRD diterima. Pemeriksaan format tidak membuktikan kepemilikan email atau keaslian identitas.
- Tanggal berdiri harus valid antara 1 Januari 1900 dan hari ini. Kontak dinormalisasi menjadi 8–15 digit dengan awalan plus bila ada. Identitas memakai aturan aplikasi 15–16 digit dan tetap hanya baca. Kesalahan identitas perlu dikoreksi petugas.
- Alamat otomatis memakai nama dan hierarki lokal Emsifa. Alamat manual memerlukan empat nama valid serta detail. Kode V1 tetap dipertahankan bila nama dan hierarki dapat dicocokkan dengan cache lama. Jika tidak dapat dicocokkan, pengguna dapat mengonfirmasi nama lewat formulir manual atau memilih ulang wilayah V2.
- Pendaftaran dasar, login, ganti password dan pengaturan notifikasi tetap terpisah dari penyelesaian profil. Tidak ada migrasi, kolom status, pengisian data lama atau perubahan durasi layanan.

## Alur layanan

Halaman tetap menampilkan layanan, dokumen dan pilihan metode. Semua permintaan penerbitan masuk ke `ambilNomor()`. Setelah pemeriksaan metode, jam dan layanan aktif, data profil terbaru dibaca dengan `SELECT ... FOR UPDATE`. Validasi memakai cache lokal tanpa permintaan eksternal. Kegagalan membatalkan transaksi sebelum penghitung, tiket atau alokasi CS berubah. Antrean lama tetap dapat dilihat.

Penolakan memakai pengalihan HTTP 303 dan penanda sesi sekali pakai. Halaman membaca ulang profil untuk menampilkan data kosong dan salah secara terpisah. Peringatan HTML tetap tersedia tanpa JavaScript. Dengan JavaScript, dialog dapat ditutup memakai Escape atau Kembali. Fokus kembali ke Ambil Nomor.

Tautan Lengkapi Profil membawa ID layanan dan metode. Setelah penyimpanan, server membaca ulang profil, memeriksa layanan aktif dan mengarahkan ke halaman internal dengan metode yang dipilih. Pengguna tetap perlu menekan Ambil Nomor. Profil yang dibuka dari menu tidak membawa konteks layanan.

## Berkas

| Kelompok | Berkas |
|---|---|
| Validasi baru | `includes/customer-profile.php` |
| Penyimpanan dan penerbitan | `includes/db.php`, `includes/wilayah.php`, `includes/wilayah-v2.php` |
| Antarmuka | `profil.php`, `ambil-antrian.php`, `beranda.php`, `includes/profile-fields.php`, `includes/auth-layout.php`, `style.css` |
| Interaksi | `assets/form-validation.js`, `assets/wilayah.js` |
| Uji | `tests/profile-test.php` baru, `tests/engine-test.php` dan `tests/wilayah-test.php` diperbarui |
| Bukti baru | Dokumen ini, [keluaran pengujian](profil/hasil-uji.txt) dan lima screenshot di `docs/profil/` |

## Verifikasi

Katalog aktual berisi 36 layanan aktif PBB, BPHTB dan PAD. Hanya tabel referensi layanan dan kategori yang disalin ke skema QA. Uji dasar mencakup 36 × 2 jenis akun × 2 metode × 2 status = **288 kombinasi**. Status belum lengkap diuji dengan hanya email kosong. Uji tambahan pegawai mencakup hanya jabatan kosong dan gabungan jabatan serta email kosong, sebanyak 36 × 2 metode × 2 kasus = **144 kombinasi**. Seluruh **432 kombinasi lulus**. Penolakan harus berupa kesalahan validasi profil yang tepat agar dihitung lulus. Jam operasional dan kegagalan lain tidak dihitung sebagai keberhasilan.

Uji browser memakai Edge headless, desktop 1440 × 1000 dan emulasi mobile 390 × 844, pada Apache QA lokal dengan cURL dinonaktifkan. Uji transaksi memakai MySQL terisolasi. Dua sesi berbeda mengirim permintaan bersamaan dari akun QA yang sama. Dump database utama sebelum dan sesudah identik setelah mengecualikan waktu dump.

| No | Skenario | Expected | Actual | Status |
|---|---|---|---|---|
| 01 | Registrasi dasar | Berhasil | Kedua tipe terdaftar | PASS |
| 02 | Login belum lengkap | Berhasil | Beranda dan profil terbuka | PASS |
| 03 | Perorangan online belum lengkap | Tolak | Modal muncul | PASS |
| 04 | Perorangan offline belum lengkap | Tolak | Modal muncul | PASS |
| 05 | Hanya email kurang | 90% | 9/10, hanya Email | PASS |
| 06 | Email NULL | Tolak | Kesalahan Email | PASS |
| 07 | Email spasi | Tolak | Dianggap kosong | PASS |
| 08 | Email salah format | Tolak | Masuk daftar perbaikan | PASS |
| 09 | Nama kosong | Tolak | Nama ditandai | PASS |
| 10 | Gender kosong | Tolak | Jenis kelamin ditandai | PASS |
| 11 | Nomor tidak valid | Tolak | Huruf, terlalu pendek, semua nol ditolak | PASS |
| 12 | Wilayah kosong | Tolak | Setiap tingkat diuji | PASS |
| 13 | Detail kosong | Tolak | Kosong dan tanda baca ditolak | PASS |
| 14 | Perorangan lengkap | Terbit | 100%, dua metode | PASS |
| 15 | Pegawai tanpa jabatan | 92% | 12/13, Jabatan / Bagian | PASS |
| 16 | Pegawai tanpa email | 92% | 12/13, Email | PASS |
| 17 | Dua bidang kosong | 85% | 11/13, keduanya tampil | PASS |
| 18 | Jabatan spasi | Tolak | Dianggap kosong | PASS |
| 19 | Jabatan - | Tolak | Tidak valid | PASS |
| 20 | IT dan HRD | Terima | Keduanya diterima | PASS |
| 21 | Perusahaan kosong | Tolak | Nama perusahaan ditandai | PASS |
| 22 | Tanggal berdiri kosong | Tolak | Tanggal ditandai | PASS |
| 23 | Tanggal masa depan | Tolak | Ditolak sebelum terbit | PASS |
| 24 | NPWP tidak valid | Arahkan ke petugas | Pesan koreksi tampil di modal | PASS |
| 25 | Alamat pegawai kurang | Tolak | Tingkat bermasalah ditandai | PASS |
| 26 | Pegawai lengkap online | Terbit | Tiket online dibuat | PASS |
| 27 | Pegawai lengkap offline | Terbit | Tiket offline dibuat | PASS |
| 28 | Simpan perorangan tanpa email | Tolak | Pesan di bawah input, data lama tetap | PASS |
| 29 | Simpan pegawai tanpa jabatan | Tolak | Pesan jabatan dan fokus | PASS |
| 30 | Simpan pegawai tanpa email | Tolak | Pesan email, data lama tetap | PASS |
| 31 | Simpan lengkap | Berhasil | Data dibaca ulang, 100% | PASS |
| 32 | Refresh | Tetap lengkap | Data tersimpan setelah muat ulang | PASS |
| 33 | Login kembali | Sesuai DB | 100% pada profil lengkap | PASS |
| 34 | Lengkapi Profil | Buka form | Layanan dan metode dibawa | PASS |
| 35 | Simpan dari layanan | Kembali tanpa tiket | PBB online dan BPHTB offline dipertahankan | PASS |
| 36 | Profil dari navigasi | Tetap di profil | Tidak dialihkan ke layanan | PASS |
| 37 | Tiket aktif | Tetap bisa dilihat | Tautan detail tersedia setelah email dikosongkan di QA | PASS |
| 38 | Akun lama tanpa email | Login, tolak tiket | Login berhasil, modal 90% | PASS |
| 39 | Pegawai lama tanpa jabatan | Login, tolak tiket | Login berhasil, modal 85% dan 92% sesuai data | PASS |
| 40 | Alamat manual | Terbit | ID NULL, nama tersimpan, tiket terbit | PASS |
| 41 | Emsifa V2 | Terbit | Medan Kota, Pasar Baru tampil di detail | PASS |
| 42 | Tanpa JavaScript | Tolak | Peringatan dan tautan profil terlihat | PASS |
| 43 | Panggilan fungsi langsung | Tolak | IncompleteProfile, transaksi tertutup | PASS |
| 44 | Kirim ganda | Maksimal satu | Dua sesi paralel menghasilkan satu tiket | PASS |
| 45 | Penolakan | Tanpa efek samping | Tiket, counter dan status CS sama | PASS |
| 46 | DB berubah setelah halaman terbuka | Data terkini | Data baru yang tidak lengkap ditolak | PASS |
| 47 | Ganti password saat belum lengkap | Berhasil | Login memakai password baru | PASS |
| 48 | Notifikasi saat belum lengkap | Berhasil | Preferensi suara tetap setelah refresh | PASS |

Uji tambahan meliputi layanan dinonaktifkan sebelum profil disimpan, Escape, fokus, refresh tanpa modal berulang, unduh dan pratinjau PDF, kesalahan server tanpa kehilangan input, serta riwayat dengan tiket QA yang disimulasikan selesai. Seluruhnya lulus. Tidak ada kesalahan konsol atau jaringan pada putaran akhir. Pemeriksaan sintaks 55 PHP dan 15 JavaScript lulus. Mesin antrean 89 pemeriksaan, live 34, chat 12, notifikasi, 22 pemeriksaan wilayah serta 7.838 daftar wilayah dan 6 kasus HTTP negatif lulus.

Saat audit, fixture lama masih mengirim email NULL dan uji batas panjang mencoba memasukkan data yang ditolak skema. Fixture diperbarui dan nilai terlalu panjang diuji lewat fungsi penyimpanan. Tampilan bintang wajib dan fragmen URL saat kembali ke layanan diperbaiki. Uji fokus menunggu event penutupan dialog. Pemeriksaan akhir tidak menemukan warning, notice, fatal PHP atau kegagalan SQL di QA.

[Modal perorangan](profil/perorangan-modal.png) · [Modal pegawai](profil/pegawai-modal.png) · [Profil awal pegawai](profil/pegawai-awal.png) · [Form perorangan](profil/perorangan-profil.png) · [Form pegawai](profil/pegawai-form.png)

## Menjalankan ulang

Gunakan salinan proyek dengan database khusus bernama `antrian_qa_*` dan skema aplikasi. Salin katalog layanan aktif dan kategori saja. Uji matriks membuat akun dan tiket QA, lalu membatalkan tiket uji menggunakan fungsi aplikasi. Jalankan mesin antrean pada skema QA tersendiri dengan tabel transaksi kosong, katalog asli dan tiga akun CS uji sesuai fixture Budi, Sari dan Dewi. Skrip mesin menolak data transaksi yang sudah ada. Pastikan direktori sementara PHP dapat ditulis.

```sh
php tests/profile-test.php
php tests/wilayah-test.php --db
php tests/engine-test.php
php scripts/sync_wilayah.php --verify
node tests/wilayah-api-test.js
node tests/notify-test.js
node tests/live-test.js
node tests/chat-client-test.js
```

ZIP memakai konfigurasi DB dari lingkungan atau pengaturan lokal di config.php. Tidak ada database pribadi, akun aktif atau unggahan pengguna di dalam ZIP. Instalasi baru tetap memerlukan konfigurasi dan data referensi layanan. Untuk rollback, pulihkan berkas aplikasi dari backup sebelum perubahan. Tidak perlu mengembalikan database.

Pengujian mobile menggunakan emulasi, tanpa perangkat fisik. Preferensi suara diuji tanpa mengubah izin notifikasi sistem. Format email dan identitas diperiksa secara lokal tanpa verifikasi instansi atau kepemilikan email.
