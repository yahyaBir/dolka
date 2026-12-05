import { Controller } from '@hotwired/stimulus';

/*
 * Form koleksiyonu (örn. kategorinin teknik alanları): <template> içindeki prototipten satır ekler, satır siler.
 *
 * - Ekle/Sil düğmeleri JS yokken işe yaramadığı için gizli gelir (data-collection-js); bağlanınca görünür olur.
 * - Satırın data-usage değeri > 0 ise (stok kartlarında değeri dolu alan) silmeden önce onay istenir.
 * - Yeni satırın gizli sıra alanına (data-collection-position) en büyük sıranın bir fazlası yazılır.
 */
export default class extends Controller {
    static targets = ['list', 'prototype', 'item', 'empty'];
    static values = { index: Number };

    connect() {
        this.reveal(this.element);
        this.refresh();
    }

    add() {
        const html = this.prototypeTarget.innerHTML.replace(/__name__/g, String(this.indexValue));
        this.indexValue += 1;
        this.listTarget.insertAdjacentHTML('beforeend', html);

        const row = this.listTarget.lastElementChild;
        this.reveal(row);
        const position = row.querySelector('[data-collection-position]');
        if (position) {
            position.value = String(this.nextPosition(position));
        }
        row.querySelector('input:not([type=hidden]), select, textarea')?.focus();
        this.refresh();
    }

    remove(event) {
        const row = event.target.closest('[data-collection-target="item"]');
        if (!row) {
            return;
        }
        const usage = Number(row.dataset.usage || 0);
        if (usage > 0) {
            const name = row.dataset.name || 'Bu alan';
            const message = `"${name}" ${usage} stok kartında dolu. Silerseniz bu değerler kartlarda artık görünmez. Devam edilsin mi?`;
            if (!window.confirm(message)) {
                return;
            }
        }
        row.remove();
        this.refresh();
    }

    nextPosition(except) {
        let max = 0;
        this.listTarget.querySelectorAll('[data-collection-position]').forEach((input) => {
            if (input !== except) {
                max = Math.max(max, Number(input.value) || 0);
            }
        });

        return max + 1;
    }

    reveal(root) {
        root.querySelectorAll('[data-collection-js]').forEach((el) => el.classList.remove('hidden'));
    }

    refresh() {
        if (this.hasEmptyTarget) {
            this.emptyTarget.classList.toggle('hidden', this.itemTargets.length > 0);
        }
    }
}
