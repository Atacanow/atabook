<?php
require 'db.php';

/** Stoktan 1 düşer; rafta kopya yoksa işlemi iptal eder (yarış durumuna karşı atomik). */
function stok_dus(PDO $db, int $kitap_id): void
{
    $st = $db->prepare("UPDATE kitaplar SET mevcut_stok = mevcut_stok - 1 WHERE id = ? AND mevcut_stok > 0");
    $st->execute([$kitap_id]);
    if ($st->rowCount() === 0) {
        throw new RuntimeException('Seçilen kitabın rafta mevcut kopyası kalmadı.');
    }
}

/** Stoğa 1 ekler (toplam stoğu aşmaz). */
function stok_ekle(PDO $db, int $kitap_id): void
{
    $db->prepare("UPDATE kitaplar SET mevcut_stok = mevcut_stok + 1 WHERE id = ? AND mevcut_stok < toplam_stok")
       ->execute([$kitap_id]);
}

// ---------- İşlemler (HTML çıktısından önce) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bugun = date('Y-m-d');

    // Yeni ödünç verme
    if (isset($_POST['odunc_ver'])) {
        $uye_id     = (int)($_POST['uye_id'] ?? 0);
        $kitap_id   = (int)($_POST['kitap_id'] ?? 0);
        $son_teslim = $_POST['son_teslim'] ?? '';

        if (!gecerli_tarih($son_teslim) || $son_teslim < $bugun) {
            flash('danger', 'Son teslim tarihi geçerli olmalı ve bugünden önce olamaz.');
            yonlendir('odunc.php');
        }

        islem_yap($db, function ($db) use ($uye_id, $kitap_id, $son_teslim, $bugun) {
            // Üyeyi kilitle: aynı üye için eşzamanlı işlemler sıraya girer
            $st = $db->prepare("SELECT id FROM uyeler WHERE id = ? FOR UPDATE");
            $st->execute([$uye_id]);
            if (!$st->fetchColumn()) throw new RuntimeException('Üye bulunamadı.');

            $st = $db->prepare("SELECT COUNT(*) FROM odunc_islemleri WHERE uye_id = ? AND durum = 'oduncte'");
            $st->execute([$uye_id]);
            if ((int)$st->fetchColumn() >= MAKS_AKTIF_ODUNC) {
                throw new RuntimeException('Bu üyenin elinde zaten en fazla izin verilen ' . MAKS_AKTIF_ODUNC . ' kitap var.');
            }

            $st = $db->prepare("SELECT COUNT(*) FROM odunc_islemleri WHERE uye_id = ? AND kitap_id = ? AND durum = 'oduncte'");
            $st->execute([$uye_id, $kitap_id]);
            if ((int)$st->fetchColumn() > 0) {
                throw new RuntimeException('Bu üye aynı kitabı zaten ödünç almış.');
            }

            stok_dus($db, $kitap_id);
            $db->prepare("INSERT INTO odunc_islemleri (uye_id, kitap_id, verilis_tarihi, son_teslim_tarihi) VALUES (?, ?, ?, ?)")
               ->execute([$uye_id, $kitap_id, $bugun, $son_teslim]);
        }, 'Ödünç işlemi kaydedildi.');
        yonlendir('odunc.php');
    }

    // Kayıt düzenleme
    if (isset($_POST['odunc_guncelle'])) {
        $id         = (int)($_POST['id'] ?? 0);
        $uye_id     = (int)($_POST['uye_id'] ?? 0);
        $kitap_id   = (int)($_POST['kitap_id'] ?? 0);
        $son_teslim = $_POST['son_teslim'] ?? '';
        $durum      = $_POST['durum'] ?? '';

        if (!in_array($durum, ['oduncte', 'iade_edildi'], true) || !gecerli_tarih($son_teslim)) {
            flash('danger', 'Durum veya son teslim tarihi geçersiz.');
            yonlendir("odunc.php?duzenle_id=$id");
        }

        islem_yap($db, function ($db) use ($id, $uye_id, $kitap_id, $son_teslim, $durum) {
            $st = $db->prepare("SELECT * FROM odunc_islemleri WHERE id = ? FOR UPDATE");
            $st->execute([$id]);
            $eski = $st->fetch();
            if (!$eski) throw new RuntimeException('Kayıt bulunamadı.');

            if ($son_teslim < $eski['verilis_tarihi']) {
                throw new RuntimeException('Son teslim tarihi veriliş tarihinden (' . tarih($eski['verilis_tarihi']) . ') önce olamaz.');
            }

            // Eski kayıt ödünçteyse kitabı önce rafa geri koy
            if ($eski['durum'] === 'oduncte') {
                stok_ekle($db, (int)$eski['kitap_id']);
            }

            if ($durum === 'oduncte') {
                stok_dus($db, $kitap_id);      // yeni kitap için stok kontrolü burada
                $iade_tarihi = null;
                $ceza = 0;
            } else {
                $iade_tarihi = $eski['iade_tarihi'] ?: date('Y-m-d');
                $ceza = gecikme_cezasi($son_teslim, $iade_tarihi);
            }

            $db->prepare("UPDATE odunc_islemleri SET uye_id = ?, kitap_id = ?, son_teslim_tarihi = ?, iade_tarihi = ?, gecikme_cezasi = ?, durum = ? WHERE id = ?")
               ->execute([$uye_id, $kitap_id, $son_teslim, $iade_tarihi, $ceza, $durum, $id]);
        }, 'Kayıt güncellendi.');
        yonlendir('odunc.php');
    }

    // İade alma
    if (isset($_POST['iade_al'])) {
        $islem_id = (int)$_POST['iade_al'];
        islem_yap($db, function ($db) use ($islem_id, $bugun) {
            $st = $db->prepare("SELECT * FROM odunc_islemleri WHERE id = ? AND durum = 'oduncte' FOR UPDATE");
            $st->execute([$islem_id]);
            $islem = $st->fetch();
            if (!$islem) throw new RuntimeException('Bu kayıt zaten iade edilmiş veya bulunamadı.');

            $ceza = gecikme_cezasi($islem['son_teslim_tarihi'], $bugun);
            $db->prepare("UPDATE odunc_islemleri SET iade_tarihi = ?, gecikme_cezasi = ?, durum = 'iade_edildi' WHERE id = ?")
               ->execute([$bugun, $ceza, $islem_id]);
            stok_ekle($db, (int)$islem['kitap_id']);

            return $ceza > 0
                ? "İade alındı. Gecikme cezası: $ceza TL."
                : 'İade alındı.';
        }, 'İade alındı.');
        yonlendir('odunc.php');
    }

    // Kayıt silme
    if (isset($_POST['sil'])) {
        $sil_id = (int)$_POST['sil'];
        islem_yap($db, function ($db) use ($sil_id) {
            $st = $db->prepare("SELECT * FROM odunc_islemleri WHERE id = ? FOR UPDATE");
            $st->execute([$sil_id]);
            $islem = $st->fetch();
            if (!$islem) throw new RuntimeException('Kayıt bulunamadı.');

            if ($islem['durum'] === 'oduncte') {
                stok_ekle($db, (int)$islem['kitap_id']);
            }
            $db->prepare("DELETE FROM odunc_islemleri WHERE id = ?")->execute([$sil_id]);
        }, 'Kayıt silindi.');
        yonlendir('odunc.php');
    }
}

