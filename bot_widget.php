<?php // AtaBot sohbet penceresi (footer.php tarafından eklenir) ?>
<button type="button" class="bot-dugme" data-bot-ac aria-controls="botPanel" aria-expanded="false" aria-label="AtaBot yardımcıyı aç">
    <i class="bi bi-robot"></i>
    <span class="bot-dugme-yazi">Yardım</span>
</button>

<section class="bot-panel" id="botPanel" role="dialog" aria-modal="false" aria-labelledby="botBaslik" hidden>
    <header class="bot-ust">
        <span class="bot-avatar" aria-hidden="true"><i class="bi bi-robot"></i></span>
        <div class="flex-grow-1">
            <div class="bot-ad" id="botBaslik">AtaBot</div>
            <div class="bot-durum">Kütüphane asistanı · çevrim içi</div>
        </div>
        <button type="button" class="btn btn-sm btn-ikon" data-bot-temizle title="Sohbeti temizle" aria-label="Sohbeti temizle"><i class="bi bi-arrow-counterclockwise"></i></button>
        <button type="button" class="btn btn-sm btn-ikon" data-bot-kapat title="Kapat" aria-label="Kapat"><i class="bi bi-x-lg"></i></button>
    </header>
    <div class="bot-mesajlar" aria-live="polite"></div>
    <div class="bot-oneriler"></div>
    <form class="bot-form" autocomplete="off">
        <input type="text" class="form-control" name="mesaj" maxlength="300" placeholder="Örn: Suç ve Ceza rafta mı?" aria-label="AtaBot'a mesaj yazın" required>
        <button type="submit" class="btn btn-primary" aria-label="Gönder"><i class="bi bi-send"></i></button>
    </form>
</section>
