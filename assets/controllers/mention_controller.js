import { Controller } from '@hotwired/stimulus';

/*
 * Yorum kutusunda `@` ile kişi seçme. `@` ve ardından yazılan harflere göre aktif kullanıcılar
 * (ad soyad ya da kullanıcı adı) süzülür; ↑/↓ ile gezilir, Enter/Tab ile ya da dokunarak seçilir,
 * Esc kapatır. Seçince `@kullaniciadi ` yazılır. Kişi listesi sayfaya gömülü (data-mention-users-value).
 */
const MAX_ITEMS = 8;
const fold = (s) => s.toLocaleLowerCase('tr').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ı/g, 'i');

export default class extends Controller {
    static targets = ['input', 'list'];
    static values = { users: Array };

    connect() {
        this.matches = [];
        this.active = 0;
    }

    /** İmleçten geriye doğru `@` + kullanıcı adı karakterleri varsa sorguyu döndürür. */
    query() {
        const input = this.inputTarget;
        const before = input.value.slice(0, input.selectionStart);
        const m = before.match(/(^|[^\p{L}\p{N}._@-])@([\p{L}\p{N}._-]*)$/u);
        if (!m) return null;
        return { text: m[2], start: input.selectionStart - m[2].length - 1 };
    }

    update() {
        const q = this.query();
        if (!q) return this.close();

        const needle = fold(q.text);
        this.matches = this.usersValue
            .filter((u) => fold(u.u).startsWith(needle) || fold(u.n).split(/\s+/).some((w) => w.startsWith(needle)) || fold(u.n).startsWith(needle))
            .slice(0, MAX_ITEMS);
        if (this.matches.length === 0) return this.close();

        this.active = Math.min(this.active, this.matches.length - 1);
        this.render();
    }

    render() {
        this.listTarget.replaceChildren(...this.matches.map((u, i) => {
            const li = document.createElement('li');
            li.id = `${this.listTarget.id}-${i}`;
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', String(i === this.active));
            li.className = 'flex cursor-pointer items-baseline gap-2 px-3 py-2 ' + (i === this.active ? 'bg-brand-soft' : 'hover:bg-steel-100');
            const name = document.createElement('span');
            name.className = 'font-medium';
            name.textContent = u.n;
            const handle = document.createElement('span');
            handle.className = 'text-sm text-steel-500';
            handle.textContent = '@' + u.u;
            li.append(name, handle);
            // mousedown: textarea odağını kaybetmeden seç.
            li.addEventListener('mousedown', (e) => { e.preventDefault(); this.pick(u); });
            return li;
        }));
        this.listTarget.hidden = false;
        this.inputTarget.setAttribute('aria-expanded', 'true');
        this.inputTarget.setAttribute('aria-activedescendant', `${this.listTarget.id}-${this.active}`);
    }

    keydown(event) {
        if (this.listTarget.hidden) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            this.active = (this.active + step + this.matches.length) % this.matches.length;
            this.render();
        } else if (event.key === 'Enter' || event.key === 'Tab') {
            event.preventDefault();
            this.pick(this.matches[this.active]);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            this.close();
        }
    }

    pick(user) {
        const q = this.query();
        if (!q || !user) return this.close();
        const input = this.inputTarget;
        const insert = `@${user.u} `;
        input.setRangeText(insert, q.start, input.selectionStart, 'end');
        input.dispatchEvent(new Event('input', { bubbles: true }));
        this.close();
        input.focus();
    }

    closeSoon() {
        setTimeout(() => this.close(), 150);
    }

    close() {
        this.listTarget.hidden = true;
        this.listTarget.replaceChildren();
        this.inputTarget.setAttribute('aria-expanded', 'false');
        this.inputTarget.removeAttribute('aria-activedescendant');
        this.active = 0;
    }
}
