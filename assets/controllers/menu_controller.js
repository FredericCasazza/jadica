import { Controller } from '@hotwired/stimulus';

/*
 * Menu déroulant posé sous son bouton. L'ouverture, la fermeture (Échap, clic à l'extérieur)
 * et l'accessibilité viennent de l'attribut HTML popover ; ce contrôleur ne fait que le positionner.
 */
export default class extends Controller {
    static targets = ['bouton', 'menu'];

    connect() {
        this.positionner = this.positionner.bind(this);
        this.garderALEcran = this.garderALEcran.bind(this);
        this.menuTarget.addEventListener('beforetoggle', this.positionner);
        this.menuTarget.addEventListener('toggle', this.garderALEcran);
    }

    disconnect() {
        this.menuTarget.removeEventListener('beforetoggle', this.positionner);
        this.menuTarget.removeEventListener('toggle', this.garderALEcran);
    }

    // Un menu large (notifications) ouvert sous un bouton éloigné du bord droit déborderait à gauche sur mobile.
    garderALEcran(evenement) {
        if (evenement.newState !== 'open') {
            return;
        }
        const cadre = this.menuTarget.getBoundingClientRect();
        if (cadre.left < 12) {
            this.menuTarget.style.right = `${Math.max(12, document.documentElement.clientWidth - cadre.width - 12)}px`;
        }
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
