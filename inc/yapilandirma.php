<?php
/**
 * Veritabanı bağlantı ayarları.
 * XAMPP'ta varsayılan kullanıcı "root", şifre boştur.
 * Farklı bir sunucuda ortam değişkenleriyle de verilebilir.
 */
return [
    'db_host' => getenv('ATABOOK_DB_HOST') ?: '127.0.0.1',
    'db_port' => getenv('ATABOOK_DB_PORT') ?: '3306',
    'db_ad'   => getenv('ATABOOK_DB_AD')   ?: 'atabook_db',
    'db_kul'  => getenv('ATABOOK_DB_KUL')  ?: 'root',
    'db_sifre'=> getenv('ATABOOK_DB_SIFRE') !== false ? getenv('ATABOOK_DB_SIFRE') : '',
];
