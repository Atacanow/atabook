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
            eski_sakla();
            yonlendir(isset($_POST['uye_guncelle']) ? "uyeler.php?duzenle_id=$id" : 'uyeler.php');
        }

        $kaydet = function ($db) use ($id, $ogr_no, $ad_soyad, $telefon) {
            try {
                if ($id > 0) {
                    $db->prepare("UPDATE uyeler SET ogr_no = ?, ad_soyad = ?, telefon = ? WHERE id = ?")
                       ->execute([$ogr_no, $ad_soyad, $telefon, $id]);
                    gunluk_yaz($db, 'uye', "Üye güncellendi: $ad_soyad ($ogr_no)");
                } else {
                    $db->prepare("INSERT INTO uyeler (ogr_no, ad_soyad, telefon) VALUES (?, ?, ?)")
                       ->execute([$ogr_no, $ad_soyad, $telefon]);
                    gunluk_yaz($db, 'uye', "Üye eklendi: $ad_soyad ($ogr_no)");
                }
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? 0) == 1062) {
                    throw new RuntimeException('Bu öğrenci / TC numarasıyla kayıtlı başka bir üye var.');
                }
                throw $e;
            }
        };
        $ok = islem_yap($db, $kaydet, isset($_POST['uye_guncelle']) ? 'Üye bilgileri güncellendi.' : 'Üye kaydedildi.');
        if (!$ok) {
            eski_sakla();
            yonlendir($id > 0 ? "uyeler.php?duzenle_id=$id" : 'uyeler.php');
        }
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
            $st = $db->prepare("SELECT ad_soyad, ogr_no FROM uyeler WHERE id = ?");
            $st->execute([$sil_id]);
            $u = $st->fetch();
            $db->prepare("DELETE FROM uyeler WHERE id = ?")->execute([$sil_id]);
            if ($u) gunluk_yaz($db, 'uye', "Üye silindi: {$u['ad_soyad']} ({$u['ogr_no']})");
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
    $par = [like($q), like($q), like($q)];
}
$st = $db->prepare("SELECT COUNT(*) FROM uyeler u $where");
$st->execute($par);
$kayit_sayisi = (int)$st->fetchColumn();
[$sayfa, $limit, $offset, $son_sayfa] = sayfa_hesapla($kayit_sayisi);

$st = $db->prepare("
    SELECT u.*,
           (SELECT COUNT(*) FROM odunc_islemleri o WHERE o.uye_id = u.id AND o.durum = 'oduncte') AS aktif,
           (SELECT COUNT(*) FROM odunc_islemleri o WHERE o.uye_id = u.id AND o.durum = 'oduncte' AND o.son_teslim_tarihi < CURDATE()) AS geciken,
           (SELECT COALESCE(SUM(o.gecikme_cezasi),0) FROM odunc_islemleri o WHERE o.uye_id = u.id AND o.durum = 'iade_edildi' AND o.ceza_odendi = 0) AS borc,
           (SELECT COUNT(*) FROM odunc_islemleri o WHERE o.uye_id = u.id) AS toplam_okuma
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
$ozet = ['toplam' => 0, 'aktif' => 0, 'ceza' => 0, 'bekleyen' => 0];
if (isset($_GET['gecmis_id'])) {
    $uye_id = (int)$_GET['gecmis_id'];
    $st = $db->prepare("SELECT id, ad_soyad, telefon FROM uyeler WHERE id = ?");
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
            if ($g['durum'] === 'iade_edildi' && !$g['ceza_odendi']) $ozet['bekleyen'] += (int)$g['gecikme_cezasi'];
        }
        unset($g);
    }
}

$f = [
    'ogr_no'   => eski('ogr_no', $duzenle_uye['ogr_no'] ?? ''),
    'ad_soyad' => eski('ad_soyad', $duzenle_uye['ad_soyad'] ?? ''),
    'telefon'  => eski('telefon', $duzenle_uye['telefon'] ?? ''),
];

$sayfa_baslik = 'Üyeler ve geçmiş';
require 'header.php';
?>

<div class="sayfa-baslik">
    <div>
        <h1>Üyeler ve okuma geçmişi</h1>
        <p>Üyeleri yönetin, kimin hangi kitabı ne zaman aldığını görün.</p>
    </div>
    <a href="disa_aktar.php?tur=uyeler" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i> Excel'e aktar (CSV)</a>
</div>

