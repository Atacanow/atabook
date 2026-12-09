<?php
require __DIR__ . '/inc/cekirdek.php';
$ben = giris_gerekli();

$sekmeler = [
    'gecikenler' => 'Teslimi geçenler',
    'oduncte'    => 'Okuyucudakiler',
    'gecmis'     => 'Ödünç geçmişi',
    'okunan'     => 'En çok okunan kitaplar',
    'okuyan'     => 'En çok okuyanlar',
    'cezalar'    => 'Gecikme cezaları',
    'stok'       => 'Stok durumu',
];
$sekme = array_key_exists(get_str('sekme', 20), $sekmeler) ? get_str('sekme', 20) : 'gecikenler';

$bas = get_str('bas', 10);
$bit = get_str('bit', 10);
if (!tarih_gecerli($bas)) $bas = date('Y-m-d', strtotime('-30 days'));
if (!tarih_gecerli($bit)) $bit = date('Y-m-d');
if ($bas > $bit) [$bas, $bit] = [$bit, $bas];
$aralik = [$bas . ' 00:00:00', $bit . ' 23:59:59'];

$odunSecim = 'SELECT o.*, k.ad AS kitap, k.kitap_no, k.yazar, u.ad_soyad, u.sinif, u.telefon, u.id AS uye_id
    FROM odunc o JOIN kitaplar k ON k.id = o.kitap_id JOIN uyeler u ON u.id = o.uye_id';

