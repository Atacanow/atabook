<?php
require 'db.php';

// ---------- İşlemler (HTML çıktısından önce) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $geri = 'kitaplar.php';

    // Yeni kitap / güncelleme: ortak doğrulama
    if (isset($_POST['ekle']) || isset($_POST['guncelle'])) {
        $kitap_adi = trim($_POST['kitap_adi'] ?? '');
        $yazar     = trim($_POST['yazar'] ?? '');
        $stok      = (int)($_POST['stok'] ?? 0);
        $id        = (int)($_POST['id'] ?? 0);
        $hata      = null;

        if ($kitap_adi === '' || $yazar === '') {
            $hata = 'Kitap adı ve yazar zorunludur.';
        } elseif (mb_strlen($kitap_adi) > 200 || mb_strlen($yazar) > 150) {
            $hata = 'Kitap adı en fazla 200, yazar en fazla 150 karakter olabilir.';
        } elseif ($stok < 1) {
            $hata = 'Toplam stok en az 1 olmalıdır.';
        }

        if ($hata) {
            flash('danger', $hata);
            yonlendir(isset($_POST['guncelle']) ? "kitaplar.php?duzenle_id=$id" : $geri);
        }

        if (isset($_POST['ekle'])) {
            islem_yap($db, function ($db) use ($kitap_adi, $yazar, $stok) {
                $db->prepare("INSERT INTO kitaplar (kitap_adi, yazar, toplam_stok, mevcut_stok) VALUES (?, ?, ?, ?)")
                   ->execute([$kitap_adi, $yazar, $stok, $stok]);
            }, 'Kitap eklendi.');
        } else {
            islem_yap($db, function ($db) use ($id, $kitap_adi, $yazar, $stok) {
                $st = $db->prepare("SELECT toplam_stok, mevcut_stok FROM kitaplar WHERE id = ? FOR UPDATE");
                $st->execute([$id]);
                $eski = $st->fetch();
                if (!$eski) throw new RuntimeException('Kitap bulunamadı.');

                $oduncteki = (int)$eski['toplam_stok'] - (int)$eski['mevcut_stok'];
                if ($stok < $oduncteki) {
                    throw new RuntimeException("Bu kitaptan şu anda $oduncteki adet ödünçte. Toplam stok $oduncteki adetten az olamaz.");
                }
                $db->prepare("UPDATE kitaplar SET kitap_adi = ?, yazar = ?, toplam_stok = ?, mevcut_stok = ? WHERE id = ?")
                   ->execute([$kitap_adi, $yazar, $stok, $stok - $oduncteki, $id]);
            }, 'Kitap güncellendi.');
        }
        yonlendir($geri);
    }

    // Silme
    if (isset($_POST['sil'])) {
        $sil_id = (int)$_POST['sil'];
        islem_yap($db, function ($db) use ($sil_id) {
            $st = $db->prepare("SELECT COUNT(*) FROM odunc_islemleri WHERE kitap_id = ?");
            $st->execute([$sil_id]);
            if ((int)$st->fetchColumn() > 0) {
                throw new RuntimeException('Bu kitabın ödünç kayıtları olduğu için silinemez. Önce ilgili ödünç kayıtlarını silmeniz gerekir.');
            }
            $db->prepare("DELETE FROM kitaplar WHERE id = ?")->execute([$sil_id]);
        }, 'Kitap silindi.');
        yonlendir($geri);
    }
}

// ---------- Veri ----------
$duzenle_kitap = null;
$duzenle_odunc_adet = 0;
if (isset($_GET['duzenle_id'])) {
    $st = $db->prepare("SELECT * FROM kitaplar WHERE id = ?");
    $st->execute([(int)$_GET['duzenle_id']]);
    $duzenle_kitap = $st->fetch() ?: null;
    if ($duzenle_kitap) {
        $duzenle_odunc_adet = (int)$duzenle_kitap['toplam_stok'] - (int)$duzenle_kitap['mevcut_stok'];
    }
}

$q = trim($_GET['q'] ?? '');
$where = '';
$par = [];
if ($q !== '') {
    $where = 'WHERE kitap_adi LIKE ? OR yazar LIKE ?';
    $par = ["%$q%", "%$q%"];
}
$st = $db->prepare("SELECT COUNT(*) FROM kitaplar $where");
$st->execute($par);
$kayit_sayisi = (int)$st->fetchColumn();
[$sayfa, $limit, $offset, $son_sayfa] = sayfa_hesapla($kayit_sayisi);

$st = $db->prepare("SELECT * FROM kitaplar $where ORDER BY id DESC LIMIT $limit OFFSET $offset");
$st->execute($par);
$kitaplar = $st->fetchAll();

