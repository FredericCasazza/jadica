import { Controller } from '@hotwired/stimulus';

/* Dialogue modal natif (<dialog>) : ouverture, fermeture ; Échap et le focus sont gérés par le navigateur. */
export default class extends Controller {
    static targets = ['dialogue'];

    ouvrir(evenement) {
        evenement.preventDefault();
        this.dialogueTarget.showModal();
    }

    fermer() {
        this.dialogueTarget.close();
    }

    /* Un clic sur le fond (hors de la boîte) ferme le dialogue. */
    dialogueTargetConnected(dialogue) {
        dialogue.addEventListener('click', (evenement) => {
            if (evenement.target === dialogue) {
                dialogue.close();
            }
        });
    }
}
