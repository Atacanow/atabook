<?php
/**
 * AtaBook - ortak yapılandırma ve yardımcı fonksiyonlar.
 * Her sayfa en üstte bu dosyayı çağırır (HTML çıktısından ÖNCE).
 *
 * Giriş gerektirmeyen bir sayfa, require'dan önce $herkese_acik = true tanımlar.
 * JSON döndüren uç noktalar $api = true tanımlar (giriş yoksa 401 döner).
 */

// ---------- Oturum ----------
if (session_status() === PHP_SESSION_NONE) {
    session_name('atabook');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}
date_default_timezone_set('Europe/Istanbul');
mb_internal_encoding('UTF-8');

// ---------- Ayarlar ----------
$host     = 'localhost';
$dbname   = 'kutuphane_db';
$username = 'root';
$password = ''; // XAMPP'ta varsayılan olarak boştur

define('GUNLUK_CEZA', 5);           // Günlük gecikme cezası (TL)
define('VARSAYILAN_ODUNC_GUN', 14); // Varsayılan ödünç süresi (gün)
define('MAKS_AKTIF_ODUNC', 3);      // Bir üyenin aynı anda alabileceği kitap sayısı
define('UZATMA_GUN', 7);            // "Süre uzat" bir seferde kaç gün ekler
define('MAKS_UZATMA', 2);           // Bir ödünç kaydı en fazla kaç kez uzatılabilir
define('SAYFA_BOYUTU', 10);         // Liste başına kayıt

// AtaBot için isteğe bağlı yerel yapay zekâ (Ollama). Boş bırakılırsa bot yalnızca
// kendi kurallarıyla çalışır. Örnek: 'http://localhost:11434' ve 'llama3.2'
define('BOT_LLM_URL', '');
define('BOT_LLM_MODEL', 'llama3.2');

define('SEMA_SURUM', 2); // Veritabanı şeması sürümü (otomatik güncelleme için)

// Yerel ayar dosyası varsa (git'e eklenmez) yukarıdaki değişkenleri ezebilir.
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

// ---------- Veritabanı ----------
try {
    $db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    // MySQL'in CURDATE()/NOW() değerleri PHP ile aynı saat diliminde olsun
    $db->exec("SET time_zone = '" . date('P') . "'");
} catch (PDOException $e) {
    error_log('AtaBook DB hatası: ' . $e->getMessage());
    http_response_code(500);
    die('Veritabanına bağlanılamadı. MySQL servisinin çalıştığını ve db.php içindeki ayarları kontrol edin.');
}

/**
 * Eski kurulumlar için eksik tablo/sütunları ekler. Oturum başına bir kez çalışır,
 * böylece mevcut veritabanını elle güncellemek gerekmez.
 */
function sema_guncelle(PDO $db): void
{
    if (($_SESSION['sema'] ?? 0) === SEMA_SURUM) return;

    $db->exec("CREATE TABLE IF NOT EXISTS yoneticiler (
        id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        kullanici_adi VARCHAR(50)  NOT NULL,
        ad_soyad      VARCHAR(100) NOT NULL,
        sifre_hash    VARCHAR(255) NOT NULL,
        son_giris     DATETIME NULL,
        olusturma     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_kullanici (kullanici_adi)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci");

    $sutunlar = [
        ['kitaplar',        'kategori',      "VARCHAR(80) NULL AFTER yazar"],
        ['odunc_islemleri', 'uzatma_sayisi', "TINYINT UNSIGNED NOT NULL DEFAULT 0"],
        ['odunc_islemleri', 'ceza_odendi',   "TINYINT(1) NOT NULL DEFAULT 0"],
    ];
    $kontrol = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    foreach ($sutunlar as [$tablo, $sutun, $tanim]) {
        $kontrol->execute([$tablo, $sutun]);
        if ((int)$kontrol->fetchColumn() === 0) {
            $db->exec("ALTER TABLE `$tablo` ADD COLUMN `$sutun` $tanim");
        }
    }
    $_SESSION['sema'] = SEMA_SURUM;
}

try {
    sema_guncelle($db);
} catch (Throwable $e) {
    error_log('AtaBook şema güncelleme hatası: ' . $e->getMessage());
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

function para(int $tl): string
{
    return number_format($tl, 0, ',', '.') . ' TL';
}

function gecerli_tarih(string $t): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $t);
    return $d && $d->format('Y-m-d') === $t;
}

