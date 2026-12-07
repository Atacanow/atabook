<?php
/**
 * AtaBot - kütüphane yardımcı botu.
 *
 * Türkçe soruları anlar ve veritabanından YALNIZCA OKUMA yaparak cevaplar:
 * kitap rafta mı, kimde, üyenin elindeki kitaplar, gecikenler, cezalar, özet,
 * popüler kitaplar, öneriler ve "nasıl yapılır" yardımı.
 * db.php'de BOT_LLM_URL tanımlıysa anlaşılamayan sorular yerel bir Ollama
 * modeline (kütüphane özetiyle birlikte) iletilir.
 */
$api = true;
require __DIR__ . '/../db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_cevap(['hata' => 'Yalnızca POST desteklenir.'], 405);
}

$mesaj = trim((string)($_POST['mesaj'] ?? ''));
if (mb_strlen($mesaj) > 300) $mesaj = mb_substr($mesaj, 0, 300);

// ---------------------------------------------------------------------------
// Metin yardımcıları
// ---------------------------------------------------------------------------

/** Türkçe kurallarına uygun küçük harf. */
function kucuk(string $s): string
{
    return mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $s), 'UTF-8');
}

/** Karşılaştırma için sadeleştir: küçük harf, Türkçe karakterleri ASCII'ye indir, noktalama sil. */
function sade(string $s): string
{
    $s = kucuk($s);
    $s = strtr($s, ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u', '’' => "'"]);
    $s = preg_replace("/'[a-z]*/", ' ', $s);         // Ahmet'in -> Ahmet
    $s = preg_replace('/[^a-z0-9 ]+/', ' ', $s);
    return trim(preg_replace('/\s+/', ' ', $s));
}

function var_mi(string $metin, string $desen): bool
{
    return (bool)preg_match('/' . $desen . '/u', $metin);
}

/** Sorudan arama terimini çıkarır (soru ve niyet kelimelerini atar). */
function arama_terimi(string $sade): string
{
    static $atilacak = [
        'rafta', 'raf', 'mi', 'mu', 'var', 'varmi', 'yok', 'mevcut', 'stok', 'stokta', 'kitap', 'kitabi', 'kitabini',
        'kitaplar', 'kitaplari', 'kitabin', 'kimde', 'nerede', 'hangi', 'hangisi', 'elinde', 'elindeki', 'uye', 'uyesi',
        'uyenin', 'ogrenci', 'ogrencinin', 'ara', 'bul', 'bilgi', 'bilgisi', 'hakkinda', 'durumu', 'durum', 'ne', 'kac',
        'adet', 'tane', 'kaldi', 'kalan', 'goster', 'listele', 'getir', 'acaba', 'lutfen', 'su', 'bu', 've', 'ile', 'de',
        'da', 'icin', 'olan', 'aldigi', 'almis', 'aldi', 'okudugu', 'okuyor', 'kisi', 'kim', 'kimin', 'nedir', 'neler',
        'bana', 'benim', 'soyle', 'soyler', 'misin', 'musun', 'bak', 'adli', 'isimli', 'yazar', 'yazari', 'odunc', 'verilebilir',
        'alabilir', 'mumkun', 'musait', 'bos', 'nusha', 'kopya', 'tum', 'butun', 'hepsi', 'okuyor', 'borcu', 'cezasi',
    ];
    $kelimeler = array_filter(explode(' ', $sade), fn($k) => $k !== '' && !in_array($k, $atilacak, true));
    return trim(implode(' ', $kelimeler));
}

/** Terimin tüm kelimeleri hedefte geçiyorsa puan döndürür (0 = eşleşme yok). */
function eslesme_puani(string $terim, string $hedef): int
{
    if ($terim === '') return 0;
    $h = sade($hedef);
    if ($h === $terim) return 100;
    $puan = 0;
    foreach (explode(' ', $terim) as $k) {
        if (strlen($k) < 2) continue;
        if (!str_contains($h, $k)) return 0;
        $puan += preg_match('/\b' . preg_quote($k, '/') . '/', $h) ? 10 : 4;
    }
    return $puan;
}

function cevap(string $metin, array $liste = [], array $linkler = [], array $oneriler = []): void
{
    json_cevap(['metin' => $metin, 'liste' => $liste, 'linkler' => $linkler, 'oneriler' => $oneriler]);
}

function oge(string $baslik, string $alt = '', string $rozet = '', string $tur = ''): array
{
    return ['baslik' => $baslik, 'alt' => $alt, 'rozet' => $rozet, 'tur' => $tur];
}

$VARSAYILAN_ONERILER = ['Geciken kitaplar', 'Bugünün özeti', 'En popüler kitaplar', 'Nasıl ödünç verilir?'];

// ---------------------------------------------------------------------------
// Cevaplayıcılar
// ---------------------------------------------------------------------------

function yardim(): void
{
    global $VARSAYILAN_ONERILER;
    cevap(
        "Ben AtaBot, kütüphane asistanınız. Bana şunları sorabilirsiniz:",
        [
            oge('“Suç ve Ceza rafta mı?”', 'Kitabın stok durumu ve kimde olduğu'),
            oge('“Ahmet Yılmaz’ın elindeki kitaplar”', 'Üyenin kitapları, gecikmeleri, cezası'),
            oge('“Geciken kitaplar” / “Yarın teslim edilecekler”', 'Takip listeleri'),
            oge('“Tahsil bekleyen cezalar”', 'Ödenmemiş cezalar ve borçlu üyeler'),
            oge('“Özet” / “En çok okunanlar” / “Kitap öner”', 'İstatistik ve öneriler'),
            oge('“Nasıl iade alırım?”', 'Panel kullanım rehberi'),
        ],
        [],
        $VARSAYILAN_ONERILER
    );
}

function ozet(PDO $db): void
{
    $s = $db->query("SELECT COUNT(*) AS cesit, COALESCE(SUM(toplam_stok),0) AS toplam, COALESCE(SUM(mevcut_stok),0) AS mevcut FROM kitaplar")->fetch();
    $o = $db->query("SELECT COALESCE(SUM(durum='oduncte'),0) AS aktif,
                            COALESCE(SUM(durum='oduncte' AND son_teslim_tarihi < CURDATE()),0) AS geciken,
                            COALESCE(SUM(verilis_tarihi = CURDATE()),0) AS bugun_verilen,
                            COALESCE(SUM(iade_tarihi = CURDATE()),0) AS bugun_iade,
                            COALESCE(SUM(CASE WHEN durum='iade_edildi' AND ceza_odendi=0 THEN gecikme_cezasi ELSE 0 END),0) AS bekleyen
                     FROM odunc_islemleri")->fetch();
    $uye = (int)$db->query("SELECT COUNT(*) FROM uyeler")->fetchColumn();

    cevap(
        'Kütüphanenin şu anki durumu (' . date('d.m.Y') . '):',
        [
            oge('Kitaplar', (int)$s['cesit'] . ' başlık, ' . (int)$s['toplam'] . ' nüsha', (int)$s['mevcut'] . ' rafta', 'ok'),
            oge('Ödünçte', (int)$o['aktif'] . ' kitap üyelerde', (int)$o['geciken'] . ' gecikmiş', (int)$o['geciken'] > 0 ? 'late' : 'ok'),
            oge('Bugün', (int)$o['bugun_verilen'] . ' ödünç verildi, ' . (int)$o['bugun_iade'] . ' iade alındı'),
            oge('Tahsil bekleyen ceza', '', para((int)$o['bekleyen']), (int)$o['bekleyen'] > 0 ? 'warn' : 'ok'),
            oge('Üyeler', $uye . ' kayıtlı üye'),
        ],
        [['etiket' => 'Genel bakışa git', 'url' => 'index.php']],
        ['Geciken kitaplar', 'Tahsil bekleyen cezalar', 'En popüler kitaplar']
    );
}

function gecikenler(PDO $db): void
{
    $r = $db->query("
        SELECT u.ad_soyad, u.telefon, k.kitap_adi, o.son_teslim_tarihi
        FROM odunc_islemleri o JOIN uyeler u ON u.id = o.uye_id JOIN kitaplar k ON k.id = o.kitap_id
        WHERE o.durum = 'oduncte' AND o.son_teslim_tarihi < CURDATE()
        ORDER BY o.son_teslim_tarihi ASC LIMIT 8
    ")->fetchAll();
    $toplam = (int)$db->query("SELECT COUNT(*) FROM odunc_islemleri WHERE durum = 'oduncte' AND son_teslim_tarihi < CURDATE()")->fetchColumn();
    if (!$r) {
        cevap('Harika haber: süresi geçmiş iade yok. 🎉', [], [], ['Yaklaşan teslimler', 'Bugünün özeti']);
    }
    $liste = [];
    foreach ($r as $g) {
        $gun = gecikme_gun($g['son_teslim_tarihi']);
        $liste[] = oge($g['kitap_adi'], $g['ad_soyad'] . ($g['telefon'] ? ' · ' . $g['telefon'] : ''), "$gun gün · " . para($gun * GUNLUK_CEZA), 'late');
    }
    cevap(
        "Süresi geçmiş $toplam ödünç var" . ($toplam > 8 ? ' (en eski 8 tanesi):' : ':'),
        $liste,
        [['etiket' => 'Gecikenler listesini aç', 'url' => 'odunc.php?filtre=geciken']],
        ['Tahsil bekleyen cezalar', 'Yaklaşan teslimler']
    );
}

function yaklasanlar(PDO $db, string $sade): void
{
    $gun = var_mi($sade, '\bbugun') ? 0 : (var_mi($sade, '\byarin') ? 1 : 7);
    $st = $db->prepare("
        SELECT u.ad_soyad, k.kitap_adi, o.son_teslim_tarihi
        FROM odunc_islemleri o JOIN uyeler u ON u.id = o.uye_id JOIN kitaplar k ON k.id = o.kitap_id
        WHERE o.durum = 'oduncte' AND o.son_teslim_tarihi BETWEEN ? AND ?
        ORDER BY o.son_teslim_tarihi ASC LIMIT 10
    ");
    $bas = $gun === 1 ? date('Y-m-d', strtotime('+1 day')) : date('Y-m-d');
    $st->execute([$bas, date('Y-m-d', strtotime("+$gun days"))]);
    $r = $st->fetchAll();
    $etiket = $gun === 0 ? 'bugün' : ($gun === 1 ? 'yarın' : 'önümüzdeki 7 günde');
    if (!$r) cevap("Teslimi $etiket gelen kitap yok.", [], [], ['Geciken kitaplar', 'Bugünün özeti']);

    $liste = [];
    foreach ($r as $y) {
        $k = kalan_gun($y['son_teslim_tarihi']);
        $liste[] = oge($y['kitap_adi'], $y['ad_soyad'], $k === 0 ? 'Bugün' : ($k === 1 ? 'Yarın' : tarih($y['son_teslim_tarihi'])), 'warn');
    }
    cevap('Teslimi ' . $etiket . ' gelen ' . count($r) . ' kitap:', $liste, [['etiket' => 'Ödünçtekileri aç', 'url' => 'odunc.php?filtre=oduncte']], ['Geciken kitaplar']);
}

function cezalar(PDO $db): void
{
    $toplam = (int)$db->query("SELECT COALESCE(SUM(gecikme_cezasi),0) FROM odunc_islemleri WHERE durum='iade_edildi' AND ceza_odendi=0")->fetchColumn();
    $isleyen = 0;
    foreach ($db->query("SELECT son_teslim_tarihi FROM odunc_islemleri WHERE durum='oduncte' AND son_teslim_tarihi < CURDATE()") as $r) {
        $isleyen += gecikme_cezasi($r['son_teslim_tarihi']);
    }
    $borclular = $db->query("
        SELECT u.ad_soyad, u.id, SUM(o.gecikme_cezasi) AS borc, COUNT(*) AS adet
        FROM odunc_islemleri o JOIN uyeler u ON u.id = o.uye_id
        WHERE o.durum='iade_edildi' AND o.ceza_odendi=0 AND o.gecikme_cezasi > 0
        GROUP BY u.id, u.ad_soyad ORDER BY borc DESC LIMIT 6
    ")->fetchAll();

    $liste = [];
    foreach ($borclular as $b) {
        $liste[] = oge($b['ad_soyad'], (int)$b['adet'] . ' kayıt', para((int)$b['borc']), 'warn');
    }
    $metin = 'Tahsil bekleyen ceza: ' . para($toplam) . '.';
    if ($isleyen > 0) $metin .= ' Henüz iade edilmemiş gecikmelerde de ' . para($isleyen) . ' ceza işliyor.';
    if (!$liste && $toplam === 0) $metin .= ' Tüm cezalar tahsil edilmiş görünüyor.';
    $metin .= ' Günlük ceza ' . GUNLUK_CEZA . ' TL.';
    cevap($metin, $liste, [['etiket' => 'Cezaları aç', 'url' => 'odunc.php?filtre=ceza']], ['Geciken kitaplar', 'Ceza nasıl tahsil edilir?']);
}

function populer(PDO $db): void
{
    $r = $db->query("
        SELECT k.kitap_adi, k.yazar, k.mevcut_stok, COUNT(o.id) AS adet
        FROM odunc_islemleri o JOIN kitaplar k ON k.id = o.kitap_id
        GROUP BY k.id, k.kitap_adi, k.yazar, k.mevcut_stok ORDER BY adet DESC LIMIT 6
    ")->fetchAll();
    if (!$r) cevap('Henüz hiç ödünç kaydı yok, popülerlik sıralaması oluşmadı.', [], [], ['Bugünün özeti']);
    $liste = [];
    foreach ($r as $i => $p) {
        $liste[] = oge(($i + 1) . '. ' . $p['kitap_adi'], $p['yazar'] . ' · ' . (int)$p['adet'] . ' kez ödünç', $p['mevcut_stok'] > 0 ? 'Rafta' : 'Rafta yok', $p['mevcut_stok'] > 0 ? 'ok' : 'late');
    }
    cevap('En çok ödünç alınan kitaplar:', $liste, [], ['Kitap öner', 'Tükenen kitaplar']);
}

function tukenenler(PDO $db): void
{
    $r = $db->query("SELECT kitap_adi, yazar, toplam_stok FROM kitaplar WHERE mevcut_stok = 0 ORDER BY kitap_adi LIMIT 10")->fetchAll();
    if (!$r) cevap('Rafta tükenen kitap yok, tüm başlıklardan en az bir nüsha mevcut.', [], [], ['Bugünün özeti']);
    $liste = array_map(fn($k) => oge($k['kitap_adi'], $k['yazar'], (int)$k['toplam_stok'] . ' nüshanın hepsi ödünçte', 'late'), $r);
    cevap('Rafta hiç nüshası kalmayan kitaplar:', $liste, [['etiket' => 'Tükenenleri aç', 'url' => 'kitaplar.php?stok=yok']]);
}

function kategoriler(PDO $db, string $sade): void
{
    $kat = $db->query("SELECT kategori, COUNT(*) AS n, SUM(mevcut_stok) AS raf FROM kitaplar WHERE kategori IS NOT NULL AND kategori <> '' GROUP BY kategori ORDER BY n DESC")->fetchAll();
    foreach ($kat as $k) {
        if (str_contains($sade, sade($k['kategori']))) {
            $st = $db->prepare("SELECT kitap_adi, yazar, mevcut_stok FROM kitaplar WHERE kategori = ? ORDER BY mevcut_stok DESC, kitap_adi LIMIT 10");
            $st->execute([$k['kategori']]);
            $liste = array_map(fn($b) => oge($b['kitap_adi'], $b['yazar'], $b['mevcut_stok'] > 0 ? $b['mevcut_stok'] . ' rafta' : 'Rafta yok', $b['mevcut_stok'] > 0 ? 'ok' : 'late'), $st->fetchAll());
            cevap('“' . $k['kategori'] . '” kategorisindeki kitaplar:', $liste, [['etiket' => 'Kategoriyi aç', 'url' => 'kitaplar.php?kategori=' . rawurlencode($k['kategori'])]]);
        }
    }
    if (!$kat) cevap('Henüz kategorisi girilmiş kitap yok. Kitap düzenlerken “Kategori” alanını doldurabilirsiniz.', [], [['etiket' => 'Kitaplara git', 'url' => 'kitaplar.php']]);
    $liste = array_map(fn($k) => oge($k['kategori'], (int)$k['n'] . ' başlık', (int)$k['raf'] . ' rafta'), $kat);
    cevap('Kategoriler:', $liste);
}

function oneri(PDO $db, string $sade): void
{
    $par = [];
    $kosul = '';
    foreach ($db->query("SELECT DISTINCT kategori FROM kitaplar WHERE kategori IS NOT NULL AND kategori <> ''")->fetchAll(PDO::FETCH_COLUMN) as $k) {
        if (str_contains($sade, sade($k))) { $kosul = 'AND k.kategori = ?'; $par[] = $k; break; }
    }
    $st = $db->prepare("
        SELECT k.kitap_adi, k.yazar, k.kategori, k.mevcut_stok, COUNT(o.id) AS adet
        FROM kitaplar k LEFT JOIN odunc_islemleri o ON o.kitap_id = k.id
        WHERE k.mevcut_stok > 0 $kosul
        GROUP BY k.id, k.kitap_adi, k.yazar, k.kategori, k.mevcut_stok
        ORDER BY adet DESC, RAND() LIMIT 5
    ");
    $st->execute($par);
    $r = $st->fetchAll();
    if (!$r) cevap('Şu an önerebileceğim rafta kitap bulamadım.', [], [], ['Tükenen kitaplar']);
    $liste = array_map(fn($b) => oge($b['kitap_adi'], $b['yazar'] . ($b['kategori'] ? ' · ' . $b['kategori'] : ''), (int)$b['mevcut_stok'] . ' rafta', 'ok'), $r);
    cevap('Rafta olan ve sevilen birkaç kitap' . ($par ? ' (' . $par[0] . ')' : '') . ':', $liste, [], ['En popüler kitaplar']);
}

function kurallar(): void
{
    cevap('Kütüphane kuralları:', [
        oge('Ödünç süresi', 'Varsayılan ' . VARSAYILAN_ODUNC_GUN . ' gün, ödünç verirken değiştirilebilir'),
        oge('Süre uzatma', 'Her seferinde ' . UZATMA_GUN . ' gün, en fazla ' . MAKS_UZATMA . ' kez; süresi geçmiş ödünç uzatılamaz'),
        oge('Üye limiti', 'Bir üye aynı anda en fazla ' . MAKS_AKTIF_ODUNC . ' kitap alabilir'),
        oge('Gecikme cezası', 'Gün başına ' . GUNLUK_CEZA . ' TL, iade anında kesinleşir'),
    ], [], ['Nasıl ödünç verilir?', 'Ceza nasıl tahsil edilir?']);
}

function nasil(string $sade): void
{
    $rehber = [
        'iade' => ['İade almak için', ['“Ödünç ve iade” sayfasını açın.', 'Listede kaydı bulun (arama kutusuna üye veya kitap adı yazabilirsiniz).', '“İade al” düğmesine basın. Kitap rafa döner, gecikme varsa ceza otomatik hesaplanır.'], 'odunc.php?filtre=oduncte'],
        'uzat' => ['Süre uzatmak için', ['“Ödünç ve iade” sayfasında kaydı bulun.', 'Takvim (+) simgesine basın; süre ' . UZATMA_GUN . ' gün uzar.', 'En fazla ' . MAKS_UZATMA . ' kez uzatılabilir, süresi geçmiş kayıtlar uzatılamaz.'], 'odunc.php?filtre=oduncte'],
        'tahsil' => ['Ceza tahsil etmek için', ['“Ödünç ve iade” sayfasında “Tahsil bekleyen ceza” sekmesini açın.', 'Ücreti aldıktan sonra ilgili satırda “Tahsil et”e basın.', 'Üyenin geçmişinden de aynı işlemi yapabilirsiniz.'], 'odunc.php?filtre=ceza'],
        'uye' => ['Üye eklemek için', ['“Üyeler ve geçmiş” sayfasını açın.', 'Soldaki formu doldurun: öğrenci/TC no, ad soyad, telefon (isteğe bağlı).', '“Üyeyi kaydet”e basın. Aynı numarayla ikinci kayıt açılamaz.'], 'uyeler.php'],
        'kitap' => ['Kitap eklemek için', ['“Kitap ve stok” sayfasını açın.', 'Kitap adı, yazar, kategori ve nüsha sayısını girin.', '“Kitabı kaydet”e basın. Var olan bir kitaba nüsha eklemek için kaydı düzenleyip stoğu artırın.'], 'kitaplar.php'],
        'aktar' => ['Excel’e aktarmak için', ['Kitaplar, Üyeler veya Ödünç sayfasının sağ üstündeki “Excel’e aktar (CSV)” düğmesine basın.', 'İnen dosya Excel’de Türkçe karakterlerle açılır.'], 'kitaplar.php'],
        'odunc' => ['Ödünç vermek için', ['“Ödünç ve iade” sayfasını açın.', 'Üyeyi ve kitabı seçin (yazarak arayabilirsiniz).', 'Son teslim tarihini seçin ya da hızlı süre düğmelerini kullanın.', '“Ödünç ver”e basın. Stok otomatik düşer; üye limiti (' . MAKS_AKTIF_ODUNC . ') kontrol edilir.'], 'odunc.php'],
    ];
    $anahtar = match (true) {
        var_mi($sade, 'iade') => 'iade',
        var_mi($sade, 'uzat') => 'uzat',
        var_mi($sade, 'ceza|tahsil|ode') => 'tahsil',
        var_mi($sade, 'uye|ogrenci') => 'uye',
        var_mi($sade, 'excel|csv|aktar|indir') => 'aktar',
        var_mi($sade, 'kitap ekle|stok|nusha|kitap kaydet') => 'kitap',
        var_mi($sade, 'odunc|ver') => 'odunc',
        default => null,
    };
    if (!$anahtar) {
        cevap('Hangi işlemi merak ediyorsunuz?', [], [], ['Nasıl ödünç verilir?', 'Nasıl iade alınır?', 'Nasıl üye eklenir?', 'Süre nasıl uzatılır?']);
    }
    [$baslik, $adimlar, $url] = $rehber[$anahtar];
    $liste = [];
    foreach ($adimlar as $i => $a) $liste[] = oge(($i + 1) . '. adım', $a);
    cevap("$baslik:", $liste, [['etiket' => 'Sayfaya git', 'url' => $url]]);
}

/** Kitap ve üye adlarında arama yapar; bulursa cevaplar ve çıkar. */
function varlik_ara(PDO $db, string $terim, string $sade): bool
{
    if (mb_strlen($terim) < 2) return false;

    $kitaplar = [];
    foreach ($db->query("SELECT id, kitap_adi, yazar, kategori, toplam_stok, mevcut_stok FROM kitaplar") as $k) {
        $p = max(eslesme_puani($terim, $k['kitap_adi']), (int)(eslesme_puani($terim, $k['yazar']) * 0.8));
        if ($p > 0) { $k['puan'] = $p; $kitaplar[] = $k; }
    }
    $uyeler = [];
    foreach ($db->query("SELECT id, ogr_no, ad_soyad, telefon FROM uyeler") as $u) {
        $p = max(eslesme_puani($terim, $u['ad_soyad']), $u['ogr_no'] === $terim ? 100 : 0);
        if ($p > 0) { $u['puan'] = $p; $uyeler[] = $u; }
    }
    usort($kitaplar, fn($a, $b) => $b['puan'] <=> $a['puan']);
    usort($uyeler, fn($a, $b) => $b['puan'] <=> $a['puan']);

    if (!$kitaplar && !$uyeler) return false;

    // Soru açıkça üyeyle ilgiliyse ya da yalnızca üye bulunduysa
    $uye_sorusu = var_mi($sade, 'elinde|aldigi|almis|uye|ogrenci|borc|okudugu|okuyor');
    if ($uyeler && (!$kitaplar || $uye_sorusu || $uyeler[0]['puan'] > $kitaplar[0]['puan'])) {
        if (count($uyeler) > 1 && $uyeler[0]['puan'] === $uyeler[1]['puan']) {
            $liste = array_map(fn($u) => oge($u['ad_soyad'], $u['ogr_no']), array_slice($uyeler, 0, 6));
            cevap('Birden fazla üye eşleşti, hangisini kastettiniz?', $liste, [], array_map(fn($u) => $u['ad_soyad'] . ' elindeki kitaplar', array_slice($uyeler, 0, 3)));
        }
        uye_detay($db, $uyeler[0]);
    }

    if (count($kitaplar) > 1 && $kitaplar[0]['puan'] === $kitaplar[1]['puan']) {
        $liste = array_map(fn($k) => oge($k['kitap_adi'], $k['yazar'], $k['mevcut_stok'] > 0 ? $k['mevcut_stok'] . ' rafta' : 'Rafta yok', $k['mevcut_stok'] > 0 ? 'ok' : 'late'), array_slice($kitaplar, 0, 8));
        cevap(count($kitaplar) . ' kitap eşleşti:', $liste, [['etiket' => 'Kitaplarda ara', 'url' => 'kitaplar.php?q=' . rawurlencode($terim)]]);
    }
    kitap_detay($db, $kitaplar[0]);
    return true;
}

function kitap_detay(PDO $db, array $k): void
{
    $st = $db->prepare("
        SELECT u.ad_soyad, o.son_teslim_tarihi FROM odunc_islemleri o JOIN uyeler u ON u.id = o.uye_id
        WHERE o.kitap_id = ? AND o.durum = 'oduncte' ORDER BY o.son_teslim_tarihi
    ");
    $st->execute([$k['id']]);
    $kimde = $st->fetchAll();

    $liste = [];
    foreach ($kimde as $r) {
        $gun = gecikme_gun($r['son_teslim_tarihi']);
        $liste[] = oge($r['ad_soyad'], 'Son teslim ' . tarih($r['son_teslim_tarihi']), $gun > 0 ? "$gun gün gecikti" : 'Ödünçte', $gun > 0 ? 'late' : 'warn');
    }
    $mevcut = (int)$k['mevcut_stok'];
    $metin = "“{$k['kitap_adi']}” ({$k['yazar']}" . ($k['kategori'] ? ", {$k['kategori']}" : '') . '): ';
    if ($mevcut > 0) {
        $metin .= "rafta $mevcut / {$k['toplam_stok']} nüsha var, ödünç verilebilir.";
    } else {
        $metin .= 'şu an rafta nüsha yok.';
        if ($kimde) $metin .= ' En erken ' . tarih($kimde[0]['son_teslim_tarihi']) . ' tarihinde dönmesi bekleniyor.';
    }
    if ($kimde) $metin .= ' Ödünçte olduğu kişiler:';

    $linkler = [];
    if ($mevcut > 0) $linkler[] = ['etiket' => 'Bu kitabı ödünç ver', 'url' => 'odunc.php?kitap_id=' . (int)$k['id']];
    $linkler[] = ['etiket' => 'Kitap kaydını aç', 'url' => 'kitaplar.php?q=' . rawurlencode($k['kitap_adi'])];
    cevap($metin, $liste, $linkler);
}

function uye_detay(PDO $db, array $u): void
{
    $st = $db->prepare("
        SELECT k.kitap_adi, o.son_teslim_tarihi, o.durum, o.gecikme_cezasi, o.ceza_odendi
        FROM odunc_islemleri o JOIN kitaplar k ON k.id = o.kitap_id
        WHERE o.uye_id = ? ORDER BY (o.durum = 'oduncte') DESC, o.id DESC
    ");
    $st->execute([$u['id']]);
    $kayitlar = $st->fetchAll();

    $liste = [];
    $aktif = 0; $borc = 0; $geciken = 0;
    foreach ($kayitlar as $r) {
        if ($r['durum'] === 'oduncte') {
            $aktif++;
            $gun = gecikme_gun($r['son_teslim_tarihi']);
            if ($gun > 0) $geciken++;
            $liste[] = oge($r['kitap_adi'], 'Son teslim ' . tarih($r['son_teslim_tarihi']), $gun > 0 ? "$gun gün gecikti" : 'Okuyor', $gun > 0 ? 'late' : 'warn');
        } elseif (!$r['ceza_odendi']) {
            $borc += (int)$r['gecikme_cezasi'];
        }
    }
    $metin = "{$u['ad_soyad']} ({$u['ogr_no']}): ";
    $metin .= $aktif > 0 ? "elinde $aktif kitap var" : 'şu an elinde kitap yok';
    $metin .= $geciken > 0 ? ", $geciken tanesinin süresi geçmiş" : '';
    $metin .= '. Toplam ' . count($kayitlar) . ' kez kitap almış.';
    $metin .= $borc > 0 ? ' Tahsil bekleyen ceza: ' . para($borc) . '.' : ' Ödenmemiş cezası yok.';
    if ($aktif >= MAKS_AKTIF_ODUNC) $metin .= ' Limit (' . MAKS_AKTIF_ODUNC . ') dolu, yeni kitap verilemez.';

    $linkler = [['etiket' => 'Okuma geçmişi', 'url' => 'uyeler.php?gecmis_id=' . (int)$u['id'] . '#gecmis']];
    if ($aktif < MAKS_AKTIF_ODUNC) $linkler[] = ['etiket' => 'Bu üyeye ödünç ver', 'url' => 'odunc.php?uye_id=' . (int)$u['id']];
    cevap($metin, $liste, $linkler);
}

/** Yerel LLM (Ollama) ile serbest cevap. Kapalıysa ya da hata olursa null. */
function llm_cevap(PDO $db, string $mesaj): ?string
{
    if (BOT_LLM_URL === '') return null;
    $s = $db->query("SELECT COUNT(*) AS cesit, COALESCE(SUM(toplam_stok),0) AS toplam, COALESCE(SUM(mevcut_stok),0) AS mevcut FROM kitaplar")->fetch();
    $g = (int)$db->query("SELECT COUNT(*) FROM odunc_islemleri WHERE durum='oduncte' AND son_teslim_tarihi < CURDATE()")->fetchColumn();
    $sistem = "Sen AtaBook adlı okul/kurum kütüphanesi yönetim panelinin yardımcı botu AtaBot'sun. "
        . "Kütüphane görevlisine kısa, net ve Türkçe cevap ver. Bilmediğin veriyi uydurma; panelde ilgili sayfayı öner. "
        . "Sayfalar: Genel bakış, Kitap ve stok, Üyeler ve geçmiş, Ödünç ve iade. "
        . "Kurallar: ödünç süresi " . VARSAYILAN_ODUNC_GUN . " gün, günlük ceza " . GUNLUK_CEZA . " TL, üye başına en fazla " . MAKS_AKTIF_ODUNC . " kitap, "
        . "süre " . MAKS_UZATMA . " kez " . UZATMA_GUN . " gün uzatılabilir. "
        . "Anlık durum: {$s['cesit']} başlık, {$s['toplam']} nüsha, {$s['mevcut']} rafta, $g gecikmiş ödünç.";
    $govde = json_encode([
        'model' => BOT_LLM_MODEL,
        'stream' => false,
        'messages' => [['role' => 'system', 'content' => $sistem], ['role' => 'user', 'content' => $mesaj]],
        'options' => ['temperature' => 0.3],
    ], JSON_UNESCAPED_UNICODE);
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => $govde, 'timeout' => 30, 'ignore_errors' => true,
    ]]);
    $yanit = @file_get_contents(rtrim(BOT_LLM_URL, '/') . '/api/chat', false, $ctx);
    if ($yanit === false) return null;
    $j = json_decode($yanit, true);
    $metin = trim((string)($j['message']['content'] ?? ''));
    return $metin !== '' ? mb_substr($metin, 0, 1500) : null;
}

// ---------------------------------------------------------------------------
// Niyet belirleme
// ---------------------------------------------------------------------------
$s = sade($mesaj);

try {
    if ($s === '' || var_mi($s, '^(yardim|help|menu|komutlar|ne yapabilirsin|neler yapabilirsin|sen kimsin|nasil kullanilir)\b')) yardim();

    if (var_mi($s, '^(merhaba|selam|selamlar|hey|sa|slm|gunaydin|iyi gunler|iyi aksamlar|naber|nasilsin)\b') && str_word_count($s) <= 3) {
        $ad = explode(' ', aktif_yonetici()['ad_soyad'] ?? '')[0];
        cevap('Merhaba' . ($ad ? " $ad" : '') . '! Size nasıl yardımcı olabilirim?', [], [], $VARSAYILAN_ONERILER);
    }
    if (var_mi($s, '^(tesekkur|tesekkurler|sagol|sag ol|eyvallah|super|harika|tamam)')) {
        cevap('Rica ederim! Başka bir şey lazım olursa buradayım.', [], [], $VARSAYILAN_ONERILER);
    }

    if (var_mi($s, '\bnasil\b|ne yapmaliyim|nereden|adim')) nasil($s);
    if (var_mi($s, 'kural|gunluk ceza|ceza ne kadar|ceza kac|kac kitap alabil|odunc suresi|kac gun (sure|verilir|odunc)|limit')) kurallar();
    if (var_mi($s, 'gecik|suresi gec|teslim etmeyen|iade etmeyen|getirmeyen')) gecikenler($db);
    if (var_mi($s, 'yaklasan|bugun teslim|yarin teslim|bu hafta|teslimi gelen|teslim edilecek|iade edilecek|teslim tarihi gelen')) yaklasanlar($db, $s);
    if (var_mi($s, 'ceza|borc|tahsil|odenmemis')) {
        $t = arama_terimi(preg_replace('/\b(ceza\w*|borc\w*|tahsil\w*|odenmemis|bekleyen|toplam)\b/', '', $s));
        if ($t === '' || !varlik_ara($db, $t, $s . ' borc')) cezalar($db);
    }
    if (var_mi($s, 'populer|en cok|cok okunan|favori|en sevilen')) populer($db);
    if (var_mi($s, 'tukenen|tukendi|rafta olmayan|stokta olmayan|biten|kalmayan')) tukenenler($db);
    if (var_mi($s, 'oner|tavsiye|ne okuyay|ne okusam|okuyacak|okunacak')) oneri($db, $s);
    if (var_mi($s, 'kategori|tur(ler|e)? ')) kategoriler($db, $s);
    if (var_mi($s, '^(ozet|rapor|istatistik)|genel durum|durum nedir|bugunun ozeti|kac kitap var|kac uye|toplam kitap|kutuphane durumu|nasil gidiyor')) ozet($db);

    // Mesaj bir kategori adı içeriyorsa (ör. "çocuk kitapları")
    foreach ($db->query("SELECT DISTINCT kategori FROM kitaplar WHERE kategori IS NOT NULL AND kategori <> ''")->fetchAll(PDO::FETCH_COLUMN) as $kat) {
        if (preg_match('/\b' . preg_quote(sade($kat), '/') . '\b/', $s)) kategoriler($db, $s);
    }

    // Kitap / üye arama
    $terim = arama_terimi($s);
    if ($terim !== '' && varlik_ara($db, $terim, $s)) exit;

    // Yerel yapay zekâ (isteğe bağlı)
    if ($llm = llm_cevap($db, $mesaj)) {
        cevap($llm, [], [], $VARSAYILAN_ONERILER);
    }

    cevap(
        $terim !== ''
            ? "“{$terim}” ile eşleşen bir kitap ya da üye bulamadım. Adı farklı yazmayı deneyin veya aşağıdakilerden birini seçin."
            : 'Bunu tam anlayamadım. Aşağıdakilerden birini deneyebilirsiniz:',
        [], [], $VARSAYILAN_ONERILER
    );
} catch (Throwable $e) {
    error_log('AtaBot hatası: ' . $e->getMessage());
    json_cevap(['hata' => 'Bir hata oluştu, lütfen tekrar deneyin.'], 500);
}
