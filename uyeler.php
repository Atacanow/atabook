<?php
require __DIR__ . '/inc/cekirdek.php';
$ben = giris_gerekli();

function uye_bul(int $id): ?array
{
    $u = sorgu('SELECT * FROM uyeler WHERE id = ? AND silindi = 0', [$id])->fetch();
    return $u ?: null;
}

function siradaki_uye_no(): int
{
    return (int)sorgu('SELECT COALESCE(MAX(uye_no), 0) + 1 FROM uyeler')->fetchColumn();
}

// ================= İŞLEMLER (POST) =================
$hatalar = [];
$v = [];
if (post_mu()) {
    $islem = (string)($_POST['islem'] ?? '');

    if ($islem === 'sil') {
        admin_gerekli();
        $id = (int)($_POST['id'] ?? 0);
        $u = uye_bul($id);
        if (!$u) {
            bildir('hata', 'Üye bulunamadı.');
            yonlendir('uyeler.php');
        }
        $aktif = (int)sorgu('SELECT COUNT(*) FROM odunc WHERE uye_id = ? AND iade_tarihi IS NULL', [$id])->fetchColumn();
        if ($aktif > 0) {
            bildir('hata', "{$u['ad_soyad']} adlı üyede $aktif kitap var. Önce kitaplar geri alınmalı.");
            yonlendir('uyeler.php');
        }
        $gecmis = (int)sorgu('SELECT COUNT(*) FROM odunc WHERE uye_id = ?', [$id])->fetchColumn();
        if ($gecmis > 0) {
            sorgu('UPDATE uyeler SET silindi = 1 WHERE id = ?', [$id]);
        } else {
            sorgu('DELETE FROM uyeler WHERE id = ?', [$id]);
        }
        gunluge('Üye', "Silindi: {$u['ad_soyad']} (Üye no {$u['uye_no']})");
        bildir('basari', $u['ad_soyad'] . ' silindi.');
        yonlendir('uyeler.php');
    }

    // ---------- GECİKME CEZASI ÖDENDİ ----------
    if ($islem === 'ceza_ode') {
        $o = sorgu('SELECT o.*, k.ad AS kitap, u.ad_soyad FROM odunc o JOIN kitaplar k ON k.id = o.kitap_id JOIN uyeler u ON u.id = o.uye_id
            WHERE o.id = ?', [(int)($_POST['id'] ?? 0)])->fetch();
        if (!$o) {
            bildir('hata', 'Kayıt bulunamadı.');
            yonlendir('uyeler.php');
        }
        // Yalnızca geri gelmiş ve ödenmemiş cezası olan kayıt; iki kez basılırsa ikincisi bir şey değiştirmez
        $st = sorgu('UPDATE odunc SET ceza_odendi = 1 WHERE id = ? AND iade_tarihi IS NOT NULL AND ceza > 0 AND ceza_odendi = 0', [(int)$o['id']]);
        if ($st->rowCount() === 1) {
            gunluge('Ceza', "Ödendi: {$o['ad_soyad']} · {$o['kitap']} · " . para_yaz((float)$o['ceza']));
            bildir('basari', para_yaz((float)$o['ceza']) . " gecikme cezası ödendi olarak işaretlendi.");
        }
        yonlendir('uyeler.php?gecmis=' . (int)$o['uye_id']);
    }

    if ($islem === 'kaydet') {
        $id = (int)($_POST['id'] ?? 0);
        $eski = $id ? uye_bul($id) : null;
        if ($id && !$eski) {
            bildir('hata', 'Üye bulunamadı.');
            yonlendir('uyeler.php');
        }
        $v['ad_soyad'] = metin_al('ad_soyad', 'Ad soyad', 100, true, $hatalar, '/^[\p{L} .\'-]{2,}$/u', 'Ad soyad yalnızca harflerden oluşmalı.');
        $telHam = metin_al('telefon', 'Telefon', 20, false, $hatalar, '/^[0-9 +()\-]+$/', 'Telefon yalnızca rakam içerebilir.');
        $tel = preg_replace('/\D/', '', $telHam) ?? '';
        if ($tel !== '' && !isset($hatalar['telefon']) && (strlen($tel) < 10 || strlen($tel) > 13)) {
            $hatalar['telefon'] = 'Telefon 10-13 rakam olmalı (ör. 0532 123 45 67).';
        }
        $v['telefon'] = $telHam;
        $v['sinif'] = metin_al('sinif', 'Sınıf / görev', 30, false, $hatalar);
        $v['notlar'] = metin_al('notlar', 'Not', 500, false, $hatalar);
        $v['uye_no'] = sayi_al('uye_no', 'Üye numarası', 1, 999999999, false, $hatalar);
        $v['odunc_suresi'] = sayi_al('odunc_suresi', 'Ödünç süresi', 0, 365, false, $hatalar) ?? 0;

        $no = $v['uye_no'] ?? ($eski['uye_no'] ?? siradaki_uye_no());
        if (!$hatalar) {
            $cakisan = sorgu('SELECT ad_soyad FROM uyeler WHERE uye_no = ? AND id <> ?', [$no, $id])->fetchColumn();
            if ($cakisan !== false) {
                $hatalar['uye_no'] = "Bu numara zaten $cakisan için kullanılıyor.";
            }
        }
        if (!$hatalar) {
            $arama = sadelestir($v['ad_soyad'] . ' ' . $v['sinif'] . ' ' . $no . ' ' . $tel);
            try {
                if ($id) {
                    sorgu('UPDATE uyeler SET uye_no=?, ad_soyad=?, telefon=?, sinif=?, notlar=?, odunc_suresi=?, arama=? WHERE id=?',
                        [$no, $v['ad_soyad'], $telHam, $v['sinif'], $v['notlar'], $v['odunc_suresi'], $arama, $id]);
                    gunluge('Üye', "Düzenlendi: {$v['ad_soyad']} (Üye no $no)");
                    bildir('basari', $v['ad_soyad'] . ' güncellendi.');
                } else {
                    sorgu('INSERT INTO uyeler (uye_no, ad_soyad, telefon, sinif, notlar, odunc_suresi, arama) VALUES (?,?,?,?,?,?,?)',
                        [$no, $v['ad_soyad'], $telHam, $v['sinif'], $v['notlar'], $v['odunc_suresi'], $arama]);
                    gunluge('Üye', "Eklendi: {$v['ad_soyad']} (Üye no $no)");
                    bildir('basari', "{$v['ad_soyad']} kaydedildi (Üye no $no).");
                }
                yonlendir(isset($_POST['tekrar']) ? 'uyeler.php?yeni=1' : 'uyeler.php');
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '23000') {
                    throw $ex;
                }
                $hatalar['uye_no'] = 'Bu üye numarası başka bir üyede kullanılıyor.';
            }
        }
        $v['id'] = $id;
    }
}

