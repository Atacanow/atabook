<?php
/**
 * AtaBook - ortak yapılandırma ve yardımcı fonksiyonlar.
 * Her sayfa en üstte bu dosyayı çağırır (HTML çıktısından ÖNCE).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Europe/Istanbul');
mb_internal_encoding('UTF-8');

// ---------- Ayarlar ----------
$host     = 'localhost';
$dbname   = 'kutuphane_db';
$username = 'root';
$password = ''; // XAMPP'ta varsayılan olarak boştur

define('GUNLUK_CEZA', 5);          // Günlük gecikme cezası (TL)
define('VARSAYILAN_ODUNC_GUN', 14); // Varsayılan ödünç süresi (gün)
define('MAKS_AKTIF_ODUNC', 3);     // Bir üyenin aynı anda alabileceği kitap sayısı
define('SAYFA_BOYUTU', 10);        // Liste başına kayıt

// ---------- Veritabanı ----------
try {
    $db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    error_log('AtaBook DB hatası: ' . $e->getMessage());
    http_response_code(500);
    die('Veritabanına bağlanılamadı. MySQL servisinin çalıştığını ve db.php içindeki ayarları kontrol edin.');
}

// ---------- Yardımcılar ----------
function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function yonlendir(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function tarih($t): string
{
    return $t ? date('d.m.Y', strtotime($t)) : '-';
}

function gecerli_tarih(string $t): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $t);
    return $d && $d->format('Y-m-d') === $t;
}

/** Son teslim tarihinden bitişe kadar geçen gün (gecikme yoksa 0). */
function gecikme_gun(string $son_teslim, ?string $bitis = null): int
{
    $b = new DateTime($bitis ?: date('Y-m-d'));
    $s = new DateTime($son_teslim);
    return $b > $s ? (int)$s->diff($b)->days : 0;
}

function gecikme_cezasi(string $son_teslim, ?string $bitis = null): int
{
    return gecikme_gun($son_teslim, $bitis) * GUNLUK_CEZA;
}

// ---------- CSRF ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        die('Oturum doğrulanamadı. Sayfayı yenileyip işlemi tekrar deneyin.');
    }
}

// ---------- Bildirimler (flash) ----------
function flash(string $tur, string $mesaj): void
{
    $_SESSION['flash'][] = ['tur' => $tur, 'mesaj' => $mesaj];
}

function flash_al(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------- Transaction yardımcısı ----------
/**
 * $fn içindeki tüm sorguları tek transaction'da çalıştırır.
 * RuntimeException => kullanıcıya gösterilecek iş kuralı hatası.
 * $fn string döndürürse başarı mesajı olarak o kullanılır.
 */
function islem_yap(PDO $db, callable $fn, string $basari): bool
{
    try {
        $db->beginTransaction();
        $sonuc = $fn($db);
        $db->commit();
        flash('success', is_string($sonuc) ? $sonuc : $basari);
        return true;
    } catch (RuntimeException $e) {
        if ($db->inTransaction()) $db->rollBack();
        flash('danger', $e->getMessage());
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('AtaBook işlem hatası: ' . $e->getMessage());
        flash('danger', 'Beklenmeyen bir hata oluştu, işlem geri alındı.');
    }
    return false;
}

// ---------- Sayfalama ----------
function sayfa_hesapla(int $toplam): array
{
    $limit = SAYFA_BOYUTU;
    $son   = max(1, (int)ceil($toplam / $limit));
    $sayfa = min(max(1, (int)($_GET['sayfa'] ?? 1)), $son);
    return [$sayfa, $limit, ($sayfa - 1) * $limit, $son];
}

function sayfalama(int $sayfa, int $son): string
{
    if ($son <= 1) return '';
    $url = function (int $n): string {
        $p = $_GET;
        $p['sayfa'] = $n;
        return '?' . http_build_query($p);
    };
    $h = '<nav aria-label="Sayfalar" class="mt-3"><ul class="pagination pagination-sm mb-0 justify-content-end">';
    $h .= '<li class="page-item' . ($sayfa <= 1 ? ' disabled' : '') . '"><a class="page-link" href="' . e($url(max(1, $sayfa - 1))) . '" aria-label="Önceki"><i class="bi bi-chevron-left"></i></a></li>';
    for ($i = max(1, $sayfa - 2); $i <= min($son, $sayfa + 2); $i++) {
        $h .= '<li class="page-item' . ($i === $sayfa ? ' active' : '') . '"><a class="page-link" href="' . e($url($i)) . '">' . $i . '</a></li>';
    }
    $h .= '<li class="page-item' . ($sayfa >= $son ? ' disabled' : '') . '"><a class="page-link" href="' . e($url(min($son, $sayfa + 1))) . '" aria-label="Sonraki"><i class="bi bi-chevron-right"></i></a></li>';
    return $h . '</ul></nav>';
}