<div class="row g-4">
    <div class="col-lg-4 col-xxl-3">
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
                    <input type="text" id="ogr_no" name="ogr_no" class="form-control" maxlength="20" placeholder="Örn: 257040006" value="<?= e($f['ogr_no']) ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="ad_soyad">Ad soyad</label>
                    <input type="text" id="ad_soyad" name="ad_soyad" class="form-control" maxlength="100" placeholder="Ad Soyad" value="<?= e($f['ad_soyad']) ?>" required>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="telefon">Telefon</label>
                    <input type="tel" id="telefon" name="telefon" class="form-control" maxlength="20" placeholder="05XX XXX XX XX" value="<?= e($f['telefon']) ?>">
                </div>

                <?php if ($duzenle_uye): ?>
                    <button type="submit" name="uye_guncelle" class="btn btn-warning fw-semibold w-100">Bilgileri güncelle</button>
                <?php else: ?>
                    <button type="submit" name="uye_ekle" class="btn btn-primary w-100">Üyeyi kaydet</button>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="col-lg-8 col-xxl-9">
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
                                <th>Elindeki</th>
                                <th>Bekleyen ceza</th>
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
                                <td class="numara">
                                    <?= (int)$u['aktif'] ?> / <?= MAKS_AKTIF_ODUNC ?>
                                    <?php if ($u['geciken'] > 0): ?><span class="alt-yazi text-danger"><?= (int)$u['geciken'] ?> gecikmiş</span><?php endif; ?>
                                </td>
                                <td class="numara"><?= $u['borc'] > 0 ? '<strong class="text-danger">' . para((int)$u['borc']) . '</strong>' : '<span class="text-muted">-</span>' ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ($u['aktif'] < MAKS_AKTIF_ODUNC): ?>
                                        <a href="odunc.php?uye_id=<?= (int)$u['id'] ?>" class="btn btn-outline-success btn-sm" title="Bu üyeye ödünç ver" aria-label="Ödünç ver"><i class="bi bi-box-arrow-up-right"></i></a>
                                    <?php endif; ?>
                                    <a href="<?= e(url_ile(['gecmis_id' => (int)$u['id'], 'duzenle_id' => null])) ?>#gecmis" class="btn btn-outline-secondary btn-sm" title="Okuma geçmişi" aria-label="Okuma geçmişi"><i class="bi bi-clock-history"></i></a>
                                    <a href="<?= e(url_ile(['duzenle_id' => (int)$u['id'], 'gecmis_id' => null])) ?>" class="btn btn-outline-primary btn-sm" title="Düzenle" aria-label="Düzenle"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" class="inline-form" data-onay="<?= e($u['ad_soyad']) ?> silinsin mi?">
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
                <a href="<?= e(url_ile(['gecmis_id' => null])) ?>" class="btn-close" aria-label="Geçmişi kapat"></a>
            </div>
            <div class="mini-ozet mb-3">
                <span><strong class="numara"><?= $ozet['toplam'] ?></strong> kayıt</span>
                <span><strong class="numara"><?= $ozet['aktif'] ?></strong> kitap elinde</span>
                <span>Toplam ceza <strong class="numara"><?= para($ozet['ceza']) ?></strong></span>
                <?php if ($ozet['bekleyen'] > 0): ?><span class="text-danger">Tahsil bekleyen <strong class="numara"><?= para($ozet['bekleyen']) ?></strong></span><?php endif; ?>
            </div>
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
                            <td class="numara">
                                <?php if ($g['ceza_gosterilen'] <= 0): ?>
                                    <span class="text-muted">-</span>
                                <?php elseif ($g['durum'] === 'oduncte'): ?>
                                    <strong class="text-danger"><?= para($g['ceza_gosterilen']) ?></strong><span class="alt-yazi">işliyor</span>
                                <?php elseif ($g['ceza_odendi']): ?>
                                    <span class="text-success"><?= para($g['ceza_gosterilen']) ?></span><span class="alt-yazi">ödendi</span>
                                <?php else: ?>
                                    <strong class="text-danger"><?= para($g['ceza_gosterilen']) ?></strong>
                                    <form method="POST" action="odunc.php" class="d-block mt-1" data-onay="<?= e(para($g['ceza_gosterilen'])) ?> ceza tahsil edildi olarak işaretlensin mi?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="ceza_tahsil" value="<?= (int)$g['id'] ?>">
                                        <input type="hidden" name="geri" value="uyeler.php?gecmis_id=<?= (int)$secili_uye['id'] ?>">
                                        <button type="submit" class="btn btn-link btn-sm p-0">Tahsil et</button>
                                    </form>
                                <?php endif; ?>
                            </td>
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
