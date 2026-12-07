<?php
require 'db.php';

/** Stoktan 1 düşer; rafta kopya yoksa işlemi iptal eder (yarış durumuna karşı atomik). */
function stok_dus(PDO $db, int $kitap_id): void
{
    $st = $db->prepare("UPDATE kitaplar SET mevcut_stok = mevcut_stok - 1 WHERE id = ? AND mevcut_stok > 0");
    $st->execute([$kitap_id]);
    if ($st->rowCount() === 0) {
        $var = $db->prepare("SELECT COUNT(*) FROM kitaplar WHERE id = ?");
        $var->execute([$kitap_id]);
        throw new RuntimeException((int)$var->fetchColumn() === 0
            ? 'Kitap bulunamadı.'
            : 'Seçilen kitabın rafta mevcut kopyası kalmadı.');
    }
}

/** Stoğa 1 ekler (toplam stoğu aşmaz). */
function stok_ekle(PDO $db, int $kitap_id): void
{
    $db->prepare("UPDATE kitaplar SET mevcut_stok = mevcut_stok + 1 WHERE id = ? AND mevcut_stok < toplam_stok")
       ->execute([$kitap_id]);
}

/**
 * Üyenin bu kitabı alabilir olduğunu doğrular (üye var mı, limit, aynı kitap).
 * $haric_id: düzenlenen kaydın kendisi sayılmasın diye.
 */
function uye_alabilir_mi(PDO $db, int $uye_id, int $kitap_id, int $haric_id = 0): void
{
    // Üyeyi kilitle: aynı üye için eşzamanlı işlemler sıraya girer
    $st = $db->prepare("SELECT id FROM uyeler WHERE id = ? FOR UPDATE");
    $st->execute([$uye_id]);
    if (!$st->fetchColumn()) throw new RuntimeException('Üye bulunamadı.');

    $st = $db->prepare("SELECT COUNT(*) FROM odunc_islemleri WHERE uye_id = ? AND durum = 'oduncte' AND id <> ?");
    $st->execute([$uye_id, $haric_id]);
    if ((int)$st->fetchColumn() >= MAKS_AKTIF_ODUNC) {
        throw new RuntimeException('Bu üyenin elinde zaten en fazla izin verilen ' . MAKS_AKTIF_ODUNC . ' kitap var.');
    }

    $st = $db->prepare("SELECT COUNT(*) FROM odunc_islemleri WHERE uye_id = ? AND kitap_id = ? AND durum = 'oduncte' AND id <> ?");
    $st->execute([$uye_id, $kitap_id, $haric_id]);
    if ((int)$st->fetchColumn() > 0) {
        throw new RuntimeException('Bu üye aynı kitabı zaten ödünç almış.');
    }
}

/** Günlük kaydı için "Üye / Kitap" özeti. */
function kayit_ozeti(PDO $db, int $uye_id, int $kitap_id): string
{
    $st = $db->prepare("SELECT (SELECT ad_soyad FROM uyeler WHERE id = ?) AS u, (SELECT kitap_adi FROM kitaplar WHERE id = ?) AS k");
    $st->execute([$uye_id, $kitap_id]);
    $r = $st->fetch();
    return ($r['u'] ?? '?') . ' / ' . ($r['k'] ?? '?');
}

