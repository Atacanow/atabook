<?php
require 'db.php';

$turler = [
    'odunc'  => ['Ödünç',   'tur-odunc'],
    'iade'   => ['İade',    'tur-iade'],
    'uzatma' => ['Uzatma',  'tur-uzatma'],
    'ceza'   => ['Ceza',    'tur-ceza'],
    'kitap'  => ['Kitap',   'tur-kitap'],
    'uye'    => ['Üye',     'tur-uye'],
    'ayar'   => ['Ayar',    'tur-ayar'],
    'oturum' => ['Oturum',  'tur-oturum'],
    'sistem' => ['Sistem',  'tur-sistem'],
];
const GUNLUK_SAYFA = 25;

// ---------- Eski kayıtları temizle ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['temizle'])) {
    $gun = (int)$_POST['temizle'];
    if (!in_array($gun, [90, 180, 365], true)) {
        flash('danger', 'Geçersiz temizleme süresi.');
    } else {
        $st = $db->prepare("DELETE FROM islem_gunlugu WHERE zaman < NOW() - INTERVAL $gun DAY");
        $st->execute();
        $adet = $st->rowCount();
        gunluk_yaz($db, 'sistem', "İşlem günlüğü temizlendi: $gun günden eski $adet kayıt silindi");
        flash('success', $adet > 0 ? "$adet eski kayıt silindi." : "$gun günden eski kayıt yok.");
    }
    yonlendir('gunluk.php');
}

// ---------- Filtre ----------
$tur = $_GET['tur'] ?? '';
$q   = trim($_GET['q'] ?? '');
$bas = $_GET['bas'] ?? '';
$bit = $_GET['bit'] ?? '';
if (!isset($turler[$tur])) $tur = '';
if ($bas !== '' && !gecerli_tarih($bas)) $bas = '';
if ($bit !== '' && !gecerli_tarih($bit)) $bit = '';

$kosul = [];
$par = [];
if ($tur !== '') { $kosul[] = 'tur = ?'; $par[] = $tur; }
if ($q !== '')   { $kosul[] = '(islem LIKE ? OR yonetici LIKE ?)'; array_push($par, like($q), like($q)); }
if ($bas !== '') { $kosul[] = 'zaman >= ?'; $par[] = $bas . ' 00:00:00'; }
if ($bit !== '') { $kosul[] = 'zaman <= ?'; $par[] = $bit . ' 23:59:59'; }
$where = $kosul ? 'WHERE ' . implode(' AND ', $kosul) : '';

$st = $db->prepare("SELECT COUNT(*) FROM islem_gunlugu $where");
$st->execute($par);
$toplam = (int)$st->fetchColumn();
[$sayfa, $limit, $offset, $son_sayfa] = sayfa_hesapla($toplam, GUNLUK_SAYFA);

$st = $db->prepare("SELECT * FROM islem_gunlugu $where ORDER BY id DESC LIMIT $limit OFFSET $offset");
$st->execute($par);
$kayitlar = $st->fetchAll();

$sayilar = [];
foreach ($db->query("SELECT tur, COUNT(*) AS n FROM islem_gunlugu GROUP BY tur") as $r) $sayilar[$r['tur']] = (int)$r['n'];

$filtre_var = ($tur !== '' || $q !== '' || $bas !== '' || $bit !== '');
$sayfa_baslik = 'İşlem günlüğü';
require 'header.php';
?>

