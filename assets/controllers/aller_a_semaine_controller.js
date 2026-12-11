import { Controller } from '@hotwired/stimulus';

/*
 * « Aller à la semaine du… » (ajout à F4.5, composant AllerASemaine) : la semaine s'affiche dès qu'un jour est choisi,
 * sans bouton. Le bouton « Afficher » reste dans la page pour qui n'a pas JavaScript, et ce contrôleur le masque.
 *
 * Au clavier, le champ date change à chaque segment saisi (jour, mois, puis chiffre après chiffre pour l'année) : la page
 * n'est envoyée qu'une fois la saisie arrêtée un instant, et seulement pour une date complète et valide (année à quatre
 * chiffres, au moins le « min » du champ). Entrée envoie aussitôt, comme tout formulaire.
 */
export default class extends Controller {
    static targets = ['champ', 'bouton', 'aide'];
    static values = { delai: { type: Number, default: 700 } };

    connect() {
        this.boutonTarget.hidden = true;
        // L'aide ne vaut qu'avec l'affichage automatique : elle n'est reliée au champ qu'ici.
        this.aideTarget.hidden = false;
        this.champTarget.setAttribute('aria-describedby', this.aideTarget.id);
    }

    disconnect() {
        clearTimeout(this.minuteur);
    }

    choisir() {
        clearTimeout(this.minuteur);
        this.minuteur = setTimeout(() => this.afficher(), this.delaiValue);
    }

    afficher() {
        const champ = this.champTarget;
        if (/^[1-9]\d{3}-\d{2}-\d{2}$/.test(champ.value) && champ.checkValidity() && champ.value !== champ.defaultValue) {
            this.element.requestSubmit();
        }
    }
}
