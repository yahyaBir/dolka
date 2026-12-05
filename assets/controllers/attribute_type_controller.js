import { Controller } from '@hotwired/stimulus';

/*
 * Teknik alan satırı: türe göre ilgili alanı gösterir.
 * Sayı → Birim, Seçim listesi → Seçenekler, Metin → hiçbiri. JS yokken ikisi de görünür kalır.
 */
export default class extends Controller {
    static targets = ['type', 'unit', 'choices'];

    connect() {
        this.toggle();
    }

    toggle() {
        const type = this.typeTarget.value;
        this.unitTarget.classList.toggle('hidden', type !== 'number');
        this.choicesTarget.classList.toggle('hidden', type !== 'choice');
    }
}
