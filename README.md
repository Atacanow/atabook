# 📚 AtaBook Panel — Kütüphane Kitap Ödünç ve İade Takip Sistemi

PHP (PDO), MySQL ve Bootstrap 5 ile geliştirilmiş, modern ve güvenli kütüphane yönetim paneli.
Kitap stoğunu, üyeleri, ödünç/iade hareketlerini ve gecikme cezalarını tek yerden yönetir;
yerleşik yardımcı bot **AtaBot** ile sorularınızı Türkçe cevaplar.

## 🚀 Özellikler

### Yönetim
- **Genel bakış paneli:** Toplam nüsha, raftaki kitap, ödünçteki kitap, süresi geçenler, tahsil bekleyen ceza ve üye sayısı; son 30 günün ödünç/iade grafiği, en çok okunan kitaplar, teslimi yaklaşanlar.
- **Kitap ve stok:** Ekleme, düzenleme, silme; kategori, kategori/stok filtreleri, kitap başına okunma sayısı. Aynı kitabın iki kez eklenmesi engellenir.
- **Üyeler ve okuma geçmişi:** Üye kaydı, düzenleme/silme; elindeki kitap sayısı, gecikmeler, ödenmemiş ceza ve ayrıntılı okuma geçmişi.
- **Ödünç ve iade:** Aranabilir üye/kitap seçimi, hızlı süre düğmeleri (7/14/21/30 gün), tek tıkla iade, **süre uzatma** (7 gün, en fazla 2 kez), kayıt düzenleme.
- **Ceza takibi:** Gecikme cezası otomatik hesaplanır; iade sonrası ceza “tahsil edildi” olarak işaretlenebilir.
- **WhatsApp hatırlatma:** Geciken ya da teslimi yaklaşan üyeye hazır mesajla tek tıkla hatırlatma.
- **Excel'e aktarma:** Kitap, üye ve ödünç listeleri Türkçe karakterlerle düzgün açılan CSV olarak indirilir.

### Yönetim ve denetim
- **Ayarlar sayfası:** Kütüphane adı, ödünç süresi, üye limiti, günlük ceza ve uzatma kuralları artık kod düzenlemeden panelden değişir ve anında geçerli olur.
- **İşlem günlüğü:** Ödünç, iade, uzatma, ceza tahsili, kitap/üye ekleme-silme, ayar değişikliği, giriş ve çıkış kayıtları; kim, ne zaman, hangi IP'den yaptı. Tür, tarih ve metne göre filtrelenir, CSV'ye aktarılır, eski kayıtlar temizlenebilir.
- **Ödünç / iade fişi:** İşlem sonrası tek tıkla yazdırılabilir fiş (80 mm termal yazıcı ve A4 uyumlu).
- **Yedekleme:** Tek tıkla `.sql` yedeği indirilir; phpMyAdmin'de içe aktarılarak geri yüklenir. Yönetici hesapları yedeğe eklenmez.
- **Çoklu yönetici ve şifre değiştirme:** Birden fazla görevli kendi hesabıyla çalışır; her işlem günlüğe kimin yaptığıyla yazılır.

### 🤖 AtaBot (yardımcı bot)
Sağ alttaki **Yardım** düğmesi veya `Ctrl + K` ile açılır. Veritabanını yalnızca okur, hiçbir kaydı değiştirmez.
Örnek sorular:
- “Suç ve Ceza rafta mı?” / “Sefiller kimde?”
- “Ahmet'in elindeki kitaplar” / “Elif'in borcu var mı?”
- “Geciken kitaplar” / “Yarın teslim edilecekler”
- “Tahsil bekleyen cezalar” / “Özet” / “En popüler kitaplar” / “Roman öner”
- “Nasıl iade alırım?” / “Kurallar neler?”

