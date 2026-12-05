<?php
/** Yazdırılabilir ödünç / iade fişi (80 mm termal yazıcıda ve A4'te düzgün çıkar). */
require 'db.php';

$id = (int)($_GET['id'] ?? 0);
$st = $db->prepare("
    SELECT o.*, u.ad_soyad, u.ogr_no, k.kitap_adi, k.yazar
    FROM odunc_islemleri o
    JOIN uyeler u ON u.id = o.uye_id
    JOIN kitaplar k ON k.id = o.kitap_id
    WHERE o.id = ?
");
$st->execute([$id]);
$f = $st->fetch();
if (!$f) {
    http_response_code(404);
    exit('Fiş bulunamadı.');
}

$aktif   = $f['durum'] === 'oduncte';
$gecikme = $aktif ? gecikme_gun($f['son_teslim_tarihi']) : gecikme_gun($f['son_teslim_tarihi'], $f['iade_tarihi']);
$ceza    = $aktif ? $gecikme * GUNLUK_CEZA : (int)$f['gecikme_cezasi'];
$yazdirma_zamani = date('d.m.Y H:i');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fiş #<?= str_pad((string)$f['id'], 6, '0', STR_PAD_LEFT) ?> · <?= e(KUTUPHANE_ADI) ?></title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e9eeee; font: 14px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #111; }
        .arac { display: flex; gap: .5rem; justify-content: center; padding: 1rem; }
        .arac button, .arac a { font: inherit; padding: .5rem 1rem; border-radius: 8px; border: 1px solid #0f766e; background: #0f766e; color: #fff; cursor: pointer; text-decoration: none; }
        .arac a { background: #fff; color: #0f766e; }
        .fis { width: 80mm; margin: 0 auto 2rem; background: #fff; padding: 6mm 5mm; box-shadow: 0 4px 24px rgba(0,0,0,.12); }
        .merkez { text-align: center; }
        h1 { font: 700 1.15rem/1.2 Georgia, "Times New Roman", serif; margin: 0 0 .15rem; }
        .tur { display: inline-block; margin: .4rem 0; padding: .1rem .7rem; border: 1.5px solid #111; font-weight: 700; letter-spacing: .08em; font-size: .85rem; }
        .kucuk { font-size: .78rem; color: #444; }
        hr { border: 0; border-top: 1px dashed #777; margin: .6rem 0; }
        dl { margin: 0; display: grid; grid-template-columns: auto 1fr; gap: .15rem .6rem; }
        dt { color: #444; }
        dd { margin: 0; text-align: right; font-weight: 600; word-break: break-word; }
        .ceza { margin-top: .5rem; padding: .4rem .5rem; border: 1.5px solid #111; text-align: center; font-weight: 700; }
        .imza { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-top: 1.6rem; text-align: center; font-size: .75rem; }
        .imza div { border-top: 1px solid #111; padding-top: .2rem; }
        .alt { margin-top: .9rem; text-align: center; font-size: .72rem; color: #555; }
        @page { margin: 0; }
        @media print {
            body { background: #fff; }
            .arac { display: none; }
            .fis { box-shadow: none; margin: 0; width: 100%; max-width: 80mm; }
        }
    </style>
</head>
<body>
<div class="arac">
    <button type="button" id="yazdir">Yazdır</button>
    <a href="odunc.php">Kapat</a>
</div>

<main class="fis">
    <div class="merkez">
        <h1><?= e(KUTUPHANE_ADI) ?></h1>
        <div class="tur"><?= $aktif ? 'ÖDÜNÇ FİŞİ' : 'İADE FİŞİ' ?></div>
        <div class="kucuk">Fiş no: <?= str_pad((string)$f['id'], 6, '0', STR_PAD_LEFT) ?></div>
    </div>
    <hr>
    <dl>
        <dt>Üye</dt><dd><?= e($f['ad_soyad']) ?></dd>
        <dt>No</dt><dd><?= e($f['ogr_no']) ?></dd>
    </dl>
    <hr>
    <dl>
        <dt>Kitap</dt><dd><?= e($f['kitap_adi']) ?></dd>
        <dt>Yazar</dt><dd><?= e($f['yazar']) ?></dd>
    </dl>
    <hr>
    <dl>
        <dt>Veriliş</dt><dd><?= tarih($f['verilis_tarihi']) ?></dd>
        <dt>Son teslim</dt><dd><?= tarih($f['son_teslim_tarihi']) ?></dd>
        <?php if ($f['uzatma_sayisi'] > 0): ?><dt>Uzatma</dt><dd><?= (int)$f['uzatma_sayisi'] ?> kez</dd><?php endif; ?>
        <?php if (!$aktif): ?><dt>İade</dt><dd><?= tarih($f['iade_tarihi']) ?></dd><?php endif; ?>
    </dl>
    <?php if ($ceza > 0): ?>
        <div class="ceza">
            <?= $gecikme ?> gün gecikme · <?= para($ceza) ?>
            <?= $aktif ? '(işliyor)' : ($f['ceza_odendi'] ? '(ödendi)' : '(ödenecek)') ?>
        </div>
    <?php elseif ($aktif): ?>
        <p class="kucuk merkez" style="margin:.7rem 0 0">Lütfen kitabı son teslim tarihine kadar iade ediniz.<br>Gecikmede günlük <?= para(GUNLUK_CEZA) ?> ceza uygulanır.</p>
    <?php endif; ?>

    <div class="imza"><div>Teslim alan</div><div>Görevli</div></div>
    <div class="alt">Yazdırma: <?= e($yazdirma_zamani) ?><br>Teşekkür ederiz.</div>
</main>

<script nonce="<?= csp_nonce() ?>">
    document.getElementById('yazdir').addEventListener('click', function () { window.print(); });
    <?php if (!empty($_GET['yazdir'])): ?>window.addEventListener('load', function () { window.print(); });<?php endif; ?>
</script>
</body>
</html>
