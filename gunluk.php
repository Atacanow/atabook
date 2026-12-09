<?php
require __DIR__ . '/inc/cekirdek.php';
$ben = admin_gerekli();

$turler = sorgu('SELECT DISTINCT tur FROM gunluk ORDER BY tur')->fetchAll(PDO::FETCH_COLUMN);
$tur = in_array(get_str('tur', 30), $turler, true) ? get_str('tur', 30) : '';
$kisi = get_int('kisi');
$q = get_str('q');
$bas = get_str('bas', 10);
$bit = get_str('bit', 10);
if (!tarih_gecerli($bas)) $bas = date('Y-m-d', strtotime('-7 days'));
if (!tarih_gecerli($bit)) $bit = date('Y-m-d');
if ($bas > $bit) [$bas, $bit] = [$bit, $bas];

$p = [$bas . ' 00:00:00', $bit . ' 23:59:59'];
$kosul = ['g.zaman BETWEEN ? AND ?'];
if ($tur !== '') {
    $kosul[] = 'g.tur = ?';
    $p[] = $tur;
}
if ($kisi) {
    $kosul[] = 'g.kullanici_id = ?';
    $p[] = $kisi;
}
if ($q !== '') {
    $kosul[] = 'g.aciklama LIKE ?';
    $p[] = '%' . addcslashes($q, '%_\\') . '%';
}
$from = 'FROM gunluk g LEFT JOIN kullanicilar k ON k.id = g.kullanici_id WHERE ' . implode(' AND ', $kosul);

if (get_str('disa', 5) === 'csv') {
    $st = sorgu("SELECT g.zaman, COALESCE(k.ad_soyad, '-') AS kisi, g.tur, g.aciklama, g.ip $from ORDER BY g.id DESC LIMIT 20000", $p);
    csv_gonder('islem_gunlugu_' . date('Y-m-d'), ['Zaman', 'Kim', 'Tür', 'Açıklama', 'IP'],
        (function () use ($st) { foreach ($st as $r) { $r['zaman'] = date('d.m.Y H:i', strtotime($r['zaman'])); yield array_values($r); } })());
}

$toplam = (int)sorgu("SELECT COUNT(*) $from", $p)->fetchColumn();
[$sayfa, $sonSayfa, $atla] = sayfala($toplam);
$satirlar = sorgu("SELECT g.*, k.ad_soyad $from ORDER BY g.id DESC LIMIT " . SAYFA_BOYUTU . " OFFSET $atla", $p)->fetchAll();
$kisiler = sorgu('SELECT id, ad_soyad FROM kullanicilar ORDER BY ad_soyad')->fetchAll();

$renkler = ['Ödünç' => 'mavi', 'Geri alma' => 'yesil', 'Güvenlik' => 'kirmizi', 'Kitap' => 'mor', 'Üye' => 'turuncu', 'Kullanıcı' => 'mor'];
$baslik = 'İşlem Günlüğü';
$aciklama = 'Sistemde yapılan her işlem, kimin yaptığı ve saatiyle.';
$ustDugmeler = '<a class="dugme" href="?' . e(http_build_query(array_merge($_GET, ['disa' => 'csv']))) . '">' . ikon('indir') . ' Excel (CSV)</a>';
require __DIR__ . '/inc/ust.php';
?>
<form method="get" class="suzgec kart">
    <label class="arama"><?= ikon('ara') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Açıklamada ara"></label>
    <select name="tur" aria-label="Tür">
        <option value="">Tüm türler</option>
        <?php foreach ($turler as $t): ?><option value="<?= e($t) ?>" <?= $tur === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
    </select>
    <select name="kisi" aria-label="Kim">
        <option value="">Herkes</option>
        <?php foreach ($kisiler as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $kisi === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['ad_soyad']) ?></option><?php endforeach; ?>
    </select>
    <label>Başlangıç <input type="date" name="bas" value="<?= e($bas) ?>"></label>
    <label>Bitiş <input type="date" name="bit" value="<?= e($bit) ?>"></label>
    <button class="dugme" type="submit">Göster</button>
</form>
<section class="kart">
    <div class="kart-baslik"><h2><?= $toplam ?> işlem</h2></div>
    <?php if (!$satirlar): ?>
        <p class="bos">Bu aralıkta işlem yok.</p>
    <?php else: ?>
    <div class="tablo-kap"><table class="tablo">
        <thead><tr><th>Zaman</th><th>Kim</th><th>Tür</th><th>Açıklama</th></tr></thead>
        <tbody>
        <?php foreach ($satirlar as $g): ?>
            <tr>
                <td class="nowrap"><?= e(tarih_yaz($g['zaman'], true)) ?></td>
                <td><?= e($g['ad_soyad'] ?? '-') ?></td>
                <td><span class="etiket <?= e($renkler[$g['tur']] ?? 'gri') ?>"><?= e($g['tur']) ?></span></td>
                <td><?= e($g['aciklama']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?= sayfa_baglantilari($sayfa, $sonSayfa) ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/inc/alt.php'; ?>