/** LIKE aramalarında kullanıcının yazdığı % ve _ karakterlerini düz metin yapar. */
function like(string $q): string
{
    return '%' . addcslashes($q, '%_\\') . '%';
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

/** Bugüne göre kalan gün (negatifse gecikmiş). */
function kalan_gun(string $son_teslim): int
{
    $b = new DateTime(date('Y-m-d'));
    $s = new DateTime($son_teslim);
    $f = (int)$b->diff($s)->days;
    return $s >= $b ? $f : -$f;
}

/** Türkiye telefon numarasından wa.me bağlantısı üretir; geçersizse null. */
function whatsapp_link(?string $telefon, string $mesaj): ?string
{
    $n = preg_replace('/\D/', '', (string)$telefon);
    if ($n === '') return null;
    if (str_starts_with($n, '0')) $n = '90' . substr($n, 1);
    elseif (strlen($n) === 10) $n = '90' . $n;
    if (strlen($n) < 11) return null;
    return 'https://wa.me/' . $n . '?text=' . rawurlencode($mesaj);
}

function json_cevap(array $veri, int $kod = 200): void
{
    http_response_code($kod);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($veri, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------- Form verisini koruma (doğrulama hatasında) ----------
$GLOBALS['_eski'] = $_SESSION['eski'] ?? [];
unset($_SESSION['eski']);

function eski_sakla(): void
{
    $veri = $_POST;
    unset($veri['csrf']);
    $_SESSION['eski'] = $veri;
}

function eski(string $alan, $varsayilan = '')
{
    return $GLOBALS['_eski'][$alan] ?? $varsayilan;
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
    $gelen = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)$gelen)) {
        if (!empty($api)) json_cevap(['hata' => 'Oturum doğrulanamadı, sayfayı yenileyin.'], 419);
        http_response_code(419);
        die('Oturum doğrulanamadı. Sayfayı yenileyip işlemi tekrar deneyin.');
    }
}

// ---------- Giriş kontrolü ----------
function aktif_yonetici(): ?array
{
    return $_SESSION['yonetici'] ?? null;
}

if (empty($herkese_acik) && !aktif_yonetici()) {
    if (!empty($api)) json_cevap(['hata' => 'Oturum süresi doldu, tekrar giriş yapın.'], 401);
    $hedef = basename($_SERVER['PHP_SELF']);
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $hedef !== 'index.php') {
        $qs = $_SERVER['QUERY_STRING'] ?? '';
        yonlendir('giris.php?d=' . urlencode($hedef . ($qs !== '' ? '?' . $qs : '')));
    }
    yonlendir('giris.php');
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

/** Mevcut sorgu parametrelerini koruyup bazılarını değiştiren URL. */
function url_ile(array $degisen): string
{
    $p = array_merge($_GET, $degisen);
    $p = array_filter($p, fn($v) => $v !== null && $v !== '');
    return '?' . http_build_query($p);
}

function sayfalama(int $sayfa, int $son): string
{
    if ($son <= 1) return '';
    $h = '<nav aria-label="Sayfalar" class="mt-3"><ul class="pagination pagination-sm mb-0 justify-content-end">';
    $h .= '<li class="page-item' . ($sayfa <= 1 ? ' disabled' : '') . '"><a class="page-link" href="' . e(url_ile(['sayfa' => max(1, $sayfa - 1)])) . '" aria-label="Önceki"><i class="bi bi-chevron-left"></i></a></li>';
    for ($i = max(1, $sayfa - 2); $i <= min($son, $sayfa + 2); $i++) {
        $h .= '<li class="page-item' . ($i === $sayfa ? ' active' : '') . '"><a class="page-link" href="' . e(url_ile(['sayfa' => $i])) . '">' . $i . '</a></li>';
    }
    $h .= '<li class="page-item' . ($sayfa >= $son ? ' disabled' : '') . '"><a class="page-link" href="' . e(url_ile(['sayfa' => min($son, $sayfa + 1)])) . '" aria-label="Sonraki"><i class="bi bi-chevron-right"></i></a></li>';
    return $h . '</ul></nav>';
}
