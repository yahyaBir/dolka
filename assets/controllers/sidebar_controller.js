import { Controller } from '@hotwired/stimulus';

/* Mobilde yan menüyü açar/kapatır. Masaüstünde menü hep görünür. */
export default class extends Controller {
    static targets = ['panel', 'backdrop'];

    open() {
        this.panelTarget.classList.remove('-translate-x-full');
        this.backdropTarget.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    close() {
        this.panelTarget.classList.add('-translate-x-full');
        this.backdropTarget.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    disconnect() {
        document.body.classList.remove('overflow-hidden');
    }
}
