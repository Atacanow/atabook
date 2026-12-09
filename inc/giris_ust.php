<?php require_once __DIR__ . '/ikonlar.php'; ?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($baslik ?? 'Giriş') ?> · AtaBook</title>
    <link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/stil.css?v=5">
    <script src="assets/js/uygulama.js?v=4" defer></script>
</head>
<body class="giris-sayfasi">
<div class="giris-kutu">
    <div class="giris-sol">
        <div class="marka">
            <span class="marka-isaret"><?= ikon('kitap') ?></span>
            <span><strong>AtaBook</strong><small>Kütüphane Sistemi</small></span>
        </div>
        <h2>Kitap ver, geri al, kimde ne var hep bil.</h2>
        <ul>
            <li><?= ikon('tamam') ?> Kitap ve üye kayıtları tek yerde</li>
            <li><?= ikon('tamam') ?> Teslim günü geçenler ilk ekranda</li>
            <li><?= ikon('tamam') ?> Yönetici ve kullanıcı yetkileri ayrı</li>
            <li><?= ikon('tamam') ?> Her işlem kimin yaptığıyla günlükte</li>
        </ul>
    </div>
    <div class="giris-sag">
        <h1><?= e($baslik ?? '') ?></h1>
        <?php if (!empty($aciklama)): ?><p class="soluk"><?= e($aciklama) ?></p><?php endif; ?>
        <?php foreach (bildirimler() as $b): ?>
            <div class="bildirim bildirim-<?= e($b['tur']) ?>" role="status"><?= ikon($b['tur'] === 'basari' ? 'tamam' : 'uyari') ?><span><?= e($b['mesaj']) ?></span></div>
        <?php endforeach; ?>
