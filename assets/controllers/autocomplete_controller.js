import { Controller } from '@hotwired/stimulus';

/**
 * Клавиатурная навигация по подсказкам адреса.
 *
 * Подсказки приходят от сервера (LiveComponent), контроллер отвечает только
 * за стрелки, Enter, Escape и за перенос выбранного значения в поле.
 */
export default class extends Controller {
    static targets = ['input', 'list', 'option'];
    static values = { openClass: { type: String, default: 'block' } };

    connect() {
        this.index = -1;
    }

    next(event) {
        event.preventDefault();
        this.move(1);
    }

    previous(event) {
        event.preventDefault();
        this.move(-1);
    }

    move(delta) {
        const options = this.optionTargets;

        if (0 === options.length) {
            return;
        }

        options.forEach((option) => option.setAttribute('aria-selected', 'false'));
        this.index = (this.index + delta + options.length) % options.length;
        const active = options[this.index];
        active.setAttribute('aria-selected', 'true');
        active.scrollIntoView({ block: 'nearest' });
    }

    choose(event) {
        const option = event.currentTarget;
        this.inputTarget.value = option.dataset.value ?? option.textContent.trim();
        this.inputTarget.dispatchEvent(new Event('input', { bubbles: true }));
        this.listTarget.hidden = true;
        this.inputTarget.focus();
    }

    escape() {
        this.listTarget.hidden = true;
        this.inputTarget.focus();
    }
}