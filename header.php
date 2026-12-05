<?php
// Bu dosya HTML çıktısını başlatır ve <main> etiketini AÇAR; footer.php kapatır.
// Sayfalar, yönlendirme (header()) gerektiren işlemleri BİTİRDİKTEN sonra çağırmalıdır.
$aktif_sayfa  = basename($_SERVER['PHP_SELF']);
$sayfa_baslik = $sayfa_baslik ?? 'AtaBook';
$yonetici     = aktif_yonetici();

$menu = [
    'index.php'    => ['Genel bakış',      'bi-grid-1x2'],
    'kitaplar.php' => ['Kitap ve stok',    'bi-journal-bookmark'],
    'uyeler.php'   => ['Üyeler ve geçmiş', 'bi-people'],
    'odunc.php'    => ['Ödünç ve iade',    'bi-arrow-left-right'],
];
$menu_yonetim = [
    'gunluk.php'   => ['İşlem günlüğü',    'bi-journal-text'],
    'ayarlar.php'  => ['Ayarlar',          'bi-gear'],
];

// Menüde gecikme rozeti
$_rozet = (int)$db->query("SELECT COUNT(*) FROM odunc_islemleri WHERE durum = 'oduncte' AND son_teslim_tarihi < CURDATE()")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="tr" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= csrf_token() ?>">
    <title><?= e($sayfa_baslik) ?> · <?= e(KUTUPHANE_ADI) ?></title>
    <script nonce="<?= csp_nonce() ?>">try{var t=localStorage.getItem('atabook-tema');if(t)document.documentElement.setAttribute('data-bs-theme',t);}catch(e){}</script>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'><text y='14' font-size='14'>📚</text></svg>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Newsreader:opsz,wght@6..72,500;6..72,600&family=Public+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <link href="assets/style.css?v=3" rel="stylesheet">
</head>
<body>
<a class="atla-link" href="#icerik">İçeriğe geç</a>

<header class="topbar d-lg-none">
    <button class="btn btn-link text-white p-0" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Menüyü aç">
        <i class="bi bi-list fs-3"></i>
    </button>
    <span class="marka-ad">AtaBook</span>
    <button class="btn btn-link text-white p-0 ms-auto tema-dugme" type="button" aria-label="Tema değiştir"><i class="bi bi-moon-stars"></i></button>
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
        <div class="kurum-adi d-none d-lg-block" title="<?= e(KUTUPHANE_ADI) ?>"><?= e(KUTUPHANE_ADI) ?></div>
        <nav class="nav flex-column">
            <?php foreach ($menu as $dosya => [$etiket, $ikon]): ?>
                <a class="nav-link <?= $aktif_sayfa === $dosya ? 'active' : '' ?>" href="<?= $dosya ?>" <?= $aktif_sayfa === $dosya ? 'aria-current="page"' : '' ?>>
                    <i class="bi <?= $ikon ?>"></i> <?= $etiket ?>
                    <?php if ($dosya === 'odunc.php' && $_rozet > 0): ?>
                        <span class="menu-rozet" title="Süresi geçen iade"><?= $_rozet ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
            <div class="menu-baslik">Yönetim</div>
            <?php foreach ($menu_yonetim as $dosya => [$etiket, $ikon]): ?>
                <a class="nav-link <?= $aktif_sayfa === $dosya ? 'active' : '' ?>" href="<?= $dosya ?>" <?= $aktif_sayfa === $dosya ? 'aria-current="page"' : '' ?>>
                    <i class="bi <?= $ikon ?>"></i> <?= $etiket ?>
                </a>
            <?php endforeach; ?>
            <button type="button" class="nav-link bot-ac-menu" data-bot-ac>
                <i class="bi bi-robot"></i> AtaBot'a sor
            </button>
        </nav>

        <div class="sidebar-not">
            Günlük gecikme cezası: <strong><?= GUNLUK_CEZA ?> TL</strong><br>
            Üye başına en fazla <strong><?= MAKS_AKTIF_ODUNC ?></strong> kitap<br>
            Ödünç süresi <strong><?= VARSAYILAN_ODUNC_GUN ?></strong> gün, <strong><?= MAKS_UZATMA ?></strong> kez uzatılabilir
        </div>

        <div class="sidebar-kullanici">
            <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($yonetici['ad_soyad'] ?? '?', 0, 1))) ?></span>
            <div class="flex-grow-1 min-w-0">
                <div class="ad text-truncate"><?= e($yonetici['ad_soyad'] ?? '') ?></div>
                <div class="rol">Yönetici</div>
            </div>
            <button class="btn btn-sm btn-ikon tema-dugme d-none d-lg-inline-flex" type="button" title="Tema değiştir" aria-label="Tema değiştir"><i class="bi bi-moon-stars"></i></button>
            <form method="POST" action="cikis.php" class="inline-form">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-ikon" type="submit" title="Çıkış yap" aria-label="Çıkış yap"><i class="bi bi-box-arrow-right"></i></button>
            </form>
        </div>
    </div>
</aside>

<div class="toast-container position-fixed top-0 end-0 p-3" aria-live="polite">
<?php foreach (flash_al() as $f): ?>
    <div class="toast bildirim bildirim-<?= e($f['tur']) ?>" role="<?= $f['tur'] === 'danger' ? 'alert' : 'status' ?>" data-bs-delay="<?= $f['tur'] === 'danger' ? 8000 : 4500 ?>">
        <div class="d-flex align-items-start gap-2 p-3">
            <i class="bi <?= $f['tur'] === 'success' ? 'bi-check-circle-fill' : ($f['tur'] === 'danger' ? 'bi-exclamation-octagon-fill' : 'bi-info-circle-fill') ?>"></i>
            <div class="flex-grow-1">
                <?= e($f['mesaj']) ?>
                <?php if (!empty($f['link']) && preg_match('/^[a-z_]+\.php(\?[a-z_]+=[0-9a-z_]+)*$/', $f['link']['url'])): ?>
                    <a href="<?= e($f['link']['url']) ?>" class="bildirim-link" <?= str_starts_with($f['link']['url'], 'fis.php') ? 'target="_blank" rel="noopener"' : '' ?>><?= e($f['link']['etiket']) ?></a>
                <?php endif; ?>
            </div>
            <button type="button" class="btn-close btn-sm" data-bs-dismiss="toast" aria-label="Kapat"></button>
        </div>
    </div>
<?php endforeach; ?>
</div>

<main class="main-content" id="icerik">