İsteğe bağlı: bilgisayarınızda [Ollama](https://ollama.com) çalışıyorsa `db.php` içinde `BOT_LLM_URL`
(örn. `http://localhost:11434`) ve `BOT_LLM_MODEL` ayarlanarak botun anlayamadığı sorular yerel bir yapay
zekâ modeline yönlendirilebilir. Varsayılan olarak kapalıdır; bot internet bağlantısı olmadan çalışır.

### Güvenlik ve arayüz
- Yönetici girişi (şifreler `password_hash` ile saklanır, hatalı denemelerde geçici kilit).
- Tüm formlarda CSRF koruması, hazır sorgular (SQL enjeksiyonuna karşı), çıktı kaçışlama (XSS'e karşı).
- İşlemler transaction içinde ve stok güncellemeleri eşzamanlı kullanıma karşı atomik.
- İçerik güvenlik politikası (CSP), `X-Frame-Options`, `nosniff` ve benzeri güvenlik başlıkları.
- 2 saat hareketsiz kalan oturum otomatik kapanır; `.htaccess` ile `.sql`, `.md` ve `config.local.php` dosyaları web'den indirilemez.
- Hatalar ekrana basılmaz, sunucu günlüğüne yazılır (geliştirirken `config.local.php` içine `define('HATA_AYIKLA', true);`).
- Açık / koyu tema, mobil uyumlu tasarım, işlem bildirimleri.

## 🛠️ Kullanılan teknolojiler
- **Backend:** PHP 8+ (PDO)
- **Veritabanı:** MySQL / MariaDB
- **Frontend:** HTML5, CSS3, Bootstrap 5, Bootstrap Icons, Tom Select, Chart.js

## ⚙️ Kurulum
1. Dosyaları `C:\xampp\htdocs\kutuphane` klasörüne kopyalayın.
2. XAMPP'tan **Apache** ve **MySQL** servislerini başlatın.
3. `http://localhost/phpmyadmin` adresinde **İçe aktar** ile `schema.sql` dosyasını yükleyin.
   - Denemek için ardından `ornek_veri.sql` dosyasını da içe aktarabilirsiniz (örnek kitap, üye ve ödünç kayıtları).
4. `http://localhost/kutuphane` adresini açın. İlk açılışta **yönetici hesabınızı oluşturmanız** istenir.

> **Eski sürümden güncelliyorsanız:** Veritabanınızı silmenize gerek yok. Uygulama ilk açılışta eksik tablo ve
> sütunları (`yoneticiler`, `ayarlar`, `islem_gunlugu`, `kategori`, `uzatma_sayisi`, `ceza_odendi`) otomatik ekler.

### Ayarlar
Kurallar (ceza, süre, limit, uzatma) ve kütüphane adı **panelde Ayarlar** sayfasından değiştirilir.
Veritabanı bağlantısı için `db.php` içindeki `$host`, `$dbname`, `$username`, `$password` kullanılır.
Bunları koda yazmak istemezseniz aynı klasöre `config.local.php` oluşturup değişkenleri orada tanımlayabilirsiniz
(`$password = '...';` gibi; bu dosya git'e eklenmez ve web'den erişilemez).

## 📁 Dosya yapısı
```
index.php        Genel bakış
kitaplar.php     Kitap ve stok
uyeler.php       Üyeler ve okuma geçmişi
odunc.php        Ödünç, iade, süre uzatma, ceza tahsili
fis.php          Yazdırılabilir ödünç/iade fişi
ayarlar.php      Kurallar, şifre, yöneticiler, yedek, sistem bilgisi
gunluk.php       İşlem günlüğü             yedek.php   SQL yedeği indir
giris.php        Giriş / ilk kurulum      cikis.php   Çıkış
disa_aktar.php   CSV dışa aktarma
api/bot.php      AtaBot cevap servisi     bot_widget.php  Bot penceresi
db.php           Ayarlar, bağlantı, yardımcılar, otomatik şema güncelleme
header.php / footer.php   Ortak şablon
assets/          style.css, app.js, bot.js
schema.sql       Veritabanı şeması        ornek_veri.sql  Örnek veri
```


## Web sitesi (GitHub Pages)

`docs/` klasörü statik tanıtım sitesini ve tarayıcıda çalışan demoyu içerir (`docs/demo/`). Yayınlamak için: Settings → Pages → Branch: `main`, klasör: `/docs`. Gerçek uygulama PHP/MySQL gerektirir, Pages üzerinde çalışmaz.
