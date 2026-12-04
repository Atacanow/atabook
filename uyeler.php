<?php
require 'db.php';

// ---------- İşlemler (HTML çıktısından önce) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['uye_ekle']) || isset($_POST['uye_guncelle'])) {
        $id       = (int)($_POST['id'] ?? 0);
        $ogr_no   = trim($_POST['ogr_no'] ?? '');
        $ad_soyad = trim($_POST['ad_soyad'] ?? '');
        $telefon  = trim(preg_replace('/[^0-9+ ]/', '', $_POST['telefon'] ?? ''));
        $hata     = null;

        if ($ogr_no === '' || $ad_soyad === '') {
            $hata = 'Öğrenci / TC numarası ve ad soyad zorunludur.';
        } elseif (mb_strlen($ogr_no) > 20) {
            $hata = 'Öğrenci / TC numarası en fazla 20 karakter olabilir.';
        } elseif (mb_strlen($ad_soyad) > 100) {
            $hata = 'Ad soyad en fazla 100 karakter olabilir.';
        } elseif (mb_strlen($telefon) > 20) {
            $hata = 'Telefon numarası en fazla 20 karakter olabilir.';
        }
        if ($hata) {
            flash('danger', $hata);
            yonlendir(isset($_POST['uye_guncelle']) ? "uyeler.php?duzenle_id=$id" : 'uyeler.php');
        }

        $kaydet = function ($db) use ($id, $ogr_no, $ad_soyad, $telefon) {
            try {
                if ($id > 0) {
                    $db->prepare("UPDATE uyeler SET ogr_no = ?, ad_soyad = ?, telefon = ? WHERE id = ?")
                       ->execute([$ogr_no, $ad_soyad, $telefon, $id]);
                } else {
                    $db->prepare("INSERT INTO uyeler (ogr_no, ad_soyad, telefon) VALUES (?, ?, ?)")
                       ->execute([$ogr_no, $ad_soyad, $telefon]);
                }
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? 0) == 1062) {
                    throw new RuntimeException('Bu öğrenci / TC numarasıyla kayıtlı başka bir üye var.');
                }
                throw $e;
            }
        };
        islem_yap($db, $kaydet, isset($_POST['uye_guncelle']) ? 'Üye bilgileri güncellendi.' : 'Üye kaydedildi.');
        yonlendir('uyeler.php');
    }

    if (isset($_POST['sil'])) {
        $sil_id = (int)$_POST['sil'];
        islem_yap($db, function ($db) use ($sil_id) {
            $st = $db->prepare("SELECT COUNT(*) FROM odunc_islemleri WHERE uye_id = ? AND durum = 'oduncte'");
            $st->execute([$sil_id]);
            if ((int)$st->fetchColumn() > 0) {
                throw new RuntimeException('Bu üyenin iade etmediği kitaplar var. Önce iadeleri alın.');
            }
            $st = $db->prepare("SELECT COUNT(*) FROM odunc_islemleri WHERE uye_id = ?");
            $st->execute([$sil_id]);
            if ((int)$st->fetchColumn() > 0) {
                throw new RuntimeException('Bu üyenin geçmiş ödünç kayıtları olduğu için silinemez. Önce ilgili kayıtları silmeniz gerekir.');
            }
            $db->prepare("DELETE FROM uyeler WHERE id = ?")->execute([$sil_id]);
        }, 'Üye silindi.');
        yonlendir('uyeler.php');
    }
}

// ---------- Veri ----------
$duzenle_uye = null;
if (isset($_GET['duzenle_id'])) {
    $st = $db->prepare("SELECT * FROM uyeler WHERE id = ?");
    $st->execute([(int)$_GET['duzenle_id']]);
    $duzenle_uye = $st->fetch() ?: null;
}

