import { Controller } from '@hotwired/stimulus';

/**
 * Модальное окно.
 *
 * Размер окна задан компонентом и не меняется от содержимого: прокручивается
 * только внутренняя область (компонент `scroll-area`). Клавиатура работает
 * целиком: Escape закрывает, фокус переходит в окно и возвращается обратно,
 * Tab не выходит за пределы диалога.
 */
export default class extends Controller {
    static targets = ['dialog', 'close'];
    static values = { open: { type: Boolean, default: false } };

    connect() {
        this.previouslyFocused = null;
        this.onKeydown = this.onKeydown.bind(this);

        if (this.openValue) {
            this.open();
        }
    }

    disconnect() {
        document.removeEventListener('keydown', this.onKeydown);
    }

    open(event) {
        if (event) {
            event.preventDefault();
        }

        this.previouslyFocused = document.activeElement;
        this.element.hidden = false;
        this.dialogTarget.setAttribute('aria-hidden', 'false');
        document.addEventListener('keydown', this.onKeydown);
        (this.hasCloseTarget ? this.closeTarget : this.dialogTarget).focus();
    }

    close(event) {
        if (event) {
            event.preventDefault();
        }

        this.element.hidden = true;
        this.dialogTarget.setAttribute('aria-hidden', 'true');
        document.removeEventListener('keydown', this.onKeydown);

        if (this.previouslyFocused instanceof HTMLElement) {
            this.previouslyFocused.focus();
        }
    }

    onKeydown(event) {
        if (event.key === 'Escape') {
            this.close(event);

            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const focusable = this.dialogTarget.querySelectorAll(
            'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
        );

        if (0 === focusable.length) {
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }
}