$sayfa_baslik = 'Kitap ve stok';
require 'header.php';
?>

<div class="sayfa-baslik">
    <div>
        <h1>Kitap ve stok</h1>
        <p>Envanteri yönetin, kaç nüshanın rafta olduğunu takip edin.</p>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="panel yapiskan <?= $duzenle_kitap ? 'duzenleme' : '' ?>">
            <div class="panel-baslik">
                <h2><?= $duzenle_kitap ? 'Kitabı düzenle' : 'Yeni kitap ekle' ?></h2>
                <?php if ($duzenle_kitap): ?>
                    <a href="kitaplar.php" class="btn-close" aria-label="Düzenlemeyi kapat"></a>
                <?php endif; ?>
            </div>

            <form method="POST">
                <?= csrf_field() ?>
                <?php if ($duzenle_kitap): ?>
                    <input type="hidden" name="id" value="<?= (int)$duzenle_kitap['id'] ?>">
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label" for="kitap_adi">Kitap adı</label>
                    <input type="text" id="kitap_adi" name="kitap_adi" class="form-control" maxlength="200" placeholder="Örn: Suç ve Ceza" value="<?= e($duzenle_kitap['kitap_adi'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="yazar">Yazar</label>
                    <input type="text" id="yazar" name="yazar" class="form-control" maxlength="150" placeholder="Örn: Dostoyevski" value="<?= e($duzenle_kitap['yazar'] ?? '') ?>" required>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="stok">Toplam stok (adet)</label>
                    <input type="number" id="stok" name="stok" class="form-control" min="<?= max(1, $duzenle_odunc_adet) ?>" placeholder="1" value="<?= e($duzenle_kitap['toplam_stok'] ?? '') ?>" required>
                    <?php if ($duzenle_kitap && $duzenle_odunc_adet > 0): ?>
                        <div class="form-text"><?= $duzenle_odunc_adet ?> adet şu an ödünçte, bu yüzden stok bunun altına düşürülemez.</div>
                    <?php endif; ?>
                </div>

                <?php if ($duzenle_kitap): ?>
                    <button type="submit" name="guncelle" class="btn btn-warning fw-semibold w-100">Değişiklikleri kaydet</button>
                <?php else: ?>
                    <button type="submit" name="ekle" class="btn btn-primary w-100">Kitabı kaydet</button>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="panel">
            <div class="panel-baslik">
                <h2>Envanter <span class="text-muted fs-6 fw-normal numara">(<?= $kayit_sayisi ?>)</span></h2>
                <form class="arama" method="GET" role="search">
                    <input type="search" name="q" class="form-control" placeholder="Kitap veya yazar ara" value="<?= e($q) ?>" aria-label="Kitap veya yazar ara">
                    <button class="btn btn-outline-primary" type="submit" aria-label="Ara"><i class="bi bi-search"></i></button>
                </form>
            </div>

            <?php if (empty($kitaplar)): ?>
                <div class="bos">
                    <i class="bi bi-journal-x"></i>
                    <?= $q !== '' ? 'Aramanızla eşleşen kitap bulunamadı.' : 'Envanter boş. Soldaki formdan ilk kitabı ekleyin.' ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Kitap</th>
                                <th>Rafta</th>
                                <th class="text-end">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($kitaplar as $k):
                            $oran = $k['toplam_stok'] > 0 ? round($k['mevcut_stok'] / $k['toplam_stok'] * 100) : 0;
                        ?>
                            <tr>
                                <td>
                                    <span class="fw-semibold"><?= e($k['kitap_adi']) ?></span>
                                    <span class="alt-yazi"><?= e($k['yazar']) ?></span>
                                </td>
                                <td>
                                    <span class="numara fw-semibold <?= $k['mevcut_stok'] > 0 ? '' : 'text-danger' ?>"><?= (int)$k['mevcut_stok'] ?></span>
                                    <span class="text-muted numara">/ <?= (int)$k['toplam_stok'] ?></span>
                                    <div class="stok-cubuk <?= $k['mevcut_stok'] > 0 ? '' : 'bitti' ?>"><span style="width: <?= $oran ?>%"></span></div>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="?duzenle_id=<?= (int)$k['id'] ?>" class="btn btn-outline-primary btn-sm" title="Düzenle" aria-label="Düzenle"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" class="inline-form" data-onay="Bu kitap silinsin mi?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="sil" value="<?= (int)$k['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Sil" aria-label="Sil"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?= sayfalama($sayfa, $son_sayfa) ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require 'footer.php'; ?>
