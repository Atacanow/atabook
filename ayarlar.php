<?php
require 'db.php';

$ben = aktif_yonetici();
$tanimlar = ayar_tanimlari();

// ---------- İşlemler (HTML çıktısından önce) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Genel ayarlar ve kurallar
    if (isset($_POST['ayar_kaydet'])) {
        $yeni = [];
        $hata = null;
        foreach ($tanimlar as $anahtar => [$etiket, $tur, $varsayilan, $min, $maks]) {
            $ham = trim((string)($_POST[$anahtar] ?? ''));
            if ($tur === 'metin') {
                $uz = mb_strlen($ham);
                if ($uz < $min || $uz > $maks) { $hata = "$etiket $min-$maks karakter olmalıdır."; break; }
                $yeni[$anahtar] = $ham;
            } else {
                if (!preg_match('/^\d{1,5}$/', $ham) || (int)$ham < $min || (int)$ham > $maks) {
                    $hata = "$etiket $min ile $maks arasında bir sayı olmalıdır.";
                    break;
                }
                $yeni[$anahtar] = (string)(int)$ham;
            }
        }
        if ($hata) {
            flash('danger', $hata);
            eski_sakla();
            yonlendir('ayarlar.php');
        }

        islem_yap($db, function ($db) use ($yeni, $tanimlar) {
            $mevcut = [];
            foreach ($tanimlar as $k => $t) $mevcut[$k] = (string)$t[2];
            foreach ($db->query("SELECT anahtar, deger FROM ayarlar") as $r) $mevcut[$r['anahtar']] = $r['deger'];

            $degisen = [];
            $st = $db->prepare("INSERT INTO ayarlar (anahtar, deger) VALUES (?, ?) ON DUPLICATE KEY UPDATE deger = VALUES(deger)");
            foreach ($yeni as $k => $v) {
                if ((string)$mevcut[$k] !== $v) {
                    $st->execute([$k, $v]);
                    $degisen[] = $tanimlar[$k][0] . ': ' . $mevcut[$k] . ' → ' . $v;
                }
            }
            if (!$degisen) return 'Değişiklik yapılmadı.';
            gunluk_yaz($db, 'ayar', 'Ayarlar değişti — ' . implode('; ', $degisen));
            return 'Ayarlar kaydedildi.';
        }, 'Ayarlar kaydedildi.');
        yonlendir('ayarlar.php');
    }

    // Şifre değiştirme
    if (isset($_POST['sifre_degistir'])) {
        $mevcut = (string)($_POST['mevcut_sifre'] ?? '');
        $yeni   = (string)($_POST['yeni_sifre'] ?? '');
        $tekrar = (string)($_POST['yeni_tekrar'] ?? '');

        $st = $db->prepare("SELECT sifre_hash FROM yoneticiler WHERE id = ?");
        $st->execute([$ben['id']]);
        $hash = (string)$st->fetchColumn();

        if (!password_verify($mevcut, $hash)) {
            flash('danger', 'Mevcut şifre hatalı.');
        } elseif (mb_strlen($yeni) < 8) {
            flash('danger', 'Yeni şifre en az 8 karakter olmalıdır.');
        } elseif ($yeni !== $tekrar) {
            flash('danger', 'Yeni şifreler eşleşmiyor.');
        } elseif (hash_equals($mevcut, $yeni)) {
            flash('danger', 'Yeni şifre mevcut şifreyle aynı olamaz.');
        } else {
            $db->prepare("UPDATE yoneticiler SET sifre_hash = ? WHERE id = ?")
               ->execute([password_hash($yeni, PASSWORD_DEFAULT), $ben['id']]);
            session_regenerate_id(true);
            gunluk_yaz($db, 'oturum', 'Şifre değiştirildi');
            flash('success', 'Şifreniz değiştirildi.');
        }
        yonlendir('ayarlar.php#hesap');
    }

    // Yeni yönetici
    if (isset($_POST['yonetici_ekle'])) {
        $kadi  = mb_strtolower(trim($_POST['kullanici_adi'] ?? ''));
        $ad    = trim($_POST['ad_soyad'] ?? '');
        $sifre = (string)($_POST['sifre'] ?? '');

        if (!preg_match('/^[a-z0-9._-]{3,50}$/', $kadi)) {
            flash('danger', 'Kullanıcı adı 3-50 karakter olmalı; harf, rakam, nokta, tire ve alt çizgi içerebilir.');
        } elseif ($ad === '' || mb_strlen($ad) > 100) {
            flash('danger', 'Ad soyad zorunludur (en fazla 100 karakter).');
        } elseif (mb_strlen($sifre) < 8) {
            flash('danger', 'Şifre en az 8 karakter olmalıdır.');
        } else {
            islem_yap($db, function ($db) use ($kadi, $ad, $sifre) {
                try {
                    $db->prepare("INSERT INTO yoneticiler (kullanici_adi, ad_soyad, sifre_hash) VALUES (?, ?, ?)")
                       ->execute([$kadi, $ad, password_hash($sifre, PASSWORD_DEFAULT)]);
                } catch (PDOException $e) {
                    if (($e->errorInfo[1] ?? 0) == 1062) throw new RuntimeException('Bu kullanıcı adı zaten kullanılıyor.');
                    throw $e;
                }
                gunluk_yaz($db, 'sistem', "Yönetici eklendi: $kadi ($ad)");
            }, 'Yönetici eklendi.');
        }
        yonlendir('ayarlar.php#yoneticiler');
    }

    // Yönetici silme
    if (isset($_POST['yonetici_sil'])) {
        $sil_id = (int)$_POST['yonetici_sil'];
        islem_yap($db, function ($db) use ($sil_id, $ben) {
            if ($sil_id === (int)$ben['id']) throw new RuntimeException('Kendi hesabınızı silemezsiniz.');
            $st = $db->prepare("SELECT kullanici_adi FROM yoneticiler WHERE id = ?");
            $st->execute([$sil_id]);
            $kadi = $st->fetchColumn();
            if (!$kadi) throw new RuntimeException('Yönetici bulunamadı.');
            $db->prepare("DELETE FROM yoneticiler WHERE id = ?")->execute([$sil_id]);
            gunluk_yaz($db, 'sistem', "Yönetici silindi: $kadi");
        }, 'Yönetici silindi.');
        yonlendir('ayarlar.php#yoneticiler');
    }
}

