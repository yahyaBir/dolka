import { Controller } from '@hotwired/stimulus';
import Sortable from 'sortablejs';

/*
 * Kanban panosu: kart başka sütuna bırakılınca o statünün işlemi sunucuya gönderilir
 * (normal form gönderimi, Turbo ile; sunucu panoya geri yönlendirir ve mesajı gösterir).
 *
 * - Kart yalnızca data-targets içindeki sütunlara bırakılabilir; diğer sütunlar soluklaşır.
 * - Sebep gerektiren işlemlerde (Beklet, Geri gönder, Yeniden aç) önce pencere açılır;
 *   vazgeçilirse kart eski yerine döner.
 * - Telefonda sayfa kaydırması bozulmasın diye sürükleme kısa basılı tutunca başlar.
 */
export default class extends Controller {
    static targets = ['list', 'column', 'dialog', 'dialogTitle', 'dialogSubject', 'note'];

    connect() {
        this.sortables = this.listTargets.map((list) => Sortable.create(list, {
            group: { name: 'board', pull: true, put: (to, from, dragged) => this.canDrop(dragged, to.el) },
            sort: false,
            draggable: '.board-card--movable',
            forceFallback: true,
            fallbackOnBody: true,
            delay: 180,
            delayOnTouchOnly: true,
            ghostClass: 'board-card--ghost',
            dragClass: 'board-card--drag',
            onStart: (event) => this.highlight(event.item),
            onEnd: (event) => this.dropped(event),
        }));
    }

    disconnect() {
        this.sortables?.forEach((s) => s.destroy());
        this.clearHighlight();
    }

    targetsOf(card) {
        try {
            return JSON.parse(card.dataset.targets || '{}');
        } catch {
            return {};
        }
    }

    canDrop(card, list) {
        return list.dataset.status in this.targetsOf(card);
    }

    highlight(card) {
        const targets = this.targetsOf(card);
        this.columnTargets.forEach((column) => {
            const status = column.dataset.status;
            if (status === card.closest('[data-status]').dataset.status) return;
            column.classList.add(status in targets ? 'board__column--allowed' : 'board__column--blocked');
        });
    }

    clearHighlight() {
        this.columnTargets.forEach((c) => c.classList.remove('board__column--allowed', 'board__column--blocked'));
    }

    dropped(event) {
        this.clearHighlight();
        if (event.from === event.to) return;

        const card = event.item;
        const target = this.targetsOf(card)[event.to.dataset.status];
        this.pending = { card, from: event.from, oldIndex: event.oldIndex, target };
        this.updateCounts();

        // Sortable kartı yolda geçtiği izinli sütuna da koyabilir; yalnızca bırakılan yerdeki sütun geçerlidir.
        if (!target || this.columnUnderPointer(event.originalEvent) !== event.to.dataset.status) {
            this.revert();
            return;
        }
        if (target.screen) {
            // İşlem bir ekranda tamamlanır (malzemeli onay): kartı yerine koyup o ekrana git.
            this.revert();
            window.Turbo ? window.Turbo.visit(target.url) : (window.location.href = target.url);
            return;
        }
        if (target.note) {
            this.askNote(card, target);
            return;
        }
        this.submit(target, '');
    }

    columnUnderPointer(originalEvent) {
        const point = originalEvent?.changedTouches?.[0] ?? originalEvent;
        if (point?.clientX === undefined) return null;
        const element = document.elementFromPoint(point.clientX, point.clientY);
        return element?.closest('[data-board-target="column"]')?.dataset.status ?? null;
    }

    askNote(card, target) {
        this.dialogTitleTarget.textContent = target.label;
        this.dialogSubjectTarget.textContent = card.dataset.title;
        this.noteTarget.value = '';
        this.dialogTarget.showModal();
        this.noteTarget.focus();
        this.dialogTarget.addEventListener('cancel', this.onDialogCancel ??= () => this.revert(), { once: true });
    }

    confirmNote(event) {
        const note = this.noteTarget.value.trim();
        if (note === '') {
            event.preventDefault();
            this.noteTarget.reportValidity();
            return;
        }
        this.dialogTarget.removeEventListener('cancel', this.onDialogCancel);
        this.submit(this.pending.target, note);
    }

    cancelNote() {
        this.dialogTarget.removeEventListener('cancel', this.onDialogCancel);
        this.dialogTarget.close();
        this.revert();
    }

    revert() {
        if (!this.pending) return;
        const { card, from, oldIndex } = this.pending;
        from.insertBefore(card, from.children[oldIndex] ?? null);
        this.pending = null;
        this.updateCounts();
    }

    submit(target, note) {
        const { card } = this.pending;
        card.classList.add('board-card--pending');

        const form = document.createElement('form');
        form.method = 'post';
        form.action = target.url;
        form.hidden = true;
        for (const [name, value] of Object.entries({ _token: card.dataset.token, note })) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.append(input);
        }
        document.body.append(form);
        form.requestSubmit();
    }

    updateCounts() {
        this.columnTargets.forEach((column) => {
            const count = column.querySelector('[data-count]');
            if (count) count.textContent = column.querySelectorAll('[data-card]').length;
        });
    }
}
