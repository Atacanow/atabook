# AtaBook · Kütüphane Sistemi

> **Bu proje Dicle Üniversitesi Ergani MYO 2026-2027 Güz Dönemi İnternet Programcılığı 2 dersi kapsamında gerçekleştirilmiştir.**

Okul ve kurum kütüphaneleri için **PHP + MySQL** ile yazılmış web tabanlı kütüphane yönetim sistemi.
Kitap verme, geri alma, kimde hangi kitabın olduğu, teslim günü geçenler, üye ve kitap kayıtları,
gecikme cezası, stok durumu, raporlar ve işlem günlüğü tek bir yerde toplanır.

**▶ Canlı demo: [atacanow.github.io/atabook](https://atacanow.github.io/atabook/)**: kurulum gerektirmez; rol seçip tek tıkla girilir.
Demo, uygulamanın tarayıcıda çalışan bir kopyasıdır (kayıtlar yalnızca o tarayıcıda saklanır). Asıl sistem PHP + MySQL ile çalışır.

Sistem **boş bir veritabanıyla** gelir: içinde hazır kitap, üye ya da kullanıcı yoktur.
İlk açılışta tarayıcıdan yönetici hesabı oluşturulur, kitaplar ve üyeler kütüphaneye göre girilir.

![Ana sayfa](ekran-goruntuleri/02-ana-sayfa.png)

---

## İçindekiler

1. [Özellikler](#özellikler)
2. [Değerlendirme kriterlerinin karşılanması](#değerlendirme-kriterlerinin-karşılanması)
3. [Kullanılan teknolojiler](#kullanılan-teknolojiler)
4. [Kurulum](#kurulum)
5. [Veritabanı tasarımı](#veritabanı-tasarımı)
6. [Roller ve yetkiler](#roller-ve-yetkiler)
7. [Güvenlik önlemleri](#güvenlik-önlemleri)
8. [Klasör yapısı](#klasör-yapısı)
9. [Ekran görüntüleri](#ekran-görüntüleri)
10. [Sık karşılaşılan sorunlar](#sık-karşılaşılan-sorunlar)

---

## Özellikler

| Ekran | Ne yapar |
|---|---|
| **Ana Sayfa** | Dört büyük kısayol (Kitap Ver, Geri Al, Kitaplar, Yeni Üye), özet kartları (toplam, rafta, okuyucuda, teslimi geçmiş, üye), teslim günü geçenler listesi ve son hareketler. |
| **Kitap Ver** | Üç adım: 1) kitabı bul, 2) kimin alacağını seç, 3) teslim gününü onayla. Kişiye özel ödünç süresi önerilir, istenirse belirli bir saate kadar teslim verilebilir. Kişi başı kitap sınırı dolmuşsa, teslimi geçmiş kitabı ya da ödenmemiş gecikme cezası varsa uyarır. |
| **Kitap Geri Al** | Okuyucudaki kitaplar teslim gününe göre sıralı. Tek tıkla geri alma, süre uzatma (+7 gün) ve teslim gününü değiştirme. Geciken kitapta biriken ceza görünür; geri alınırken **gecikme cezası** (gecikilen gün × günlük ücret) hesaplanıp kaydedilir. |
| **Kitaplar** | Arama (Türkçe harf duyarsız: `calikusu` yazınca *Çalıkuşu* bulunur), durum ve tür süzgeci, sıralama, sayfalama. Ekleme (aynı kitaptan birden çok nüsha, her birine ayrı numara), düzenleme, silme, kitabın ödünç geçmişi, Excel'e (CSV) aktarma. |
| **Üyeler** | Arama, "elinde kitap olanlar" süzgeci, ekleme, düzenleme, silme, kişinin okuma geçmişi (her kitabın gecikme cezasıyla), ödenen cezayı "Ödendi" olarak işaretleme, ödenmemiş ceza rozeti, kişiye özel ödünç süresi, Excel'e aktarma. |
| **Raporlar** | Teslimi geçenler, okuyucudakiler, tarih aralığına göre ödünç geçmişi, en çok okunan kitaplar, en çok okuyan üyeler, **gecikme cezaları** (ödenmemiş / biriken / ödenen toplamlarıyla) ve **stok durumu** (her kitabın kaç nüshası var, kaçı rafta, kaçı okuyucuda). Hepsi Excel'e aktarılabilir. |
| **Kullanıcılar** *(yönetici)* | Sisteme giriş yapacak personeli ekleme, rol verme, hesabı kapatma, şifre sıfırlama, silme. |
| **Ayarlar** *(yönetici)* | Kütüphane adı, varsayılan ödünç süresi, kişi başı kitap sınırı, uzatma süresi, günlük gecikme cezası (TL). |
| **İşlem Günlüğü** *(yönetici)* | Her işlem; kimin yaptığı, saati ve IP adresiyle. Tür, kişi, tarih aralığı ve metinle süzülebilir. |
| **Hesabım** | Kendi bilgilerini görme ve şifre değiştirme. |

Kitabın "rafta / okuyucuda" durumu ayrı bir alanda tutulmaz, `odunc` tablosundaki iadesi yapılmamış kayıttan türetilir.
Böylece "okuyucuda görünüyor ama kaydı yok" türünden tutarsızlık oluşamaz. Geçmişi olan kitap ya da üye silindiğinde
kayıt gizlenir (`silindi = 1`), eski ödünç kayıtları bozulmaz.

### Ödevdeki şartların karşılığı

| Şart | Nerede |
|---|---|
| **Kitap stok yönetimi** | Kitaplar sayfası (nüsha ekleme, rafta/okuyucuda durumu, süzgeç) ve Raporlar → **Stok durumu** (kitap başına nüsha, rafta, okuyucuda, kitap numaraları). |
| **Ödünç alma** | Kitap Ver (3 adım, sınır ve uyarılar), Kitap Geri Al (geri alma, uzatma). |
| **Gecikme cezası hesaplama** | Geri alırken `gecikme günü × günlük ücret` (`inc/cekirdek.php` → `gecikme_gunu()`, `ceza_tutari()`); tutar `odunc.ceza`'ya yazılır, ödeme `odunc.ceza_odendi` ile işaretlenir. Günlük ücret Ayarlar'dan değişir. Raporlar → **Gecikme cezaları**. |
| **Üye geçmişi** | Üyeler → *Geçmiş*: kişinin aldığı tüm kitaplar, teslim durumu ve cezaları. |

---

## Değerlendirme kriterlerinin karşılanması

| # | Kriter | Projede nerede ve nasıl |
|---|---|---|
| 1 | **Veritabanı tasarımı (PDO)** — en az 3 ilişkili tablo | 6 tablo: `kullanicilar`, `kitaplar`, `uyeler`, `odunc`, `ayarlar`, `gunluk`. `odunc` tablosu `kitaplar`, `uyeler` ve `kullanicilar` tablolarına **FOREIGN KEY** ile bağlıdır; `kitaplar` ve `gunluk` da `kullanicilar`'a bağlıdır. Bağlantı yalnızca **PDO** ile kurulur (`inc/cekirdek.php` → `db()`), `ERRMODE_EXCEPTION` ve gerçek hazır sorgu (`ATTR_EMULATE_PREPARES = false`) açıktır. |
| 2 | **Oturum ve yetkilendirme** — SESSION, `password_hash()`, en az 2 rol | Giriş/çıkış `$_SESSION` ile (`giris.php`, `cikis.php`). Şifreler `password_hash()` ile saklanır, `password_verify()` ile denetlenir, gerekirse `password_needs_rehash()` ile yenilenir. İki rol: **Admin** ve **Kullanıcı** (`kullanicilar.rol` ENUM). `giris_gerekli()` ve `admin_gerekli()` fonksiyonları her sayfanın başında yetkiyi denetler. Girişte `session_regenerate_id(true)`, 30 dakika hareketsizlikte otomatik çıkış. |
| 3 | **Tam CRUD** | **Kitaplar**, **Üyeler** ve **Kullanıcılar** için ekleme, listeleme/süzme/arama/sayfalama, güncelleme ve silme. Ödünç kayıtları için de ekleme (kitap ver), listeleme (geri al, raporlar), güncelleme (geri alma ve ceza kaydı, ceza ödendi işareti, süre uzatma, teslim günü değiştirme). |
| 4 | **Güvenlik ve veri doğrulama** | Tüm sorgular **Prepared Statement** (`sorgu()` yardımcısı, parametreler `bindValue` ile bağlanır). Ekrana basılan her veri **`htmlspecialchars()`** ile kaçışlanır (`e()` fonksiyonu). Formlarda sunucu tarafı doğrulama (`metin_al()`, `sayi_al()`, tarih/saat/ISBN/telefon kontrolü) ve tarayıcı tarafı `required`, `maxlength`, `pattern`. Ek olarak CSRF anahtarı, kaba kuvvet koruması ve güvenlik başlıkları (ayrıntılar aşağıda). |
| 5 | **GitHub teslimi ve dokümantasyon** | Kaynak kodlar, dışa aktarılmış veritabanı dosyası [`veritabani/atabook.sql`](veritabani/atabook.sql), kurulum adımları ve ekran görüntüleri bu depodadır. Ayrıca GitHub Pages üzerinde [canlı demo](https://atacanow.github.io/atabook/) (`docs/`). |

---

## Kullanılan teknolojiler

- **PHP 8.1+** (yalnızca PHP; framework ya da Composer paketi yok)
- **MySQL 5.7+ / MariaDB 10.4+**, **PDO** (`pdo_mysql`)
- HTML5, CSS3 (kendi stil dosyası), çok az düz JavaScript
- Harici CDN, yazı tipi ya da kütüphane kullanılmaz; sistem **internet olmadan** da çalışır

---

## Kurulum

### XAMPP ile (Windows)

1. [XAMPP](https://www.apachefriends.org/) kurun (PHP 8.1 veya üstü).
2. Bu depoyu indirin (**Code → Download ZIP**) ya da klonlayın:
   ```bash
   git clone https://github.com/Atacanow/atabook.git
   ```
3. Klasörü `C:\xampp\htdocs\atabook` olarak kopyalayın.
4. **XAMPP Control Panel**'den **Apache** ve **MySQL**'i başlatın.
5. Tarayıcıda `http://localhost/phpmyadmin` adresini açın → üstteki **İçe Aktar (Import)** sekmesi →
   `veritabani/atabook.sql` dosyasını seçin → **Git (Go)**.
   *Dosya `atabook_db` veritabanını ve tabloları kendisi oluşturur.*
6. `http://localhost/atabook` adresini açın.
7. İlk açılışta **İlk kurulum** ekranı gelir: kütüphane adını, kendi adınızı, kullanıcı adınızı ve şifrenizi girin.
   Bu hesap **yönetici (Admin)** olur. Ekran bir kez kullanıldıktan sonra kendini kapatır.
8. Kitapları ve üyeleri ekleyin; diğer personel için **Kullanıcılar** sayfasından *Kullanıcı* rolünde hesap açın.

### Komut satırıyla

```bash
mysql -u root -p < veritabani/atabook.sql
php -S 127.0.0.1:8000        # proje klasöründe
```
Ardından `http://127.0.0.1:8000` adresini açın.

### Veritabanı ayarları

Varsayılan ayarlar XAMPP içindir (`root`, şifre boş, `atabook_db`). Farklıysa
[`inc/yapilandirma.php`](inc/yapilandirma.php) dosyasını düzenleyin ya da şu ortam değişkenlerini verin:
`ATABOOK_DB_HOST`, `ATABOOK_DB_PORT`, `ATABOOK_DB_AD`, `ATABOOK_DB_KUL`, `ATABOOK_DB_SIFRE`.

### Yedek alma

phpMyAdmin'de `atabook_db` veritabanını seçip **Dışa aktar (Export)** ile `.sql` yedeği alınabilir.
Geri yüklemek için aynı dosya **İçe aktar** ile yüklenir.

---

## Veritabanı tasarımı

![Veritabanı tasarımı (ER diyagramı)](ekran-goruntuleri/veritabani-semasi.svg)

*PK: birincil anahtar, FK: yabancı anahtar, UK: benzersiz (UNIQUE).*

| Tablo | Açıklama |
|---|---|
| `kullanicilar` | Sisteme giriş yapan personel. Şifre düz metin olarak değil, `password_hash()` çıktısı olarak saklanır. |
| `kitaplar` | Her nüsha ayrı satırdır ve kendi kitap numarasını taşır. `arama` sütunu Türkçe harfleri sadeleştirilmiş arama metnidir. |
| `uyeler` | Kitap alan kişiler (öğrenci, öğretmen...). |
| `odunc` | Ödünç hareketleri. `iade_tarihi` boşsa kitap okuyucudadır. `ceza` geri alma anında hesaplanan gecikme cezası (TL), `ceza_odendi` ödenip ödenmediği. `ON DELETE RESTRICT` ile ödünç geçmişi olan kitap/üye veritabanından silinemez. |
| `gunluk` | İşlem günlüğü: kim, ne zaman, ne yaptı. |
| `ayarlar` | Anahtar-değer biçiminde genel ayarlar (`odunc_suresi`, `kitap_siniri`, `uzatma_gunu`, `gecikme_cezasi`...). |

---

## Roller ve yetkiler

| İşlem | Admin | Kullanıcı |
|---|:-:|:-:|
| Kitap verme, geri alma, süre uzatma | ✔ | ✔ |
| Gecikme cezasını "ödendi" olarak işaretleme | ✔ | ✔ |
| Kitap ve üye ekleme / düzenleme / listeleme | ✔ | ✔ |
| Raporlar ve Excel'e aktarma | ✔ | ✔ |
| Kendi şifresini değiştirme | ✔ | ✔ |
| Kitap ve üye **silme** | ✔ | ✖ |
| Kullanıcı yönetimi (ekle, rol ver, kapat, sil) | ✔ | ✖ |
| Ayarlar | ✔ | ✖ |
| İşlem günlüğü | ✔ | ✖ |

Yetki yalnızca menüde gizlenmez; her sayfa ve her işlem sunucu tarafında `admin_gerekli()` ile ayrıca denetlenir.
Yetkisiz bir istek ana sayfaya yönlendirilir. Bir hesap kapatıldığında ya da rolü değiştirildiğinde açık oturumu bir
sonraki istekte hemen etkilenir. Sistemde her zaman en az bir etkin yönetici kalır; yönetici kendi hesabını silemez
ya da yetkisini kaldıramaz.

---

## Güvenlik önlemleri

| Tehdit | Önlem | Dosya |
|---|---|---|
| SQL Injection | Tüm sorgular PDO hazır sorgu; parametreler `bindValue` ile bağlanır, `ATTR_EMULATE_PREPARES = false`. Sıralama gibi sorguya giren seçimler beyaz listeden alınır. | `inc/cekirdek.php` → `sorgu()` |
| XSS | Ekrana basılan her veri `htmlspecialchars(…, ENT_QUOTES, 'UTF-8')` ile kaçışlanır. Ek olarak sıkı **Content-Security-Policy** başlığı satır içi betiği engeller. | `e()` |
| Şifre sızıntısı | `password_hash()` (bcrypt) + `password_verify()`; en az 8 karakter, harf ve rakam zorunlu. | `giris.php`, `kullanicilar.php`, `profil.php` |
| Oturum sabitleme / çalma | Girişte `session_regenerate_id(true)`, çerez `HttpOnly` + `SameSite=Lax`, `use_strict_mode`, 30 dk hareketsizlikte çıkış. | `inc/cekirdek.php` |
| CSRF | Her POST formunda oturuma bağlı rastgele anahtar, `hash_equals` ile karşılaştırma. Çıkış da yalnızca POST ile yapılır. | `csrf_alani()` |
| Kaba kuvvet | 5 hatalı denemeden sonra 5 dakika bekletme (oturum ve IP + hesap başına, çerez silinerek aşılamaz); kullanıcı yoksa da şifre doğrulaması yapılır (süreden kullanıcı adı anlaşılmaz). Hatalı denemeler günlüğe yazılır. | `giris.php` |
| Hatalı / kötü niyetli girdi | Sunucu tarafında uzunluk, zorunluluk, biçim (ISBN, telefon, tarih, saat, kullanıcı adı) ve aralık denetimi; geçersiz UTF-8 ve dizi biçiminde gönderilen alanlar reddedilir. | `metin_al()`, `sayi_al()` |
| Eşzamanlı işlem | Kitap verirken satırlar `SELECT … FOR UPDATE` ile kilitlenir; aynı kitap iki kişiye verilemez, aynı kitap iki kez geri alınamaz. | `kitap_ver.php`, `geri_al.php` |
| CSV formül enjeksiyonu | `=`, `+`, `-`, `@` ile başlayan hücrelerin önüne `'` eklenir. | `csv_gonder()` |
| Dosya erişimi | `.htaccess` ile `inc/` ve `veritabani/` klasörleri ile `.sql` dosyaları tarayıcıdan açılamaz; klasör listeleme kapalı; hata ayrıntısı kullanıcıya gösterilmez. | `.htaccess` |

---

## Klasör yapısı

```
atabook/
├── index.php            Ana sayfa (özet, teslimi geçenler, son hareketler)
├── kurulum.php          İlk yönetici hesabının oluşturulması (bir kez)
├── giris.php            Giriş
├── cikis.php            Çıkış (POST + CSRF)
├── kitap_ver.php        Ödünç verme (3 adım)
├── geri_al.php          Geri alma (gecikme cezası), süre uzatma, teslim günü değiştirme
├── kitaplar.php         Kitap CRUD, arama, geçmiş, CSV
├── uyeler.php           Üye CRUD, arama, okuma geçmişi, CSV
├── raporlar.php         Raporlar (gecikme cezaları, stok durumu dahil) ve CSV
├── kullanicilar.php     Kullanıcı ve rol yönetimi (Admin)
├── ayarlar.php          Genel ayarlar (Admin)
├── gunluk.php           İşlem günlüğü (Admin)
├── profil.php           Hesabım, şifre değiştirme
├── inc/
│   ├── yapilandirma.php Veritabanı bağlantı ayarları
│   ├── cekirdek.php     PDO, oturum, yetki, CSRF, doğrulama ve yardımcılar
│   ├── ust.php / alt.php      Sayfa iskeleti ve menü
│   ├── giris_ust.php    Giriş ve kurulum ekranı iskeleti
│   └── ikonlar.php      Çizgi simgeler (SVG)
├── assets/              CSS, JavaScript, simge
├── docs/                GitHub Pages canlı demosu (tarayıcıda çalışan JavaScript kopyası)
├── veritabani/
│   └── atabook.sql      Dışa aktarılmış veritabanı (boş, yalnızca yapı ve varsayılan ayarlar)
└── ekran-goruntuleri/   README görselleri ve veritabanı şeması (SVG)
```

---

## Ekran görüntüleri

> Görüntülerdeki kitap, üye ve kişiler yalnızca tanıtım için girilmiş örnek kayıtlardır; depodaki veritabanı dosyası boştur.

**Giriş**
![Giriş](ekran-goruntuleri/01-giris.png)

**Kitap Ver** — kitap ve kişi seçildi, teslim günü onaylanıyor
![Kitap ver](ekran-goruntuleri/03-kitap-ver.png)

**Kitap Geri Al** — teslim gününe göre sıralı, geri al / uzat / tarih değiştir
![Geri al](ekran-goruntuleri/04-geri-al.png)

**Kitaplar** — arama, süzgeç, durum, işlemler
![Kitaplar](ekran-goruntuleri/05-kitaplar.png)

**Yeni kitap ekleme formu**
![Kitap ekle](ekran-goruntuleri/06-kitap-ekle.png)

**Üyeler**
![Üyeler](ekran-goruntuleri/07-uyeler.png)

**Üyenin okuma geçmişi**
![Üye geçmişi](ekran-goruntuleri/08-uye-gecmisi.png)

**Raporlar** — en çok okunan kitaplar
![Raporlar](ekran-goruntuleri/09-raporlar.png)

**Kullanıcılar ve roller** *(Admin)*
![Kullanıcılar](ekran-goruntuleri/10-kullanicilar.png)

**İşlem günlüğü** *(Admin)*
![İşlem günlüğü](ekran-goruntuleri/11-islem-gunlugu.png)

**Kullanıcı rolüyle giriş** — yönetim menüsü görünmez
![Kullanıcı rolü](ekran-goruntuleri/12-kullanici-rolu.png)

---

## Sık karşılaşılan sorunlar

| Sorun | Çözüm |
|---|---|
| "Veritabanına bağlanılamadı" | XAMPP'ta MySQL'in açık olduğunu ve `atabook.sql` dosyasının içe aktarıldığını kontrol edin. Şifreli bir MySQL kullanıyorsanız `inc/yapilandirma.php` dosyasını düzenleyin. |
| Kurulum ekranı yerine giriş ekranı geliyor | Veritabanında zaten kullanıcı var. Sıfırdan başlamak için `atabook.sql` dosyasını tekrar içe aktarın (**tüm veriler silinir**). |
| Şifreyi unuttum | Başka bir yönetici **Kullanıcılar** sayfasından yeni şifre verebilir. Tek yönetici sizseniz phpMyAdmin'de `kullanicilar` tablosundaki satırları silince kurulum ekranı yeniden açılır (kitap ve üye kayıtları korunur). |
| "Sayfanın süresi dolmuş" uyarısı | Form çok uzun süre açık kaldı ya da oturum kapandı. Sayfayı yenileyip tekrar deneyin. |
| Güncellemeden sonra ceza sütunları yok | Gerek yok: uygulama ilk bağlantıda `odunc.ceza` ve `ceza_odendi` sütunlarını ve `gecikme_cezasi` ayarını kendisi ekler (`sema_guncelle()`). Veritabanı kullanıcısının `ALTER` yetkisi yoksa `atabook.sql`'deki sütunları elle ekleyin. |
| Excel'de Türkçe karakterler bozuk | CSV dosyası UTF-8 (BOM'lu) ve `;` ayraçlıdır; Excel'de çift tıklayarak açın. |

---

**Lisans:** Bu proje eğitim amaçlı geliştirilmiştir; serbestçe incelenebilir ve geliştirilebilir.
