<?php
/** Listeleri Excel'de Türkçe karakterlerle düzgün açılan CSV olarak indirir. */
require 'db.php';

$tur = $_GET['tur'] ?? '';
$bugun = date('Y-m-d');

switch ($tur) {
    case 'kitaplar':
        $baslik = ['ID', 'Kitap adı', 'Yazar', 'Kategori', 'Toplam stok', 'Rafta', 'Ödünçte', 'Toplam ödünç'];
        $satirlar = $db->query("
            SELECT k.id, k.kitap_adi, k.yazar, COALESCE(k.kategori, ''), k.toplam_stok, k.mevcut_stok,
                   k.toplam_stok - k.mevcut_stok,
                   (SELECT COUNT(*) FROM odunc_islemleri o WHERE o.kitap_id = k.id)
            FROM kitaplar k ORDER BY k.kitap_adi
        ")->fetchAll(PDO::FETCH_NUM);
        break;

    case 'uyeler':
        $baslik = ['ID', 'Öğrenci/TC no', 'Ad soyad', 'Telefon', 'Elindeki kitap', 'Toplam ödünç', 'Tahsil bekleyen ceza (TL)'];
        $satirlar = $db->query("
            SELECT u.id, u.ogr_no, u.ad_soyad, COALESCE(u.telefon, ''),
                   (SELECT COUNT(*) FROM odunc_islemleri o WHERE o.uye_id = u.id AND o.durum = 'oduncte'),
                   (SELECT COUNT(*) FROM odunc_islemleri o WHERE o.uye_id = u.id),
                   (SELECT COALESCE(SUM(o.gecikme_cezasi),0) FROM odunc_islemleri o WHERE o.uye_id = u.id AND o.durum = 'iade_edildi' AND o.ceza_odendi = 0)
            FROM uyeler u ORDER BY u.ad_soyad
        ")->fetchAll(PDO::FETCH_NUM);
        break;

    case 'odunc':
        $filtre = $_GET['filtre'] ?? 'tumu';
        $kosul = match ($filtre) {
            'oduncte' => "WHERE o.durum = 'oduncte'",
            'geciken' => "WHERE o.durum = 'oduncte' AND o.son_teslim_tarihi < CURDATE()",
            'iade'    => "WHERE o.durum = 'iade_edildi'",
            'ceza'    => "WHERE o.durum = 'iade_edildi' AND o.gecikme_cezasi > 0 AND o.ceza_odendi = 0",
            default   => '',
        };
        $baslik = ['ID', 'Üye', 'Öğrenci/TC no', 'Kitap', 'Veriliş', 'Son teslim', 'İade', 'Durum', 'Ceza (TL)', 'Ceza ödendi'];
        $kayitlar = $db->query("
            SELECT o.*, u.ad_soyad, u.ogr_no, k.kitap_adi
            FROM odunc_islemleri o
            JOIN uyeler u ON o.uye_id = u.id
            JOIN kitaplar k ON o.kitap_id = k.id
            $kosul
            ORDER BY o.id DESC
        ")->fetchAll();
        $satirlar = [];
        foreach ($kayitlar as $r) {
            $aktif = $r['durum'] === 'oduncte';
            $ceza  = $aktif ? gecikme_cezasi($r['son_teslim_tarihi']) : (int)$r['gecikme_cezasi'];
            $satirlar[] = [
                $r['id'], $r['ad_soyad'], $r['ogr_no'], $r['kitap_adi'],
                tarih($r['verilis_tarihi']), tarih($r['son_teslim_tarihi']), tarih($r['iade_tarihi']),
                $aktif ? ($r['son_teslim_tarihi'] < $bugun ? 'Gecikti' : 'Ödünçte') : 'İade edildi',
                $ceza,
                $ceza > 0 ? ($aktif ? 'İşliyor' : ($r['ceza_odendi'] ? 'Evet' : 'Hayır')) : '-',
            ];
        }
        break;

    case 'gunluk':
        $filtre = $_GET['filtre'] ?? '';
        $baslik = ['Tarih', 'Saat', 'Tür', 'İşlem', 'Kullanıcı', 'IP'];
        $st = $db->prepare("SELECT zaman, tur, islem, yonetici, ip FROM islem_gunlugu" . ($filtre !== '' ? " WHERE tur = ?" : '') . " ORDER BY id DESC LIMIT 20000");
        $st->execute($filtre !== '' ? [$filtre] : []);
        $satirlar = [];
        foreach ($st as $r) {
            $satirlar[] = [tarih(substr($r['zaman'], 0, 10)), substr($r['zaman'], 11, 5), $r['tur'], $r['islem'], $r['yonetici'], $r['ip']];
        }
        break;

    default:
        http_response_code(400);
        exit('Geçersiz dışa aktarma türü.');
}

/** Excel'in formül olarak çalıştırmaması için =,+,-,@ ile başlayan metinleri etkisizleştir. */
function hucre($v)
{
    if (is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) return "'" . $v;
    return $v;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="atabook-' . $tur . '-' . $bugun . '.csv"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // Excel için UTF-8 BOM
fputcsv($out, $baslik, ';', '"', '\\');
foreach ($satirlar as $s) {
    fputcsv($out, array_map('hucre', $s), ';', '"', '\\');
}
fclose($out);
