<?php
/**
 * İlk kurulum: sistemde hiç kullanıcı yoksa ilk yönetici (Admin) hesabını oluşturur.
 * Bir kullanıcı oluştuktan sonra bu sayfa kendini kapatır.
 */
require __DIR__ . '/inc/cekirdek.php';

$kullaniciVar = (int)sorgu('SELECT COUNT(*) FROM kullanicilar')->fetchColumn() > 0;
if ($kullaniciVar) {
    yonlendir('giris.php');
}

$hatalar = [];
$v = [];
if (post_mu()) {
    $v['kutuphane_adi'] = metin_al('kutuphane_adi', 'Kütüphane adı', 80, true, $hatalar);
    $v['ad_soyad'] = metin_al('ad_soyad', 'Ad soyad', 100, true, $hatalar, '/^[\p{L} .\'-]+$/u', 'Ad soyad yalnızca harf içermeli.');
    $v['kullanici_adi'] = metin_al('kullanici_adi', 'Kullanıcı adı', 40, true, $hatalar, '/^[a-zA-Z0-9._]{3,40}$/', 'Kullanıcı adı 3-40 karakter; harf, rakam, nokta ve alt çizgi olabilir.');
    $sifre = (string)($_POST['sifre'] ?? '');
    $sifre2 = (string)($_POST['sifre2'] ?? '');
    if (mb_strlen($sifre) < 8 || !preg_match('/\p{L}/u', $sifre) || !preg_match('/\d/', $sifre)) {
        $hatalar['sifre'] = 'Şifre en az 8 karakter olmalı, harf ve rakam içermeli.';
    } elseif (strlen($sifre) > 200) {
        $hatalar['sifre'] = 'Şifre çok uzun.';
    } elseif ($sifre !== $sifre2) {
        $hatalar['sifre2'] = 'Şifreler aynı değil.';
    }

    if (!$hatalar) {
        $pdo = db();
        $pdo->beginTransaction();
        // Aynı anda iki kurulum yapılmasın
        if ((int)sorgu('SELECT COUNT(*) FROM kullanicilar FOR UPDATE')->fetchColumn() > 0) {
            $pdo->rollBack();
            yonlendir('giris.php');
        }
        sorgu('INSERT INTO kullanicilar (kullanici_adi, ad_soyad, sifre_hash, rol) VALUES (?, ?, ?, ?)', [
            mb_strtolower($v['kullanici_adi']), $v['ad_soyad'], password_hash($sifre, PASSWORD_DEFAULT), 'admin',
        ]);
        $id = (int)$pdo->lastInsertId();
        sorgu('UPDATE ayarlar SET deger = ? WHERE anahtar = ?', [$v['kutuphane_adi'], 'kutuphane_adi']);
        $pdo->commit();

        session_regenerate_id(true);
        $_SESSION['kullanici'] = ['id' => $id, 'kullanici_adi' => mb_strtolower($v['kullanici_adi']), 'ad_soyad' => $v['ad_soyad'], 'rol' => 'admin'];
        $_SESSION['son_hareket'] = time();
        gunluge('Kurulum', 'İlk yönetici hesabı oluşturuldu: ' . $v['kullanici_adi']);
        bildir('basari', 'Kurulum tamamlandı. Hoş geldiniz! İlk iş olarak kitaplarınızı ekleyebilirsiniz.');
        yonlendir('index.php');
    }
} else {
    $v['kutuphane_adi'] = 'Okul Kütüphanesi';
}

$baslik = 'İlk kurulum';
$aciklama = 'Sistemi yönetecek ilk yönetici hesabını oluşturun. Bu ekran yalnızca bir kez görünür.';
require __DIR__ . '/inc/giris_ust.php';
?>
<form method="post" class="form" novalidate>
    <?= csrf_alani() ?>
    <label>Kütüphanenin adı
        <input type="text" name="kutuphane_adi" maxlength="80" required value="<?= eski($v, 'kutuphane_adi') ?>">
        <?= hata_yaz($hatalar, 'kutuphane_adi') ?>
    </label>
    <label>Adınız soyadınız
        <input type="text" name="ad_soyad" maxlength="100" required autocomplete="name" value="<?= eski($v, 'ad_soyad') ?>">
        <?= hata_yaz($hatalar, 'ad_soyad') ?>
    </label>
    <label>Kullanıcı adı
        <input type="text" name="kullanici_adi" maxlength="40" required autocomplete="username" pattern="[a-zA-Z0-9._]{3,40}" value="<?= eski($v, 'kullanici_adi') ?>">
        <?= hata_yaz($hatalar, 'kullanici_adi') ?>
    </label>
    <label>Şifre <small class="soluk">(en az 8 karakter, harf ve rakam)</small>
        <input type="password" name="sifre" minlength="8" required autocomplete="new-password">
        <?= hata_yaz($hatalar, 'sifre') ?>
    </label>
    <label>Şifre (tekrar)
        <input type="password" name="sifre2" minlength="8" required autocomplete="new-password">
        <?= hata_yaz($hatalar, 'sifre2') ?>
    </label>
    <button type="submit" class="dugme ana genis"><?= ikon('tamam') ?> Kurulumu tamamla</button>
</form>
</div></div>
</body>
</html>