// ---------- Veri ----------
$degerler = [
    'kutuphane_adi'        => KUTUPHANE_ADI,
    'varsayilan_odunc_gun' => VARSAYILAN_ODUNC_GUN,
    'maks_aktif_odunc'     => MAKS_AKTIF_ODUNC,
    'gunluk_ceza'          => GUNLUK_CEZA,
    'uzatma_gun'           => UZATMA_GUN,
    'maks_uzatma'          => MAKS_UZATMA,
];
$yoneticiler = $db->query("SELECT id, kullanici_adi, ad_soyad, son_giris, olusturma FROM yoneticiler ORDER BY id")->fetchAll();

$sistem = [
    'PHP sürümü'        => PHP_VERSION,
    'Veritabanı'        => $db->query("SELECT VERSION()")->fetchColumn(),
    'Şema sürümü'       => 'v' . SEMA_SURUM,
    'Kitap / üye'       => (int)$db->query("SELECT COUNT(*) FROM kitaplar")->fetchColumn() . ' / ' . (int)$db->query("SELECT COUNT(*) FROM uyeler")->fetchColumn(),
    'Ödünç kayıtları'   => (int)$db->query("SELECT COUNT(*) FROM odunc_islemleri")->fetchColumn(),
    'Günlük kayıtları'  => (int)$db->query("SELECT COUNT(*) FROM islem_gunlugu")->fetchColumn(),
];

$sayfa_baslik = 'Ayarlar';
require 'header.php';
?>

