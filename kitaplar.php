<?php
require __DIR__ . '/inc/cekirdek.php';
$ben = giris_gerekli();

const KITAP_TURLERI = ['Roman', 'Hikâye', 'Şiir', 'Deneme', 'Masal', 'Çizgi roman', 'Tarih', 'Bilim', 'Ders kitabı',
    'Kaynak kitap', 'Ansiklopedi', 'Biyografi', 'Din', 'Felsefe', 'Psikoloji', 'Çocuk', 'Gençlik', 'Diğer'];

/** Sıradaki boş kitap numarası (yalnızca rakamlı numaralar dikkate alınır). */
function siradaki_kitap_no(): int
{
    $en = sorgu("SELECT MAX(CAST(kitap_no AS UNSIGNED)) FROM kitaplar WHERE kitap_no REGEXP '^[0-9]+$'")->fetchColumn();
    return (int)$en + 1;
}

function kitap_bul(int $id): ?array
{
    $k = sorgu('SELECT * FROM kitaplar WHERE id = ? AND silindi = 0', [$id])->fetch();
    return $k ?: null;
}

// ================= İŞLEMLER (POST) =================
$hatalar = [];
$v = [];
if (post_mu()) {
    $islem = (string)($_POST['islem'] ?? '');

    // ---------- SİL (yalnızca yönetici) ----------
    if ($islem === 'sil') {
        admin_gerekli();
        $id = (int)($_POST['id'] ?? 0);
        $k = kitap_bul($id);
        if (!$k) {
            bildir('hata', 'Kitap bulunamadı.');
            yonlendir('kitaplar.php');
        }
        $aktif = (int)sorgu('SELECT COUNT(*) FROM odunc WHERE kitap_id = ? AND iade_tarihi IS NULL', [$id])->fetchColumn();
        if ($aktif > 0) {
            bildir('hata', '"' . $k['ad'] . '" şu anda bir okuyucuda. Önce geri alınmalı.');
            yonlendir('kitaplar.php');
        }
        $gecmis = (int)sorgu('SELECT COUNT(*) FROM odunc WHERE kitap_id = ?', [$id])->fetchColumn();
        if ($gecmis > 0) {
            // Geçmişi bozulmasın diye gizlenir
            sorgu('UPDATE kitaplar SET silindi = 1 WHERE id = ?', [$id]);
        } else {
            sorgu('DELETE FROM kitaplar WHERE id = ?', [$id]);
        }
        gunluge('Kitap', "Silindi: {$k['ad']} (No {$k['kitap_no']})");
        bildir('basari', '"' . $k['ad'] . '" silindi.');
        yonlendir('kitaplar.php');
    }

    // ---------- EKLE / GÜNCELLE ----------
    if ($islem === 'kaydet') {
        $id = (int)($_POST['id'] ?? 0);
        $eski = $id ? kitap_bul($id) : null;
        if ($id && !$eski) {
            bildir('hata', 'Kitap bulunamadı.');
            yonlendir('kitaplar.php');
        }

        $v['ad']       = metin_al('ad', 'Kitabın adı', 200, true, $hatalar);
        $v['yazar']    = metin_al('yazar', 'Yazar', 150, false, $hatalar);
        $v['yayinevi'] = metin_al('yayinevi', 'Yayınevi', 150, false, $hatalar);
        $v['tur']      = metin_al('tur', 'Tür', 60, false, $hatalar);
        $v['raf']      = metin_al('raf', 'Raf', 30, false, $hatalar);
        $v['notlar']   = metin_al('notlar', 'Not', 500, false, $hatalar);
        $v['kitap_no'] = metin_al('kitap_no', 'Kitap numarası', 20, false, $hatalar, '/^[A-Za-z0-9\-]+$/', 'Kitap numarası yalnızca harf, rakam ve tire içerebilir.');
        $isbnHam       = metin_al('isbn', 'ISBN', 20, false, $hatalar, '/^[0-9Xx\- ]+$/', 'ISBN yalnızca rakam ve tire içerebilir.');
        $v['isbn']     = strtoupper(str_replace([' ', '-'], '', $isbnHam));
        if ($v['isbn'] !== '' && !isset($hatalar['isbn']) && !preg_match('/^(\d{9}[\dX]|\d{13})$/', $v['isbn'])) {
            $hatalar['isbn'] = 'ISBN 10 ya da 13 haneli olmalı.';
        }
        $v['sayfa_sayisi'] = sayi_al('sayfa_sayisi', 'Sayfa sayısı', 1, 20000, false, $hatalar);
        $nusha = $id ? 1 : (sayi_al('nusha', 'Nüsha sayısı', 1, 50, true, $hatalar) ?? 1);
        if (!$id && $nusha > 1 && $v['kitap_no'] !== '') {
            $hatalar['kitap_no'] = 'Birden çok nüsha eklerken numaralar otomatik verilir; bu alanı boş bırakın.';
        }

        if (!$hatalar && $v['kitap_no'] !== '') {
            $cakisan = sorgu('SELECT ad FROM kitaplar WHERE kitap_no = ? AND id <> ?', [$v['kitap_no'], $id])->fetchColumn();
            if ($cakisan !== false) {
                $hatalar['kitap_no'] = "Bu numara zaten \"$cakisan\" kitabında kullanılıyor.";
            }
        }

        if (!$hatalar) {
            $arama = sadelestir(implode(' ', [$v['ad'], $v['yazar'], $v['yayinevi'], $v['tur'], $v['kitap_no'], $v['isbn'], $v['raf']]));
            $pdo = db();
            try {
                $pdo->beginTransaction();
                if ($id) {
                    $no = $v['kitap_no'] !== '' ? $v['kitap_no'] : $eski['kitap_no'];
                    $arama = sadelestir(implode(' ', [$v['ad'], $v['yazar'], $v['yayinevi'], $v['tur'], $no, $v['isbn'], $v['raf']]));
                    sorgu('UPDATE kitaplar SET kitap_no=?, ad=?, yazar=?, yayinevi=?, tur=?, isbn=?, sayfa_sayisi=?, raf=?, notlar=?, arama=? WHERE id=?', [
                        $no, $v['ad'], $v['yazar'], $v['yayinevi'], $v['tur'], $v['isbn'], $v['sayfa_sayisi'], $v['raf'], $v['notlar'], $arama, $id,
                    ]);
                    $mesaj = '"' . $v['ad'] . '" güncellendi.';
                    gunluge('Kitap', "Düzenlendi: {$v['ad']} (No $no)");
                } else {
                    $numaralar = [];
                    $siradaki = siradaki_kitap_no();
                    for ($i = 0; $i < $nusha; $i++) {
                        $no = ($v['kitap_no'] !== '' && $nusha === 1) ? $v['kitap_no'] : (string)($siradaki + $i);
                        $a = sadelestir($arama . ' ' . $no);
                        sorgu('INSERT INTO kitaplar (kitap_no, ad, yazar, yayinevi, tur, isbn, sayfa_sayisi, raf, notlar, arama, ekleyen_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
                            $no, $v['ad'], $v['yazar'], $v['yayinevi'], $v['tur'], $v['isbn'], $v['sayfa_sayisi'], $v['raf'], $v['notlar'], $a, (int)$ben['id'],
                        ]);
                        $numaralar[] = $no;
                    }
                    $mesaj = $nusha > 1
                        ? "\"{$v['ad']}\" kitabından $nusha nüsha eklendi (No " . reset($numaralar) . '–' . end($numaralar) . ').'
                        : "\"{$v['ad']}\" eklendi (No {$numaralar[0]}).";
                    gunluge('Kitap', "Eklendi: {$v['ad']} · " . count($numaralar) . ' nüsha · No ' . implode(', ', $numaralar));
                }
                $pdo->commit();
                bildir('basari', $mesaj);
                yonlendir(isset($_POST['tekrar']) ? 'kitaplar.php?yeni=1' : 'kitaplar.php');
            } catch (PDOException $ex) {
                $pdo->rollBack();
                if ($ex->getCode() === '23000') {
                    $hatalar['kitap_no'] = 'Bu kitap numarası başka bir kitapta kullanılıyor.';
                } else {
                    throw $ex;
                }
            }
        }
        $v['id'] = $id;
        $v['nusha'] = $nusha;
        $v['isbn'] = $isbnHam;
    }
}

