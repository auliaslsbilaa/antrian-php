-- Hanya untuk instalasi baru dengan katalog kosong.
START TRANSACTION;

INSERT INTO service_categories (id,name,icon,sort_order) VALUES
(1, 'PBB', 'building', 1),
(2, 'BPHTB', 'file-text', 2),
(3, 'PAD', 'credit-card', 3);

INSERT INTO service_types (id,category_id,name,session_minutes,is_active) VALUES
(1, 1, 'Pendaftaran Objek Pajak Baru', 19, 1),
(2, 1, 'Mutasi Objek Pajak', 10, 1),
(3, 1, 'Mutasi Subjek Pajak', 10, 1),
(4, 1, 'Pemecahan Objek Pajak', 10, 1),
(5, 1, 'Penggabungan Objek Pajak', 10, 1),
(6, 1, 'Pembetulan SPPT', 10, 1),
(7, 1, 'Pembatalan SPPT', 10, 1),
(8, 1, 'Pengurangan PBB', 10, 1),
(9, 1, 'Keberatan PBB', 10, 1),
(10, 1, 'Salinan SPPT', 10, 1),
(11, 1, 'Restitusi PBB', 10, 1),
(12, 1, 'Konsultasi PBB', 10, 1),
(13, 2, 'Pendaftaran Wajib Pajak BPHTB', 5, 1),
(14, 2, 'Pembuatan SSPD BPHTB', 5, 1),
(15, 2, 'Validasi BPHTB', 5, 1),
(16, 2, 'Verifikasi BPHTB', 5, 1),
(17, 2, 'Penelitian Lapangan', 5, 1),
(18, 2, 'Penilaian NPOP', 5, 1),
(19, 2, 'Pembetulan SSPD BPHTB', 5, 1),
(20, 2, 'Pembatalan SSPD BPHTB', 5, 1),
(21, 2, 'Pengurangan BPHTB', 5, 1),
(22, 2, 'Pengembalian BPHTB', 5, 1),
(23, 2, 'Konsultasi BPHTB', 5, 1),
(24, 2, 'Monitoring BPHTB', 5, 1),
(25, 3, 'Pendaftaran Wajib Pajak', 5, 1),
(26, 3, 'Pendataan Objek Pajak', 5, 1),
(27, 3, 'Perubahan Data WP', 5, 1),
(28, 3, 'Penetapan Pajak', 5, 1),
(29, 3, 'Pelaporan SPTPD', 5, 1),
(30, 3, 'Pembayaran Pajak', 5, 1),
(31, 3, 'Pembetulan Ketetapan', 5, 1),
(32, 3, 'Pengurangan Pajak', 5, 1),
(33, 3, 'Keberatan Pajak', 5, 1),
(34, 3, 'Restitusi Pajak', 5, 1),
(35, 3, 'Pemeriksaan Pajak', 5, 1),
(36, 3, 'Konsultasi Pajak', 5, 1);

COMMIT;
