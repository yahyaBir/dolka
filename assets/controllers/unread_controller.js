import { Controller } from '@hotwired/stimulus';

/*
 * Okunmamış bildirim rozetlerini (yan menü + mobil üst çubuk) belirli aralıkla tazeler.
 * Sekme arka plandayken sormaz; sekmeye dönülünce hemen sorar. Hata olursa sessizce bir sonrakini bekler.
 */
export default class extends Controller {
    static targets = ['badge'];
    static values = { url: String, interval: { type: Number, default: 60000 } };

    connect() {
        this.timer = setInterval(() => this.refresh(), this.intervalValue);
        this.onVisible = () => { if (document.visibilityState === 'visible') this.refresh(); };
        document.addEventListener('visibilitychange', this.onVisible);
    }

    disconnect() {
        clearInterval(this.timer);
        document.removeEventListener('visibilitychange', this.onVisible);
    }

    async refresh() {
        if (document.visibilityState !== 'visible' || !this.urlValue) return;
        try {
            // X-Requested-With: oturum düşmüşse Symfony bu adresi "girişten sonra dönülecek sayfa" diye saklamasın.
            const response = await fetch(this.urlValue, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!response.ok || !response.headers.get('Content-Type')?.includes('json')) return;
            const { unread } = await response.json();
            this.badgeTargets.forEach((badge) => {
                badge.textContent = unread > 99 ? '99+' : String(unread);
                badge.classList.toggle('hidden', unread === 0);
                badge.classList.toggle('inline-flex', unread !== 0);
            });
        } catch {
            // Ağ hatası: bir sonraki turda tekrar denenir.
        }
    }
}
