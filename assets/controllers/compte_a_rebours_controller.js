import { Controller } from '@hotwired/stimulus';

/*
 * Compte à rebours (F4.1) : met à jour le texte chaque seconde, sans recharger la page, jusqu'à la date « fin ».
 * Mêmes formats et même calcul que le composant CompteARebours (PHP) ; à zéro, affiche le format « clos » et s'arrête.
 */
export default class extends Controller {
    static values = { fin: String, formats: Object };

    connect() {
        this.fin = new Date(this.finValue).getTime();
        this.actualiser();
        this.minuteur = setInterval(() => this.actualiser(), 1000);
    }

    disconnect() {
        clearInterval(this.minuteur);
    }

    actualiser() {
        const secondes = Math.floor((this.fin - Date.now()) / 1000);
        this.element.textContent = this.formater(secondes);
        if (secondes <= 0) {
            clearInterval(this.minuteur);
        }
    }

    formater(secondes) {
        const f = this.formatsValue;
        if (secondes <= 0) {
            return f.clos;
        }
        const format = secondes < 3600 ? f.minutes : secondes < 86400 ? f.heures : f.jours;
        const heures = Math.floor(secondes / 3600);

        return format
            .replace('%j%', String(Math.floor(secondes / 86400)))
            .replace('%h%', String(secondes < 86400 ? heures : heures % 24))
            .replace('%m%', String(Math.floor((secondes % 3600) / 60)))
            .replace('%s%', String(secondes % 60));
    }
}
