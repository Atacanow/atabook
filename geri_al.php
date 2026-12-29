<?php
require __DIR__ . '/inc/cekirdek.php';
$ben = giris_gerekli();
$uzatma = (int)ayar('uzatma_gunu', '7');

function aktif_odunc(int $id): ?array
{
    $o = sorgu('SELECT o.*, k.ad AS kitap, k.kitap_no, u.ad_soyad FROM odunc o
        JOIN kitaplar k ON k.id = o.kitap_id JOIN uyeler u ON u.id = o.uye_id
        WHERE o.id = ? AND o.iade_tarihi IS NULL', [$id])->fetch();
    return $o ?: null;
}

// İşlemden sonra aynı arama, süzgeç ve sayfaya dönülür
$geriParam = array_filter(['q' => get_str('q'), 'durum' => get_str('durum', 10), 'sayfa' => get_int('sayfa')], fn($x) => $x !== '' && $x !== 0);
$geriDon = 'geri_al.php' . ($geriParam ? '?' . http_build_query($geriParam) : '');

if (post_mu()) {
    $islem = (string)($_POST['islem'] ?? '');
    $o = aktif_odunc((int)($_POST['id'] ?? 0));
    if (!$o) {
        bildir('hata', 'Bu kitap zaten geri alınmış ya da kayıt bulunamadı.');
        yonlendir($geriDon);
    }

    if ($islem === 'geri_al') {
        // Ceza geri alma anında hesaplanıp kaydedilir; sonradan günlük ücret değişse de bu tutar değişmez
        $gecikme = gecikme_gunu($o);
        $ceza = round($gecikme * gunluk_ceza(), 2);
        // iade_tarihi IS NULL koşulu, aynı kitabın iki kez geri alınmasını engeller
        $st = sorgu('UPDATE odunc SET iade_tarihi = NOW(), alan_id = ?, ceza = ? WHERE id = ? AND iade_tarihi IS NULL',
            [(int)$ben['id'], number_format($ceza, 2, '.', ''), (int)$o['id']]);
        if ($st->rowCount() === 1) {
            [$durum] = teslim_durumu($o);
            $cezaYazi = $ceza > 0 ? ' · ceza ' . para_yaz($ceza) : '';
            gunluge('Geri alma', "{$o['kitap']} (No {$o['kitap_no']}) ← {$o['ad_soyad']} · $durum$cezaYazi");
            if ($ceza > 0) {
                bildir('uyari', "\"{$o['kitap']}\" geri alındı. $gecikme gün gecikti, gecikme cezası: " . para_yaz($ceza)
                    . " ($gecikme gün × " . para_yaz(gunluk_ceza()) . '). Ödendiğinde üyenin sayfasından "Ödendi" olarak işaretleyin.');
            } else {
                bildir('basari', "\"{$o['kitap']}\" geri alındı ve rafa döndü.");
            }
        }
    } elseif ($islem === 'uzat') {
        // Gecikmiş kitapta bugünden, değilse mevcut teslim gününden itibaren uzatılır
        $taban = max(strtotime(date('Y-m-d', strtotime($o['son_teslim']))), strtotime('today'));
        $yeni = date('Y-m-d', strtotime("+$uzatma days", $taban)) . ((int)$o['saat_var'] ? date(' H:i:s', strtotime($o['son_teslim'])) : ' 00:00:00');
        sorgu('UPDATE odunc SET son_teslim = ?, uzatma_sayisi = uzatma_sayisi + 1 WHERE id = ?', [$yeni, (int)$o['id']]);
        gunluge('Teslim günü', "Uzatıldı: {$o['kitap']} · {$o['ad_soyad']} · yeni teslim " . tarih_yaz($yeni));
        bildir('basari', "\"{$o['kitap']}\" için süre $uzatma gün uzatıldı. Yeni teslim günü: " . tarih_yaz($yeni, (bool)(int)$o['saat_var']) . '.');
    } elseif ($islem === 'tarih') {
        $gun = trim((string)($_POST['gun'] ?? ''));
        if (!tarih_gecerli($gun) || $gun < date('Y-m-d', strtotime('-5 years')) || $gun > date('Y-m-d', strtotime('+1 year'))) {
            bildir('hata', 'Geçerli bir teslim günü seçin (en fazla bir yıl sonrası).');
        } else {
            sorgu('UPDATE odunc SET son_teslim = ?, saat_var = 0 WHERE id = ?', [$gun . ' 00:00:00', (int)$o['id']]);
            gunluge('Teslim günü', "Değiştirildi: {$o['kitap']} · {$o['ad_soyad']} · " . tarih_yaz($gun));
            bildir('basari', "\"{$o['kitap']}\" için teslim günü " . tarih_yaz($gun) . ' olarak değiştirildi.');
        }
    }
    yonlendir($geriDon);
}

$q = get_str('q');
$p = [];
$kosul = arama_kosulu($q, "CONCAT(k.arama, ' ', u.arama)", $p);
$sadeceGeciken = get_str('durum', 10) === 'geciken';
$from = "FROM odunc o JOIN kitaplar k ON k.id = o.kitap_id JOIN uyeler u ON u.id = o.uye_id
    WHERE o.iade_tarihi IS NULL AND $kosul" . ($sadeceGeciken ? ' AND ' . GECIKMIS_SQL : '');
$toplam = (int)sorgu("SELECT COUNT(*) $from", $p)->fetchColumn();
[$sayfa, $sonSayfa, $atla] = sayfala($toplam);
$liste = sorgu("SELECT o.*, k.ad AS kitap, k.kitap_no, k.yazar, u.ad_soyad, u.sinif, u.id AS uye_id
    $from ORDER BY o.son_teslim ASC LIMIT " . SAYFA_BOYUTU . " OFFSET $atla", $p)->fetchAll();

$baslik = 'Kitap Geri Al';
$aciklama = 'Getirilen kitabı bulun ve "Geri al"a basın. Teslim günü en yakın olanlar en üstte.'
    . (gunluk_ceza() > 0 ? ' Geciken her gün için ' . para_yaz(gunluk_ceza()) . ' ceza hesaplanır.' : '');
require __DIR__ . '/inc/ust.php';
?>
<form method="get" class="suzgec kart">
    <label class="arama"><?= ikon('ara') ?>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Kitap adı, kitap numarası ya da kişinin adı" autofocus>
    </label>
    <select name="durum" aria-label="Süzgeç">
        <option value="">Okuyucudaki tüm kitaplar</option>
        <option value="geciken" <?= $sadeceGeciken ? 'selected' : '' ?>>Yalnızca teslimi geçmiş</option>
    </select>
    <button class="dugme" type="submit">Ara</button>
    <?php if ($q !== '' || $sadeceGeciken): ?><a class="dugme hafif" href="geri_al.php">Temizle</a><?php endif; ?>
</form>

<section class="kart">
    <div class="kart-baslik"><h2>Okuyucuda <?= $toplam ?> kitap</h2></div>
    <?php if (!$liste): ?>
        <p class="bos"><?= $q !== '' ? 'Aramaya uyan ödünç kitap yok.' : ikon('tamam') . ' Şu anda okuyucuda kitap yok.' ?></p>
    <?php else: ?>
    <div class="tablo-kap"><table class="tablo">
        <thead><tr><th>Kitap</th><th>Kimde</th><th>Verildi</th><th>Teslim günü</th><th>Durum</th><th>Ceza</th><th class="sag">İşlemler</th></tr></thead>
        <tbody>
        <?php foreach ($liste as $o): [$d, $r] = teslim_durumu($o); ?>
            <tr>
                <td><strong><?= e($o['kitap']) ?></strong><small class="soluk blok">No <?= e($o['kitap_no']) ?><?= $o['yazar'] ? ' · ' . e($o['yazar']) : '' ?></small></td>
                <td><a href="uyeler.php?gecmis=<?= (int)$o['uye_id'] ?>"><?= e($o['ad_soyad']) ?></a><small class="soluk blok"><?= e($o['sinif']) ?></small></td>
                <td><?= e(tarih_yaz($o['verilis_tarihi'])) ?></td>
                <td><?= e(teslim_yazisi($o)) ?><?php if ($o['uzatma_sayisi']): ?><small class="soluk blok"><?= (int)$o['uzatma_sayisi'] ?> kez uzatıldı</small><?php endif; ?></td>
                <td><span class="etiket <?= e($r) ?>"><?= e($d) ?></span></td>
                <td><?= ceza_hucresi($o) ?></td>
                <td class="sag islemler">
                    <form method="post" class="satir-ici">
                        <?= csrf_alani() ?><input type="hidden" name="islem" value="geri_al"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                        <button class="dugme kucuk ana" type="submit"><?= ikon('al') ?> Geri al</button>
                    </form>
                    <form method="post" class="satir-ici">
                        <?= csrf_alani() ?><input type="hidden" name="islem" value="uzat"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                        <button class="dugme kucuk" type="submit" title="Teslim gününü <?= $uzatma ?> gün ileri al">+<?= $uzatma ?> gün</button>
                    </form>
                    <details class="acilir">
                        <summary class="dugme kucuk" title="Teslim gününü değiştir"><?= ikon('gunluk') ?></summary>
                        <form method="post" class="acilir-icerik">
                            <?= csrf_alani() ?><input type="hidden" name="islem" value="tarih"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                            <label>Yeni teslim günü<input type="date" name="gun" required value="<?= e(date('Y-m-d', strtotime($o['son_teslim']))) ?>"></label>
                            <button class="dugme kucuk ana" type="submit">Kaydet</button>
                        </form>
                    </details>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?= sayfa_baglantilari($sayfa, $sonSayfa) ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/inc/alt.php'; ?>