/** İşlem sonrası dönülecek sayfa: yalnızca uygulama içi, bilinen sayfalar. */
function geri_url(): string
{
    $g = $_POST['geri'] ?? '';
    return preg_match('/^(odunc|uyeler|index)\.php(\?[a-z_]+=[0-9a-z_]+(&[a-z_]+=[0-9a-z_]+)*)?$/', $g) ? $g : 'odunc.php';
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
            eski_sakla();
            yonlendir('odunc.php');
        }
        if ($son_teslim > date('Y-m-d', strtotime('+180 days'))) {
            flash('danger', 'Son teslim tarihi en fazla 180 gün sonrası olabilir.');
            eski_sakla();
            yonlendir('odunc.php');
        }

        $fis_id = 0;
        $ok = islem_yap($db, function ($db) use ($uye_id, $kitap_id, $son_teslim, $bugun, &$fis_id) {
            uye_alabilir_mi($db, $uye_id, $kitap_id);
            stok_dus($db, $kitap_id);
            $db->prepare("INSERT INTO odunc_islemleri (uye_id, kitap_id, verilis_tarihi, son_teslim_tarihi) VALUES (?, ?, ?, ?)")
               ->execute([$uye_id, $kitap_id, $bugun, $son_teslim]);
            $fis_id = (int)$db->lastInsertId();
            gunluk_yaz($db, 'odunc', 'Ödünç verildi: ' . kayit_ozeti($db, $uye_id, $kitap_id) . ' (son teslim ' . tarih($son_teslim) . ')');
            return 'Ödünç işlemi kaydedildi. Son teslim: ' . tarih($son_teslim) . '.';
        }, 'Ödünç işlemi kaydedildi.', function () use (&$fis_id) {
            return $fis_id ? ['etiket' => 'Fişi yazdır', 'url' => 'fis.php?id=' . $fis_id] : null;
        });
        if (!$ok) eski_sakla();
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

        $ok = islem_yap($db, function ($db) use ($id, $uye_id, $kitap_id, $son_teslim, $durum) {
            $st = $db->prepare("SELECT * FROM odunc_islemleri WHERE id = ? FOR UPDATE");
            $st->execute([$id]);
            $eski = $st->fetch();
            if (!$eski) throw new RuntimeException('Kayıt bulunamadı.');

            if ($son_teslim < $eski['verilis_tarihi']) {
                throw new RuntimeException('Son teslim tarihi veriliş tarihinden (' . tarih($eski['verilis_tarihi']) . ') önce olamaz.');
            }

            if ($durum === 'oduncte') {
                // Üye/kitap değişmiş ya da kayıt yeniden ödünce alınıyor olabilir: kuralları yeniden uygula
                uye_alabilir_mi($db, $uye_id, $kitap_id, $id);
            } else {
                $st = $db->prepare("SELECT COUNT(*) FROM uyeler WHERE id = ?");
                $st->execute([$uye_id]);
                if (!(int)$st->fetchColumn()) throw new RuntimeException('Üye bulunamadı.');
                $st = $db->prepare("SELECT COUNT(*) FROM kitaplar WHERE id = ?");
                $st->execute([$kitap_id]);
                if (!(int)$st->fetchColumn()) throw new RuntimeException('Kitap bulunamadı.');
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
            // Ceza tutarı değiştiyse tahsilat durumu sıfırlanır
            $odendi = ($ceza > 0 && $ceza === (int)$eski['gecikme_cezasi']) ? (int)$eski['ceza_odendi'] : 0;

            $db->prepare("UPDATE odunc_islemleri SET uye_id = ?, kitap_id = ?, son_teslim_tarihi = ?, iade_tarihi = ?, gecikme_cezasi = ?, ceza_odendi = ?, durum = ? WHERE id = ?")
               ->execute([$uye_id, $kitap_id, $son_teslim, $iade_tarihi, $ceza, $odendi, $durum, $id]);
            gunluk_yaz($db, 'odunc', "Ödünç kaydı #$id düzenlendi: " . kayit_ozeti($db, $uye_id, $kitap_id) . ' (' . ($durum === 'oduncte' ? 'ödünçte' : 'iade edildi') . ', son teslim ' . tarih($son_teslim) . ')');
        }, 'Kayıt güncellendi.');
        yonlendir($ok ? 'odunc.php' : "odunc.php?duzenle_id=$id");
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
            $db->prepare("UPDATE odunc_islemleri SET iade_tarihi = ?, gecikme_cezasi = ?, ceza_odendi = 0, durum = 'iade_edildi' WHERE id = ?")
               ->execute([$bugun, $ceza, $islem_id]);
            stok_ekle($db, (int)$islem['kitap_id']);
            gunluk_yaz($db, 'iade', 'İade alındı: ' . kayit_ozeti($db, (int)$islem['uye_id'], (int)$islem['kitap_id']) . ($ceza > 0 ? ' — gecikme cezası ' . para($ceza) : ''));

            return $ceza > 0
                ? 'İade alındı. Gecikme cezası: ' . para($ceza) . ' (Cezalar sekmesinden tahsil edildi olarak işaretleyebilirsiniz).'
                : 'İade alındı, gecikme yok.';
        }, 'İade alındı.', fn() => ['etiket' => 'Fişi yazdır', 'url' => 'fis.php?id=' . $islem_id]);
        yonlendir(geri_url());
    }

    // Süre uzatma
    if (isset($_POST['uzat'])) {
        $islem_id = (int)$_POST['uzat'];
        islem_yap($db, function ($db) use ($islem_id, $bugun) {
            $st = $db->prepare("SELECT * FROM odunc_islemleri WHERE id = ? AND durum = 'oduncte' FOR UPDATE");
            $st->execute([$islem_id]);
            $islem = $st->fetch();
            if (!$islem) throw new RuntimeException('Yalnızca ödünçteki kayıtların süresi uzatılabilir.');
            if ($islem['son_teslim_tarihi'] < $bugun) {
                throw new RuntimeException('Süresi geçmiş bir ödüncün süresi uzatılamaz. Önce iade alın.');
            }
            if ((int)$islem['uzatma_sayisi'] >= MAKS_UZATMA) {
                throw new RuntimeException('Bu ödünç en fazla ' . MAKS_UZATMA . ' kez uzatılabilir.');
            }
            $yeni = date('Y-m-d', strtotime($islem['son_teslim_tarihi'] . ' +' . UZATMA_GUN . ' days'));
            $db->prepare("UPDATE odunc_islemleri SET son_teslim_tarihi = ?, uzatma_sayisi = uzatma_sayisi + 1 WHERE id = ?")
               ->execute([$yeni, $islem_id]);
            gunluk_yaz($db, 'uzatma', 'Süre uzatıldı: ' . kayit_ozeti($db, (int)$islem['uye_id'], (int)$islem['kitap_id']) . ' (yeni son teslim ' . tarih($yeni) . ')');
            return 'Süre ' . UZATMA_GUN . ' gün uzatıldı. Yeni son teslim: ' . tarih($yeni) . '.';
        }, 'Süre uzatıldı.');
        yonlendir(geri_url());
    }

    // Ceza tahsil edildi
    if (isset($_POST['ceza_tahsil'])) {
        $islem_id = (int)$_POST['ceza_tahsil'];
        islem_yap($db, function ($db) use ($islem_id) {
            $st = $db->prepare("UPDATE odunc_islemleri SET ceza_odendi = 1
                                WHERE id = ? AND durum = 'iade_edildi' AND gecikme_cezasi > 0 AND ceza_odendi = 0");
            $st->execute([$islem_id]);
            if ($st->rowCount() === 0) throw new RuntimeException('Bu kayıtta tahsil edilecek ceza yok.');
            $r = $db->prepare("SELECT uye_id, kitap_id, gecikme_cezasi FROM odunc_islemleri WHERE id = ?");
            $r->execute([$islem_id]);
            $k = $r->fetch();
            gunluk_yaz($db, 'ceza', 'Ceza tahsil edildi: ' . kayit_ozeti($db, (int)$k['uye_id'], (int)$k['kitap_id']) . ' — ' . para((int)$k['gecikme_cezasi']));
        }, 'Ceza tahsil edildi olarak işaretlendi.');
        yonlendir(geri_url());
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
            gunluk_yaz($db, 'odunc', "Ödünç kaydı #$sil_id silindi: " . kayit_ozeti($db, (int)$islem['uye_id'], (int)$islem['kitap_id']));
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
           COALESCE(SUM(durum = 'iade_edildi'), 0) AS iade,
           COALESCE(SUM(durum = 'iade_edildi' AND gecikme_cezasi > 0 AND ceza_odendi = 0), 0) AS ceza
    FROM odunc_islemleri
");
$st->execute([$bugun]);
$sayilar = array_map('intval', $st->fetch());

// Filtre + arama
$filtre = $_GET['filtre'] ?? 'tumu';
if (!in_array($filtre, ['tumu', 'oduncte', 'geciken', 'iade', 'ceza'], true)) $filtre = 'tumu';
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
} elseif ($filtre === 'ceza') {
    $kosullar[] = "o.durum = 'iade_edildi' AND o.gecikme_cezasi > 0 AND o.ceza_odendi = 0";
}
if ($q !== '') {
    $kosullar[] = "(u.ad_soyad LIKE ? OR u.ogr_no LIKE ? OR k.kitap_adi LIKE ?)";
    array_push($par, like($q), like($q), like($q));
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
    SELECT o.*, u.ad_soyad, u.ogr_no, u.telefon, k.kitap_adi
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
    'ceza'    => 'Tahsil bekleyen ceza',
];

// Form ön değerleri: hatalı gönderim > düzenlenen kayıt > bağlantıdan gelen (?uye_id=, ?kitap_id=)
$sec_uye   = (int)eski('uye_id', $duzenle_odunc['uye_id'] ?? ($_GET['uye_id'] ?? 0));
$sec_kitap = (int)eski('kitap_id', $duzenle_odunc['kitap_id'] ?? ($_GET['kitap_id'] ?? 0));
$sec_tarih = eski('son_teslim', $duzenle_odunc['son_teslim_tarihi'] ?? date('Y-m-d', strtotime('+' . VARSAYILAN_ODUNC_GUN . ' days')));

$sayfa_baslik = 'Ödünç ve iade';
require 'header.php';
?>

<div class="sayfa-baslik">
    <div>
        <h1>Ödünç ve iade takibi</h1>
        <p>Kitap verin, iade alın; gecikme cezası otomatik hesaplanır.</p>
    </div>
    <a href="<?= e('disa_aktar.php?tur=odunc' . ($filtre !== 'tumu' ? '&filtre=' . $filtre : '')) ?>" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i> Excel'e aktar (CSV)</a>
</div>

<div class="row g-4">
    <div class="col-lg-4 col-xxl-3">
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
                    <select id="uye_id" name="uye_id" class="form-select ara-sec" required data-placeholder="İsim veya numara yazın">
                        <option value="">Üye seçin…</option>
                        <?php foreach ($uyeler as $u): ?>
                            <option value="<?= (int)$u['id'] ?>" <?= $sec_uye === (int)$u['id'] ? 'selected' : '' ?>>
                                <?= e($u['ad_soyad'] . ' (' . $u['ogr_no'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="kitap_id">Kitap</label>
                    <select id="kitap_id" name="kitap_id" class="form-select ara-sec" required data-placeholder="Kitap adı yazın">
                        <option value="">Kitap seçin…</option>
                        <?php foreach ($liste_kitaplar as $k): ?>
                            <option value="<?= (int)$k['id'] ?>" <?= $sec_kitap === (int)$k['id'] ? 'selected' : '' ?>>
                                <?= e($k['kitap_adi']) ?> (rafta: <?= (int)$k['mevcut_stok'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="son_teslim">Son teslim tarihi</label>
                    <input type="date" id="son_teslim" name="son_teslim" class="form-control"
                           <?= $duzenle_odunc ? '' : 'min="' . $bugun . '"' ?>
                           value="<?= e($sec_tarih) ?>" required>
                    <?php if (!$duzenle_odunc): ?>
                        <div class="hizli-tarih" role="group" aria-label="Hızlı süre seçimi">
                            <?php foreach ([7, 14, 21, 30] as $g): ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-gun="<?= $g ?>"><?= $g ?> gün</button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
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

    <div class="col-lg-8 col-xxl-9">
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
                    <a href="<?= e(url_ile(['filtre' => $anahtar === 'tumu' ? null : $anahtar, 'sayfa' => null, 'duzenle_id' => null])) ?>" class="<?= $filtre === $anahtar ? 'aktif' : '' ?> <?= $anahtar === 'geciken' && $sayilar['geciken'] > 0 ? 'tehlike' : '' ?>">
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
                            <td class="numara">
                                <?= tarih($islem['son_teslim_tarihi']) ?>
                                <?php if ($islem['uzatma_sayisi'] > 0): ?><span class="alt-yazi"><?= (int)$islem['uzatma_sayisi'] ?>× uzatıldı</span><?php endif; ?>
                            </td>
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
                                <?php if ($ceza <= 0): ?>
                                    <span class="text-muted">-</span>
                                <?php elseif (!$aktif && $islem['ceza_odendi']): ?>
                                    <span class="text-success"><?= para($ceza) ?></span><span class="alt-yazi">ödendi</span>
                                <?php else: ?>
                                    <strong class="text-danger"><?= para($ceza) ?></strong>
                                    <?php if ($aktif): ?><span class="alt-yazi">işliyor</span><?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php if ($aktif): ?>
                                    <form method="POST" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="iade_al" value="<?= (int)$islem['id'] ?>">
                                        <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check2-circle"></i> İade al</button>
                                    </form>
                                    <?php if ($gun === 0 && $islem['uzatma_sayisi'] < MAKS_UZATMA): ?>
                                        <form method="POST" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="uzat" value="<?= (int)$islem['id'] ?>">
                                            <button type="submit" class="btn btn-outline-secondary btn-sm" title="Süreyi <?= UZATMA_GUN ?> gün uzat" aria-label="Süreyi uzat"><i class="bi bi-calendar-plus"></i></button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($gun > 0 && ($wa = whatsapp_link($islem['telefon'], "Merhaba {$islem['ad_soyad']}, kütüphaneden aldığınız \"{$islem['kitap_adi']}\" kitabının teslim süresi {$gun} gün geçti. Lütfen en kısa sürede iade ediniz. Güncel gecikme cezası: " . para($ceza) . ". — AtaBook"))): ?>
                                        <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm" title="WhatsApp ile hatırlat" aria-label="WhatsApp ile hatırlat"><i class="bi bi-whatsapp"></i></a>
                                    <?php endif; ?>
                                <?php elseif ($ceza > 0 && !$islem['ceza_odendi']): ?>
                                    <form method="POST" class="inline-form" data-onay="<?= e(para($ceza)) ?> ceza tahsil edildi olarak işaretlensin mi?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="ceza_tahsil" value="<?= (int)$islem['id'] ?>">
                                        <input type="hidden" name="geri" value="odunc.php<?= $filtre !== 'tumu' ? '?filtre=' . e($filtre) : '' ?>">
                                        <button type="submit" class="btn btn-outline-success btn-sm"><i class="bi bi-cash-coin"></i> Tahsil et</button>
                                    </form>
                                <?php endif; ?>
                                <a href="fis.php?id=<?= (int)$islem['id'] ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm" title="Fiş yazdır" aria-label="Fiş yazdır"><i class="bi bi-printer"></i></a>
                                <a href="?duzenle_id=<?= (int)$islem['id'] ?>" class="btn btn-outline-primary btn-sm" title="Düzenle" aria-label="Düzenle"><i class="bi bi-pencil"></i></a>
                                <form method="POST" class="inline-form" data-onay="Bu kayıt silinsin mi? Ödünçteyse kitap rafa geri eklenir.">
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
