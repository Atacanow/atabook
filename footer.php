</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // data-onay özelliği olan formlarda gönderimden önce onay iste
    document.addEventListener('submit', function (ev) {
        var mesaj = ev.target.getAttribute('data-onay');
        if (mesaj && !window.confirm(mesaj)) ev.preventDefault();
    });
</script>
</body>
</html>
