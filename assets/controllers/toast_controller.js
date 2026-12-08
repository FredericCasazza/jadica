import { Controller } from '@hotwired/stimulus';

/* Toast : se ferme seul après quelques secondes, ou avec son bouton. */
export default class extends Controller {
    static values = { duree: { type: Number, default: 4200 } };

    connect() {
        this.minuteur = setTimeout(() => this.fermer(), this.dureeValue);
    }

    disconnect() {
        clearTimeout(this.minuteur);
    }

    fermer() {
        clearTimeout(this.minuteur);
        this.element.classList.add('out');
        setTimeout(() => this.element.remove(), 300);
    }
}
