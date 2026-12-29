import { Controller } from '@hotwired/stimulus';

/*
 * Live search + status filter. Typing is debounced, then the plain GET form
 * is submitted into the #task-list Turbo Frame — the server re-renders the
 * list with Twig and Turbo swaps only that frame. Focus stays in the input
 * because the form lives outside the frame it updates.
 */
export default class extends Controller {
    static targets = ['input', 'status', 'chip'];

    queue() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.element.requestSubmit(), 250);
    }

    filter(event) {
        this.statusTarget.value = event.currentTarget.dataset.status;
        this.chipTargets.forEach((chip) => chip.classList.toggle('on', chip === event.currentTarget));
        this.element.requestSubmit();
    }

    disconnect() { clearTimeout(this.timer); }
}
