<?php
/**
 * Sayfa iskeletinin üst kısmı: başlık, sol menü.
 * Kullanım: $baslik ve $aciklama tanımlanır, sonra require.
 */
require_once __DIR__ . '/ikonlar.php';

$k = kullanici();
$aktif = basename($_SERVER['SCRIPT_NAME'] ?? '');
$menu = [
    ['index.php',       'Ana Sayfa',      'ev',        false],
    ['kitap_ver.php',   'Kitap Ver',      'ver',       false],
    ['geri_al.php',     'Kitap Geri Al',  'al',        false],
    ['kitaplar.php',    'Kitaplar',       'kitap',     false],
    ['uyeler.php',      'Üyeler',         'uye',       false],
    ['raporlar.php',    'Raporlar',       'rapor',     false],
    ['kullanicilar.php','Kullanıcılar',   'kullanici', true],
    ['ayarlar.php',     'Ayarlar',        'ayar',      true],
    ['gunluk.php',      'İşlem Günlüğü',  'gunluk',    true],
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($baslik ?? 'AtaBook') ?> · <?= e(ayar('kutuphane_adi', 'AtaBook')) ?></title>
    <link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/stil.css?v=5">
    <script src="assets/js/uygulama.js?v=4" defer></script>
</head>
<body>
<input type="checkbox" id="menu-ac" class="menu-ac" hidden>
<header class="ust-serit">
    <label for="menu-ac" class="menu-dugme" aria-label="Menüyü aç"><?= ikon('menu') ?></label>
    <span class="marka-yazi">AtaBook</span>
</header>
<aside class="yan-menu" aria-label="Ana menü">
    <a class="marka" href="index.php">
        <span class="marka-isaret"><?= ikon('kitap') ?></span>
        <span>
            <strong>AtaBook</strong>
            <small><?= e(ayar('kutuphane_adi', 'Kütüphane')) ?></small>
        </span>
    </a>
    <nav>
        <?php foreach ($menu as [$dosya, $ad, $simge, $yalnizAdmin]):
            if ($yalnizAdmin && !admin_mi()) continue; ?>
            <?php if ($dosya === 'kullanicilar.php'): ?><div class="menu-ayrac">Yönetim</div><?php endif; ?>
            <a href="<?= e($dosya) ?>" class="<?= $aktif === $dosya ? 'secili' : '' ?>"><?= ikon($simge) ?><span><?= e($ad) ?></span></a>
        <?php endforeach; ?>
    </nav>
    <div class="menu-alt">
        <a href="profil.php" class="kisi <?= $aktif === 'profil.php' ? 'secili' : '' ?>">
            <span class="avatar"><?= e(mb_strtoupper(mb_substr($k['ad_soyad'] ?? '?', 0, 1))) ?></span>
            <span>
                <strong><?= e($k['ad_soyad'] ?? '') ?></strong>
                <small><?= ($k['rol'] ?? '') === 'admin' ? 'Yönetici (Admin)' : 'Kullanıcı' ?></small>
            </span>
        </a>
        <form method="post" action="cikis.php">
            <?= csrf_alani() ?>
            <button type="submit" class="cikis-dugme"><?= ikon('cikis') ?><span>Çıkış yap</span></button>
        </form>
    </div>
</aside>
<label for="menu-ac" class="menu-perde" aria-hidden="true"></label>
<main class="icerik">
    <header class="sayfa-baslik">
        <div>
            <h1><?= e($baslik ?? '') ?></h1>
            <?php if (!empty($aciklama)): ?><p><?= e($aciklama) ?></p><?php endif; ?>
        </div>
        <?php if (!empty($ustDugmeler)) echo $ustDugmeler; ?>
    </header>
    <?php foreach (bildirimler() as $b): ?>
        <div class="bildirim bildirim-<?= e($b['tur']) ?>" role="status">
            <?= ikon($b['tur'] === 'basari' ? 'tamam' : 'uyari') ?><span><?= e($b['mesaj']) ?></span>
            <button type="button" class="bildirim-kapat" aria-label="Kapat"><?= ikon('kapat') ?></button>
        </div>
    <?php endforeach; ?>
