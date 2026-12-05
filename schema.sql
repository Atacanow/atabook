-- AtaBook - sıfırdan kurulum için veritabanı şeması
-- phpMyAdmin > İçe aktar ile bu dosyayı yükleyin.
-- Eski bir kurulumunuz varsa bu dosyayı çalıştırmanız GEREKMEZ: uygulama ilk açılışta
-- eksik tablo ve sütunları (yoneticiler, ayarlar, islem_gunlugu, kategori, uzatma_sayisi, ceza_odendi) kendisi ekler.

CREATE DATABASE IF NOT EXISTS kutuphane_db CHARACTER SET utf8mb4 COLLATE utf8mb4_turkish_ci;
SET NAMES utf8mb4;
USE kutuphane_db;

CREATE TABLE IF NOT EXISTS yoneticiler (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kullanici_adi VARCHAR(50)  NOT NULL,
    ad_soyad      VARCHAR(100) NOT NULL,
    sifre_hash    VARCHAR(255) NOT NULL,
    son_giris     DATETIME NULL,
    olusturma     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_kullanici (kullanici_adi)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS uyeler (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ogr_no    VARCHAR(20)  NOT NULL,
    ad_soyad  VARCHAR(100) NOT NULL,
    telefon   VARCHAR(20)  NULL,
    UNIQUE KEY uq_ogr_no (ogr_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS kitaplar (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kitap_adi    VARCHAR(200) NOT NULL,
    yazar        VARCHAR(150) NOT NULL,
    kategori     VARCHAR(80)  NULL,
    toplam_stok  INT UNSIGNED NOT NULL DEFAULT 1,
    mevcut_stok  INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS odunc_islemleri (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uye_id             INT UNSIGNED NOT NULL,
    kitap_id           INT UNSIGNED NOT NULL,
    verilis_tarihi     DATE NOT NULL,
    son_teslim_tarihi  DATE NOT NULL,
    iade_tarihi        DATE NULL,
    gecikme_cezasi     INT NOT NULL DEFAULT 0,
    durum              ENUM('oduncte','iade_edildi') NOT NULL DEFAULT 'oduncte',
    uzatma_sayisi      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ceza_odendi        TINYINT(1) NOT NULL DEFAULT 0,
    KEY idx_durum_teslim (durum, son_teslim_tarihi),
    CONSTRAINT fk_odunc_uye   FOREIGN KEY (uye_id)   REFERENCES uyeler(id)   ON DELETE RESTRICT,
    CONSTRAINT fk_odunc_kitap FOREIGN KEY (kitap_id) REFERENCES kitaplar(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS ayarlar (
    anahtar VARCHAR(50)  NOT NULL PRIMARY KEY,
    deger   VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS islem_gunlugu (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    zaman       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    yonetici_id INT UNSIGNED NULL,
    yonetici    VARCHAR(100) NOT NULL DEFAULT '',
    tur         VARCHAR(20)  NOT NULL,
    islem       VARCHAR(255) NOT NULL,
    ip          VARCHAR(45)  NULL,
    KEY idx_zaman (zaman),
    KEY idx_tur (tur, zaman)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- ---------------------------------------------------------------------
-- İsteğe bağlı (eski DB için): aynı öğrenci numarası iki kez kaydedilemesin.
-- Önce mükerrer kayıt olmadığından emin olun.
-- ALTER TABLE uyeler ADD UNIQUE KEY uq_ogr_no (ogr_no);
-- Liste sorgularını hızlandıran index:
-- ALTER TABLE odunc_islemleri ADD KEY idx_durum_teslim (durum, son_teslim_tarihi);
