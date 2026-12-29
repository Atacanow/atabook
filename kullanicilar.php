<?php
require __DIR__ . '/inc/cekirdek.php';
$ben = admin_gerekli();

const ROLLER = ['admin' => 'Yönetici (Admin)', 'kullanici' => 'Kullanıcı'];

function aktif_admin_sayisi(int $haric = 0): int
{
    return (int)sorgu("SELECT COUNT(*) FROM kullanicilar WHERE rol = 'admin' AND aktif = 1 AND id <> ?", [$haric])->fetchColumn();
}

function sifre_denetle(string $s, string $s2, array &$hatalar, bool $zorunlu): void
{
    if ($s === '' && !$zorunlu) {
        return;
    }
    if (mb_strlen($s) < 8 || !preg_match('/\p{L}/u', $s) || !preg_match('/\d/', $s)) {
        $hatalar['sifre'] = 'Şifre en az 8 karakter olmalı, harf ve rakam içermeli.';
    } elseif (strlen($s) > 200) {
        $hatalar['sifre'] = 'Şifre çok uzun.';
    } elseif ($s !== $s2) {
        $hatalar['sifre2'] = 'Şifreler aynı değil.';
    }
}

$hatalar = [];
$v = [];
if (post_mu()) {
    $islem = (string)($_POST['islem'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $hedef = $id ? sorgu('SELECT * FROM kullanicilar WHERE id = ?', [$id])->fetch() : null;
    if (!$hedef && ($id || $islem === 'sil')) {
        bildir('hata', 'Kullanıcı bulunamadı.');
        yonlendir('kullanicilar.php');
    }

    if ($islem === 'sil') {
        if ($id === (int)$ben['id']) {
            bildir('hata', 'Kendi hesabınızı silemezsiniz.');
        } elseif ($hedef['rol'] === 'admin' && aktif_admin_sayisi($id) === 0) {
            bildir('hata', 'Sistemde en az bir yönetici kalmalı.');
        } else {
            sorgu('DELETE FROM kullanicilar WHERE id = ?', [$id]);
            gunluge('Kullanıcı', "Silindi: {$hedef['kullanici_adi']}");
            bildir('basari', $hedef['ad_soyad'] . ' adlı kullanıcı silindi.');
        }
        yonlendir('kullanicilar.php');
    }

    if ($islem === 'kaydet') {
        $v['ad_soyad'] = metin_al('ad_soyad', 'Ad soyad', 100, true, $hatalar, '/^[\p{L} .\'-]{2,}$/u', 'Ad soyad yalnızca harf içermeli.');
        $v['kullanici_adi'] = mb_strtolower(metin_al('kullanici_adi', 'Kullanıcı adı', 40, true, $hatalar, '/^[a-zA-Z0-9._]{3,40}$/', 'Kullanıcı adı 3-40 karakter; harf, rakam, nokta ve alt çizgi olabilir.'));
        $v['rol'] = (string)($_POST['rol'] ?? '');
        if (!array_key_exists($v['rol'], ROLLER)) {
            $hatalar['rol'] = 'Geçerli bir rol seçin.';
        }
        $v['aktif'] = isset($_POST['aktif']) ? 1 : 0;
        $sifre = (string)($_POST['sifre'] ?? '');
        sifre_denetle($sifre, (string)($_POST['sifre2'] ?? ''), $hatalar, !$id);

        if ($id === (int)$ben['id'] && ($v['rol'] !== 'admin' || !$v['aktif'])) {
            $hatalar['rol'] = 'Kendi yönetici yetkinizi kaldıramaz ya da hesabınızı kapatamazsınız.';
        }
        if ($hedef && $hedef['rol'] === 'admin' && ($v['rol'] !== 'admin' || !$v['aktif']) && aktif_admin_sayisi($id) === 0) {
            $hatalar['rol'] = 'Sistemde en az bir etkin yönetici kalmalı.';
        }
        if (!$hatalar && sorgu('SELECT COUNT(*) FROM kullanicilar WHERE kullanici_adi = ? AND id <> ?', [$v['kullanici_adi'], $id])->fetchColumn() > 0) {
            $hatalar['kullanici_adi'] = 'Bu kullanıcı adı alınmış.';
        }

        if (!$hatalar) {
            if ($id) {
                sorgu('UPDATE kullanicilar SET ad_soyad = ?, kullanici_adi = ?, rol = ?, aktif = ? WHERE id = ?',
                    [$v['ad_soyad'], $v['kullanici_adi'], $v['rol'], $v['aktif'], $id]);
                if ($sifre !== '') {
                    sorgu('UPDATE kullanicilar SET sifre_hash = ? WHERE id = ?', [password_hash($sifre, PASSWORD_DEFAULT), $id]);
                }
                gunluge('Kullanıcı', "Düzenlendi: {$v['kullanici_adi']} · rol " . ROLLER[$v['rol']] . ($v['aktif'] ? '' : ' · kapalı') . ($sifre !== '' ? ' · şifre değişti' : ''));
                bildir('basari', $v['ad_soyad'] . ' güncellendi.');
            } else {
                sorgu('INSERT INTO kullanicilar (kullanici_adi, ad_soyad, sifre_hash, rol, aktif) VALUES (?, ?, ?, ?, ?)',
                    [$v['kullanici_adi'], $v['ad_soyad'], password_hash($sifre, PASSWORD_DEFAULT), $v['rol'], $v['aktif']]);
                gunluge('Kullanıcı', "Eklendi: {$v['kullanici_adi']} · " . ROLLER[$v['rol']]);
                bildir('basari', "{$v['ad_soyad']} eklendi. Kullanıcı adı: {$v['kullanici_adi']}");
            }
            yonlendir('kullanicilar.php');
        }
        $v['id'] = $id;
    }
}

$mod = 'liste';
if ($hatalar) {
    $mod = 'form';
} elseif (isset($_GET['yeni'])) {
    $mod = 'form';
    $v = ['rol' => 'kullanici', 'aktif' => 1];
} elseif ($id = get_int('duzenle')) {
    $v = sorgu('SELECT id, ad_soyad, kullanici_adi, rol, aktif FROM kullanicilar WHERE id = ?', [$id])->fetch() ?: yonlendir('kullanicilar.php');
    $mod = 'form';
}

if ($mod === 'liste') {
    $liste = sorgu('SELECT k.*,
        (SELECT COUNT(*) FROM odunc WHERE veren_id = k.id) AS verdigi,
        (SELECT COUNT(*) FROM odunc WHERE alan_id = k.id) AS aldigi
        FROM kullanicilar k ORDER BY k.rol, k.ad_soyad')->fetchAll();
}

$baslik = $mod === 'form' ? (!empty($v['id']) ? 'Kullanıcıyı düzenle' : 'Yeni kullanıcı') : 'Kullanıcılar';
$aciklama = $mod === 'form'
    ? 'Yönetici her şeyi yapabilir. Kullanıcı kitap verip alabilir, kitap ve üye ekleyip düzenleyebilir; silme, ayarlar ve kullanıcı yönetimi yapamaz.'
    : 'Sisteme giriş yapabilen kişiler ve yetkileri.';
if ($mod === 'liste') {
    $ustDugmeler = '<a class="dugme ana" href="kullanicilar.php?yeni=1">' . ikon('ekle') . ' Yeni kullanıcı</a>';
}
require __DIR__ . '/inc/ust.php';
?>
<?php if ($mod === 'form'): ?>
<form method="post" class="kart form" novalidate>
    <?= csrf_alani() ?>
    <input type="hidden" name="islem" value="kaydet">
    <input type="hidden" name="id" value="<?= (int)($v['id'] ?? 0) ?>">
    <div class="izgara-2">
        <label>Ad soyad <b class="zorunlu">*</b>
            <input type="text" name="ad_soyad" maxlength="100" required autofocus value="<?= eski($v, 'ad_soyad') ?>">
            <?= hata_yaz($hatalar, 'ad_soyad') ?>
        </label>
        <label>Kullanıcı adı <b class="zorunlu">*</b>
            <input type="text" name="kullanici_adi" maxlength="40" required autocomplete="off" pattern="[a-zA-Z0-9._]{3,40}" value="<?= eski($v, 'kullanici_adi') ?>">
            <?= hata_yaz($hatalar, 'kullanici_adi') ?>
        </label>
        <label>Rol <b class="zorunlu">*</b>
            <select name="rol">
                <?php foreach (ROLLER as $k => $ad): ?><option value="<?= $k ?>" <?= ($v['rol'] ?? '') === $k ? 'selected' : '' ?>><?= $ad ?></option><?php endforeach; ?>
            </select>
            <?= hata_yaz($hatalar, 'rol') ?>
        </label>
        <div class="saat-alani">
            <label class="onay"><input type="checkbox" name="aktif" value="1" <?= !empty($v['aktif']) ? 'checked' : '' ?>> Hesap açık (giriş yapabilir)</label>
        </div>
        <label><?= !empty($v['id']) ? 'Yeni şifre' : 'Şifre <b class="zorunlu">*</b>' ?>
            <input type="password" name="sifre" minlength="8" autocomplete="new-password" <?= empty($v['id']) ? 'required' : '' ?>>
            <small class="soluk"><?= !empty($v['id']) ? 'Değiştirmeyecekseniz boş bırakın. ' : '' ?>En az 8 karakter, harf ve rakam.</small>
            <?= hata_yaz($hatalar, 'sifre') ?>
        </label>
        <label>Şifre (tekrar)
            <input type="password" name="sifre2" minlength="8" autocomplete="new-password">
            <?= hata_yaz($hatalar, 'sifre2') ?>
        </label>
    </div>
    <div class="form-alt">
        <a href="kullanicilar.php" class="dugme">Vazgeç</a>
        <button type="submit" class="dugme ana"><?= ikon('tamam') ?> Kaydet</button>
    </div>
</form>
<?php else: ?>
<section class="kart">
    <div class="tablo-kap"><table class="tablo">
        <thead><tr><th>Ad soyad</th><th>Kullanıcı adı</th><th>Rol</th><th>Durum</th><th>Son giriş</th><th>Verdiği / aldığı</th><th class="sag">İşlemler</th></tr></thead>
        <tbody>
        <?php foreach ($liste as $u): ?>
            <tr>
                <td><strong><?= e($u['ad_soyad']) ?></strong><?= (int)$u['id'] === (int)$ben['id'] ? ' <small class="soluk">(siz)</small>' : '' ?></td>
                <td><?= e($u['kullanici_adi']) ?></td>
                <td><span class="etiket <?= $u['rol'] === 'admin' ? 'mor' : 'gri' ?>"><?= e(ROLLER[$u['rol']]) ?></span></td>
                <td><?= (int)$u['aktif'] ? '<span class="etiket yesil">Açık</span>' : '<span class="etiket kirmizi">Kapalı</span>' ?></td>
                <td><?= e(tarih_yaz($u['son_giris'], true)) ?></td>
                <td><?= (int)$u['verdigi'] ?> / <?= (int)$u['aldigi'] ?></td>
                <td class="sag islemler">
                    <a class="dugme kucuk" href="?duzenle=<?= (int)$u['id'] ?>" title="Düzenle"><?= ikon('duzenle') ?></a>
                    <?php if ((int)$u['id'] !== (int)$ben['id']): ?>
                    <form method="post" class="satir-ici" data-onay="<?= e($u['ad_soyad']) ?> adlı kullanıcı silinsin mi? Yaptığı işlemler günlükte kalır.">
                        <?= csrf_alani() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                        <button class="dugme kucuk tehlike" type="submit" title="Sil"><?= ikon('sil') ?></button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
<section class="kart bilgi-kart">
    <h2>Roller</h2>
    <div class="izgara-2">
        <div><span class="etiket mor">Yönetici (Admin)</span><p>Her şey: kitap ve üye silme, kullanıcı ekleme/kapatma, ayarlar, işlem günlüğü.</p></div>
        <div><span class="etiket gri">Kullanıcı</span><p>Kitap verme ve geri alma, kitap ve üye ekleme/düzenleme, raporlar. Silme ve yönetim sayfaları kapalıdır.</p></div>
    </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/inc/alt.php'; ?>