<div class="sayfa-baslik">
    <div>
        <h1>İşlem günlüğü</h1>
        <p>Kim, ne zaman, ne yaptı: ödünç, iade, silme ve ayar değişiklikleri burada saklanır.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= e('disa_aktar.php?tur=gunluk' . ($tur !== '' ? '&filtre=' . $tur : '')) ?>" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i> Excel'e aktar (CSV)</a>
        <div class="dropdown">
            <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-broom me-1"></i> Temizle</button>
            <ul class="dropdown-menu dropdown-menu-end">
                <?php foreach ([90, 180, 365] as $g): ?>
                    <li>
                        <form method="POST" data-onay="<?= $g ?> günden eski günlük kayıtları silinsin mi? Bu işlem geri alınamaz.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="temizle" value="<?= $g ?>">
                            <button type="submit" class="dropdown-item"><?= $g ?> günden eskileri sil</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<div class="panel">
    <form class="gunluk-filtre" method="GET" role="search">
        <?php if ($tur !== ''): ?><input type="hidden" name="tur" value="<?= e($tur) ?>"><?php endif; ?>
        <div class="flex-grow-1">
            <label class="form-label" for="q">Ara</label>
            <input type="search" id="q" name="q" class="form-control" placeholder="Kitap, üye veya kullanıcı adı" value="<?= e($q) ?>">
        </div>
        <div>
            <label class="form-label" for="bas">Başlangıç</label>
            <input type="date" id="bas" name="bas" class="form-control" value="<?= e($bas) ?>">
        </div>
        <div>
            <label class="form-label" for="bit">Bitiş</label>
            <input type="date" id="bit" name="bit" class="form-control" value="<?= e($bit) ?>">
        </div>
        <div class="d-flex gap-2 align-items-end">
            <button class="btn btn-primary" type="submit">Filtrele</button>
            <?php if ($filtre_var): ?><a href="gunluk.php" class="btn btn-outline-secondary">Sıfırla</a><?php endif; ?>
        </div>
    </form>

    <nav class="sekmeler mt-3" aria-label="Kayıt türü">
        <a href="<?= e(url_ile(['tur' => null, 'sayfa' => null])) ?>" class="<?= $tur === '' ? 'aktif' : '' ?>">Tümü<span class="sayi"><?= array_sum($sayilar) ?></span></a>
        <?php foreach ($turler as $anahtar => [$etiket]): if (empty($sayilar[$anahtar])) continue; ?>
            <a href="<?= e(url_ile(['tur' => $tur === $anahtar ? null : $anahtar, 'sayfa' => null])) ?>" class="<?= $tur === $anahtar ? 'aktif' : '' ?>"><?= e($etiket) ?><span class="sayi"><?= $sayilar[$anahtar] ?></span></a>
        <?php endforeach; ?>
    </nav>

    <?php if (empty($kayitlar)): ?>
        <div class="bos">
            <i class="bi bi-journal-text"></i>
            <?= $filtre_var ? 'Bu filtreyle eşleşen kayıt yok.' : 'Henüz kayıt yok. Ödünç verme, iade ve ayar değişiklikleri burada görünecek.' ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table gunluk-tablo">
                <thead>
                    <tr><th>Saat</th><th>Tür</th><th>İşlem</th><th>Kullanıcı</th><th class="d-none d-xl-table-cell">IP</th></tr>
                </thead>
                <tbody>
                <?php
                $onceki = '';
                $bugun = date('Y-m-d');
                $dun = date('Y-m-d', strtotime('-1 day'));
                foreach ($kayitlar as $k):
                    $gun = substr($k['zaman'], 0, 10);
                    if ($gun !== $onceki):
                        $onceki = $gun;
                        $baslik = $gun === $bugun ? 'Bugün' : ($gun === $dun ? 'Dün' : tarih($gun));
                ?>
                    <tr class="gun-satiri"><td colspan="5"><?= e($baslik) ?><?= ($gun === $bugun || $gun === $dun) ? ' · ' . tarih($gun) : '' ?></td></tr>
                <?php endif; ?>
                    <tr>
                        <td class="numara text-muted text-nowrap"><?= e(substr($k['zaman'], 11, 5)) ?></td>
                        <td><span class="tur-rozet <?= e($turler[$k['tur']][1] ?? 'tur-sistem') ?>"><?= e($turler[$k['tur']][0] ?? $k['tur']) ?></span></td>
                        <td><?= e($k['islem']) ?></td>
                        <td class="text-nowrap"><?= e($k['yonetici']) ?></td>
                        <td class="numara text-muted d-none d-xl-table-cell"><?= e($k['ip']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= sayfalama($sayfa, $son_sayfa) ?>
    <?php endif; ?>
</div>

<?php require 'footer.php'; ?>
