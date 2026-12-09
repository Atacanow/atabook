-- AtaBook Kütüphane Sistemi - veritabanı
-- phpMyAdmin > İçe Aktar ile ya da komut satırından:  mysql -u root < atabook.sql
-- Kitap ve üye kaydı içermez; ilk açılışta yönetici hesabı tarayıcıdan oluşturulur.

SET NAMES utf8mb4;
SET time_zone = '+03:00';

CREATE DATABASE IF NOT EXISTS atabook_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_turkish_ci;
USE atabook_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS gunluk;
DROP TABLE IF EXISTS odunc;
DROP TABLE IF EXISTS kitaplar;
DROP TABLE IF EXISTS uyeler;
DROP TABLE IF EXISTS ayarlar;
DROP TABLE IF EXISTS kullanicilar;
SET FOREIGN_KEY_CHECKS = 1;

-- Sisteme giriş yapan personel (Admin / Kullanıcı)
CREATE TABLE kullanicilar (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kullanici_adi   VARCHAR(40)  NOT NULL,
  ad_soyad        VARCHAR(100) NOT NULL,
  sifre_hash      VARCHAR(255) NOT NULL,
  rol             ENUM('admin','kullanici') NOT NULL DEFAULT 'kullanici',
  aktif           TINYINT(1)   NOT NULL DEFAULT 1,
  son_giris       DATETIME     NULL,
  olusturma       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_kullanici_adi (kullanici_adi)
) ENGINE=InnoDB;

-- Kitaplar (her nüsha ayrı satır, kendi kitap numarasıyla)
CREATE TABLE kitaplar (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kitap_no        VARCHAR(20)  NOT NULL,
  ad              VARCHAR(200) NOT NULL,
  yazar           VARCHAR(150) NOT NULL DEFAULT '',
  yayinevi        VARCHAR(150) NOT NULL DEFAULT '',
  tur             VARCHAR(60)  NOT NULL DEFAULT '',
  isbn            VARCHAR(20)  NOT NULL DEFAULT '',
  sayfa_sayisi    INT UNSIGNED NULL,
  raf             VARCHAR(30)  NOT NULL DEFAULT '',
  notlar          VARCHAR(500) NOT NULL DEFAULT '',
  arama           VARCHAR(700) NOT NULL DEFAULT '',
  ekleyen_id      INT UNSIGNED NULL,
  eklenme_tarihi  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  silindi         TINYINT(1)   NOT NULL DEFAULT 0,
  UNIQUE KEY uq_kitap_no (kitap_no),
  KEY idx_kitap_silindi (silindi),
  CONSTRAINT fk_kitap_ekleyen FOREIGN KEY (ekleyen_id) REFERENCES kullanicilar(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Kitap alan kişiler (öğrenci, öğretmen ...)
CREATE TABLE uyeler (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uye_no          INT UNSIGNED NOT NULL,
  ad_soyad        VARCHAR(100) NOT NULL,
  telefon         VARCHAR(20)  NOT NULL DEFAULT '',
  sinif           VARCHAR(30)  NOT NULL DEFAULT '',
  notlar          VARCHAR(500) NOT NULL DEFAULT '',
  odunc_suresi    SMALLINT UNSIGNED NOT NULL DEFAULT 0,   -- 0 = genel ayar
  arama           VARCHAR(300) NOT NULL DEFAULT '',
  kayit_tarihi    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  silindi         TINYINT(1)   NOT NULL DEFAULT 0,
  UNIQUE KEY uq_uye_no (uye_no),
  KEY idx_uye_silindi (silindi)
) ENGINE=InnoDB;

-- Ödünç hareketleri (kitabın durumu buradan türetilir: iade_tarihi NULL ise okuyucuda)
CREATE TABLE odunc (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kitap_id        INT UNSIGNED NOT NULL,
  uye_id          INT UNSIGNED NOT NULL,
  veren_id        INT UNSIGNED NULL,
  alan_id         INT UNSIGNED NULL,
  verilis_tarihi  DATETIME     NOT NULL,
  son_teslim      DATETIME     NOT NULL,
  saat_var        TINYINT(1)   NOT NULL DEFAULT 0,       -- 0: gün sonuna kadar geçerli
  uzatma_sayisi   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  iade_tarihi     DATETIME     NULL,
  ceza            DECIMAL(8,2) NOT NULL DEFAULT 0,       -- geri alınırken hesaplanan gecikme cezası (TL)
  ceza_odendi     TINYINT(1)   NOT NULL DEFAULT 0,
  KEY idx_odunc_kitap (kitap_id, iade_tarihi),
  KEY idx_odunc_uye (uye_id, iade_tarihi),
  KEY idx_odunc_teslim (iade_tarihi, son_teslim),
  CONSTRAINT fk_odunc_kitap FOREIGN KEY (kitap_id) REFERENCES kitaplar(id)     ON DELETE RESTRICT,
  CONSTRAINT fk_odunc_uye   FOREIGN KEY (uye_id)   REFERENCES uyeler(id)       ON DELETE RESTRICT,
  CONSTRAINT fk_odunc_veren FOREIGN KEY (veren_id) REFERENCES kullanicilar(id) ON DELETE SET NULL,
  CONSTRAINT fk_odunc_alan  FOREIGN KEY (alan_id)  REFERENCES kullanicilar(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Genel ayarlar
CREATE TABLE ayarlar (
  anahtar         VARCHAR(50)  NOT NULL PRIMARY KEY,
  deger           VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

INSERT INTO ayarlar (anahtar, deger) VALUES
  ('kutuphane_adi', 'Okul Kütüphanesi'),
  ('odunc_suresi',  '15'),
  ('kitap_siniri',  '3'),
  ('uzatma_gunu',   '7'),
  ('gecikme_cezasi', '1.00');   -- geciken her gün için TL; 0 = ceza yok

-- İşlem günlüğü: kim, ne zaman, ne yaptı
CREATE TABLE gunluk (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  zaman           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  kullanici_id    INT UNSIGNED NULL,
  tur             VARCHAR(30)  NOT NULL,
  aciklama        VARCHAR(500) NOT NULL,
  ip              VARCHAR(45)  NOT NULL DEFAULT '',
  KEY idx_gunluk_zaman (zaman),
  KEY idx_gunluk_tur (tur),
  CONSTRAINT fk_gunluk_kullanici FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE SET NULL
) ENGINE=InnoDB;
