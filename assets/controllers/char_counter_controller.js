import { Controller } from '@hotwired/stimulus';

/* Live character counter for the task title (limit mirrors the validator). */
export default class extends Controller {
    static targets = ['input', 'count'];
    static values = { max: { type: Number, default: 80 } };

    connect() { this.update(); }

    update() {
        const length = this.inputTarget.value.length;
        this.countTarget.textContent = `${length} / ${this.maxValue}`;
        this.countTarget.style.color = length > this.maxValue ? 'var(--error)' : '';
    }
}
