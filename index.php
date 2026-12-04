<?php
require 'db.php';
$sayfa_baslik = 'Genel bakış';
$bugun = date('Y-m-d');

$stok = $db->query("SELECT COALESCE(SUM(toplam_stok),0) AS toplam, COALESCE(SUM(mevcut_stok),0) AS mevcut FROM kitaplar")->fetch();
$oduncteSayisi = (int)$db->query("SELECT COUNT(*) FROM odunc_islemleri WHERE durum = 'oduncte'")->fetchColumn();
$uyeSayisi = (int)$db->query("SELECT COUNT(*) FROM uyeler")->fetchColumn();

$st = $db->prepare("SELECT COUNT(*) FROM odunc_islemleri WHERE durum = 'oduncte' AND son_teslim_tarihi < ?");
$st->execute([$bugun]);
$gecikenSayisi = (int)$st->fetchColumn();

$st = $db->prepare("
    SELECT o.id, o.son_teslim_tarihi, u.ad_soyad, u.telefon, k.kitap_adi
    FROM odunc_islemleri o
    JOIN uyeler u ON o.uye_id = u.id
    JOIN kitaplar k ON o.kitap_id = k.id
    WHERE o.durum = 'oduncte' AND o.son_teslim_tarihi < ?
    ORDER BY o.son_teslim_tarihi ASC
    LIMIT 6
");
$st->execute([$bugun]);
$gecikenler = $st->fetchAll();

$son_islemler = $db->query("
    SELECT o.*, u.ad_soyad, k.kitap_adi
    FROM odunc_islemleri o
    JOIN uyeler u ON o.uye_id = u.id
    JOIN kitaplar k ON o.kitap_id = k.id
    ORDER BY o.id DESC
    LIMIT 6
")->fetchAll();

require 'header.php';
?>

<div class="sayfa-baslik">
    <div>
        <h1>Genel bakış</h1>
        <p><?= date('d.m.Y') ?> itibarıyla stok ve ödünç durumu.</p>
    </div>
    <a href="odunc.php" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Ödünç ver</a>
</div>

<section class="ozet mb-4" aria-label="Özet">
    <div>
        <div class="etiket">Toplam nüsha</div>
        <div class="rakam numara"><?= (int)$stok['toplam'] ?></div>
    </div>
    <div>
        <div class="etiket">Rafta</div>
        <div class="rakam numara"><?= (int)$stok['mevcut'] ?></div>
    </div>
    <div>
        <div class="etiket">Ödünçte</div>
        <div class="rakam numara"><?= $oduncteSayisi ?></div>
    </div>
    <div>
        <div class="etiket">Süresi geçen</div>
        <div class="rakam numara <?= $gecikenSayisi > 0 ? 'kritik' : '' ?>"><?= $gecikenSayisi ?></div>
    </div>
    <div>
        <div class="etiket">Kayıtlı üye</div>
        <div class="rakam numara"><?= $uyeSayisi ?></div>
    </div>
</section>

<div class="row g-4">
    <div class="col-xl-6 order-xl-2">
        <div class="panel h-100">
            <div class="panel-baslik">
                <h2>Süresi geçen iadeler</h2>
                <a href="odunc.php?filtre=geciken" class="small">Tümünü gör</a>
            </div>
            <?php if (empty($gecikenler)): ?>
                <div class="bos"><i class="bi bi-check2-circle"></i>Süresi geçen iade yok.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr><th>Üye</th><th>Kitap</th><th>Gecikme</th><th class="text-end">Ceza</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($gecikenler as $g): $gun = gecikme_gun($g['son_teslim_tarihi']); ?>
                            <tr>
                                <td class="fw-semibold">
                                    <?= e($g['ad_soyad']) ?>
                                    <?php if ($g['telefon']): ?><span class="alt-yazi"><?= e($g['telefon']) ?></span><?php endif; ?>
                                </td>
                                <td><?= e($g['kitap_adi']) ?></td>
                                <td><span class="durum durum-late"><?= $gun ?> gün</span></td>
                                <td class="text-end fw-semibold numara"><?= $gun * GUNLUK_CEZA ?> TL</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-xl-6 order-xl-1">
        <div class="panel h-100">
            <div class="panel-baslik">
                <h2>Son hareketler</h2>
                <a href="odunc.php" class="small">Tüm kayıtlar</a>
            </div>
            <?php if (empty($son_islemler)): ?>
                <div class="bos"><i class="bi bi-journal-plus"></i>Henüz ödünç kaydı yok. İlk kaydı “Ödünç ver” ile oluşturun.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr><th>Üye</th><th>Kitap</th><th>Son teslim</th><th>Durum</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($son_islemler as $s): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($s['ad_soyad']) ?></td>
                                <td><?= e($s['kitap_adi']) ?></td>
                                <td class="numara"><?= tarih($s['son_teslim_tarihi']) ?></td>
                                <td>
                                    <?php if ($s['durum'] === 'oduncte'): ?>
                                        <?php if (gecikme_gun($s['son_teslim_tarihi']) > 0): ?>
                                            <span class="durum durum-late">Gecikti</span>
                                        <?php else: ?>
                                            <span class="durum durum-warn">Ödünçte</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="durum durum-ok">İade edildi</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require 'footer.php'; ?>
