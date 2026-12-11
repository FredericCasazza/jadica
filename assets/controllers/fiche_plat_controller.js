import { Controller } from '@hotwired/stimulus';

/*
 * Fiche d'un plat dans un dialogue (menus du client, F4.2), repris pour le détail d'une commande (« Mes commandes »,
 * F4.5, trame « detail-commande »). Un lien vers la fiche, avec data-turbo-frame="fiche-plat",
 * ouvre le dialogue : Turbo charge la fiche dans la trame (un squelette s'affiche en attendant), puis le titre reçoit le
 * focus. Sans JavaScript, le lien ouvre la fiche seule. Échap, le bouton « Fermer » ou un clic sur le fond ferment le
 * dialogue ; le focus revient alors au plat.
 */
export default class extends Controller {
    static targets = ['dialogue', 'cadre', 'chargement'];

    ouvrir(evenement) {
        this.declencheur = evenement.currentTarget;
        // Sans « src », Turbo recharge la trame même si l'on rouvre le même plat.
        this.cadreTarget.removeAttribute('src');
        this.cadreTarget.replaceChildren(this.chargementTarget.content.cloneNode(true));
        this.dialogueTarget.showModal();
    }

    fermer() {
        this.dialogueTarget.close();
    }

    dialogueTargetConnected(dialogue) {
        dialogue.addEventListener('click', (evenement) => {
            if (evenement.target === dialogue) {
                dialogue.close();
            }
        });
        dialogue.addEventListener('close', () => this.declencheur?.focus());
    }

    cadreTargetConnected(cadre) {
        cadre.addEventListener('turbo:frame-load', () => {
            const titre = cadre.querySelector('h1, h2');
            if (titre) {
                titre.setAttribute('tabindex', '-1');
                titre.focus();
            }
        });
    }
}
