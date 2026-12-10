import { Controller } from '@hotwired/stimulus';

/*
 * Réordonnancement d'une liste (F3.3, catégories de plats) : on saisit une ligne par sa poignée et on la glisse
 * (glisser-déposer HTML natif, à la souris) ; au dépôt, le formulaire est soumis avec le nouvel ordre (champs
 * « ordre[] » des lignes). Au clavier et sur mobile, les boutons « Monter » / « Descendre » des lignes soumettent le
 * même formulaire sans ce contrôleur ; au retour, le focus revient au bouton utilisé (retenu dans sessionStorage : une
 * ancre dans l'adresse empêcherait Turbo de réafficher la page).
 */
const CLE_FOCUS = 'reordonner-focus';

export default class extends Controller {
    static targets = ['ligne'];

    connect() {
        this.ligneGlissee = null;
        this.redonnerLeFocus();
    }

    /* La ligne ne devient glissable que saisie par sa poignée : le texte et les liens des lignes restent utilisables. */
    saisir(evenement) {
        const ligne = evenement.target.closest('tr');
        ligne.draggable = true;
        document.addEventListener('mouseup', () => { ligne.draggable = false; }, { once: true });
    }

    ligneTargetConnected(ligne) {
        ligne.addEventListener('dragstart', (evenement) => this.commencer(evenement, ligne));
        ligne.addEventListener('dragover', (evenement) => this.survoler(evenement, ligne));
        ligne.addEventListener('drop', (evenement) => evenement.preventDefault());
        ligne.addEventListener('dragend', () => this.terminer());
    }

    commencer(evenement, ligne) {
        this.ligneGlissee = ligne;
        this.ordreInitial = this.ordre();
        evenement.dataTransfer.effectAllowed = 'move';
        evenement.dataTransfer.setData('text/plain', '');
        ligne.classList.add('glissee');
    }

    survoler(evenement, ligne) {
        if (!this.ligneGlissee || ligne === this.ligneGlissee) {
            return;
        }
        evenement.preventDefault();
        const zone = ligne.getBoundingClientRect();
        const apres = evenement.clientY > zone.top + zone.height / 2;
        ligne.parentNode.insertBefore(this.ligneGlissee, apres ? ligne.nextSibling : ligne);
    }

    terminer() {
        if (!this.ligneGlissee) {
            return;
        }
        this.ligneGlissee.classList.remove('glissee');
        this.ligneGlissee.draggable = false;
        this.ligneGlissee = null;
        if (this.ordre() !== this.ordreInitial) {
            this.element.requestSubmit();
        }
    }

    ordre() {
        return this.ligneTargets.map((ligne) => ligne.querySelector('input[name="ordre[]"]').value).join(',');
    }

    /* Soumission par « Monter » ou « Descendre » : le bouton utilisé est retenu pour la page suivante. */
    memoriser(evenement) {
        if (evenement.submitter?.id) {
            sessionStorage.setItem(CLE_FOCUS, evenement.submitter.id);
        }
    }

    /* Focus sur le bouton utilisé, ou sur l'autre bouton de la ligne s'il est devenu inactif (bout de liste). */
    redonnerLeFocus() {
        const memorise = sessionStorage.getItem(CLE_FOCUS)?.match(/^deplacer-(\d+)-(monter|descendre)$/);
        sessionStorage.removeItem(CLE_FOCUS);
        if (!memorise) {
            return;
        }
        const autre = memorise[2] === 'monter' ? 'descendre' : 'monter';
        const bouton = [memorise[0], `deplacer-${memorise[1]}-${autre}`]
            .map((id) => document.getElementById(id))
            .find((candidat) => candidat && !candidat.disabled);
        bouton?.focus();
    }
}
