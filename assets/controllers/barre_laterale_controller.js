import { Controller } from '@hotwired/stimulus';

/* Barre latérale de l'espace gestion, repliée sur tablette et mobile : ouverture par le bouton menu, fermeture par Échap ou le fond. */
export default class extends Controller {
    static targets = ['bouton'];

    basculer() {
        const ouverte = document.body.classList.toggle('side-open');
        this.boutonTarget.setAttribute('aria-expanded', String(ouverte));
    }

    fermer() {
        document.body.classList.remove('side-open');
        this.boutonTarget.setAttribute('aria-expanded', 'false');
    }

    fermerSurEchap(evenement) {
        if (evenement.key === 'Escape') {
            this.fermer();
        }
    }
}