$q = trim($_GET['q'] ?? '');
$where = '';
$par = [];
if ($q !== '') {
    $where = 'WHERE u.ogr_no LIKE ? OR u.ad_soyad LIKE ? OR u.telefon LIKE ?';
    $par = ["%$q%", "%$q%", "%$q%"];
}
$st = $db->prepare("SELECT COUNT(*) FROM uyeler u $where");
$st->execute($par);
$kayit_sayisi = (int)$st->fetchColumn();
[$sayfa, $limit, $offset, $son_sayfa] = sayfa_hesapla($kayit_sayisi);

$st = $db->prepare("
    SELECT u.*,
           (SELECT COUNT(*) FROM odunc_islemleri o WHERE o.uye_id = u.id AND o.durum = 'oduncte') AS aktif
    FROM uyeler u
    $where
    ORDER BY u.id DESC
    LIMIT $limit OFFSET $offset
");
$st->execute($par);
$uyeler = $st->fetchAll();

// Üye geçmişi
$gecmis = [];
$secili_uye = null;
$ozet = ['toplam' => 0, 'aktif' => 0, 'ceza' => 0];
if (isset($_GET['gecmis_id'])) {
    $uye_id = (int)$_GET['gecmis_id'];
    $st = $db->prepare("SELECT id, ad_soyad FROM uyeler WHERE id = ?");
    $st->execute([$uye_id]);
    $secili_uye = $st->fetch() ?: null;

    if ($secili_uye) {
        $st = $db->prepare("
            SELECT o.*, k.kitap_adi
            FROM odunc_islemleri o
            JOIN kitaplar k ON o.kitap_id = k.id
            WHERE o.uye_id = ?
            ORDER BY o.id DESC
        ");
        $st->execute([$uye_id]);
        $gecmis = $st->fetchAll();

        foreach ($gecmis as &$g) {
            // Ödünçteki kitapta ceza anlık hesaplanır
            $g['ceza_gosterilen'] = $g['durum'] === 'oduncte'
                ? gecikme_cezasi($g['son_teslim_tarihi'])
                : (int)$g['gecikme_cezasi'];
            $ozet['toplam']++;
            if ($g['durum'] === 'oduncte') $ozet['aktif']++;
            $ozet['ceza'] += $g['ceza_gosterilen'];
        }
        unset($g);
    }
}

$sayfa_baslik = 'Üyeler ve geçmiş';
require 'header.php';
?>

<div class="sayfa-baslik">
    <div>
        <h1>Üyeler ve okuma geçmişi</h1>
        <p>Üyeleri yönetin, kimin hangi kitabı ne zaman aldığını görün.</p>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="panel yapiskan <?= $duzenle_uye ? 'duzenleme' : '' ?>">
            <div class="panel-baslik">
                <h2><?= $duzenle_uye ? 'Üyeyi düzenle' : 'Yeni üye kaydı' ?></h2>
                <?php if ($duzenle_uye): ?>
                    <a href="uyeler.php" class="btn-close" aria-label="Düzenlemeyi kapat"></a>
                <?php endif; ?>
            </div>

            <form method="POST">
                <?= csrf_field() ?>
                <?php if ($duzenle_uye): ?>
                    <input type="hidden" name="id" value="<?= (int)$duzenle_uye['id'] ?>">
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label" for="ogr_no">Öğrenci / TC no</label>
                    <input type="text" id="ogr_no" name="ogr_no" class="form-control" maxlength="20" placeholder="Örn: 257040006" value="<?= e($duzenle_uye['ogr_no'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="ad_soyad">Ad soyad</label>
                    <input type="text" id="ad_soyad" name="ad_soyad" class="form-control" maxlength="100" placeholder="Ad Soyad" value="<?= e($duzenle_uye['ad_soyad'] ?? '') ?>" required>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="telefon">Telefon</label>
                    <input type="tel" id="telefon" name="telefon" class="form-control" maxlength="20" placeholder="05XX XXX XX XX" value="<?= e($duzenle_uye['telefon'] ?? '') ?>">
                </div>

                <?php if ($duzenle_uye): ?>
                    <button type="submit" name="uye_guncelle" class="btn btn-warning fw-semibold w-100">Bilgileri güncelle</button>
                <?php else: ?>
                    <button type="submit" name="uye_ekle" class="btn btn-primary w-100">Üyeyi kaydet</button>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="panel mb-4">
            <div class="panel-baslik">
                <h2>Kayıtlı üyeler <span class="text-muted fs-6 fw-normal numara">(<?= $kayit_sayisi ?>)</span></h2>
                <form class="arama" method="GET" role="search">
                    <input type="search" name="q" class="form-control" placeholder="İsim, numara veya telefon" value="<?= e($q) ?>" aria-label="Üye ara">
                    <button class="btn btn-outline-primary" type="submit" aria-label="Ara"><i class="bi bi-search"></i></button>
                </form>
            </div>

            <?php if (empty($uyeler)): ?>
                <div class="bos">
                    <i class="bi bi-person-x"></i>
                    <?= $q !== '' ? 'Aramanızla eşleşen üye bulunamadı.' : 'Henüz üye yok. Soldaki formdan ilk üyeyi kaydedin.' ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Üye</th>
                                <th>Telefon</th>
                                <th>Elindeki kitap</th>
                                <th class="text-end">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($uyeler as $u): ?>
                            <tr>
                                <td>
                                    <span class="fw-semibold"><?= e($u['ad_soyad']) ?></span>
                                    <span class="alt-yazi numara"><?= e($u['ogr_no']) ?></span>
                                </td>
                                <td class="numara"><?= e($u['telefon']) ?: '-' ?></td>
                                <td class="numara"><?= (int)$u['aktif'] ?></td>
                                <td class="text-end text-nowrap">
                                    <a href="?gecmis_id=<?= (int)$u['id'] ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-clock-history"></i> Geçmiş</a>
                                    <a href="?duzenle_id=<?= (int)$u['id'] ?>" class="btn btn-outline-primary btn-sm" title="Düzenle" aria-label="Düzenle"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" class="inline-form" data-onay="Bu üye silinsin mi?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="sil" value="<?= (int)$u['id'] ?>">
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

        <?php if ($secili_uye): ?>
        <div class="panel" id="gecmis">
            <div class="panel-baslik">
                <h2><?= e($secili_uye['ad_soyad']) ?> · kitap geçmişi</h2>
                <a href="uyeler.php" class="btn-close" aria-label="Geçmişi kapat"></a>
            </div>
            <p class="text-muted mb-3 numara">
                <?= $ozet['toplam'] ?> kayıt, <?= $ozet['aktif'] ?> kitap elinde, toplam ceza <?= $ozet['ceza'] ?> TL
            </p>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr><th>Kitap</th><th>Alış</th><th>Son teslim</th><th>İade</th><th>Ceza</th><th>Durum</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($gecmis as $g): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($g['kitap_adi']) ?></td>
                            <td class="numara"><?= tarih($g['verilis_tarihi']) ?></td>
                            <td class="numara"><?= tarih($g['son_teslim_tarihi']) ?></td>
                            <td class="numara"><?= tarih($g['iade_tarihi']) ?></td>
                            <td class="numara"><?= $g['ceza_gosterilen'] > 0 ? '<strong class="text-danger">' . $g['ceza_gosterilen'] . ' TL</strong>' : '<span class="text-muted">-</span>' ?></td>
                            <td>
                                <?php if ($g['durum'] === 'oduncte'): ?>
                                    <?= gecikme_gun($g['son_teslim_tarihi']) > 0
                                        ? '<span class="durum durum-late">Gecikti</span>'
                                        : '<span class="durum durum-warn">Okuyor</span>' ?>
                                <?php else: ?>
                                    <span class="durum durum-ok">İade etti</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($gecmis)): ?>
                        <tr><td colspan="6"><div class="bos">Bu üyenin henüz kitap hareketi yok.</div></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require 'footer.php'; ?>
