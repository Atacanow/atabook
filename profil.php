<?php
require __DIR__ . '/inc/cekirdek.php';
$ben = giris_gerekli();

$hatalar = [];
if (post_mu()) {
    $mevcut = (string)($_POST['mevcut'] ?? '');
    $yeni = (string)($_POST['sifre'] ?? '');
    $yeni2 = (string)($_POST['sifre2'] ?? '');
    $hash = (string)sorgu('SELECT sifre_hash FROM kullanicilar WHERE id = ?', [(int)$ben['id']])->fetchColumn();

    if (!password_verify($mevcut, $hash)) {
        $hatalar['mevcut'] = 'Şu anki şifreniz yanlış.';
    }
    if (mb_strlen($yeni) < 8 || !preg_match('/\p{L}/u', $yeni) || !preg_match('/\d/', $yeni) || strlen($yeni) > 200) {
        $hatalar['sifre'] = 'Yeni şifre en az 8 karakter olmalı, harf ve rakam içermeli.';
    } elseif ($yeni !== $yeni2) {
        $hatalar['sifre2'] = 'Yeni şifreler aynı değil.';
    } elseif ($yeni === $mevcut) {
        $hatalar['sifre'] = 'Yeni şifre eskisiyle aynı olamaz.';
    }

    if (!$hatalar) {
        sorgu('UPDATE kullanicilar SET sifre_hash = ? WHERE id = ?', [password_hash($yeni, PASSWORD_DEFAULT), (int)$ben['id']]);
        session_regenerate_id(true);
        gunluge('Güvenlik', 'Kendi şifresini değiştirdi');
        bildir('basari', 'Şifreniz değiştirildi.');
        yonlendir('profil.php');
    }
}

$bilgi = sorgu('SELECT k.*, (SELECT COUNT(*) FROM odunc WHERE veren_id = k.id) AS verdigi,
    (SELECT COUNT(*) FROM odunc WHERE alan_id = k.id) AS aldigi FROM kullanicilar k WHERE k.id = ?', [(int)$ben['id']])->fetch();

$baslik = 'Hesabım';
$aciklama = 'Hesap bilgileriniz ve şifre değiştirme.';
require __DIR__ . '/inc/ust.php';
?>
<div class="iki-sutun">
    <section class="kart">
        <h2>Bilgiler</h2>
        <dl class="bilgi-listesi">
            <dt>Ad soyad</dt><dd><?= e($bilgi['ad_soyad']) ?></dd>
            <dt>Kullanıcı adı</dt><dd><?= e($bilgi['kullanici_adi']) ?></dd>
            <dt>Rol</dt><dd><span class="etiket <?= $bilgi['rol'] === 'admin' ? 'mor' : 'gri' ?>"><?= $bilgi['rol'] === 'admin' ? 'Yönetici (Admin)' : 'Kullanıcı' ?></span></dd>
            <dt>Hesap açılışı</dt><dd><?= e(tarih_yaz($bilgi['olusturma'])) ?></dd>
            <dt>Verdiği kitap</dt><dd><?= (int)$bilgi['verdigi'] ?></dd>
            <dt>Geri aldığı kitap</dt><dd><?= (int)$bilgi['aldigi'] ?></dd>
        </dl>
    </section>
    <form method="post" class="kart form" novalidate>
        <?= csrf_alani() ?>
        <h2>Şifre değiştir</h2>
        <label>Şu anki şifre
            <input type="password" name="mevcut" required autocomplete="current-password">
            <?= hata_yaz($hatalar, 'mevcut') ?>
        </label>
        <label>Yeni şifre
            <input type="password" name="sifre" minlength="8" required autocomplete="new-password">
            <small class="soluk">En az 8 karakter, harf ve rakam.</small>
            <?= hata_yaz($hatalar, 'sifre') ?>
        </label>
        <label>Yeni şifre (tekrar)
            <input type="password" name="sifre2" minlength="8" required autocomplete="new-password">
            <?= hata_yaz($hatalar, 'sifre2') ?>
        </label>
        <div class="form-alt"><button type="submit" class="dugme ana"><?= ikon('kilit') ?> Şifreyi değiştir</button></div>
    </form>
</div>
<?php require __DIR__ . '/inc/alt.php'; ?>
