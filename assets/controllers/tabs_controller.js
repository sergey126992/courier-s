import { Controller } from '@hotwired/stimulus';

/**
 * Вкладки: стрелки переключают панели, `aria-selected` отражает состояние.
 */
export default class extends Controller {
    static targets = ['tab', 'panel'];
    static values = { active: { type: String, default: '' } };

    connect() {
        this.select(this.activeValue || this.tabTargets[0]?.dataset.tab || '');
    }

    select(key) {
        this.tabTargets.forEach((tab) => {
            const selected = tab.dataset.tab === key;
            tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            tab.setAttribute('tabindex', selected ? '0' : '-1');
        });

        this.panelTargets.forEach((panel) => {
            panel.hidden = panel.dataset.tab !== key;
        });
    }

    choose(event) {
        event.preventDefault();
        this.select(event.currentTarget.dataset.tab);
        event.currentTarget.focus();
    }

    next(event) {
        event.preventDefault();
        this.shift(1);
    }

    previous(event) {
        event.preventDefault();
        this.shift(-1);
    }

    shift(delta) {
        const tabs = this.tabTargets;
        const current = tabs.findIndex((tab) => tab.getAttribute('aria-selected') === 'true');
        const next = tabs[(current + delta + tabs.length) % tabs.length];
        this.select(next.dataset.tab);
        next.focus();
    }
}