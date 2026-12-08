import { Controller } from '@hotwired/stimulus';

/*
 * Menu déroulant posé sous son bouton. L'ouverture, la fermeture (Échap, clic à l'extérieur)
 * et l'accessibilité viennent de l'attribut HTML popover ; ce contrôleur ne fait que le positionner.
 */
export default class extends Controller {
    static targets = ['bouton', 'menu'];

    connect() {
        this.positionner = this.positionner.bind(this);
        this.menuTarget.addEventListener('beforetoggle', this.positionner);
    }

    disconnect() {
        this.menuTarget.removeEventListener('beforetoggle', this.positionner);
    }

    positionner(evenement) {
        if (evenement.newState !== 'open') {
            return;
        }
        const cadre = this.boutonTarget.getBoundingClientRect();
        this.menuTarget.style.top = `${cadre.bottom + 8}px`;
        this.menuTarget.style.right = `${Math.max(12, document.documentElement.clientWidth - cadre.right)}px`;
    }
}
