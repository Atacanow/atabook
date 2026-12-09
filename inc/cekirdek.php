<?php
/**
 * AtaBook çekirdeği: oturum, PDO bağlantısı, güvenlik ve ortak yardımcılar.
 * Her sayfa en üstte (HTML çıktısından önce) bu dosyayı çağırır.
 */
declare(strict_types=1);

date_default_timezone_set('Europe/Istanbul');
mb_internal_encoding('UTF-8');
ini_set('display_errors', '0');   // hata ayrıntısı kullanıcıya gösterilmez, sunucu günlüğüne yazılır
ini_set('log_errors', '1');

require_once __DIR__ . '/ikonlar.php';

const OTURUM_SURESI = 1800;      // 30 dakika işlem yapılmazsa oturum kapanır
const SAYFA_BOYUTU  = 15;
const GIRIS_DENEME  = 5;         // bu kadar hatalı denemeden sonra bekletilir
const GIRIS_BEKLE   = 300;       // saniye

// ---------- Güvenlik başlıkları ----------
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'");

// ---------- Oturum ----------
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('ATABOOKSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

// ---------- Veritabanı (PDO) ----------
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $a = require __DIR__ . '/yapilandirma.php';
    $dsn = "mysql:host={$a['db_host']};port={$a['db_port']};dbname={$a['db_ad']};charset=utf8mb4";
    try {
        $pdo = new PDO($dsn, $a['db_kul'], $a['db_sifre'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,   // gerçek prepared statement
        ]);
        $pdo->exec("SET time_zone = '+03:00'");
    } catch (PDOException $ex) {
        error_log('AtaBook veritabanı hatası: ' . $ex->getMessage());
        http_response_code(500);
        exit('<!DOCTYPE html><meta charset="utf-8"><title>Bağlantı hatası</title>'
            . '<p style="font-family:sans-serif;padding:2rem">Veritabanına bağlanılamadı. '
            . 'MySQL servisinin açık olduğunu, <b>veritabani/atabook.sql</b> dosyasının içe aktarıldığını '
            . 've <b>inc/yapilandirma.php</b> ayarlarını kontrol edin.</p>');
    }
    return $pdo;
}

