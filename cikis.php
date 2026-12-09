<?php
require __DIR__ . '/inc/cekirdek.php';

// Çıkış yalnızca CSRF korumalı POST ile yapılır (bağlantıyla dışarıdan çıkış yaptırılamaz)
if (post_mu() && kullanici()) {
    gunluge('Oturum', 'Çıkış yapıldı');
    oturumu_kapat();
    session_start();
    bildir('basari', 'Güvenli şekilde çıkış yaptınız.');
}
yonlendir('giris.php');
