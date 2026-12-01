import { Controller } from '@hotwired/stimulus';

/**
 * Переключение темы.
 *
 * Тема — атрибут `data-theme` на <html>: CSS-токены определены для обеих тем,
 * поэтому переключение не требует перерисовки разметки. Выбор запоминается
 * в localStorage; при первом входе берётся настройка системы.
 */
export default class extends Controller {
    static targets = ['label'];
    static values = { storageKey: { type: String, default: 'courier-s.theme' } };

    connect() {
        this.apply(this.storedTheme() ?? this.systemTheme());
    }

    toggle() {
        const next = this.currentTheme() === 'dark' ? 'light' : 'dark';
        this.apply(next);
        window.localStorage.setItem(this.storageKeyValue, next);
    }

    apply(theme) {
        document.documentElement.dataset.theme = theme;
        this.element.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
        this.labelTargets.forEach((label) => {
            label.textContent = theme === 'dark'
                ? label.dataset.labelLight
                : label.dataset.labelDark;
        });
    }

    currentTheme() {
        return document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
    }

    storedTheme() {
        const stored = window.localStorage.getItem(this.storageKeyValue);

        return stored === 'dark' || stored === 'light' ? stored : null;
    }

    systemTheme() {
        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
}