// ================= GÖRÜNÜM =================
$mod = 'liste';
if ($hatalar) {
    $mod = 'form';
} elseif (isset($_GET['yeni'])) {
    $mod = 'form';
    $v = ['nusha' => 1];
} elseif ($id = get_int('duzenle')) {
    $v = kitap_bul($id);
    if (!$v) {
        bildir('hata', 'Kitap bulunamadı.');
        yonlendir('kitaplar.php');
    }
    $mod = 'form';
} elseif ($id = get_int('gecmis')) {
    $kitap = sorgu('SELECT * FROM kitaplar WHERE id = ?', [$id])->fetch();
    if (!$kitap) {
        yonlendir('kitaplar.php');
    }
    $hareketler = sorgu('SELECT o.*, u.ad_soyad, u.sinif, kv.ad_soyad AS veren, ka.ad_soyad AS alan
        FROM odunc o JOIN uyeler u ON u.id = o.uye_id
        LEFT JOIN kullanicilar kv ON kv.id = o.veren_id LEFT JOIN kullanicilar ka ON ka.id = o.alan_id
        WHERE o.kitap_id = ? ORDER BY o.verilis_tarihi DESC', [$id])->fetchAll();
    $mod = 'gecmis';
}

if ($mod === 'liste') {
    $q = get_str('q');
    $durum = get_str('durum', 20);
    $turSec = get_str('tur', 60);
    $siralar = ['ad' => 'k.ad', 'yazar' => 'k.yazar', 'no' => 'CAST(k.kitap_no AS UNSIGNED), k.kitap_no', 'yeni' => 'k.id DESC'];
    $sira = array_key_exists(get_str('sira', 10), $siralar) ? get_str('sira', 10) : 'ad';

    $param = [];
    $kosul = ['k.silindi = 0', arama_kosulu($q, 'k.arama', $param)];
    if ($turSec !== '') {
        $kosul[] = 'k.tur = ?';
        $param[] = $turSec;
    }
    if ($durum === 'rafta') {
        $kosul[] = 'o.id IS NULL';
    } elseif ($durum === 'okuyucuda') {
        $kosul[] = 'o.id IS NOT NULL';
    } elseif ($durum === 'geciken') {
        $kosul[] = GECIKMIS_SQL;
    }
    $from = 'FROM kitaplar k
        LEFT JOIN odunc o ON o.kitap_id = k.id AND o.iade_tarihi IS NULL
        LEFT JOIN uyeler u ON u.id = o.uye_id
        WHERE ' . implode(' AND ', $kosul);

    if (get_str('disa', 5) === 'csv') {
        $st = sorgu("SELECT k.kitap_no, k.ad, k.yazar, k.yayinevi, k.tur, k.isbn, k.sayfa_sayisi, k.raf, u.ad_soyad, o.son_teslim $from ORDER BY {$siralar[$sira]}", $param);
        gunluge('Dışa aktarma', 'Kitap listesi indirildi');
        csv_gonder('kitaplar_' . date('Y-m-d'), ['Kitap No', 'Ad', 'Yazar', 'Yayınevi', 'Tür', 'ISBN', 'Sayfa', 'Raf', 'Kimde', 'Teslim günü'],
            (function () use ($st) {
                foreach ($st as $r) {
                    $r['son_teslim'] = $r['son_teslim'] ? date('d.m.Y', strtotime($r['son_teslim'])) : '';
                    yield array_values($r);
                }
            })());
    }

    $toplam = (int)sorgu("SELECT COUNT(*) $from", $param)->fetchColumn();
    [$sayfa, $sonSayfa, $atla] = sayfala($toplam);
    $kitaplar = sorgu("SELECT k.*, o.id AS odunc_id, o.son_teslim, o.saat_var, o.iade_tarihi, u.ad_soyad AS kimde, u.id AS uye_id
        $from ORDER BY {$siralar[$sira]} LIMIT " . SAYFA_BOYUTU . " OFFSET $atla", $param)->fetchAll();
    $turler = sorgu("SELECT DISTINCT tur FROM kitaplar WHERE silindi = 0 AND tur <> '' ORDER BY tur")->fetchAll(PDO::FETCH_COLUMN);
}

$baslik = match ($mod) {
    'form' => !empty($v['id']) ? 'Kitabı düzenle' : 'Yeni kitap ekle',
    'gecmis' => 'Kitabın geçmişi',
    default => 'Kitaplar',
};
$aciklama = match ($mod) {
    'form' => 'Yıldızlı alanlar zorunludur. Kitap numarası boş bırakılırsa sıradaki numara verilir.',
    'gecmis' => 'Bu kitabı kimlerin, ne zaman aldığı.',
    default => 'Kitap arayın, yeni kitap ekleyin ya da bilgilerini düzeltin.',
};
if ($mod === 'liste') {
    $ustDugmeler = '<div class="dugmeler"><a class="dugme" href="?' . e(http_build_query(array_merge($_GET, ['disa' => 'csv']))) . '">' . ikon('indir') . ' Excel (CSV)</a>'
        . '<a class="dugme ana" href="kitaplar.php?yeni=1">' . ikon('ekle') . ' Yeni kitap</a></div>';
}
require __DIR__ . '/inc/ust.php';
?>

<?php if ($mod === 'form'): ?>
<form method="post" class="kart form" novalidate>
    <?= csrf_alani() ?>
    <input type="hidden" name="islem" value="kaydet">
    <input type="hidden" name="id" value="<?= (int)($v['id'] ?? 0) ?>">
    <div class="izgara-2">
        <label class="tam">Kitabın adı <b class="zorunlu">*</b>
            <input type="text" name="ad" maxlength="200" required autofocus value="<?= eski($v, 'ad') ?>">
            <?= hata_yaz($hatalar, 'ad') ?>
        </label>
        <label>Yazar
            <input type="text" name="yazar" maxlength="150" value="<?= eski($v, 'yazar') ?>">
            <?= hata_yaz($hatalar, 'yazar') ?>
        </label>
        <label>Yayınevi
            <input type="text" name="yayinevi" maxlength="150" value="<?= eski($v, 'yayinevi') ?>">
            <?= hata_yaz($hatalar, 'yayinevi') ?>
        </label>
        <label>Tür
            <input type="text" name="tur" maxlength="60" list="tur-listesi" value="<?= eski($v, 'tur') ?>">
            <datalist id="tur-listesi"><?php foreach (KITAP_TURLERI as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
            <?= hata_yaz($hatalar, 'tur') ?>
        </label>
        <label>Raf
            <input type="text" name="raf" maxlength="30" placeholder="ör. A-3" value="<?= eski($v, 'raf') ?>">
            <?= hata_yaz($hatalar, 'raf') ?>
        </label>
        <label>ISBN
            <input type="text" name="isbn" maxlength="20" inputmode="numeric" placeholder="978..." value="<?= eski($v, 'isbn') ?>">
            <?= hata_yaz($hatalar, 'isbn') ?>
        </label>
        <label>Sayfa sayısı
            <input type="number" name="sayfa_sayisi" min="1" max="20000" value="<?= eski($v, 'sayfa_sayisi') ?>">
            <?= hata_yaz($hatalar, 'sayfa_sayisi') ?>
        </label>
        <label>Kitap numarası
            <input type="text" name="kitap_no" maxlength="20" placeholder="Boş bırakılırsa: <?= siradaki_kitap_no() ?>" value="<?= eski($v, 'kitap_no') ?>">
            <?= hata_yaz($hatalar, 'kitap_no') ?>
        </label>
        <?php if (empty($v['id'])): ?>
        <label>Kaç nüsha?
            <input type="number" name="nusha" min="1" max="50" required value="<?= eski($v, 'nusha') ?: 1 ?>">
            <small class="soluk">Aynı kitaptan birkaç tane varsa her birine ayrı numara verilir.</small>
            <?= hata_yaz($hatalar, 'nusha') ?>
        </label>
        <?php endif; ?>
        <label class="tam">Not
            <textarea name="notlar" maxlength="500" rows="2"><?= eski($v, 'notlar') ?></textarea>
            <?= hata_yaz($hatalar, 'notlar') ?>
        </label>
    </div>
    <div class="form-alt">
        <a href="kitaplar.php" class="dugme">Vazgeç</a>
        <?php if (empty($v['id'])): ?><button type="submit" name="tekrar" value="1" class="dugme">Kaydet ve yenisini ekle</button><?php endif; ?>
        <button type="submit" class="dugme ana"><?= ikon('tamam') ?> Kaydet</button>
    </div>
</form>

<?php elseif ($mod === 'gecmis'): ?>
<section class="kart">
    <div class="kart-baslik">
        <h2><?= e($kitap['ad']) ?> <small class="soluk">No <?= e($kitap['kitap_no']) ?><?= $kitap['yazar'] ? ' · ' . e($kitap['yazar']) : '' ?></small></h2>
        <a href="kitaplar.php" class="dugme">Listeye dön</a>
    </div>
    <?php if ((int)$kitap['silindi']): ?><p class="bildirim bildirim-uyari"><?= ikon('uyari') ?><span>Bu kitap silinmiş; geçmişi saklanıyor.</span></p><?php endif; ?>
    <?php if (!$hareketler): ?>
        <p class="bos">Bu kitap henüz hiç ödünç verilmedi.</p>
    <?php else: ?>
    <div class="tablo-kap"><table class="tablo">
        <thead><tr><th>Kim aldı</th><th>Veriliş</th><th>Teslim günü</th><th>Geri geldi</th><th>Durum</th><th>Ceza</th><th>İşlemi yapan</th></tr></thead>
        <tbody>
        <?php foreach ($hareketler as $h): [$d, $r] = teslim_durumu($h); ?>
            <tr>
                <td><?= e($h['ad_soyad']) ?> <small class="soluk"><?= e($h['sinif']) ?></small></td>
                <td><?= e(tarih_yaz($h['verilis_tarihi'], true)) ?></td>
                <td><?= e(teslim_yazisi($h)) ?></td>
                <td><?= e(tarih_yaz($h['iade_tarihi'], true)) ?></td>
                <td><span class="etiket <?= e($r) ?>"><?= e($d) ?></span></td>
                <td><?= ceza_hucresi($h) ?></td>
                <td class="kucuk"><?= e($h['veren'] ?? '-') ?><?= $h['alan'] ? ' / ' . e($h['alan']) : '' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<?php else: ?>
<form method="get" class="suzgec kart">
    <label class="arama"><?= ikon('ara') ?>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Kitap adı, yazar, numara ya da ISBN" autofocus>
    </label>
    <select name="durum" aria-label="Durum">
        <option value="">Tüm durumlar</option>
        <?php foreach (['rafta' => 'Rafta', 'okuyucuda' => 'Okuyucuda', 'geciken' => 'Teslimi geçmiş'] as $k => $ad): ?>
            <option value="<?= $k ?>" <?= $durum === $k ? 'selected' : '' ?>><?= $ad ?></option>
        <?php endforeach; ?>
    </select>
    <select name="tur" aria-label="Tür">
        <option value="">Tüm türler</option>
        <?php foreach ($turler as $t): ?><option value="<?= e($t) ?>" <?= $turSec === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
    </select>
    <select name="sira" aria-label="Sıralama">
        <?php foreach (['ad' => 'Ada göre', 'yazar' => 'Yazara göre', 'no' => 'Numaraya göre', 'yeni' => 'Son eklenen'] as $k => $ad): ?>
            <option value="<?= $k ?>" <?= $sira === $k ? 'selected' : '' ?>><?= $ad ?></option>
        <?php endforeach; ?>
    </select>
    <button class="dugme" type="submit">Ara</button>
    <?php if ($q !== '' || $durum !== '' || $turSec !== ''): ?><a class="dugme hafif" href="kitaplar.php">Temizle</a><?php endif; ?>
</form>

<section class="kart">
    <div class="kart-baslik"><h2><?= $toplam ?> kitap</h2></div>
    <?php if (!$kitaplar): ?>
        <p class="bos"><?= $q !== '' || $durum !== '' || $turSec !== '' ? 'Aramaya uyan kitap bulunamadı.' : 'Henüz kitap yok. "Yeni kitap" ile ekleyebilirsiniz.' ?></p>
    <?php else: ?>
    <div class="tablo-kap"><table class="tablo">
        <thead><tr><th>No</th><th>Kitap</th><th>Tür</th><th>Raf</th><th>Durum</th><th class="sag">İşlemler</th></tr></thead>
        <tbody>
        <?php foreach ($kitaplar as $k): ?>
            <tr>
                <td class="kalin"><?= e($k['kitap_no']) ?></td>
                <td><strong><?= e($k['ad']) ?></strong><small class="soluk blok"><?= e(implode(' · ', array_filter([$k['yazar'], $k['yayinevi']]))) ?></small></td>
                <td><?= e($k['tur'] ?: '-') ?></td>
                <td><?= e($k['raf'] ?: '-') ?></td>
                <td>
                    <?php if ($k['odunc_id']): [$d, $r] = teslim_durumu($k); ?>
                        <span class="etiket <?= $r === 'kirmizi' ? 'kirmizi' : 'mavi' ?>"><?= $r === 'kirmizi' ? e($d) : 'Okuyucuda' ?></span>
                        <small class="soluk blok"><a href="uyeler.php?gecmis=<?= (int)$k['uye_id'] ?>"><?= e($k['kimde']) ?></a> · <?= e(teslim_yazisi($k)) ?></small>
                    <?php else: ?>
                        <span class="etiket yesil">Rafta</span>
                    <?php endif; ?>
                </td>
                <td class="sag islemler">
                    <?php if (!$k['odunc_id']): ?><a class="dugme kucuk ana" href="kitap_ver.php?kitap=<?= (int)$k['id'] ?>" title="Bu kitabı ver"><?= ikon('ver') ?> Ver</a><?php endif; ?>
                    <a class="dugme kucuk" href="?gecmis=<?= (int)$k['id'] ?>" title="Geçmiş"><?= ikon('gecmis') ?></a>
                    <a class="dugme kucuk" href="?duzenle=<?= (int)$k['id'] ?>" title="Düzenle"><?= ikon('duzenle') ?></a>
                    <?php if (admin_mi()): ?>
                    <form method="post" class="satir-ici" data-onay="&quot;<?= e($k['ad']) ?>&quot; (No <?= e($k['kitap_no']) ?>) silinsin mi?">
                        <?= csrf_alani() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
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