// ---------- Veri ----------
$bugun = date('Y-m-d');

$duzenle_odunc = null;
if (isset($_GET['duzenle_id'])) {
    $st = $db->prepare("SELECT * FROM odunc_islemleri WHERE id = ?");
    $st->execute([(int)$_GET['duzenle_id']]);
    $duzenle_odunc = $st->fetch() ?: null;
}

$uyeler = $db->query("SELECT id, ogr_no, ad_soyad FROM uyeler ORDER BY ad_soyad")->fetchAll();
if ($duzenle_odunc) {
    $liste_kitaplar = $db->query("SELECT id, kitap_adi, mevcut_stok FROM kitaplar ORDER BY kitap_adi")->fetchAll();
} else {
    $liste_kitaplar = $db->query("SELECT id, kitap_adi, mevcut_stok FROM kitaplar WHERE mevcut_stok > 0 ORDER BY kitap_adi")->fetchAll();
}

// Sekme sayıları
$st = $db->prepare("
    SELECT COUNT(*) AS tumu,
           COALESCE(SUM(durum = 'oduncte'), 0) AS oduncte,
           COALESCE(SUM(durum = 'oduncte' AND son_teslim_tarihi < ?), 0) AS geciken,
           COALESCE(SUM(durum = 'iade_edildi'), 0) AS iade
    FROM odunc_islemleri
");
$st->execute([$bugun]);
$sayilar = array_map('intval', $st->fetch());

// Filtre + arama
$filtre = $_GET['filtre'] ?? 'tumu';
if (!in_array($filtre, ['tumu', 'oduncte', 'geciken', 'iade'], true)) $filtre = 'tumu';
$q = trim($_GET['q'] ?? '');

$kosullar = [];
$par = [];
if ($filtre === 'oduncte') {
    $kosullar[] = "o.durum = 'oduncte'";
} elseif ($filtre === 'geciken') {
    $kosullar[] = "o.durum = 'oduncte' AND o.son_teslim_tarihi < ?";
    $par[] = $bugun;
} elseif ($filtre === 'iade') {
    $kosullar[] = "o.durum = 'iade_edildi'";
}
if ($q !== '') {
    $kosullar[] = "(u.ad_soyad LIKE ? OR u.ogr_no LIKE ? OR k.kitap_adi LIKE ?)";
    array_push($par, "%$q%", "%$q%", "%$q%");
}
$where = $kosullar ? 'WHERE ' . implode(' AND ', $kosullar) : '';

$st = $db->prepare("
    SELECT COUNT(*) FROM odunc_islemleri o
    JOIN uyeler u ON o.uye_id = u.id
    JOIN kitaplar k ON o.kitap_id = k.id
    $where
");
$st->execute($par);
$kayit_sayisi = (int)$st->fetchColumn();
[$sayfa, $limit, $offset, $son_sayfa] = sayfa_hesapla($kayit_sayisi);

// Aktif kayıtlar üstte (süresi en yakın/geçen önce), iade edilenler altta
$st = $db->prepare("
    SELECT o.*, u.ad_soyad, u.ogr_no, k.kitap_adi
    FROM odunc_islemleri o
    JOIN uyeler u ON o.uye_id = u.id
    JOIN kitaplar k ON o.kitap_id = k.id
    $where
    ORDER BY (o.durum = 'oduncte') DESC,
             CASE WHEN o.durum = 'oduncte' THEN o.son_teslim_tarihi END ASC,
             o.id DESC
    LIMIT $limit OFFSET $offset
");
$st->execute($par);
$islemler = $st->fetchAll();

$sekmeler = [
    'tumu'    => 'Tümü',
    'oduncte' => 'Ödünçte',
    'geciken' => 'Gecikenler',
    'iade'    => 'İade edilen',
];

$sayfa_baslik = 'Ödünç ve iade';
require 'header.php';
?>

<div class="sayfa-baslik">
    <div>
        <h1>Ödünç ve iade takibi</h1>
        <p>Kitap verin, iade alın; gecikme cezası otomatik hesaplanır.</p>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="panel yapiskan <?= $duzenle_odunc ? 'duzenleme' : '' ?>">
            <div class="panel-baslik">
                <h2><?= $duzenle_odunc ? 'Kaydı düzenle' : 'Kitap ödünç ver' ?></h2>
                <?php if ($duzenle_odunc): ?>
                    <a href="odunc.php" class="btn-close" aria-label="Düzenlemeyi kapat"></a>
                <?php endif; ?>
            </div>

            <?php if (empty($uyeler)): ?>
                <div class="alert alert-warning mb-0">Ödünç vermek için önce bir <a href="uyeler.php">üye ekleyin</a>.</div>
            <?php elseif (empty($liste_kitaplar)): ?>
                <div class="alert alert-warning mb-0">Rafta ödünç verilebilecek kitap yok. <a href="kitaplar.php">Kitap ekleyin</a> veya stokları kontrol edin.</div>
            <?php else: ?>
            <form method="POST">
                <?= csrf_field() ?>
                <?php if ($duzenle_odunc): ?>
                    <input type="hidden" name="id" value="<?= (int)$duzenle_odunc['id'] ?>">
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label" for="uye_id">Üye</label>
                    <select id="uye_id" name="uye_id" class="form-select" required>
                        <?php foreach ($uyeler as $u): ?>
                            <option value="<?= (int)$u['id'] ?>" <?= ($duzenle_odunc && $duzenle_odunc['uye_id'] == $u['id']) ? 'selected' : '' ?>>
                                <?= e($u['ad_soyad'] . ' (' . $u['ogr_no'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="kitap_id">Kitap</label>
                    <select id="kitap_id" name="kitap_id" class="form-select" required>
                        <?php foreach ($liste_kitaplar as $k): ?>
                            <option value="<?= (int)$k['id'] ?>" <?= ($duzenle_odunc && $duzenle_odunc['kitap_id'] == $k['id']) ? 'selected' : '' ?>>
                                <?= e($k['kitap_adi']) ?> (rafta: <?= (int)$k['mevcut_stok'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="son_teslim">Son teslim tarihi</label>
                    <input type="date" id="son_teslim" name="son_teslim" class="form-control"
                           <?= $duzenle_odunc ? '' : 'min="' . $bugun . '"' ?>
                           value="<?= e($duzenle_odunc ? $duzenle_odunc['son_teslim_tarihi'] : date('Y-m-d', strtotime('+' . VARSAYILAN_ODUNC_GUN . ' days'))) ?>" required>
                </div>

                <?php if ($duzenle_odunc): ?>
                    <div class="mb-4">
                        <label class="form-label" for="durum">Durum</label>
                        <select id="durum" name="durum" class="form-select">
                            <option value="oduncte" <?= $duzenle_odunc['durum'] === 'oduncte' ? 'selected' : '' ?>>Ödünçte (üyede)</option>
                            <option value="iade_edildi" <?= $duzenle_odunc['durum'] === 'iade_edildi' ? 'selected' : '' ?>>İade edildi</option>
                        </select>
                        <div class="form-text">Durumu değiştirdiğinizde stok ve ceza otomatik güncellenir.</div>
                    </div>
                    <button type="submit" name="odunc_guncelle" class="btn btn-warning fw-semibold w-100">Kaydı güncelle</button>
                <?php else: ?>
                    <button type="submit" name="odunc_ver" class="btn btn-primary w-100 mt-1">Ödünç ver</button>
                <?php endif; ?>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="panel">
            <div class="panel-baslik">
                <h2>Kayıtlar</h2>
                <form class="arama" method="GET" role="search">
                    <?php if ($filtre !== 'tumu'): ?><input type="hidden" name="filtre" value="<?= e($filtre) ?>"><?php endif; ?>
                    <input type="search" name="q" class="form-control" placeholder="Üye, numara veya kitap" value="<?= e($q) ?>" aria-label="Kayıt ara">
                    <button class="btn btn-outline-primary" type="submit" aria-label="Ara"><i class="bi bi-search"></i></button>
                </form>
            </div>

            <nav class="sekmeler" aria-label="Kayıt filtresi">
                <?php foreach ($sekmeler as $anahtar => $etiket): ?>
                    <a href="?filtre=<?= $anahtar ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="<?= $filtre === $anahtar ? 'aktif' : '' ?>">
                        <?= $etiket ?><span class="sayi"><?= $sayilar[$anahtar] ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <?php if (empty($islemler)): ?>
                <div class="bos">
                    <i class="bi bi-inbox"></i>
                    <?= ($q !== '' || $filtre !== 'tumu') ? 'Bu filtreyle eşleşen kayıt yok.' : 'Henüz ödünç kaydı yok. Soldaki formdan ilk kaydı oluşturun.' ?>
                </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Üye</th>
                            <th>Kitap</th>
                            <th>Son teslim</th>
                            <th>Durum</th>
                            <th>Ceza</th>
                            <th class="text-end">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($islemler as $islem):
                        $aktif = $islem['durum'] === 'oduncte';
                        $gun   = $aktif ? gecikme_gun($islem['son_teslim_tarihi']) : 0;
                        $ceza  = $aktif ? $gun * GUNLUK_CEZA : (int)$islem['gecikme_cezasi'];
                    ?>
                        <tr>
                            <td>
                                <span class="fw-semibold"><?= e($islem['ad_soyad']) ?></span>
                                <span class="alt-yazi numara"><?= e($islem['ogr_no']) ?></span>
                            </td>
                            <td><?= e($islem['kitap_adi']) ?></td>
                            <td class="numara"><?= tarih($islem['son_teslim_tarihi']) ?></td>
                            <td>
                                <?php if ($aktif && $gun > 0): ?>
                                    <span class="durum durum-late"><?= $gun ?> gün gecikti</span>
                                <?php elseif ($aktif): ?>
                                    <span class="durum durum-warn">Ödünçte</span>
                                <?php else: ?>
                                    <span class="durum durum-ok">İade edildi</span>
                                    <span class="alt-yazi numara"><?= tarih($islem['iade_tarihi']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="numara">
                                <?= $ceza > 0 ? '<strong class="text-danger">' . $ceza . ' TL</strong>' : '<span class="text-muted">-</span>' ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php if ($aktif): ?>
                                    <form method="POST" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="iade_al" value="<?= (int)$islem['id'] ?>">
                                        <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check2-circle"></i> İade al</button>
                                    </form>
                                <?php endif; ?>
                                <a href="?duzenle_id=<?= (int)$islem['id'] ?>" class="btn btn-outline-primary btn-sm" title="Düzenle" aria-label="Düzenle"><i class="bi bi-pencil"></i></a>
                                <form method="POST" class="inline-form" data-onay="Bu kayıt silinsin mi?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="sil" value="<?= (int)$islem['id'] ?>">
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
