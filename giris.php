<?php
$herkese_acik = true;
require 'db.php';

if (aktif_yonetici()) yonlendir('index.php');

/** Yalnızca uygulama içindeki bir sayfaya dönülmesine izin ver (açık yönlendirme yok). */
function guvenli_hedef(?string $d): string
{
    return ($d && preg_match('/^[a-z_]+\.php(\?[^\r\n]*)?$/', $d)) ? $d : 'index.php';
}

$kurulum = (int)$db->query("SELECT COUNT(*) FROM yoneticiler")->fetchColumn() === 0;
$hedef = guvenli_hedef($_GET['d'] ?? ($_POST['d'] ?? null));
$hata = null;

$kilit = $_SESSION['giris_kilit'] ?? 0;
if ($kilit > time()) {
    $hata = 'Çok fazla hatalı deneme. Lütfen ' . ($kilit - time()) . ' saniye sonra tekrar deneyin.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$hata) {
    $kadi  = mb_strtolower(trim($_POST['kullanici_adi'] ?? ''));
    $sifre = (string)($_POST['sifre'] ?? '');

    if ($kurulum) {
        $ad     = trim($_POST['ad_soyad'] ?? '');
        $tekrar = (string)($_POST['sifre_tekrar'] ?? '');
        if (!preg_match('/^[a-z0-9._-]{3,50}$/', $kadi)) {
            $hata = 'Kullanıcı adı 3-50 karakter olmalı; harf, rakam, nokta, tire ve alt çizgi içerebilir.';
        } elseif ($ad === '' || mb_strlen($ad) > 100) {
            $hata = 'Ad soyad zorunludur (en fazla 100 karakter).';
        } elseif (mb_strlen($sifre) < 8) {
            $hata = 'Şifre en az 8 karakter olmalıdır.';
        } elseif ($sifre !== $tekrar) {
            $hata = 'Şifreler eşleşmiyor.';
        } else {
            $db->prepare("INSERT INTO yoneticiler (kullanici_adi, ad_soyad, sifre_hash, son_giris) VALUES (?, ?, ?, NOW())")
               ->execute([$kadi, $ad, password_hash($sifre, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['yonetici'] = ['id' => (int)$db->lastInsertId(), 'kullanici_adi' => $kadi, 'ad_soyad' => $ad];
            gunluk_yaz($db, 'sistem', 'İlk yönetici hesabı oluşturuldu');
            flash('success', 'Hoş geldiniz! Yönetici hesabınız oluşturuldu.');
            yonlendir('index.php');
        }
    } else {
        $st = $db->prepare("SELECT * FROM yoneticiler WHERE kullanici_adi = ?");
        $st->execute([$kadi]);
        $y = $st->fetch();
        if ($y && password_verify($sifre, $y['sifre_hash'])) {
            if (password_needs_rehash($y['sifre_hash'], PASSWORD_DEFAULT)) {
                $db->prepare("UPDATE yoneticiler SET sifre_hash = ? WHERE id = ?")
                   ->execute([password_hash($sifre, PASSWORD_DEFAULT), $y['id']]);
            }
            $db->prepare("UPDATE yoneticiler SET son_giris = NOW() WHERE id = ?")->execute([$y['id']]);
            session_regenerate_id(true);
            unset($_SESSION['giris_hata'], $_SESSION['giris_kilit']);
            $_SESSION['yonetici'] = ['id' => (int)$y['id'], 'kullanici_adi' => $y['kullanici_adi'], 'ad_soyad' => $y['ad_soyad']];
            gunluk_yaz($db, 'oturum', 'Giriş yapıldı');
            yonlendir($hedef);
        }
        gunluk_yaz($db, 'oturum', 'Hatalı giriş denemesi: ' . mb_substr($kadi, 0, 50));
        $_SESSION['giris_hata'] = ($_SESSION['giris_hata'] ?? 0) + 1;
        if ($_SESSION['giris_hata'] >= 5) {
            $_SESSION['giris_kilit'] = time() + 60;
            $_SESSION['giris_hata'] = 0;
            $hata = 'Çok fazla hatalı deneme. 60 saniye bekleyin.';
        } else {
            $hata = 'Kullanıcı adı veya şifre hatalı.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $kurulum ? 'Kurulum' : 'Giriş' ?> · <?= e(KUTUPHANE_ADI) ?></title>
    <script nonce="<?= csp_nonce() ?>">try{var t=localStorage.getItem('atabook-tema');if(t)document.documentElement.setAttribute('data-bs-theme',t);}catch(e){}</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Newsreader:opsz,wght@6..72,500;6..72,600&family=Public+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/style.css?v=3" rel="stylesheet">
</head>
<body class="giris-sayfa">
<main class="giris-kutu">
    <div class="giris-marka">
        <i class="bi bi-book-half"></i>
        <span class="marka-ad">AtaBook</span>
    </div>
    <p class="text-center text-muted small mt-n2 mb-3"><?= e(KUTUPHANE_ADI) ?></p>
    <div class="panel">
        <h1 class="h4 mb-1"><?= $kurulum ? 'İlk kurulum' : 'Yönetici girişi' ?></h1>
        <p class="text-muted mb-4 small">
            <?= $kurulum
                ? 'Henüz yönetici hesabı yok. Paneli korumak için ilk hesabı oluşturun.'
                : 'Kütüphane paneline erişmek için giriş yapın.' ?>
        </p>

        <?php if ($hata): ?>
            <div class="alert alert-danger py-2 small" role="alert"><?= e($hata) ?></div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="d" value="<?= e($hedef) ?>">
            <?php if ($kurulum): ?>
                <div class="mb-3">
                    <label class="form-label" for="ad_soyad">Ad soyad</label>
                    <input type="text" id="ad_soyad" name="ad_soyad" class="form-control" maxlength="100" value="<?= e($_POST['ad_soyad'] ?? '') ?>" required autofocus>
                </div>
            <?php endif; ?>
            <div class="mb-3">
                <label class="form-label" for="kullanici_adi">Kullanıcı adı</label>
                <input type="text" id="kullanici_adi" name="kullanici_adi" class="form-control" maxlength="50" autocomplete="username" value="<?= e($_POST['kullanici_adi'] ?? '') ?>" required <?= $kurulum ? '' : 'autofocus' ?>>
            </div>
            <div class="mb-3">
                <label class="form-label" for="sifre">Şifre</label>
                <input type="password" id="sifre" name="sifre" class="form-control" autocomplete="<?= $kurulum ? 'new-password' : 'current-password' ?>" required <?= $kurulum ? 'minlength="8"' : '' ?>>
            </div>
            <?php if ($kurulum): ?>
                <div class="mb-3">
                    <label class="form-label" for="sifre_tekrar">Şifre (tekrar)</label>
                    <input type="password" id="sifre_tekrar" name="sifre_tekrar" class="form-control" autocomplete="new-password" required minlength="8">
                    <div class="form-text">En az 8 karakter.</div>
                </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary w-100 mt-2" <?= $kilit > time() ? 'disabled' : '' ?>>
                <?= $kurulum ? 'Hesabı oluştur ve başla' : 'Giriş yap' ?>
            </button>
        </form>
    </div>
    <p class="text-center text-muted small mt-3">AtaBook · Kütüphane yönetim paneli</p>
</main>
</body>
</html>
