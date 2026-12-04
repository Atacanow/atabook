<?php
require 'db.php';
$sayfa_baslik = 'Genel bakış';
$bugun = date('Y-m-d');

$stok = $db->query("SELECT COALESCE(SUM(toplam_stok),0) AS toplam, COALESCE(SUM(mevcut_stok),0) AS mevcut, COUNT(*) AS cesit FROM kitaplar")->fetch();
$oduncteSayisi = (int)$db->query("SELECT COUNT(*) FROM odunc_islemleri WHERE durum = 'oduncte'")->fetchColumn();
$uyeSayisi = (int)$db->query("SELECT COUNT(*) FROM uyeler")->fetchColumn();
$bekleyenCeza = (int)$db->query("SELECT COALESCE(SUM(gecikme_cezasi),0) FROM odunc_islemleri WHERE durum = 'iade_edildi' AND ceza_odendi = 0")->fetchColumn();

$st = $db->prepare("SELECT COUNT(*) FROM odunc_islemleri WHERE durum = 'oduncte' AND son_teslim_tarihi < ?");
$st->execute([$bugun]);
$gecikenSayisi = (int)$st->fetchColumn();

$st = $db->prepare("
    SELECT o.id, o.son_teslim_tarihi, u.ad_soyad, u.telefon, k.kitap_adi
    FROM odunc_islemleri o
    JOIN uyeler u ON o.uye_id = u.id
    JOIN kitaplar k ON o.kitap_id = k.id
    WHERE o.durum = 'oduncte' AND o.son_teslim_tarihi < ?
    ORDER BY o.son_teslim_tarihi ASC
    LIMIT 6
");
$st->execute([$bugun]);
$gecikenler = $st->fetchAll();

$st = $db->prepare("
    SELECT o.id, o.son_teslim_tarihi, u.ad_soyad, u.telefon, k.kitap_adi
    FROM odunc_islemleri o
    JOIN uyeler u ON o.uye_id = u.id
    JOIN kitaplar k ON o.kitap_id = k.id
    WHERE o.durum = 'oduncte' AND o.son_teslim_tarihi BETWEEN ? AND ?
    ORDER BY o.son_teslim_tarihi ASC
    LIMIT 6
");
$st->execute([$bugun, date('Y-m-d', strtotime('+3 days'))]);
$yaklasanlar = $st->fetchAll();

$son_islemler = $db->query("
    SELECT o.*, u.ad_soyad, k.kitap_adi
    FROM odunc_islemleri o
    JOIN uyeler u ON o.uye_id = u.id
    JOIN kitaplar k ON o.kitap_id = k.id
    ORDER BY o.id DESC
    LIMIT 6
")->fetchAll();

$populer = $db->query("
    SELECT k.id, k.kitap_adi, k.yazar, COUNT(o.id) AS adet
    FROM odunc_islemleri o
    JOIN kitaplar k ON o.kitap_id = k.id
    GROUP BY k.id, k.kitap_adi, k.yazar
    ORDER BY adet DESC, k.kitap_adi
    LIMIT 5
")->fetchAll();

// Son 30 günün ödünç / iade grafiği
$baslangic = date('Y-m-d', strtotime('-29 days'));
$gunler = [];
for ($i = 0; $i < 30; $i++) {
    $gunler[date('Y-m-d', strtotime("$baslangic +$i days"))] = ['odunc' => 0, 'iade' => 0];
}
$st = $db->prepare("SELECT verilis_tarihi AS g, COUNT(*) AS n FROM odunc_islemleri WHERE verilis_tarihi >= ? GROUP BY verilis_tarihi");
$st->execute([$baslangic]);
foreach ($st as $r) if (isset($gunler[$r['g']])) $gunler[$r['g']]['odunc'] = (int)$r['n'];
$st = $db->prepare("SELECT iade_tarihi AS g, COUNT(*) AS n FROM odunc_islemleri WHERE iade_tarihi >= ? GROUP BY iade_tarihi");
$st->execute([$baslangic]);
foreach ($st as $r) if (isset($gunler[$r['g']])) $gunler[$r['g']]['iade'] = (int)$r['n'];
$grafik_veri = [
    'etiketler' => array_map(fn($g) => date('d.m', strtotime($g)), array_keys($gunler)),
    'odunc'     => array_column($gunler, 'odunc'),
    'iade'      => array_column($gunler, 'iade'),
];
$grafik = true;

$saat = (int)date('H');
$selam = $saat < 12 ? 'Günaydın' : ($saat < 18 ? 'İyi günler' : 'İyi akşamlar');
$ad = explode(' ', aktif_yonetici()['ad_soyad'] ?? '')[0];

require 'header.php';
?>

<div class="sayfa-baslik">
    <div>
        <h1><?= e($selam) ?><?= $ad !== '' ? ', ' . e($ad) : '' ?></h1>
        <p><?= date('d.m.Y') ?> itibarıyla stok ve ödünç durumu.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="kitaplar.php#kitap_adi" class="btn btn-outline-primary"><i class="bi bi-journal-plus me-1"></i> Kitap ekle</a>
        <a href="odunc.php" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Ödünç ver</a>
    </div>
</div>

<section class="ozet mb-4" aria-label="Özet">
    <div>
        <div class="etiket"><i class="bi bi-collection"></i> Toplam nüsha</div>
        <div class="rakam numara"><?= (int)$stok['toplam'] ?></div>
        <div class="dip"><?= (int)$stok['cesit'] ?> farklı başlık</div>
    </div>
    <div>
        <div class="etiket"><i class="bi bi-bookshelf"></i> Rafta</div>
        <div class="rakam numara"><?= (int)$stok['mevcut'] ?></div>
        <div class="dip"><?= $stok['toplam'] > 0 ? round($stok['mevcut'] / $stok['toplam'] * 100) : 0 ?>% doluluk</div>
    </div>
    <div>
        <div class="etiket"><i class="bi bi-arrow-up-right"></i> Ödünçte</div>
        <div class="rakam numara"><?= $oduncteSayisi ?></div>
        <div class="dip"><a href="odunc.php?filtre=oduncte">Listele</a></div>
    </div>
    <div>
        <div class="etiket"><i class="bi bi-alarm"></i> Süresi geçen</div>
        <div class="rakam numara <?= $gecikenSayisi > 0 ? 'kritik' : '' ?>"><?= $gecikenSayisi ?></div>
        <div class="dip"><a href="odunc.php?filtre=geciken">Gecikenler</a></div>
    </div>
    <div>
        <div class="etiket"><i class="bi bi-cash-coin"></i> Tahsil bekleyen</div>
        <div class="rakam numara <?= $bekleyenCeza > 0 ? 'uyari' : '' ?>"><?= para($bekleyenCeza) ?></div>
        <div class="dip"><a href="odunc.php?filtre=ceza">Cezalar</a></div>
    </div>
    <div>
        <div class="etiket"><i class="bi bi-people"></i> Kayıtlı üye</div>
        <div class="rakam numara"><?= $uyeSayisi ?></div>
        <div class="dip"><a href="uyeler.php">Üyeler</a></div>
    </div>
</section>

<div class="row g-4 mb-4">
    <div class="col-xl-8">
        <div class="panel h-100">
            <div class="panel-baslik">
                <h2>Son 30 gün</h2>
                <span class="small text-muted">Günlük ödünç ve iade sayısı</span>
            </div>
            <div class="grafik-kutu"><canvas id="hareketGrafik" aria-label="Son 30 günün ödünç ve iade grafiği" role="img"></canvas></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="panel h-100">
            <div class="panel-baslik">
                <h2>En çok okunanlar</h2>
            </div>
            <?php if (empty($populer)): ?>
                <div class="bos"><i class="bi bi-bar-chart"></i>Henüz ödünç verilmiş kitap yok.</div>
            <?php else: $maks = max(array_column($populer, 'adet')); ?>
                <ol class="populer">
                    <?php foreach ($populer as $p): ?>
                        <li>
                            <div class="d-flex justify-content-between gap-2">
                                <span class="fw-semibold text-truncate"><?= e($p['kitap_adi']) ?></span>
                                <span class="numara text-muted"><?= (int)$p['adet'] ?></span>
                            </div>
                            <div class="alt-yazi"><?= e($p['yazar']) ?></div>
                            <div class="populer-cubuk"><span style="width: <?= round($p['adet'] / $maks * 100) ?>%"></span></div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-6">
        <div class="panel h-100">
            <div class="panel-baslik">
                <h2>Süresi geçen iadeler</h2>
                <a href="odunc.php?filtre=geciken" class="small">Tümünü gör</a>
            </div>
            <?php if (empty($gecikenler)): ?>
                <div class="bos"><i class="bi bi-check2-circle"></i>Süresi geçen iade yok.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr><th>Üye</th><th>Kitap</th><th>Gecikme</th><th class="text-end">Ceza</th><th></th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($gecikenler as $g):
                            $gun = gecikme_gun($g['son_teslim_tarihi']);
                            $wa = whatsapp_link($g['telefon'], "Merhaba {$g['ad_soyad']}, kütüphaneden aldığınız \"{$g['kitap_adi']}\" kitabının teslim süresi {$gun} gün geçti. Lütfen en kısa sürede iade ediniz. Güncel gecikme cezası: " . ($gun * GUNLUK_CEZA) . " TL. — AtaBook");
                        ?>
                            <tr>
                                <td class="fw-semibold">
                                    <?= e($g['ad_soyad']) ?>
                                    <?php if ($g['telefon']): ?><span class="alt-yazi"><?= e($g['telefon']) ?></span><?php endif; ?>
                                </td>
                                <td><?= e($g['kitap_adi']) ?></td>
                                <td><span class="durum durum-late"><?= $gun ?> gün</span></td>
                                <td class="text-end fw-semibold numara"><?= para($gun * GUNLUK_CEZA) ?></td>
                                <td class="text-end">
                                    <?php if ($wa): ?>
                                        <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success" title="WhatsApp ile hatırlat" aria-label="WhatsApp ile hatırlat"><i class="bi bi-whatsapp"></i></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-xl-6">
        <div class="panel h-100">
            <div class="panel-baslik">
                <h2>Teslimi yaklaşanlar</h2>
                <span class="small text-muted">Önümüzdeki 3 gün</span>
            </div>
            <?php if (empty($yaklasanlar)): ?>
                <div class="bos"><i class="bi bi-calendar-check"></i>Önümüzdeki 3 günde teslimi gelen kitap yok.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr><th>Üye</th><th>Kitap</th><th>Teslim</th><th></th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($yaklasanlar as $y):
                            $kalan = kalan_gun($y['son_teslim_tarihi']);
                            $wa = whatsapp_link($y['telefon'], "Merhaba {$y['ad_soyad']}, kütüphaneden aldığınız \"{$y['kitap_adi']}\" kitabının son teslim tarihi " . tarih($y['son_teslim_tarihi']) . ". Hatırlatmak istedik. — AtaBook");
                        ?>
                            <tr>
                                <td class="fw-semibold"><?= e($y['ad_soyad']) ?></td>
                                <td><?= e($y['kitap_adi']) ?></td>
                                <td><span class="durum durum-warn"><?= $kalan === 0 ? 'Bugün' : ($kalan === 1 ? 'Yarın' : "$kalan gün") ?></span></td>
                                <td class="text-end">
                                    <?php if ($wa): ?>
                                        <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success" title="WhatsApp ile hatırlat" aria-label="WhatsApp ile hatırlat"><i class="bi bi-whatsapp"></i></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-12">
        <div class="panel">
            <div class="panel-baslik">
                <h2>Son hareketler</h2>
                <a href="odunc.php" class="small">Tüm kayıtlar</a>
            </div>
            <?php if (empty($son_islemler)): ?>
                <div class="bos"><i class="bi bi-journal-plus"></i>Henüz ödünç kaydı yok. İlk kaydı “Ödünç ver” ile oluşturun.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr><th>Üye</th><th>Kitap</th><th>Veriliş</th><th>Son teslim</th><th>Durum</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($son_islemler as $s): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($s['ad_soyad']) ?></td>
                                <td><?= e($s['kitap_adi']) ?></td>
                                <td class="numara"><?= tarih($s['verilis_tarihi']) ?></td>
                                <td class="numara"><?= tarih($s['son_teslim_tarihi']) ?></td>
                                <td>
                                    <?php if ($s['durum'] === 'oduncte'): ?>
                                        <?php if (gecikme_gun($s['son_teslim_tarihi']) > 0): ?>
                                            <span class="durum durum-late">Gecikti</span>
                                        <?php else: ?>
                                            <span class="durum durum-warn">Ödünçte</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="durum durum-ok">İade edildi</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script type="application/json" id="grafikVeri"><?= json_encode($grafik_veri, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>

<?php require 'footer.php'; ?>