/** Hazır sorgu çalıştırır; tüm kullanıcı verisi parametre olarak bağlanır. */
function sorgu(string $sql, array $p = []): PDOStatement
{
    $st = db()->prepare($sql);
    foreach ($p as $k => $v) {
        $anahtar = is_int($k) ? $k + 1 : $k;
        $tur = is_int($v) ? PDO::PARAM_INT : (is_null($v) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $st->bindValue($anahtar, $v, $tur);
    }
    $st->execute();
    return $st;
}

// ---------- Çıktı ve yönlendirme ----------
/** XSS koruması: ekrana basılan her değer bundan geçer. */
function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function yonlendir(string $url): never
{
    // Yalnızca site içi göreli adreslere yönlendir (açık yönlendirme yok)
    if (!preg_match('~^[a-z0-9_\-]+\.php(\?[^\r\n]*)?$~i', $url)) {
        $url = 'index.php';
    }
    header('Location: ' . $url);
    exit;
}

function bildir(string $tur, string $mesaj): void
{
    $_SESSION['bildirim'][] = ['tur' => $tur, 'mesaj' => $mesaj];
}

function bildirimler(): array
{
    $b = $_SESSION['bildirim'] ?? [];
    unset($_SESSION['bildirim']);
    return $b;
}

// ---------- CSRF ----------
function csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_alani(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">';
}

// Formlarda dizi beklenmez; dizi gönderilirse boş sayılır (tür karışıklığı hatalarını önler)
foreach ($_POST as $_a => $_d) {
    if (!is_string($_d)) {
        $_POST[$_a] = '';
    }
}
foreach ($_GET as $_a => $_d) {
    if (!is_string($_d)) {
        $_GET[$_a] = '';
    }
}

function post_mu(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

if (post_mu() && !hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
    http_response_code(419);
    bildir('hata', 'Sayfanın süresi dolmuş. Lütfen işlemi tekrar deneyin.');
    yonlendir(basename($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
}

// ---------- Kimlik ve yetki ----------
function kullanici(): ?array
{
    return $_SESSION['kullanici'] ?? null;
}

function admin_mi(): bool
{
    return (kullanici()['rol'] ?? '') === 'admin';
}

function giris_gerekli(): array
{
    $k = kullanici();
    if (!$k) {
        yonlendir('giris.php');
    }
    // Hareketsizlik süresi
    if (time() - ($_SESSION['son_hareket'] ?? 0) > OTURUM_SURESI) {
        oturumu_kapat();
        session_start();
        bildir('uyari', 'Uzun süre işlem yapılmadığı için oturum kapatıldı.');
        yonlendir('giris.php');
    }
    // Hesap kapatıldıysa ya da rolü değiştiyse hemen yansısın
    $guncel = sorgu('SELECT id, kullanici_adi, ad_soyad, rol, aktif FROM kullanicilar WHERE id = ?', [(int)$k['id']])->fetch();
    if (!$guncel || !(int)$guncel['aktif']) {
        oturumu_kapat();
        session_start();
        bildir('hata', 'Hesabınız kapatılmış. Yöneticinize başvurun.');
        yonlendir('giris.php');
    }
    unset($guncel['aktif']);
    $_SESSION['kullanici'] = $guncel;
    $_SESSION['son_hareket'] = time();
    return $guncel;
}

function admin_gerekli(): array
{
    $k = giris_gerekli();
    if ($k['rol'] !== 'admin') {
        http_response_code(403);
        bildir('hata', 'Bu işlem için yönetici yetkisi gerekir.');
        yonlendir('index.php');
    }
    return $k;
}

function oturumu_kapat(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ---------- Ayarlar ve günlük ----------
function ayar(string $anahtar, string $varsayilan = ''): string
{
    static $onbellek = null;
    if ($onbellek === null) {
        $onbellek = sorgu('SELECT anahtar, deger FROM ayarlar')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $onbellek[$anahtar] ?? $varsayilan;
}

function gunluge(string $tur, string $aciklama): void
{
    try {
        sorgu('INSERT INTO gunluk (kullanici_id, tur, aciklama, ip) VALUES (?, ?, ?, ?)', [
            kullanici()['id'] ?? null,
            $tur,
            mb_substr($aciklama, 0, 500),
            substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        ]);
    } catch (Throwable $ex) {
        error_log('Günlük yazılamadı: ' . $ex->getMessage()); // işi durdurmaz
    }
}

// ---------- Girdi doğrulama ----------
/**
 * POST'tan metin alanı okur, kırpar ve kurallara göre denetler.
 * Hata varsa $hatalar dizisine alan adıyla ekler.
 */
function metin_al(string $ad, string $etiket, int $enFazla, bool $zorunlu, array &$hatalar, string $desen = '', string $desenMesaji = ''): string
{
    $d = $_POST[$ad] ?? '';
    if (!is_string($d) || !mb_check_encoding($d, 'UTF-8')) {
        $hatalar[$ad] = "$etiket geçersiz karakter içeriyor.";
        return '';
    }
    $d = trim($d);
    $d = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $d) ?? '';
    $d = preg_replace('/\s+/u', ' ', $d) ?? '';
    if ($d === '') {
        if ($zorunlu) {
            $hatalar[$ad] = "$etiket boş bırakılamaz.";
        }
        return '';
    }
    if (mb_strlen($d) > $enFazla) {
        $hatalar[$ad] = "$etiket en fazla $enFazla karakter olabilir.";
    } elseif ($desen !== '' && !preg_match($desen, $d)) {
        $hatalar[$ad] = $desenMesaji ?: "$etiket geçerli değil.";
    }
    return $d;
}

/** POST'tan tam sayı okur; boşsa null döner. */
function sayi_al(string $ad, string $etiket, int $enAz, int $enCok, bool $zorunlu, array &$hatalar): ?int
{
    $d = trim((string)($_POST[$ad] ?? ''));
    if ($d === '') {
        if ($zorunlu) {
            $hatalar[$ad] = "$etiket boş bırakılamaz.";
        }
        return null;
    }
    if (!preg_match('/^\d{1,9}$/', $d) || (int)$d < $enAz || (int)$d > $enCok) {
        $hatalar[$ad] = "$etiket $enAz ile $enCok arasında bir sayı olmalı.";
        return null;
    }
    return (int)$d;
}

function tarih_gecerli(string $t): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $t);
    return $d && $d->format('Y-m-d') === $t;
}

function saat_gecerli(string $s): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $s);
}

/** GET'ten güvenli tam sayı. */
function get_int(string $ad, int $varsayilan = 0): int
{
    $d = $_GET[$ad] ?? '';
    return is_string($d) && preg_match('/^\d{1,9}$/', $d) ? (int)$d : $varsayilan;
}

function get_str(string $ad, int $enFazla = 100): string
{
    $d = $_GET[$ad] ?? '';
    return is_string($d) ? mb_substr(trim($d), 0, $enFazla) : '';
}

// ---------- Türkçe arama ----------
/** "Çiçek Şiirleri" -> "cicek siirleri": aramada Türkçe harf ve büyük/küçük harf farkı olmaz. */
function sadelestir(string $s): string
{
    $s = strtr($s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ğ' => 'g', 'ğ' => 'g', 'Ü' => 'u', 'ü' => 'u',
        'Ş' => 's', 'ş' => 's', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c', 'Â' => 'a', 'â' => 'a',
        'Î' => 'i', 'î' => 'i', 'Û' => 'u', 'û' => 'u']);
    $s = mb_strtolower($s);
    $s = preg_replace('/[^a-z0-9 ]+/u', ' ', $s) ?? '';
    return trim(preg_replace('/\s+/', ' ', $s) ?? '');
}

