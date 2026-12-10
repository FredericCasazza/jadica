import { Controller } from '@hotwired/stimulus';

/*
 * Illustration d'une fiche plat (demande du responsable du projet, revue de F3.5).
 *
 * - En quittant le champ Intitulé, le serveur propose une forme d'après l'intitulé (SuggestionIllustration). Elle
 *   n'est appliquée que si la forme est encore « Assiette neutre » ou a elle-même été proposée : un choix fait à la
 *   main n'est jamais remplacé. Un même intitulé n'est proposé qu'une fois. À la création, un intitulé pré-rempli
 *   (repris de la recherche de la composition d'un repas, F3.8) est proposé dès qu'on quitte le champ, même sans
 *   le modifier ; sur une fiche existante, seulement après une modification.
 * - Quand la forme change (proposée ou choisie), ses couleurs (attribut data-couleurs de l'option) remplacent les
 *   trois couleurs, tant qu'aucune couleur n'a été retouchée à la main.
 *
 * Sans JavaScript, rien n'est proposé : la fiche garde l'assiette neutre et ses couleurs.
 */
export default class extends Controller {
    static targets = ['libelle', 'forme', 'couleur'];
    static values = { url: String, nouvelle: Boolean };

    connect() {
        this.formeProposee = false;
        const libelle = this.libelleTarget.value.trim();
        this.dernierLibelle = this.nouvelleValue && libelle !== '' ? null : libelle;
        // Fiche existante : des couleurs qui ne sont ni celles de sa forme ni celles par défaut ont été choisies.
        const actuelles = this.couleurTargets.map((champ) => champ.value.toUpperCase()).join();
        this.couleursRetouchees = ![this.couleursDeLaForme(), this.couleursNeutres()].some((couleurs) => couleurs.join() === actuelles);
    }

    disconnect() {
        this.requete?.abort();
    }

    async proposer() {
        const libelle = this.libelleTarget.value.trim();
        if (libelle === this.dernierLibelle) {
            return;
        }
        this.dernierLibelle = libelle;
        if (this.formeTarget.value !== '' && !this.formeProposee) {
            return;
        }

        this.requete?.abort();
        this.requete = new AbortController();
        let forme;
        try {
            const adresse = `${this.urlValue}?${new URLSearchParams({ libelle })}`;
            const reponse = await fetch(adresse, { headers: { Accept: 'application/json' }, signal: this.requete.signal });
            if (!reponse.ok) {
                return;
            }
            ({ forme } = await reponse.json());
        } catch {
            return; // Requête abandonnée ou réseau indisponible : la forme reste celle choisie.
        }

        // Un choix fait à la main pendant la requête l'emporte.
        if (this.formeTarget.value !== '' && !this.formeProposee) {
            return;
        }
        this.formeTarget.value = forme ?? '';
        this.formeProposee = forme !== null;
        this.appliquerCouleurs();
    }

    choisirForme() {
        this.formeProposee = false;
        const libelle = this.libelleTarget.value.trim();
        this.dernierLibelle = this.nouvelleValue && libelle !== '' ? null : libelle;
        this.appliquerCouleurs();
    }

    retoucherCouleur() {
        this.couleursRetouchees = true;
    }

    appliquerCouleurs() {
        if (this.couleursRetouchees) {
            return;
        }
        const couleurs = this.formeTarget.value === '' ? this.couleursNeutres() : this.couleursDeLaForme();
        this.couleurTargets.forEach((champ, rang) => {
            champ.value = couleurs[rang].toLowerCase();
        });
    }

    couleursDeLaForme() {
        const option = this.formeTarget.selectedOptions[0];

        return option?.dataset.couleurs ? JSON.parse(option.dataset.couleurs) : this.couleursNeutres();
    }

    couleursNeutres() {
        return JSON.parse(this.formeTarget.dataset.couleurs);
    }
}
