/* AtaBot - sohbet penceresi */
(function () {
    'use strict';

    var panel = document.getElementById('botPanel');
    if (!panel) return;

    var mesajlar = panel.querySelector('.bot-mesajlar');
    var oneriKutu = panel.querySelector('.bot-oneriler');
    var form = panel.querySelector('.bot-form');
    var girdi = form.querySelector('input');
    var dugme = document.querySelector('.bot-dugme');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var ANAHTAR = 'atabook-bot-gecmis';
    var gecmis = [];
    var bekliyor = false;

    try { gecmis = JSON.parse(sessionStorage.getItem('atabook-bot-gecmis') || '[]'); } catch (e) { gecmis = []; }

    function kaydet() {
        try { sessionStorage.setItem(ANAHTAR, JSON.stringify(gecmis.slice(-40))); } catch (e) { /* yoksay */ }
    }

    function el(etiket, sinif, metin) {
        var d = document.createElement(etiket);
        if (sinif) d.className = sinif;
        if (metin != null) d.textContent = metin;
        return d;
    }

    function asagi() { mesajlar.scrollTop = mesajlar.scrollHeight; }

    function kullaniciBalonu(metin) {
        mesajlar.appendChild(el('div', 'bot-mesaj ben', metin));
    }

    /** Bot cevabını güvenli biçimde (textContent ile) çizer. */
    function botBalonu(c) {
        var kutu = el('div', 'bot-mesaj o');
        if (c.hata) {
            kutu.classList.add('hata');
            kutu.textContent = c.hata;
        } else {
            kutu.appendChild(el('div', 'bot-metin', c.metin || ''));
            if (c.liste && c.liste.length) {
                var ul = el('ul', 'bot-liste');
                c.liste.forEach(function (o) {
                    var li = el('li');
                    var sol = el('div', 'bot-liste-sol');
                    sol.appendChild(el('div', 'bot-liste-baslik', o.baslik));
                    if (o.alt) sol.appendChild(el('div', 'bot-liste-alt', o.alt));
                    li.appendChild(sol);
                    if (o.rozet) li.appendChild(el('span', 'bot-rozet ' + (o.tur ? 'r-' + o.tur : ''), o.rozet));
                    ul.appendChild(li);
                });
                kutu.appendChild(ul);
            }
            if (c.linkler && c.linkler.length) {
                var lk = el('div', 'bot-linkler');
                c.linkler.forEach(function (l) {
                    // Yalnızca uygulama içi göreli bağlantılar
                    if (!/^[a-z_]+\.php([?#].*)?$/.test(l.url)) return;
                    var a = el('a', 'btn btn-sm btn-outline-primary', l.etiket);
                    a.href = l.url;
                    lk.appendChild(a);
                });
                kutu.appendChild(lk);
            }
        }
        mesajlar.appendChild(kutu);
    }

    function oneriler(liste) {
        oneriKutu.textContent = '';
        (liste || []).forEach(function (o) {
            var b = el('button', 'bot-oneri', o);
            b.type = 'button';
            b.addEventListener('click', function () { gonder(o); });
            oneriKutu.appendChild(b);
        });
    }

    function ciz() {
        mesajlar.textContent = '';
        if (!gecmis.length) {
            botBalonu({
                metin: 'Merhaba! Ben AtaBot. Kitap, üye, gecikme ve cezalarla ilgili sorularınızı cevaplayabilirim. Panelin nasıl kullanılacağını da anlatabilirim.'
            });
            oneriler(['Bugünün özeti', 'Geciken kitaplar', 'En popüler kitaplar', 'Nasıl ödünç verilir?']);
        } else {
            gecmis.forEach(function (m) { m.ben ? kullaniciBalonu(m.metin) : botBalonu(m.cevap); });
            var son = gecmis[gecmis.length - 1];
            oneriler(son && !son.ben ? son.cevap.oneriler : []);
        }
        asagi();
    }

    function gonder(metin) {
        metin = (metin || '').trim();
        if (!metin || bekliyor) return;
        bekliyor = true;
        kullaniciBalonu(metin);
        gecmis.push({ ben: true, metin: metin });
        oneriler([]);
        var yaziyor = el('div', 'bot-mesaj o bot-yaziyor');
        yaziyor.innerHTML = '<span></span><span></span><span></span>';
        yaziyor.setAttribute('aria-label', 'AtaBot yazıyor');
        mesajlar.appendChild(yaziyor);
        asagi();

        var veri = new URLSearchParams();
        veri.append('mesaj', metin);
        veri.append('csrf', csrf);

        fetch('api/bot.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': csrf },
            body: veri.toString(),
            credentials: 'same-origin'
        })
            .then(function (r) {
                return r.json().catch(function () { return { hata: 'Sunucudan geçersiz cevap geldi.' }; });
            })
            .catch(function () { return { hata: 'Bağlantı kurulamadı. İnternet/sunucu bağlantınızı kontrol edin.' }; })
            .then(function (c) {
                yaziyor.remove();
                botBalonu(c);
                oneriler(c.oneriler || []);
                gecmis.push({ ben: false, cevap: c });
                kaydet();
                asagi();
                bekliyor = false;
                girdi.focus();
            });
    }

    function ac() {
        panel.hidden = false;
        dugme.setAttribute('aria-expanded', 'true');
        dugme.classList.add('gizli');
        ciz();
        setTimeout(function () { girdi.focus(); }, 50);
        // Mobilde açıksa yan menüyü kapat
        var sb = document.getElementById('sidebar');
        if (sb && window.bootstrap && sb.classList.contains('show')) bootstrap.Offcanvas.getOrCreateInstance(sb).hide();
    }

    function kapat() {
        panel.hidden = true;
        dugme.setAttribute('aria-expanded', 'false');
        dugme.classList.remove('gizli');
        dugme.focus();
    }

    document.querySelectorAll('[data-bot-ac]').forEach(function (b) { b.addEventListener('click', ac); });
    panel.querySelector('[data-bot-kapat]').addEventListener('click', kapat);
    panel.querySelector('[data-bot-temizle]').addEventListener('click', function () {
        gecmis = [];
        kaydet();
        ciz();
    });
    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var m = girdi.value;
        girdi.value = '';
        gonder(m);
    });
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && !panel.hidden) kapat();
        // Ctrl/Cmd + K ile botu aç
        if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') {
            ev.preventDefault();
            panel.hidden ? ac() : girdi.focus();
        }
    });
})();
