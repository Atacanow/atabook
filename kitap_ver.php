<?php
require __DIR__ . '/inc/cekirdek.php';
$ben = giris_gerekli();

$sinir = (int)ayar('kitap_siniri', '3');
$genelSure = (int)ayar('odunc_suresi', '15');

function rafta_kitap(int $id): ?array
{
    $k = sorgu('SELECT k.* FROM kitaplar k WHERE k.id = ? AND k.silindi = 0
        AND NOT EXISTS (SELECT 1 FROM odunc o WHERE o.kitap_id = k.id AND o.iade_tarihi IS NULL)', [$id])->fetch();
    return $k ?: null;
}

function uye_durumu(int $id): ?array
{
    $u = sorgu('SELECT u.*,
        (SELECT COUNT(*) FROM odunc o WHERE o.uye_id = u.id AND o.iade_tarihi IS NULL) AS elinde,
        (SELECT COUNT(*) FROM odunc o WHERE o.uye_id = u.id AND ' . GECIKMIS_SQL . ') AS geciken
        FROM uyeler u WHERE u.id = ? AND u.silindi = 0', [$id])->fetch();
    if ($u) {
        $u['borc'] = odenmemis_ceza($id);
    }
    return $u ?: null;
}

// ================= KİTABI VER (POST) =================
$hatalar = [];
if (post_mu()) {
    $kitapId = (int)($_POST['kitap'] ?? 0);
    $uyeId = (int)($_POST['uye'] ?? 0);
    $gun = trim((string)($_POST['teslim_gunu'] ?? ''));
    $saat = trim((string)($_POST['teslim_saati'] ?? ''));
    $saatVar = isset($_POST['saat_var']) && $saat !== '';

    if (!tarih_gecerli($gun)) {
        $hatalar['teslim_gunu'] = 'Geçerli bir teslim günü seçin.';
    } elseif ($gun < date('Y-m-d')) {
        $hatalar['teslim_gunu'] = 'Teslim günü bugünden önce olamaz.';
    } elseif ($gun > date('Y-m-d', strtotime('+1 year'))) {
        $hatalar['teslim_gunu'] = 'Teslim günü en fazla bir yıl sonrası olabilir.';
    }
    if ($saatVar && !saat_gecerli($saat)) {
        $hatalar['teslim_saati'] = 'Saat 00:00 ile 23:59 arasında olmalı.';
    }
    $sonTeslim = $gun . ' ' . ($saatVar ? $saat . ':00' : '00:00:00');
    if (!$hatalar && $saatVar && strtotime($sonTeslim) <= time()) {
        $hatalar['teslim_saati'] = 'Teslim saati şu andan sonra olmalı.';
    }

    if (!$hatalar) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            // Aynı kitabın aynı anda iki kişiye verilmesini önlemek için satırları kilitle
            $kitap = sorgu('SELECT * FROM kitaplar WHERE id = ? AND silindi = 0 FOR UPDATE', [$kitapId])->fetch();
            $uye = sorgu('SELECT * FROM uyeler WHERE id = ? AND silindi = 0 FOR UPDATE', [$uyeId])->fetch();
            if (!$kitap || !$uye) {
                throw new RuntimeException('Kitap ya da üye bulunamadı.');
            }
            if (sorgu('SELECT COUNT(*) FROM odunc WHERE kitap_id = ? AND iade_tarihi IS NULL', [$kitapId])->fetchColumn() > 0) {
                throw new RuntimeException("\"{$kitap['ad']}\" şu anda başka birinde.");
            }
            $elinde = (int)sorgu('SELECT COUNT(*) FROM odunc WHERE uye_id = ? AND iade_tarihi IS NULL', [$uyeId])->fetchColumn();
            $geciken = (int)sorgu('SELECT COUNT(*) FROM odunc o WHERE o.uye_id = ? AND ' . GECIKMIS_SQL, [$uyeId])->fetchColumn();
            $izin = isset($_POST['yine_de']);
            if ($elinde >= $sinir && !$izin) {
                throw new RuntimeException("{$uye['ad_soyad']} adlı kişide zaten $elinde kitap var (sınır $sinir). Yine de vermek için kutuyu işaretleyin.");
            }
            if ($geciken > 0 && !$izin) {
                throw new RuntimeException("{$uye['ad_soyad']} adlı kişinin teslim günü geçmiş $geciken kitabı var. Yine de vermek için kutuyu işaretleyin.");
            }
            $borc = odenmemis_ceza($uyeId);
            if ($borc > 0 && !$izin) {
                throw new RuntimeException("{$uye['ad_soyad']} adlı kişinin ödenmemiş " . para_yaz($borc) . ' gecikme cezası var. Yine de vermek için kutuyu işaretleyin.');
            }
            sorgu('INSERT INTO odunc (kitap_id, uye_id, veren_id, verilis_tarihi, son_teslim, saat_var) VALUES (?, ?, ?, NOW(), ?, ?)',
                [$kitapId, $uyeId, (int)$ben['id'], $sonTeslim, $saatVar ? 1 : 0]);
            $pdo->commit();

            $teslim = tarih_yaz($sonTeslim, $saatVar);
            gunluge('Ödünç', "Verildi: {$kitap['ad']} (No {$kitap['kitap_no']}) → {$uye['ad_soyad']} · teslim $teslim" . ($izin && ($elinde >= $sinir || $geciken || $borc > 0) ? ' · uyarıya rağmen' : ''));
            bildir('basari', "\"{$kitap['ad']}\" {$uye['ad_soyad']} adlı kişiye verildi. Teslim günü: $teslim.");
            yonlendir('kitap_ver.php');
        } catch (RuntimeException $ex) {
            $pdo->rollBack();
            if ($ex instanceof PDOException) {
                throw $ex;   // veritabanı hatasının ayrıntısı ekrana yazılmaz
            }
            $hatalar['genel'] = $ex->getMessage();
        }
    }
    $_GET['kitap'] = (string)$kitapId;
    $_GET['uye'] = (string)$uyeId;
}

