<?php
require __DIR__ . '/inc/cekirdek.php';
$ben = admin_gerekli();

$hatalar = [];
$v = [
    'kutuphane_adi' => ayar('kutuphane_adi'),
    'odunc_suresi'  => ayar('odunc_suresi', '15'),
    'kitap_siniri'  => ayar('kitap_siniri', '3'),
    'uzatma_gunu'   => ayar('uzatma_gunu', '7'),
    'gecikme_cezasi'=> number_format((float)ayar('gecikme_cezasi', '0'), 2, ',', ''),
];

if (post_mu()) {
    $yeni = [
        'kutuphane_adi' => metin_al('kutuphane_adi', 'Kütüphane adı', 80, true, $hatalar),
        'odunc_suresi'  => sayi_al('odunc_suresi', 'Ödünç süresi', 1, 365, true, $hatalar),
        'kitap_siniri'  => sayi_al('kitap_siniri', 'Kişi başı kitap sınırı', 1, 50, true, $hatalar),
        'uzatma_gunu'   => sayi_al('uzatma_gunu', 'Uzatma süresi', 1, 90, true, $hatalar),
        'gecikme_cezasi'=> ondalik_al('gecikme_cezasi', 'Günlük gecikme cezası', 0, 1000, $hatalar),
    ];
    if (!$hatalar) {
        $degisen = [];
        $yeni['gecikme_cezasi'] = number_format((float)$yeni['gecikme_cezasi'], 2, '.', '');
        $v['gecikme_cezasi'] = number_format((float)ayar('gecikme_cezasi', '0'), 2, '.', '');
        foreach ($yeni as $anahtar => $deger) {
            if ((string)$deger !== (string)$v[$anahtar]) {
                $degisen[] = "$anahtar: {$v[$anahtar]} → $deger";
            }
            sorgu('INSERT INTO ayarlar (anahtar, deger) VALUES (?, ?) ON DUPLICATE KEY UPDATE deger = VALUES(deger)', [$anahtar, (string)$deger]);
        }
        if ($degisen) {
            gunluge('Ayar', implode(' · ', $degisen));
        }
        bildir('basari', 'Ayarlar kaydedildi.');
        yonlendir('ayarlar.php');
    }
    $v = array_merge($v, array_map(fn($x) => (string)$x, $yeni));
}

$istatistik = sorgu("SELECT
    (SELECT COUNT(*) FROM kitaplar) AS kitap, (SELECT COUNT(*) FROM kitaplar WHERE silindi = 1) AS silinen_kitap,
    (SELECT COUNT(*) FROM uyeler) AS uye, (SELECT COUNT(*) FROM odunc) AS odunc,
    (SELECT COUNT(*) FROM gunluk) AS gunluk, (SELECT COUNT(*) FROM kullanicilar) AS kullanici")->fetch();

$baslik = 'Ayarlar';
$aciklama = 'Ödünç kuralları ve kütüphane bilgileri. Yalnızca yöneticiler görebilir.';
require __DIR__ . '/inc/ust.php';
?>
<form method="post" class="kart form" novalidate>
    <?= csrf_alani() ?>
    <h2>Genel</h2>
    <div class="izgara-2">
        <label class="tam">Kütüphanenin adı
            <input type="text" name="kutuphane_adi" maxlength="80" required value="<?= eski($v, 'kutuphane_adi') ?>">
            <small class="soluk">Menüde ve sayfa başlıklarında görünür.</small>
            <?= hata_yaz($hatalar, 'kutuphane_adi') ?>
        </label>
        <label>Ödünç süresi (gün)
            <input type="number" name="odunc_suresi" min="1" max="365" required value="<?= eski($v, 'odunc_suresi') ?>">
            <small class="soluk">Kitap verilirken önerilen teslim süresi. Üyeye özel süre bunun yerine geçer.</small>
            <?= hata_yaz($hatalar, 'odunc_suresi') ?>
        </label>
        <label>Kişi başı kitap sınırı
            <input type="number" name="kitap_siniri" min="1" max="50" required value="<?= eski($v, 'kitap_siniri') ?>">
            <small class="soluk">Bir kişide aynı anda en fazla kaç kitap olabilir.</small>
            <?= hata_yaz($hatalar, 'kitap_siniri') ?>
        </label>
        <label>Süre uzatma (gün)
            <input type="number" name="uzatma_gunu" min="1" max="90" required value="<?= eski($v, 'uzatma_gunu') ?>">
            <small class="soluk">Geri Al sayfasındaki "+gün" düğmesi bu kadar uzatır.</small>
            <?= hata_yaz($hatalar, 'uzatma_gunu') ?>
        </label>
        <label>Günlük gecikme cezası (TL)
            <input type="text" name="gecikme_cezasi" inputmode="decimal" maxlength="10" required placeholder="ör. 1,50" value="<?= eski($v, 'gecikme_cezasi') ?>">
            <small class="soluk">Teslim günü geçen her gün için. Kitap geri alınırken hesaplanır; 0 yazılırsa ceza uygulanmaz.</small>
            <?= hata_yaz($hatalar, 'gecikme_cezasi') ?>
        </label>
    </div>
    <div class="form-alt"><button type="submit" class="dugme ana"><?= ikon('tamam') ?> Kaydet</button></div>
</form>

<section class="kart">
    <h2>Veritabanı özeti</h2>
    <div class="kartlar kucuk-kartlar">
        <div class="kart sayi"><span>Kitap kaydı</span><strong><?= (int)$istatistik['kitap'] ?></strong><small><?= (int)$istatistik['silinen_kitap'] ?> silinmiş (geçmiş için saklanıyor)</small></div>
        <div class="kart sayi"><span>Üye kaydı</span><strong><?= (int)$istatistik['uye'] ?></strong></div>
        <div class="kart sayi"><span>Ödünç hareketi</span><strong><?= (int)$istatistik['odunc'] ?></strong></div>
        <div class="kart sayi"><span>Günlük satırı</span><strong><?= (int)$istatistik['gunluk'] ?></strong></div>
        <div class="kart sayi"><span>Kullanıcı</span><strong><?= (int)$istatistik['kullanici'] ?></strong></div>
    </div>
    <p class="soluk kucuk">Yedek almak için phpMyAdmin'de <b>atabook_db</b> veritabanını seçip "Dışa aktar"ı kullanın.</p>
</section>
<?php require __DIR__ . '/inc/alt.php'; ?>
