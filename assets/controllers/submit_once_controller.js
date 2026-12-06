import { Controller } from '@hotwired/stimulus';

/*
 * Çift dokunmayla aynı formun iki kez gönderilmesini önler: gönderim başlayınca düğme kilitlenir.
 * data-confirm verilmişse önce onay sorulur; vazgeçilirse gönderim iptal edilir.
 * Sunucu tarafında da ayrıca korunur; bu yalnızca ilk savunma hattıdır.
 */
export default class extends Controller {
    static values = { confirm: String };

    lock(event) {
        if (this.element.dataset.submitting) {
            event.preventDefault();
            return;
        }
        if (this.hasConfirmValue && !window.confirm(this.confirmValue)) {
            event.preventDefault();
            return;
        }
        this.element.dataset.submitting = '1';
        this.element.querySelectorAll('button[type="submit"]').forEach((button) => {
            button.setAttribute('aria-disabled', 'true');
            button.classList.add('opacity-60', 'pointer-events-none');
        });
    }

    // Turbo sayfayı önbellekten geri getirirse (geri tuşu) form yeniden kullanılabilsin.
    disconnect() {
        delete this.element.dataset.submitting;
    }
}
