# 📚 AtaBook Panel — Kütüphane Kitap Ödünç ve İade Takip Sistemi

PHP (PDO), MySQL ve Bootstrap 5 kullanılarak geliştirilmiş modern kütüphane yönetim ve takip sistemi.

## 🚀 Özellikler
- **Genel Bakış Paneli:** Toplam kitap stoğu, raftaki mevcut kitap sayısı, ödünç verilenler ve kayıtlı üye istatistikleri.
- **Kitap & Stok Yönetimi:** Kitap ekleme, düzenleme, silme ve ödünç/iade işlemlerine bağlı otomatik stok güncelleme.
- **Üye Yönetimi & Okuma Geçmişi:** Yeni üye kaydı, üye bilgilerini güncelleme/silme ve her üyenin geçmişte aldığı kitaplar ile gecikme cezası dökümü.
- **Ödünç & İade Takibi:** Stok kontrollü kitap ödünç verme, kayıt düzenleme ve tek tıkla iade alma.
- **Otomatik Gecikme Cezası:** Son teslim tarihi geçen kitaplar için gün farkına göre otomatik ceza hesaplama.

## 🛠️ Kullanılan Teknolojiler
- **Backend:** PHP 8+ (PDO)
- **Veritabanı:** MySQL
- **Frontend:** HTML5, CSS3, Bootstrap 5, Bootstrap Icons

## ⚙️ Kurulum
1. Bu repodaki dosyaları indirin ve bilgisayarınızdaki `C:\xampp\htdocs\kutuphane` klasörüne atın.
2. XAMPP üzerinden **Apache** ve **MySQL** servislerini başlatın.
3. `http://localhost/phpmyadmin` adresine girin ve `kutuphane_db.sql` dosyasını içe aktarın (Import).
4. Tarayıcınızdan `http://localhost/kutuphane` adresine giderek sistemi kullanmaya başlayın.
