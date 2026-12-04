<?php
// Bu dosya HTML çıktısı başlatır. Sayfalar, yönlendirme (header()) gerektiren
// işlemleri BİTİRDİKTEN sonra çağırmalıdır.
$aktif_sayfa = basename($_SERVER['PHP_SELF']);
$sayfa_baslik = $sayfa_baslik ?? 'AtaBook';

$menu = [
    'index.php'    => ['Genel bakış',      'bi-grid-1x2'],
    'kitaplar.php' => ['Kitap ve stok',    'bi-journal-bookmark'],
    'uyeler.php'   => ['Üyeler ve geçmiş', 'bi-people'],
    'odunc.php'    => ['Ödünç ve iade',    'bi-arrow-left-right'],
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($sayfa_baslik) ?> · AtaBook</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Newsreader:opsz,wght@6..72,500;6..72,600&family=Public+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/style.css?v=2" rel="stylesheet">
</head>
<body>

<header class="topbar d-lg-none">
    <button class="btn btn-link text-white p-0" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Menüyü aç">
        <i class="bi bi-list fs-3"></i>
    </button>
    <span class="marka-ad">AtaBook</span>
</header>

<aside class="offcanvas-lg offcanvas-start sidebar" tabindex="-1" id="sidebar" aria-label="Ana menü">
    <div class="offcanvas-header d-lg-none">
        <span class="marka-ad">AtaBook</span>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Kapat"></button>
    </div>
    <div class="offcanvas-body sidebar-ic">
        <a href="index.php" class="marka d-none d-lg-flex">
            <i class="bi bi-book-half"></i>
            <span class="marka-ad">AtaBook</span>
        </a>
        <nav class="nav flex-column">
            <?php foreach ($menu as $dosya => [$etiket, $ikon]): ?>
                <a class="nav-link <?= $aktif_sayfa === $dosya ? 'active' : '' ?>" href="<?= $dosya ?>" <?= $aktif_sayfa === $dosya ? 'aria-current="page"' : '' ?>>
                    <i class="bi <?= $ikon ?>"></i> <?= $etiket ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-not">
            Günlük gecikme cezası: <strong><?= GUNLUK_CEZA ?> TL</strong><br>
            Üye başına en fazla <strong><?= MAKS_AKTIF_ODUNC ?></strong> kitap
        </div>
    </div>
</aside>

<main class="main-content">
<?php foreach (flash_al() as $f): ?>
    <div class="alert alert-<?= e($f['tur']) ?> alert-dismissible fade show" role="alert">
        <?= e($f['mesaj']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
    </div>
<?php endforeach; ?>
