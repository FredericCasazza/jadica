# Tablée : maquette interactive

Prototype frontend autonome (HTML, CSS, JavaScript sans dépendance ni build) de la future interface de la plateforme de restauration collective. Il ne touche ni au backend Symfony ni à ses templates.

## Ouvrir la maquette

Ouvrir `index.html` dans un navigateur récent. L'écran de connexion propose deux comptes de démonstration : **Camille Laurent** (convive d'une caserne) et **Sophie Marchand** (gestionnaire). Toutes les données sont fictives et générées à chaque chargement, relativement à la date du jour.

## Écrans

| Espace | Route | Contenu |
| --- | --- | --- |
| Client | `#client-accueil` | Prochain repas, prochaine clôture, semaine en cours, derniers repas, informations |
| Client | `#client-menus` | Carte hebdomadaire (vue semaine), filtres service, signalement des allergènes du profil |
| Client | `#client-jour` | Composition du plateau par catégorie, suggestion du chef, quantités, retrait, remarque |
| Client | `#client-panier` | Panier → vérification → confirmation (bon de commande) |
| Client | `#client-commandes` | À venir / passées / annulées, détail avec suivi, modification et annulation |
| Client | `#client-compte` | Identité, établissement, préférences alimentaires, notifications |
| Gestion | `#gestion-accueil` | Volume de la semaine, commandes à valider, historique hebdomadaire, échéances, production du jour |
| Gestion | `#gestion-etablissements` | Liste filtrable, création d'établissement |
| Gestion | `#gestion-etablissement` | Vue d'ensemble, contrat, fonctionnement (jours, horaires, délai, capacité, retrait), utilisateurs |
| Gestion | `#gestion-menus` | Planning semaine × service par groupe, éditeur de menu, publication, duplication, fiches plats |
| Gestion | `#gestion-commandes` | Liste (filtres, validation en masse, export CSV), synthèse de production, journal des modifications |
| Gestion | `#gestion-utilisateurs` | Comptes, rôles, activation, invitation, matrice des permissions |

## Correspondance avec le modèle existant

- `Meal` : date, `Period` (Déjeuner / Dîner), établissements, `published`, plats par catégorie, plat du jour.
- `DishCategory` : Entrée, Plat, Accompagnement, Fromage ou laitage, Dessert, avec limite de choix par convive (`dishLimit`).
- `Period.bookTimeLimit` : délai de commande en heures avant le service, paramétré par établissement.
- `Order` : convive, établissement, plats choisis, `comment`, `validationDate` (statut « Validée » par la cuisine).
- Rôles : `ROLE_CLIENT`, `ROLE_CHIEF`, `ROLE_ADMIN`.

Ajouts proposés au modèle, visibles dans la maquette : tarif, capacité et modalités de retrait par établissement, nombre de plateaux par commande, informations contractuelles, allergènes et valeurs nutritionnelles des plats, préférences alimentaires du convive.

## Structure

- `css/app.css` : identité visuelle et composants (thème clair et sombre, responsive).
- `js/data.js` : données fictives (établissements, catalogue de plats, menus, commandes, utilisateurs).
- `js/ui.js` : formats, icônes, illustrations d'assiettes générées, dialogues, toasts, export CSV.
- `js/client.js`, `js/gestion.js` : écrans des deux espaces.
- `js/app.js` : routage par ancre, coquilles de navigation, connexion de démonstration.

Les illustrations d'assiettes remplacent les photographies culinaires en attendant les visuels réels.
