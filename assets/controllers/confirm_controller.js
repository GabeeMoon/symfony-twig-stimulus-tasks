import { Controller } from '@hotwired/stimulus';

/* Ask before a destructive submit; everything else stays server-side. */
export default class extends Controller {
    static values = { message: { type: String, default: 'Are you sure?' } };

    check(event) {
        if (!window.confirm(this.messageValue)) {
            event.preventDefault();
        }
    }
}
