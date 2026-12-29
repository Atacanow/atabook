/*
 * AtaBook · GitHub Pages demosu
 *
 * Asıl uygulama PHP + MySQL ile çalışır (depodaki *.php dosyaları). GitHub Pages PHP çalıştıramadığı
 * için bu dosya aynı sayfaları ve kuralları tarayıcıda yeniden kurar:
 *   - Veritabanı tabloları (kullanicilar, kitaplar, uyeler, odunc, ayarlar, gunluk) localStorage'da
 *     tek bir JSON nesnesi olarak durur. Her ziyaretçinin verisi yalnızca kendi tarayıcısındadır.
 *   - Sayfalar adres çubuğundaki # ile seçilir: #kitaplar?yeni=1, #uyeler?gecmis=3 ...
 *   - Doğrulama kuralları ve mesajlar PHP sürümüyle aynıdır (inc/cekirdek.php, *.php).
 * Demo boş başlar; yalnızca giriş için iki demo hesabı (yönetici ve kullanıcı) vardır.
 */
(function () {
    'use strict';

    // ===================== Sabitler =====================
    const ANAHTAR = 'atabook_demo_v1';
    const SAYFA_BOYUTU = 15;
    const AYLAR = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
    const ROLLER = { admin: 'Yönetici (Admin)', kullanici: 'Kullanıcı' };
    const KITAP_TURLERI = ['Roman', 'Hikâye', 'Şiir', 'Deneme', 'Masal', 'Çizgi roman', 'Tarih', 'Bilim', 'Ders kitabı',
        'Kaynak kitap', 'Ansiklopedi', 'Biyografi', 'Din', 'Felsefe', 'Psikoloji', 'Çocuk', 'Gençlik', 'Diğer'];
    const DEPO_ADRESI = 'https://github.com/Atacanow/atabook';

    // ===================== Simgeler (inc/ikonlar.php ile aynı) =====================
    const YOLLAR = {
        ev: '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/>',
        ver: '<path d="M4 12h12"/><path d="m12 6 6 6-6 6"/><path d="M20 4v16"/>',
        al: '<path d="M20 12H8"/><path d="m12 6-6 6 6 6"/><path d="M4 4v16"/>',
        kitap: '<path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20v17H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 19.5V21.5"/><path d="M8 7h8"/>',
        uye: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7"/><path d="M18 14.5a6.5 6.5 0 0 1 3.5 5.5"/>',
        rapor: '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
        kullanici: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/><path d="m17 3 1.5 1.5L21 2"/>',
        ayar: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        gunluk: '<path d="M8 2v4"/><path d="M16 2v4"/><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M3 10h18"/><path d="M8 14h8"/><path d="M8 18h5"/>',
        cikis: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        ekle: '<path d="M12 5v14"/><path d="M5 12h14"/>',
        duzenle: '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        sil: '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/>',
        ara: '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        saat: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        uyari: '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        indir: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
        gecmis: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
        tamam: '<path d="M20 6 9 17l-5-5"/>',
        menu: '<path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/>',
        kapat: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        kilit: '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    };
    function ikon(ad, sinif) {
        return '<svg class="' + (sinif || 'ikon') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (YOLLAR[ad] || '') + '</svg>';
    }

    // ===================== Yardımcılar =====================
    /** XSS koruması: ekrana basılan her değer bundan geçer (PHP'deki e()). */
    function e(v) {
        return String(v === null || v === undefined ? '' : v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }
    const iki = (n) => String(n).padStart(2, '0');
    function ymd(d) { return d.getFullYear() + '-' + iki(d.getMonth() + 1) + '-' + iki(d.getDate()); }
    function simdi() { const d = new Date(); return ymd(d) + ' ' + iki(d.getHours()) + ':' + iki(d.getMinutes()) + ':' + iki(d.getSeconds()); }
    function bugun() { return ymd(new Date()); }
    function cozumle(t) { // 'YYYY-MM-DD[ HH:MM[:SS]]' -> yerel Date
        const m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/.exec(t || '');
        return m ? new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0), +(m[6] || 0)) : null;
    }
    function gunEkle(gun, n) { const d = cozumle(gun); d.setDate(d.getDate() + n); return ymd(d); }
    function tarihGecerli(t) { return /^\d{4}-\d{2}-\d{2}$/.test(t) && ymd(cozumle(t)) === t; }
    function saatGecerli(s) { return /^([01]\d|2[0-3]):[0-5]\d$/.test(s); }
    function tarihYaz(t, saat) {
        const d = cozumle(t);
        if (!d) return '-';
        return d.getDate() + ' ' + AYLAR[d.getMonth() + 1] + ' ' + d.getFullYear() + (saat ? ' ' + iki(d.getHours()) + ':' + iki(d.getMinutes()) : '');
    }
    const trSirala = (a, b) => String(a).localeCompare(String(b), 'tr', { sensitivity: 'base' });

    /** "Çiçek Şiirleri" -> "cicek siirleri" (inc/cekirdek.php sadelestir) */
    function sadelestir(s) {
        const harita = { 'İ': 'i', 'I': 'i', 'ı': 'i', 'Ğ': 'g', 'ğ': 'g', 'Ü': 'u', 'ü': 'u', 'Ş': 's', 'ş': 's', 'Ö': 'o', 'ö': 'o',
            'Ç': 'c', 'ç': 'c', 'Â': 'a', 'â': 'a', 'Î': 'i', 'î': 'i', 'Û': 'u', 'û': 'u' };
        s = String(s || '').replace(/[İIıĞğÜüŞşÖöÇçÂâÎîÛû]/g, (h) => harita[h]).toLowerCase();
        return s.replace(/[^a-z0-9 ]+/g, ' ').replace(/\s+/g, ' ').trim();
    }
    /** Aramadaki her kelime metinde geçiyor mu (arama_kosulu) */
    function eslesir(q, metin) {
        const kelimeler = sadelestir(q).split(' ').filter(Boolean).slice(0, 6);
        return kelimeler.every((k) => metin.indexOf(k) !== -1);
    }

    // ===================== Veri (localStorage) =====================
    function bosVeri() {
        const t = simdi();
        return {
            surum: 1,
            sira: { kullanici: 2, kitap: 0, uye: 0, odunc: 0, gunluk: 0 },
            kullanicilar: [
                { id: 1, kullanici_adi: 'yonetici', ad_soyad: 'Demo Yönetici', rol: 'admin', aktif: 1, son_giris: null, olusturma: t },
                { id: 2, kullanici_adi: 'gorevli', ad_soyad: 'Demo Görevli', rol: 'kullanici', aktif: 1, son_giris: null, olusturma: t },
            ],
            kitaplar: [], uyeler: [], odunc: [], gunluk: [],
            ayarlar: { kutuphane_adi: 'Okul Kütüphanesi', odunc_suresi: '15', kitap_siniri: '3', uzatma_gunu: '7', gecikme_cezasi: '1.00' },
            oturum: null,
        };
    }
    let V;
    try { V = JSON.parse(localStorage.getItem(ANAHTAR) || 'null'); } catch (x) { V = null; }
    if (!V || V.surum !== 1) V = bosVeri();
    function kaydet() {
        try { localStorage.setItem(ANAHTAR, JSON.stringify(V)); } catch (x) { /* gizli pencere: yalnızca bellekte kalır */ }
    }
    const ayar = (a, vars) => (V.ayarlar[a] !== undefined ? String(V.ayarlar[a]) : (vars || ''));
    const kullanici = () => V.kullanicilar.find((k) => k.id === V.oturum && k.aktif) || null;
    const adminMi = () => (kullanici() || {}).rol === 'admin';
    function gunluge(tur, aciklama) {
        const k = kullanici();
        V.gunluk.push({ id: ++V.sira.gunluk, zaman: simdi(), kullanici_id: k ? k.id : null, tur: tur, aciklama: String(aciklama).slice(0, 500) });
    }

    const kitapBul = (id) => V.kitaplar.find((k) => k.id === id && !k.silindi) || null;
    const kitapHer = (id) => V.kitaplar.find((k) => k.id === id) || null;
    const uyeBul = (id) => V.uyeler.find((u) => u.id === id && !u.silindi) || null;
    const uyeHer = (id) => V.uyeler.find((u) => u.id === id) || null;
    const kisiAdi = (id) => { const k = V.kullanicilar.find((x) => x.id === id); return k ? k.ad_soyad : null; };
    const aktifOdunc = (kitapId) => V.odunc.find((o) => o.kitap_id === kitapId && !o.iade_tarihi) || null;
    const kitapArama = (k) => sadelestir([k.ad, k.yazar, k.yayinevi, k.tur, k.kitap_no, k.isbn, k.raf].join(' '));
    const uyeArama = (u) => sadelestir([u.ad_soyad, u.sinif, u.uye_no, String(u.telefon || '').replace(/\D/g, '')].join(' '));

    /** Teslim günü geçmiş, henüz geri gelmemiş ödünç (GECIKMIS_SQL) */
    function gecikmis(o) {
        if (o.iade_tarihi) return false;
        return o.saat_var ? cozumle(o.son_teslim) < new Date() : o.son_teslim.slice(0, 10) < bugun();
    }
    function teslimDurumu(o) {
        if (o.iade_tarihi) return ['Geri getirildi', 'yesil'];
        const gun = Math.round((cozumle(o.son_teslim.slice(0, 10)) - cozumle(bugun())) / 86400000);
        const gecti = o.saat_var ? cozumle(o.son_teslim) < new Date() : gun < 0;
        if (gecti) return [gun === 0 ? 'Bugün saati geçti' : Math.max(1, -gun) + ' gün gecikti', 'kirmizi'];
        if (gun === 0) return ['Bugün teslim', 'turuncu'];
        if (gun === 1) return ['Yarın teslim', 'turuncu'];
        return [gun + ' gün var', 'gri'];
    }
    const teslimYazisi = (o) => tarihYaz(o.son_teslim, !!o.saat_var);

    // ----- Gecikme cezası (inc/cekirdek.php ile aynı kurallar) -----
    /** Kaç gün gecikti: geri geldiyse geri geldiği güne, gelmediyse bugüne göre. */
    function gecikmeGunu(o) {
        const an = o.iade_tarihi ? cozumle(o.iade_tarihi) : new Date();
        const son = cozumle(o.son_teslim);
        const gun = Math.round((cozumle(ymd(an)) - cozumle(o.son_teslim.slice(0, 10))) / 86400000);
        if (o.saat_var) return an > son ? Math.max(1, gun) : 0;
        return Math.max(0, gun);
    }
    const gunlukCeza = () => Math.max(0, parseFloat(ayar('gecikme_cezasi', '0')) || 0);
    /** Geri gelmişte kaydedilen tutar, okuyucudakinde bugüne kadar biriken tutar. */
    const cezaTutari = (o) => (o.iade_tarihi ? +(o.ceza || 0) : Math.round(gecikmeGunu(o) * gunlukCeza() * 100) / 100);
    const paraYaz = (t) => (+t).toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';
    const odenmemisCeza = (uyeId) => V.odunc.filter((o) => o.uye_id === uyeId && o.iade_tarihi && o.ceza > 0 && !o.ceza_odendi).reduce((t, o) => t + o.ceza, 0);
    function cezaHucresi(o) {
        const t = cezaTutari(o);
        if (t <= 0) return '<span class="soluk">-</span>';
        if (!o.iade_tarihi) return '<span class="etiket turuncu">' + e(paraYaz(t)) + '</span><small class="soluk blok">biriken, ' + gecikmeGunu(o) + ' gün</small>';
        return o.ceza_odendi ? '<span class="etiket yesil">' + e(paraYaz(t)) + ' ödendi</span>' : '<span class="etiket kirmizi">' + e(paraYaz(t)) + ' ödenmedi</span>';
    }
    function siradakiKitapNo() {
        let en = 0;
        V.kitaplar.forEach((k) => { if (/^[0-9]+$/.test(k.kitap_no)) en = Math.max(en, parseInt(k.kitap_no, 10)); });
        return en + 1;
    }
    const siradakiUyeNo = () => V.uyeler.reduce((m, u) => Math.max(m, u.uye_no), 0) + 1;
    const elindeki = (uyeId) => V.odunc.filter((o) => o.uye_id === uyeId && !o.iade_tarihi).length;
    const gecikenSayisi = (uyeId) => V.odunc.filter((o) => o.uye_id === uyeId && gecikmis(o)).length;

    // ===================== Bildirimler ve form durumu =====================
    let bildirimListesi = [];
    function bildir(tur, mesaj) { bildirimListesi.push({ tur: tur, mesaj: mesaj }); }
    let formDurumu = null; // hatalı gönderimde form, girilen değerler ve hatalarla yeniden çizilir

    // ===================== Girdi doğrulama (metin_al, sayi_al) =====================
    function metinAl(fd, ad, etiket, enFazla, zorunlu, hatalar, desen, desenMesaji) {
        let d = String(fd.get(ad) || '').trim().replace(/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/g, '').replace(/\s+/g, ' ');
        if (d === '') { if (zorunlu) hatalar[ad] = etiket + ' boş bırakılamaz.'; return ''; }
        if (d.length > enFazla) hatalar[ad] = etiket + ' en fazla ' + enFazla + ' karakter olabilir.';
        else if (desen && !desen.test(d)) hatalar[ad] = desenMesaji || etiket + ' geçerli değil.';
        return d;
    }
    function sayiAl(fd, ad, etiket, enAz, enCok, zorunlu, hatalar) {
        const d = String(fd.get(ad) || '').trim();
        if (d === '') { if (zorunlu) hatalar[ad] = etiket + ' boş bırakılamaz.'; return null; }
        if (!/^\d{1,9}$/.test(d) || +d < enAz || +d > enCok) { hatalar[ad] = etiket + ' ' + enAz + ' ile ' + enCok + ' arasında bir sayı olmalı.'; return null; }
        return +d;
    }
    function ondalikAl(fd, ad, etiket, enAz, enCok, hatalar) {
        const d = String(fd.get(ad) || '').trim().replace(',', '.');
        if (d === '') { hatalar[ad] = etiket + ' boş bırakılamaz.'; return null; }
        if (!/^\d{1,6}(\.\d{1,2})?$/.test(d) || +d < enAz || +d > enCok) { hatalar[ad] = etiket + ' ' + enAz + ' ile ' + enCok + ' arasında bir tutar olmalı (ör. 1,50).'; return null; }
        return Math.round(+d * 100) / 100;
    }
    const hataYaz = (h, ad) => (h && h[ad] ? '<small class="alan-hata">' + e(h[ad]) + '</small>' : '');
    const eski = (v, ad) => e(v && v[ad] !== undefined && v[ad] !== null ? v[ad] : '');

    // ===================== Adres (#sayfa?a=b) =====================
    function rota() {
        // Çözme işini URLSearchParams yapar; burada da çözülürse aramadaki &, + ve % bozulur
        const h = location.hash.replace(/^#\/?/, '');
        const i = h.indexOf('?');
        const sayfa = (i < 0 ? h : h.slice(0, i)) || 'index';
        const p = new URLSearchParams(i < 0 ? '' : h.slice(i + 1));
        return { sayfa: sayfa, p: p };
    }
    function adres(sayfa, param) {
        const p = new URLSearchParams();
        Object.keys(param || {}).forEach((k) => { const v = param[k]; if (v !== null && v !== undefined && v !== '') p.set(k, v); });
        const s = p.toString();
        return '#' + sayfa + (s ? '?' + s : '');
    }
    function git(hedef) {
        if (location.hash === hedef) ciz(); else location.hash = hedef;
    }
    const getInt = (p, ad) => (/^\d{1,9}$/.test(p.get(ad) || '') ? +p.get(ad) : 0);
    const getStr = (p, ad, n) => String(p.get(ad) || '').trim().slice(0, n || 100);

    function sayfala(toplam, p) {
        const son = Math.max(1, Math.ceil(toplam / SAYFA_BOYUTU));
        const sayfa = Math.min(Math.max(1, getInt(p, 'sayfa') || 1), son);
        return [sayfa, son, (sayfa - 1) * SAYFA_BOYUTU];
    }
    function sayfaBaglantilari(sayfa, son) {
        if (son <= 1) return '';
        const r = rota();
        const url = (n) => { const p = new URLSearchParams(r.p); p.set('sayfa', n); return '#' + r.sayfa + '?' + p.toString(); };
        let h = '<nav class="sayfalar" aria-label="Sayfalar">';
        h += sayfa > 1 ? '<a href="' + e(url(sayfa - 1)) + '">&lsaquo; Önceki</a>' : '<span class="pasif">&lsaquo; Önceki</span>';
        for (let i = Math.max(1, sayfa - 2); i <= Math.min(son, sayfa + 2); i++) {
            h += i === sayfa ? '<span class="aktif">' + i + '</span>' : '<a href="' + e(url(i)) + '">' + i + '</a>';
        }
        h += sayfa < son ? '<a href="' + e(url(sayfa + 1)) + '">Sonraki &rsaquo;</a>' : '<span class="pasif">Sonraki &rsaquo;</span>';
        return h + '<span class="sayfa-bilgi">Sayfa ' + sayfa + ' / ' + son + '</span></nav>';
    }
    const csvBaglanti = () => { const r = rota(); const p = new URLSearchParams(r.p); p.set('disa', 'csv'); return '#' + r.sayfa + '?' + p.toString(); };

    /** CSV indir (Excel Türkçe karakterleri doğru açsın diye BOM ve ; ayırıcı) */
    function csvGonder(dosyaAdi, basliklar, satirlar) {
        const hucre = (h) => {
            let s = String(h === null || h === undefined ? '' : h);
            if (/^[=+\-@\t\r]/.test(s)) s = "'" + s; // formül enjeksiyonunu engelle
            return /[";\n\r]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
        };
        const metin = '﻿' + [basliklar].concat(satirlar).map((s) => s.map(hucre).join(';')).join('\r\n');
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([metin], { type: 'text/csv;charset=utf-8' }));
        a.download = dosyaAdi.replace(/[^a-z0-9_\-]/gi, '_') + '.csv';
        document.body.appendChild(a);
        a.click();
        setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
    }

    // ===================== Sayfa iskeleti (inc/ust.php, inc/alt.php) =====================
    const MENU = [
        ['index', 'Ana Sayfa', 'ev', false], ['kitap_ver', 'Kitap Ver', 'ver', false], ['geri_al', 'Kitap Geri Al', 'al', false],
        ['kitaplar', 'Kitaplar', 'kitap', false], ['uyeler', 'Üyeler', 'uye', false], ['raporlar', 'Raporlar', 'rapor', false],
        ['kullanicilar', 'Kullanıcılar', 'kullanici', true], ['ayarlar', 'Ayarlar', 'ayar', true], ['gunluk', 'İşlem Günlüğü', 'gunluk', true],
    ];
    function iskelet(aktif, baslik, aciklama, govde, ustDugmeler) {
        const k = kullanici();
        document.title = baslik + ' · ' + ayar('kutuphane_adi', 'AtaBook');
        let menu = '';
        MENU.forEach(([s, ad, simge, yalnizAdmin]) => {
            if (yalnizAdmin && !adminMi()) return;
            if (s === 'kullanicilar') menu += '<div class="menu-ayrac">Yönetim</div>';
            menu += '<a href="#' + s + '" class="' + (aktif === s ? 'secili' : '') + '">' + ikon(simge) + '<span>' + e(ad) + '</span></a>';
        });
        let bild = '';
        bildirimListesi.forEach((b) => {
            bild += '<div class="bildirim bildirim-' + e(b.tur) + '" role="status">' + ikon(b.tur === 'basari' ? 'tamam' : 'uyari') + '<span>' + e(b.mesaj) + '</span>'
                + '<button type="button" class="bildirim-kapat" aria-label="Kapat">' + ikon('kapat') + '</button></div>';
        });
        bildirimListesi = [];
        return '<input type="checkbox" id="menu-ac" class="menu-ac" hidden>'
            + '<header class="ust-serit"><label for="menu-ac" class="menu-dugme" aria-label="Menüyü aç">' + ikon('menu') + '</label><span class="marka-yazi">AtaBook</span></header>'
            + '<aside class="yan-menu" aria-label="Ana menü">'
            + '<a class="marka" href="#index"><span class="marka-isaret">' + ikon('kitap') + '</span><span><strong>AtaBook</strong><small>' + e(ayar('kutuphane_adi', 'Kütüphane')) + '</small></span></a>'
            + '<nav>' + menu + '</nav>'
            + '<div class="menu-alt"><a href="#profil" class="kisi ' + (aktif === 'profil' ? 'secili' : '') + '"><span class="avatar">' + e((k.ad_soyad || '?').charAt(0).toLocaleUpperCase('tr')) + '</span>'
            + '<span><strong>' + e(k.ad_soyad) + '</strong><small>' + (k.rol === 'admin' ? 'Yönetici (Admin)' : 'Kullanıcı') + '</small></span></a>'
            + '<button type="button" class="cikis-dugme" data-eylem="cikis">' + ikon('cikis') + '<span>Çıkış yap</span></button></div>'
            + '</aside><label for="menu-ac" class="menu-perde" aria-hidden="true"></label>'
            + '<main class="icerik">'
            + '<div class="demo-serit">' + ikon('uyari') + '<span>Bu bir <strong>demo</strong>. Kayıtlar yalnızca bu tarayıcıda saklanır, kimseyle paylaşılmaz. Asıl sistem PHP + MySQL ile çalışır: <a href="' + DEPO_ADRESI + '" target="_blank" rel="noopener">kaynak kod</a>.</span>'
            + '<button type="button" data-eylem="sifirla">Demoyu sıfırla</button></div>'
            + '<header class="sayfa-baslik"><div><h1>' + e(baslik) + '</h1>' + (aciklama ? '<p>' + e(aciklama) + '</p>' : '') + '</div>' + (ustDugmeler || '') + '</header>'
            + bild + govde
            + '<footer class="alt-bilgi">AtaBook Kütüphane Sistemi · ' + new Date().getFullYear() + ' · <a href="' + DEPO_ADRESI + '" target="_blank" rel="noopener">GitHub</a></footer>'
            + '</main>';
    }

    // ===================== Giriş (giris.php, rol seçerek) =====================
    function girisSayfasi() {
        document.title = 'Giriş yap · AtaBook';
        let bild = '';
        bildirimListesi.forEach((b) => { bild += '<div class="bildirim bildirim-' + e(b.tur) + '" role="status">' + ikon(b.tur === 'basari' ? 'tamam' : 'uyari') + '<span>' + e(b.mesaj) + '</span></div>'; });
        bildirimListesi = [];
        const hesaplar = V.kullanicilar.filter((k) => k.aktif).sort((a, b) => (a.rol === b.rol ? trSirala(a.ad_soyad, b.ad_soyad) : a.rol === 'admin' ? -1 : 1));
        let dugmeler = '';
        hesaplar.forEach((k) => {
            dugmeler += '<button type="button" class="rol-dugme" data-giris="' + k.id + '"><span class="avatar">' + e(k.ad_soyad.charAt(0).toLocaleUpperCase('tr')) + '</span>'
                + '<span><strong>' + e(k.ad_soyad) + '</strong><small>' + (k.rol === 'admin' ? 'Her şey: silme, kullanıcılar, ayarlar, işlem günlüğü' : 'Kitap verme ve geri alma, kitap ve üye ekleme/düzenleme') + '</small></span>'
                + '<span class="etiket ' + (k.rol === 'admin' ? 'mor' : 'gri') + '">' + e(ROLLER[k.rol]) + '</span></button>';
        });
        return '<div class="giris-kutu"><div class="giris-sol">'
            + '<div class="marka"><span class="marka-isaret">' + ikon('kitap') + '</span><span><strong>AtaBook</strong><small>Kütüphane Sistemi</small></span></div>'
            + '<h2>Kitap ver, geri al, kimde ne var hep bil.</h2><ul>'
            + '<li>' + ikon('tamam') + ' Kitap ve üye kayıtları tek yerde</li><li>' + ikon('tamam') + ' Teslim günü geçenler ilk ekranda</li>'
            + '<li>' + ikon('tamam') + ' Yönetici ve kullanıcı yetkileri ayrı</li><li>' + ikon('tamam') + ' Her işlem kimin yaptığıyla günlükte</li></ul></div>'
            + '<div class="giris-sag"><h1>Demoyu dene</h1><p class="soluk">Hangi rolle girmek istediğinizi seçin. Demoda şifre yoktur.</p>' + bild
            + '<div class="rol-secimi">' + dugmeler + '</div>'
            + '<p class="soluk kucuk giris-not">Demo boş başlar: önce birkaç kitap ve üye ekleyin, sonra kitap verip geri alın. Kayıtlar yalnızca bu tarayıcıda saklanır. '
            + 'Asıl sistemde kullanıcı adı ve şifreyle giriş yapılır (<code>password_hash</code>, oturum, CSRF): <a href="' + DEPO_ADRESI + '" target="_blank" rel="noopener">kaynak kod ve kurulum</a>.</p>'
            + '<p class="soluk kucuk">Bu proje Dicle Üniversitesi Ergani MYO 2026-2027 Güz Dönemi İnternet Programcılığı 2 dersi kapsamında gerçekleştirilmiştir.</p>'
            + '</div></div>';
    }

    // ===================== Ana sayfa (index.php) =====================
    function anaSayfa() {
        const ben = kullanici();
        const kitaplar = V.kitaplar.filter((k) => !k.silindi);
        const okuyucuda = V.odunc.filter((o) => !o.iade_tarihi);
        const geciken = V.odunc.filter(gecikmis).sort((a, b) => trSirala(a.son_teslim, b.son_teslim));
        const say = {
            kitap: kitaplar.length, okuyucuda: okuyucuda.length, geciken: geciken.length,
            uye: V.uyeler.filter((u) => !u.silindi).length,
            bugunVerilen: V.odunc.filter((o) => o.verilis_tarihi.slice(0, 10) === bugun()).length,
            bugunGelen: V.odunc.filter((o) => o.iade_tarihi && o.iade_tarihi.slice(0, 10) === bugun()).length,
        };
        say.rafta = say.kitap - say.okuyucuda;
        const saat = new Date().getHours();
        const selam = saat < 12 ? 'Günaydın' : saat < 18 ? 'İyi günler' : 'İyi akşamlar';

        let h = '<section class="hizli-islemler">'
            + '<a href="#kitap_ver" class="hizli mavi">' + ikon('ver') + '<strong>Kitap Ver</strong><small>Birine kitap ödünç ver</small></a>'
            + '<a href="#geri_al" class="hizli yesil">' + ikon('al') + '<strong>Kitap Geri Al</strong><small>Getirilen kitabı rafa koy</small></a>'
            + '<a href="#kitaplar" class="hizli mor">' + ikon('kitap') + '<strong>Kitaplar</strong><small>Ara, ekle, düzenle</small></a>'
            + '<a href="#uyeler?yeni=1" class="hizli turuncu">' + ikon('uye') + '<strong>Yeni Üye</strong><small>Kitap alacak kişiyi kaydet</small></a></section>'
            + '<section class="kartlar">'
            + '<div class="kart sayi"><span>Toplam kitap</span><strong>' + say.kitap + '</strong></div>'
            + '<div class="kart sayi yesil"><span>Rafta</span><strong>' + say.rafta + '</strong></div>'
            + '<div class="kart sayi mavi"><span>Okuyucuda</span><strong>' + say.okuyucuda + '</strong></div>'
            + '<a class="kart sayi ' + (say.geciken > 0 ? 'kirmizi' : '') + '" href="#raporlar?sekme=gecikenler"><span>Teslimi geçmiş</span><strong>' + say.geciken + '</strong></a>'
            + '<div class="kart sayi"><span>Üye</span><strong>' + say.uye + '</strong></div></section>';
        if (say.kitap === 0) {
            h += '<div class="kart bos-durum">' + ikon('kitap', 'ikon buyuk') + '<h2>Henüz kitap eklenmedi</h2><p>Başlamak için önce kitaplarınızı, sonra kitap alacak üyeleri ekleyin.</p>'
                + '<div class="dugmeler"><a href="#kitaplar?yeni=1" class="dugme ana">' + ikon('ekle') + ' İlk kitabı ekle</a><a href="#uyeler?yeni=1" class="dugme">' + ikon('uye') + ' Üye ekle</a></div></div>';
        }
        h += '<div class="iki-sutun"><section class="kart"><div class="kart-baslik"><h2>' + ikon('uyari') + ' Teslim günü geçenler</h2>'
            + (say.geciken > 8 ? '<a href="#raporlar?sekme=gecikenler">Tümü (' + say.geciken + ')</a>' : '') + '</div>';
        if (!geciken.length) h += '<p class="bos">' + ikon('tamam') + ' Teslim günü geçen kitap yok.</p>';
        else {
            h += '<div class="tablo-kap"><table class="tablo"><thead><tr><th>Kitap</th><th>Kimde</th><th>Teslim günü</th><th>Durum</th></tr></thead><tbody>';
            geciken.slice(0, 8).forEach((o) => {
                const k = kitapHer(o.kitap_id), u = uyeHer(o.uye_id), [d, r] = teslimDurumu(o);
                h += '<tr><td><strong>' + e(k.ad) + '</strong><small class="soluk blok">No: ' + e(k.kitap_no) + '</small></td>'
                    + '<td><a href="#uyeler?gecmis=' + u.id + '">' + e(u.ad_soyad) + '</a><small class="soluk blok">' + e((u.sinif + ' ' + u.telefon).trim()) + '</small></td>'
                    + '<td>' + e(teslimYazisi(o)) + '</td><td><span class="etiket ' + r + '">' + e(d) + '</span>'
                    + (cezaTutari(o) > 0 ? '<small class="soluk blok">' + e(paraYaz(cezaTutari(o))) + ' ceza birikti</small>' : '') + '</td></tr>';
            });
            h += '</tbody></table></div>';
        }
        h += '</section><section class="kart"><div class="kart-baslik"><h2>' + ikon('saat') + ' Son hareketler</h2>'
            + '<span class="soluk kucuk">Bugün ' + say.bugunVerilen + ' verildi, ' + say.bugunGelen + ' geri geldi</span></div>';
        const son = V.odunc.map((o) => ({ o: o, zaman: o.iade_tarihi && o.iade_tarihi > o.verilis_tarihi ? o.iade_tarihi : o.verilis_tarihi }))
            .sort((a, b) => (a.zaman < b.zaman ? 1 : a.zaman > b.zaman ? -1 : b.o.id - a.o.id)).slice(0, 6);
        if (!son.length) h += '<p class="bos">Henüz ödünç işlemi yapılmadı.</p>';
        else {
            h += '<ul class="akis">';
            son.forEach(({ o, zaman }) => {
                const iade = !!o.iade_tarihi;
                h += '<li><span class="nokta ' + (iade ? 'yesil' : 'mavi') + '"></span><div><strong>' + e(kitapHer(o.kitap_id).ad) + '</strong>'
                    + '<small>' + e(uyeHer(o.uye_id).ad_soyad) + ' · ' + (iade ? 'geri getirdi' : 'aldı') + ' · ' + e(tarihYaz(zaman, true)) + '</small></div></li>';
            });
            h += '</ul>';
        }
        h += '</section></div>';
        return iskelet('index', selam + ', ' + ben.ad_soyad.split(' ')[0], tarihYaz(bugun()) + ' · Ne yapmak istiyorsunuz?', h);
    }

    // ===================== Kitap Ver (kitap_ver.php) =====================
    function kitapVerSayfasi(p) {
        const sinir = +ayar('kitap_siniri', '3');
        const genelSure = +ayar('odunc_suresi', '15');
        const fd = formDurumu && formDurumu.sayfa === 'kitap_ver' ? formDurumu : null;
        formDurumu = null;
        const hatalar = fd ? fd.hatalar : {};
        const kid = getInt(p, 'kitap'), uid = getInt(p, 'uye');
        let kitap = kid ? kitapBul(kid) : null;
        if (kitap && aktifOdunc(kitap.id)) kitap = null;
        const uyeKayit = uid ? uyeBul(uid) : null;
        const uye = uyeKayit ? Object.assign({}, uyeKayit, { elinde: elindeki(uyeKayit.id), geciken: gecikenSayisi(uyeKayit.id), borc: odenmemisCeza(uyeKayit.id) }) : null;
        if (kid && !kitap && !fd) bildir('uyari', 'Seçilen kitap rafta değil ya da bulunamadı.');
        const qk = getStr(p, 'qk'), qu = getStr(p, 'qu');
        const ad = (degis) => {
            const o = { kitap: p.get('kitap'), uye: p.get('uye'), qk: p.get('qk'), qu: p.get('qu') };
            return adres('kitap_ver', Object.assign(o, degis));
        };

        let kitapSonuc = [], uyeSonuc = [];
        if (!kitap) {
            kitapSonuc = V.kitaplar.filter((k) => !k.silindi && !aktifOdunc(k.id) && eslesir(qk, kitapArama(k)));
            kitapSonuc.sort(qk === '' ? (a, b) => b.id - a.id : (a, b) => trSirala(a.ad, b.ad));
            kitapSonuc = kitapSonuc.slice(0, 12);
        }
        if (!uye) {
            uyeSonuc = V.uyeler.filter((u) => !u.silindi && eslesir(qu, uyeArama(u))).sort((a, b) => trSirala(a.ad_soyad, b.ad_soyad)).slice(0, 12);
        }
        const sure = uye && uye.odunc_suresi > 0 ? uye.odunc_suresi : genelSure;
        const v = fd ? fd.v : {};
        const varsayilanGun = v.teslim_gunu && tarihGecerli(v.teslim_gunu) ? v.teslim_gunu : gunEkle(bugun(), sure);

        let h = hatalar.genel ? '<div class="bildirim bildirim-hata">' + ikon('uyari') + '<span>' + e(hatalar.genel) + '</span></div>' : '';
        h += '<div class="adimlar"><section class="kart adim ' + (kitap ? 'tamam' : 'acik') + '"><div class="adim-baslik"><span class="adim-no">1</span><h2>Hangi kitap?</h2></div>';
        if (kitap) {
            h += '<div class="secilen"><div><strong>' + e(kitap.ad) + '</strong><small class="soluk blok">No ' + e(kitap.kitap_no) + (kitap.yazar ? ' · ' + e(kitap.yazar) : '') + (kitap.raf ? ' · Raf ' + e(kitap.raf) : '') + '</small></div>'
                + '<a class="dugme kucuk" href="' + e(ad({ kitap: null })) + '">Değiştir</a></div>';
        } else {
            h += '<form class="suzgec" data-git="kitap_ver">' + (uye ? '<input type="hidden" name="uye" value="' + uye.id + '">' : '')
                + '<label class="arama">' + ikon('ara') + '<input type="search" name="qk" value="' + e(qk) + '" placeholder="Kitap adı, yazar ya da kitap numarası" autofocus></label>'
                + '<button class="dugme" type="submit">Ara</button></form>';
            if (!kitapSonuc.length) h += '<p class="bos">' + (qk !== '' ? 'Rafta bu aramaya uyan kitap yok.' : 'Rafta kitap yok. Önce <a href="#kitaplar?yeni=1">kitap ekleyin</a>.') + '</p>';
            else {
                h += '<ul class="secim-listesi">';
                kitapSonuc.forEach((s) => {
                    h += '<li><a href="' + e(ad({ kitap: s.id })) + '"><span><strong>' + e(s.ad) + '</strong><small class="soluk blok">No ' + e(s.kitap_no) + (s.yazar ? ' · ' + e(s.yazar) : '') + (s.raf ? ' · Raf ' + e(s.raf) : '') + '</small></span>'
                        + '<span class="dugme kucuk">Seç</span></a></li>';
                });
                h += '</ul>';
            }
        }
        h += '</section><section class="kart adim ' + (uye ? 'tamam' : kitap ? 'acik' : '') + '"><div class="adim-baslik"><span class="adim-no">2</span><h2>Kim alacak?</h2></div>';
        if (uye) {
            h += '<div class="secilen"><div><strong>' + e(uye.ad_soyad) + '</strong><small class="soluk blok">Üye no ' + uye.uye_no + (uye.sinif ? ' · ' + e(uye.sinif) : '') + ' · Elinde ' + uye.elinde + ' kitap</small></div>'
                + '<a class="dugme kucuk" href="' + e(ad({ uye: null })) + '">Değiştir</a></div>';
            if (uye.geciken > 0) h += '<p class="bildirim bildirim-uyari">' + ikon('uyari') + '<span>Bu kişinin teslim günü geçmiş ' + uye.geciken + ' kitabı var.</span></p>';
            else if (uye.elinde >= sinir) h += '<p class="bildirim bildirim-uyari">' + ikon('uyari') + '<span>Kişi başı kitap sınırına (' + sinir + ') ulaşılmış.</span></p>';
            if (uye.borc > 0) h += '<p class="bildirim bildirim-uyari">' + ikon('uyari') + '<span>Bu kişinin ödenmemiş ' + e(paraYaz(uye.borc)) + ' gecikme cezası var. <a href="#uyeler?gecmis=' + uye.id + '">Ayrıntı</a></span></p>';
        } else {
            h += '<form class="suzgec" data-git="kitap_ver">' + (kitap ? '<input type="hidden" name="kitap" value="' + kitap.id + '">' : '')
                + '<label class="arama">' + ikon('ara') + '<input type="search" name="qu" value="' + e(qu) + '" placeholder="Ad, sınıf ya da üye numarası" ' + (kitap ? 'autofocus' : '') + '></label>'
                + '<button class="dugme" type="submit">Ara</button><a class="dugme hafif" href="#uyeler?yeni=1">' + ikon('ekle') + ' Yeni üye</a></form>';
            if (!uyeSonuc.length) h += '<p class="bos">' + (qu !== '' ? 'Bu aramaya uyan üye yok.' : 'Henüz üye yok. Önce <a href="#uyeler?yeni=1">üye ekleyin</a>.') + '</p>';
            else {
                h += '<ul class="secim-listesi">';
                uyeSonuc.forEach((s) => {
                    const el = elindeki(s.id);
                    h += '<li><a href="' + e(ad({ uye: s.id })) + '"><span><strong>' + e(s.ad_soyad) + '</strong><small class="soluk blok">No ' + s.uye_no + (s.sinif ? ' · ' + e(s.sinif) : '') + (el ? ' · elinde ' + el + ' kitap' : '') + '</small></span>'
                        + '<span class="dugme kucuk">Seç</span></a></li>';
                });
                h += '</ul>';
            }
        }
        h += '</section><section class="kart adim ' + (kitap && uye ? 'acik' : '') + '"><div class="adim-baslik"><span class="adim-no">3</span><h2>Ne zaman getirecek?</h2></div>';
        if (kitap && uye) {
            h += '<form class="form" data-islem="kitap-ver" novalidate><input type="hidden" name="kitap" value="' + kitap.id + '"><input type="hidden" name="uye" value="' + uye.id + '">'
                + '<div class="izgara-2"><label>Teslim günü<input type="date" name="teslim_gunu" required min="' + bugun() + '" value="' + e(varsayilanGun) + '">'
                + '<small class="soluk">' + sure + ' gün sonrası önerildi' + (uye.odunc_suresi ? ' (bu kişiye özel süre)' : '') + '.</small>' + hataYaz(hatalar, 'teslim_gunu') + '</label>'
                + '<div class="saat-alani"><label class="onay"><input type="checkbox" name="saat_var" value="1" ' + (v.saat_var ? 'checked' : '') + '> Belirli bir saate kadar</label>'
                + '<label>Saat<input type="time" name="teslim_saati" value="' + e(v.teslim_saati || '16:00') + '"><small class="soluk">İşaretlenmezse gün sonuna kadar geçerlidir.</small>' + hataYaz(hatalar, 'teslim_saati') + '</label></div></div>'
                + (uye.geciken > 0 || uye.elinde >= sinir || uye.borc > 0 ? '<label class="onay uyari-kutu"><input type="checkbox" name="yine_de" value="1"> Uyarıyı gördüm, yine de ver</label>' : '')
                + '<div class="form-alt"><a href="#kitap_ver" class="dugme">Baştan başla</a><button type="submit" class="dugme ana buyuk">' + ikon('ver') + ' Kitabı Ver</button></div></form>';
        } else h += '<p class="soluk">Önce kitabı ve kişiyi seçin.</p>';
        h += '</section></div>';
        return iskelet('kitap_ver', 'Kitap Ver', 'Üç adımda: kitabı bulun, kimin alacağını seçin, teslim gününü onaylayın.', h);
    }
    function kitapVer(fd) {
        const ben = kullanici();
        const sinir = +ayar('kitap_siniri', '3');
        const kitapId = +fd.get('kitap') || 0, uyeId = +fd.get('uye') || 0;
        const gun = String(fd.get('teslim_gunu') || '').trim(), saat = String(fd.get('teslim_saati') || '').trim();
        const saatVar = fd.has('saat_var') && saat !== '';
        const hatalar = {};
        const yilSonra = (() => { const d = new Date(); d.setFullYear(d.getFullYear() + 1); return ymd(d); })();
        if (!tarihGecerli(gun)) hatalar.teslim_gunu = 'Geçerli bir teslim günü seçin.';
        else if (gun < bugun()) hatalar.teslim_gunu = 'Teslim günü bugünden önce olamaz.';
        else if (gun > yilSonra) hatalar.teslim_gunu = 'Teslim günü en fazla bir yıl sonrası olabilir.';
        if (saatVar && !saatGecerli(saat)) hatalar.teslim_saati = 'Saat 00:00 ile 23:59 arasında olmalı.';
        const sonTeslim = gun + ' ' + (saatVar ? saat + ':00' : '00:00:00');
        if (!Object.keys(hatalar).length && saatVar && cozumle(sonTeslim) <= new Date()) hatalar.teslim_saati = 'Teslim saati şu andan sonra olmalı.';
        if (!Object.keys(hatalar).length) {
            const kitap = kitapBul(kitapId), uye = uyeBul(uyeId);
            const izin = fd.has('yine_de');
            const elinde = uye ? elindeki(uyeId) : 0, geciken = uye ? gecikenSayisi(uyeId) : 0, borc = uye ? odenmemisCeza(uyeId) : 0;
            if (!kitap || !uye) hatalar.genel = 'Kitap ya da üye bulunamadı.';
            else if (aktifOdunc(kitapId)) hatalar.genel = '"' + kitap.ad + '" şu anda başka birinde.';
            else if (elinde >= sinir && !izin) hatalar.genel = uye.ad_soyad + ' adlı kişide zaten ' + elinde + ' kitap var (sınır ' + sinir + '). Yine de vermek için kutuyu işaretleyin.';
            else if (geciken > 0 && !izin) hatalar.genel = uye.ad_soyad + ' adlı kişinin teslim günü geçmiş ' + geciken + ' kitabı var. Yine de vermek için kutuyu işaretleyin.';
            else if (borc > 0 && !izin) hatalar.genel = uye.ad_soyad + ' adlı kişinin ödenmemiş ' + paraYaz(borc) + ' gecikme cezası var. Yine de vermek için kutuyu işaretleyin.';
            else {
                V.odunc.push({ id: ++V.sira.odunc, kitap_id: kitapId, uye_id: uyeId, veren_id: ben.id, alan_id: null, verilis_tarihi: simdi(),
                    son_teslim: sonTeslim, saat_var: saatVar ? 1 : 0, uzatma_sayisi: 0, iade_tarihi: null, ceza: 0, ceza_odendi: 0 });
                const teslim = tarihYaz(sonTeslim, saatVar);
                gunluge('Ödünç', 'Verildi: ' + kitap.ad + ' (No ' + kitap.kitap_no + ') → ' + uye.ad_soyad + ' · teslim ' + teslim + (izin && (elinde >= sinir || geciken || borc > 0) ? ' · uyarıya rağmen' : ''));
                bildir('basari', '"' + kitap.ad + '" ' + uye.ad_soyad + ' adlı kişiye verildi. Teslim günü: ' + teslim + '.');
                kaydet();
                return git('#kitap_ver');
            }
        }
        formDurumu = { sayfa: 'kitap_ver', hatalar: hatalar, v: { teslim_gunu: gun, teslim_saati: saat, saat_var: fd.has('saat_var') } };
        git(adres('kitap_ver', { kitap: kitapId, uye: uyeId }));
    }

    // ===================== Geri Al (geri_al.php) =====================
    function geriAlSayfasi(p) {
        const uzatma = +ayar('uzatma_gunu', '7');
        const q = getStr(p, 'q');
        const sadeceGeciken = getStr(p, 'durum', 10) === 'geciken';
        const tum = V.odunc.filter((o) => {
            if (o.iade_tarihi) return false;
            if (sadeceGeciken && !gecikmis(o)) return false;
            return eslesir(q, kitapArama(kitapHer(o.kitap_id)) + ' ' + uyeArama(uyeHer(o.uye_id)));
        }).sort((a, b) => trSirala(a.son_teslim, b.son_teslim) || a.id - b.id);
        const [sayfa, son, atla] = sayfala(tum.length, p);
        const liste = tum.slice(atla, atla + SAYFA_BOYUTU);

        let h = '<form class="suzgec kart" data-git="geri_al"><label class="arama">' + ikon('ara') + '<input type="search" name="q" value="' + e(q) + '" placeholder="Kitap adı, kitap numarası ya da kişinin adı" autofocus></label>'
            + '<select name="durum" aria-label="Süzgeç"><option value="">Okuyucudaki tüm kitaplar</option><option value="geciken" ' + (sadeceGeciken ? 'selected' : '') + '>Yalnızca teslimi geçmiş</option></select>'
            + '<button class="dugme" type="submit">Ara</button>' + (q !== '' || sadeceGeciken ? '<a class="dugme hafif" href="#geri_al">Temizle</a>' : '') + '</form>';
        h += '<section class="kart"><div class="kart-baslik"><h2>Okuyucuda ' + tum.length + ' kitap</h2></div>';
        if (!liste.length) h += '<p class="bos">' + (q !== '' ? 'Aramaya uyan ödünç kitap yok.' : ikon('tamam') + ' Şu anda okuyucuda kitap yok.') + '</p>';
        else {
            h += '<div class="tablo-kap"><table class="tablo"><thead><tr><th>Kitap</th><th>Kimde</th><th>Verildi</th><th>Teslim günü</th><th>Durum</th><th>Ceza</th><th class="sag">İşlemler</th></tr></thead><tbody>';
            liste.forEach((o) => {
                const k = kitapHer(o.kitap_id), u = uyeHer(o.uye_id), [d, r] = teslimDurumu(o);
                h += '<tr><td><strong>' + e(k.ad) + '</strong><small class="soluk blok">No ' + e(k.kitap_no) + (k.yazar ? ' · ' + e(k.yazar) : '') + '</small></td>'
                    + '<td><a href="#uyeler?gecmis=' + u.id + '">' + e(u.ad_soyad) + '</a><small class="soluk blok">' + e(u.sinif) + '</small></td>'
                    + '<td>' + e(tarihYaz(o.verilis_tarihi)) + '</td>'
                    + '<td>' + e(teslimYazisi(o)) + (o.uzatma_sayisi ? '<small class="soluk blok">' + o.uzatma_sayisi + ' kez uzatıldı</small>' : '') + '</td>'
                    + '<td><span class="etiket ' + r + '">' + e(d) + '</span></td>'
                    + '<td>' + cezaHucresi(o) + '</td>'
                    + '<td class="sag islemler">'
                    + '<form class="satir-ici" data-islem="geri-al"><input type="hidden" name="id" value="' + o.id + '"><button class="dugme kucuk ana" type="submit">' + ikon('al') + ' Geri al</button></form>'
                    + '<form class="satir-ici" data-islem="uzat"><input type="hidden" name="id" value="' + o.id + '"><button class="dugme kucuk" type="submit" title="Teslim gününü ' + uzatma + ' gün ileri al">+' + uzatma + ' gün</button></form>'
                    + '<details class="acilir"><summary class="dugme kucuk" title="Teslim gününü değiştir">' + ikon('gunluk') + '</summary>'
                    + '<form class="acilir-icerik" data-islem="tarih"><input type="hidden" name="id" value="' + o.id + '"><label>Yeni teslim günü<input type="date" name="gun" required value="' + e(o.son_teslim.slice(0, 10)) + '"></label>'
                    + '<button class="dugme kucuk ana" type="submit">Kaydet</button></form></details></td></tr>';
            });
            h += '</tbody></table></div>' + sayfaBaglantilari(sayfa, son);
        }
        h += '</section>';
        return iskelet('geri_al', 'Kitap Geri Al', 'Getirilen kitabı bulun ve "Geri al"a basın. Teslim günü en yakın olanlar en üstte.'
            + (gunlukCeza() > 0 ? ' Geciken her gün için ' + paraYaz(gunlukCeza()) + ' ceza hesaplanır.' : ''), h);
    }
    function geriAlIslem(islem, fd) {
        const ben = kullanici();
        const uzatma = +ayar('uzatma_gunu', '7');
        const o = V.odunc.find((x) => x.id === +fd.get('id') && !x.iade_tarihi);
        if (!o) { bildir('hata', 'Bu kitap zaten geri alınmış ya da kayıt bulunamadı.'); return ciz(); }
        const k = kitapHer(o.kitap_id), u = uyeHer(o.uye_id);
        if (islem === 'geri-al') {
            const [durum] = teslimDurumu(o);
            // Ceza geri alma anında hesaplanıp kaydedilir; sonradan günlük ücret değişse de değişmez
            const gecikme = gecikmeGunu(o);
            const ceza = Math.round(gecikme * gunlukCeza() * 100) / 100;
            o.iade_tarihi = simdi();
            o.alan_id = ben.id;
            o.ceza = ceza;
            o.ceza_odendi = 0;
            gunluge('Geri alma', k.ad + ' (No ' + k.kitap_no + ') ← ' + u.ad_soyad + ' · ' + durum + (ceza > 0 ? ' · ceza ' + paraYaz(ceza) : ''));
            if (ceza > 0) {
                bildir('uyari', '"' + k.ad + '" geri alındı. ' + gecikme + ' gün gecikti, gecikme cezası: ' + paraYaz(ceza) + ' (' + gecikme + ' gün × ' + paraYaz(gunlukCeza())
                    + '). Ödendiğinde üyenin sayfasından "Ödendi" olarak işaretleyin.');
            } else bildir('basari', '"' + k.ad + '" geri alındı ve rafa döndü.');
        } else if (islem === 'uzat') {
            // Gecikmiş kitapta bugünden, değilse mevcut teslim gününden itibaren uzatılır
            const taban = o.son_teslim.slice(0, 10) > bugun() ? o.son_teslim.slice(0, 10) : bugun();
            const yeni = gunEkle(taban, uzatma) + (o.saat_var ? o.son_teslim.slice(10) : ' 00:00:00');
            o.son_teslim = yeni;
            o.uzatma_sayisi++;
            gunluge('Teslim günü', 'Uzatıldı: ' + k.ad + ' · ' + u.ad_soyad + ' · yeni teslim ' + tarihYaz(yeni));
            bildir('basari', '"' + k.ad + '" için süre ' + uzatma + ' gün uzatıldı. Yeni teslim günü: ' + tarihYaz(yeni, !!o.saat_var) + '.');
        } else if (islem === 'tarih') {
            const gun = String(fd.get('gun') || '').trim();
            const d = new Date(), alt = new Date(); d.setFullYear(d.getFullYear() + 1); alt.setFullYear(alt.getFullYear() - 5);
            if (!tarihGecerli(gun) || gun < ymd(alt) || gun > ymd(d)) bildir('hata', 'Geçerli bir teslim günü seçin (en fazla bir yıl sonrası).');
            else {
                o.son_teslim = gun + ' 00:00:00';
                o.saat_var = 0;
                gunluge('Teslim günü', 'Değiştirildi: ' + k.ad + ' · ' + u.ad_soyad + ' · ' + tarihYaz(gun));
                bildir('basari', '"' + k.ad + '" için teslim günü ' + tarihYaz(gun) + ' olarak değiştirildi.');
            }
        }
        kaydet();
        ciz();
    }

    // ===================== Kitaplar (kitaplar.php) =====================
    function kitaplarSayfasi(p) {
        const fd = formDurumu && formDurumu.sayfa === 'kitaplar' ? formDurumu : null;
        formDurumu = null;
        let mod = 'liste', v = {}, hatalar = {}, kitap = null;
        if (fd) { mod = 'form'; v = fd.v; hatalar = fd.hatalar; }
        else if (p.has('yeni')) { mod = 'form'; v = { nusha: 1 }; }
        else if (getInt(p, 'duzenle')) {
            const k = kitapBul(getInt(p, 'duzenle'));
            if (!k) { bildir('hata', 'Kitap bulunamadı.'); return yonlendirVeCiz('#kitaplar'); }
            v = Object.assign({}, k); mod = 'form';
        } else if (getInt(p, 'gecmis')) {
            kitap = kitapHer(getInt(p, 'gecmis'));
            if (!kitap) return yonlendirVeCiz('#kitaplar');
            mod = 'gecmis';
        }

        if (p.get('disa') === 'csv' && mod === 'liste') {
            const [liste] = kitapListesi(p);
            gunluge('Dışa aktarma', 'Kitap listesi indirildi'); kaydet();
            csvGonder('kitaplar_' + bugun(), ['Kitap No', 'Ad', 'Yazar', 'Yayınevi', 'Tür', 'ISBN', 'Sayfa', 'Raf', 'Kimde', 'Teslim günü'],
                liste.map(({ k, o }) => [k.kitap_no, k.ad, k.yazar, k.yayinevi, k.tur, k.isbn, k.sayfa_sayisi, k.raf, o ? uyeHer(o.uye_id).ad_soyad : '',
                    o ? o.son_teslim.slice(8, 10) + '.' + o.son_teslim.slice(5, 7) + '.' + o.son_teslim.slice(0, 4) : '']));
            p.delete('disa');
            history.replaceState(null, '', adres('kitaplar', Object.fromEntries(p)));
        }

        let h = '', baslik, aciklama, ust = '';
        if (mod === 'form') {
            baslik = v.id ? 'Kitabı düzenle' : 'Yeni kitap ekle';
            aciklama = 'Yıldızlı alanlar zorunludur. Kitap numarası boş bırakılırsa sıradaki numara verilir.';
            let turler = ''; KITAP_TURLERI.forEach((t) => { turler += '<option value="' + e(t) + '">'; });
            h = '<form class="kart form" data-islem="kitap-kaydet" novalidate><input type="hidden" name="id" value="' + (v.id || 0) + '"><div class="izgara-2">'
                + '<label class="tam">Kitabın adı <b class="zorunlu">*</b><input type="text" name="ad" maxlength="200" required autofocus value="' + eski(v, 'ad') + '">' + hataYaz(hatalar, 'ad') + '</label>'
                + '<label>Yazar<input type="text" name="yazar" maxlength="150" value="' + eski(v, 'yazar') + '">' + hataYaz(hatalar, 'yazar') + '</label>'
                + '<label>Yayınevi<input type="text" name="yayinevi" maxlength="150" value="' + eski(v, 'yayinevi') + '">' + hataYaz(hatalar, 'yayinevi') + '</label>'
                + '<label>Tür<input type="text" name="tur" maxlength="60" list="tur-listesi" value="' + eski(v, 'tur') + '"><datalist id="tur-listesi">' + turler + '</datalist>' + hataYaz(hatalar, 'tur') + '</label>'
                + '<label>Raf<input type="text" name="raf" maxlength="30" placeholder="ör. A-3" value="' + eski(v, 'raf') + '">' + hataYaz(hatalar, 'raf') + '</label>'
                + '<label>ISBN<input type="text" name="isbn" maxlength="20" inputmode="numeric" placeholder="978..." value="' + eski(v, 'isbn') + '">' + hataYaz(hatalar, 'isbn') + '</label>'
                + '<label>Sayfa sayısı<input type="number" name="sayfa_sayisi" min="1" max="20000" value="' + eski(v, 'sayfa_sayisi') + '">' + hataYaz(hatalar, 'sayfa_sayisi') + '</label>'
                + '<label>Kitap numarası<input type="text" name="kitap_no" maxlength="20" placeholder="Boş bırakılırsa: ' + siradakiKitapNo() + '" value="' + eski(v, 'kitap_no') + '">' + hataYaz(hatalar, 'kitap_no') + '</label>'
                + (!v.id ? '<label>Kaç nüsha?<input type="number" name="nusha" min="1" max="50" required value="' + (eski(v, 'nusha') || 1) + '"><small class="soluk">Aynı kitaptan birkaç tane varsa her birine ayrı numara verilir.</small>' + hataYaz(hatalar, 'nusha') + '</label>' : '')
                + '<label class="tam">Not<textarea name="notlar" maxlength="500" rows="2">' + eski(v, 'notlar') + '</textarea>' + hataYaz(hatalar, 'notlar') + '</label></div>'
                + '<div class="form-alt"><a href="#kitaplar" class="dugme">Vazgeç</a>' + (!v.id ? '<button type="submit" name="tekrar" value="1" class="dugme">Kaydet ve yenisini ekle</button>' : '')
                + '<button type="submit" class="dugme ana">' + ikon('tamam') + ' Kaydet</button></div></form>';
        } else if (mod === 'gecmis') {
            baslik = 'Kitabın geçmişi'; aciklama = 'Bu kitabı kimlerin, ne zaman aldığı.';
            const hareketler = V.odunc.filter((o) => o.kitap_id === kitap.id).sort((a, b) => (a.verilis_tarihi < b.verilis_tarihi ? 1 : -1));
            h = '<section class="kart"><div class="kart-baslik"><h2>' + e(kitap.ad) + ' <small class="soluk">No ' + e(kitap.kitap_no) + (kitap.yazar ? ' · ' + e(kitap.yazar) : '') + '</small></h2><a href="#kitaplar" class="dugme">Listeye dön</a></div>'
                + (kitap.silindi ? '<p class="bildirim bildirim-uyari">' + ikon('uyari') + '<span>Bu kitap silinmiş; geçmişi saklanıyor.</span></p>' : '');
            if (!hareketler.length) h += '<p class="bos">Bu kitap henüz hiç ödünç verilmedi.</p>';
            else {
                h += '<div class="tablo-kap"><table class="tablo"><thead><tr><th>Kim aldı</th><th>Veriliş</th><th>Teslim günü</th><th>Geri geldi</th><th>Durum</th><th>Ceza</th><th>İşlemi yapan</th></tr></thead><tbody>';
                hareketler.forEach((o) => {
                    const u = uyeHer(o.uye_id), [d, r] = teslimDurumu(o), alan = kisiAdi(o.alan_id);
                    h += '<tr><td>' + e(u.ad_soyad) + ' <small class="soluk">' + e(u.sinif) + '</small></td><td>' + e(tarihYaz(o.verilis_tarihi, true)) + '</td><td>' + e(teslimYazisi(o)) + '</td>'
                        + '<td>' + e(tarihYaz(o.iade_tarihi, true)) + '</td><td><span class="etiket ' + r + '">' + e(d) + '</span></td><td>' + cezaHucresi(o) + '</td><td class="kucuk">' + e(kisiAdi(o.veren_id) || '-') + (alan ? ' / ' + e(alan) : '') + '</td></tr>';
                });
                h += '</tbody></table></div>';
            }
            h += '</section>';
        } else {
            baslik = 'Kitaplar'; aciklama = 'Kitap arayın, yeni kitap ekleyin ya da bilgilerini düzeltin.';
            ust = '<div class="dugmeler"><a class="dugme" href="' + e(csvBaglanti()) + '">' + ikon('indir') + ' Excel (CSV)</a><a class="dugme ana" href="#kitaplar?yeni=1">' + ikon('ekle') + ' Yeni kitap</a></div>';
            const [tum, q, durum, turSec, sira] = kitapListesi(p);
            const [sayfa, son, atla] = sayfala(tum.length, p);
            const liste = tum.slice(atla, atla + SAYFA_BOYUTU);
            const turler = Array.from(new Set(V.kitaplar.filter((k) => !k.silindi && k.tur).map((k) => k.tur))).sort(trSirala);
            const sec = (a, b) => (a === b ? 'selected' : '');
            h = '<form class="suzgec kart" data-git="kitaplar"><label class="arama">' + ikon('ara') + '<input type="search" name="q" value="' + e(q) + '" placeholder="Kitap adı, yazar, numara ya da ISBN" autofocus></label>'
                + '<select name="durum" aria-label="Durum"><option value="">Tüm durumlar</option><option value="rafta" ' + sec(durum, 'rafta') + '>Rafta</option><option value="okuyucuda" ' + sec(durum, 'okuyucuda') + '>Okuyucuda</option><option value="geciken" ' + sec(durum, 'geciken') + '>Teslimi geçmiş</option></select>'
                + '<select name="tur" aria-label="Tür"><option value="">Tüm türler</option>' + turler.map((t) => '<option value="' + e(t) + '" ' + sec(turSec, t) + '>' + e(t) + '</option>').join('') + '</select>'
                + '<select name="sira" aria-label="Sıralama"><option value="ad" ' + sec(sira, 'ad') + '>Ada göre</option><option value="yazar" ' + sec(sira, 'yazar') + '>Yazara göre</option><option value="no" ' + sec(sira, 'no') + '>Numaraya göre</option><option value="yeni" ' + sec(sira, 'yeni') + '>Son eklenen</option></select>'
                + '<button class="dugme" type="submit">Ara</button>' + (q !== '' || durum !== '' || turSec !== '' ? '<a class="dugme hafif" href="#kitaplar">Temizle</a>' : '') + '</form>';
            h += '<section class="kart"><div class="kart-baslik"><h2>' + tum.length + ' kitap</h2></div>';
            if (!liste.length) h += '<p class="bos">' + (q !== '' || durum !== '' || turSec !== '' ? 'Aramaya uyan kitap bulunamadı.' : 'Henüz kitap yok. "Yeni kitap" ile ekleyebilirsiniz.') + '</p>';
            else {
                h += '<div class="tablo-kap"><table class="tablo"><thead><tr><th>No</th><th>Kitap</th><th>Tür</th><th>Raf</th><th>Durum</th><th class="sag">İşlemler</th></tr></thead><tbody>';
                liste.forEach(({ k, o }) => {
                    let durumH;
                    if (o) {
                        const [d, r] = teslimDurumu(o), u = uyeHer(o.uye_id);
                        durumH = '<span class="etiket ' + (r === 'kirmizi' ? 'kirmizi' : 'mavi') + '">' + (r === 'kirmizi' ? e(d) : 'Okuyucuda') + '</span><small class="soluk blok"><a href="#uyeler?gecmis=' + u.id + '">' + e(u.ad_soyad) + '</a> · ' + e(teslimYazisi(o)) + '</small>';
                    } else durumH = '<span class="etiket yesil">Rafta</span>';
                    h += '<tr><td class="kalin">' + e(k.kitap_no) + '</td><td><strong>' + e(k.ad) + '</strong><small class="soluk blok">' + e([k.yazar, k.yayinevi].filter(Boolean).join(' · ')) + '</small></td>'
                        + '<td>' + e(k.tur || '-') + '</td><td>' + e(k.raf || '-') + '</td><td>' + durumH + '</td><td class="sag islemler">'
                        + (!o ? '<a class="dugme kucuk ana" href="#kitap_ver?kitap=' + k.id + '" title="Bu kitabı ver">' + ikon('ver') + ' Ver</a>' : '')
                        + '<a class="dugme kucuk" href="#kitaplar?gecmis=' + k.id + '" title="Geçmiş">' + ikon('gecmis') + '</a>'
                        + '<a class="dugme kucuk" href="#kitaplar?duzenle=' + k.id + '" title="Düzenle">' + ikon('duzenle') + '</a>'
                        + (adminMi() ? '<form class="satir-ici" data-islem="kitap-sil" data-onay="&quot;' + e(k.ad) + '&quot; (No ' + e(k.kitap_no) + ') silinsin mi?"><input type="hidden" name="id" value="' + k.id + '"><button class="dugme kucuk tehlike" type="submit" title="Sil">' + ikon('sil') + '</button></form>' : '')
                        + '</td></tr>';
                });
                h += '</tbody></table></div>' + sayfaBaglantilari(sayfa, son);
            }
            h += '</section>';
        }
        return iskelet('kitaplar', baslik, aciklama, h, ust);
    }
    function kitapListesi(p) {
        const q = getStr(p, 'q'), durum = getStr(p, 'durum', 20), turSec = getStr(p, 'tur', 60);
        const sira = ['ad', 'yazar', 'no', 'yeni'].indexOf(getStr(p, 'sira', 10)) >= 0 ? getStr(p, 'sira', 10) : 'ad';
        let liste = V.kitaplar.filter((k) => !k.silindi && eslesir(q, kitapArama(k)) && (turSec === '' || k.tur === turSec))
            .map((k) => ({ k: k, o: aktifOdunc(k.id) }))
            .filter(({ o }) => (durum === 'rafta' ? !o : durum === 'okuyucuda' ? !!o : durum === 'geciken' ? o && gecikmis(o) : true));
        const no = (k) => (/^\d+/.test(k.kitap_no) ? parseInt(k.kitap_no, 10) : 0);
        const siralar = {
            ad: (a, b) => trSirala(a.k.ad, b.k.ad), yazar: (a, b) => trSirala(a.k.yazar, b.k.yazar),
            no: (a, b) => no(a.k) - no(b.k) || trSirala(a.k.kitap_no, b.k.kitap_no), yeni: (a, b) => b.k.id - a.k.id,
        };
        liste.sort(siralar[sira]);
        return [liste, q, durum, turSec, sira];
    }
    function kitapKaydet(fd, tekrar) {
        const ben = kullanici();
        const id = +fd.get('id') || 0;
        const eskiK = id ? kitapBul(id) : null;
        if (id && !eskiK) { bildir('hata', 'Kitap bulunamadı.'); return git('#kitaplar'); }
        const h = {}, v = {};
        v.ad = metinAl(fd, 'ad', 'Kitabın adı', 200, true, h);
        v.yazar = metinAl(fd, 'yazar', 'Yazar', 150, false, h);
        v.yayinevi = metinAl(fd, 'yayinevi', 'Yayınevi', 150, false, h);
        v.tur = metinAl(fd, 'tur', 'Tür', 60, false, h);
        v.raf = metinAl(fd, 'raf', 'Raf', 30, false, h);
        v.notlar = metinAl(fd, 'notlar', 'Not', 500, false, h);
        v.kitap_no = metinAl(fd, 'kitap_no', 'Kitap numarası', 20, false, h, /^[A-Za-z0-9\-]+$/, 'Kitap numarası yalnızca harf, rakam ve tire içerebilir.');
        const isbnHam = metinAl(fd, 'isbn', 'ISBN', 20, false, h, /^[0-9Xx\- ]+$/, 'ISBN yalnızca rakam ve tire içerebilir.');
        v.isbn = isbnHam.replace(/[ \-]/g, '').toUpperCase();
        if (v.isbn !== '' && !h.isbn && !/^(\d{9}[\dX]|\d{13})$/.test(v.isbn)) h.isbn = 'ISBN 10 ya da 13 haneli olmalı.';
        v.sayfa_sayisi = sayiAl(fd, 'sayfa_sayisi', 'Sayfa sayısı', 1, 20000, false, h);
        const nusha = id ? 1 : (sayiAl(fd, 'nusha', 'Nüsha sayısı', 1, 50, true, h) || 1);
        if (!id && nusha > 1 && v.kitap_no !== '') h.kitap_no = 'Birden çok nüsha eklerken numaralar otomatik verilir; bu alanı boş bırakın.';
        if (!Object.keys(h).length && v.kitap_no !== '') {
            const c = V.kitaplar.find((k) => k.kitap_no === v.kitap_no && k.id !== id);
            if (c) h.kitap_no = 'Bu numara zaten "' + c.ad + '" kitabında kullanılıyor.';
        }
        if (Object.keys(h).length) {
            formDurumu = { sayfa: 'kitaplar', hatalar: h, v: Object.assign({}, v, { id: id, nusha: nusha, isbn: isbnHam, sayfa_sayisi: fd.get('sayfa_sayisi') }) };
            return ciz();
        }
        let mesaj;
        if (id) {
            const no = v.kitap_no !== '' ? v.kitap_no : eskiK.kitap_no;
            Object.assign(eskiK, v, { kitap_no: no });
            mesaj = '"' + v.ad + '" güncellendi.';
            gunluge('Kitap', 'Düzenlendi: ' + v.ad + ' (No ' + no + ')');
        } else {
            const numaralar = [], siradaki = siradakiKitapNo();
            for (let i = 0; i < nusha; i++) {
                const no = v.kitap_no !== '' && nusha === 1 ? v.kitap_no : String(siradaki + i);
                V.kitaplar.push(Object.assign({}, v, { id: ++V.sira.kitap, kitap_no: no, ekleyen_id: ben.id, eklenme_tarihi: simdi(), silindi: 0 }));
                numaralar.push(no);
            }
            mesaj = nusha > 1 ? '"' + v.ad + '" kitabından ' + nusha + ' nüsha eklendi (No ' + numaralar[0] + '–' + numaralar[numaralar.length - 1] + ').' : '"' + v.ad + '" eklendi (No ' + numaralar[0] + ').';
            gunluge('Kitap', 'Eklendi: ' + v.ad + ' · ' + numaralar.length + ' nüsha · No ' + numaralar.join(', '));
        }
        kaydet();
        bildir('basari', mesaj);
        git(tekrar ? '#kitaplar?yeni=1' : '#kitaplar');
    }
    function kitapSil(fd) {
        if (!adminMi()) { bildir('hata', 'Bu işlem için yönetici yetkisi gerekir.'); return git('#index'); }
        const k = kitapBul(+fd.get('id'));
        if (!k) bildir('hata', 'Kitap bulunamadı.');
        else if (aktifOdunc(k.id)) bildir('hata', '"' + k.ad + '" şu anda bir okuyucuda. Önce geri alınmalı.');
        else {
            if (V.odunc.some((o) => o.kitap_id === k.id)) k.silindi = 1; // geçmişi bozulmasın diye gizlenir
            else V.kitaplar = V.kitaplar.filter((x) => x.id !== k.id);
            gunluge('Kitap', 'Silindi: ' + k.ad + ' (No ' + k.kitap_no + ')');
            bildir('basari', '"' + k.ad + '" silindi.');
            kaydet();
        }
        git('#kitaplar');
    }

    // ===================== Üyeler (uyeler.php) =====================
    function uyelerSayfasi(p) {
        const genelSure = +ayar('odunc_suresi', '15');
        const fd = formDurumu && formDurumu.sayfa === 'uyeler' ? formDurumu : null;
        formDurumu = null;
        let mod = 'liste', v = {}, hatalar = {}, uye = null;
        if (fd) { mod = 'form'; v = fd.v; hatalar = fd.hatalar; }
        else if (p.has('yeni')) mod = 'form';
        else if (getInt(p, 'duzenle')) {
            const u = uyeBul(getInt(p, 'duzenle'));
            if (!u) return yonlendirVeCiz('#uyeler');
            v = Object.assign({}, u); mod = 'form';
        } else if (getInt(p, 'gecmis')) {
            uye = uyeHer(getInt(p, 'gecmis'));
            if (!uye) return yonlendirVeCiz('#uyeler');
            mod = 'gecmis';
        }
        const uyeListesi = () => {
            const q = getStr(p, 'q'), kitapli = getStr(p, 'durum', 10) === 'kitapli';
            const l = V.uyeler.filter((u) => !u.silindi && eslesir(q, uyeArama(u)))
                .map((u) => Object.assign({}, u, { elinde: elindeki(u.id), geciken: gecikenSayisi(u.id), toplam_okuma: V.odunc.filter((o) => o.uye_id === u.id).length, borc: odenmemisCeza(u.id) }))
                .filter((u) => !kitapli || u.elinde > 0).sort((a, b) => trSirala(a.ad_soyad, b.ad_soyad));
            return [l, q, kitapli];
        };
        if (p.get('disa') === 'csv' && mod === 'liste') {
            const [l] = uyeListesi();
            gunluge('Dışa aktarma', 'Üye listesi indirildi'); kaydet();
            csvGonder('uyeler_' + bugun(), ['Üye No', 'Ad Soyad', 'Sınıf/Görev', 'Telefon', 'Elindeki kitap', 'Teslimi geçmiş', 'Toplam okuma', 'Ödenmemiş ceza (TL)'],
                l.map((u) => [u.uye_no, u.ad_soyad, u.sinif, u.telefon, u.elinde, u.geciken, u.toplam_okuma, u.borc.toFixed(2).replace('.', ',')]));
            p.delete('disa');
            history.replaceState(null, '', adres('uyeler', Object.fromEntries(p)));
        }
        let h = '', baslik, aciklama, ust = '';
        if (mod === 'form') {
            baslik = v.id ? 'Üyeyi düzenle' : 'Yeni üye';
            aciklama = 'Kitap alacak kişinin bilgileri. Yalnızca ad soyad zorunludur.';
            h = '<form class="kart form" data-islem="uye-kaydet" novalidate><input type="hidden" name="id" value="' + (v.id || 0) + '"><div class="izgara-2">'
                + '<label class="tam">Ad soyad <b class="zorunlu">*</b><input type="text" name="ad_soyad" maxlength="100" required autofocus value="' + eski(v, 'ad_soyad') + '">' + hataYaz(hatalar, 'ad_soyad') + '</label>'
                + '<label>Sınıf / görev<input type="text" name="sinif" maxlength="30" placeholder="ör. 9-A, Öğretmen" value="' + eski(v, 'sinif') + '">' + hataYaz(hatalar, 'sinif') + '</label>'
                + '<label>Telefon<input type="tel" name="telefon" maxlength="20" placeholder="0532 123 45 67" value="' + eski(v, 'telefon') + '">' + hataYaz(hatalar, 'telefon') + '</label>'
                + '<label>Üye numarası<input type="number" name="uye_no" min="1" placeholder="Boş bırakılırsa: ' + siradakiUyeNo() + '" value="' + eski(v, 'uye_no') + '">' + hataYaz(hatalar, 'uye_no') + '</label>'
                + '<label>Ödünç süresi (gün)<input type="number" name="odunc_suresi" min="0" max="365" value="' + (+(v.odunc_suresi || 0)) + '"><small class="soluk">0 = genel ayar (' + genelSure + ' gün). Bu kişiye farklı süre vermek için değiştirin.</small>' + hataYaz(hatalar, 'odunc_suresi') + '</label>'
                + '<label class="tam">Not<textarea name="notlar" maxlength="500" rows="2">' + eski(v, 'notlar') + '</textarea>' + hataYaz(hatalar, 'notlar') + '</label></div>'
                + '<div class="form-alt"><a href="#uyeler" class="dugme">Vazgeç</a>' + (!v.id ? '<button type="submit" name="tekrar" value="1" class="dugme">Kaydet ve yenisini ekle</button>' : '')
                + '<button type="submit" class="dugme ana">' + ikon('tamam') + ' Kaydet</button></div></form>';
        } else if (mod === 'gecmis') {
            baslik = 'Üyenin okuma geçmişi'; aciklama = 'Elindeki kitaplar en üstte, sonra daha önce aldıkları ve gecikme cezaları.';
            const hareketler = V.odunc.filter((o) => o.uye_id === uye.id)
                .sort((a, b) => (!a.iade_tarihi) - (!b.iade_tarihi) ? (!b.iade_tarihi) - (!a.iade_tarihi) : (a.verilis_tarihi < b.verilis_tarihi ? 1 : -1));
            h = '<section class="kart"><div class="kart-baslik"><h2>' + e(uye.ad_soyad) + ' <small class="soluk">Üye no ' + uye.uye_no + (uye.sinif ? ' · ' + e(uye.sinif) : '') + (uye.telefon ? ' · ' + e(uye.telefon) : '') + '</small></h2>'
                + '<div class="dugmeler">' + (!uye.silindi ? '<a href="#kitap_ver?uye=' + uye.id + '" class="dugme ana">' + ikon('ver') + ' Kitap ver</a>' : '') + '<a href="#uyeler" class="dugme">Listeye dön</a></div></div>';
            const borc = odenmemisCeza(uye.id);
            if (borc > 0) h += '<p class="bildirim bildirim-hata">' + ikon('uyari') + '<span>Ödenmemiş gecikme cezası: <strong>' + e(paraYaz(borc)) + '</strong>. Ödendiğinde ilgili satırdaki "Ödendi" düğmesine basın.</span></p>';
            if (!hareketler.length) h += '<p class="bos">Bu kişi henüz kitap almadı.</p>';
            else {
                h += '<div class="tablo-kap"><table class="tablo"><thead><tr><th>Kitap</th><th>Veriliş</th><th>Teslim günü</th><th>Geri geldi</th><th>Durum</th><th>Gecikme cezası</th></tr></thead><tbody>';
                hareketler.forEach((o) => {
                    const k = kitapHer(o.kitap_id), [d, r] = teslimDurumu(o);
                    h += '<tr><td><strong>' + e(k.ad) + '</strong><small class="soluk blok">No ' + e(k.kitap_no) + (k.yazar ? ' · ' + e(k.yazar) : '') + '</small></td>'
                        + '<td>' + e(tarihYaz(o.verilis_tarihi)) + '</td><td>' + e(teslimYazisi(o)) + '</td><td>' + e(tarihYaz(o.iade_tarihi)) + '</td><td><span class="etiket ' + r + '">' + e(d) + '</span></td>'
                        + '<td class="islemler">' + cezaHucresi(o)
                        + (o.iade_tarihi && o.ceza > 0 && !o.ceza_odendi ? '<form class="satir-ici" data-islem="ceza-ode" data-onay="' + e(paraYaz(o.ceza)) + ' ceza ödendi olarak işaretlensin mi?"><input type="hidden" name="id" value="' + o.id + '"><button class="dugme kucuk" type="submit">' + ikon('tamam') + ' Ödendi</button></form>' : '')
                        + '</td></tr>';
                });
                h += '</tbody></table></div><p class="soluk kucuk">Toplam ' + hareketler.length + ' kitap okudu.</p>';
            }
            h += '</section>';
        } else {
            baslik = 'Üyeler'; aciklama = 'Kitap alan kişileri arayın, ekleyin ya da düzenleyin.';
            ust = '<div class="dugmeler"><a class="dugme" href="' + e(csvBaglanti()) + '">' + ikon('indir') + ' Excel (CSV)</a><a class="dugme ana" href="#uyeler?yeni=1">' + ikon('ekle') + ' Yeni üye</a></div>';
            const [tum, q, kitapli] = uyeListesi();
            const [sayfa, son, atla] = sayfala(tum.length, p);
            const liste = tum.slice(atla, atla + SAYFA_BOYUTU);
            h = '<form class="suzgec kart" data-git="uyeler"><label class="arama">' + ikon('ara') + '<input type="search" name="q" value="' + e(q) + '" placeholder="Ad, sınıf, üye numarası ya da telefon" autofocus></label>'
                + '<select name="durum" aria-label="Süzgeç"><option value="">Tüm üyeler</option><option value="kitapli" ' + (kitapli ? 'selected' : '') + '>Elinde kitap olanlar</option></select>'
                + '<button class="dugme" type="submit">Ara</button>' + (q !== '' || kitapli ? '<a class="dugme hafif" href="#uyeler">Temizle</a>' : '') + '</form>'
                + '<section class="kart"><div class="kart-baslik"><h2>' + tum.length + ' üye</h2></div>';
            if (!liste.length) h += '<p class="bos">' + (q !== '' || kitapli ? 'Aramaya uyan üye bulunamadı.' : 'Henüz üye yok. "Yeni üye" ile ekleyebilirsiniz.') + '</p>';
            else {
                h += '<div class="tablo-kap"><table class="tablo"><thead><tr><th>No</th><th>Ad soyad</th><th>Sınıf / görev</th><th>Telefon</th><th>Elinde</th><th>Okuduğu</th><th class="sag">İşlemler</th></tr></thead><tbody>';
                liste.forEach((u) => {
                    let elinde = u.geciken > 0 ? '<span class="etiket kirmizi">' + u.elinde + ' kitap · ' + u.geciken + ' gecikmiş</span>' : u.elinde > 0 ? '<span class="etiket mavi">' + u.elinde + ' kitap</span>' : u.borc > 0 ? '' : '<span class="soluk">-</span>';
                    if (u.borc > 0) elinde += '<small class="blok"><a class="etiket kirmizi" href="#uyeler?gecmis=' + u.id + '" title="Ödenmemiş gecikme cezası">' + e(paraYaz(u.borc)) + ' ceza</a></small>';
                    h += '<tr><td class="kalin">' + u.uye_no + '</td><td><strong>' + e(u.ad_soyad) + '</strong>' + (u.odunc_suresi ? '<small class="soluk blok">Ödünç süresi: ' + u.odunc_suresi + ' gün</small>' : '') + '</td>'
                        + '<td>' + e(u.sinif || '-') + '</td><td>' + e(u.telefon || '-') + '</td><td>' + elinde + '</td><td>' + u.toplam_okuma + '</td><td class="sag islemler">'
                        + '<a class="dugme kucuk ana" href="#kitap_ver?uye=' + u.id + '" title="Bu kişiye kitap ver">' + ikon('ver') + ' Ver</a>'
                        + '<a class="dugme kucuk" href="#uyeler?gecmis=' + u.id + '" title="Okuma geçmişi">' + ikon('gecmis') + '</a>'
                        + '<a class="dugme kucuk" href="#uyeler?duzenle=' + u.id + '" title="Düzenle">' + ikon('duzenle') + '</a>'
                        + (adminMi() ? '<form class="satir-ici" data-islem="uye-sil" data-onay="' + e(u.ad_soyad) + ' silinsin mi?"><input type="hidden" name="id" value="' + u.id + '"><button class="dugme kucuk tehlike" type="submit" title="Sil">' + ikon('sil') + '</button></form>' : '')
                        + '</td></tr>';
                });
                h += '</tbody></table></div>' + sayfaBaglantilari(sayfa, son);
            }
            h += '</section>';
        }
        return iskelet('uyeler', baslik, aciklama, h, ust);
    }
    function uyeKaydet(fd, tekrar) {
        const id = +fd.get('id') || 0;
        const eskiU = id ? uyeBul(id) : null;
        if (id && !eskiU) { bildir('hata', 'Üye bulunamadı.'); return git('#uyeler'); }
        const h = {}, v = {};
        v.ad_soyad = metinAl(fd, 'ad_soyad', 'Ad soyad', 100, true, h, /^[\p{L} .'\-]{2,}$/u, 'Ad soyad yalnızca harflerden oluşmalı.');
        const telHam = metinAl(fd, 'telefon', 'Telefon', 20, false, h, /^[0-9 +()\-]+$/, 'Telefon yalnızca rakam içerebilir.');
        const tel = telHam.replace(/\D/g, '');
        if (tel !== '' && !h.telefon && (tel.length < 10 || tel.length > 13)) h.telefon = 'Telefon 10-13 rakam olmalı (ör. 0532 123 45 67).';
        v.telefon = telHam;
        v.sinif = metinAl(fd, 'sinif', 'Sınıf / görev', 30, false, h);
        v.notlar = metinAl(fd, 'notlar', 'Not', 500, false, h);
        const uyeNo = sayiAl(fd, 'uye_no', 'Üye numarası', 1, 999999999, false, h);
        v.odunc_suresi = sayiAl(fd, 'odunc_suresi', 'Ödünç süresi', 0, 365, false, h) || 0;
        const no = uyeNo !== null ? uyeNo : eskiU ? eskiU.uye_no : siradakiUyeNo();
        if (!Object.keys(h).length) {
            const c = V.uyeler.find((u) => u.uye_no === no && u.id !== id);
            if (c) h.uye_no = 'Bu numara zaten ' + c.ad_soyad + ' için kullanılıyor.';
        }
        if (Object.keys(h).length) {
            formDurumu = { sayfa: 'uyeler', hatalar: h, v: Object.assign({}, v, { id: id, uye_no: fd.get('uye_no'), odunc_suresi: fd.get('odunc_suresi') }) };
            return ciz();
        }
        if (id) {
            Object.assign(eskiU, v, { uye_no: no });
            gunluge('Üye', 'Düzenlendi: ' + v.ad_soyad + ' (Üye no ' + no + ')');
            bildir('basari', v.ad_soyad + ' güncellendi.');
        } else {
            V.uyeler.push(Object.assign({}, v, { id: ++V.sira.uye, uye_no: no, kayit_tarihi: simdi(), silindi: 0 }));
            gunluge('Üye', 'Eklendi: ' + v.ad_soyad + ' (Üye no ' + no + ')');
            bildir('basari', v.ad_soyad + ' kaydedildi (Üye no ' + no + ').');
        }
        kaydet();
        git(tekrar ? '#uyeler?yeni=1' : '#uyeler');
    }
    function uyeSil(fd) {
        if (!adminMi()) { bildir('hata', 'Bu işlem için yönetici yetkisi gerekir.'); return git('#index'); }
        const u = uyeBul(+fd.get('id'));
        if (!u) bildir('hata', 'Üye bulunamadı.');
        else if (elindeki(u.id) > 0) bildir('hata', u.ad_soyad + ' adlı üyede ' + elindeki(u.id) + ' kitap var. Önce kitaplar geri alınmalı.');
        else {
            if (V.odunc.some((o) => o.uye_id === u.id)) u.silindi = 1;
            else V.uyeler = V.uyeler.filter((x) => x.id !== u.id);
            gunluge('Üye', 'Silindi: ' + u.ad_soyad + ' (Üye no ' + u.uye_no + ')');
            bildir('basari', u.ad_soyad + ' silindi.');
            kaydet();
        }
        git('#uyeler');
    }

    function cezaOde(fd) {
        const o = V.odunc.find((x) => x.id === +fd.get('id'));
        if (!o) { bildir('hata', 'Kayıt bulunamadı.'); return git('#uyeler'); }
        if (o.iade_tarihi && o.ceza > 0 && !o.ceza_odendi) {
            o.ceza_odendi = 1;
            gunluge('Ceza', 'Ödendi: ' + uyeHer(o.uye_id).ad_soyad + ' · ' + kitapHer(o.kitap_id).ad + ' · ' + paraYaz(o.ceza));
            bildir('basari', paraYaz(o.ceza) + ' gecikme cezası ödendi olarak işaretlendi.');
            kaydet();
        }
        git('#uyeler?gecmis=' + o.uye_id);
    }

    // ===================== Raporlar (raporlar.php) =====================
    function raporlarSayfasi(p) {
        const sekmeler = { gecikenler: 'Teslimi geçenler', oduncte: 'Okuyucudakiler', gecmis: 'Ödünç geçmişi', okunan: 'En çok okunan kitaplar', okuyan: 'En çok okuyanlar', cezalar: 'Gecikme cezaları', stok: 'Stok durumu' };
        const sekme = sekmeler[getStr(p, 'sekme', 20)] ? getStr(p, 'sekme', 20) : 'gecikenler';
        let bas = getStr(p, 'bas', 10), bit = getStr(p, 'bit', 10);
        if (!tarihGecerli(bas)) bas = gunEkle(bugun(), -30);
        if (!tarihGecerli(bit)) bit = bugun();
        if (bas > bit) [bas, bit] = [bit, bas];
        const aralikta = (o) => o.verilis_tarihi >= bas + ' 00:00:00' && o.verilis_tarihi <= bit + ' 23:59:59';
        const odunSekmesi = ['gecikenler', 'oduncte', 'gecmis'].indexOf(sekme) >= 0;
        const tarihli = ['gecmis', 'okunan', 'okuyan'].indexOf(sekme) >= 0;
        let satirlar, sutunlar;
        const tarihSira = (a, b) => trSirala(a.son_teslim, b.son_teslim) || a.id - b.id;
        if (sekme === 'gecikenler') satirlar = V.odunc.filter(gecikmis).sort(tarihSira);
        else if (sekme === 'oduncte') satirlar = V.odunc.filter((o) => !o.iade_tarihi).sort(tarihSira);
        else if (sekme === 'gecmis') satirlar = V.odunc.filter(aralikta).sort((a, b) => (a.verilis_tarihi < b.verilis_tarihi ? 1 : -1)).slice(0, 2000);
        else if (sekme === 'okunan') {
            const gruplar = {};
            V.odunc.filter(aralikta).forEach((o) => {
                const k = kitapHer(o.kitap_id), a = k.ad + '\u0000' + k.yazar;
                gruplar[a] = gruplar[a] || { ad: k.ad, yazar: k.yazar, sayi: 0, kisiler: new Set() };
                gruplar[a].sayi++; gruplar[a].kisiler.add(o.uye_id);
            });
            satirlar = Object.values(gruplar).map((g) => ({ ad: g.ad, yazar: g.yazar, sayi: g.sayi, kisi: g.kisiler.size }))
                .sort((a, b) => b.sayi - a.sayi || trSirala(a.ad, b.ad)).slice(0, 50);
        } else if (sekme === 'cezalar') {
            // Geri gelmiş ve cezası kesilmiş + hâlâ okuyucuda olup cezası biriken kayıtlar
            satirlar = V.odunc.filter((o) => cezaTutari(o) > 0)
                .sort((a, b) => ((a.iade_tarihi && a.ceza_odendi ? 1 : 0) - (b.iade_tarihi && b.ceza_odendi ? 1 : 0)) || trSirala(a.son_teslim, b.son_teslim));
        } else if (sekme === 'stok') {
            // Aynı ad ve yazardaki nüshalar tek satırda
            const gruplar = {};
            V.kitaplar.filter((k) => !k.silindi).forEach((k) => {
                const a = k.ad + '\u0000' + k.yazar;
                gruplar[a] = gruplar[a] || { ad: k.ad, yazar: k.yazar, tur: '', nusha: 0, rafta: 0, numaralar: [] };
                const g = gruplar[a];
                g.nusha++;
                if (!aktifOdunc(k.id)) g.rafta++;
                if (k.tur && k.tur > g.tur) g.tur = k.tur;
                g.numaralar.push(k.kitap_no);
            });
            const no = (s) => (/^\d+/.test(s) ? parseInt(s, 10) : 0);
            satirlar = Object.values(gruplar).map((g) => Object.assign(g, { numaralar: g.numaralar.sort((x, y) => no(x) - no(y) || trSirala(x, y)).join(', ') }))
                .sort((a, b) => trSirala(a.ad, b.ad) || trSirala(a.yazar, b.yazar));
        } else {
            const gruplar = {};
            V.odunc.filter(aralikta).forEach((o) => {
                const u = uyeHer(o.uye_id);
                gruplar[u.id] = gruplar[u.id] || { ad_soyad: u.ad_soyad, sinif: u.sinif, uye_no: u.uye_no, sayi: 0 };
                gruplar[u.id].sayi++;
            });
            satirlar = Object.values(gruplar).sort((a, b) => b.sayi - a.sayi || trSirala(a.ad_soyad, b.ad_soyad)).slice(0, 50);
        }
        if (odunSekmesi) sutunlar = ['Kitap No', 'Kitap', 'Kimde', 'Sınıf', 'Telefon', 'Verildi', 'Teslim günü', 'Durum'];
        else if (sekme === 'cezalar') sutunlar = ['Kitap No', 'Kitap', 'Kimde', 'Sınıf', 'Telefon', 'Teslim günü', 'Geri geldi', 'Gecikme (gün)', 'Ceza (TL)', 'Durum'];
        else if (sekme === 'stok') sutunlar = ['Kitap', 'Yazar', 'Tür', 'Nüsha', 'Rafta', 'Okuyucuda', 'Kitap numaraları'];
        else if (sekme === 'okunan') sutunlar = ['Sıra', 'Kitap', 'Yazar', 'Kaç kez okundu', 'Kaç kişi okudu'];
        else sutunlar = ['Sıra', 'Ad soyad', 'Sınıf', 'Üye no', 'Okuduğu kitap'];

        if (p.get('disa') === 'csv') {
            gunluge('Dışa aktarma', 'Rapor indirildi: ' + sekmeler[sekme]); kaydet();
            const tarihTR = (t) => t.slice(8, 10) + '.' + t.slice(5, 7) + '.' + t.slice(0, 4);
            csvGonder('rapor_' + sekme + '_' + bugun(), sutunlar, satirlar.map((r, i) => {
                if (odunSekmesi) { const k = kitapHer(r.kitap_id), u = uyeHer(r.uye_id); return [k.kitap_no, k.ad, u.ad_soyad, u.sinif, u.telefon, tarihTR(r.verilis_tarihi), teslimYazisi(r), teslimDurumu(r)[0]]; }
                if (sekme === 'cezalar') {
                    const k = kitapHer(r.kitap_id), u = uyeHer(r.uye_id);
                    return [k.kitap_no, k.ad, u.ad_soyad, u.sinif, u.telefon, teslimYazisi(r), r.iade_tarihi ? tarihTR(r.iade_tarihi) : '', gecikmeGunu(r),
                        cezaTutari(r).toFixed(2).replace('.', ','), !r.iade_tarihi ? 'Biriken (kitap okuyucuda)' : r.ceza_odendi ? 'Ödendi' : 'Ödenmedi'];
                }
                if (sekme === 'stok') return [r.ad, r.yazar, r.tur, r.nusha, r.rafta, r.nusha - r.rafta, r.numaralar];
                if (sekme === 'okunan') return [i + 1, r.ad, r.yazar, r.sayi, r.kisi];
                return [i + 1, r.ad_soyad, r.sinif, r.uye_no, r.sayi];
            }));
            p.delete('disa');
            history.replaceState(null, '', adres('raporlar', Object.fromEntries(p)));
        }

        let h = '<nav class="sekmeler">';
        Object.keys(sekmeler).forEach((k) => { h += '<a href="' + e(adres('raporlar', { sekme: k, bas: bas, bit: bit })) + '" class="' + (sekme === k ? 'secili' : '') + '">' + e(sekmeler[k]) + '</a>'; });
        h += '</nav>';
        if (tarihli) {
            h += '<form class="suzgec kart" data-git="raporlar"><input type="hidden" name="sekme" value="' + e(sekme) + '">'
                + '<label>Başlangıç <input type="date" name="bas" value="' + e(bas) + '"></label><label>Bitiş <input type="date" name="bit" value="' + e(bit) + '"></label>'
                + '<button class="dugme" type="submit">Göster</button></form>';
        }
        h += '<section class="kart"><div class="kart-baslik"><h2>' + e(sekmeler[sekme]) + ' <small class="soluk">' + satirlar.length + ' kayıt</small></h2></div>';
        if (!satirlar.length) h += '<p class="bos">' + (sekme === 'gecikenler' ? ikon('tamam') + ' Teslim günü geçen kitap yok.' : 'Bu rapor için kayıt yok.') + '</p>';
        else if (sekme === 'cezalar') {
            const ozet = { odenmedi: 0, biriken: 0, odendi: 0 };
            satirlar.forEach((r) => { ozet[!r.iade_tarihi ? 'biriken' : r.ceza_odendi ? 'odendi' : 'odenmedi'] += cezaTutari(r); });
            h += '<div class="kartlar kucuk-kartlar"><div class="kart sayi ' + (ozet.odenmedi > 0 ? 'kirmizi' : '') + '"><span>Ödenmemiş</span><strong>' + e(paraYaz(ozet.odenmedi)) + '</strong></div>'
                + '<div class="kart sayi turuncu"><span>Biriken (kitap henüz gelmedi)</span><strong>' + e(paraYaz(ozet.biriken)) + '</strong></div>'
                + '<div class="kart sayi yesil"><span>Ödenen</span><strong>' + e(paraYaz(ozet.odendi)) + '</strong></div></div>'
                + '<div class="tablo-kap"><table class="tablo"><thead><tr><th>Kitap</th><th>Kimde</th><th>Teslim günü</th><th>Geri geldi</th><th>Gecikme</th><th>Ceza</th></tr></thead><tbody>';
            satirlar.forEach((r) => {
                const k = kitapHer(r.kitap_id), u = uyeHer(r.uye_id);
                h += '<tr><td><strong>' + e(k.ad) + '</strong><small class="soluk blok">No ' + e(k.kitap_no) + '</small></td>'
                    + '<td><a href="#uyeler?gecmis=' + u.id + '">' + e(u.ad_soyad) + '</a><small class="soluk blok">' + e((u.sinif + ' ' + u.telefon).trim()) + '</small></td>'
                    + '<td>' + e(teslimYazisi(r)) + '</td><td>' + e(tarihYaz(r.iade_tarihi)) + '</td><td>' + gecikmeGunu(r) + ' gün</td><td>' + cezaHucresi(r) + '</td></tr>';
            });
            h += '</tbody></table></div><p class="soluk kucuk">Ceza, kitap geri alınırken "gecikme günü × günlük ücret" olarak hesaplanır (şu an ' + e(paraYaz(gunlukCeza())) + '/gün, Ayarlar\'dan değişir). Ödeme, üyenin sayfasından işaretlenir.</p>';
        } else if (sekme === 'stok') {
            h += '<div class="tablo-kap"><table class="tablo"><thead><tr><th>Kitap</th><th>Tür</th><th>Nüsha</th><th>Rafta</th><th>Okuyucuda</th><th>Kitap numaraları</th></tr></thead><tbody>';
            satirlar.forEach((r) => {
                const okuyucuda = r.nusha - r.rafta;
                h += '<tr><td><strong>' + e(r.ad) + '</strong><small class="soluk blok">' + e(r.yazar || '-') + '</small></td><td>' + e(r.tur || '-') + '</td><td class="kalin">' + r.nusha + '</td>'
                    + '<td><span class="etiket ' + (r.rafta > 0 ? 'yesil' : 'kirmizi') + '">' + r.rafta + '</span></td>'
                    + '<td>' + (okuyucuda > 0 ? '<span class="etiket mavi">' + okuyucuda + '</span>' : '<span class="soluk">0</span>') + '</td><td class="kucuk">' + e(r.numaralar) + '</td></tr>';
            });
            h += '</tbody></table></div><p class="soluk kucuk">Rafta hiç nüshası kalmayan kitaplar kırmızı görünür. Nüsha eklemek için Kitaplar → Yeni kitap → "Kaç nüsha?".</p>';
        } else if (odunSekmesi) {
            h += '<div class="tablo-kap"><table class="tablo"><thead><tr><th>Kitap</th><th>Kimde</th><th>Telefon</th><th>Verildi</th><th>Teslim günü</th><th>Durum</th></tr></thead><tbody>';
            satirlar.forEach((r) => {
                const k = kitapHer(r.kitap_id), u = uyeHer(r.uye_id), [d, renk] = teslimDurumu(r);
                h += '<tr><td><strong>' + e(k.ad) + '</strong><small class="soluk blok">No ' + e(k.kitap_no) + '</small></td>'
                    + '<td><a href="#uyeler?gecmis=' + u.id + '">' + e(u.ad_soyad) + '</a><small class="soluk blok">' + e(u.sinif) + '</small></td>'
                    + '<td>' + e(u.telefon || '-') + '</td><td>' + e(tarihYaz(r.verilis_tarihi)) + '</td><td>' + e(teslimYazisi(r)) + '</td><td><span class="etiket ' + renk + '">' + e(d) + '</span></td></tr>';
            });
            h += '</tbody></table></div>';
        } else {
            const enCok = Math.max.apply(null, satirlar.map((r) => r.sayi));
            h += '<ol class="siralama">';
            satirlar.forEach((r) => {
                h += '<li><div class="siralama-yazi">' + (sekme === 'okunan'
                    ? '<strong>' + e(r.ad) + '</strong><small class="soluk">' + e(r.yazar || '') + ' · ' + r.kisi + ' kişi</small>'
                    : '<strong>' + e(r.ad_soyad) + '</strong><small class="soluk">' + e(r.sinif || '') + ' · Üye no ' + r.uye_no + '</small>')
                    + '</div><div class="cubuk"><span data-oran="' + Math.round(r.sayi / enCok * 100) + '"></span></div><b>' + r.sayi + '</b></li>';
            });
            h += '</ol>';
        }
        h += '</section>';
        return iskelet('raporlar', 'Raporlar', 'Kimde ne var, kim geciktirdi, en çok ne okundu.', h, '<a class="dugme" href="' + e(csvBaglanti()) + '">' + ikon('indir') + ' Excel (CSV)</a>');
    }

    // ===================== Kullanıcılar (kullanicilar.php, yalnızca yönetici) =====================
    function kullanicilarSayfasi(p) {
        const ben = kullanici();
        const fd = formDurumu && formDurumu.sayfa === 'kullanicilar' ? formDurumu : null;
        formDurumu = null;
        let mod = 'liste', v = {}, hatalar = {};
        if (fd) { mod = 'form'; v = fd.v; hatalar = fd.hatalar; }
        else if (p.has('yeni')) { mod = 'form'; v = { rol: 'kullanici', aktif: 1 }; }
        else if (getInt(p, 'duzenle')) {
            const k = V.kullanicilar.find((x) => x.id === getInt(p, 'duzenle'));
            if (!k) return yonlendirVeCiz('#kullanicilar');
            v = Object.assign({}, k); mod = 'form';
        }
        let h;
        if (mod === 'form') {
            h = '<form class="kart form" data-islem="kullanici-kaydet" novalidate><input type="hidden" name="id" value="' + (v.id || 0) + '"><div class="izgara-2">'
                + '<label>Ad soyad <b class="zorunlu">*</b><input type="text" name="ad_soyad" maxlength="100" required autofocus value="' + eski(v, 'ad_soyad') + '">' + hataYaz(hatalar, 'ad_soyad') + '</label>'
                + '<label>Kullanıcı adı <b class="zorunlu">*</b><input type="text" name="kullanici_adi" maxlength="40" required autocomplete="off" value="' + eski(v, 'kullanici_adi') + '">' + hataYaz(hatalar, 'kullanici_adi') + '</label>'
                + '<label>Rol <b class="zorunlu">*</b><select name="rol">' + Object.keys(ROLLER).map((k) => '<option value="' + k + '" ' + (v.rol === k ? 'selected' : '') + '>' + ROLLER[k] + '</option>').join('') + '</select>' + hataYaz(hatalar, 'rol') + '</label>'
                + '<div class="saat-alani"><label class="onay"><input type="checkbox" name="aktif" value="1" ' + (v.aktif ? 'checked' : '') + '> Hesap açık (giriş yapabilir)</label></div>'
                + '<label>' + (v.id ? 'Yeni şifre' : 'Şifre') + '<input type="password" name="sifre" disabled placeholder="Demoda şifre kullanılmaz"><small class="soluk">Asıl sistemde en az 8 karakter, harf ve rakam; <code>password_hash()</code> ile saklanır.</small></label>'
                + '<label>Şifre (tekrar)<input type="password" name="sifre2" disabled></label></div>'
                + '<div class="form-alt"><a href="#kullanicilar" class="dugme">Vazgeç</a><button type="submit" class="dugme ana">' + ikon('tamam') + ' Kaydet</button></div></form>';
        } else {
            const liste = V.kullanicilar.slice().sort((a, b) => (a.rol === b.rol ? trSirala(a.ad_soyad, b.ad_soyad) : a.rol === 'admin' ? -1 : 1));
            h = '<section class="kart"><div class="tablo-kap"><table class="tablo"><thead><tr><th>Ad soyad</th><th>Kullanıcı adı</th><th>Rol</th><th>Durum</th><th>Son giriş</th><th>Verdiği / aldığı</th><th class="sag">İşlemler</th></tr></thead><tbody>';
            liste.forEach((u) => {
                h += '<tr><td><strong>' + e(u.ad_soyad) + '</strong>' + (u.id === ben.id ? ' <small class="soluk">(siz)</small>' : '') + '</td><td>' + e(u.kullanici_adi) + '</td>'
                    + '<td><span class="etiket ' + (u.rol === 'admin' ? 'mor' : 'gri') + '">' + e(ROLLER[u.rol]) + '</span></td>'
                    + '<td>' + (u.aktif ? '<span class="etiket yesil">Açık</span>' : '<span class="etiket kirmizi">Kapalı</span>') + '</td>'
                    + '<td>' + e(tarihYaz(u.son_giris, true)) + '</td>'
                    + '<td>' + V.odunc.filter((o) => o.veren_id === u.id).length + ' / ' + V.odunc.filter((o) => o.alan_id === u.id).length + '</td>'
                    + '<td class="sag islemler"><a class="dugme kucuk" href="#kullanicilar?duzenle=' + u.id + '" title="Düzenle">' + ikon('duzenle') + '</a>'
                    + (u.id !== ben.id ? '<form class="satir-ici" data-islem="kullanici-sil" data-onay="' + e(u.ad_soyad) + ' adlı kullanıcı silinsin mi? Yaptığı işlemler günlükte kalır."><input type="hidden" name="id" value="' + u.id + '"><button class="dugme kucuk tehlike" type="submit" title="Sil">' + ikon('sil') + '</button></form>' : '')
                    + '</td></tr>';
            });
            h += '</tbody></table></div></section><section class="kart bilgi-kart"><h2>Roller</h2><div class="izgara-2">'
                + '<div><span class="etiket mor">Yönetici (Admin)</span><p>Her şey: kitap ve üye silme, kullanıcı ekleme/kapatma, ayarlar, işlem günlüğü.</p></div>'
                + '<div><span class="etiket gri">Kullanıcı</span><p>Kitap verme ve geri alma, kitap ve üye ekleme/düzenleme, raporlar. Silme ve yönetim sayfaları kapalıdır.</p></div></div></section>';
        }
        const baslik = mod === 'form' ? (v.id ? 'Kullanıcıyı düzenle' : 'Yeni kullanıcı') : 'Kullanıcılar';
        const aciklama = mod === 'form'
            ? 'Yönetici her şeyi yapabilir. Kullanıcı kitap verip alabilir, kitap ve üye ekleyip düzenleyebilir; silme, ayarlar ve kullanıcı yönetimi yapamaz.'
            : 'Sisteme giriş yapabilen kişiler ve yetkileri.';
        return iskelet('kullanicilar', baslik, aciklama, h, mod === 'liste' ? '<a class="dugme ana" href="#kullanicilar?yeni=1">' + ikon('ekle') + ' Yeni kullanıcı</a>' : '');
    }
    const aktifAdminSayisi = (haric) => V.kullanicilar.filter((k) => k.rol === 'admin' && k.aktif && k.id !== haric).length;
    function kullaniciKaydet(fd) {
        const ben = kullanici();
        const id = +fd.get('id') || 0;
        const hedef = id ? V.kullanicilar.find((k) => k.id === id) : null;
        if (id && !hedef) { bildir('hata', 'Kullanıcı bulunamadı.'); return git('#kullanicilar'); }
        const h = {}, v = {};
        v.ad_soyad = metinAl(fd, 'ad_soyad', 'Ad soyad', 100, true, h, /^[\p{L} .'\-]{2,}$/u, 'Ad soyad yalnızca harf içermeli.');
        v.kullanici_adi = metinAl(fd, 'kullanici_adi', 'Kullanıcı adı', 40, true, h, /^[a-zA-Z0-9._]{3,40}$/, 'Kullanıcı adı 3-40 karakter; harf, rakam, nokta ve alt çizgi olabilir.').toLowerCase();
        v.rol = String(fd.get('rol') || '');
        if (!ROLLER[v.rol]) h.rol = 'Geçerli bir rol seçin.';
        v.aktif = fd.has('aktif') ? 1 : 0;
        if (id === ben.id && (v.rol !== 'admin' || !v.aktif)) h.rol = 'Kendi yönetici yetkinizi kaldıramaz ya da hesabınızı kapatamazsınız.';
        if (hedef && hedef.rol === 'admin' && (v.rol !== 'admin' || !v.aktif) && aktifAdminSayisi(id) === 0) h.rol = 'Sistemde en az bir etkin yönetici kalmalı.';
        if (!Object.keys(h).length && V.kullanicilar.some((k) => k.kullanici_adi === v.kullanici_adi && k.id !== id)) h.kullanici_adi = 'Bu kullanıcı adı alınmış.';
        if (Object.keys(h).length) {
            formDurumu = { sayfa: 'kullanicilar', hatalar: h, v: Object.assign({}, v, { id: id }) };
            return ciz();
        }
        if (hedef) {
            Object.assign(hedef, v);
            gunluge('Kullanıcı', 'Düzenlendi: ' + v.kullanici_adi + ' · rol ' + ROLLER[v.rol] + (v.aktif ? '' : ' · kapalı'));
            bildir('basari', v.ad_soyad + ' güncellendi.');
        } else {
            V.kullanicilar.push(Object.assign({}, v, { id: ++V.sira.kullanici, son_giris: null, olusturma: simdi() }));
            gunluge('Kullanıcı', 'Eklendi: ' + v.kullanici_adi + ' · ' + ROLLER[v.rol]);
            bildir('basari', v.ad_soyad + ' eklendi. Kullanıcı adı: ' + v.kullanici_adi + '. Çıkış yapıp giriş ekranından bu hesapla girebilirsiniz.');
        }
        kaydet();
        git('#kullanicilar');
    }
    function kullaniciSil(fd) {
        const ben = kullanici();
        const id = +fd.get('id');
        const hedef = V.kullanicilar.find((k) => k.id === id);
        if (!hedef) bildir('hata', 'Kullanıcı bulunamadı.');
        else if (id === ben.id) bildir('hata', 'Kendi hesabınızı silemezsiniz.');
        else if (hedef.rol === 'admin' && aktifAdminSayisi(id) === 0) bildir('hata', 'Sistemde en az bir yönetici kalmalı.');
        else {
            V.kullanicilar = V.kullanicilar.filter((k) => k.id !== id);
            // ON DELETE SET NULL: işlemler kalır, yapan kişi boşalır
            V.odunc.forEach((o) => { if (o.veren_id === id) o.veren_id = null; if (o.alan_id === id) o.alan_id = null; });
            V.gunluk.forEach((g) => { if (g.kullanici_id === id) g.kullanici_id = null; });
            gunluge('Kullanıcı', 'Silindi: ' + hedef.kullanici_adi);
            bildir('basari', hedef.ad_soyad + ' adlı kullanıcı silindi.');
            kaydet();
        }
        git('#kullanicilar');
    }

    // ===================== Ayarlar (ayarlar.php, yalnızca yönetici) =====================
    function ayarlarSayfasi() {
        const fd = formDurumu && formDurumu.sayfa === 'ayarlar' ? formDurumu : null;
        formDurumu = null;
        const hatalar = fd ? fd.hatalar : {};
        const v = fd ? fd.v : Object.assign({}, V.ayarlar, { gecikme_cezasi: gunlukCeza().toFixed(2).replace('.', ',') });
        const ist = {
            kitap: V.kitaplar.length, silinen: V.kitaplar.filter((k) => k.silindi).length, uye: V.uyeler.length,
            odunc: V.odunc.length, gunluk: V.gunluk.length, kullanici: V.kullanicilar.length,
        };
        const h = '<form class="kart form" data-islem="ayar-kaydet" novalidate><h2>Genel</h2><div class="izgara-2">'
            + '<label class="tam">Kütüphanenin adı<input type="text" name="kutuphane_adi" maxlength="80" required value="' + eski(v, 'kutuphane_adi') + '"><small class="soluk">Menüde ve sayfa başlıklarında görünür.</small>' + hataYaz(hatalar, 'kutuphane_adi') + '</label>'
            + '<label>Ödünç süresi (gün)<input type="number" name="odunc_suresi" min="1" max="365" required value="' + eski(v, 'odunc_suresi') + '"><small class="soluk">Kitap verilirken önerilen teslim süresi. Üyeye özel süre bunun yerine geçer.</small>' + hataYaz(hatalar, 'odunc_suresi') + '</label>'
            + '<label>Kişi başı kitap sınırı<input type="number" name="kitap_siniri" min="1" max="50" required value="' + eski(v, 'kitap_siniri') + '"><small class="soluk">Bir kişide aynı anda en fazla kaç kitap olabilir.</small>' + hataYaz(hatalar, 'kitap_siniri') + '</label>'
            + '<label>Süre uzatma (gün)<input type="number" name="uzatma_gunu" min="1" max="90" required value="' + eski(v, 'uzatma_gunu') + '"><small class="soluk">Geri Al sayfasındaki "+gün" düğmesi bu kadar uzatır.</small>' + hataYaz(hatalar, 'uzatma_gunu') + '</label>'
            + '<label>Günlük gecikme cezası (TL)<input type="text" name="gecikme_cezasi" inputmode="decimal" maxlength="10" required placeholder="ör. 1,50" value="' + eski(v, 'gecikme_cezasi') + '"><small class="soluk">Teslim günü geçen her gün için. Kitap geri alınırken hesaplanır; 0 yazılırsa ceza uygulanmaz.</small>' + hataYaz(hatalar, 'gecikme_cezasi') + '</label>'
            + '</div><div class="form-alt"><button type="submit" class="dugme ana">' + ikon('tamam') + ' Kaydet</button></div></form>'
            + '<section class="kart"><h2>Veritabanı özeti</h2><div class="kartlar kucuk-kartlar">'
            + '<div class="kart sayi"><span>Kitap kaydı</span><strong>' + ist.kitap + '</strong><small>' + ist.silinen + ' silinmiş (geçmiş için saklanıyor)</small></div>'
            + '<div class="kart sayi"><span>Üye kaydı</span><strong>' + ist.uye + '</strong></div><div class="kart sayi"><span>Ödünç hareketi</span><strong>' + ist.odunc + '</strong></div>'
            + '<div class="kart sayi"><span>Günlük satırı</span><strong>' + ist.gunluk + '</strong></div><div class="kart sayi"><span>Kullanıcı</span><strong>' + ist.kullanici + '</strong></div></div>'
            + '<p class="soluk kucuk">Demoda kayıtlar bu tarayıcıda saklanır; üstteki "Demoyu sıfırla" hepsini siler. Asıl sistemde yedek için phpMyAdmin\'de <b>atabook_db</b> veritabanı "Dışa aktar"ılır.</p></section>';
        return iskelet('ayarlar', 'Ayarlar', 'Ödünç kuralları ve kütüphane bilgileri. Yalnızca yöneticiler görebilir.', h);
    }
    function ayarKaydet(fd) {
        const h = {};
        const yeni = {
            kutuphane_adi: metinAl(fd, 'kutuphane_adi', 'Kütüphane adı', 80, true, h),
            odunc_suresi: sayiAl(fd, 'odunc_suresi', 'Ödünç süresi', 1, 365, true, h),
            kitap_siniri: sayiAl(fd, 'kitap_siniri', 'Kişi başı kitap sınırı', 1, 50, true, h),
            uzatma_gunu: sayiAl(fd, 'uzatma_gunu', 'Uzatma süresi', 1, 90, true, h),
            gecikme_cezasi: ondalikAl(fd, 'gecikme_cezasi', 'Günlük gecikme cezası', 0, 1000, h),
        };
        if (yeni.gecikme_cezasi !== null) yeni.gecikme_cezasi = yeni.gecikme_cezasi.toFixed(2);
        if (Object.keys(h).length) {
            const v = {}; Object.keys(yeni).forEach((a) => { v[a] = fd.get(a); });
            formDurumu = { sayfa: 'ayarlar', hatalar: h, v: v };
            return ciz();
        }
        const degisen = [];
        Object.keys(yeni).forEach((a) => {
            if (String(yeni[a]) !== String(V.ayarlar[a])) degisen.push(a + ': ' + V.ayarlar[a] + ' → ' + yeni[a]);
            V.ayarlar[a] = String(yeni[a]);
        });
        if (degisen.length) gunluge('Ayar', degisen.join(' · '));
        bildir('basari', 'Ayarlar kaydedildi.');
        kaydet();
        ciz();
    }

    // ===================== İşlem Günlüğü (gunluk.php, yalnızca yönetici) =====================
    function gunlukSayfasi(p) {
        const turler = Array.from(new Set(V.gunluk.map((g) => g.tur))).sort(trSirala);
        const tur = turler.indexOf(getStr(p, 'tur', 30)) >= 0 ? getStr(p, 'tur', 30) : '';
        const kisi = getInt(p, 'kisi');
        const q = getStr(p, 'q');
        let bas = getStr(p, 'bas', 10), bit = getStr(p, 'bit', 10);
        if (!tarihGecerli(bas)) bas = gunEkle(bugun(), -7);
        if (!tarihGecerli(bit)) bit = bugun();
        if (bas > bit) [bas, bit] = [bit, bas];
        const qk = q.toLocaleLowerCase('tr');
        const tum = V.gunluk.filter((g) => g.zaman >= bas + ' 00:00:00' && g.zaman <= bit + ' 23:59:59' && (!tur || g.tur === tur)
            && (!kisi || g.kullanici_id === kisi) && (!q || g.aciklama.toLocaleLowerCase('tr').indexOf(qk) >= 0)).sort((a, b) => b.id - a.id);
        if (p.get('disa') === 'csv') {
            csvGonder('islem_gunlugu_' + bugun(), ['Zaman', 'Kim', 'Tür', 'Açıklama'],
                tum.map((g) => [g.zaman.slice(8, 10) + '.' + g.zaman.slice(5, 7) + '.' + g.zaman.slice(0, 4) + ' ' + g.zaman.slice(11, 16), kisiAdi(g.kullanici_id) || '-', g.tur, g.aciklama]));
            p.delete('disa');
            history.replaceState(null, '', adres('gunluk', Object.fromEntries(p)));
        }
        const [sayfa, son, atla] = sayfala(tum.length, p);
        const satirlar = tum.slice(atla, atla + SAYFA_BOYUTU);
        const renkler = { 'Ödünç': 'mavi', 'Geri alma': 'yesil', 'Güvenlik': 'kirmizi', 'Kitap': 'mor', 'Üye': 'turuncu', 'Kullanıcı': 'mor' };
        const kisiler = V.kullanicilar.slice().sort((a, b) => trSirala(a.ad_soyad, b.ad_soyad));
        let h = '<form class="suzgec kart" data-git="gunluk"><label class="arama">' + ikon('ara') + '<input type="search" name="q" value="' + e(q) + '" placeholder="Açıklamada ara"></label>'
            + '<select name="tur" aria-label="Tür"><option value="">Tüm türler</option>' + turler.map((t) => '<option value="' + e(t) + '" ' + (tur === t ? 'selected' : '') + '>' + e(t) + '</option>').join('') + '</select>'
            + '<select name="kisi" aria-label="Kim"><option value="">Herkes</option>' + kisiler.map((k) => '<option value="' + k.id + '" ' + (kisi === k.id ? 'selected' : '') + '>' + e(k.ad_soyad) + '</option>').join('') + '</select>'
            + '<label>Başlangıç <input type="date" name="bas" value="' + e(bas) + '"></label><label>Bitiş <input type="date" name="bit" value="' + e(bit) + '"></label>'
            + '<button class="dugme" type="submit">Göster</button></form>'
            + '<section class="kart"><div class="kart-baslik"><h2>' + tum.length + ' işlem</h2></div>';
        if (!satirlar.length) h += '<p class="bos">Bu aralıkta işlem yok.</p>';
        else {
            h += '<div class="tablo-kap"><table class="tablo"><thead><tr><th>Zaman</th><th>Kim</th><th>Tür</th><th>Açıklama</th></tr></thead><tbody>';
            satirlar.forEach((g) => {
                h += '<tr><td class="nowrap">' + e(tarihYaz(g.zaman, true)) + '</td><td>' + e(kisiAdi(g.kullanici_id) || '-') + '</td>'
                    + '<td><span class="etiket ' + (renkler[g.tur] || 'gri') + '">' + e(g.tur) + '</span></td><td>' + e(g.aciklama) + '</td></tr>';
            });
            h += '</tbody></table></div>' + sayfaBaglantilari(sayfa, son);
        }
        h += '</section>';
        return iskelet('gunluk', 'İşlem Günlüğü', 'Sistemde yapılan her işlem, kimin yaptığı ve saatiyle.', h, '<a class="dugme" href="' + e(csvBaglanti()) + '">' + ikon('indir') + ' Excel (CSV)</a>');
    }

    // ===================== Hesabım (profil.php) =====================
    function profilSayfasi() {
        const b = kullanici();
        const h = '<div class="iki-sutun"><section class="kart"><h2>Bilgiler</h2><dl class="bilgi-listesi">'
            + '<dt>Ad soyad</dt><dd>' + e(b.ad_soyad) + '</dd><dt>Kullanıcı adı</dt><dd>' + e(b.kullanici_adi) + '</dd>'
            + '<dt>Rol</dt><dd><span class="etiket ' + (b.rol === 'admin' ? 'mor' : 'gri') + '">' + e(ROLLER[b.rol]) + '</span></dd>'
            + '<dt>Hesap açılışı</dt><dd>' + e(tarihYaz(b.olusturma)) + '</dd>'
            + '<dt>Verdiği kitap</dt><dd>' + V.odunc.filter((o) => o.veren_id === b.id).length + '</dd><dt>Geri aldığı kitap</dt><dd>' + V.odunc.filter((o) => o.alan_id === b.id).length + '</dd></dl></section>'
            + '<section class="kart form"><h2>Şifre değiştir</h2><p class="soluk">Demoda şifre yoktur. Asıl sistemde şu anki şifre <code>password_verify()</code> ile denetlenir, '
            + 'yeni şifre en az 8 karakter olmalı, harf ve rakam içermeli; <code>password_hash()</code> ile saklanır ve oturum kimliği yenilenir.</p>'
            + '<label>Şu anki şifre<input type="password" disabled></label><label>Yeni şifre<input type="password" disabled></label>'
            + '<div class="form-alt"><button type="button" class="dugme ana" disabled>' + ikon('kilit') + ' Şifreyi değiştir</button></div></section></div>';
        return iskelet('profil', 'Hesabım', 'Hesap bilgileriniz ve şifre değiştirme.', h);
    }

    // ===================== Çizim ve olaylar =====================
    let yonlendirme = null;
    function yonlendirVeCiz(hedef) { yonlendirme = hedef; return ''; }
    const YONETIM = { kullanicilar: 1, ayarlar: 1, gunluk: 1 };
    const SAYFALAR = {
        index: anaSayfa, kitap_ver: kitapVerSayfasi, geri_al: geriAlSayfasi, kitaplar: kitaplarSayfasi, uyeler: uyelerSayfasi,
        raporlar: raporlarSayfasi, kullanicilar: kullanicilarSayfasi, ayarlar: ayarlarSayfasi, gunluk: gunlukSayfasi, profil: profilSayfasi,
    };
    const kok = () => document.getElementById('uygulama');

    function ciz() {
        const r = rota();
        let html;
        if (!kullanici()) {
            document.body.className = 'giris-sayfasi';
            html = girisSayfasi();
        } else {
            document.body.className = '';
            let sayfa = SAYFALAR[r.sayfa] ? r.sayfa : 'index';
            if (YONETIM[sayfa] && !adminMi()) { bildir('hata', 'Bu işlem için yönetici yetkisi gerekir.'); sayfa = 'index'; history.replaceState(null, '', '#index'); }
            html = SAYFALAR[sayfa](r.p);
            if (yonlendirme) { const h = yonlendirme; yonlendirme = null; return git(h); }
        }
        kok().innerHTML = html;
        sonrasi();
    }

    function sonrasi() {
        // Başarı bildirimleri birkaç saniye sonra kendiliğinden kaybolur
        kok().querySelectorAll('.bildirim').forEach((b) => {
            const kapat = b.querySelector('.bildirim-kapat');
            if (kapat) kapat.addEventListener('click', () => b.remove());
            if (kapat && b.classList.contains('bildirim-basari')) setTimeout(() => b.remove(), 6000);
        });
        kok().querySelectorAll('.cubuk span[data-oran]').forEach((s) => {
            requestAnimationFrame(() => { s.style.width = Math.max(2, Number(s.dataset.oran)) + '%'; });
        });
        const odak = kok().querySelector('[autofocus]');
        if (odak && window.matchMedia('(min-width: 900px)').matches) odak.focus({ preventScroll: true });
        window.scrollTo(0, 0);
    }

    document.addEventListener('submit', (olay) => {
        const form = olay.target;
        if (!kok().contains(form)) return;
        olay.preventDefault();
        if (form.dataset.onay && !window.confirm(form.dataset.onay + '\n\nBu işlem geri alınamaz.')) return;
        const fd = new FormData(form);
        if (form.dataset.git) { // GET formu: süzgeçler adrese yazılır
            const p = {};
            fd.forEach((deger, ad) => { p[ad] = String(deger).trim(); });
            return git(adres(form.dataset.git, p));
        }
        if (!kullanici()) return ciz();
        const tekrar = !!(olay.submitter && olay.submitter.name === 'tekrar');
        switch (form.dataset.islem) {
            case 'kitap-ver': return kitapVer(fd);
            case 'geri-al': case 'uzat': case 'tarih': return geriAlIslem(form.dataset.islem, fd);
            case 'kitap-kaydet': return kitapKaydet(fd, tekrar);
            case 'kitap-sil': return kitapSil(fd);
            case 'uye-kaydet': return uyeKaydet(fd, tekrar);
            case 'uye-sil': return uyeSil(fd);
            case 'ceza-ode': return cezaOde(fd);
            case 'kullanici-kaydet': return adminMi() ? kullaniciKaydet(fd) : ciz();
            case 'kullanici-sil': return adminMi() ? kullaniciSil(fd) : ciz();
            case 'ayar-kaydet': return adminMi() ? ayarKaydet(fd) : ciz();
        }
    });

    document.addEventListener('click', (olay) => {
        // Açık olan "teslim gününü değiştir" kutusu dışına tıklanınca kapansın
        document.querySelectorAll('details.acilir[open]').forEach((d) => { if (!d.contains(olay.target)) d.removeAttribute('open'); });
        const giris = olay.target.closest('[data-giris]');
        if (giris) {
            const k = V.kullanicilar.find((x) => x.id === +giris.dataset.giris && x.aktif);
            if (!k) return ciz();
            V.oturum = k.id;
            k.son_giris = simdi();
            gunluge('Oturum', 'Giriş yapıldı');
            kaydet();
            const r = rota();
            return git(SAYFALAR[r.sayfa] ? location.hash || '#index' : '#index');
        }
        const eylem = olay.target.closest('[data-eylem]');
        if (!eylem) return;
        if (eylem.dataset.eylem === 'cikis') {
            gunluge('Oturum', 'Çıkış yapıldı');
            V.oturum = null;
            kaydet();
            bildir('basari', 'Çıkış yaptınız.');
            return git('#index');
        }
        if (eylem.dataset.eylem === 'sifirla') {
            if (!window.confirm('Demodaki bütün kitaplar, üyeler, ödünç kayıtları ve günlük silinsin mi?\n\nDemo ilk açıldığı haline döner.')) return;
            V = bosVeri();
            kaydet();
            bildir('basari', 'Demo sıfırlandı.');
            return git('#index');
        }
    });

    // Menü bağlantısına tıklayınca telefonda açık menü kapansın
    document.addEventListener('click', (olay) => {
        if (olay.target.closest('.yan-menu a')) { const m = document.getElementById('menu-ac'); if (m) m.checked = false; }
    });
    window.addEventListener('hashchange', ciz);
    window.addEventListener('storage', (olay) => { // başka sekmede değişirse bu sekme de güncellensin
        if (olay.key !== ANAHTAR) return;
        try { V = JSON.parse(olay.newValue || 'null') || bosVeri(); } catch (x) { V = bosVeri(); }
        ciz();
    });
    ciz();
})();