// ================= GÖRÜNÜM =================
$mod = 'liste';
if ($hatalar) {
    $mod = 'form';
} elseif (isset($_GET['yeni'])) {
    $mod = 'form';
} elseif ($id = get_int('duzenle')) {
    $v = uye_bul($id) ?? yonlendir('uyeler.php');
    $mod = 'form';
} elseif ($id = get_int('gecmis')) {
    $uye = sorgu('SELECT * FROM uyeler WHERE id = ?', [$id])->fetch() ?: yonlendir('uyeler.php');
    $hareketler = sorgu('SELECT o.*, k.ad AS kitap, k.kitap_no, k.yazar FROM odunc o JOIN kitaplar k ON k.id = o.kitap_id
        WHERE o.uye_id = ? ORDER BY (o.iade_tarihi IS NULL) DESC, o.verilis_tarihi DESC', [$id])->fetchAll();
    $mod = 'gecmis';
}

if ($mod === 'liste') {
    $q = get_str('q');
    $sadeceKitapli = get_str('durum', 10) === 'kitapli';
    $param = [];
    $kosul = 'u.silindi = 0 AND ' . arama_kosulu($q, 'u.arama', $param);
    $ozet = "SELECT u.*,
        (SELECT COUNT(*) FROM odunc o WHERE o.uye_id = u.id AND o.iade_tarihi IS NULL) AS elinde,
        (SELECT COUNT(*) FROM odunc o WHERE o.uye_id = u.id AND " . GECIKMIS_SQL . ") AS geciken,
        (SELECT COUNT(*) FROM odunc o WHERE o.uye_id = u.id) AS toplam_okuma,
        (SELECT COALESCE(SUM(o.ceza), 0) FROM odunc o WHERE o.uye_id = u.id AND o.iade_tarihi IS NOT NULL AND o.ceza_odendi = 0) AS borc
        FROM uyeler u WHERE $kosul";
    $dis = $sadeceKitapli ? 'WHERE t.elinde > 0' : '';

    if (get_str('disa', 5) === 'csv') {
        $st = sorgu("SELECT * FROM ($ozet) t $dis ORDER BY t.ad_soyad", $param);
        gunluge('Dışa aktarma', 'Üye listesi indirildi');
        csv_gonder('uyeler_' . date('Y-m-d'), ['Üye No', 'Ad Soyad', 'Sınıf/Görev', 'Telefon', 'Elindeki kitap', 'Teslimi geçmiş', 'Toplam okuma', 'Ödenmemiş ceza (TL)'],
            (function () use ($st) {
                foreach ($st as $r) {
                    yield [$r['uye_no'], $r['ad_soyad'], $r['sinif'], $r['telefon'], $r['elinde'], $r['geciken'], $r['toplam_okuma'], number_format((float)$r['borc'], 2, ',', '')];
                }
            })());
    }
    $toplam = (int)sorgu("SELECT COUNT(*) FROM ($ozet) t $dis", $param)->fetchColumn();
    [$sayfa, $sonSayfa, $atla] = sayfala($toplam);
    $uyeler = sorgu("SELECT * FROM ($ozet) t $dis ORDER BY t.ad_soyad LIMIT " . SAYFA_BOYUTU . " OFFSET $atla", $param)->fetchAll();
}

$baslik = match ($mod) {
    'form' => !empty($v['id']) ? 'Üyeyi düzenle' : 'Yeni üye',
    'gecmis' => 'Üyenin okuma geçmişi',
    default => 'Üyeler',
};
$aciklama = match ($mod) {
    'form' => 'Kitap alacak kişinin bilgileri. Yalnızca ad soyad zorunludur.',
    'gecmis' => 'Elindeki kitaplar en üstte, sonra daha önce aldıkları ve gecikme cezaları.',
    default => 'Kitap alan kişileri arayın, ekleyin ya da düzenleyin.',
};
if ($mod === 'liste') {
    $ustDugmeler = '<div class="dugmeler"><a class="dugme" href="?' . e(http_build_query(array_merge($_GET, ['disa' => 'csv']))) . '">' . ikon('indir') . ' Excel (CSV)</a>'
        . '<a class="dugme ana" href="uyeler.php?yeni=1">' . ikon('ekle') . ' Yeni üye</a></div>';
}
require __DIR__ . '/inc/ust.php';
$genelSure = (int)ayar('odunc_suresi', '15');
?>

<?php if ($mod === 'form'): ?>
<form method="post" class="kart form" novalidate>
    <?= csrf_alani() ?>
    <input type="hidden" name="islem" value="kaydet">
    <input type="hidden" name="id" value="<?= (int)($v['id'] ?? 0) ?>">
    <div class="izgara-2">
        <label class="tam">Ad soyad <b class="zorunlu">*</b>
            <input type="text" name="ad_soyad" maxlength="100" required autofocus value="<?= eski($v, 'ad_soyad') ?>">
            <?= hata_yaz($hatalar, 'ad_soyad') ?>
        </label>
        <label>Sınıf / görev
            <input type="text" name="sinif" maxlength="30" placeholder="ör. 9-A, Öğretmen" value="<?= eski($v, 'sinif') ?>">
            <?= hata_yaz($hatalar, 'sinif') ?>
        </label>
        <label>Telefon
            <input type="tel" name="telefon" maxlength="20" placeholder="0532 123 45 67" value="<?= eski($v, 'telefon') ?>">
            <?= hata_yaz($hatalar, 'telefon') ?>
        </label>
        <label>Üye numarası
            <input type="number" name="uye_no" min="1" placeholder="Boş bırakılırsa: <?= siradaki_uye_no() ?>" value="<?= eski($v, 'uye_no') ?>">
            <?= hata_yaz($hatalar, 'uye_no') ?>
        </label>
        <label>Ödünç süresi (gün)
            <input type="number" name="odunc_suresi" min="0" max="365" value="<?= (int)($v['odunc_suresi'] ?? 0) ?>">
            <small class="soluk">0 = genel ayar (<?= $genelSure ?> gün). Bu kişiye farklı süre vermek için değiştirin.</small>
            <?= hata_yaz($hatalar, 'odunc_suresi') ?>
        </label>
        <label class="tam">Not
            <textarea name="notlar" maxlength="500" rows="2"><?= eski($v, 'notlar') ?></textarea>
            <?= hata_yaz($hatalar, 'notlar') ?>
        </label>
    </div>
    <div class="form-alt">
        <a href="uyeler.php" class="dugme">Vazgeç</a>
        <?php if (empty($v['id'])): ?><button type="submit" name="tekrar" value="1" class="dugme">Kaydet ve yenisini ekle</button><?php endif; ?>
        <button type="submit" class="dugme ana"><?= ikon('tamam') ?> Kaydet</button>
    </div>
</form>

<?php elseif ($mod === 'gecmis'): ?>
<section class="kart">
    <div class="kart-baslik">
        <h2><?= e($uye['ad_soyad']) ?> <small class="soluk">Üye no <?= (int)$uye['uye_no'] ?><?= $uye['sinif'] ? ' · ' . e($uye['sinif']) : '' ?><?= $uye['telefon'] ? ' · ' . e($uye['telefon']) : '' ?></small></h2>
        <div class="dugmeler">
            <?php if (!(int)$uye['silindi']): ?><a href="kitap_ver.php?uye=<?= (int)$uye['id'] ?>" class="dugme ana"><?= ikon('ver') ?> Kitap ver</a><?php endif; ?>
            <a href="uyeler.php" class="dugme">Listeye dön</a>
        </div>
    </div>
    <?php $borc = odenmemis_ceza((int)$uye['id']); if ($borc > 0): ?>
        <p class="bildirim bildirim-hata"><?= ikon('uyari') ?><span>Ödenmemiş gecikme cezası: <strong><?= e(para_yaz($borc)) ?></strong>. Ödendiğinde ilgili satırdaki "Ödendi" düğmesine basın.</span></p>
    <?php endif; ?>
    <?php if (!$hareketler): ?>
        <p class="bos">Bu kişi henüz kitap almadı.</p>
    <?php else: ?>
    <div class="tablo-kap"><table class="tablo">
        <thead><tr><th>Kitap</th><th>Veriliş</th><th>Teslim günü</th><th>Geri geldi</th><th>Durum</th><th>Gecikme cezası</th></tr></thead>
        <tbody>
        <?php foreach ($hareketler as $h): [$d, $r] = teslim_durumu($h); ?>
            <tr>
                <td><strong><?= e($h['kitap']) ?></strong><small class="soluk blok">No <?= e($h['kitap_no']) ?><?= $h['yazar'] ? ' · ' . e($h['yazar']) : '' ?></small></td>
                <td><?= e(tarih_yaz($h['verilis_tarihi'])) ?></td>
                <td><?= e(teslim_yazisi($h)) ?></td>
                <td><?= e(tarih_yaz($h['iade_tarihi'])) ?></td>
                <td><span class="etiket <?= e($r) ?>"><?= e($d) ?></span></td>
                <td class="islemler">
                    <?= ceza_hucresi($h) ?>
                    <?php if ($h['iade_tarihi'] && (float)$h['ceza'] > 0 && !(int)$h['ceza_odendi']): ?>
                    <form method="post" class="satir-ici" data-onay="<?= e(para_yaz((float)$h['ceza'])) ?> ceza ödendi olarak işaretlensin mi?">
                        <?= csrf_alani() ?><input type="hidden" name="islem" value="ceza_ode"><input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
                        <button class="dugme kucuk" type="submit"><?= ikon('tamam') ?> Ödendi</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="soluk kucuk">Toplam <?= count($hareketler) ?> kitap okudu.</p>
    <?php endif; ?>
</section>

<?php else: ?>
<form method="get" class="suzgec kart">
    <label class="arama"><?= ikon('ara') ?>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Ad, sınıf, üye numarası ya da telefon" autofocus>
    </label>
    <select name="durum" aria-label="Süzgeç">
        <option value="">Tüm üyeler</option>
        <option value="kitapli" <?= $sadeceKitapli ? 'selected' : '' ?>>Elinde kitap olanlar</option>
    </select>
    <button class="dugme" type="submit">Ara</button>
    <?php if ($q !== '' || $sadeceKitapli): ?><a class="dugme hafif" href="uyeler.php">Temizle</a><?php endif; ?>
</form>
<section class="kart">
    <div class="kart-baslik"><h2><?= $toplam ?> üye</h2></div>
    <?php if (!$uyeler): ?>
        <p class="bos"><?= $q !== '' || $sadeceKitapli ? 'Aramaya uyan üye bulunamadı.' : 'Henüz üye yok. "Yeni üye" ile ekleyebilirsiniz.' ?></p>
    <?php else: ?>
    <div class="tablo-kap"><table class="tablo">
        <thead><tr><th>No</th><th>Ad soyad</th><th>Sınıf / görev</th><th>Telefon</th><th>Elinde</th><th>Okuduğu</th><th class="sag">İşlemler</th></tr></thead>
        <tbody>
        <?php foreach ($uyeler as $u): ?>
            <tr>
                <td class="kalin"><?= (int)$u['uye_no'] ?></td>
                <td><strong><?= e($u['ad_soyad']) ?></strong><?php if ((int)$u['odunc_suresi']): ?><small class="soluk blok">Ödünç süresi: <?= (int)$u['odunc_suresi'] ?> gün</small><?php endif; ?></td>
                <td><?= e($u['sinif'] ?: '-') ?></td>
                <td><?= e($u['telefon'] ?: '-') ?></td>
                <td>
                    <?php if ($u['geciken'] > 0): ?><span class="etiket kirmizi"><?= (int)$u['elinde'] ?> kitap · <?= (int)$u['geciken'] ?> gecikmiş</span>
                    <?php elseif ($u['elinde'] > 0): ?><span class="etiket mavi"><?= (int)$u['elinde'] ?> kitap</span>
                    <?php elseif ((float)$u['borc'] <= 0): ?><span class="soluk">-</span><?php endif; ?>
                    <?php if ((float)$u['borc'] > 0): ?><small class="blok"><a class="etiket kirmizi" href="?gecmis=<?= (int)$u['id'] ?>" title="Ödenmemiş gecikme cezası"><?= e(para_yaz((float)$u['borc'])) ?> ceza</a></small><?php endif; ?>
                </td>
                <td><?= (int)$u['toplam_okuma'] ?></td>
                <td class="sag islemler">
                    <a class="dugme kucuk ana" href="kitap_ver.php?uye=<?= (int)$u['id'] ?>" title="Bu kişiye kitap ver"><?= ikon('ver') ?> Ver</a>
                    <a class="dugme kucuk" href="?gecmis=<?= (int)$u['id'] ?>" title="Okuma geçmişi"><?= ikon('gecmis') ?></a>
                    <a class="dugme kucuk" href="?duzenle=<?= (int)$u['id'] ?>" title="Düzenle"><?= ikon('duzenle') ?></a>
                    <?php if (admin_mi()): ?>
                    <form method="post" class="satir-ici" data-onay="<?= e($u['ad_soyad']) ?> silinsin mi?">
                        <?= csrf_alani() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                        <button class="dugme kucuk tehlike" type="submit" title="Sil"><?= ikon('sil') ?></button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?= sayfa_baglantilari($sayfa, $sonSayfa) ?>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php require __DIR__ . '/inc/alt.php'; ?>
