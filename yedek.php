<?php
/**
 * Veritabanı yedeği: tek bir .sql dosyası olarak indirilir (phpMyAdmin > İçe aktar ile geri yüklenir).
 * Yönetici hesapları ve şifre özetleri bilerek yedeğe EKLENMEZ.
 */
require 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') yonlendir('ayarlar.php');

@set_time_limit(0);
$tablolar = ['ayarlar', 'kitaplar', 'uyeler', 'odunc_islemleri', 'islem_gunlugu']; // dış anahtar sırasına uygun

gunluk_yaz($db, 'sistem', 'Veritabanı yedeği indirildi');

$dosya = 'atabook-yedek-' . date('Y-m-d-His') . '.sql';
header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $dosya . '"');
header('Cache-Control: no-store');

echo "-- AtaBook veritabanı yedeği\n";
echo "-- Oluşturulma: " . date('d.m.Y H:i:s') . "\n";
echo "-- Geri yükleme: phpMyAdmin'de kutuphane_db veritabanını seçip İçe aktar ile bu dosyayı yükleyin.\n";
echo "-- Not: Yönetici hesapları yedeğe dahil değildir; geri yüklemeden sonra ilk açılışta yeni hesap oluşturulur.\n\n";
echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n";

foreach ($tablolar as $t) {
    $olustur = $db->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
    echo "-- ----------------------------\n-- Tablo: $t\n-- ----------------------------\n";
    echo "DROP TABLE IF EXISTS `$t`;\n" . $olustur[1] . ";\n\n";

    $sutunlar = null;
    $grup = [];
    $yaz = function () use (&$grup, &$sutunlar, $t) {
        if (!$grup) return;
        echo "INSERT INTO `$t` (" . $sutunlar . ") VALUES\n" . implode(",\n", $grup) . ";\n";
        $grup = [];
    };
    foreach ($db->query("SELECT * FROM `$t`") as $satir) {
        if ($sutunlar === null) $sutunlar = '`' . implode('`, `', array_keys($satir)) . '`';
        $degerler = [];
        foreach ($satir as $v) $degerler[] = $v === null ? 'NULL' : $db->quote((string)$v);
        $grup[] = '(' . implode(', ', $degerler) . ')';
        if (count($grup) >= 200) $yaz();
    }
    $yaz();
    echo "\n";
}
echo "SET FOREIGN_KEY_CHECKS = 1;\n";
