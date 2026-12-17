# Uji end-to-end notifikasi global (jsdom)
Menjalankan halaman PHP asli + `assets/live.js` asli di jsdom terhadap server sungguhan.
Hanya untuk database pengembangan (setup.sh MENGHAPUS database `pelayanan_pajak`).

    cd tests/e2e && npm i jsdom
    bash setup.sh        # skema baru, daftar customer, CS login, tiket online -> status "connecting"
    node e2e.js          # harus dijalankan segera setelah setup (peristiwa dianggap basi setelah 90 detik)

Skrip contoh ini memakai server `php -S 127.0.0.1:8099` dan MariaDB lokal; sesuaikan bila perlu.
Yang TIDAK tercakup: Notification API sistem, Service Worker, dan suara (jsdom tidak memilikinya) - uji manual di browser.
