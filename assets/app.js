/* AtaBook - genel arayüz davranışları */
(function () {
    'use strict';

    // Silme vb. formlarda onay iste (data-onay)
    document.addEventListener('submit', function (ev) {
        var mesaj = ev.target.getAttribute('data-onay');
        if (mesaj && !window.confirm(mesaj)) { ev.preventDefault(); return; }
        // Çift gönderimi engelle
        var b = ev.target.querySelector('button[type="submit"]');
        if (b && !ev.target.classList.contains('bot-form')) {
            setTimeout(function () { b.disabled = true; }, 0);
        }
    });

    // Bildirimleri göster
    if (window.bootstrap) {
        document.querySelectorAll('.toast').forEach(function (t) { bootstrap.Toast.getOrCreateInstance(t).show(); });
    }

    // Açık / koyu tema
    var kok = document.documentElement;
    function ikonGuncelle() {
        var koyu = kok.getAttribute('data-bs-theme') === 'dark';
        document.querySelectorAll('.tema-dugme i').forEach(function (i) {
            i.className = koyu ? 'bi bi-sun' : 'bi bi-moon-stars';
        });
    }
    document.querySelectorAll('.tema-dugme').forEach(function (b) {
        b.addEventListener('click', function () {
            var yeni = kok.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
            kok.setAttribute('data-bs-theme', yeni);
            try { localStorage.setItem('atabook-tema', yeni); } catch (e) { /* yoksay */ }
            ikonGuncelle();
            if (window.atabookGrafik) window.atabookGrafik();
        });
    });
    ikonGuncelle();

    // Aranabilir seçim kutuları
    if (window.TomSelect) {
        document.querySelectorAll('select.ara-sec').forEach(function (s) {
            new TomSelect(s, {
                create: false,
                maxOptions: 500,
                allowEmptyOption: false,
                placeholder: s.getAttribute('data-placeholder') || '',
                render: { no_results: function () { return '<div class="no-results">Sonuç bulunamadı</div>'; } }
            });
        });
    }

    // Hızlı süre düğmeleri (ödünç formu)
    document.querySelectorAll('.hizli-tarih [data-gun]').forEach(function (b) {
        b.addEventListener('click', function () {
            var d = new Date();
            d.setDate(d.getDate() + parseInt(b.getAttribute('data-gun'), 10));
            var t = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            var g = document.getElementById('son_teslim');
            if (g) g.value = t;
        });
    });

    // Genel bakış grafiği
    var veriEl = document.getElementById('grafikVeri');
    var tuval = document.getElementById('hareketGrafik');
    if (veriEl && tuval && window.Chart) {
        var veri = JSON.parse(veriEl.textContent);
        var grafik = null;
        window.atabookGrafik = function () {
            var stil = getComputedStyle(document.documentElement);
            var renk = function (v) { return stil.getPropertyValue(v).trim(); };
            if (grafik) grafik.destroy();
            grafik = new Chart(tuval, {
                type: 'bar',
                data: {
                    labels: veri.etiketler,
                    datasets: [
                        { label: 'Ödünç', data: veri.odunc, backgroundColor: renk('--accent'), borderRadius: 3, maxBarThickness: 14 },
                        { label: 'İade', data: veri.iade, backgroundColor: renk('--grafik-2'), borderRadius: 3, maxBarThickness: 14 }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { position: 'top', align: 'end', labels: { color: renk('--muted'), boxWidth: 10, boxHeight: 10, useBorderRadius: true, borderRadius: 2 } }
                    },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: renk('--muted'), maxRotation: 0, autoSkipPadding: 12 } },
                        y: { beginAtZero: true, suggestedMax: 3, ticks: { precision: 0, color: renk('--muted') }, grid: { color: renk('--line') } }
                    }
                }
            });
        };
        window.atabookGrafik();
    }
})();