/** Arama metnini kelimelere bölüp her biri için "arama LIKE ?" koşulu kurar. */
function arama_kosulu(string $q, string $sutun, array &$param): string
{
    $kosul = [];
    foreach (array_slice(array_filter(explode(' ', sadelestir($q))), 0, 6) as $kelime) {
        $kosul[] = "$sutun LIKE ?";
        $param[] = '%' . $kelime . '%';
    }
    return $kosul ? '(' . implode(' AND ', $kosul) . ')' : '1=1';
}

// ---------- Tarih ve ödünç yardımcıları ----------
const AYLAR = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

function tarih_yaz(?string $t, bool $saat = false): string
{
    if (!$t) {
        return '-';
    }
    $z = strtotime($t);
    return date('j', $z) . ' ' . AYLAR[(int)date('n', $z)] . ' ' . date('Y', $z) . ($saat ? ' ' . date('H:i', $z) : '');
}

/** SQL parçası: teslim günü geçmiş, henüz geri gelmemiş ödünç (o = odunc tablosu). */
const GECIKMIS_SQL = "(o.iade_tarihi IS NULL AND ((o.saat_var = 1 AND o.son_teslim < NOW()) OR (o.saat_var = 0 AND DATE(o.son_teslim) < CURDATE())))";

function teslim_durumu(array $o): array
{
    if (!empty($o['iade_tarihi'])) {
        return ['Geri getirildi', 'yesil'];
    }
    $son = strtotime($o['son_teslim']);
    $simdi = time();
    $bugun = strtotime('today');
    $gun = (int)floor((strtotime(date('Y-m-d', $son)) - $bugun) / 86400);
    $gecti = (int)$o['saat_var'] ? $son < $simdi : $gun < 0;
    if ($gecti) {
        $g = max(1, -$gun);
        return [$gun === 0 ? 'Bugün saati geçti' : "$g gün gecikti", 'kirmizi'];
    }
    if ($gun === 0) {
        return ['Bugün teslim', 'turuncu'];
    }
    if ($gun === 1) {
        return ['Yarın teslim', 'turuncu'];
    }
    return ["$gun gün var", 'gri'];
}

function teslim_yazisi(array $o): string
{
    return tarih_yaz($o['son_teslim'], (bool)(int)$o['saat_var']);
}

// ---------- Sayfalama ----------
function sayfala(int $toplam): array
{
    $son = max(1, (int)ceil($toplam / SAYFA_BOYUTU));
    $sayfa = min(max(1, get_int('sayfa', 1)), $son);
    return [$sayfa, $son, ($sayfa - 1) * SAYFA_BOYUTU];
}

function sayfa_baglantilari(int $sayfa, int $son): string
{
    if ($son <= 1) {
        return '';
    }
    $url = function (int $n): string {
        $p = $_GET;
        $p['sayfa'] = $n;
        return '?' . http_build_query($p);
    };
    $h = '<nav class="sayfalar" aria-label="Sayfalar">';
    $h .= $sayfa > 1 ? '<a href="' . e($url($sayfa - 1)) . '">&lsaquo; Önceki</a>' : '<span class="pasif">&lsaquo; Önceki</span>';
    for ($i = max(1, $sayfa - 2); $i <= min($son, $sayfa + 2); $i++) {
        $h .= $i === $sayfa ? '<span class="aktif">' . $i . '</span>' : '<a href="' . e($url($i)) . '">' . $i . '</a>';
    }
    $h .= $sayfa < $son ? '<a href="' . e($url($sayfa + 1)) . '">Sonraki &rsaquo;</a>' : '<span class="pasif">Sonraki &rsaquo;</span>';
    return $h . '<span class="sayfa-bilgi">Sayfa ' . $sayfa . ' / ' . $son . '</span></nav>';
}

/** Form alanı hatasını gösterir. */
function hata_yaz(array $hatalar, string $ad): string
{
    return isset($hatalar[$ad]) ? '<small class="alan-hata">' . e($hatalar[$ad]) . '</small>' : '';
}

/** Formu tekrar doldurmak için değer. */
function eski(array $v, string $ad): string
{
    return e($v[$ad] ?? '');
}

/** CSV çıktısı (Excel Türkçe karakterleri doğru açsın diye BOM ve ; ayırıcı). */
function csv_gonder(string $dosyaAdi, array $basliklar, iterable $satirlar): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9_\-]/i', '_', $dosyaAdi) . '.csv"');
    $c = fopen('php://output', 'w');
    fwrite($c, "\xEF\xBB\xBF");
    fputcsv($c, $basliklar, ';');
    foreach ($satirlar as $s) {
        // Formül enjeksiyonunu engelle (=, +, -, @ ile başlayan hücreler)
        $s = array_map(fn($h) => preg_match('/^[=+\-@\t\r]/', (string)$h) ? "'" . $h : $h, $s);
        fputcsv($c, $s, ';');
    }
    fclose($c);
    exit;
}