<div class="sayfa-baslik">
    <div>
        <h1>Ayarlar</h1>
        <p>Kütüphane kurallarını, hesabınızı ve yedeklemeyi buradan yönetin.</p>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-7">
        <div class="panel mb-4">
            <div class="panel-baslik"><h2>Genel ve kurallar</h2></div>
            <form method="POST" class="ayar-form">
                <?= csrf_field() ?>
                <?php foreach ($tanimlar as $anahtar => [$etiket, $tur, $varsayilan, $min, $maks, $aciklama]): ?>
                    <div class="ayar-satir">
                        <div>
                            <label class="form-label mb-0" for="<?= $anahtar ?>"><?= e($etiket) ?></label>
                            <div class="form-text mt-0"><?= e($aciklama) ?></div>
                        </div>
                        <?php if ($tur === 'metin'): ?>
                            <input type="text" id="<?= $anahtar ?>" name="<?= $anahtar ?>" class="form-control" maxlength="<?= $maks ?>" value="<?= e(eski($anahtar, $degerler[$anahtar])) ?>" required>
                        <?php else: ?>
                            <input type="number" id="<?= $anahtar ?>" name="<?= $anahtar ?>" class="form-control numara" min="<?= $min ?>" max="<?= $maks ?>" value="<?= e(eski($anahtar, $degerler[$anahtar])) ?>" required>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <div class="d-flex justify-content-end mt-3">
                    <button type="submit" name="ayar_kaydet" class="btn btn-primary">Ayarları kaydet</button>
                </div>
            </form>
        </div>

        <div class="panel" id="hesap">
            <div class="panel-baslik"><h2>Şifre değiştir</h2></div>
            <form method="POST" autocomplete="off">
                <?= csrf_field() ?>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="mevcut_sifre">Mevcut şifre</label>
                        <input type="password" id="mevcut_sifre" name="mevcut_sifre" class="form-control" autocomplete="current-password" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="yeni_sifre">Yeni şifre</label>
                        <input type="password" id="yeni_sifre" name="yeni_sifre" class="form-control" autocomplete="new-password" minlength="8" required>
                        <div class="form-text">En az 8 karakter.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="yeni_tekrar">Yeni şifre (tekrar)</label>
                        <input type="password" id="yeni_tekrar" name="yeni_tekrar" class="form-control" autocomplete="new-password" minlength="8" required>
                    </div>
                </div>
                <div class="d-flex justify-content-end mt-3">
                    <button type="submit" name="sifre_degistir" class="btn btn-outline-primary">Şifreyi güncelle</button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="panel mb-4" id="yoneticiler">
            <div class="panel-baslik"><h2>Yöneticiler</h2><span class="small text-muted numara"><?= count($yoneticiler) ?> hesap</span></div>
            <ul class="yonetici-liste">
                <?php foreach ($yoneticiler as $y): ?>
                    <li>
                        <span class="avatar-k" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($y['ad_soyad'], 0, 1))) ?></span>
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-semibold text-truncate">
                                <?= e($y['ad_soyad']) ?>
                                <?php if ((int)$y['id'] === (int)$ben['id']): ?><span class="etiket-rozet ms-1">Siz</span><?php endif; ?>
                            </div>
                            <div class="alt-yazi">@<?= e($y['kullanici_adi']) ?> · son giriş <?= $y['son_giris'] ? e(date('d.m.Y H:i', strtotime($y['son_giris']))) : 'yok' ?></div>
                        </div>
                        <?php if ((int)$y['id'] !== (int)$ben['id']): ?>
                            <form method="POST" class="inline-form" data-onay="@<?= e($y['kullanici_adi']) ?> hesabı silinsin mi?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="yonetici_sil" value="<?= (int)$y['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Sil" aria-label="Yöneticiyi sil"><i class="bi bi-trash"></i></button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <details class="yeni-yonetici">
                <summary><i class="bi bi-person-plus me-1"></i> Yeni yönetici ekle</summary>
                <form method="POST" autocomplete="off" class="mt-3">
                    <?= csrf_field() ?>
                    <div class="mb-2">
                        <label class="form-label" for="y_ad">Ad soyad</label>
                        <input type="text" id="y_ad" name="ad_soyad" class="form-control" maxlength="100" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="y_kadi">Kullanıcı adı</label>
                        <input type="text" id="y_kadi" name="kullanici_adi" class="form-control" maxlength="50" autocomplete="off" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="y_sifre">Şifre</label>
                        <input type="password" id="y_sifre" name="sifre" class="form-control" minlength="8" autocomplete="new-password" required>
                    </div>
                    <button type="submit" name="yonetici_ekle" class="btn btn-primary w-100">Yöneticiyi ekle</button>
                </form>
            </details>
        </div>

        <div class="panel mb-4">
            <div class="panel-baslik"><h2>Yedekleme</h2></div>
            <p class="text-muted small mb-3">
                Kitap, üye, ödünç kayıtları, ayarlar ve işlem günlüğünü tek bir SQL dosyası olarak indirin.
                Dosya, phpMyAdmin'de <strong>İçe aktar</strong> ile geri yüklenir. Yönetici hesapları ve şifreleri yedeğe
                <strong>eklenmez</strong>; geri yükleme sonrası ilk açılışta yeni hesap oluşturursunuz.
            </p>
            <form method="POST" action="yedek.php">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-database-down me-1"></i> Yedeği indir (.sql)</button>
            </form>
        </div>

        <div class="panel">
            <div class="panel-baslik"><h2>Sistem</h2></div>
            <dl class="sistem-liste">
                <?php foreach ($sistem as $k => $v): ?>
                    <div><dt><?= e($k) ?></dt><dd class="numara"><?= e($v) ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </div>
    </div>
</div>

<?php require 'footer.php'; ?>
