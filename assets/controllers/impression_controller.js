import { Controller } from '@hotwired/stimulus';

/* Impression (F5.3) : ouvre l'impression du navigateur ; la mise en page est dans la feuille @media print. */
export default class extends Controller {
    imprimer() {
        window.print();
    }
}
