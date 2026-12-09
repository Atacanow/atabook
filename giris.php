<?php
require __DIR__ . '/inc/cekirdek.php';

if ((int)sorgu('SELECT COUNT(*) FROM kullanicilar')->fetchColumn() === 0) {
    yonlendir('kurulum.php');
}
if (kullanici()) {
    yonlendir('index.php');
}

$kullaniciAdi = '';
if (post_mu()) {
    $kullaniciAdi = mb_strtolower(trim((string)($_POST['kullanici_adi'] ?? '')));
    $sifre = (string)($_POST['sifre'] ?? '');

    // Kaba kuvvet denemelerine karşı oturum başına bekletme
    $deneme = $_SESSION['giris_deneme'] ?? ['sayi' => 0, 'zaman' => 0];
    if ($deneme['sayi'] >= GIRIS_DENEME && time() - $deneme['zaman'] < GIRIS_BEKLE) {
        $kalan = (int)ceil((GIRIS_BEKLE - (time() - $deneme['zaman'])) / 60);
        bildir('hata', "Çok fazla hatalı deneme yapıldı. $kalan dakika sonra tekrar deneyin.");
        yonlendir('giris.php');
    }

    if ($kullaniciAdi === '' || $sifre === '' || mb_strlen($kullaniciAdi) > 40 || strlen($sifre) > 200) {
        bildir('hata', 'Kullanıcı adı ve şifre girin.');
    } else {
        $u = sorgu('SELECT id, kullanici_adi, ad_soyad, rol, aktif, sifre_hash FROM kullanicilar WHERE kullanici_adi = ?', [$kullaniciAdi])->fetch();
        // Kullanıcı yoksa da hash doğrulaması yapılır (süre farkından kullanıcı adı anlaşılmasın)
        $hash = $u['sifre_hash'] ?? password_hash(random_bytes(8), PASSWORD_DEFAULT);
        $dogru = password_verify($sifre, $hash);

        if ($u && $dogru && (int)$u['aktif'] === 1) {
            if (password_needs_rehash($u['sifre_hash'], PASSWORD_DEFAULT)) {
                sorgu('UPDATE kullanicilar SET sifre_hash = ? WHERE id = ?', [password_hash($sifre, PASSWORD_DEFAULT), (int)$u['id']]);
            }
            session_regenerate_id(true);   // oturum sabitleme saldırısına karşı
            unset($_SESSION['giris_deneme']);
            $_SESSION['kullanici'] = [
                'id' => (int)$u['id'], 'kullanici_adi' => $u['kullanici_adi'],
                'ad_soyad' => $u['ad_soyad'], 'rol' => $u['rol'],
            ];
            $_SESSION['son_hareket'] = time();
            sorgu('UPDATE kullanicilar SET son_giris = NOW() WHERE id = ?', [(int)$u['id']]);
            gunluge('Oturum', 'Giriş yapıldı');
            yonlendir('index.php');
        }

        $_SESSION['giris_deneme'] = ['sayi' => $deneme['sayi'] + 1, 'zaman' => time()];
        if ($u && $dogru) {
            bildir('hata', 'Bu hesap kapatılmış. Yöneticinize başvurun.');
        } else {
            bildir('hata', 'Kullanıcı adı ya da şifre yanlış.');
            gunluge('Güvenlik', 'Hatalı giriş denemesi: ' . mb_substr($kullaniciAdi, 0, 40));
        }
    }
}

$baslik = 'Giriş yap';
$aciklama = 'Devam etmek için hesabınızla giriş yapın.';
require __DIR__ . '/inc/giris_ust.php';
?>
<form method="post" class="form" novalidate>
    <?= csrf_alani() ?>
    <label>Kullanıcı adı
        <input type="text" name="kullanici_adi" maxlength="40" required autofocus autocomplete="username" value="<?= e($kullaniciAdi) ?>">
    </label>
    <label>Şifre
        <input type="password" name="sifre" required autocomplete="current-password">
    </label>
    <button type="submit" class="dugme ana genis"><?= ikon('kilit') ?> Giriş yap</button>
    <p class="soluk kucuk">Hesabınız yoksa kütüphane yöneticisinden isteyin.</p>
</form>
</div></div>
</body>
</html>
