-- Data contoh E-Kantin. HANYA untuk pengembangan/localhost.
-- Dimuat otomatis oleh install_database() saat APP_DEMO=true.

INSERT INTO kategori (id, nama, ikon) VALUES
  (1, 'Makanan Berat', '🍛'),
  (2, 'Mie & Bakso', '🍜'),
  (3, 'Snack & Gorengan', '🍟'),
  (4, 'Minuman', '🥤'),
  (5, 'Dessert', '🍮');

INSERT INTO kantin (id, nama, deskripsi, lokasi, is_open) VALUES
  (1, 'Kantin Bu Sari', 'Masakan rumahan dan gorengan hangat setiap hari.', 'Gedung A · Lantai 1', 1),
  (2, 'Kantin Pak Budi', 'Mie, bakso, dan minuman segar favorit mahasiswa.', 'Gedung B · Lantai 2', 1);

INSERT INTO users (id, nama, email, password, role, no_hp, kantin_id) VALUES
  (1, 'Admin E-Kantin', 'admin@ekantin.test', '$2y$10$d6g.B90LSB7K7iErAnuDOejuy6jkmcUPkzepxdql9G7kb5ztZrBiG', 'admin', '081200000001', NULL),
  (2, 'Sari Wulandari', 'sari@ekantin.test', '$2y$10$6g0lc1Om/SBppolypXWq0uyAIUeuHzqDnsyjAgrtQFfFxSaxRs7ie', 'kantin', '081200000002', 1),
  (3, 'Budi Santoso', 'budi@ekantin.test', '$2y$10$6g0lc1Om/SBppolypXWq0uyAIUeuHzqDnsyjAgrtQFfFxSaxRs7ie', 'kantin', '081200000003', 2),
  (4, 'Andi Pratama', 'siswa@ekantin.test', '$2y$10$1Tm2ulkUM3QcQb5faApN3uhwk65WcVFx8fp.uoyPAx1Ck6Wcv3rcq', 'siswa', '081200000004', NULL),
  (5, 'Rina Lestari', 'rina@ekantin.test', '$2y$10$1Tm2ulkUM3QcQb5faApN3uhwk65WcVFx8fp.uoyPAx1Ck6Wcv3rcq', 'siswa', '081200000005', NULL);

INSERT INTO menu (id, kantin_id, kategori_id, nama, deskripsi, harga, stok, emoji, is_active) VALUES
  (1, 1, 1, 'Nasi Ayam Geprek', 'Ayam crispy dengan sambal bawang pedas, plus nasi hangat.', 15000, 40, '🍗', 1),
  (2, 1, 1, 'Nasi Rendang Daging', 'Rendang empuk masak santan dengan nasi putih.', 18000, 25, '🍛', 1),
  (3, 1, 1, 'Tahu Tempe Penyet', 'Tahu dan tempe goreng dengan sambal terasi.', 6000, 50, '🍢', 1),
  (4, 1, 3, 'Pisang Goreng (3 pcs)', 'Pisang goreng renyah, cocok untuk camilan.', 5000, 35, '🍌', 1),
  (5, 1, 4, 'Es Teh Manis', 'Teh manis dingin segar.', 4000, 100, '🧋', 1),
  (6, 1, 4, 'Air Mineral', 'Air mineral botol 600 ml.', 3000, 80, '💧', 1),
  (7, 2, 2, 'Mie Ayam Spesial', 'Mie ayam dengan pangsit goreng dan kuah kaldu.', 12000, 30, '🍜', 1),
  (8, 2, 2, 'Bakso Urat', 'Bakso urat sapi dengan kuah gurih dan mie.', 13000, 30, '🍲', 1),
  (9, 2, 1, 'Soto Ayam', 'Soto ayam kampung dengan koya dan telur.', 11000, 20, '🍲', 1),
  (10, 2, 4, 'Es Jeruk Peras', 'Jeruk peras asli dengan es batu.', 5000, 60, '🍊', 1),
  (11, 2, 3, 'Roti Bakar Cokelat', 'Roti bakar isi cokelat dan keju.', 8000, 25, '🍞', 1),
  (12, 2, 1, 'Nasi Goreng Kampung', 'Nasi goreng dengan telur, sosis, dan kerupuk.', 14000, 25, '🍚', 1);

INSERT INTO pesanan (id, kode, user_id, kantin_id, total, metode, status, status_bayar, catatan, created_at, updated_at) VALUES
  (1, 'EKDemo001', 4, 1, 19000, 'tunai', 'selesai', 'lunas', 'Sambal dipisah ya', NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY),
  (2, 'EKDemo002', 5, 2, 24000, 'qris', 'menunggu', 'belum', NULL, NOW(), NOW());

INSERT INTO pesanan_detail (pesanan_id, menu_id, nama_menu, harga, qty, subtotal) VALUES
  (1, 1, 'Nasi Ayam Geprek', 15000, 1, 15000),
  (1, 5, 'Es Teh Manis', 4000, 1, 4000),
  (2, 7, 'Mie Ayam Spesial', 12000, 2, 24000);

INSERT INTO pesanan_status_log (pesanan_id, status_lama, status_baru, catatan, created_at)
SELECT id, NULL, status, 'Data awal', created_at FROM pesanan;

INSERT INTO pembayaran (pesanan_id, metode, status, jumlah, dibayar_at)
SELECT id, metode, status_bayar, total,
       CASE WHEN status_bayar = 'lunas' THEN updated_at ELSE NULL END
FROM pesanan;