switch ($sekme) {
    case 'gecikenler':
        $satirlar = sorgu("$odunSecim WHERE " . GECIKMIS_SQL . ' ORDER BY o.son_teslim')->fetchAll();
        $sutunlar = ['Kitap No', 'Kitap', 'Kimde', 'Sınıf', 'Telefon', 'Verildi', 'Teslim günü', 'Durum'];
        break;
    case 'oduncte':
        $satirlar = sorgu("$odunSecim WHERE o.iade_tarihi IS NULL ORDER BY o.son_teslim")->fetchAll();
        $sutunlar = ['Kitap No', 'Kitap', 'Kimde', 'Sınıf', 'Telefon', 'Verildi', 'Teslim günü', 'Durum'];
        break;
    case 'gecmis':
        $satirlar = sorgu("$odunSecim WHERE o.verilis_tarihi BETWEEN ? AND ? ORDER BY o.verilis_tarihi DESC LIMIT 2000", $aralik)->fetchAll();
        $sutunlar = ['Kitap No', 'Kitap', 'Kimde', 'Sınıf', 'Telefon', 'Verildi', 'Teslim günü', 'Durum'];
        break;
    case 'okunan':
        $satirlar = sorgu('SELECT k.ad, k.yazar, COUNT(*) AS sayi, COUNT(DISTINCT o.uye_id) AS kisi
            FROM odunc o JOIN kitaplar k ON k.id = o.kitap_id
            WHERE o.verilis_tarihi BETWEEN ? AND ?
            GROUP BY k.ad, k.yazar ORDER BY sayi DESC, k.ad LIMIT 50', $aralik)->fetchAll();
        $sutunlar = ['Sıra', 'Kitap', 'Yazar', 'Kaç kez okundu', 'Kaç kişi okudu'];
        break;
    case 'cezalar':
        // Geri gelmiş ve cezası kesilmiş kayıtlar + hâlâ okuyucuda olup cezası biriken kayıtlar
        $satirlar = array_values(array_filter(
            sorgu("$odunSecim WHERE (o.iade_tarihi IS NOT NULL AND o.ceza > 0) OR " . GECIKMIS_SQL . '
                ORDER BY (o.iade_tarihi IS NOT NULL AND o.ceza_odendi = 1), o.son_teslim')->fetchAll(),
            fn($r) => ceza_tutari($r) > 0
        ));
        $sutunlar = ['Kitap No', 'Kitap', 'Kimde', 'Sınıf', 'Telefon', 'Teslim günü', 'Geri geldi', 'Gecikme (gün)', 'Ceza (TL)', 'Durum'];
        $cezaOzet = ['odenmedi' => 0.0, 'odendi' => 0.0, 'biriken' => 0.0];
        foreach ($satirlar as $r) {
            $t = ceza_tutari($r);
            $cezaOzet[!$r['iade_tarihi'] ? 'biriken' : ((int)$r['ceza_odendi'] ? 'odendi' : 'odenmedi')] += $t;
        }
        break;
    case 'stok':
        // Aynı ad ve yazardaki nüshalar tek satırda: kaç nüsha var, kaçı rafta, kaçı okuyucuda
        $satirlar = sorgu('SELECT k.ad, k.yazar, MAX(k.tur) AS tur, COUNT(*) AS nusha,
                SUM(CASE WHEN o.id IS NULL THEN 1 ELSE 0 END) AS rafta,
                GROUP_CONCAT(k.kitap_no ORDER BY CAST(k.kitap_no AS UNSIGNED), k.kitap_no SEPARATOR \', \') AS numaralar
            FROM kitaplar k LEFT JOIN odunc o ON o.kitap_id = k.id AND o.iade_tarihi IS NULL
            WHERE k.silindi = 0
            GROUP BY k.ad, k.yazar ORDER BY k.ad, k.yazar')->fetchAll();
        $sutunlar = ['Kitap', 'Yazar', 'Tür', 'Nüsha', 'Rafta', 'Okuyucuda', 'Kitap numaraları'];
        break;
    default: // okuyan
        $satirlar = sorgu('SELECT u.ad_soyad, u.sinif, u.uye_no, COUNT(*) AS sayi
            FROM odunc o JOIN uyeler u ON u.id = o.uye_id
            WHERE o.verilis_tarihi BETWEEN ? AND ?
            GROUP BY u.id, u.ad_soyad, u.sinif, u.uye_no ORDER BY sayi DESC, u.ad_soyad LIMIT 50', $aralik)->fetchAll();
        $sutunlar = ['Sıra', 'Ad soyad', 'Sınıf', 'Üye no', 'Okuduğu kitap'];
}

$odunSekmesi = in_array($sekme, ['gecikenler', 'oduncte', 'gecmis'], true);
$tarihli = in_array($sekme, ['gecmis', 'okunan', 'okuyan'], true);

if (get_str('disa', 5) === 'csv') {
    gunluge('Dışa aktarma', 'Rapor indirildi: ' . $sekmeler[$sekme]);
    $uret = function () use ($satirlar, $sekme, $odunSekmesi) {
        foreach ($satirlar as $i => $r) {
            if ($odunSekmesi) {
                yield [$r['kitap_no'], $r['kitap'], $r['ad_soyad'], $r['sinif'], $r['telefon'],
                    date('d.m.Y', strtotime($r['verilis_tarihi'])), teslim_yazisi($r), teslim_durumu($r)[0]];
            } elseif ($sekme === 'cezalar') {
                yield [$r['kitap_no'], $r['kitap'], $r['ad_soyad'], $r['sinif'], $r['telefon'], teslim_yazisi($r),
                    $r['iade_tarihi'] ? date('d.m.Y', strtotime($r['iade_tarihi'])) : '', gecikme_gunu($r),
                    number_format(ceza_tutari($r), 2, ',', ''),
                    !$r['iade_tarihi'] ? 'Biriken (kitap okuyucuda)' : ((int)$r['ceza_odendi'] ? 'Ödendi' : 'Ödenmedi')];
            } elseif ($sekme === 'stok') {
                yield [$r['ad'], $r['yazar'], $r['tur'], $r['nusha'], $r['rafta'], (int)$r['nusha'] - (int)$r['rafta'], $r['numaralar']];
            } elseif ($sekme === 'okunan') {
                yield [$i + 1, $r['ad'], $r['yazar'], $r['sayi'], $r['kisi']];
            } else {
                yield [$i + 1, $r['ad_soyad'], $r['sinif'], $r['uye_no'], $r['sayi']];
            }
        }
    };
    csv_gonder('rapor_' . $sekme . '_' . date('Y-m-d'), $sutunlar, $uret());
}

$baslik = 'Raporlar';
$aciklama = 'Kimde ne var, kim geciktirdi, en çok ne okundu.';
$ustDugmeler = '<a class="dugme" href="?' . e(http_build_query(array_merge($_GET, ['sekme' => $sekme, 'disa' => 'csv']))) . '">' . ikon('indir') . ' Excel (CSV)</a>';
require __DIR__ . '/inc/ust.php';
?>
<nav class="sekmeler">
    <?php foreach ($sekmeler as $k => $ad): ?>
        <a href="?<?= e(http_build_query(['sekme' => $k, 'bas' => $bas, 'bit' => $bit])) ?>" class="<?= $sekme === $k ? 'secili' : '' ?>"><?= e($ad) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($tarihli): ?>
<form method="get" class="suzgec kart">
    <input type="hidden" name="sekme" value="<?= e($sekme) ?>">
    <label>Başlangıç <input type="date" name="bas" value="<?= e($bas) ?>"></label>
    <label>Bitiş <input type="date" name="bit" value="<?= e($bit) ?>"></label>
    <button class="dugme" type="submit">Göster</button>
</form>
<?php endif; ?>

<section class="kart">
    <div class="kart-baslik"><h2><?= e($sekmeler[$sekme]) ?> <small class="soluk"><?= count($satirlar) ?> kayıt</small></h2></div>
    <?php if (!$satirlar): ?>
        <p class="bos"><?= $sekme === 'gecikenler' ? ikon('tamam') . ' Teslim günü geçen kitap yok.' : 'Bu rapor için kayıt yok.' ?></p>
    <?php elseif ($sekme === 'cezalar'): ?>
        <div class="kartlar kucuk-kartlar">
            <div class="kart sayi <?= $cezaOzet['odenmedi'] > 0 ? 'kirmizi' : '' ?>"><span>Ödenmemiş</span><strong><?= e(para_yaz($cezaOzet['odenmedi'])) ?></strong></div>
            <div class="kart sayi turuncu"><span>Biriken (kitap henüz gelmedi)</span><strong><?= e(para_yaz($cezaOzet['biriken'])) ?></strong></div>
            <div class="kart sayi yesil"><span>Ödenen</span><strong><?= e(para_yaz($cezaOzet['odendi'])) ?></strong></div>
        </div>
        <div class="tablo-kap"><table class="tablo">
            <thead><tr><th>Kitap</th><th>Kimde</th><th>Teslim günü</th><th>Geri geldi</th><th>Gecikme</th><th>Ceza</th></tr></thead>
            <tbody>
            <?php foreach ($satirlar as $r): ?>
                <tr>
                    <td><strong><?= e($r['kitap']) ?></strong><small class="soluk blok">No <?= e($r['kitap_no']) ?></small></td>
                    <td><a href="uyeler.php?gecmis=<?= (int)$r['uye_id'] ?>"><?= e($r['ad_soyad']) ?></a><small class="soluk blok"><?= e(trim($r['sinif'] . ' ' . $r['telefon'])) ?></small></td>
                    <td><?= e(teslim_yazisi($r)) ?></td>
                    <td><?= e(tarih_yaz($r['iade_tarihi'])) ?></td>
                    <td><?= gecikme_gunu($r) ?> gün</td>
                    <td><?= ceza_hucresi($r) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="soluk kucuk">Ceza, kitap geri alınırken "gecikme günü × günlük ücret" olarak hesaplanır (şu an <?= e(para_yaz(gunluk_ceza())) ?>/gün, Ayarlar'dan değişir). Ödeme, üyenin sayfasından işaretlenir.</p>
    <?php elseif ($sekme === 'stok'): ?>
        <div class="tablo-kap"><table class="tablo">
            <thead><tr><th>Kitap</th><th>Tür</th><th>Nüsha</th><th>Rafta</th><th>Okuyucuda</th><th>Kitap numaraları</th></tr></thead>
            <tbody>
            <?php foreach ($satirlar as $r): $okuyucuda = (int)$r['nusha'] - (int)$r['rafta']; ?>
                <tr>
                    <td><strong><?= e($r['ad']) ?></strong><small class="soluk blok"><?= e($r['yazar'] ?: '-') ?></small></td>
                    <td><?= e($r['tur'] ?: '-') ?></td>
                    <td class="kalin"><?= (int)$r['nusha'] ?></td>
                    <td><span class="etiket <?= (int)$r['rafta'] > 0 ? 'yesil' : 'kirmizi' ?>"><?= (int)$r['rafta'] ?></span></td>
                    <td><?= $okuyucuda > 0 ? '<span class="etiket mavi">' . $okuyucuda . '</span>' : '<span class="soluk">0</span>' ?></td>
                    <td class="kucuk"><?= e($r['numaralar']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="soluk kucuk">Rafta hiç nüshası kalmayan kitaplar kırmızı görünür. Nüsha eklemek için Kitaplar → Yeni kitap → "Kaç nüsha?".</p>
    <?php elseif ($odunSekmesi): ?>
        <div class="tablo-kap"><table class="tablo">
            <thead><tr><th>Kitap</th><th>Kimde</th><th>Telefon</th><th>Verildi</th><th>Teslim günü</th><th>Durum</th></tr></thead>
            <tbody>
            <?php foreach ($satirlar as $r): [$d, $renk] = teslim_durumu($r); ?>
                <tr>
                    <td><strong><?= e($r['kitap']) ?></strong><small class="soluk blok">No <?= e($r['kitap_no']) ?></small></td>
                    <td><a href="uyeler.php?gecmis=<?= (int)$r['uye_id'] ?>"><?= e($r['ad_soyad']) ?></a><small class="soluk blok"><?= e($r['sinif']) ?></small></td>
                    <td><?= e($r['telefon'] ?: '-') ?></td>
                    <td><?= e(tarih_yaz($r['verilis_tarihi'])) ?></td>
                    <td><?= e(teslim_yazisi($r)) ?></td>
                    <td><span class="etiket <?= e($renk) ?>"><?= e($d) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php else: $enCok = max(array_map(fn($r) => (int)$r['sayi'], $satirlar)); ?>
        <ol class="siralama">
            <?php foreach ($satirlar as $r): ?>
                <li>
                    <div class="siralama-yazi">
                        <?php if ($sekme === 'okunan'): ?>
                            <strong><?= e($r['ad']) ?></strong><small class="soluk"><?= e($r['yazar'] ?: '') ?> · <?= (int)$r['kisi'] ?> kişi</small>
                        <?php else: ?>
                            <strong><?= e($r['ad_soyad']) ?></strong><small class="soluk"><?= e($r['sinif'] ?: '') ?> · Üye no <?= (int)$r['uye_no'] ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="cubuk"><span data-oran="<?= round((int)$r['sayi'] / $enCok * 100) ?>"></span></div>
                    <b><?= (int)$r['sayi'] ?></b>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/inc/alt.php'; ?>
