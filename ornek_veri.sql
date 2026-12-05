-- AtaBook - isteğe bağlı örnek veri (deneme/sunum için)
-- schema.sql'den SONRA, BOŞ bir veritabanına içe aktarın. Tarihler bugüne göre ayarlanır.
SET NAMES utf8mb4;
USE kutuphane_db;

INSERT INTO kitaplar (id, kitap_adi, yazar, kategori, toplam_stok, mevcut_stok) VALUES
(1, 'Suç ve Ceza', 'Fyodor Dostoyevski', 'Roman', 3, 1),
(2, 'Kürk Mantolu Madonna', 'Sabahattin Ali', 'Roman', 4, 3),
(3, 'Tutunamayanlar', 'Oğuz Atay', 'Roman', 2, 2),
(4, 'Simyacı', 'Paulo Coelho', 'Roman', 2, 1),
(5, 'Nutuk', 'Mustafa Kemal Atatürk', 'Tarih', 5, 5),
(6, 'Kısa Bir Zaman Tarihi', 'Stephen Hawking', 'Bilim', 2, 1),
(7, 'Sofie''nin Dünyası', 'Jostein Gaarder', 'Felsefe', 2, 2),
(8, 'Küçük Prens', 'Antoine de Saint-Exupéry', 'Çocuk', 3, 2),
(9, 'Sefiller', 'Victor Hugo', 'Roman', 1, 0),
(10, 'Bir Bilim Adamının Romanı', 'Oğuz Atay', 'Biyografi', 1, 1);

INSERT INTO uyeler (id, ogr_no, ad_soyad, telefon) VALUES
(1, '257040001', 'Ahmet Yılmaz', '0532 111 22 33'),
(2, '257040002', 'Elif Demir', '0533 222 33 44'),
(3, '257040003', 'Mehmet Kaya', '0544 333 44 55'),
(4, '257040004', 'Zeynep Şahin', NULL),
(5, '257040005', 'Can Öztürk', '0555 444 55 66');

INSERT INTO odunc_islemleri (uye_id, kitap_id, verilis_tarihi, son_teslim_tarihi, iade_tarihi, gecikme_cezasi, durum, uzatma_sayisi, ceza_odendi) VALUES
(1, 1, CURDATE() - INTERVAL 20 DAY, CURDATE() - INTERVAL 6 DAY, NULL, 0, 'oduncte', 0, 0),
(2, 1, CURDATE() - INTERVAL 5 DAY,  CURDATE() + INTERVAL 9 DAY, NULL, 0, 'oduncte', 0, 0),
(3, 4, CURDATE() - INTERVAL 12 DAY, CURDATE() + INTERVAL 2 DAY, NULL, 0, 'oduncte', 0, 0),
(1, 6, CURDATE() - INTERVAL 13 DAY, CURDATE() + INTERVAL 1 DAY, NULL, 0, 'oduncte', 1, 0),
(5, 9, CURDATE() - INTERVAL 18 DAY, CURDATE() - INTERVAL 4 DAY, NULL, 0, 'oduncte', 0, 0),
(4, 2, CURDATE() - INTERVAL 3 DAY,  CURDATE() + INTERVAL 11 DAY, NULL, 0, 'oduncte', 0, 0),
(2, 8, CURDATE() - INTERVAL 1 DAY,  CURDATE() + INTERVAL 13 DAY, NULL, 0, 'oduncte', 0, 0),
(3, 1, CURDATE() - INTERVAL 28 DAY, CURDATE() - INTERVAL 14 DAY, CURDATE() - INTERVAL 10 DAY, 20, 'iade_edildi', 0, 0),
(4, 9, CURDATE() - INTERVAL 27 DAY, CURDATE() - INTERVAL 13 DAY, CURDATE() - INTERVAL 13 DAY, 0, 'iade_edildi', 0, 0),
(5, 2, CURDATE() - INTERVAL 25 DAY, CURDATE() - INTERVAL 11 DAY, CURDATE() - INTERVAL 8 DAY, 15, 'iade_edildi', 0, 1),
(2, 3, CURDATE() - INTERVAL 22 DAY, CURDATE() - INTERVAL 8 DAY,  CURDATE() - INTERVAL 9 DAY, 0, 'iade_edildi', 0, 0),
(1, 2, CURDATE() - INTERVAL 16 DAY, CURDATE() - INTERVAL 2 DAY,  CURDATE() - INTERVAL 1 DAY, 5, 'iade_edildi', 0, 0),
(3, 5, CURDATE() - INTERVAL 15 DAY, CURDATE() - INTERVAL 1 DAY,  CURDATE() - INTERVAL 3 DAY, 0, 'iade_edildi', 0, 0),
(5, 1, CURDATE() - INTERVAL 9 DAY,  CURDATE() + INTERVAL 5 DAY,  CURDATE() - INTERVAL 2 DAY, 0, 'iade_edildi', 0, 0),
(4, 4, CURDATE() - INTERVAL 7 DAY,  CURDATE() + INTERVAL 7 DAY,  CURDATE(), 0, 'iade_edildi', 0, 0);

-- Örnek işlem günlüğü (Günlük sayfasını denemek için)
INSERT INTO islem_gunlugu (zaman, yonetici, tur, islem, ip) VALUES
(NOW() - INTERVAL 3 HOUR,    'admin', 'oturum', 'Giriş yapıldı', '127.0.0.1'),
(NOW() - INTERVAL 2 HOUR,    'admin', 'odunc',  'Ödünç verildi: Ahmet Yılmaz / Suç ve Ceza (son teslim 18.12.2026)', '127.0.0.1'),
(NOW() - INTERVAL 90 MINUTE, 'admin', 'iade',   'İade alındı: Elif Demir / Tutunamayanlar', '127.0.0.1'),
(NOW() - INTERVAL 1 HOUR,    'admin', 'ceza',   'Ceza tahsil edildi: Can Öztürk / Kürk Mantolu Madonna — 15 TL', '127.0.0.1'),
(NOW() - INTERVAL 1 DAY,     'admin', 'kitap',  'Kitap eklendi: Nutuk — Mustafa Kemal Atatürk (5 adet)', '127.0.0.1'),
(NOW() - INTERVAL 1 DAY,     'admin', 'uye',    'Üye eklendi: Zeynep Şahin (257040004)', '127.0.0.1');