// ================= ADIMLAR =================
$kitap = ($kid = get_int('kitap')) ? rafta_kitap($kid) : null;
$uye = ($uid = get_int('uye')) ? uye_durumu($uid) : null;
if ($kid && !$kitap && !$hatalar) {
    bildir('uyari', 'Seçilen kitap rafta değil ya da bulunamadı.');
}

$qKitap = get_str('qk');
$qUye = get_str('qu');
$kitapSonuc = [];
$uyeSonuc = [];
if (!$kitap) {
    $p = [];
    $kosul = arama_kosulu($qKitap, 'k.arama', $p);
    $kitapSonuc = sorgu("SELECT k.id, k.kitap_no, k.ad, k.yazar, k.raf FROM kitaplar k
        WHERE k.silindi = 0 AND $kosul AND NOT EXISTS (SELECT 1 FROM odunc o WHERE o.kitap_id = k.id AND o.iade_tarihi IS NULL)
        ORDER BY " . ($qKitap === '' ? 'k.id DESC' : 'k.ad') . ' LIMIT 12', $p)->fetchAll();
}
if (!$uye) {
    $p = [];
    $kosul = arama_kosulu($qUye, 'u.arama', $p);
    $uyeSonuc = sorgu("SELECT u.id, u.uye_no, u.ad_soyad, u.sinif,
        (SELECT COUNT(*) FROM odunc o WHERE o.uye_id = u.id AND o.iade_tarihi IS NULL) AS elinde
        FROM uyeler u WHERE u.silindi = 0 AND $kosul ORDER BY u.ad_soyad LIMIT 12", $p)->fetchAll();
}
$sure = $uye && (int)$uye['odunc_suresi'] > 0 ? (int)$uye['odunc_suresi'] : $genelSure;
$varsayilanGun = isset($_POST['teslim_gunu']) && tarih_gecerli($_POST['teslim_gunu']) ? $_POST['teslim_gunu'] : date('Y-m-d', strtotime("+$sure days"));

/** Adresi koruyarak bir parametreyi değiştirir. */
function adres(array $degis): string
{
    $p = array_merge(array_intersect_key($_GET, array_flip(['kitap', 'uye', 'qk', 'qu'])), $degis);
    return 'kitap_ver.php?' . http_build_query(array_filter($p, fn($x) => $x !== null && $x !== ''));
}

$baslik = 'Kitap Ver';
$aciklama = 'Üç adımda: kitabı bulun, kimin alacağını seçin, teslim gününü onaylayın.';
require __DIR__ . '/inc/ust.php';
?>
<?php if (isset($hatalar['genel'])): ?>
    <div class="bildirim bildirim-hata"><?= ikon('uyari') ?><span><?= e($hatalar['genel']) ?></span></div>
<?php endif; ?>

<div class="adimlar">
<!-- 1. ADIM: KİTAP -->
<section class="kart adim <?= $kitap ? 'tamam' : 'acik' ?>">
    <div class="adim-baslik"><span class="adim-no">1</span><h2>Hangi kitap?</h2></div>
    <?php if ($kitap): ?>
        <div class="secilen">
            <div><strong><?= e($kitap['ad']) ?></strong><small class="soluk blok">No <?= e($kitap['kitap_no']) ?><?= $kitap['yazar'] ? ' · ' . e($kitap['yazar']) : '' ?><?= $kitap['raf'] ? ' · Raf ' . e($kitap['raf']) : '' ?></small></div>
            <a class="dugme kucuk" href="<?= e(adres(['kitap' => null])) ?>">Değiştir</a>
        </div>
    <?php else: ?>
        <form method="get" class="suzgec">
            <?php if ($uye): ?><input type="hidden" name="uye" value="<?= (int)$uye['id'] ?>"><?php endif; ?>
            <label class="arama"><?= ikon('ara') ?><input type="search" name="qk" value="<?= e($qKitap) ?>" placeholder="Kitap adı, yazar ya da kitap numarası" autofocus></label>
            <button class="dugme" type="submit">Ara</button>
        </form>
        <?php if (!$kitapSonuc): ?>
            <p class="bos"><?= $qKitap !== '' ? 'Rafta bu aramaya uyan kitap yok.' : 'Rafta kitap yok. Önce <a href="kitaplar.php?yeni=1">kitap ekleyin</a>.' ?></p>
        <?php else: ?>
            <ul class="secim-listesi">
                <?php foreach ($kitapSonuc as $s): ?>
                    <li><a href="<?= e(adres(['kitap' => $s['id']])) ?>">
                        <span><strong><?= e($s['ad']) ?></strong><small class="soluk blok">No <?= e($s['kitap_no']) ?><?= $s['yazar'] ? ' · ' . e($s['yazar']) : '' ?><?= $s['raf'] ? ' · Raf ' . e($s['raf']) : '' ?></small></span>
                        <span class="dugme kucuk">Seç</span></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endif; ?>
</section>

<!-- 2. ADIM: ÜYE -->
<section class="kart adim <?= $uye ? 'tamam' : ($kitap ? 'acik' : '') ?>">
    <div class="adim-baslik"><span class="adim-no">2</span><h2>Kim alacak?</h2></div>
    <?php if ($uye): ?>
        <div class="secilen">
            <div><strong><?= e($uye['ad_soyad']) ?></strong><small class="soluk blok">Üye no <?= (int)$uye['uye_no'] ?><?= $uye['sinif'] ? ' · ' . e($uye['sinif']) : '' ?> · Elinde <?= (int)$uye['elinde'] ?> kitap</small></div>
            <a class="dugme kucuk" href="<?= e(adres(['uye' => null])) ?>">Değiştir</a>
        </div>
        <?php if ($uye['geciken'] > 0): ?>
            <p class="bildirim bildirim-uyari"><?= ikon('uyari') ?><span>Bu kişinin teslim günü geçmiş <?= (int)$uye['geciken'] ?> kitabı var.</span></p>
        <?php elseif ($uye['elinde'] >= $sinir): ?>
            <p class="bildirim bildirim-uyari"><?= ikon('uyari') ?><span>Kişi başı kitap sınırına (<?= $sinir ?>) ulaşılmış.</span></p>
        <?php endif; ?>
        <?php if ($uye['borc'] > 0): ?>
            <p class="bildirim bildirim-uyari"><?= ikon('uyari') ?><span>Bu kişinin ödenmemiş <?= e(para_yaz($uye['borc'])) ?> gecikme cezası var. <a href="uyeler.php?gecmis=<?= (int)$uye['id'] ?>">Ayrıntı</a></span></p>
        <?php endif; ?>
    <?php else: ?>
        <form method="get" class="suzgec">
            <?php if ($kitap): ?><input type="hidden" name="kitap" value="<?= (int)$kitap['id'] ?>"><?php endif; ?>
            <label class="arama"><?= ikon('ara') ?><input type="search" name="qu" value="<?= e($qUye) ?>" placeholder="Ad, sınıf ya da üye numarası" <?= $kitap ? 'autofocus' : '' ?>></label>
            <button class="dugme" type="submit">Ara</button>
            <a class="dugme hafif" href="uyeler.php?yeni=1"><?= ikon('ekle') ?> Yeni üye</a>
        </form>
        <?php if (!$uyeSonuc): ?>
            <p class="bos"><?= $qUye !== '' ? 'Bu aramaya uyan üye yok.' : 'Henüz üye yok. Önce <a href="uyeler.php?yeni=1">üye ekleyin</a>.' ?></p>
        <?php else: ?>
            <ul class="secim-listesi">
                <?php foreach ($uyeSonuc as $s): ?>
                    <li><a href="<?= e(adres(['uye' => $s['id']])) ?>">
                        <span><strong><?= e($s['ad_soyad']) ?></strong><small class="soluk blok">No <?= (int)$s['uye_no'] ?><?= $s['sinif'] ? ' · ' . e($s['sinif']) : '' ?><?= $s['elinde'] ? ' · elinde ' . (int)$s['elinde'] . ' kitap' : '' ?></small></span>
                        <span class="dugme kucuk">Seç</span></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endif; ?>
</section>

<!-- 3. ADIM: TESLİM GÜNÜ -->
<section class="kart adim <?= $kitap && $uye ? 'acik' : '' ?>">
    <div class="adim-baslik"><span class="adim-no">3</span><h2>Ne zaman getirecek?</h2></div>
    <?php if ($kitap && $uye): ?>
    <form method="post" class="form" novalidate>
        <?= csrf_alani() ?>
        <input type="hidden" name="kitap" value="<?= (int)$kitap['id'] ?>">
        <input type="hidden" name="uye" value="<?= (int)$uye['id'] ?>">
        <div class="izgara-2">
            <label>Teslim günü
                <input type="date" name="teslim_gunu" required min="<?= date('Y-m-d') ?>" value="<?= e($varsayilanGun) ?>">
                <small class="soluk"><?= $sure ?> gün sonrası önerildi<?= (int)$uye['odunc_suresi'] ? ' (bu kişiye özel süre)' : '' ?>.</small>
                <?= hata_yaz($hatalar, 'teslim_gunu') ?>
            </label>
            <div class="saat-alani">
                <label class="onay"><input type="checkbox" name="saat_var" value="1" <?= isset($_POST['saat_var']) ? 'checked' : '' ?>> Belirli bir saate kadar</label>
                <label>Saat
                    <input type="time" name="teslim_saati" value="<?= e($_POST['teslim_saati'] ?? '16:00') ?>">
                    <small class="soluk">İşaretlenmezse gün sonuna kadar geçerlidir.</small>
                    <?= hata_yaz($hatalar, 'teslim_saati') ?>
                </label>
            </div>
        </div>
        <?php if ($uye['geciken'] > 0 || $uye['elinde'] >= $sinir || $uye['borc'] > 0): ?>
            <label class="onay uyari-kutu"><input type="checkbox" name="yine_de" value="1"> Uyarıyı gördüm, yine de ver</label>
        <?php endif; ?>
        <div class="form-alt">
            <a href="kitap_ver.php" class="dugme">Baştan başla</a>
            <button type="submit" class="dugme ana buyuk"><?= ikon('ver') ?> Kitabı Ver</button>
        </div>
    </form>
    <?php else: ?>
        <p class="soluk">Önce kitabı ve kişiyi seçin.</p>
    <?php endif; ?>
</section>
</div>
<?php require __DIR__ . '/inc/alt.php'; ?>
