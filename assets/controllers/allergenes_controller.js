import { Controller } from '@hotwired/stimulus';

/*
 * Allergènes d'une fiche plat (F3.4) : « Aucun allergène majeur » et les allergènes s'excluent. Cocher un allergène
 * décoche « Aucun allergène majeur », cocher « Aucun allergène majeur » décoche les allergènes. Sans JavaScript, le
 * serveur refuse toujours une déclaration contradictoire (SaisiePlat).
 */
export default class extends Controller {
    static targets = ['allergene', 'aucun'];

    choisirAllergene(evenement) {
        if (evenement.target.checked) {
            this.aucunTarget.checked = false;
        }
    }

    choisirAucun() {
        if (this.aucunTarget.checked) {
            this.allergeneTargets.forEach((caseAllergene) => {
                caseAllergene.checked = false;
            });
        }
    }
}
