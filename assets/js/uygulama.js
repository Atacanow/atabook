// AtaBook: küçük arayüz yardımcıları (sayfalar JavaScript olmadan da çalışır)
document.addEventListener('DOMContentLoaded', () => {
    // Silme gibi geri alınamaz işlemlerde onay sor
    document.querySelectorAll('form[data-onay]').forEach((form) => {
        form.addEventListener('submit', (olay) => {
            if (!window.confirm(form.dataset.onay + '\n\nBu işlem geri alınamaz.')) {
                olay.preventDefault();
            }
        });
    });

    // Bildirimi kapat; başarı bildirimleri birkaç saniye sonra kendiliğinden kaybolur
    document.querySelectorAll('.bildirim').forEach((b) => {
        b.querySelector('.bildirim-kapat')?.addEventListener('click', () => b.remove());
        if (b.classList.contains('bildirim-basari') && b.querySelector('.bildirim-kapat')) {
            setTimeout(() => b.remove(), 6000);
        }
    });

    // Rapor çubuklarının genişliği
    document.querySelectorAll('.cubuk span[data-oran]').forEach((s) => {
        requestAnimationFrame(() => { s.style.width = Math.max(2, Number(s.dataset.oran)) + '%'; });
    });

    // Aynı formun iki kez gönderilmesini önle
    document.querySelectorAll('form[method="post"]').forEach((form) => {
        form.addEventListener('submit', (olay) => {
            if (olay.defaultPrevented) return;
            setTimeout(() => form.querySelectorAll('button[type="submit"]').forEach((d) => { d.disabled = true; }), 0);
        });
    });

    // Açık olan "teslim gününü değiştir" kutusu dışına tıklanınca kapansın
    document.addEventListener('click', (olay) => {
        document.querySelectorAll('details.acilir[open]').forEach((d) => {
            if (!d.contains(olay.target)) d.removeAttribute('open');
        });
    });
});
