<?php
require __DIR__ . '/inc/cekirdek.php';
$ben = giris_gerekli();

$say = sorgu("
    SELECT
      (SELECT COUNT(*) FROM kitaplar WHERE silindi = 0) AS kitap,
      (SELECT COUNT(*) FROM odunc o WHERE o.iade_tarihi IS NULL) AS okuyucuda,
      (SELECT COUNT(*) FROM odunc o WHERE " . GECIKMIS_SQL . ") AS geciken,
      (SELECT COUNT(*) FROM uyeler WHERE silindi = 0) AS uye,
      (SELECT COUNT(*) FROM odunc WHERE DATE(verilis_tarihi) = CURDATE()) AS bugun_verilen,
      (SELECT COUNT(*) FROM odunc WHERE DATE(iade_tarihi) = CURDATE()) AS bugun_gelen
")->fetch();
$say['rafta'] = (int)$say['kitap'] - (int)$say['okuyucuda'];

$gecikenler = sorgu("
    SELECT o.id, o.son_teslim, o.saat_var, o.iade_tarihi, k.ad AS kitap, k.kitap_no, u.ad_soyad, u.sinif, u.telefon, u.id AS uye_id
    FROM odunc o
    JOIN kitaplar k ON k.id = o.kitap_id
    JOIN uyeler u ON u.id = o.uye_id
    WHERE " . GECIKMIS_SQL . "
    ORDER BY o.son_teslim ASC
    LIMIT 8
")->fetchAll();

$sonIslemler = sorgu("
    SELECT o.verilis_tarihi, o.iade_tarihi, k.ad AS kitap, u.ad_soyad,
           GREATEST(o.verilis_tarihi, COALESCE(o.iade_tarihi, o.verilis_tarihi)) AS zaman
    FROM odunc o
    JOIN kitaplar k ON k.id = o.kitap_id
    JOIN uyeler u ON u.id = o.uye_id
    ORDER BY zaman DESC
    LIMIT 6
")->fetchAll();

$saat = (int)date('G');
$selam = $saat < 12 ? 'Günaydın' : ($saat < 18 ? 'İyi günler' : 'İyi akşamlar');
$baslik = $selam . ', ' . explode(' ', $ben['ad_soyad'])[0];
$aciklama = tarih_yaz(date('Y-m-d')) . ' · Ne yapmak istiyorsunuz?';
require __DIR__ . '/inc/ust.php';
?>
<section class="hizli-islemler">
    <a href="kitap_ver.php" class="hizli mavi"><?= ikon('ver') ?><strong>Kitap Ver</strong><small>Birine kitap ödünç ver</small></a>
    <a href="geri_al.php" class="hizli yesil"><?= ikon('al') ?><strong>Kitap Geri Al</strong><small>Getirilen kitabı rafa koy</small></a>
    <a href="kitaplar.php" class="hizli mor"><?= ikon('kitap') ?><strong>Kitaplar</strong><small>Ara, ekle, düzenle</small></a>
    <a href="uyeler.php?yeni=1" class="hizli turuncu"><?= ikon('uye') ?><strong>Yeni Üye</strong><small>Kitap alacak kişiyi kaydet</small></a>
</section>

<section class="kartlar">
    <div class="kart sayi"><span>Toplam kitap</span><strong><?= (int)$say['kitap'] ?></strong></div>
    <div class="kart sayi yesil"><span>Rafta</span><strong><?= (int)$say['rafta'] ?></strong></div>
    <div class="kart sayi mavi"><span>Okuyucuda</span><strong><?= (int)$say['okuyucuda'] ?></strong></div>
    <a class="kart sayi <?= $say['geciken'] > 0 ? 'kirmizi' : '' ?>" href="raporlar.php?sekme=gecikenler"><span>Teslimi geçmiş</span><strong><?= (int)$say['geciken'] ?></strong></a>
    <div class="kart sayi"><span>Üye</span><strong><?= (int)$say['uye'] ?></strong></div>
</section>

<?php if ((int)$say['kitap'] === 0): ?>
    <div class="kart bos-durum">
        <?= ikon('kitap', 'ikon buyuk') ?>
        <h2>Henüz kitap eklenmedi</h2>
        <p>Başlamak için önce kitaplarınızı, sonra kitap alacak üyeleri ekleyin.</p>
        <div class="dugmeler">
            <a href="kitaplar.php?yeni=1" class="dugme ana"><?= ikon('ekle') ?> İlk kitabı ekle</a>
            <a href="uyeler.php?yeni=1" class="dugme"><?= ikon('uye') ?> Üye ekle</a>
        </div>
    </div>
<?php endif; ?>

<div class="iki-sutun">
    <section class="kart">
        <div class="kart-baslik">
            <h2><?= ikon('uyari') ?> Teslim günü geçenler</h2>
            <?php if ($say['geciken'] > count($gecikenler)): ?><a href="raporlar.php?sekme=gecikenler">Tümü (<?= (int)$say['geciken'] ?>)</a><?php endif; ?>
        </div>
        <?php if (!$gecikenler): ?>
            <p class="bos"><?= ikon('tamam') ?> Teslim günü geçen kitap yok.</p>
        <?php else: ?>
            <div class="tablo-kap"><table class="tablo">
                <thead><tr><th>Kitap</th><th>Kimde</th><th>Teslim günü</th><th>Durum</th></tr></thead>
                <tbody>
                <?php foreach ($gecikenler as $g): [$d, $renk] = teslim_durumu($g); ?>
                    <tr>
                        <td><strong><?= e($g['kitap']) ?></strong><small class="soluk blok">No: <?= e($g['kitap_no']) ?></small></td>
                        <td><a href="uyeler.php?gecmis=<?= (int)$g['uye_id'] ?>"><?= e($g['ad_soyad']) ?></a><small class="soluk blok"><?= e(trim($g['sinif'] . ' ' . $g['telefon'])) ?></small></td>
                        <td><?= e(teslim_yazisi($g)) ?></td>
                        <td><span class="etiket <?= e($renk) ?>"><?= e($d) ?></span><?php if (($c = ceza_tutari($g)) > 0): ?><small class="soluk blok"><?= e(para_yaz($c)) ?> ceza birikti</small><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <section class="kart">
        <div class="kart-baslik"><h2><?= ikon('saat') ?> Son hareketler</h2>
            <span class="soluk kucuk">Bugün <?= (int)$say['bugun_verilen'] ?> verildi, <?= (int)$say['bugun_gelen'] ?> geri geldi</span></div>
        <?php if (!$sonIslemler): ?>
            <p class="bos">Henüz ödünç işlemi yapılmadı.</p>
        <?php else: ?>
            <ul class="akis">
                <?php foreach ($sonIslemler as $s): $iade = $s['iade_tarihi'] !== null; ?>
                    <li>
                        <span class="nokta <?= $iade ? 'yesil' : 'mavi' ?>"></span>
                        <div>
                            <strong><?= e($s['kitap']) ?></strong>
                            <small><?= e($s['ad_soyad']) ?> · <?= $iade ? 'geri getirdi' : 'aldı' ?> · <?= e(tarih_yaz($s['zaman'], true)) ?></small>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/inc/alt.php'; ?>
