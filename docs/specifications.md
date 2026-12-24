# 2CA : spécifications de développement

Ce document réunit tout ce qu'il faut savoir pour développer la nouvelle application 2CA, fonctionnalité par fonctionnalité. Les fonctionnalités sont listées dans l'ordre où elles doivent être développées : chacune ne dépend que de celles qui la précèdent.

Sources : étude du code de l'ancienne application (dépôt `2ca`), cahier des charges de la refonte, maquette interactive « Tablée » (dossier `docs/maquette` de ce dépôt).

---

## 0. À lire en premier : votre rôle et la passation

### Qui vous êtes

Vous êtes un **développeur senior PHP / Symfony**, avec au moins cinq ans d'expérience sur des applications métier en production. Vous maîtrisez :

- **Symfony 7** : sécurité (firewalls, Voters, UserChecker), formulaires, Workflow, Mailer, RateLimiter, console, AssetMapper, Symfony UX (Stimulus, Turbo, Live Components) ;
- **Doctrine ORM 3** : mapping par attributs, migrations, requêtes DQL et QueryBuilder optimisées, sans N+1 ;
- **PHP 8.4** moderne et typé strictement : enums, readonly, attributs ;
- **les tests** : PHPUnit, tests fonctionnels avec le client HTTP de Symfony, Foundry ; vous écrivez les tests en même temps que le code ;
- **l'analyse statique** (PHPStan niveau 8) et un style de code rigoureux ;
- **l'intégration HTML / CSS natif** fidèle à une maquette, responsive et accessible (RGAA / WCAG AA), sans framework CSS ;
- **MySQL** et le déploiement sur un hébergement mutualisé (SSH, sans Docker ni worker).

Vous travaillez seul sur une fonctionnalité, en relais : un développeur vous a précédé, un autre prendra la suite. Ce document est votre seule source de vérité. Vous écrivez en français tout ce qui relève du métier (§3).

### Ce que vous devez faire, dans cet ordre

1. **Lire** l'état d'avancement ci-dessous, puis les sections 1 à 11 si vous ne les connaissez pas.
2. **Faire la revue critique de la dernière fonctionnalité terminée** (indiquée ci-dessous). Ne présumez pas que le travail du développeur précédent est correct : relisez-le comme un relecteur exigeant qui doit l'accepter ou le refuser.
   - Lancer `docker compose up -d`, puis `docker compose exec php composer qualite` : tout doit passer.
   - **Ce qu'il fallait faire** : chaque élément de la description et chaque critère d'acceptation de la fonctionnalité (§12) est réalisé, ainsi que les règles RG concernées et la définition de « terminé » (§11). Vérifier à la main dans le navigateur, pas seulement par les tests. Rien n'est fait en dehors du périmètre.
   - **Comment il fallait le faire** : relire tout le code ajouté ou modifié (`git show` / `git diff` du commit de la fonctionnalité) au regard des conventions (§3) et des bonnes pratiques Symfony : logique métier hors des contrôleurs (services, entités, Workflow), droits vérifiés par des Voters, validation par contraintes, pas de requête N+1, pas de duplication, nommage clair, pas de code mort ni de solution de contournement, sécurité (CSRF, échappement, contrôle d'accès, données exposées), accessibilité et fidélité à la maquette pour les écrans.
   - **Les tests** : ils couvrent chaque critère d'acceptation et chaque règle RG concernée, le cas nominal **et** les cas limites et d'erreur (données invalides, valeurs aux bornes, dates limites dépassées, utilisateur anonyme, rôle insuffisant, ressource d'un autre établissement ou d'un autre utilisateur, ressource inexistante). Chaque test vérifie réellement un résultat (pas seulement un code HTTP 200). Pour juger de la couverture : `docker compose exec -e XDEBUG_MODE=coverage php bin/phpunit --coverage-text`, en regardant les classes de la fonctionnalité (une ligne couverte n'est pas pour autant testée : vérifier aussi les assertions).
   - **Présenter la revue au responsable du projet** : ce qui est conforme, les défauts trouvés (avec leur gravité), les tests manquants, les améliorations proposées.
   - **Corriger avant toute autre chose** les défauts et ajouter les tests manquants. Une refonte qui dépasse la correction d'un défaut (changement de conception, de modèle de données) est d'abord soumise au responsable du projet.
   - Consigner la revue et les corrections dans le journal de passation (§14) et les committer (`Revue de F<numéro> : <résumé des corrections>`).
3. **Analyser la fonctionnalité suivante** (indiquée ci-dessous), **et elle seule** :
   - **demander d'abord l'accord du responsable du projet**, avec exactement cette phrase : « Puis-je démarrer l'analyse de la fonctionnalité F<numéro> : <titre> ? », et attendre un oui explicite ;
   - relire ses dépendances, ses règles RG et ses critères, repérer les fichiers à créer ou modifier (entités, migrations, contrôleurs, formulaires, Voters, gabarits, tests) ;
   - si une question n'est pas tranchée par ce document, ne pas inventer : la poser au responsable du projet, ou à défaut l'ajouter aux points ouverts (§13) et proposer l'option la plus simple et réversible ;
   - présenter l'analyse au responsable du projet : ce qui sera fait, les fichiers concernés, les questions éventuelles.
4. **Développer la fonctionnalité**, une fois l'analyse présentée :
   - **demander l'accord du responsable du projet**, avec exactement cette phrase : « Puis-je démarrer le développement de la fonctionnalité F<numéro> : <titre> ? », et attendre un oui explicite ;
   - développer en respectant l'analyse validée, les règles RG, les critères d'acceptation et la définition de « terminé » (§11) ;
   - tout écart à l'analyse validée est signalé au responsable du projet avant d'être fait.
5. **Passer la main**, une fois la fonctionnalité terminée :
   - dans §12, passer son statut de ⬜ à ✅ ;
   - mettre à jour l'état d'avancement ci-dessous (dernière terminée, suivante à réaliser) ;
   - ajouter une entrée au journal de passation (§14) ;
   - committer sur la branche `develop` avec le message `F<numéro> : <titre de la fonctionnalité>`, documentation comprise.

Ne commencez jamais une fonctionnalité si la revue de la précédente n'est pas faite et ses défauts corrigés. N'enchaînez jamais l'analyse et le développement sans les deux accords : le responsable du projet doit toujours savoir ce que vous faites et où vous en êtes. Prévenez-le aussi à la fin de chaque étape (revue présentée, corrections faites, analyse présentée, développement terminé, main passée). Ne modifiez pas le périmètre (§1) ni les décisions de ce document sans accord du responsable du projet.

### État d'avancement

| | Fonctionnalité |
| --- | --- |
| Dernière fonctionnalité terminée, **à vérifier** | **F3.10** : Duplication des menus d'une plage de dates, ajoutée au §12 le 2026-12-22 à la demande du responsable du projet. **La revue de F3.9** (Plats par défaut d'une catégorie) **reste aussi à faire** : le responsable du projet a demandé de développer F3.10 sans l'attendre |
| En cours | **F6.6** : Recette complète et bascule, **préparée** (guide `docs/bascule.md`, redirections des anciennes adresses, page de maintenance, répétition locale) ; reste ⬜ jusqu'à la recette et la bascule sur OVH (décision 1 de F6.6) |
| Fonctionnalité suivante, **à réaliser** | Aucune dans le dépôt : toutes les fonctionnalités du §12 sont développées. Restent, sur le serveur et par le responsable du projet : installer la recette (F0.6), la recette complète puis la bascule (F6.6, `docs/bascule.md`) |
| Déplacée | **F1.6** : Import des données, déplacée en **F6.5** par le responsable du projet (à développer sur le schéma définitif) ; la bascule devient F6.6 (numéros décalés le 2026-12-13 par l'insertion de la purge des comptes inactifs en F6.4). |
| En attente | **F0.6** : Déploiement et recette. Développée et revue ; l'installation de la recette sur le serveur OVH est reportée par le responsable du projet (voir F0.6 et §14). |

---

## Sommaire

0. [À lire en premier : votre rôle et la passation](#0-à-lire-en-premier--votre-rôle-et-la-passation)
1. [Contexte](#1-contexte)
2. [Stack et environnement](#2-stack-et-environnement)
3. [Conventions](#3-conventions)
4. [Identité visuelle](#4-identité-visuelle)
5. [Rôles et permissions](#5-rôles-et-permissions)
6. [Modèle de données](#6-modèle-de-données)
7. [Règles métier](#7-règles-métier)
8. [Cycle de vie d'une commande](#8-cycle-de-vie-dune-commande)
9. [E-mails et notifications](#9-e-mails-et-notifications)
10. [Défauts de l'ancienne application à ne pas reproduire](#10-défauts-de-lancienne-application-à-ne-pas-reproduire)
11. [Définition de « terminé »](#11-définition-de-terminé)
12. [Fonctionnalités, dans l'ordre de développement](#12-fonctionnalités-dans-lordre-de-développement)
13. [Points ouverts](#13-points-ouverts)
14. [Journal de passation](#14-journal-de-passation)

---

## 1. Contexte

2CA est l'outil de réservation de repas d'une entreprise de restauration collective. Il sert principalement des casernes de sapeurs-pompiers.

- Un **client** (convive) est rattaché à un **établissement**. Il compose son repas en choisissant des plats, puis valide sa commande avant une heure limite.
- Un **chef cuisinier** consulte les commandes et prépare la production.
- Un **administrateur** gère les menus, le catalogue de plats, les établissements, les périodes et les utilisateurs.

L'ancienne application (Symfony 4.4, PHP 7.2, 2019-2020) est remplacée par une réécriture complète. Toutes ses données sont reprises (voir F6.5). Elle reste en production, sans nouvelle fonctionnalité, jusqu'à la bascule (F6.6).

**Hors périmètre** : paiement en ligne, prix et facturation, application mobile native, plusieurs plateaux par commande, mode de retrait (sur place ou à emporter), capacité par service, fiche établissement étendue (contrat, contact, horaires propres), validation des commandes par la cuisine.

---

## 2. Stack et environnement

| Domaine | Choix |
| --- | --- |
| Back-end | Symfony 7.4 LTS, PHP 8.4, Doctrine ORM 3, attributs PHP, `declare(strict_types=1)` partout |
| Front-end | Twig, Symfony UX (Stimulus, Turbo), AssetMapper. Aucun build Node, aucun Sass ni Tailwind. |
| CSS | CSS natif : variables, `light-dark()`, imbrication |
| Bibliothèques JS | Versionnées dans `assets/vendor/` (pas de téléchargement sur le serveur) |
| Base de données | MySQL 8.0 (version à confirmer sur l'hébergement OVH) |
| E-mails | Symfony Mailer, envoi **synchrone** (pas de worker permanent possible chez OVH) |
| Tâches planifiées | Commandes console lancées par les tâches planifiées (cron) OVH |
| Anti-robot | Champ pot de miel + RateLimiter. Pas de reCAPTCHA. |
| Tests | PHPUnit 12, Foundry (fabriques), DAMA DoctrineTestBundle |
| Qualité | PHPStan niveau 8 (extensions Symfony et Doctrine), PHP-CS-Fixer (`@Symfony`, `@Symfony:risky`) |
| Branches | `develop` reçoit le travail courant, un commit par fonctionnalité ; `main` ne reçoit que ce qui part en production, par fusion de `develop` décidée par le responsable du projet |
| CI | GitHub Actions : style, analyse, tests, sur chaque push et chaque pull request |
| Production | Hébergement web mutualisé OVH (offre Pro ou Performance, accès SSH), Apache, racine sur `public/` |
| Recette | Sous-domaine du même hébergement (par exemple `recette.2ca-sdis.com`), avec sa propre base |

### Environnement local

```powershell
docker compose up -d
```

| Service | Adresse |
| --- | --- |
| Application | http://localhost:8000 |
| Mailpit (e-mails de test) | http://localhost:8025 |
| MySQL | `localhost:3306`, base `jadica`, utilisateur `jadica` |

Dans le conteneur, `vendor/` et `var/` sont des volumes Docker, hors du partage de fichiers avec Windows (trop lent). Au premier démarrage, le conteneur lance lui-même `composer install` : l'application répond une fois l'installation finie (`docker compose logs -f php`). Le dossier `vendor/` du poste Windows ne sert plus qu'à l'éditeur ; après un `composer require` dans le conteneur, lancer aussi `composer install` sur le poste pour que l'éditeur voie la nouvelle dépendance.

Les commandes PHP s'exécutent dans le conteneur :

```powershell
docker compose exec php composer qualite
```

| Commande Composer | Rôle |
| --- | --- |
| `composer style` | Vérifie le style (sans modifier) |
| `composer style-corriger` | Corrige le style |
| `composer analyse` | PHPStan |
| `composer tests` | PHPUnit |
| `composer qualite` | Les trois à la suite |

---

## 3. Conventions

**Principe** : tout le vocabulaire métier est en français (entités, propriétés, méthodes, variables, services, routes, URL, tables, colonnes, messages). Les conventions de Symfony restent en anglais.

| Élément | Règle | Exemple |
| --- | --- | --- |
| Dossiers et suffixes Symfony | Inchangés | `src/Controller/RepasController.php`, `src/Repository/RepasRepository.php`, `src/Entity/Repas.php`, `src/Form/RepasType.php`, `src/Security/Voter/CommandeVoter.php`, `src/Command/PurgerCommandesCommand.php`, `tests/Factory/RepasFactory.php` |
| Méthodes et interfaces imposées | Inchangées | `getRoles()`, `getUserIdentifier()`, `voteOnAttribute()`, `findBy()` |
| Accesseurs | Préfixes `get`, `set`, `is`, `has` + nom français | `getNom()`, `isPublie()` |
| Méthodes métier | Français, camelCase | `trouverRepasReservables()`, `valider()` |
| Classes métier | Français, PascalCase, sans accents | `CategoriePlat`, `DemandeClient` |
| Tables et colonnes | snake_case, sans accents | `categorie_plat`, `date_limite` |
| URL | minuscules, sans accents, tirets | `/mot-de-passe-oublie` |
| Noms de routes | snake_case | `client_menus`, `gestion_repas_modifier` |
| Rôles | Préfixe `ROLE_` imposé, suite en français | `ROLE_CLIENT`, `ROLE_CHEF`, `ROLE_ADMIN` |
| Blocs Twig de base | Noms standards | `title`, `stylesheets`, `javascripts`, `body` |
| Textes affichés | Fichiers de traduction `fr` | `translations/messages.fr.yaml` |
| Énumérations | Enum PHP adossée à une chaîne | `enum StatutCommande: string` |

**Architecture**

- Contrôleurs fins : ils lisent la requête, appellent un service, rendent une réponse.
- Logique métier dans des services (`src/Service/…`), testés unitairement.
- Droits d'accès dans des Voters, un par ressource. Jamais de test de rôle dans un contrôleur ou un template, sauf `is_granted()`.
- Transactions explicites dans les services (pas de transaction ouverte autour de chaque requête).
- Pas de requête N+1 : jointures et `addSelect` dans les repositories pour les listes.

---

## 4. Identité visuelle

La référence est la maquette « Tablée », rangée dans `docs/maquette` (voir son `README.md`). Ses scripts ne fonctionnent pas en ouvrant `index.html` directement (`file://`) : la servir avec `docker run --rm -p 8090:80 -v ./docs/maquette:/usr/share/nginx/html:ro nginx:alpine`, puis ouvrir http://localhost:8090. Elle sert de référence et n'est jamais chargée par l'application. Elle est reproduite fidèlement, sous le nom **2CA**, sans les fonctionnalités hors périmètre (prix, plateaux multiples, retrait, validation par la cuisine).

| Élément | Référence |
| --- | --- |
| Intention | Une maison de restauration, pas un logiciel de gestion : menus mis en page comme une carte imprimée, production comme un bon de cuisine |
| Couleurs | Variables de `docs/maquette/css/app.css` (`--bg`, `--paper`, `--ink`, `--terra`, `--ochre`, `--ok`, `--red`…), thème clair et sombre avec `light-dark()`. Renommer `--green` (qui contient en fait du terracotta) en `--accent`. |
| Typographie | Fraunces (titres, chiffres) et Instrument Sans (interface), **hébergées dans `assets/fonts/`**, jamais chargées depuis Google Fonts |
| Illustrations | Photo du plat ; sans photo, l'assiette 2CA (`public/images/assiettes/neutre.webp`, commande `jadica:illustration:importer`), la même pour tous les plats (le dessin SVG, les formes et les couleurs ont été abandonnés le 13 décembre 2026, migration `Version20261213180000`) |
| Espace client | Barre de navigation en haut sur ordinateur, barre d'onglets en bas sur mobile ; contenu aéré |
| Espace gestion | Barre latérale, tableaux denses, tableau de bord chiffré |
| Accessibilité | RGAA / WCAG 2.1 niveau AA : contrastes, focus visible, libellés de formulaires, navigation au clavier |

Correspondance des écrans de la maquette :

| Écran maquette | Fonctionnalité |
| --- | --- |
| Connexion | F0.3, F2.3 |
| `#client-accueil` | F4.1 |
| `#client-menus` | F4.2 |
| `#client-jour` | F4.3 |
| `#client-panier` | F4.4 |
| `#client-commandes` | F4.5, F4.6 |
| `#client-compte` | F2.7 |
| `#gestion-accueil` | F5.4 |
| `#gestion-etablissements` | F3.1 |
| `#gestion-menus` (planning et éditeur de menu) | F3.5 à F3.8 |
| `#gestion-menus` (fiches plats) | F3.4 |
| `#gestion-commandes` | F5.1, F5.2, F5.3 |
| `#gestion-utilisateurs` | F2.5, F2.8 |

---

## 5. Rôles et permissions

Hiérarchie : `ROLE_ADMIN` ⊃ `ROLE_CHEF` ⊃ `ROLE_CLIENT` ⊃ `ROLE_UTILISATEUR`. Tout compte a `ROLE_UTILISATEUR`.

| Rôle | Description |
| --- | --- |
| Utilisateur (`ROLE_UTILISATEUR`) | Compte créé, pas encore client. Gère son compte, attend le traitement de sa demande. |
| Client (`ROLE_CLIENT`) | Rattaché à un établissement. Consulte les menus, compose et valide ses commandes. |
| Chef cuisinier (`ROLE_CHEF`) | Accède à l'espace gestion en lecture : commandes, production, tableau de bord. |
| Administrateur (`ROLE_ADMIN`) | Gère tout. |

| Action | Utilisateur | Client | Chef | Admin |
| --- | --- | --- | --- | --- |
| Gérer son compte, ses préférences, supprimer son compte | Oui | Oui | Oui | Oui |
| Consulter les menus de son établissement | Non | Oui | Oui | Oui |
| Composer, valider, modifier, annuler sa commande (avant la date limite) | Non | Oui | Oui | Oui |
| Accéder à l'espace gestion | Non | Non | Oui | Oui |
| Voir toutes les commandes, la synthèse de production, imprimer et exporter | Non | Non | Oui | Oui |
| Voir le tableau de bord | Non | Non | Oui | Oui |
| Gérer établissements, périodes, catégories, plats, repas, planning | Non | Non | Non | Oui |
| Traiter les demandes client, inviter, gérer les utilisateurs | Non | Non | Non | Oui |

Un client **sans établissement** ou **désactivé** ne peut rien réserver. Un compte désactivé ne peut pas se connecter.

La matrice de la maquette (`#gestion-utilisateurs`) donnait au chef davantage de droits : le tableau ci-dessus fait foi (décision de F2.8 : le chef reste en lecture seule). La page « Utilisateurs » affiche ce tableau pour information.

Voters à créer :

| Voter | Attributs |
| --- | --- |
| `CommandeVoter` | `COMMANDE_VOIR`, `COMMANDE_MODIFIER`, `COMMANDE_VALIDER`, `COMMANDE_ANNULER` |
| `RepasVoter` | `REPAS_CONSULTER` (l'utilisateur est-il un client validé : actif, rôle client, établissement actif ?), `REPAS_RESERVER` (le repas est-il réservable par cet utilisateur ?) |
| `GestionVoter` | `GESTION_ACCES`, `GESTION_CATALOGUE`, `GESTION_UTILISATEURS` (`GESTION_PARAMETRES` retiré en F6.1 : plus de paramètres modifiables) |
| `NotificationVoter` | `NOTIFICATION_GERER` (seul le destinataire ouvre, marque comme lue ou supprime sa notification ; ajouté en F2.2) |

---

## 6. Modèle de données

Toutes les entités ont un `id` entier auto-incrémenté.

### Utilisateur (`utilisateur`)

| Propriété | Type | Contraintes |
| --- | --- | --- |
| email | string(180) | unique, e-mail valide, stocké en minuscules |
| nom, prenom | string(60) | obligatoires |
| roles | json | liste de rôles ; `ROLE_UTILISATEUR` toujours ajouté |
| motDePasse | string | hash (algorithme `auto`) |
| etablissement | ManyToOne Etablissement | facultatif |
| actif | bool | défaut vrai |
| regime | enum `Regime` | `aucun`, `vegetarien`, `sans_porc`, `sans_gluten` ; défaut `aucun` |
| allergenesASignaler | ManyToMany Allergene | facultatif |
| notificationsActivees | json | liste de types de notification (voir §9) |
| jetonReinitialisation | string(64), nullable | haché en base, unique |
| dateExpirationJeton | datetime_immutable, nullable | |
| dateCreation | datetime_immutable | |
| derniereConnexion | datetime_immutable, nullable | |
| dateAvertissementInactivite | datetime_immutable, nullable | envoi de l'e-mail qui annonce la suppression d'un compte inactif (F6.4) ; vidée à la connexion suivante |

### Etablissement (`etablissement`)

| Propriété | Type | Contraintes |
| --- | --- | --- |
| libelle | string(255) | obligatoire, unique |
| actif | bool | défaut vrai |

### DemandeClient (`demande_client`)

| Propriété | Type | Contraintes |
| --- | --- | --- |
| utilisateur | ManyToOne Utilisateur | obligatoire |
| etablissement | ManyToOne Etablissement | obligatoire |
| statut | enum `StatutDemande` | `en_attente`, `acceptee`, `refusee` |
| motifRefus | text, nullable | |
| dateCreation | datetime_immutable | |
| dateTraitement | datetime_immutable, nullable | |
| traiteePar | ManyToOne Utilisateur, nullable | |

### Invitation (`invitation`)

| Propriété | Type | Contraintes |
| --- | --- | --- |
| email | string(180) | obligatoire |
| prenom, nom | string(60) | obligatoires |
| etablissement | ManyToOne Etablissement, nullable | obligatoire si rôle client |
| role | string | `ROLE_CLIENT`, `ROLE_CHEF` ou `ROLE_ADMIN` |
| jeton | string(64) | haché en base, unique |
| dateExpiration | datetime_immutable | création + 7 jours |
| dateUtilisation | datetime_immutable, nullable | |
| creePar | ManyToOne Utilisateur, nullable | vidé si l'administrateur est supprimé ; l'invitation est conservée |
| dateCreation | datetime_immutable | |

### Periode (`periode`)

| Propriété | Type | Contraintes |
| --- | --- | --- |
| libelle | string(25) | obligatoire (« Déjeuner », « Dîner ») |
| heureDebut | time_immutable | obligatoire |
| delaiReservation | int | en heures, ≥ 0 |
| position | int | ordre d'affichage |
| actif | bool | défaut vrai |

### CategoriePlat (`categorie_plat`)

| Propriété | Type | Contraintes |
| --- | --- | --- |
| libelle | string(35) | obligatoire |
| position | int | ordre d'affichage |
| limiteChoix | int | nombre de plats maximum par commande ; 0 = illimité |
| obligatoire | bool | au moins un plat requis pour valider |
| actif | bool | défaut vrai |

### Allergene (`allergene`)

Référentiel fixe des 14 allergènes réglementaires, chargé par migration : gluten, crustacés, œufs, poisson, arachides, soja, lait, fruits à coque, céleri, moutarde, sésame, sulfites, lupin, mollusques.

| Propriété | Type | Contraintes |
| --- | --- | --- |
| code | string(20) | unique (`gluten`, `fruits_coque`…) |
| libelle | string(40) | |

### Plat (`plat`) : référentiel réutilisable

| Propriété | Type | Contraintes |
| --- | --- | --- |
| libelle | string(255) | obligatoire |
| categorie | ManyToOne CategoriePlat | obligatoire |
| description | text, nullable | |
| allergenes | ManyToMany Allergene | |
| labels | json | liste de valeurs de l'enum `LabelPlat` : `vegetarien`, `bio`, `local`, `maison`, `peche_durable` |
| calories, proteines, glucides, lipides, sel | int / decimal, nullables | valeurs nutritionnelles par portion |
| photo | string, nullable | nom du fichier ; nul = assiette 2CA par défaut |
| actif | bool | un plat inactif n'est plus proposable dans un nouveau repas |
| parDefaut | bool | défaut faux ; plat par défaut de sa catégorie, proposé d'office dans chaque nouveau repas (F3.9) ; perdu au changement de catégorie |

### Repas (`repas`)

| Propriété | Type | Contraintes |
| --- | --- | --- |
| date | date_immutable | obligatoire |
| periode | ManyToOne Periode | obligatoire |
| etablissements | ManyToMany Etablissement | au moins un |
| dateLimite | datetime_immutable | calculée (RG-1), modifiable |
| publie | bool | défaut faux |
| platsProposes | OneToMany PlatRepas | |
| dateCreation, dateModification | datetime_immutable | |

Unicité : un seul repas par date, période et établissement (contrôle applicatif à la création et à la modification).

### PlatRepas (`plat_repas`) : un plat proposé dans un repas

| Propriété | Type | Contraintes |
| --- | --- | --- |
| repas | ManyToOne Repas | obligatoire |
| plat | ManyToOne Plat | obligatoire |
| position | int | ordre dans la catégorie |
| platDuJour | bool | un seul par repas |
| suggestionChef | bool | fait partie de la composition suggérée |

Unicité : (`repas`, `plat`).

### Commande (`commande`)

| Propriété | Type | Contraintes |
| --- | --- | --- |
| utilisateur | ManyToOne Utilisateur | obligatoire |
| repas | ManyToOne Repas | obligatoire |
| etablissement | ManyToOne Etablissement | copié de l'utilisateur à la création (RG-6) |
| statut | enum `StatutCommande` | `brouillon`, `validee`, `annulee` |
| platsChoisis | ManyToMany PlatRepas | |
| remarque | string(140), nullable | remarque pour la cuisine |
| dateCreation, dateModification | datetime_immutable | |
| dateValidation, dateAnnulation | datetime_immutable, nullables | |

Unicité : (`utilisateur`, `repas`), contrainte en base.

### Notification (`notification`)

| Propriété | Type | Contraintes |
| --- | --- | --- |
| destinataire | ManyToOne Utilisateur | obligatoire ; une ligne par destinataire |
| type | enum `TypeNotification` | voir §9 |
| message | string(255) | |
| lien | string(255), nullable | URL interne |
| dateCreation | datetime_immutable | |
| lue | bool | défaut faux |

### Paramètres : aucun en base

Décision de F6.1 (responsable du projet) : il n'y a pas de paramètres modifiables. La table `parametre` de F1.5 est supprimée. La session expire après 30 minutes d'inactivité (`ExpirationSessionSubscriber::DUREE_INACTIVITE`) ; la durée de conservation des commandes (RG-18) est une valeur fixe de configuration : 90 jours, paramètre `duree_conservation_commandes` de `config/services.yaml` (décision de F6.2).

Les secrets (SMTP, clés) ne sont **jamais** en base : variables d'environnement (`.env.local` sur le serveur).

---

## 7. Règles métier

Chaque règle est couverte par au moins un test unitaire. Les références RG sont à citer dans les tests et les commits.

| Réf. | Règle |
| --- | --- |
| RG-1 | La date limite d'un repas = date du repas + heure de début de la période − délai de réservation (en heures). Le délai se compte en heures d'horloge, à l'heure de Paris : un repas à 12 h avec 24 h de délai ferme la veille à 12 h, même la nuit d'un changement d'heure. Elle est calculée à la création, recalculée si la date ou la période changent, et peut être modifiée à la main par un administrateur. |
| RG-2 | Un repas est créé non publié. Seuls les repas publiés sont visibles des clients. |
| RG-3 | Un repas est réservable par un utilisateur si : il est publié, sa date limite n'est pas atteinte, il est proposé à l'établissement de l'utilisateur, et l'utilisateur est actif, a le rôle client et un établissement. |
| RG-4 | Le client voit les repas publiés de son établissement dans une vue semaine, de la semaine en cours aux semaines suivantes, avec un bandeau de jours qui distingue les jours où des repas sont proposés. |
| RG-5 | Un utilisateur a au plus une commande par repas (contrainte unique en base). |
| RG-6 | L'établissement d'une commande est celui de l'utilisateur au moment où la commande est créée. |
| RG-7 | Le nombre de plats d'une même catégorie dans une commande ne dépasse pas la limite de la catégorie (0 = illimité). |
| RG-8 | Une commande ne peut être validée que si chaque catégorie obligatoire a au moins un plat. |
| RG-9 | Une commande (brouillon ou validée) peut être modifiée ou annulée tant que la date limite du repas n'est pas atteinte. Après, elle est figée. |
| RG-10 | Seul le propriétaire d'une commande peut la modifier, la valider ou l'annuler. Chefs et administrateurs peuvent la consulter. |
| RG-11 | La synthèse de production, son impression et ses exports (CSV, PDF) ne prennent que les commandes **validées**. Un brouillon non validé à la date limite n'est pas servi. L'export CSV de la liste des commandes reprend la liste affichée, tous statuts selon le filtre, avec une colonne Statut (décision de F5.3). |
| RG-12 | La duplication d'un repas (d'une semaine ou d'une plage de dates) copie les plats proposés (avec plat du jour et suggestion) et les établissements vers une nouvelle date. Le nouveau repas n'est pas publié, sa date limite est recalculée (RG-1), il n'a aucune commande. |
| RG-13 | Un repas qui a des commandes validées ne peut pas être supprimé : on le dépublie. Un plat proposé déjà choisi dans une commande validée ne peut pas être retiré du repas. |
| RG-14 | Un utilisateur a au plus une demande client en attente. Une demande reste en attente jusqu'à ce qu'un administrateur l'accepte ou la refuse. |
| RG-15 | Accepter une demande donne le rôle client et l'établissement demandé à l'utilisateur. |
| RG-16 | Un lien de réinitialisation de mot de passe est valable 2 jours et ne sert qu'une fois. |
| RG-17 | Une invitation est valable 7 jours et ne sert qu'une fois. |
| RG-18 | Les commandes dont le repas est plus ancien que la durée de conservation (90 jours) sont supprimées par la purge, ainsi que les notifications plus anciennes que cette durée (décision de F6.2) ; 0 = jamais. |
| RG-19 | Seuls les établissements, périodes et catégories actifs sont proposés dans les formulaires et les écrans clients. Les catégories s'affichent dans l'ordre de leur position. |
| RG-20 | Un plat qui contient un allergène signalé dans le profil de l'utilisateur est mis en évidence (avertissement), sans être bloqué. |
| RG-21 | Un repas a au plus un plat du jour. |
| RG-22 | Le rôle `ROLE_UTILISATEUR` est toujours présent dans les rôles d'un compte. |
| RG-23 | Un compte désactivé ne peut plus se connecter ; ses commandes sont conservées. |

---

## 8. Cycle de vie d'une commande

```
            ajout du 1er plat                confirmation du panier
  (aucune) ──────────────────► brouillon ─────────────────────────► validée
                                  │  ▲                                  │
                  modification ───┘  └── modification (avant limite) ───┘
                                  │                                     │
                                  └──────── annulation (avant limite) ──┴──► annulée
                                  ▲                                            │
                                  └────────── reprise (avant limite) ──────────┘
```

- Le **panier** (bouton « Ma commande ») regroupe les brouillons du client. Confirmer le panier valide toutes les commandes qu'il contient.
- Modifier une commande validée la laisse validée (pas de retour en brouillon) ; elle doit toujours respecter RG-7 et RG-8.
- Une commande sans aucun plat ne peut pas être validée. Les catégories obligatoires de RG-8 sont celles, actives, des plats proposés dans le repas.
- Une commande annulée reste visible dans l'onglet « Annulées » de « Mes commandes ». Comme un utilisateur n'a qu'une commande par repas (RG-5), recommander le même repas avant la date limite repasse la commande annulée en brouillon, vidée de ses plats, sans date de validation ni d'annulation (transition `reprendre`).
- À la date limite, plus aucune transition n'est possible.

Utiliser le composant Symfony Workflow (`state_machine`) pour porter ces transitions et leurs gardes.

---

## 9. E-mails et notifications

### E-mails (envoi synchrone, modèles Twig responsives, sujet préfixé « [2CA] »)

| Déclencheur | Destinataire | Contenu |
| --- | --- | --- |
| Mot de passe oublié | L'utilisateur | Lien de réinitialisation, valable 2 jours |
| Invitation | La personne invitée | Lien d'activation, valable 7 jours |
| Demande client acceptée | L'utilisateur | Établissement, lien vers les menus |
| Demande client refusée | L'utilisateur | Motif éventuel |
| Commande(s) validée(s) | Le client | Récapitulatif : repas, date, période, plats, remarque, date limite de modification |
| Compte inactif (F6.4) | L'utilisateur, une fois | Suppression annoncée à partir de la date d'échéance (préavis de 30 jours), lien vers la connexion pour conserver le compte |
| Compte inactif supprimé (F6.4) | L'utilisateur | Confirmation de la suppression du compte et de ses commandes |

### Notifications internes (cloche dans l'en-tête)

| Type (`TypeNotification`) | Destinataires | Message |
| --- | --- | --- |
| `nouvelle_inscription` | Administrateurs | « Prénom Nom s'est inscrit » + lien vers l'utilisateur |
| `nouvelle_demande` | Administrateurs | « Prénom Nom demande à rejoindre Établissement » + lien vers la demande |
| `commande_validee` | Administrateurs et chefs | « Prénom Nom a validé sa commande du date période » + lien |
| `commande_annulee` | Administrateurs et chefs | Idem pour une annulation |

Chaque chef et chaque administrateur choisit dans son compte les types qu'il reçoit (`Utilisateur.notificationsActivees`). Par défaut, tous les types sont activés.

---

## 10. Défauts de l'ancienne application à ne pas reproduire

| Réf. | Défaut | Corrigé par |
| --- | --- | --- |
| D-1 | Ajout ou retrait de plats possible sur une commande déjà validée, après la date limite | RG-9, `CommandeVoter` (F4.3) |
| D-2 | Réservation possible d'un repas d'un autre établissement, ou d'un plat masqué | RG-3, `RepasVoter` (F4.3) |
| D-3 | Suppression d'une commande après la date limite | RG-9 (F4.6) |
| D-4 | Secrets SMTP et reCAPTCHA en clair en base, `.env` avec secrets versionné | Variables d'environnement (F0.6) |
| D-5 | La duplication de repas recopie les liens entre plats et commandes | RG-12 (F3.8), nettoyage à l'import (F6.5) |
| D-6 | Date, période et établissements d'un repas non modifiables après création | F3.7 |
| D-7 | Demande client jamais supprimée ni refusable | F2.6 |
| D-8 | Requêtes N+1, purge qui charge toutes les commandes en mémoire | Repositories (§3), F6.2 |
| D-9 | Routes avec fautes, champ inutilisé, Guard obsolète | Socle neuf |
| D-10 | Transaction ouverte autour de chaque requête | Transactions dans les services (§3) |

---

## 11. Définition de « terminé »

Une fonctionnalité est terminée quand :

- [ ] tous ses critères d'acceptation sont vérifiés ;
- [ ] ses règles RG ont des tests unitaires, ses parcours des tests fonctionnels ;
- [ ] `composer qualite` passe en local et la CI est verte ;
- [ ] l'écran correspond à la maquette, sur ordinateur et sur mobile, en thème clair et sombre ;
- [ ] les textes sont en français, dans les fichiers de traduction ;
- [ ] les migrations Doctrine sont versionnées et passent sur une base vide ;
- [ ] la fonctionnalité est déployée et vérifiée en recette (à partir de F0.6, une fois la recette en place) ;
- [ ] son statut, l'état d'avancement (§0) et le journal de passation (§14) sont à jour, et le tout est commité.

---

## 12. Fonctionnalités, dans l'ordre de développement

Statut : ✅ fait · ⬜ à faire.

Chaque fonctionnalité indique : ce qu'elle dépend, qui l'utilise, les URL, l'écran de la maquette, ce qu'elle fait, ses règles et ses critères d'acceptation.

### Lot L0 : socle technique

#### F0.1 ✅ Environnement de développement

- **Contenu** : `compose.yaml` (PHP 8.4 + Apache, MySQL 8.0, Mailpit), `docker/php/Dockerfile`, `docker/mysql/init.sql` (droits sur la base de test).
- **Critères** : `docker compose up -d` démarre l'application sur http://localhost:8000.

#### F0.2 ✅ Qualité et intégration continue

- **Contenu** : PHPStan niveau 8, PHP-CS-Fixer, PHPUnit 12, Foundry, scripts Composer (§2), workflow `.github/workflows/qualite.yaml`.
- **Critères** : `composer qualite` passe ; la CI s'exécute sur chaque push.

#### F0.3 ✅ Connexion et déconnexion

- **Dépend de** : F0.1
- **URL** : `/connexion`, `/deconnexion`
- **Fait** : entité `Utilisateur` minimale, `form_login` (champs `email` et `mot_de_passe`), CSRF, 5 tentatives par minute (`login_throttling`), messages d'erreur en français, re-hash automatique des anciens mots de passe (`UtilisateurRepository::upgradePassword`), commande `jadica:utilisateur:creer`, tests fonctionnels.
- **Préfixe des commandes** : `jadica` est gardé (décision de F6.6). La charte est appliquée depuis F0.4.

#### F0.4 ✅ Charte graphique et gabarits

- **Dépend de** : F0.3
- **Écran maquette** : toutes ; `docs/maquette/css/app.css`, `docs/maquette/js/ui.js`, `docs/maquette/js/app.js`
- **Description** : transposer l'identité de la maquette en CSS natif dans `assets/styles/`, découpé par fichiers (`variables.css`, `base.css`, `composants/*.css`, `espaces/client.css`, `espaces/gestion.css`).
- **À livrer** :
  - Variables de couleurs (thème clair et sombre), typographie, espacements, rayons, ombres.
  - Polices Fraunces et Instrument Sans en `woff2` dans `assets/fonts/`, déclarées par `@font-face`.
  - Composants Twig (`templates/composants/`) : bouton, lien, puce (`chip`), étiquette de label, champ de formulaire, case à cocher, interrupteur, alerte, message flash en toast, dialogue de confirmation, état vide, squelette de chargement, pagination.
  - Thème de formulaires Symfony (`form_themes`) aux couleurs de la maquette.
  - Illustrations d'assiettes SVG (port de `ui.js`) en composant Twig.
  - Gabarit **client** : en-tête (logo 2CA, navigation, établissement, cloche, panier, avatar), barre d'onglets en bas sur mobile.
  - Gabarit **gestion** : barre latérale (Pilotage, Activité, Référentiels), en-tête avec date, bloc utilisateur et lien vers l'espace client.
  - Page de connexion au style de la maquette, avec le nom 2CA.
- **Critères** :
  - [x] Aucune requête vers un domaine externe au chargement d'une page.
  - [x] Le thème suit la préférence du système (clair / sombre).
  - [x] La page de connexion correspond à la maquette sur ordinateur et mobile.
  - [x] Navigation au clavier possible, focus visible.

#### F0.5 ✅ Pages d'erreur

- **Dépend de** : F0.4
- **Description** : pages 403, 404 et 500 en français, au style de la charte (`templates/bundles/TwigBundle/Exception/`).
- **Critères** : [x] chaque page propose un retour à l'accueil ; [x] aucune trace technique n'est affichée en production.

#### F0.6 ⬜ Déploiement et recette

- **Dépend de** : F0.4
- **Description** :
  - Script `bin/deployer` (shell) exécuté en SSH : récupérer le code, `composer install --no-dev --optimize-autoloader`, `php bin/console asset-map:compile`, `php bin/console doctrine:migrations:migrate -n`, `php bin/console cache:clear`.
  - Fichier `.ovhconfig` : PHP 8.4, environnement de production.
  - `public/.htaccess` (symfony/apache-pack).
  - Sur le serveur : `.env.local` avec `APP_ENV=prod`, `APP_SECRET`, `DATABASE_URL`, `MAILER_DSN` (jamais versionné).
  - Sous-domaine de recette pointé sur `public/`, base de recette dédiée.
- **Critères** : [ ] la recette affiche la page de connexion (vérifié en répétition locale, reste à faire sur le serveur OVH) ; [x] un second déploiement sans changement ne casse rien (répétition locale) ; [x] la procédure est décrite dans `docs/deploiement.md`.
- **Fait** : `bin/deployer`, `.ovhconfig`, `docs/deploiement.md`, journaux de production dans `var/log/`, contrôle « production » dans la CI, répétition locale du déploiement (voir §14).
- **Reste à faire** : préparer l'hébergement OVH (base, multisite sur `recette/public`, SSL), faire le premier déploiement de la recette en suivant `docs/deploiement.md`, puis cocher le premier critère et passer le statut à ✅. Reporté par le responsable du projet ; les fonctionnalités suivantes peuvent avancer en attendant.

### Lot L1 : données

#### F1.1 ✅ Établissements, périodes et catégories : entités

- **Dépend de** : F0.3
- **Description** : entités `Etablissement`, `Periode`, `CategoriePlat` (§6), repositories, migrations, fabriques Foundry.
- **Critères** : [x] migrations sur base vide OK ; [x] fabriques utilisables dans les tests.

#### F1.2 ✅ Allergènes et plats : entités

- **Dépend de** : F1.1
- **Description** : entité `Allergene` + migration qui insère les 14 allergènes ; enum `LabelPlat` ; entité `Plat` (§6).
- **Critères** : [x] les 14 allergènes sont présents après migration ; [x] un plat accepte plusieurs allergènes et labels.

#### F1.3 ✅ Repas et plats proposés : entités

- **Dépend de** : F1.2
- **Description** : entités `Repas` et `PlatRepas` (§6) ; service `CalculateurDateLimite` (RG-1).
- **Critères** : [x] RG-1 testée (y compris changement d'heure été/hiver, fuseau Europe/Paris) ; [x] RG-21 garantie.

#### F1.4 ✅ Commandes : entité et cycle de vie

- **Dépend de** : F1.3
- **Description** : entité `Commande`, enum `StatutCommande`, workflow `commande` (§8) avec gardes RG-7, RG-8, RG-9.
- **Critères** : [x] contrainte unique (utilisateur, repas) ; [x] chaque transition et chaque garde testées.
- **Fait aussi** : propriété `Utilisateur.etablissement`, avancée de F1.5 pour RG-6.

#### F1.5 ✅ Utilisateur complet, demandes, invitations, notifications, paramètres

- **Dépend de** : F1.4
- **Description** : compléter `Utilisateur` (§6 ; `etablissement` existe depuis F1.4) ; entités `DemandeClient`, `Invitation`, `Notification`, `Parametre` ; enums `Regime`, `StatutDemande`, `TypeNotification`.
- **Critères** : [x] migrations OK ; [x] la ligne unique de `Parametre` est créée par migration avec les valeurs par défaut (entité et table supprimées en F6.1).

#### F1.6 Import des données : déplacée en F6.5

Décision du responsable du projet (2026-12-09) : l'import est développé une fois toutes les autres fonctionnalités terminées, sur le schéma définitif. Voir F6.5.

### Lot L2 : comptes et accès

#### F2.1 ✅ Voters et contrôle d'accès

- **Dépend de** : F1.5
- **Description** : `GestionVoter`, `RepasVoter` (RG-3), `CommandeVoter` (RG-9, RG-10) (§5) ; règles `access_control` : `/gestion` réservé à `ROLE_CHEF` ; un client non validé est redirigé vers « Mon compte » avec l'état de sa demande.
- **Critères** : [x] chaque attribut de chaque Voter testé pour chaque rôle ; [x] un compte désactivé ne peut pas se connecter (RG-23, `UserChecker`) ; [x] `Utilisateur.derniereConnexion` est mise à jour à chaque connexion réussie (décision de F1.5).
- **Fait aussi** (validé à l'analyse) : page « Mon compte » minimale (`/mon-compte` : identité, établissement, état de la demande), que F2.7 complète ; attribut `REPAS_CONSULTER` (client validé) ; un compte désactivé pendant sa session est déconnecté à sa requête suivante.

#### F2.2 ✅ Notifications internes

- **Dépend de** : F2.1
- **URL** : `/notifications`
- **Description** : service `Notificateur` qui crée une notification par destinataire selon ses préférences ; cloche dans l'en-tête avec le nombre de non lues ; page de liste ; marquer comme lue (au clic), tout marquer comme lu, supprimer.
- **Critères** : [x] un utilisateur ne voit que ses notifications ; [x] un type désactivé dans les préférences n'est pas créé.
- **Fait aussi** (validé à l'analyse) : cloche affichée à tous les utilisateurs, dans l'en-tête client et dans l'en-tête gestion ; page `/notifications` dans la mise en page gestion pour les chefs et les administrateurs, client pour les autres ; `NotificationVoter` (§5) ; pagination de 20 notifications ; date courte (« 9 déc. à 14 h 05 »).

#### F2.3 ✅ Inscription

- **Dépend de** : F2.2
- **URL** : `/inscription`
- **Écran maquette** : connexion, lien « Demander un accès à votre établissement »
- **Description** : formulaire prénom, nom, e-mail, mot de passe (deux fois, 8 caractères minimum), établissement (actifs), case de consentement. Crée l'utilisateur (`ROLE_UTILISATEUR`) et une `DemandeClient` en attente, connecte l'utilisateur, l'envoie sur « Mon compte ».
- **Règles** : RG-14, RG-22 ; notification `nouvelle_inscription` et `nouvelle_demande` aux administrateurs.
- **Protection** : champ pot de miel invisible ; limite de 5 inscriptions par heure et par adresse IP (RateLimiter).
- **Critères** : [x] e-mail déjà utilisé refusé avec un message clair ; [x] pot de miel rempli = refus silencieux ; [x] limite atteinte = message d'attente.
- **Fait aussi** (validé à l'analyse) : lien « Demander un accès » sur la page de connexion ; texte du consentement provisoire, en attendant le lien vers les mentions légales (F6.3) ; un robot pris par le pot de miel est renvoyé sur la connexion, sans message ; seules les inscriptions abouties comptent dans la limite ; les notifications pointent déjà vers `/gestion/utilisateurs/{id}` (F2.8) et `/gestion/demandes` (F2.6).

#### F2.4 ✅ Mot de passe oublié

- **Dépend de** : F2.3
- **URL** : `/mot-de-passe-oublie`, `/mot-de-passe-oublie/{jeton}`
- **Description** : saisie de l'e-mail ; message identique que le compte existe ou non ; e-mail avec lien (RG-16) ; formulaire de nouveau mot de passe ; connexion automatique après changement.
- **Protection** : pot de miel ; 3 demandes par heure et par adresse e-mail.
- **Critères** : [x] jeton expiré ou déjà utilisé refusé ; [x] le jeton est stocké haché ; [x] e-mail visible dans Mailpit.
- **Fait aussi** (validé à l'analyse) : expéditeur des e-mails dans la variable d'environnement `MAILER_EXPEDITEUR`, jamais en base (D-4) ; limite appliquée à toute adresse, inscrite ou non, avec un message d'attente ; pot de miel rempli = réponse habituelle sans envoi ; compte désactivé = réponse habituelle sans envoi, et lien déjà envoyé refusé ; utilisateur connecté renvoyé vers l'accueil ; en-tête `Referrer-Policy: no-referrer` sur la page du lien ; liens « Mot de passe oublié ? » sur la connexion et sous une adresse déjà inscrite.

#### F2.5 ✅ Invitations

- **Dépend de** : F2.4
- **URL** : `/gestion/utilisateurs/inviter`, `/invitation/{jeton}`
- **Écran maquette** : `#gestion-utilisateurs`, bouton « Inviter »
- **Description** : l'administrateur saisit prénom, nom, e-mail, rôle et établissement ; e-mail d'invitation (RG-17). La personne invitée choisit son mot de passe et son compte est créé directement avec le rôle et l'établissement prévus.
- **Critères** : [x] e-mail déjà inscrit refusé ; [x] invitation expirée ou utilisée refusée ; [x] renvoyer une invitation en crée une nouvelle et invalide l'ancienne.
- **Fait aussi** (validé à l'analyse) : page `/gestion/utilisateurs/inviter` (entrée « Utilisateurs » de la barre latérale, administrateurs seulement) avec la liste des invitations en attente et un bouton « Renvoyer », en attendant la liste des utilisateurs (F2.8) ; une nouvelle invitation (ou un renvoi) fait expirer à l'instant les précédentes de la même adresse (`Invitation::remplacer()`, sans migration) ; établissement obligatoire pour un client, facultatif pour un chef ou un administrateur ; à l'activation, même case de consentement que l'inscription, puis connexion automatique et accueil ; adresse inscrite entre-temps refusée, renvoi vers la connexion.

#### F2.6 ✅ Traitement des demandes client

- **Dépend de** : F2.5
- **URL** : `/gestion/demandes`
- **Description** : liste des demandes en attente (utilisateur, établissement demandé, date) ; accepter (RG-15) ou refuser avec un motif facultatif ; e-mail dans les deux cas. Historique des demandes traitées.
- **Critères** : [x] une demande traitée ne peut plus l'être une seconde fois ; [x] après acceptation, l'utilisateur accède aux menus à sa prochaine requête.
- **Décision** (responsable du projet, analyse de F2.6) : la session est mise à jour avec les nouveaux rôles (option B). Un rôle gagné laisse la session ouverte et prend effet à la requête suivante ; un rôle retiré ou un compte désactivé ferment toujours la session.
- **Fait aussi** (validé à l'analyse) : entrée « Demandes » (groupe « Référentiels ») avec le nombre de demandes en attente, administrateurs seulement ; confirmation avant d'accepter ou de refuser ; motif de refus limité à 500 caractères ; acceptation impossible si l'établissement demandé a été désactivé (la demande peut alors être refusée) ; historique paginé (20 par page) ; e-mail d'acceptation avec un lien vers l'accueil (les menus arrivent en F4.2).

#### F2.7 ✅ Mon compte

- **Dépend de** : F2.6
- **URL** : `/mon-compte`
- **Écran maquette** : `#client-compte`
- **Description** :
  - Identité : prénom, nom, e-mail ; établissement affiché (non modifiable par le client).
  - État de la demande client si l'utilisateur n'est pas encore client (affiché depuis F2.1) ; possibilité de refaire une demande après un refus.
  - Mot de passe : ancien + nouveau.
  - Préférences alimentaires : régime, allergies à signaler (14 cases).
  - Notifications (chefs et administrateurs) : types reçus.
  - Suppression du compte, après confirmation par mot de passe : supprime le compte et ses commandes.
- **Critères** : [x] changer d'e-mail vérifie l'unicité ; [x] les préférences d'allergies sont utilisées par F4.2 et F4.3 (`Utilisateur::getAllergenesSignalesDans()`, RG-20, prête et testée : F4.2 et F4.3 doivent l'appeler).
- **Décisions** (responsable du projet, analyse de F2.7) : changer d'adresse e-mail demande le mot de passe actuel, sans lien de confirmation ; le dernier administrateur actif ne peut pas supprimer son compte ; une nouvelle demande est possible dès que l'utilisateur n'a pas accès aux menus et n'a aucune demande en attente (après un refus, mais aussi sans demande) ; 5 erreurs par minute au plus sur le mot de passe actuel, par compte.
- **Fait aussi** (validé à l'analyse) : un formulaire « Profil » comme la maquette (identité, préférences alimentaires, notifications ; « Enregistrer » et « Annuler les changements »), puis des formulaires séparés pour la nouvelle demande, le mot de passe et la suppression (fenêtre de confirmation) ; notifications proposées selon les rôles (chef : commandes ; administrateur : tous les types), les autres types gardant leur réglage ; la session reste ouverte après un changement d'adresse ou de mot de passe, les autres sessions sont fermées ; un lien de réinitialisation en cours ne sert plus après un changement de mot de passe. Non repris de la maquette : téléphone, « Demander un changement » d'établissement, notifications client par e-mail ou SMS (point ouvert fermé).

#### F2.8 ✅ Gestion des utilisateurs

- **Dépend de** : F2.7
- **URL** : `/gestion/utilisateurs`, `/gestion/utilisateurs/{id}`
- **Écran maquette** : `#gestion-utilisateurs`
- **Description** : liste paginée et filtrable (nom ou e-mail, rôle, établissement, actif) ; fiche : prénom, nom, e-mail, rôle, établissement, actif ; suppression après confirmation ; matrice des permissions affichée pour information (§5).
- **Critères** : [x] un administrateur ne peut pas se retirer son propre rôle administrateur ni se désactiver ; [x] liste sans requête N+1.
- **Décisions** (validées à l'analyse) : le chef garde l'espace gestion en lecture seule, sans accès aux utilisateurs (§5) ; seule la fiche se modifie, sans action groupée ni changement de mot de passe ; donner l'accès aux menus (rôle client ou plus avec un établissement) accepte d'office la demande en attente du compte, sans e-mail ; 20 comptes par page.
- **Fait aussi** : le rôle se choisit dans une liste (« Sans accès », Client, Chef cuisinier, Administrateur ; `RoleUtilisateur`), seul le plus haut est enregistré ; filtres dans l'URL, gardés par la pagination ; un établissement désactivé n'est pas proposé, sauf celui du compte (RG-19) ; l'administrateur qui change sa propre adresse reste connecté ; l'entrée « Utilisateurs » de la barre latérale mène à la liste, d'où « Inviter un utilisateur » mène à F2.5 ; le lien de la notification `nouvelle_inscription` mène à la fiche ; suppression partagée avec « Mon compte » (`SuppressionCompte`).

### Lot L3 : catalogue et menus

#### F3.1 ✅ Établissements

- **Dépend de** : F2.1
- **URL** : `/gestion/etablissements`
- **Écran maquette** : `#gestion-etablissements` (sans contrat, contact ni horaires)
- **Description** : liste filtrable (libellé, actif), création, modification du libellé, activation et désactivation. Affiche le nombre d'utilisateurs rattachés.
- **Critères** : [x] libellé unique (sans tenir compte des majuscules ni des accents : classement `utf8mb4_0900_ai_ci`) ; [x] un établissement désactivé disparaît du choix à l'inscription.
- **Décisions** (validées à l'analyse) : création dans un panneau latéral (« Nouvel établissement », libellé seul), modification sur une fiche réduite `/gestion/etablissements/{id}` (libellé, statut, comptes rattachés) au lieu de la fiche à onglets de la maquette ; suspension et réactivation après confirmation, avec le nombre de comptes concernés ; le filtre d'établissement de la liste des utilisateurs (F2.8) propose aussi les établissements désactivés, signalés « (désactivé) » (consultation, pas rattachement : RG-19 ne s'y applique pas).
- **Fait aussi** : administrateurs seulement (`GESTION_CATALOGUE`), entrée « Établissements » en tête du groupe « Référentiels » ; en-tête « N établissements actifs · M convives inscrits » (convives : comptes actifs avec un rôle client ou plus et un établissement actif) ; filtres dans l'URL (recherche, statut Tous / Actifs / Inactifs), pagination par 20 ; nombre de comptes rattachés (désactivés compris) en lien vers la liste des utilisateurs filtrée ; désactiver ne supprime rien (rattachements, demandes, repas conservés) ; pas de suppression d'établissement.

#### F3.2 ✅ Périodes

- **Dépend de** : F3.1
- **URL** : `/gestion/periodes`
- **Description** : liste, création, modification (libellé, heure de début, délai de réservation en heures, position), activation et désactivation.
- **Critères** : [x] changer le délai n'affecte pas les repas déjà créés.
- **Décisions** (responsable du projet, analyse de F3.2) : libellé unique, sans tenir compte des majuscules ni des accents (index unique, migration) ; changer l'heure de début ne recalcule pas non plus la date limite des repas existants (une aide le dit sur la fiche) ; délai de réservation de 0 à 336 h (`Periode::DELAI_MAXIMUM`, 14 jours).
- **Fait aussi** (validé à l'analyse) : pas d'écran dans la maquette, présentation reprise de F3.1 ; administrateurs seulement (`GESTION_CATALOGUE`), entrée « Périodes » après « Établissements » ; liste dans l'ordre d'affichage (position, puis libellé), sans recherche ni pagination ; création dans un panneau latéral, position proposée après la dernière ; fiche `/gestion/periodes/{id}` ; suspension et réactivation après confirmation ; pas de suppression ; désactiver ne touche pas les repas existants.

#### F3.3 ✅ Catégories de plats

- **Dépend de** : F3.2
- **URL** : `/gestion/categories`
- **Description** : liste ordonnée, création, modification (libellé, position, limite de choix, obligatoire), activation et désactivation ; réordonnancement par glisser-déposer (Stimulus).
- **Critères** : [x] l'ordre est celui de la composition côté client (position, puis ordre de création à position égale : `CategoriePlatRepository::requeteActives()` en SQL, `CategoriePlat::comparerOrdre()` en PHP ; F3.4 et F4.3 doivent les utiliser).
- **Décisions** (responsable du projet, analyse de F3.3) : libellé unique, sans tenir compte des majuscules ni des accents (index unique, migration) ; limite de choix de 0 à 10 (`CategoriePlat::LIMITE_MAXIMUM`) ; glisser-déposer par un contrôleur Stimulus maison (HTML natif, à la souris), avec des boutons « Monter » / « Descendre » pour le clavier et le mobile, sans dépendance.
- **Fait aussi** (validé à l'analyse) : pas d'écran dans la maquette, présentation reprise de F3.2 ; administrateurs seulement (`GESTION_CATALOGUE`), entrée « Catégories » après « Périodes » ; liste sans recherche ni pagination ; chaque déplacement envoie l'ordre complet, renuméroté de 1 à n (un ordre périmé ou forgé est refusé avec un message) ; création dans un panneau latéral, position proposée après la dernière ; fiche `/gestion/categories/{id}` (position modifiable aussi) ; suspension et réactivation après confirmation ; pas de suppression ; changer la limite ou l'obligation vaut pour les prochaines validations et modifications, sans reprendre les commandes validées.

#### F3.4 ✅ Fiches plats

- **Dépend de** : F3.3
- **URL** : `/gestion/plats`, `/gestion/plats/{id}`
- **Écran maquette** : `#gestion-menus`, onglet « Fiches plats » ; fiche plat (dialogue) côté client
- **Description** : liste filtrable (libellé, catégorie, label, allergène, actif) ; formulaire : libellé, catégorie, description, allergènes (14 cases), labels, valeurs nutritionnelles, photo facultative (JPEG ou PNG, 2 Mo maximum, redimensionnée), actif.
- **Critères** : [x] l'illustration générée s'affiche quand il n'y a pas de photo (composant `VisuelPlat` : photo si elle existe, sinon `<twig:Assiette>` avec la forme et les couleurs du plat ; liste, fiche et aperçu) ; [x] un plat désactivé reste affiché dans les repas existants (la suspension ne touche pas `PlatRepas` ; il n'est plus proposable : `PlatRepository::requeteProposables()`).
- **Décisions** (responsable du projet, analyse de F3.4) : (1) intitulé unique dans sa catégorie, sans tenir compte des majuscules ni des accents (index unique `plat_libelle_categorie`, migration `Version20261210131554`), règle de dédoublonnage de F6.5 ; (2) [abandonnée le 13 décembre 2026 : photo du plat ou assiette 2CA, voir §4] l'administrateur choisit, s'il le veut, la forme et trois couleurs de l'illustration, avec l'aperçu sur la fiche ; sans choix, l'assiette neutre par défaut (les couleurs par défaut ne sont pas enregistrées) ; à la demande du responsable du projet (revue de F3.5), les formes sont listées par ordre alphabétique (assiette neutre en tête), chacune a ses couleurs (`FormeAssiette::couleurs()`), et en quittant le champ Intitulé une forme est proposée d'après l'intitulé (`SuggestionIllustration`, mots-clés sans accents, `/gestion/plats/illustration`, contrôleur Stimulus `illustration`) si la forme est encore neutre ou a elle-même été proposée ; choisir ou recevoir une forme applique ses couleurs tant qu'aucune couleur n'a été retouchée à la main ; (3) photo de 24 mégapixels au plus (`PhotoPlat::PIXELS_MAXIMUM`, revue de F3.4), redimensionnée à 800 px de côté au plus, en JPEG qualité 82, stockée dans `public/medias/plats/` (hors de git, conservée par le `git pull` du déploiement) ; GD et la taille d'envoi à vérifier chez OVH (§13) ; (4) case « Aucun allergène majeur », non enregistrée, obligatoire si aucun allergène n'est coché (et refusée si un allergène l'est) ; cochée d'office à la création, et exclusive des allergènes dans le navigateur (contrôleur Stimulus `allergenes` : cocher l'une décoche les autres), à la demande du responsable du projet lors de la revue de F3.5 ; (5) création sur une page `/gestion/plats/nouveau` ; (6) entrée « Plats » dans « Référentiels », après « Catégories » (l'onglet « Planning / Fiches plats » de la maquette viendra avec F3.8) ; (7) colonne « Menus » : nombre de repas où le plat est proposé, calculé dans la requête de la liste.
- **Fait aussi** (validé à l'analyse) : administrateurs seulement (`GESTION_CATALOGUE`) ; « actif » par suspension et réactivation après confirmation (comme F3.1 à F3.3), pas de suppression ; filtres dans l'adresse (GET), 20 fiches par page, sans N+1 (catégorie jointe, allergènes chargés en une seconde requête) ; catégories proposées dans l'ordre de la composition (RG-19), plus celle, désactivée, du plat modifié (`requeteActivesEt()`) ; valeurs nutritionnelles facultatives, entières, bornées à la limite technique de la colonne (pas de règle métier), sel de 0 à 99,99 g ; aperçu « comme le convive le verra » (`plat/_fiche.html.twig`, réutilisable par F4.2) ; extensions `gd` et `exif` ajoutées à l'image Docker, à la CI et à `composer.json` ; une photo illisible est refusée sans toucher au plat.

#### F3.5 ✅ Création et composition d'un repas

- **Dépend de** : F3.4
- **URL** : `/gestion/repas/nouveau`, `/gestion/repas/{id}`
- **Écran maquette** : `#gestion-menus`, éditeur de menu
- **Description** : date, période, établissements ; puis, catégorie par catégorie, choix des plats proposés parmi les fiches actives (recherche) ; ordre des plats ; désignation du plat du jour ; sélection de la composition « suggestion du chef » (un plat par catégorie au plus).
- **Règles** : RG-1, RG-2, RG-21 ; unicité date + période + établissement.
- **Critères** : [x] la date limite calculée est affichée et modifiable (champ de la fiche, « Revenir à la date calculée ») ; [x] un repas sans plat ne peut pas être publié (`Repas::isPubliable()`, à appeler par F3.6 ; la fiche le signale).
- **Décisions** (responsable du projet, analyse de F3.5) : (1) entrée « Menus » de la barre latérale vers une liste simple `/gestion/repas` (repas à venir, par date, paginés, bouton « Nouveau repas »), que le planning de F3.8 remplacera ; (2) le critère « sans plat, pas de publication » est porté par `Repas::isPubliable()`, testée ici ; le bouton « Publier » vient avec F3.6 ; (3) la date limite saisie à la main ne peut pas tomber après le début du repas (date + heure de début de la période) ; une date déjà passée reste permise (clôture anticipée) ; (4) un repas ne peut pas être créé à une date passée.
- **Fait aussi** (validé à l'analyse) : administrateurs seulement (`GESTION_CATALOGUE`), groupe « Activité » de la barre latérale ; création sur une page (établissement coché d'office s'il n'y en a qu'un actif ; périodes et établissements actifs seulement, RG-19) ; unicité contrôlée par la contrainte `RepasSansDoublon` (message qui nomme les établissements déjà servis ; reprise par F3.7 avec le repas exclu) ; fiche en page plutôt qu'en panneau : date, période et établissements en lecture seule (modifiables en F3.7), catégories actives dans l'ordre de la composition plus les suspendues qui ont encore des plats, ajout par recherche parmi les fiches actives de la catégorie (cadre Turbo, 8 résultats), « Monter » / « Descendre », plat du jour (RG-21) et suggestion du chef (un plat par catégorie) en boutons à bascule, retrait, allergènes présents ; chaque action est un formulaire POST rafraîchi en place par Turbo (morphing, défilement conservé) ; liste `/gestion/repas` : repas à partir d'aujourd'hui, par date puis période, 20 par page, sans N+1. Pas de création de fiche plat depuis l'éditeur (lien vers « Nouvelle fiche plat »), pas de limite de choix par repas (elle est portée par la catégorie, F3.3).

#### F3.6 ✅ Publication

- **Dépend de** : F3.5
- **Description** : publier ou dépublier un repas ; publier toute une semaine en une fois (depuis le planning).
- **Critères** : [x] un repas dépublié disparaît immédiatement côté client (`RepasVoter::RESERVER` exige un repas publié, `CommandeVoter` s'y appuie : plus de réservation, de modification ni de validation, l'annulation reste possible) ; [x] dépublier un repas avec des commandes demande une confirmation (dialogue avec le nombre de commandes validées et de brouillons ; le serveur refuse une dépublication non confirmée : `DepublicationNonConfirmeeException`).
- **Décisions** (responsable du projet, analyse de F3.6) : (1) « Publier la semaine » depuis la liste `/gestion/repas`, groupée par semaine, en attendant le planning ; F3.8 reprendra `GestionRepas::publierSemaine()` ; (2) une date limite passée n'empêche pas de publier (le menu s'affiche, clos ; la fiche le signale) ; (3) dépublier conserve les commandes, sans e-mail ni notification aux convives ; republier les rend de nouveau modifiables.
- **Fait aussi** (validé à l'analyse) : administrateurs seulement (`GestionVoter::CATALOGUE`) ; boutons « Publier » et « Dépublier » dans le panneau « Publication » de la fiche, « Publier » désactivé avec la raison s'il n'y a pas de plat (refus aussi côté serveur : `RepasNonPubliableException`) ; « Publier la semaine » publie les repas non publiés du lundi (ou d'aujourd'hui pour la semaine en cours : revue de F3.6) au dimanche qui ont des plats, laisse les autres en brouillon et les nomme dans un message ; le bouton n'apparaît que sur une semaine qui a un brouillon ; semaine ISO dans l'adresse (`/gestion/repas/semaine/{annee}-S{semaine}/publier`, semaine inexistante : 404) ; pas de « dépublier la semaine ».

#### F3.7 ✅ Modification et suppression d'un repas

- **Dépend de** : F3.6
- **URL** : `/gestion/repas/{id}/modifier`, `/gestion/repas/{id}/supprimer`
- **Description** : modifier date, période, établissements (D-6) avec recalcul de la date limite (RG-1) ; ajouter ou retirer des plats proposés (RG-13) ; supprimer (RG-13).
- **Critères** : [x] retirer un établissement qui a des commandes validées est refusé avec un message explicite (qui le nomme, avec son nombre de commandes validées : `RepasNonModifiableException`, contrôle sur l'établissement de la commande, RG-6).
- **Décisions** (responsable du projet, analyse de F3.7) : (1) la date et la période ne changent plus dès qu'une commande est validée (message : dépublier puis créer un autre repas) ; sans commande validée, elles changent ; (2) retirer un établissement qui n'a que des brouillons est permis : ses brouillons sont supprimés, sans avis ; (3) retirer un plat choisi seulement dans des brouillons est permis : il disparaît de ces brouillons, sans avis ; (4) supprimer un repas sans commande validée supprime aussi ses brouillons et commandes annulées (nombre annoncé dans le dialogue), sans avis ; (5) un repas passé (date antérieure à aujourd'hui, heure de Paris : `Repas::isPasse()`) n'est plus modifiable (date, période, établissements) ; sa suppression reste possible sans commande validée.
- **Fait aussi** (validé à l'analyse) : administrateurs seulement (`GestionVoter::CATALOGUE`) ; lien « Modifier » dans l'en-tête de la fiche vers une page qui reprend le formulaire de création, pré-rempli (`SaisieRepas::depuisRepas()`), unicité contrôlée sans le repas modifié, nouvelle date aujourd'hui ou plus tard ; période et établissements désactivés du repas toujours proposés (RG-19 pour les autres : `PeriodeRepository::requeteActivesEt()`, `EtablissementRepository::requeteActifsOu()`) ; date limite recalculée si la date ou la période changent, même saisie à la main ; le repas garde sa publication et sa composition ; bouton « Retirer » désactivé, avec la raison, pour un plat choisi dans une commande validée (refus aussi côté serveur : `PlatNonRetirableException`) ; panneau « Suppression » de la fiche : dialogue de confirmation, ou explication « dépubliez-le » si des commandes sont validées (refus aussi côté serveur : `RepasNonSupprimableException`) ; modification et suppression dans une transaction ; pas de migration. Écart assumé avec la maquette, qui annulait les commandes en supprimant un menu : RG-13 fait foi.

#### F3.8 ✅ Planning de la semaine et duplication

- **Dépend de** : F3.7
- **URL** : `/gestion/planning`, `/gestion/planning/{annee}-S{semaine}`
- **Écran maquette** : `#gestion-menus`, « Planning des menus »
- **Description** : grille semaine (jours en colonnes) × périodes (lignes) ; chaque case montre le plat du jour, le statut (publié ou brouillon), le nombre de plats et d'établissements ; navigation de semaine en semaine ; filtre par établissement ; clic sur une case vide = création pré-remplie. Duplication d'un repas vers une autre date, et d'une semaine entière vers une autre semaine (RG-12).
- **Critères** : [x] dupliquer une semaine ne crée jamais de doublon date + période + établissement (les cases déjà remplies sont signalées et ignorées, établissement par établissement : `DuplicationRepas::dupliquerSemaine()`, `BilanDuplication`) ; [x] aucune commande copiée (D-5 : la copie ne reprend que les plats proposés et les établissements).
- **Décisions** (responsable du projet, analyse de F3.8) : (1) la liste `/gestion/repas` de F3.5 disparaît (redirection permanente vers le planning) ; l'entrée « Menus », les retours de la fiche et de la création et « Publier la semaine » mènent au planning de la semaine du repas ; (2) dupliquer une semaine copie chaque repas pour les établissements encore libres dans la case cible ; les établissements déjà servis sont signalés, et le repas n'est ignoré que si aucun n'est libre ; (3) les plats suspendus (ou de catégorie suspendue) et les établissements désactivés du repas source ne sont pas copiés et sont nommés dans le message (RG-19) ; un plat du jour ou une suggestion portés par un plat écarté sont perdus ; (4) dupliquer un repas : l'administrateur choisit la date et la période (proposées d'office : une semaine plus tard, même période si elle est active).
- **Fait aussi** (validé à l'analyse) : administrateurs seulement (`GestionVoter::CATALOGUE`) ; semaine ISO (404 pour une semaine inexistante), libellé relatif (« Cette semaine », « Dans 2 semaines »…), jour courant marqué, cases passées grisées ; lignes : périodes actives, plus les suspendues qui ont un repas dans la semaine ; plusieurs repas par case (un par groupe d'établissements) ; « Créer » dans une case à venir où un établissement actif n'est pas servi, vers la création pré-remplie (date, période, établissement filtré, ou l'unique établissement actif) ; filtre par établissement (GET, conservé par la navigation ; un établissement inconnu vaut « tous ») ; onglets « Planning des menus / Fiches plats » (aussi sur la liste des plats) ; « Publier N brouillons » (F3.6, brouillons d'aujourd'hui au dimanche, de tous les établissements même filtré, « (tous établissements) » : revue de F3.8) ou « Semaine publiée » ; « Dupliquer la semaine » (dialogue : n'importe quel jour de la semaine cible ; toute la semaine, quel que soit le filtre) ; semaine vide : « Dupliquer la semaine précédente » si celle-ci a des repas ; panneau « Dupliquer » sur la fiche du repas (copie ouverte ensuite) ; copie en brouillon, date limite recalculée (RG-1), dans une transaction ; jours passés et périodes suspendues de la semaine cible ignorés et signalés ; duplication d'un repas refusée vers une date passée, une période suspendue, ou une case déjà servie (établissements nommés) ; à la demande du responsable du projet, la fiche plat créée depuis la composition d'un repas (recherche sans résultat) reprend la recherche et la catégorie, puis est proposée dans le repas, où l'administrateur revient ; à la création d'une fiche, curseur dans l'intitulé et illustration proposée en quittant un intitulé pré-rempli ; pas de migration.

#### F3.9 ✅ Plats par défaut d'une catégorie

- **Dépend de** : F3.8 (ajoutée le 2026-12-20, après F6.6, à la demande du responsable du projet : « en tant qu'administrateur, je souhaite pouvoir configurer des plats par défaut à une catégorie, qui seront automatiquement ajoutés à la catégorie lors de la création d'un nouveau menu »). L'ancienne application les avait (`dish_category.dishes`), ignorés par l'import (F6.5).
- **URL** : panneau « Plats par défaut » de la fiche `/gestion/categories/{id}` ; `/gestion/categories/{id}/plats-par-defaut` (POST), `…/plats-par-defaut/possibles` (GET), `…/plats-par-defaut/{plat}/retirer` (POST)
- **Description** : l'administrateur choisit, parmi les fiches actives d'une catégorie, des plats par défaut ; à la création d'un repas, ils y sont proposés d'office.
- **Règles** : RG-2, RG-19 ; RG-12 inchangée.
- **Critères** : [x] un nouveau repas (« Nouveau repas » ou case vide du planning) reçoit les plats par défaut actifs des catégories actives (`GestionRepas::creer()`, `PlatRepository::trouverParDefautProposables()`) ; [x] l'administrateur ajoute et retire les plats par défaut depuis la fiche de la catégorie.
- **Décisions** (responsable du projet, analyse de F3.9) : (1) une case `Plat::parDefaut` (migration `Version20261220100000`), pas de liste ordonnée : dans le nouveau repas, les plats par défaut arrivent par intitulé ; (2) un plat qui change de catégorie perd ce statut (`Plat::setCategorie()`) ; (3) la duplication (repas ou semaine) n'ajoute pas les plats par défaut : la copie reprend les plats du repas source.
- **Fait aussi** (validé à l'analyse) : administrateurs seulement (`GestionVoter::CATALOGUE`) ; ajout par recherche (cadre Turbo, 8 résultats, fiches actives de la catégorie pas encore par défaut), retrait par un bouton ; page rafraîchie en place (morphing) ; un plat d'une autre catégorie ou suspendu est refusé avec un message (`PlatParDefautRefuseException`) ; un plat par défaut suspendu reste dans la liste, signalé, et n'est plus ajouté (il l'est de nouveau s'il est réactivé) ; catégorie suspendue signalée dans le panneau ; dans le nouveau repas, ni plat du jour ni suggestion du chef, et le message de création donne le nombre de plats ajoutés ; changer les plats par défaut ne touche pas les repas déjà créés ; l'import F6.5 n'est pas modifié (les plats par défaut seront saisis à la main après la bascule).

#### F3.10 ✅ Duplication des menus d'une plage de dates

- **Dépend de** : F3.8 (ajoutée le 2026-12-22 à la demande du responsable du projet : « en tant qu'admin je veux pouvoir dupliquer les menus d'une période vers une autre période » ; « période » désigne ici une plage de dates, pas l'entité `Periode`)
- **URL** : `/gestion/planning/dupliquer` (GET, POST ; `?du=AAAA-MM-JJ` propose le lundi de cette semaine)
- **Écran maquette** : aucun ; présentation reprise de « Nouveau repas »
- **Description** : depuis le planning, « Dupliquer une plage de dates » : premier et dernier jours à copier (inclus) et premier jour de la copie ; tous les repas de la plage sont copiés, jour pour jour et pour la même période, vers la plage de même durée.
- **Règles** : RG-1, RG-2, RG-12, RG-19.
- **Critères** : [x] les repas de la plage, bornes incluses, sont copiés en brouillon, sans commande (`DuplicationRepas::dupliquerPlage()`, dont `dupliquerSemaine()` se sert désormais) ; [x] jamais de doublon date + période + établissement (mêmes règles que F3.8).
- **Décisions** : (1) plage de dates vers plage de dates (responsable du projet) ; faute de précision, options simples et réversibles : (2) 84 jours (12 semaines) au plus (`SaisieDuplicationPlage::JOURS_MAXIMUM`) ; (3) plage cible à partir d'aujourd'hui, sans chevaucher la plage source ; (4) décalage en jours : un début cible à un autre jour de la semaine décale les menus d'autant, l'aide du champ le dit ; (5) tous les établissements, comme la duplication d'une semaine ; (6) le bilan détaille 5 cases ignorées et compte les suivantes (`MessagesDuplication`), aussi pour une semaine : avec les données réelles (7 ou 8 établissements par repas), le message remplissait l'écran.

### Lot L4 : réservation

#### F4.1 ✅ Accueil client

- **Dépend de** : F3.8, F2.7
- **URL** : `/` (client)
- **Écran maquette** : `#client-accueil`
- **Description** : salutation selon l'heure (« Bonjour » / « Bonsoir ») et établissement ; carte « Votre prochain repas » (illustration, date, période, plats choisis, statut, lien vers la commande) ; carte « Prochaine clôture » (compte à rebours jusqu'à la prochaine date limite, plat du jour, bouton « Composer ce repas ») ; bandeau « Cette semaine » : un jour par colonne, état de chaque période (à commander, brouillon, commandé, clos, passé) ; dernières notifications.
- **Critères** : [x] un utilisateur non client est redirigé vers « Mon compte » (`RepasVoter::CONSULTER`, `GestionnaireAccesRefuse`) ; [x] le compte à rebours se met à jour sans recharger (composant `CompteARebours`, contrôleur Stimulus `compte-a-rebours`, réutilisable par F4.3).
- **Décisions** (responsable du projet, analyse de F4.1) : (1) les actions vers des pages pas encore faites (« Voir les menus » : F4.2, reliée ; « Composer ce repas » et les jours du bandeau : F4.3 ; « Détail de la commande » : F4.5) sont affichées sans lien (`aria-disabled`, classe `inactif`), à relier par ces fonctionnalités ; (2) seuls les repas publiés comptent, pour le prochain repas comme pour le bandeau ; (3) état « Menu à venir » quand aucun repas n'est publié pour une période (`EtatCreneau::SansMenu`) ; (4) illustration du prochain repas : le plat du jour s'il a été choisi, sinon le premier plat choisi dans l'ordre des catégories ; (5) « Informations » : les 3 dernières notifications du compte, avec un état vide (aucun type de §9 ne vise les simples clients) ; (6) non repris de la maquette : « Derniers repas » (F4.5), places disponibles (capacité hors périmètre) ; (7) revue de F4.1 : un repas d'une période suspendue n'est montré ni comme prochain repas ni comme prochaine clôture, comme dans le bandeau (RG-19).
- **Fait aussi** (validé à l'analyse) : service `AccueilClient` (heure de Paris, une requête par bloc, sans N+1) ; « Bonjour » avant 18 h, « Bonsoir » ensuite ; prochain repas : commande non annulée d'un repas publié pas encore commencé, avec ses plats dans l'ordre des catégories et son statut (un brouillon dont la date limite est atteinte n'est pas servi, RG-11 : il ne compte pas) ; prochaine clôture : le repas réservable (RG-3) qui ferme le plus tôt, sans commande en cours du client (une commande annulée ne compte pas), avec son plat du jour ; bandeau du lundi au dimanche, une ligne par période active (RG-19), états `EtatCreneau` (passé, commandé, clos, brouillon, à commander, menu à venir) ; compte à rebours « dans 2 j 4 h », « dans 3 h 12 min », « dans 8 min 30 s », puis « Clos », texte calculé par le serveur et `role="timer"`.

#### F4.2 ✅ Menus de la semaine

- **Dépend de** : F4.1
- **URL** : `/menus`, `/menus/{annee}-S{semaine}`
- **Écran maquette** : `#client-menus`
- **Description** : grille semaine × catégories, filtre par période ; pour chaque jour, son état ; chaque plat avec son illustration, ses labels et un avertissement si un allergène du profil est présent (RG-20) ; bandeau d'information rappelant les allergènes signalés ; clic sur un plat = fiche plat (description, allergènes, nutrition) ; clic sur un jour = composition (F4.3) ; vue « Jour » alternative ; état vide si aucun menu publié.
- **Règles** : RG-3, RG-4, RG-19, RG-20.
- **Critères** : [x] seuls les repas de l'établissement du client apparaissent (D-2 ; la fiche d'un plat qui ne lui est pas proposé donne 404) ; [x] utilisable sur mobile (défilement horizontal des jours, colonne des catégories fixe).
- **Décisions** (responsable du projet, analyse de F4.2) : (1) vue « Jour » : la liste des jours, l'un sous l'autre, dans la même page (`?vue=jour`), et non un lien vers la composition comme dans la maquette ; (2) sur mobile, la grille est gardée et défile horizontalement, la colonne des catégories restant visible (la maquette la remplaçait par une liste) ; (3) semaines : de la semaine en cours aux suivantes ; une semaine passée renvoie à la semaine en cours, une semaine inexistante donne 404 ; « Semaine suivante » tant qu'une semaine plus lointaine a un menu publié pour l'établissement du client (sur les menus de la semaine, remplacé par l'ajout à F4.5 : flèche toujours présente ; reste vrai pour le bandeau de la composition) ; une semaine à venir vide affiche l'état vide.
- **Fait aussi** (validé à l'analyse) : service `MenusSemaine` (heure de Paris, sans N+1 : repas de la semaine, périodes, commandes, allergènes du profil et des plats, semaine suivante) ; repas publiés de l'établissement du client, périodes et catégories actives seulement (RG-19, y compris revue de F4.1) ; période choisie par `?periode=` (inconnue ou suspendue : la première période active qui a un menu dans la semaine, sinon la première) ; colonnes : les 7 jours avec leur état (`EtatCreneau`, composant Twig `EtatCreneau` partagé avec l'accueil) ; lignes : catégories actives qui ont un plat dans la semaine ; plat du jour, labels, avertissement RG-20 (icône et texte pour les lecteurs d'écran) ; bandeau des allergènes du profil avec lien vers « Mon compte » ; action de chaque jour (« Composer », « Modifier », « Voir ») affichée sans lien jusqu'à F4.3 ; fiche plat (`/menus/plats/{id}`, gabarit `plat/_fiche.html.twig` de F3.4 avec l'avertissement) dans un dialogue chargé par Turbo Frame (contrôleur Stimulus `fiche-plat`), ou seule sans JavaScript ; entrée « Menus » dans la navigation client ; « Voir les menus » et « Tous les menus » reliés sur l'accueil ; `SemaineIso` partagé avec le planning ; pas de migration.

#### F4.3 ✅ Composition du repas

- **Dépend de** : F4.2
- **URL** : `/menus/{date}/{periode}`
- **Écran maquette** : `#client-jour`
- **Description** : bandeau de jours et choix de période ; en-tête (date, période, heure, date limite) ; alerte « Clôture dans … » quand la date limite approche (moins de 24 h) ; catégorie par catégorie, cartes de plats sélectionnables, avec la mention « Obligatoire » ou « Facultatif » et la limite de choix ; plat du jour signalé ; « Retirer » par catégorie ; panneau « Votre plateau » : récapitulatif, bouton « Suggestion du chef » (applique la composition suggérée en écartant les plats contenant un allergène du profil), remarque pour la cuisine (140 caractères), bouton « Ajouter au panier » ou « Enregistrer les modifications ».
- **Règles** : RG-3, RG-5, RG-6, RG-7, RG-9, RG-10, RG-20. Le premier plat choisi crée la commande en brouillon.
- **Critères** :
  - [x] Dépasser la limite d'une catégorie est impossible (D-1) : plats désactivés dans la page, et refus du serveur (`Commande::choisirPlat()`, message « « Entrées » : 2 plats au plus. »).
  - [x] Après la date limite, la page est en lecture seule (D-1) : bandeau, plats désactivés, ni formulaire ni barre mobile ; toute requête de modification donne 403 (`CommandeVoter::MODIFIER`, `RepasVoter::RESERVER`), et le workflow la refuse en dernier recours (RG-9).
  - [x] Un plat non proposé dans ce repas ou un repas d'un autre établissement est refusé côté serveur (D-2) : 404 pour un plat d'un autre repas ou d'une catégorie suspendue, 403 pour un repas d'un autre établissement ou non publié, 404 pour une période suspendue.
  - [x] Les sélections se font sans rechargement de page : formulaires POST et page rafraîchie en place par Turbo (morphing, défilement conservé, remarque en cours de saisie gardée par `data-turbo-permanent`), décision (1).
- **Décisions** (responsable du projet, analyse de F4.3) : (1) chaque choix est enregistré aussitôt (formulaire POST, page rafraîchie en place par Turbo, morphing, comme F3.5) ; « Ajouter au panier » enregistre la remarque, annonce « Repas ajouté à votre commande » et renvoie aux menus de la semaine (le panier vient avec F4.4) ; (2) une commande validée est modifiée aussitôt aussi, mais un changement qui la rendrait invalide (RG-7, RG-8) est refusé avec un message (remplacer le seul plat d'une catégorie obligatoire reste possible) ; (3) catégorie limitée à un plat : en choisir un autre remplace le premier ; limite supérieure atteinte : les autres plats de la catégorie sont désactivés, avec la raison ; (4) retirer le dernier plat d'un brouillon supprime le brouillon ; (5) « Suggestion du chef » remplace la sélection ; une catégorie dont le plat suggéré contient un allergène du profil reste vide, et le message le nomme ; bouton présent seulement si le repas a une suggestion et reste modifiable ; (6) choisir un plat dans une commande annulée la reprend en brouillon (§8, transition `reprendre`).
- **Fait aussi** (validé à l'analyse) : service `ReservationRepas` (chaque changement est essayé sur une copie non enregistrée de la commande, puis appliqué par le workflow `modifier` ou `reprendre`, dans une transaction avec verrou sur l'utilisateur contre le double clic, RG-5) ; service `CompositionRepas` (page : bandeau de la semaine repris de `MenusSemaine`, catégories actives dans l'ordre, plats choisis ou désactivés, allergènes du profil, plateau, calories connues, clôture proche, sans N+1) ; `CommandeRepository::trouverDeLUtilisateurPour()` ; exception `CompositionInvalideException` ; formulaire `RemarqueType` (140 caractères, erreur affichée sous le champ, statut 422) ; « Ajouter au panier » d'un brouillon incomplet l'enregistre et dit ce qu'il reste à compléter (RG-8, vérifié à la validation en F4.4) ; une semaine passée renvoie aux menus de la semaine en cours (RG-4), une date ou une période inconnue ou suspendue donne 404 ; bandeau des jours avec l'état de chaque jour, flèches de semaine, choix de période et lien « Vue semaine » ; fiche plat en dialogue comme en F4.2 ; barre « Ajouter au panier » fixe sur mobile ; actions « Composer », « Modifier », « Voir » des menus de la semaine, « Composer ce repas » et jours du bandeau de l'accueil reliés (le jour ouvre la première période à commander, sinon la première qui a un menu) ; pas de migration.

#### F4.4 ✅ Panier et validation

- **Dépend de** : F4.3
- **URL** : `/panier`, `/panier/confirmation`
- **Écran maquette** : `#client-panier` (sans prix ni plateaux ni retrait)
- **Description** : bouton « Ma commande » dans l'en-tête avec le nombre de brouillons ; étapes Panier → Vérification → Confirmation ; liste des brouillons (repas, plats, remarque, date limite), modification ou retrait de chacun ; contrôle RG-8 avec message par commande incomplète ; confirmation = validation de tous les brouillons ; écran de confirmation ; e-mail récapitulatif ; notifications `commande_validee`.
- **Critères** :
  - [x] Un brouillon dont la date limite est passée est signalé (« Non validés à temps ») et ne peut pas être validé (`Panier::estValidable()`, `CommandeVoter::VALIDER`) ; vérifié puis clos pendant la saisie, il fait refuser toute la validation.
  - [x] Validation de plusieurs commandes atomique : une transaction, compte verrouillé ; un seul refus (date limite, RG-8, panier changé depuis la vérification) annule tout, chaque refus est expliqué (`ValidationPanier`, `PanierInvalideException`).
  - [x] Un seul e-mail récapitulatif pour toutes les commandes validées ensemble (`emails/commandes_validees`).
- **Décisions** (responsable du projet, analyse de F4.4) : (1) les brouillons qui ne peuvent plus être validés (date limite atteinte, repas dépublié ou retiré à l'établissement, période suspendue) sont montrés à part, « Non validés à temps », tant que le repas n'a pas commencé ; ni comptés, ni validés, ni retirables (RG-9), ils ne bloquent pas la validation des autres ; (2) un brouillon incomplet (RG-8) bloque la validation : « Vérifier ma commande » désactivé, message par commande et lien « Compléter » ; (3) vérification à `/panier?etape=verification` (renvoie au panier s'il est incomplet), validation par `POST /panier/valider`, confirmation retrouvée par la session (sans elle, retour au panier) ; (4) « Ajouter au panier » de la composition mène au panier (une commande validée, « Enregistrer les modifications », mène toujours aux menus de la semaine) ; (5) si l'e-mail ne part pas, les commandes restent validées, l'erreur est journalisée et un message prévient le client ; la notification `commande_validee` n'a pas de lien tant que F5.1 n'existe pas.
- **Fait aussi** (validé à l'analyse) : bouton « Ma commande » dans l'en-tête client avec le nombre de brouillons validables (fonction Twig `repas_au_panier()`, une requête), icône seule sur mobile ; étapes Vos repas → Vérification → Confirmation (`panier/_etapes.html.twig`) ; cartes des repas (date, illustrations, plats dans l'ordre des catégories, remarque, « À valider avant le … », clôture proche signalée), « Modifier » / « Compléter » vers la composition, « Retirer » (brouillon supprimé, `ReservationRepas::retirerDuPanier()`, `CommandeVoter::MODIFIER`, jeton CSRF) ; récapitulatif sans prix ; état vide ; tableau de vérification ; la validation porte sur les commandes vérifiées (identifiants envoyés) : un panier changé depuis ne valide rien ; une notification `commande_validee` par commande, dans la transaction ; écran de confirmation (ticket, numéro de commande, date limite de modification, « Mes commandes » sans lien jusqu'à F4.5) ; pas de migration.

#### F4.5 ✅ Mes commandes

- **Dépend de** : F4.4
- **URL** : `/mes-commandes`, `/mes-commandes/{id}`
- **Écran maquette** : `#client-commandes`
- **Description** : onglets « À venir », « Passées », « Annulées » avec compteurs ; regroupement par semaine ; pour chaque commande : date, période, heure, plats, statut ; détail d'une commande (plats par catégorie, remarque, historique des dates : création, validation, modification, annulation).
- **Critères** : [x] un client ne voit que ses commandes (RG-10 : requêtes limitées à l'utilisateur, détail d'une commande d'autrui ou inexistante en 404) ; [x] pagination des commandes passées (20 par page, `Pagination`).
- **Décisions** (responsable du projet, analyse de F4.5) : (1) les commandes d'un repas dépublié, retiré à l'établissement de la commande ou d'une période suspendue sont affichées, avec la mention « Menu retiré » (point ouvert de F3.6, résolu pour F4.5) ; (2) un brouillon dont la date limite est atteinte est « Non validée à temps » : dans « À venir » tant que le repas n'a pas commencé, puis dans « Passées » ; il ne compte pas dans les repas servis (RG-11) ; (3) `/mes-commandes/{id}` ne montre que les commandes de l'utilisateur, même à un chef ou un administrateur (404 sinon) : ils consultent les autres dans l'espace gestion (F5.1) ; (4) « Passées » et « Annulées » paginées par 20, « À venir » sur une seule page ; (5) en-tête : « N repas servis ces trois dernières semaines », sans montant.
- **Fait aussi** (validé à l'analyse) : service `MesCommandes` (heure de Paris ; un repas commence à sa date et à l'heure de début de sa période) ; `CommandeRepository::compterParOngletDe()` (compteurs et repas servis en une requête), `trouverParOngletDe()` (avec repas, période, établissements, plats et catégories ; `Paginator` pour la page, sans N+1), `trouverUneDe()` ; condition partagée `REPAS_A_VENIR` (reprise par `trouverProchaineDe()` et `trouverBrouillonsDe()`) ; enums `OngletCommandes` (`?onglet=a-venir|passees|annulees`, inconnu : « À venir ») et `EtatCommande` (puce et libellé) ; « À venir » dans l'ordre des repas, les autres du plus récent au plus ancien ; semaines « Semaine du 14 au 20 décembre » ; ligne `.ol` (date, jour, période, heure, plats, état, « Voir le panier » pour un brouillon) ; détail dans un dialogue latéral (Turbo Frame `detail-commande`, contrôleur Stimulus `fiche-plat` réutilisé) ou seul sans JavaScript : état, établissement et heure, plats par catégorie, remarque, historique (création, validation, annulation ; dernière modification seulement si elle suit les autres d'au moins une minute), « Modifiable jusqu'au … » quand `CommandeVoter::MODIFIER` l'autorise (revue de F4.5 : ni après la date limite, ni pour une commande annulée ou dont le menu a été retiré) ; états vides de la maquette ; entrée « Mes commandes » dans la navigation, la barre d'onglets mobile et le menu du compte ; « Mes commandes » relié sur la confirmation du panier, « Détail de la commande » sur l'accueil ; style `.tabs` déplacé dans `composants/onglets.css` (partagé avec le planning) ; pas de migration ; « Modifier » et « Annuler » laissés à F4.6.
- **Ajout : aller à une semaine** (demandé par le responsable du projet après F4.5, le 2026-12-11 ; à contrôler avec la revue de F4.5) :
  - **Description** : sur les menus de la semaine du client (F4.2) et sur le planning de la gestion (F3.8), un champ date « Aller à la semaine du… », à côté des flèches de semaine, mène à la semaine qui contient le jour choisi, dès qu'il est choisi (sans JavaScript, un bouton « Afficher » envoie le formulaire). Les menus du client ont, comme le planning, les deux flèches « Semaine précédente » et « Semaine suivante ».
  - **Critères** : [x] la semaine du jour choisi s'affiche, filtres conservés (période et vue du client, établissement du planning) ; [x] côté client, pas avant la semaine en cours (RG-4 : champ `min`, et une date passée ramène à la semaine en cours) ; une semaine à venir sans menu montre l'état vide ; [x] côté gestion, aucune limite ; [x] une date invalide ramène à la semaine en cours ; [x] affichage dès qu'un jour complet et valide est choisi (au clavier, après un court arrêt de la saisie) ; [x] sans JavaScript, bouton « Afficher » ; [x] menus du client : flèche précédente inactive sur la semaine en cours (RG-4), flèche suivante toujours présente ; [x] sur ordinateur et sur mobile.
  - **Décisions** (responsable du projet) : (1) champ date plutôt qu'une liste de semaines ou le sélecteur `type="week"` (absent de Firefox et Safari) ; (2) pas de limite côté client vers les semaines lointaines ; (3) pas de champ sur le bandeau de la composition (F4.3) ; (4) pas de bouton « Afficher » : la semaine s'affiche dès la sélection ; (5) flèches de semaine sur les menus du client comme au planning : cela remplace la règle de F4.2 « Semaine suivante tant qu'une semaine plus lointaine a un menu publié » (décision (3) de F4.2), la flèche suivante est toujours là et une semaine sans menu montre l'état vide. Le bandeau de la composition (F4.3) garde la règle de F4.2.
  - **Réalisé** : paramètre `?date=` sur `/menus` et `/gestion/planning`, qui redirige vers l'adresse de la semaine (`MenusController::semaineCourante()`, `PlanningController::semaineCourante()`) ; `SemaineIso::lundiDeSaisie()` (date `AAAA-MM-JJ` stricte, année de 1000 à 9999) ; composant Twig `AllerASemaine` (formulaire GET, filtres en champs cachés) et contrôleur Stimulus `aller-a-semaine` (envoi au choix, bouton masqué) ; flèches dans `menus/semaine.html.twig` ; style `.weekjump` dans `composants/formulaires.css` ; pas de migration.

#### F4.6 ✅ Modification et annulation

- **Dépend de** : F4.5
- **URL** : `POST /mes-commandes/{id}/annuler`
- **Écran maquette** : `#client-commandes` (`.ol-acts`, pied du détail), `#client-jour` (« Annuler ce repas » du plateau)
- **Description** : « Modifier » ouvre la composition (F4.3) sur la commande ; « Annuler » demande confirmation, passe la commande en annulée, notifie (`commande_annulee`). Boutons absents après la date limite.
- **Règles** : RG-9 (D-3).
- **Critères** : [x] une requête directe d'annulation après la date limite est refusée (403, `CommandeVoter::ANNULER`, et le workflow en dernier recours) ; [x] une commande annulée peut être recommandée avant la date limite (lien « Recommander » vers la composition, transition `reprendre` de F4.3).
- **Décisions** (responsable du projet, analyse de F4.6) : (1) dans « Mes commandes », « Annuler » seulement pour une commande **validée** : un brouillon garde « Modifier » et « Voir le panier » (où il se retire) ; une requête d'annulation d'un brouillon donne 404 ; (2) « Annuler ce repas » aussi dans le plateau de la composition d'une commande validée (maquette), avec la même confirmation ; (3) « Recommander » sur une commande annulée (onglet « Annulées » et détail), tant que le repas est réservable (`RepasVoter::RESERVER`) ; (4) pas de « Rétablir » après l'annulation (absent du document ; « Recommander » suffit).
- **Fait aussi** (validé à l'analyse) : service `AnnulationCommande` (transaction, compte verrouillé, commande relue sous verrou, workflow `annuler`, notification dans la transaction) ; `Notificateur::notifierCommande()`, message partagé avec `ValidationPanier` ; notification sans lien tant que F5.1 n'existe pas (comme en F4.4) ; pas d'e-mail (§9 n'en prévoit pas) ; commande d'autrui ou inexistante : 404 (comme le détail de F4.5) ; déjà annulée ou date limite atteinte : 403 ; jeton CSRF ; message « Repas du … annulé » et retour à « Mes commandes » ; gabarit partagé `commandes/_annuler.html.twig` (composant `DialogueConfirmation`) ; trame `detail-commande` en `target="_top"` (les actions du dialogue mènent à la page entière) ; « Modifier » et « Recommander » absents d'un menu retiré (dont une période suspendue, que `RepasVoter` ne regarde pas et que la composition ne montre pas, RG-19) ; « Annulable jusqu'au … » quand la commande ne peut plus qu'être annulée ; pas de migration.

### Lot L5 : cuisine et pilotage

#### F5.1 ✅ Liste des commandes

- **Dépend de** : F4.6
- **URL** : `/gestion/commandes`, `/gestion/commandes/{id}`
- **Écran maquette** : `#gestion-commandes`, « Liste des commandes » (sans validation en masse)
- **Description** : recherche (convive, numéro, plat) ; filtres semaine, période, établissement, statut (onglets Tous, Brouillons, Validées, Annulées) ; tableau paginé : numéro, convive, établissement, date et période, composition, statut ; détail en lecture seule ; affichage en cartes sur mobile.
- **Critères** : [x] 50 commandes par page sans requête N+1 (`Paginator` ; test : autant de requêtes pour 50 commandes que pour une) ; [x] les filtres sont conservés dans l'URL (semaine dans l'adresse, filtres en paramètres, gardés par les onglets, les flèches, « Aller à la semaine du… » et la pagination).
- **Décisions** (responsable du projet, analyse de F5.1) : (1) pas de recherche globale dans l'en-tête de la gestion (point ouvert du §13 laissé ouvert) ; (2) filtre de date à la semaine seulement, sans choix du jour ; (3) pas d'onglet « Modifications & annulations » (absent du document) ; (4) onglet « Synthèse de production » affiché sans lien jusqu'à F5.2 ; (5) filtres de période et d'établissement limités aux actifs (RG-19) : les commandes d'un établissement désactivé restent sous « Tous les établissements ».
- **Fait aussi** (validé à l'analyse) : accès chefs et administrateurs (`GestionVoter::ACCES`), détail aussi par `CommandeVoter::VOIR` ; entrée « Commandes » dans le groupe « Activité » de la barre latérale, visible du chef ; URL de semaine `/gestion/commandes/{annee}-S{semaine}` comme le planning (404 pour une semaine inexistante), flèches et composant `AllerASemaine` sans limite (`?date=`, date invalide : semaine en cours) ; filtres en GET (`FiltreCommandes`, `FiltreCommandesType`, valeurs inconnues ignorées) ; recherche : un numéro (« 9006 », « #9006 », « n° 9006 ») cherche cette commande seulement, sinon convive (« prénom nom » ou « nom prénom ») ou intitulé d'un plat choisi (sous-requête : tous les plats de la commande restent chargés) ; statut en boutons avec compteurs (Tous, Brouillons, Validées, Annulées ; une requête) ; tri par repas (date, période), puis nom et prénom ; colonnes N°, convive et remarque, établissement de la commande (RG-6), date et période, composition dans l'ordre des catégories, statut (`EtatCommande` : « Non validée à temps », mention « Menu retiré ») ; cartes sur mobile (`.tbl.stack`) ; en-tête « N commandes · N validées » ; états vides ; détail en lecture seule dans un dialogue (Turbo Frame `detail-commande`) ou seul : convive et e-mail, corps partagé avec « Mes commandes » (`commandes/_detail.html.twig`, `MesCommandes::detailDe()`) ; service `ListeCommandes` ; `CommandeRepository::rechercherPourLaGestion()`, `compterParStatutPourLaGestion()`, `trouverPourLaGestion()` ; les notifications `commande_validee` et `commande_annulee` mènent au détail (`Notificateur::notifierCommande()`) ; pas de migration.

#### F5.2 ✅ Synthèse de production

- **Dépend de** : F5.1
- **URL** : `/gestion/production`
- **Écran maquette** : `#gestion-commandes`, « Synthèse de production »
- **Description** : pour une date, une période et un ou tous les établissements : quantités par plat, groupées par catégorie, total par établissement et total général ; liste nominative (convive, plats, remarque) triée par nom puis prénom. Présentation « bon de cuisine ».
- **Règles** : RG-11.
- **Critères** : [x] les totaux correspondent à la somme des commandes validées (quantités et couverts calculés sur les mêmes commandes que la liste nominative) ; [x] les remarques sont visibles dans la liste nominative.
- **Décisions** (responsable du projet, analyse de F5.2) : (1) les commandes validées d'un menu retiré (repas dépublié, retiré à l'établissement de la commande, période suspendue) ne sont pas comptées, mais signalées par un encadré avec un lien vers les commandes validées de la semaine (point ouvert du §13, résolu) ; (2) période facultative : « Toutes les périodes » par défaut, un bon de cuisine par période du jour ; (3) total exprimé en « couverts » (une commande validée = un couvert), sans plateaux.
- **Fait aussi** (validé à l'analyse) : accès chefs et administrateurs (`GestionVoter::ACCES`) ; filtres en GET (`?date=AAAA-MM-JJ&periode=…&etablissement=…`, `FiltreProduction`, `FiltreProductionType`), aujourd'hui (heure de Paris) par défaut, date invalide ou valeurs inconnues ignorées, périodes et établissements actifs seulement (RG-19) ; flèches jour précédent et suivant, libellé « Aujourd'hui », « Demain », « Hier », « Revenir à aujourd'hui » ; onglets reliés dans les deux sens avec la liste des commandes (F5.1 : aujourd'hui pour la semaine en cours, sinon le lundi ; période et établissement gardés) ; service `SyntheseProduction` et `CommandeRepository::trouverValideesPourLaProduction()` (une requête, sans N+1) ; bon de cuisine de la maquette (`.prod`, `.prod-t`) : plats par catégorie (ordre des positions), puis par quantité décroissante, une colonne par établissement de commande (RG-6) et un total, ligne « Couverts » ; liste nominative (convive, établissement, plats, remarque) triée par nom puis prénom, en cartes sur mobile ; volet « remarques des convives » de la maquette remplacé par la colonne « Remarque » ; état vide ; `ListeDeChoix` partagé avec `FiltreCommandesType` ; pas de migration.

#### F5.3 ✅ Impression et exports

- **Dépend de** : F5.2
- **Description** : feuille de style d'impression (`@media print`) pour la synthèse et la liste nominative ; export PDF (bibliothèque PHP sans binaire externe, par exemple dompdf) ; export CSV (séparateur point-virgule, UTF-8 avec BOM pour Excel) de la liste filtrée des commandes et de la synthèse.
- **URL** : `/gestion/commandes/{annee}-S{semaine}/export.csv`, `/gestion/production/export.csv`, `/gestion/production/export.pdf` (mêmes paramètres que les pages)
- **Règles** : RG-11, RG-6.
- **Critères** : [x] le CSV s'ouvre correctement dans Excel avec les accents (UTF-8 avec BOM, point-virgule, CRLF : vérifié par les tests ; ouverture dans Excel à confirmer par le responsable du projet) ; [x] le PDF tient sur des pages A4 lisibles (un bon par période, en-tête des tableaux répété, pied de page paginé ; paysage au-delà de cinq établissements).
- **Décisions** (responsable du projet, analyse de F5.3) : (1) le CSV de la liste des commandes reprend la liste affichée (semaine, recherche, période, établissement, statut), toutes les pages, avec une colonne Statut ; RG-11 vaut pour la synthèse, son impression et ses exports (RG-11 précisée) ; (2) PDF pour la synthèse seulement ; (3) police DejaVu livrée avec dompdf (Fraunces et Instrument Sans, en woff2 variables, ne sont pas lues par dompdf) ; (4) CSV de la synthèse : quantités, puis liste nominative dans le même fichier.
- **Fait aussi** (validé à l'analyse) : accès chefs et administrateurs (`GestionVoter::ACCES`) ; `dompdf/dompdf` 3.1 (ressources distantes, PHP et JavaScript désactivés) ; service `Export\Csv` (cellules qui commencent par `=`, `+`, `-`, `@`, tabulation ou retour chariot précédées d'une apostrophe : injection de formule) ; `Export\ExportCommandes` (`ListeCommandes::toutes()`, `CommandeRepository::rechercherToutesPourLaGestion()`, une requête sans N+1) ; `Export\ExportProduction` (données de `SyntheseProduction::construire()`, gabarit `gestion/production/pdf.html.twig`) ; noms de fichiers `commandes-2026-S51.csv`, `production-2026-12-17.csv` et `.pdf` ; feuille `@media print` dans `gestion.css` (thème clair, sans barre latérale, en-tête, onglets, filtres ni boutons, un bon par page) et cartes mobiles `.stack` limitées à l'écran ; bouton « Imprimer » (contrôleur Stimulus `impression`), liens « PDF » et « CSV » de la synthèse, « Exporter » de la liste, avec les filtres de la page, seulement s'il y a quelque chose à exporter ; icône `printer` ; pas de migration.

#### F5.4 ✅ Tableau de bord

- **Dépend de** : F5.3
- **URL** : `/gestion`
- **Écran maquette** : `#gestion-accueil` (sans contrats ni validation)
- **Description** : titre chiffré (« N repas commandés cette semaine ») ; indicateurs : commandes validées aujourd'hui, brouillons non validés dont la clôture approche, demandes client en attente, menus publiés / brouillons de la semaine suivante ; graphique des repas servis par semaine (12 dernières semaines, par période) ; « Prochaines échéances » (clôtures à venir avec nombre de commandes) ; production du jour.
- **Critères** : [x] chaque indicateur mène à la liste correspondante (couverts : synthèse du jour ; brouillons : liste des commandes, statut « Brouillons », semaine du premier ; demandes : `/gestion/demandes` ; menus : planning de la semaine suivante ; échéances : liste des commandes de la semaine et de la période) ; [x] graphique en SVG généré côté serveur (composant `GraphiqueSemaines`, sans JavaScript), avec un tableau masqué des mêmes valeurs pour les lecteurs d'écran.
- **Décisions** (responsable du projet, analyse de F5.4) : (1) « Repas commandés cette semaine » : commandes validées des repas du lundi au dimanche (RG-11), repas à venir compris ; (2) l'indicateur « commandes validées aujourd'hui » devient « Couverts aujourd'hui » (couverts de la synthèse du jour, lien vers elle), la liste ne sachant pas filtrer sur la date de validation ; (3) « clôture approche » : date limite dans les 24 h (`TableauDeBord::CLOTURE_PROCHE`) ; (4) le chef ne voit pas l'indicateur des demandes, voit celui des menus sans lien, et n'a pas le bouton « Menus » (§5) ; (5) graphique : 11 semaines passées et la semaine en cours (ses commandes validées à venir comprises), « servi » = validé ; (6) une couleur par période active, plus les périodes suspendues qui ont des repas servis dans ces 12 semaines (l'historique ne dépend donc pas de l'état actuel de la période) ; (7) échéances : les 5 premières clôtures de repas publiés dans les 48 h, urgentes à moins de 6 h, et pour l'administrateur une ligne « N menus en brouillon la semaine prochaine » ; (8) pas de recherche globale dans l'en-tête (point ouvert du §13 laissé ouvert).
- **Fait aussi** (validé à l'analyse) : accès chefs et administrateurs (`GestionVoter::ACCES`) ; service `TableauDeBord` (heure de Paris, une requête par bloc, sans N+1 : test du nombre de requêtes) ; `CommandeRepository::compterValideesParJourEtPeriode()` (titre, sous-titre et graphique en une requête), `compterBrouillonsAvantCloture()`, `compterParRepas()` ; `RepasRepository::trouverCloturesEntre()` ; `DemandeClientRepository::compterEnAttente()`, `RepasRepository::compterEntre()` et `SyntheseProduction::construire()` réutilisés ; commandes d'un menu retiré écartées (décision de F5.2 : repas dépublié ou retiré à l'établissement de la commande ; période suspendue aussi, sauf pour l'historique, décision 6) ; sous-titre « Semaine du … au … · N repas servis la semaine dernière » ; boutons « Menus » (administrateurs) et « Commandes » ; production du jour : couverts, détail par période, barres par établissement de la commande (RG-6), lien « Fiche de production » ; états vides (« Rien d'urgent », « Aucune commande validée pour aujourd'hui. ») ; styles `.kpis`, `.dash`, `.fig`, `.serie-0` à `3`, `.ech`, `.bars` dans `gestion.css` ; sur mobile, indicateurs sur deux colonnes, une semaine sur deux sans libellé ; non repris de la maquette : contrats, « Commandes à valider », « Établissements actifs », « Plats les plus choisis » ; pas de migration.

### Lot L6 : expiration de session et mise en production

#### F6.1 ✅ Expiration de la session (anciennement « Paramètres »)

- **Dépend de** : F5.4
- **Description** : la session expire après 30 minutes sans requête (valeur fixe), quel que soit le rôle ; un écouteur de requête l'applique.
- **Critères** : [x] après 30 minutes d'inactivité, la requête suivante renvoie vers la connexion (sans message, décision 2) et l'utilisateur est déconnecté ; à 30 minutes tout juste, la session reste ouverte ; chaque requête repousse l'échéance.
- **Décisions** (responsable du projet, analyse de F6.1) : (1) pas d'écran de paramètres : durée d'inactivité fixée à 30 minutes dans le code, durée de conservation des commandes fixée dans la configuration (valeur choisie en F6.2), table `parametre` supprimée ; (2) simple expiration, sans message à la connexion.
- **Fait aussi** (validé à l'analyse) : `ExpirationSessionSubscriber` (requête principale, après l'ouverture de la session et avant le pare-feu, priorité 16 ; heure de la dernière requête en session, horloge `ClockInterface` ; au-delà de `DUREE_INACTIVITE`, session vidée : l'utilisateur redevient anonyme, le contrôle d'accès l'envoie sur la connexion puis le ramène sur la page demandée ; aucune session ouverte pour un visiteur sans cookie) ; sessions rangées dans `var/sessions/<environnement>`, fichiers supprimés par PHP au-delà de 30 minutes (`gc_maxlifetime: 1800`, ménage du disque seulement : PHP relit sans contrôle une session périmée que son ménage n'a pas encore supprimée) ; migration de suppression de la table `parametre` (`down()` la recrée) ; entité `Parametre`, `ParametreRepository`, `GestionVoter::PARAMETRES` et la ligne « Gérer les paramètres » de la matrice des droits supprimés.

#### F6.2 ✅ Purge des commandes

- **Dépend de** : F6.1
- **Description** : commande `jadica:commandes:purger`, suppression en masse par requête DQL (RG-18), option `--simulation` qui affiche le nombre sans supprimer ; tâche planifiée OVH quotidienne. La durée de conservation est une valeur fixe de configuration, pas un paramètre en base (décision de F6.1).
- **Critères** : [x] durée 0 = aucune suppression (testé : aucune requête) ; [x] exécution en moins de quelques secondes sur le volume réel (mesuré en local sur un volume équivalent à la copie de production, l'import F6.5 n'existant pas encore : 5 600 commandes, 84 000 plats choisis, 7 900 notifications ; 2,2 s, démarrage de la console compris).
- **Décisions** (responsable du projet, analyse de F6.2) : (1) durée de conservation de 90 jours, comptés depuis la date du repas (le graphique du tableau de bord a besoin de 84 jours) ; (2) nom `jadica:commandes:purger`, comme `jadica:utilisateur:creer` (le renommage éventuel en `2ca:` reste à trancher en F6.6) ; (3) la même commande supprime les notifications, lues ou non, de plus de 90 jours (point ouvert du §13, résolu).
- **Fait aussi** (validé à l'analyse) : paramètre `duree_conservation_commandes` (jours) dans `config/services.yaml` ; service `PurgeCommandes` (premier jour conservé = aujourd'hui à minuit, heure de Paris, moins la durée : le 12 décembre 2026, les commandes des repas d'avant le 13 septembre 2026 ; durée négative refusée ; deux suppressions dans une transaction) et résultat `BilanPurge` ; `CommandeRepository::compterDontLeRepasEstAvant()` et `supprimerDontLeRepasEstAvant()` (une requête `DELETE` avec sous-requête sur les repas, tous statuts, sans rien charger en mémoire : D-8 ; plats choisis supprimés par `ON DELETE CASCADE` ; repas conservés) ; `NotificationRepository::compterAvant()` et `supprimerAvant()` (tous destinataires) ; tâche planifiée décrite dans `docs/deploiement.md` (§8) ; pas de migration.

#### F6.3 ✅ Mentions légales et données personnelles

- **Dépend de** : F6.2
- **URL** : `/mentions-legales`, `/donnees-personnelles`
- **Description** : éditeur, hébergeur (OVH), données collectées, finalités, durées de conservation, droits des personnes ; aucun cookie autre que ceux strictement nécessaires (session et protection des formulaires contre la falsification : pas de bandeau de consentement nécessaire).
- **Critères** : [x] liens présents dans le pied de page (client ; barre latérale en gestion) et sur la page de connexion.
- **Décisions** (responsable du projet, analyse de F6.3) : (1) éditeur : 2CA Restauration, SAS au capital de 10 000 €, RCS Nice 840 937 247, siège 37 avenue Maréchal Foch, 06000 Nice (SIRET 840 937 247 00046) ; directeur de la publication : Christophe Casazza, dirigeant ; (2) contact : contact@2ca-restauration.com (donnée le 2026-12-13), aussi pour exercer les droits, en plus du courrier au siège ; e-mails envoyés par le serveur SMTP d'OVH, `ssl0.ovh.net` (`docs/deploiement.md`) ; (3) options de l'analyse acceptées : 2CA Restauration responsable du traitement, sans délégué à la protection des données ; hébergeur OVH SAS (Roubaix), données et e-mails en France ; base légale : consentement de l'inscription, consentement explicite pour le régime et les allergènes, facultatifs ; comptes et invitations conservés sans durée (dit tel quel ; purge des comptes inactifs demandée ensuite, §13) ; journaux du serveur non mentionnés ; liens limités au critère, plus le lien du consentement ; texte du consentement relu.
- **Fait aussi** (validé à l'analyse) : routes servies par le `TemplateController` de Symfony (`config/routes.yaml`), accès public (`security.yaml`) ; gabarit autonome `pages_legales/_gabarit.html.twig` sur le modèle des pages d'erreur (sans messages flash : aucune session ni aucun cookie pour un visiteur ; retour à l'accueil ou à la connexion) ; liens communs `pages_legales/_liens.html.twig` ; pied de page client désormais affiché sur mobile, réduit aux liens légaux ; `ConsentementType` (case obligatoire de l'inscription et de l'activation d'une invitation, libellé HTML avec lien vers « Données personnelles » dans un nouvel onglet) ; le thème des formulaires respecte `label_html` pour les cases à cocher.

#### F6.4 ✅ Purge des comptes inactifs

- **Dépend de** : F6.3
- **Origine** : demande du responsable du projet (2026-12-13), placée avant l'import pour que celui-ci vise le schéma définitif (l'import devient F6.5, la bascule F6.6).
- **Description** : un compte qui ne s'est pas connecté depuis 1 an est supprimé, avec ses commandes, comme une suppression par l'utilisateur (`SuppressionCompte`). Un e-mail le prévient 1 mois avant la suppression ; un e-mail lui confirme la suppression. Lancée par une tâche planifiée OVH quotidienne. « Données personnelles » (F6.3) est mise à jour.
- **Critères** : [x] un compte inactif depuis 11 mois reçoit un seul e-mail d'avertissement ; [x] un compte averti depuis 1 mois et toujours inactif est supprimé et reçoit l'e-mail de confirmation ; [x] un compte qui se reconnecte n'est pas supprimé ; [x] le dernier administrateur actif n'est jamais supprimé (ni averti).
- **Décisions** (responsable du projet, analyse de F6.4) : (1) un compte jamais connecté compte depuis sa date de création ; (2) tous les rôles sont concernés, seul le dernier administrateur actif est protégé ; (3) les comptes désactivés sont exclus (RG-23 : leurs commandes restent ; un administrateur peut les supprimer) ; (4) une reconnexion pendant le préavis annule la suppression ; (5) seconde commande `jadica:comptes:purger`, seconde tâche planifiée OVH à 3 h 15 ; (6) les invitations, utilisées ou non, sont supprimées 90 jours après leur expiration (`duree_conservation_commandes`, 0 = jamais) ; (7) durées en configuration : `duree_inactivite_comptes: 365` et `preavis_suppression_comptes: 30` (jours) dans `config/services.yaml`.
- **Fait aussi** (validé à l'analyse) : colonne `utilisateur.date_avertissement_inactivite` (migration), vidée par `Utilisateur::setDerniereConnexion()` (donc par `DerniereConnexionSubscriber`) ; service `PurgeComptesInactifs` et résultat `BilanPurgeComptes` (avertis, supprimés, épargnés, e-mails non envoyés, invitations) ; avertissement à 335 jours (durée moins préavis) d'inactivité (dernière connexion, sinon création), enregistré seulement si l'e-mail est parti (retenté le lendemain sinon) ; suppression des comptes avertis depuis 30 jours par `SuppressionCompte` (commandes comprises), les moins récemment actifs d'abord, puis e-mail de confirmation (la suppression a lieu même s'il ne part pas) ; décompte des administrateurs restants, pour que la simulation annonce exactement la purge ; administrateur épargné : avertissement annulé, et désactiver un compte annule aussi son avertissement (revue de F6.4) ; `UtilisateurRepository::trouverInactifsAAvertir()`, `trouverInactifsASupprimer()`, `InvitationRepository::compterExpireesAvant()`, `supprimerExpireesAvant()` (une requête `DELETE`) ; commande `jadica:comptes:purger --simulation`, en échec si un e-mail n'est pas parti (rapport de la tâche planifiée) ; e-mails `compte_inactif` et `compte_supprime` (HTML et texte, §9) ; « Données personnelles » : suppression des comptes inactifs et durée des invitations ; `docs/deploiement.md` §9 ; pas d'écran.

#### F6.5 ✅ Import des données de l'ancienne application

- **Dépend de** : F6.4 (anciennement F1.6, déplacée pour viser le schéma définitif)
- **Description** : commande `jadica:donnees:importer` qui lit l'ancienne base (connexion Doctrine secondaire `ancienne`, définie par `ANCIENNE_DATABASE_URL`) et écrit dans la nouvelle. Idempotente : elle vide les tables cibles avant d'importer.
- **Copie de la base de production** : dans le dossier `dump/` à la racine du projet, exclu de git (`.gitignore`). Ne jamais la committer ni la copier ailleurs dans le dépôt.
- **Ancien schéma** : migrations du dépôt `2ca` (`src/Migrations/`). Les mots de passe y sont hachés avec l'algorithme `auto` (bcrypt ou argon2), vérifiables par le hacheur actuel.
- **Correspondance** :

| Ancienne table | Nouvelle | Points d'attention |
| --- | --- | --- |
| `user` | `utilisateur` | Rôles : `ROLE_USER` → `ROLE_UTILISATEUR`, `ROLE_CHIEF` → `ROLE_CHEF`. Mots de passe hashés repris tels quels. `reinit_token` ignoré. |
| `establishment` | `etablissement` | `label` → `libelle`, `enable` → `actif` |
| `period` | `periode` | `start_time` → `heure_debut`, `book_time_limit` → `delai_reservation` |
| `dish_category` | `categorie_plat` | `dish_limit` → `limite_choix` ; `obligatoire` à faux, sauf la catégorie « Plats » |
| `dish` (libellés) | `plat` | Un `Plat` par couple (libellé normalisé, catégorie), sans doublons |
| `dish` (par repas) | `plat_repas` | Lien entre le repas et le plat dédoublonné ; `visible = 0` → non importé |
| `meal` + `meal_establishment` | `repas` | `book_date_limit` → `date_limite`, `published` → `publie` |
| `orders` + `order_dish` | `commande` | `validation_date` non nulle → `validee`, sinon `brouillon`. `comment` → `remarque` (tronquée à 140). Liens vers des plats d'un **autre repas** ignorés et comptés (D-5). |
| `customer_request` | `demande_client` | Statut `en_attente` |
| `notification` | (non importé) | |
| `configuration` | (non importé) | Plus de paramètres en base (décision de F6.1) ; les secrets ne sont pas repris. |

- **Critères** :
  - [x] Rapport en fin d'import : nombre de lignes lues, importées et ignorées par table, avec la raison.
  - [x] Les comptages concordent avec l'ancienne base (hors lignes ignorées justifiées) : pour chaque table, lues = importées + ignorées (testé) ; sur la copie de production, 369 comptes, 9 établissements, 2 périodes, 5 catégories, 732 repas, 557 plats créés, 12 439 plats proposés, 401 commandes, 1 967 plats choisis, 16 demandes.
  - [x] Un ancien utilisateur se connecte avec son mot de passe actuel (test fonctionnel avec un mot de passe haché en argon2i, comme tous ceux de l'ancienne base ; haché de nouveau à la connexion).
  - [x] Testée sur une copie de la base de production (8 décembre 2026, chargée en local dans `jadica_ancienne`, 17 s) ; la copie n'est jamais versionnée.
- **Décisions** (responsable du projet, analyse de F6.5, 2026-12-13) : (1) commande `jadica:donnees:importer` ; (2) établissements, périodes et catégories : les actifs seulement ; « Midi » devient « Déjeuner » (position 1), « Soir » devient « Dîner » (position 2) ; la catégorie « Plats » garde son libellé et est la seule obligatoire ; (3) repas des périodes actives depuis le 1er janvier 2026 (date du repas), proposés à au moins un établissement actif ; les plats sont créés à partir des plats proposés dans ces repas (catégories actives), sans doublon (libellé débarrassé des espaces, sans tenir compte des majuscules ni des accents, par catégorie), tous actifs, illustrés d'après leur intitulé (`SuggestionIllustration`, abandonnée le 13 décembre 2026 : les plats importés sont sans photo, donc illustrés par l'assiette 2CA, voir §4) ; plats par défaut des catégories ignorés ; repas en double (date, période, établissement) importés tels quels et signalés dans le rapport ; (4) commandes des repas importés depuis le 1er septembre 2026 ; remarque tronquée à 140 caractères ; commandes hors RG-7 ou RG-8 et commandes vides importées telles quelles et comptées ; (5) demandes client en attente : celles des comptes qui ne sont ni clients ni membres de l'équipe, la plus récente par compte ; (6) tous les comptes importés ; administrateurs et chefs, avec ou sans commande, sans dernière connexion (inactivité comptée depuis l'import) ; pour les autres, dernière connexion = dernière modification de la commande la plus récente du compte (tout l'historique) ; sans commande, les comptes dont la dernière demande client a moins de 3 mois (seul indice d'une inscription récente) sans dernière connexion ; les autres, réputés abandonnés, reçoivent une dernière connexion à la date de l'import moins `duree_inactivite_comptes` (avertis la première nuit, supprimés 30 jours après sans connexion, F6.4) ; date de création = date de l'import.
- **Fait aussi** (validé à l'analyse) : seconde connexion DBAL `ancienne` (`ANCIENNE_DATABASE_URL`, `.env` : base locale `jadica_ancienne` ; CI : même serveur MySQL) ; service `Import\ImportAncienneApplication` (lecture en flux, écriture DBAL par lots de 500 lignes dans une transaction ; tables vidées par `DELETE` dans l'ordre des clés étrangères, référentiel des allergènes conservé ; identifiants d'origine conservés, plat proposé = identifiant de l'ancien plat de repas, plats numérotés à partir de 1 ; e-mails en minuscules, textes débarrassés des espaces, régime « aucun », toutes les notifications activées, position des plats proposés par catégorie dans l'ordre de l'ancienne base, ni plat du jour ni suggestion) et `Import\RapportImport` (lues, importées, ignorées par raison, plats créés, signalements : dates d'activité des comptes, repas en double, commandes hors des règles) ; commande `jadica:donnees:importer` (confirmation, `--force`) ; `docs/deploiement.md` §10 ; base de test de l'ancienne application (`tests/Fixtures/ancienne_base.sql`, structure seule, trait `tests/Outillage/AncienneBase`, hors des transactions de DAMA) ; pas de migration ni d'écran.

#### F6.6 ⬜ Recette complète et bascule

- **Dépend de** : toutes les fonctionnalités précédentes
- **Description** :
  1. Recette complète sur le sous-domaine, avec les données réelles importées (F6.5).
  2. Choix d'un créneau sans repas réservable proche.
  3. Mise en maintenance de l'ancienne application.
  4. Sauvegarde de l'ancienne base et de l'ancien dossier, une fois l'ancienne application fermée.
  5. Import final, depuis l'ancienne base ou depuis la sauvegarde du jour J (jamais une sauvegarde plus ancienne, ni la copie du 8 décembre), vérification des comptages.
  6. Bascule du domaine `www.2ca-sdis.com` sur le dossier de la nouvelle application.
  7. Vérification : connexion, menus, commande, production.
  8. Arrêt de l'ancienne application (dossier conservé hors ligne quelques mois).
- **Critères** : [ ] procédure écrite dans `docs/bascule.md` et répétée en recette ; [ ] retour arrière possible (ancien dossier et ancienne base intacts).
- **Décisions** (responsable du projet, analyse de F6.6, 2026-12-19) : (1) F6.6 est préparée et répétée en local sans attendre la recette ; elle reste ⬜ jusqu'à la répétition en recette et la bascule réelle sur OVH, faites par le responsable du projet ; (2) les commandes console gardent le préfixe `jadica` (point ouvert du §13, fermé) ; (3) les anciennes adresses sont redirigées de façon permanente : `/login` → `/connexion`, `/registration` → `/inscription`, `/booking` et tout ce qui suit → `/menus`, `/profile` → `/mon-compte`, `/reinitialization/start` → `/mot-de-passe-oublie` ; (4) la page de maintenance de l'ancienne application et sa règle `.htaccess` sont versionnées dans `docs/bascule/` et copiées à la main dans l'ancien dossier le jour J (le dépôt `2ca` n'est pas modifié) ; (5) la purge des comptes inactifs est planifiée une semaine après la bascule, une fois les convives prévenus (environ 300 avertissements la première nuit) ; la purge des commandes dès le jour J ; (6) la branche `main` est créée depuis `develop` en local, poussée seulement sur demande du responsable du projet ; (7) l'ancienne application est sur le même hébergement OVH : la bascule change le dossier du multisite, sans toucher aux DNS ; (8) après F6.6 (2026-12-19) : l'import final porte sur les données du jour J, l'ancienne application d'abord fermée puis sauvegardée (étapes 2 à 4 réordonnées) ; il lit soit l'ancienne base (source A), soit la sauvegarde du jour J rechargée dans une base temporaire dont l'empreinte est comparée à celle de l'ancienne base (source B) ; une sauvegarde de la veille ne convient pas (commandes perdues).
- **Fait** : guide `docs/bascule.md` (recette complète, préparation de la production, sauvegardes et empreinte `CHECKSUM TABLE` de l'ancienne base, choix du créneau par les clôtures des 48 h, fermeture, import final et comptages, bascule du multisite, vérifications, retour arrière, après la bascule, tableau de suivi du jour J) ; page de maintenance autonome `docs/bascule/maintenance.html` (charte, thème clair et sombre, sans ressource externe) et règle `docs/bascule/htaccess-maintenance` (503 sur toute adresse, `Retry-After`, `no-store`) ; redirections permanentes des anciennes adresses (`config/routes.yaml`, `RedirectController` de Symfony, publiques dans `security.yaml`, GET et HEAD seulement, paramètres non repris) ; renvois depuis `docs/deploiement.md` (pas d'administrateur créé en production, purge des comptes une semaine après la bascule, aucune purge en recette sur les vrais comptes) ; répétition locale complète (`docs/bascule.md`, §10) ; branche `main` créée en local depuis `develop`, non poussée ; pas de migration ni d'écran applicatif.
- **Reste à faire** (responsable du projet, sur le serveur) : installer la recette (F0.6), y faire la recette complète et la répétition (`docs/bascule.md`, §1) et cocher le premier critère ; faire la bascule (§2 à 8), cocher le second critère et passer F6.6 à ✅.

---

## 13. Points ouverts

À trancher avant de développer la fonctionnalité concernée.

| Fonctionnalité | Question |
| --- | --- |
| Hors lot | La recherche globale de l'en-tête gestion (convive, commande, plat) est-elle à développer ? Non faite en F5.1 ni en F5.4 (décisions des analyses : la recherche de la liste des commandes suffit pour l'instant) ; laissée ouverte, à développer seulement si le responsable du projet le demande. |
| F0.6 | À vérifier au premier déploiement : PHP 8.4 disponible sur l'offre OVH et pris en compte par `.ovhconfig` placé à la racine du projet alors que le multisite pointe sur `public/` ; détection du HTTPS derrière le proxy OVH (sinon `trusted_proxies`) ; pare-feu applicatif OVH : `http.firewall=none` (actuel) ou `security` (plus protecteur, risque de faux positifs sur les formulaires) ; depuis F3.4 : extensions PHP `gd` (obligatoire) et `exif` (facultative, orientation des photos) actives, `upload_max_filesize` et `post_max_size` d'au moins 2 Mo, `memory_limit` d'au moins 256 Mo (décodage d'une photo de 24 mégapixels, revue de F3.4), dossier `public/medias/plats/` accessible en écriture par PHP et conservé d'un déploiement à l'autre (hors de git) ; depuis F5.3 : extensions PHP `dom` et `mbstring` actives (dompdf) ; depuis F6.1 : dossier `var/sessions/` accessible en écriture par PHP (un déploiement qui le vide déconnecte tout le monde) ; depuis F6.2 : la tâche planifiée OVH accepte-t-elle des arguments après le chemin du script (`bin/console jadica:commandes:purger`) ? Sinon, script shell hors du dépôt (`docs/deploiement.md`, §8) ; depuis F6.4 : seconde tâche planifiée `jadica:comptes:purger` à 3 h 15 (`docs/deploiement.md`, §9) ; depuis F6.5 : PHP sait vérifier les mots de passe argon2i de l'ancienne application (`PASSWORD_ARGON2I`), version MySQL de la nouvelle base à reporter dans `DATABASE_URL` (l'ancienne base tourne sous MySQL 8.0.46), accès à l'ancienne base pour l'import (`ANCIENNE_DATABASE_URL`, `docs/deploiement.md`, §10) ; depuis F6.6 : module Apache `mod_headers` (en-têtes `Retry-After` et `Cache-Control` de la page de maintenance ; sans lui, la page s'affiche quand même avec le code 503). |

---

## 14. Journal de passation

Une entrée par fonctionnalité terminée, la plus récente en haut. Le développeur suivant lit d'abord la dernière entrée.

Modèle d'entrée :

```markdown
### <date> · F<numéro> <titre> · <nom du développeur>

- **Réalisé** : ce qui a été livré, en quelques lignes.
- **Revue de F<numéro précédent>** : ce qui est conforme ; défauts trouvés (code, bonnes pratiques, tests manquants) et corrections apportées.
- **Décisions prises** : choix faits faute de réponse dans ce document (reportés aussi au §13).
- **Points d'attention pour la suite** : ce que le développeur suivant doit savoir.
```

### 2026-12-22 · F3.10 Duplication des menus d'une plage de dates · Claude

- **Réalisé** : page « Dupliquer une plage de dates », ouverte depuis le planning (`DuplicationPlageType`, `SaisieDuplicationPlage`) ; `DuplicationRepas::dupliquerPlage()`, extraite de `dupliquerSemaine()` ; `RepasRepository::trouverEntre()`, extraite de `trouverSemaine()` ; bilan limité à 5 cases ignorées détaillées. Pas de migration.
- **Revue de F3.9** : **non faite**, à la demande du responsable du projet ; elle reste à faire avec celle de F3.10.
- **Tests** : intégration (`DuplicationRepasTest` : bornes, autre jour de la semaine, changement d'heure, conflit par établissement, RG-1, D-5, plages inversées, qui se chevauchent ou se touchent) ; fonctionnels (`PlanningTest` : accès réservé, copie depuis le planning, bilan abrégé, saisies refusées, jeton, bornes permises).
- **Vérifié dans le navigateur** : refus d'un chevauchement et copie de deux semaines (20 repas copiés, 8 cases ignorées, aucun doublon) en thème sombre, formulaire sur mobile en thème clair ; compte et copies de test supprimés ensuite.
- **Décisions prises** : (2) à (6) de F3.10 (§12).
- **Points d'attention pour la suite** : les copies restent des brouillons, à publier semaine par semaine (F3.6).

### 2026-12-20 · F3.9 Plats par défaut d'une catégorie · Claude

- **Réalisé** : case `Plat::parDefaut` (migration réversible, passée en descente puis en montée) ; panneau « Plats par défaut » sur la fiche d'une catégorie (recherche et ajout, retrait) ; `GestionRepas::creer()` propose d'office les plats par défaut actifs des catégories actives, par intitulé ; message de création avec le nombre de plats ajoutés ; `Plat::setCategorie()` retire le statut au changement de catégorie.
- **Revue de F6.6** : non faite : F6.6 n'est pas terminée (⬜ jusqu'aux opérations sur le serveur) ; signalé au responsable du projet, qui ne l'a pas demandée.
- **Tests** : unitaire (`PlatTest` : statut perdu au changement de catégorie) ; intégration (`PlatRepositoryTest`, `GestionCategoriesTest`, `GestionRepasTest`, `GestionPlatsTest`, `DuplicationRepasTest` : rien d'ajouté à une copie) ; fonctionnels (`GestionCategoriesTest` : accès réservé, recherche, ajout, retrait, CSRF, refus, 404 ; `GestionRepasTest` : nouveau repas avec ses plats par défaut). `composer qualite` vert.
- **Vérifié à la main** : fiche d'une catégorie sur ordinateur (clair) et mobile (sombre), ajout et retrait, création d'un repas qui reçoit le plat par défaut ; administrateur local temporaire, repas de test et statut de test supprimés ensuite.
- **Décisions prises** : celles du responsable du projet (§12, F3.9). Faute de précision : les plats par défaut sont ajoutés à la création seulement (modifier les plats par défaut ne touche pas les repas existants).
- **Points d'attention pour la suite** : après la bascule, saisir les plats par défaut de chaque catégorie (ceux de l'ancienne application ne sont pas importés).

### 2026-12-20 · Correction : CI en échec sur l'import d'illustration · Claude

- **Constat** : premier passage en CI du commit bdf3547 (illustrations), poussé avec F6.6 ; `ImportIllustrationTest` échoue (coin à 126 au lieu de 127 : pas tout à fait transparent), alors qu'il passe en local.
- **Cause** : `imagescale()` de la libgd 2.3.3 du système (CI, et probablement les serveurs) rend une zone entièrement transparente avec un alpha de 126 ; la libgd intégrée à PHP (conteneur de développement, 2.0.35) garde 127. Reproduit dans un conteneur Ubuntu 24.04 ; l'encodage WebP n'y est pour rien.
- **Correction** : `ImportIllustration` redimensionne par `imagecopyresampled()` sur un fond transparent : même résultat avec les deux versions (vérifié). L'assiette `neutre.webp` déjà livrée, produite avec la libgd intégrée, n'est pas à refaire. `composer qualite` vert (915 tests).

### 2026-12-19 · Complément de F6.6 : import sur les données du jour J · Claude

- **Demande du responsable du projet** : l'import de la bascule porte sur les données du jour J (ou d'une sauvegarde de ce jour), pas sur la copie du 8 décembre.
- **Réalisé** : `docs/bascule.md` réordonné : choix du créneau et fermeture (§3), **puis** sauvegardes, l'ancienne application fermée (§4), puis import (§5) ; deux sources pour l'import, l'ancienne base (A) ou la sauvegarde du jour J rechargée dans une base temporaire (B), dont l'empreinte est comparée à celle de l'ancienne base ; une sauvegarde de la veille est écartée (commandes perdues entre elle et la fermeture) ; les chiffres de la copie du 8 décembre ne sont plus que des ordres de grandeur ; renvois, tableau de suivi et §8 (base temporaire supprimée) mis à jour. Étapes 2 à 5 de F6.6 réordonnées et décision (8) au §12 ; `docs/deploiement.md` §10 complété.
- **Vérifié** : en local, une sauvegarde `mysqldump` de la copie rechargée dans une autre base donne des empreintes identiques (seconde colonne de `CHECKSUM TABLE`, sans le nom de la base).

### 2026-12-19 · F6.6 Recette complète et bascule (préparation) · Claude

- **Réalisé** :
  - Guide `docs/bascule.md` : les huit étapes du §12, avec commandes, contrôles et tableau de suivi du jour J ; retour arrière (multisite remis sur l'ancien dossier, maintenance retirée, ancienne base seulement lue : empreinte `CHECKSUM TABLE` avant et après l'import).
  - Page de maintenance de l'ancienne application et sa règle `.htaccess` (`docs/bascule/`), à copier à la main dans son dossier `public/` le jour J.
  - Redirections permanentes des anciennes adresses (`/login`, `/registration`, `/booking…`, `/profile`, `/reinitialization/start`) ; `docs/deploiement.md` renvoie au guide.
  - Décisions de l'analyse reportées au §12 ; point ouvert du préfixe des commandes fermé (`jadica` gardé, F0.3 mis à jour).
- **Vérification de F6.5** : sa revue était déjà faite et commitée (66af542, entrée ci-dessous). Revérifié : `composer qualite` vert (905 tests), migrations à jour, schéma valide ; code des commits hors fonctionnalité bdf3547 et 901aeb2 relu (plus aucune trace des formes et couleurs, migration réversible) ; page de connexion et fiches plats importées (assiette 2CA) vues dans le navigateur, avec un administrateur local temporaire, supprimé ensuite. Rien à corriger.
- **Critères** : non cochés, par décision (1) : procédure écrite et répétée **en local** seulement ; retour arrière vérifié en local (ancienne base intacte, ancien dossier factice rouvert à l'identique).
- **Tests** : fonctionnel (`AnciennesAdressesTest` : chaque ancienne adresse en 301 vers la nouvelle, sans session ni paramètre repris ; un visiteur arrive sur la connexion, un client sur ses menus ; les autres anciennes adresses restent en 404 ; un `POST /login` n'est pas redirigé). `composer qualite` vert (915 tests).
- **Vérifié à la main** (répétition locale, `docs/bascule.md` §10) : `bin/deployer` en production sur base vide dans un conteneur jetable (23 s) ; import de la copie du 8 décembre 2026 en 1,8 s, comptages identiques à F6.5, empreinte de l'ancienne base identique ; simulations des purges (89 commandes, 294 comptes avertis) ; redirections et 404 sous Apache ; tableau de bord, commandes et synthèse de production sur les données importées ; fermeture et réouverture d'un ancien dossier factice (503, page de maintenance sur ordinateur et mobile, clair et sombre, en-têtes avec `mod_headers`). Conteneurs, base de répétition et compte temporaire supprimés ensuite.
- **Décisions prises** : celles du responsable du projet (§12). Faute de précision : redirections limitées à GET et HEAD (un ancien formulaire envoyé en POST reçoit 405) et sans reprise des paramètres de l'ancienne adresse ; créneau de bascule à plus de 2 heures de toute clôture ; retour arrière jugé possible le jour même seulement (les commandes passées ensuite dans la nouvelle application ne seraient pas reprises dans l'ancienne).
- **Points d'attention pour la suite** :
  - Toutes les fonctionnalités du §12 sont développées ; F0.6 et F6.6 restent ⬜ jusqu'aux opérations sur le serveur (voir leurs « Reste à faire »).
  - La branche `main` n'existe qu'en local : la pousser sur GitHub avant le premier déploiement de la production (`docs/bascule.md`, §2), sur décision du responsable du projet.
  - Les commandes de la copie du 8 décembre vieillissent : au jour J, la première purge supprimera davantage de commandes importées (89 au 19 décembre) ; le tableau de bord a besoin de 84 jours d'historique.
  - La base de développement garde le compte `recette@exemple.test` (administrateur, créé le 9 décembre), laissé tel quel.

### 2026-12-14 · Revue de F6.5 Import des données de l'ancienne application · Claude

- **Conforme** : correspondance des tables et six décisions de l'analyse respectées ; une seule transaction, écriture par lots, aucune requête N+1 ; toutes les tables de la nouvelle base vidées dans l'ordre des clés étrangères, allergènes conservés ; dates cohérentes (PHP à l'heure de Paris) ; confirmation ou `--force` ; guide de déploiement §10 à jour. Import de la copie de production rejoué dans une base temporaire, après les commits des illustrations (bdf3547, 901aeb2) : comptages identiques à ceux du §12, 3 s, schéma valide. Vérifié dans le navigateur (administrateur local temporaire, supprimé ensuite) : planning, liste des commandes, 557 fiches plats illustrées par l'assiette 2CA, utilisateurs et dates d'activité.
- **Défauts corrigés** :
  - (mineur, documentation) Le commentaire de `ImportAncienneApplication` et la décision (3) de F6.5 disaient les plats importés « illustrés d'après leur intitulé » : `SuggestionIllustration` a été supprimée par bdf3547, les plats importés sont sans photo (assiette 2CA). La décision (2) de F3.4 (formes et couleurs) est marquée abandonnée.
- **Tests ajoutés** (`ImportAncienneApplicationTest`) : commande sans utilisateur et seconde commande d'un même compte pour un même repas, ignorées avec leur raison, ainsi que leurs plats choisis ; une erreur pendant l'import (deux anciens comptes dont les e-mails ne diffèrent que par des espaces) laisse la nouvelle base intacte, comme l'annonce le §10 du guide. `composer qualite` vert (905 tests).
- **Signalé** : les commits bdf3547 et 901aeb2 (illustrations, page de connexion), faits à la demande du responsable du projet hors fonctionnalité, n'ont pas d'entrée dans ce journal ; §4 et §6 sont à jour. Juste après ces commits, `composer analyse` a dépassé le délai de 300 s de Composer (cache de PHPStan à reconstruire) ; relancé avec `COMPOSER_PROCESS_TIMEOUT=0`, il passe.

### 2026-12-13 · F6.5 Import des données de l'ancienne application · Claude

- **Réalisé** :
  - Commande `jadica:donnees:importer` (confirmation, `--force`) et service `ImportAncienneApplication` : lit l'ancienne base par une seconde connexion DBAL (`ANCIENNE_DATABASE_URL`) et remplace, dans une seule transaction, toutes les données de la nouvelle (sauf les allergènes) selon les décisions de l'analyse (voir F6.5 au §12).
  - Rapport (`RapportImport`) : lignes lues, importées et ignorées par ancienne table, avec la raison ; plats créés ; dates d'activité des comptes ; repas en double ; commandes hors des règles actuelles.
  - Configuration : connexion `ancienne` (`config/packages/doctrine.yaml`, `.env`, CI), exclue des transactions de DAMA en test ; guide de déploiement §10 (procédure, vérifications) et §9 (effet sur la purge des comptes).
- **Revue de F6.4** : voir l'entrée « Revue de F6.4 » ci-dessous (commit 14144f4).
- **Critères** : remplis (voir F6.5 au §12).
- **Tests** : intégration (`ImportAncienneApplicationTest`, sur un jeu de données qui passe par chaque raison d'ignorer une ligne : comptages et équilibre de chaque table ; référentiels actifs, renommage et ordre des périodes, catégorie obligatoire ; comptes, e-mails, rôles, établissement non importé, dates d'activité des cinq cas ; demandes en attente ; repas depuis le 1er janvier, doublons signalés ; plats dédoublonnés sans tenir compte des espaces, majuscules et accents, illustrations ; positions ; commandes depuis le 1er septembre, remarque tronquée, liens D-5 et plats masqués ignorés ; signalement RG-7 et RG-8 ; relance identique ; invitations et notifications effacées, allergènes conservés) ; commande (`ImporterDonneesCommandTest` : refus, mode non interactif sans `--force`, rapport, `--force`) ; fonctionnel (`ConnexionCompteImporteTest` : connexion avec un mot de passe argon2i repris, haché de nouveau ; mauvais mot de passe refusé). `composer qualite` vert (971 tests).
- **Vérifié à la main** : import de la copie de production du 8 décembre 2026 en 17 s ; comptages conformes à l'analyse ; schéma valide ; simulations des purges : 294 comptes seraient avertis (242 sans activité connue, 52 dont la dernière commande a plus de 335 jours), 62 commandes d'avant le 14 septembre supprimées ; planning, liste des commandes, fiches plats illustrées et demandes en attente affichés dans le navigateur, avec un administrateur local temporaire, supprimé ensuite. La base de développement contient désormais les données importées (l'ancienne a été sauvegardée hors du dépôt pendant la session).
- **Décisions prises** : celles du responsable du projet (§12, dont les inscrits de moins de 3 mois épargnés, sur question posée pendant le développement : deux comptes inscrits en octobre et décembre 2026, sans commande, auraient été supprimés). Faute de précision : une remarque tronquée se termine par « … » (140 caractères en tout) ; le libellé d'un plat dédoublonné est celui de sa première occurrence ; un compte rattaché à un établissement non importé est importé sans établissement ; les demandes et commandes d'un établissement non importé sont ignorées ; une seconde commande d'un même compte pour un même repas serait ignorée (aucune dans la copie).
- **Points d'attention pour la suite** :
  - F6.6 : la première nuit après l'import, la purge des comptes inactifs enverra environ 300 e-mails d'avertissement d'un coup (§9 du guide) ; prévenir les clients, ou décaler la tâche planifiée, si ce n'est pas souhaité. La purge des commandes supprimera aussi les commandes de plus de 90 jours.
  - F6.6 : six paires de repas en double (rapport de l'import) sont à corriger à la main après l'import final.
  - F0.6 : vérifier chez OVH que PHP vérifie les mots de passe argon2i (§13).

### 2026-12-13 · Revue de F6.4 Purge des comptes inactifs · Claude

- **Conforme** : critères et sept décisions de l'analyse réalisés ; logique dans `PurgeComptesInactifs`, suppression déléguée à `SuppressionCompte`, sélections et `DELETE` des invitations sans N+1 ; e-mails HTML et texte conformes au §9 ; simulation fidèle ; commande en échec si un e-mail ne part pas ; migration réversible. `composer qualite` vert (952 tests) avant corrections. « Données personnelles » relue dans le navigateur.
- **Défauts corrigés** :
  - (moyen) Le dernier administrateur actif, averti quand il en restait un autre (deux administrateurs inactifs sont avertis tous les deux), gardait sa date d'avertissement une fois épargné : le jour où un autre administrateur arrivait, il était supprimé la nuit suivante sans nouveau préavis. Son avertissement est désormais annulé quand il est épargné (`Utilisateur::annulerAvertissementInactivite()`), et il n'est compté qu'une fois par purge.
  - (moyen) Un compte averti, désactivé puis réactivé gardait son ancienne date d'avertissement et pouvait être supprimé dès la nuit suivant la réactivation, sans préavis. Désactiver un compte (`Utilisateur::setActif(false)`) annule maintenant l'avertissement.
  - (mineur) « Données personnelles » ne citait pas la nouvelle donnée conservée (date de l'e-mail d'avertissement) : ajoutée à « Données collectées ».
  - (mineur, documentation) Le §6 citait `Plat::FORME_PAR_DEFAUT`, supprimée par le commit e16b4eb.
- **Tests ajoutés** : `UtilisateurTest` (désactiver vide l'avertissement ; annulation) ; `PurgeComptesInactifsTest` (administrateur épargné, puis averti de nouveau à l'arrivée d'un autre ; compte désactivé puis réactivé averti de nouveau) ; `PagesLegalesTest` (nouvelle donnée). `composer qualite` vert (955 tests).
- **Signalé** : le commit e16b4eb « Assiette neutre : fourchette, toque et couteau » (un plat sans forme est dessiné par une assiette neutre à part, `Plat::getFormeIllustration()` peut renvoyer null), placé entre la revue de F6.3 et F6.4, est hors périmètre et n'a pas d'entrée dans ce journal ; ses tests passent, laissé tel quel.

### 2026-12-13 · F6.4 Purge des comptes inactifs · Claude

- **Réalisé** :
  - Commande `jadica:comptes:purger` (`PurgerComptesCommand`, option `--simulation`) et service `PurgeComptesInactifs` : avertissement unique par e-mail à 335 jours sans connexion (ou depuis la création), suppression avec les commandes (`SuppressionCompte`) 30 jours après l'avertissement sans reconnexion, e-mail de confirmation ; dernier administrateur actif ni averti ni supprimé ; comptes désactivés exclus ; invitations expirées depuis 90 jours supprimées.
  - Colonne `utilisateur.date_avertissement_inactivite` (migration `Version20261213105309`), vidée à chaque connexion.
  - E-mails `compte_inactif` et `compte_supprime` ; « Données personnelles » mise à jour ; paramètres `duree_inactivite_comptes` et `preavis_suppression_comptes` ; tâche planifiée décrite dans `docs/deploiement.md` (§9).
- **Revue de F6.3** : voir l'entrée « Revue de F6.3 » ci-dessous (commit 9719fb9) : conforme, une clé de traduction inutilisée supprimée.
- **Critères** : remplis et testés (voir F6.4 au §12).
- **Tests** : unitaire (`UtilisateurTest` : la connexion vide la date d'avertissement) ; intégration (`PurgeComptesInactifsTest` : durées configurées ; avertissement à la borne de 335 jours et pas une minute après, contenu de l'e-mail, un seul avertissement ; compte jamais connecté compté depuis sa création ; suppression à la borne de 30 jours, commandes supprimées, compte en préavis conservé, confirmation ; reconnexion ; dernier administrateur actif ni supprimé ni averti, administrateur désactivé non compté ; de deux administrateurs inactifs, le plus récemment connecté conservé, simulation identique à la purge ; comptes désactivés ; e-mails impossibles : avertissement non enregistré, suppression faite, échecs comptés ; simulation sans effet ; invitations utilisées ou non expirées depuis 90 jours, à la minute près) ; commande (`PurgerComptesCommandTest` : messages, nombres, seconde exécution sans effet, code d'échec si un e-mail ne part pas) ; fonctionnels (`ControleAccesTest` : se connecter annule la suppression ; `PagesLegalesTest` : nouvelles durées). `composer qualite` vert (952 tests).
- **Vérifié à la main** : simulation sur la base de développement (rien à faire) ; compte jetable créé en SQL, averti puis supprimé par deux purges réelles, e-mails relus dans Mailpit (HTML et texte) ; migration descendue puis remontée, schéma valide.
- **Décisions prises** : voir F6.4 au §12 (sept décisions du responsable du projet). Faute de précision : les échéances se comptent à l'instant près (pas à minuit) ; l'e-mail annonce la suppression « à partir du » jour d'échéance (la tâche passe une fois par jour) ; la commande échoue si un e-mail ne part pas, pour que la tâche planifiée OVH envoie son rapport.
- **Points d'attention pour la suite** :
  - F6.5 : les comptes importés n'ont ni date de création ni dernière connexion d'origine (question ajoutée au §13) ; les invitations expirées depuis 90 jours disparaissent aussi de la liste « en attente » de F2.5.
  - F0.6 : planifier la seconde tâche (3 h 15) au premier déploiement.

### 2026-12-13 · Revue de F6.3 Mentions légales et données personnelles (et de son complément) · Claude

- **Conforme** : deux pages publiques servies par le `TemplateController`, sans session ni cookie pour un visiteur ; contenu conforme aux décisions de l'analyse et au complément (éditeur, directeur, hébergeur, adresse de contact en `mailto:`, durées de 90 jours et de 30 minutes, cookies, droits, CNIL) ; liens dans le pied de page client (aussi sur mobile), la barre latérale gestion et sous la connexion ; `ConsentementType` partagé, `label_html` sûr (seule l'adresse générée par le routeur est insérée) ; lien du consentement en nouvel onglet sans fuite du jeton d'invitation (`Referrer-Policy: no-referrer` déjà posé par `InvitationController`). Tests de `PagesLegalesTest`, `InscriptionTest` et `ActivationInvitationTest` probants. `composer qualite` vert (936 tests).
- **Vérifié à la main** : connexion (sombre), « Données personnelles » (sombre, ordinateur), « Mentions légales » (clair, mobile).
- **Défaut corrigé** (mineur) : clé de traduction `mot_de_passe_oublie.email_contact`, doublon inutilisé de `pages_legales.email_contact` ajouté par le complément, supprimée.
- **Signalé** : le commit du complément contient aussi une retouche hors périmètre de l'illustration des pâtes (`GenerateurAssiette::pates()`, brin de persil retiré), non consignée ; laissée telle quelle.

- **Décision du responsable du projet** : la purge des comptes sans connexion depuis 1 an (avertissement par e-mail 1 mois avant, e-mail de confirmation) est une nouvelle fonctionnalité, placée avant l'import : F6.4. L'import devient F6.5, la recette complète et la bascule F6.6.
- **Réalisé** : F6.4 décrite au §12 (description, critères, questions pour l'analyse) ; numéros mis à jour dans les sections 0 à 13 et dans un commentaire de `src/Entity/Plat.php`. Les entrées plus anciennes de ce journal gardent les numéros de leur date (F6.4 = import, F6.5 = bascule).
- **Points d'attention pour la suite** : F6.3 reste la dernière fonctionnalité terminée, à revoir avant F6.4.

### 2026-12-13 · Complément de F6.3 Mentions légales et données personnelles · Claude

- **Réalisé** : adresse de contact contact@2ca-restauration.com (réponse du responsable du projet) en lien `mailto:` dans les mentions légales et dans les droits des personnes, en plus du courrier au siège (`pages_legales/_email.html.twig`, clé `pages_legales.email_contact`) ; serveur SMTP d'OVH `ssl0.ovh.net` indiqué dans `docs/deploiement.md` (§2, `MAILER_DSN`). Tests de `PagesLegalesTest` complétés.
- **Décisions prises** : le responsable du projet demande une purge des comptes sans connexion depuis 1 an, avec e-mail d'avertissement 1 mois avant et e-mail de confirmation : consignée au §13 comme fonctionnalité à placer au §12, non développée ; « Données personnelles » dit toujours que les comptes sont conservés jusqu'à leur suppression, ce qui reste vrai tant qu'elle n'est pas livrée.
- **Points d'attention pour la suite** : décider de la place de la purge des comptes inactifs avant de démarrer F6.4.

### 2026-12-12 · F6.3 Mentions légales et données personnelles · Claude

- **Réalisé** :
  - Pages publiques `/mentions-legales` (éditeur, directeur de la publication, hébergeur, propriété intellectuelle) et `/donnees-personnelles` (responsable, données collectées, finalités et base légale, destinataires, durées de conservation, cookies, droits), textes dans `messages.fr.yaml` ; gabarit autonome sans session, styles `assets/styles/espaces/pages_legales.css`.
  - Liens « Mentions légales · Données personnelles » dans le pied de page client (affiché aussi sur mobile, réduit à ces liens), sous la déconnexion de la barre latérale gestion et sous le formulaire de connexion.
  - Consentement relu, avec lien vers « Données personnelles » (nouvel onglet, annoncé aux lecteurs d'écran) : `ConsentementType`, partagé par l'inscription et l'activation d'une invitation ; `label_html` pris en compte par le thème des cases à cocher.
- **Revue de F6.2** : voir l'entrée « Revue de F6.2 » ci-dessous (commit 334b627) : conforme, un test ajouté.
- **Critères** : rempli et testé (voir F6.3 au §12). Pas de migration.
- **Tests** : `PagesLegalesTest` (pages ouvertes par un visiteur sans aucun cookie, lien courant marqué, retour à la connexion ou à l'accueil ; contenu : éditeur, SIREN, siège, directeur, hébergeur, durées de 90 jours et de 30 minutes, cookies, CNIL ; liens sur la connexion, dans le pied de page client et dans la barre latérale gestion) ; `InscriptionTest` et `ActivationInvitationTest` : texte et lien du consentement. `composer qualite` vert (935 tests).
- **Vérifié à la main** : pages en clair et en sombre, sur ordinateur ; connexion et inscription ; « Mon compte » sur mobile (liens au-dessus de la barre d'onglets) ; barre latérale gestion en sombre (chef de test supprimé ensuite).
- **Décisions prises** : voir F6.3 au §12. Faute de précision : le téléphone d'OVH (1007) figure avec son adresse ; « hébergées en France » et « e-mails envoyés par OVH » sont les options proposées à l'analyse et acceptées, à confirmer au déploiement si le prestataire SMTP change.
- **Points d'attention pour la suite** :
  - Toute nouvelle donnée, durée ou tout nouveau cookie doit être reporté dans « Données personnelles » (gabarit commenté en ce sens).
  - Dans la barre latérale gestion, les deux liens passent sur deux lignes (largeur de 244 px) : voulu, centrés.

### 2026-12-12 · Revue de F6.2 Purge des commandes · Claude

- **Conforme** : description, deux critères et trois décisions de F6.2 réalisés ; RG-18 respectée (durée 0 : aucune requête ; tous statuts ; repas conservés) ; suppressions en une requête `DELETE` chacune, sans rien charger (D-8), dans une transaction ; premier jour conservé calculé à minuit heure de Paris, cohérent avec les dates enregistrées en base (fuseau par défaut `Europe/Paris`) ; paramètre de configuration documenté ; tâche planifiée décrite dans `docs/deploiement.md` (§8). Rien hors périmètre, pas de migration. `composer qualite` vert (un premier passage avait échoué sur trois tests sans rapport, à cause de la reconstruction simultanée du cache de test par les processus parallèles après le redémarrage des conteneurs ; vert au second passage).
- **Vérifié à la main** : `jadica:commandes:purger --simulation` sur la base de développement (aucune donnée à purger, rien supprimé).
- **Défauts trouvés** : aucun dans le code.
- **Test manquant ajouté** : `PurgerCommandesCommandTest::testAvecUneDureeDeZeroLaCommandeAnnonceQueRienNEstSupprime()` (le message de la commande pour une conservation illimitée, en simulation et en purge, n'était pas testé).

### 2026-12-12 · F6.2 Purge des commandes · Claude

- **Réalisé** :
  - Commande `jadica:commandes:purger` (`PurgerCommandesCommand`), option `--simulation` : supprime les commandes, tous statuts, des repas d'avant le premier jour conservé (aujourd'hui, heure de Paris, moins 90 jours) et les notifications créées avant ce jour ; affiche la durée, la date et les deux nombres.
  - Paramètre `duree_conservation_commandes: 90` (jours) dans `config/services.yaml` ; 0 = rien n'est supprimé.
  - Service `PurgeCommandes` (transaction, durée négative refusée), résultat `BilanPurge` ; `CommandeRepository::compterDontLeRepasEstAvant()`, `supprimerDontLeRepasEstAvant()` ; `NotificationRepository::compterAvant()`, `supprimerAvant()`. Suppressions en une requête chacune, sans rien charger (D-8) ; plats choisis supprimés par la base (`ON DELETE CASCADE`), repas conservés.
  - `docs/deploiement.md` : §8, tâche planifiée OVH quotidienne à 3 h, et rappel en fin de premier déploiement.
- **Revue de F6.1** : voir l'entrée « Revue de F6.1 » ci-dessous (commit a8dc870) : conforme, un test ajouté, commentaire de migration corrigé.
- **Critères** : remplis et testés (voir F6.2 au §12). Pas de migration.
- **Tests** : unitaires (`Unit\Service\PurgeCommandesTest` : premier jour conservé pour 90 et 1 jours, à minuit, de part et d'autre de minuit à Paris quand il est 23 h UTC, à travers le changement d'heure ; durée 0 sans aucune requête ; durée négative refusée) ; intégration (`Integration\Service\PurgeCommandesTest` : durée configurée ; brouillon, validée et annulée d'un repas de la veille du premier jour conservé et d'un repas très ancien supprimées, repas du premier jour conservé et à venir gardés, plats choisis supprimés, repas conservés, aucune commande chargée en mémoire ; notifications lues ou non à 23 h 59 min 59 s la veille supprimées, à minuit gardées ; simulation sans suppression ; durée 0) ; commande (`PurgerCommandesCommandTest` : messages de la simulation et de la purge, nombres, seconde exécution sans rien à supprimer). `composer qualite` vert.
- **Vérifié à la main** : dans une base jetable (supprimée ensuite), volume équivalent à la copie de production (2 200 repas, 5 600 commandes, 84 000 plats choisis, 7 900 notifications) : simulation, puis purge en 2,2 s (dont environ 1,4 s de démarrage de la console en développement) ; restent les 456 commandes des repas à partir du 13 septembre 2026, leurs 6 840 plats choisis, tous les repas et 1 987 notifications.
- **Décisions prises** : voir F6.2 au §12 (trois décisions du responsable du projet). Faute de précision : les notifications suivent le même premier jour conservé que les commandes (créées avant minuit, heure de Paris, de ce jour) ; les repas ne sont jamais purgés.
- **Points d'attention pour la suite** :
  - F6.3 : indiquer les durées de conservation (90 jours) dans « Données personnelles » (§13).
  - F6.4 : la copie de production contient des commandes depuis janvier 2024 ; la première purge après l'import en supprimera la plupart (question au §13). La copie contient aussi en clair le mot de passe SMTP et la clé secrète reCAPTCHA de production (D-4) : ne jamais les recopier, et prévoir de les changer à la bascule.
  - F0.6 : planifier la purge au premier déploiement ; vérifier si le cron OVH accepte les arguments (§13, `docs/deploiement.md` §8).
  - F6.5 : un renommage des commandes en `2ca:` change aussi la tâche planifiée.

### 2026-12-12 · Revue de F6.1 Expiration de la session (anciennement « Paramètres ») · Claude

- **Conforme** : la description, le critère et les deux décisions de F6.1 sont réalisés et testés ; écouteur placé entre l'ouverture de la session et le pare-feu, sans session ouverte pour un visiteur ; table `parametre`, entité, dépôt, `GestionVoter::PARAMETRES` et ligne de la matrice des droits supprimés sans reste dans le code ; schéma Doctrine en phase avec la base, migrations à jour ; aucune requête de fond (minuteur, rafraîchissement) qui repousserait l'échéance sans action de l'utilisateur. Rien hors périmètre. `composer qualite` vert.
- **Vérifié dans le navigateur** (chef de test supprimé ensuite ; les données déjà en base n'ont pas été touchées) : connexion, heure d'activité de la session reculée de 31 minutes : renvoi sur la connexion sans message ; après reconnexion, retour sur la page demandée ; page de connexion laissée ouverte plus de 30 minutes : la connexion réussit (jeton CSRF de connexion sans état), la page demandée avant est alors oubliée (session vidée) et l'utilisateur arrive sur l'accueil.
- **Défauts trouvés** : aucun dans le code. Commentaire de la migration `Version20261212180000` corrigé (durée de conservation « dans la configuration », comme au §6, et non « dans le code »).
- **Test manquant ajouté** : `ExpirationSessionTest::testApresLaReconnexionLUtilisateurRetrouveLaPageDemandee()` (le retour sur la page demandée, annoncé en F6.1, n'était pas testé).

### 2026-12-12 · F6.1 Expiration de la session (anciennement « Paramètres ») · Claude

- **Réalisé** :
  - Le responsable du projet a renoncé à l'écran de paramètres : la session expire après 30 minutes d'inactivité (valeur fixe), sans message ; la durée de conservation des commandes sera une valeur fixe de configuration (F6.2).
  - `ExpirationSessionSubscriber` (constante `DUREE_INACTIVITE`) : heure de la dernière requête en session ; au-delà, session vidée avant le pare-feu, l'utilisateur redevient anonyme et le contrôle d'accès l'envoie sur la connexion (puis le ramène sur la page demandée).
  - `framework.yaml` : sessions dans `var/sessions/<environnement>`, `gc_maxlifetime: 1800` (ménage du disque seulement).
  - Migration `Version20261212180000` : suppression de la table `parametre` (`down()` la recrée avec sa ligne). Supprimés : entité `Parametre`, `ParametreRepository`, `GestionVoter::PARAMETRES`, la ligne « Gérer les paramètres » de la matrice des droits, et leurs tests.
- **Revue de F5.4** : voir l'entrée « Revue de F5.4 » ci-dessous (commit 38ed790) : conforme, tests des menus retirés ajoutés.
- **Critères** : remplis et testés (voir F6.1 au §12). Migration jouée, annulée et rejouée.
- **Tests** : unitaires (`ExpirationSessionSubscriberTest` : priorité entre la session et le pare-feu, visiteur sans session (aucune ouverte), session sans heure d'activité, 30 minutes tout juste (session gardée, même identifiant), au-delà (jeton effacé, nouvel identifiant), sous-requête ignorée) ; fonctionnels (`ExpirationSessionTest` : 30 min 01 s → connexion sans message, puis toujours déconnecté ; 30 min tout juste → page servie ; trois requêtes espacées de 20 minutes → toujours connecté). Quatre tests existants (`PanierTest`, `CompositionTest`, `MesCommandesTest`) sautaient de 9 h à midi dans une même session pour franchir une date limite : leur horloge part désormais de 11 h 45. `composer qualite` vert (908 tests).
- **Vérifié dans le navigateur** (administrateur de test supprimé ensuite ; les données déjà en base n'ont pas été touchées) : connexion, puis heure d'activité du fichier de session reculée de 31 minutes : la page suivante mène à la connexion, sans message, et la suivante aussi.
- **Décisions prises** : voir F6.1 au §12 (décisions du responsable du projet).
- **Points d'attention pour la suite** :
  - F6.2 : choisir la durée de conservation (valeur fixe de configuration, par exemple un paramètre de conteneur ou une variable d'environnement) ; il n'y a plus de table `parametre`.
  - F6.4 : la table `configuration` de l'ancienne base n'est plus importée.
  - Tests : un saut d'horloge de plus de 30 minutes entre deux requêtes d'une même session déconnecte l'utilisateur ; se reconnecter (`loginUser`) ou partir d'une heure plus proche.
  - Déploiement (F0.6) : `var/sessions/` doit être accessible en écriture ; le vider déconnecte tout le monde.

### 2026-12-12 · Revue de F5.4 Tableau de bord · Claude

- **Conforme** : la description, les deux critères et les huit décisions de F5.4 sont réalisés et testés ; RG-11 (commandes validées seulement), RG-6 (production par établissement de la commande) ; accès chefs et administrateurs (`GestionVoter::ACCES`), demandes et liens vers les menus réservés à l'administrateur ; une requête par bloc, sans N+1 (test du nombre de requêtes) ; contrôleur fin, logique dans `TableauDeBord` ; SVG sans JavaScript, caché aux lecteurs d'écran, avec un tableau des mêmes valeurs ; textes traduits. Rien hors périmètre. `composer qualite` vert (903 tests).
- **Vérifié dans le navigateur** (administrateur de test supprimé ensuite ; les données déjà en base n'ont pas été touchées) : ordinateur en thème sombre, mobile en thème clair ; titre, indicateurs, graphique, échéance et production du jour.
- **Défauts trouvés** : aucun dans le code.
- **Tests manquants ajoutés** (`TableauDeBordTest`) : la condition « repas toujours proposé à l'établissement de la commande » (`MENU_PROPOSE`) n'était testée nulle part : commandes validées d'un repas retiré à leur établissement exclues du titre et du graphique ; brouillons d'un repas retiré à leur établissement et d'une période suspendue exclus de l'indicateur « Brouillons à valider ».
- **Remarque sans correction** : « Prochaines échéances » compte toutes les commandes du repas (`compterParRepas()`), y compris celles d'un établissement à qui le repas a été retiré depuis ; cela concorde avec la liste des commandes vers laquelle mène le lien (qui les montre, avec la mention « Menu retiré »).

### 2026-12-12 · F5.4 Tableau de bord · Claude

- **Réalisé** :
  - `Gestion\AccueilController` : `GET /gestion` remplace la page provisoire ; accès `GestionVoter::ACCES`.
  - Service `TableauDeBord` : titre et sous-titre, quatre indicateurs, graphique des 12 semaines, prochaines échéances, production du jour. Requêtes `CommandeRepository::compterValideesParJourEtPeriode()`, `compterBrouillonsAvantCloture()`, `compterParRepas()` (conditions partagées `MENU_PROPOSE` et `MENU_EN_PLACE`), `RepasRepository::trouverCloturesEntre()`.
  - Composant Twig `GraphiqueSemaines` (SVG calculé par le serveur : échelle « ronde », barres empilées par période, semaine en cours marquée, tableau masqué pour les lecteurs d'écran).
  - Gabarit `gestion/accueil.html.twig` ; styles du tableau de bord dans `gestion.css` ; traductions `tableau_de_bord.*` (les clés `gestion.provisoire`, `gestion.vide_*` de la page provisoire sont retirées).
- **Revue de F5.3** : voir l'entrée « Revue de F5.3 » ci-dessous (commit 1ee5022) : conforme, un test ajouté.
- **Critères** : remplis et testés (voir F5.4 au §12). Pas de migration.
- **Tests** : unitaires (`GraphiqueSemainesTest` : échelle de 0 à 1 234 repas, graduations aux bornes, barres empilées dans l'ordre des périodes, coordonnées, semaine en cours, couleurs au-delà de quatre périodes) ; intégration (`TableauDeBordTest` : titre, sous-titre et 12 semaines (bornes : le dimanche hors fenêtre exclu, le premier lundi compris ; brouillons, annulées, menu dépublié, autre établissement exclus ; période suspendue gardée dans l'historique, suspendue sans repas écartée), tableau vide, brouillons dans les 24 h (24 h tout juste compris, déjà clos, au-delà, menu dépublié exclus), échéances (ordre, minutes, urgente, comptes, annulée exclue, 48 h, non publié, période suspendue, limite de 5), menus de la semaine suivante (bornes du lundi et du dimanche), demandes en attente (refusée exclue), production par période et par établissement) ; fonctionnels (`GestionTableauDeBordTest` : accès (anonyme, client, chef, administrateur), liens et textes des quatre indicateurs et des boutons, chef sans demandes ni liens vers les menus, graphique (SVG caché aux lecteurs d'écran, barres, valeur et libellé de la semaine en cours, légende, tableau des valeurs, aucun script), échéance urgente et son lien filtré, production, états vides, même nombre de requêtes avec peu ou beaucoup de données). `composer qualite` vert (899 tests).
- **Vérifié dans le navigateur** (administrateur de test supprimé ensuite ; les données déjà en base n'ont pas été touchées) : ordinateur en thème sombre, mobile en thème clair (indicateurs sur deux colonnes, graphique lisible, échéances et production). Corrigé pendant la vérification : titres d'échéance raccourcis et lien sous le texte (colonne étroite), libellés du graphique agrandis sur mobile, libellés collés sans espace dans la légende, les barres et le tableau.
- **Décisions prises** : voir F5.4 au §12 (huit décisions validées par le responsable du projet). Faute de précision : l'historique (titre, graphique) garde les commandes d'une période suspendue après coup, mais écarte celles d'un repas dépublié ou retiré à l'établissement ; la production du jour reprend la synthèse (F5.2), qui écarte aussi la période suspendue.
- **Points d'attention pour la suite** :
  - F6.1 : la page `/gestion/parametres` aura sa place dans la barre latérale (`GestionVoter::PARAMETRES`, administrateurs seulement).
  - Le titre de la page compte les commandes validées de la semaine entière, repas à venir compris : il augmente au fil des validations.
  - En vérification dans le navigateur, attendre la réponse de la connexion avant d'ouvrir une autre page : sinon la session est perdue (identifiant de session régénéré à la connexion).

### 2026-12-12 · Revue de F5.3 Impression et exports · Claude

- **Conforme** : la description, les deux critères et les quatre décisions de F5.3 sont réalisés et testés ; RG-11 (synthèse, impression et exports sur les validées seulement ; CSV de la liste tous statuts selon le filtre), RG-6 (colonnes par établissement de la commande) ; accès chefs et administrateurs (`GestionVoter::ACCES`) ; CSV UTF-8 avec BOM, point-virgule, CRLF, formules neutralisées ; export de la liste en une requête sans N+1 (requête partagée avec la page) ; dompdf sans ressource distante, PHP ni JavaScript ; contrôleurs fins, logique dans `Export\*` ; textes traduits, liens d'export au nom accessible complet. Rien hors périmètre. `composer qualite` vert.
- **Vérifié dans le navigateur** (chef de test supprimé ensuite ; les données déjà en base n'ont pas été touchées) : boutons « Imprimer », « PDF », « CSV » de la synthèse ; les trois exports répondent avec le bon type, le bon nom de fichier, le BOM (CSV) ou l'en-tête `%PDF-`.
- **Défauts trouvés** : aucun dans le code.
- **Test manquant ajouté** : `GestionExportsTest::testLesMenusRetiresDansLesExports()` (commande validée d'un menu retiré : mention « Menu retiré » dans le CSV de la liste, ni comptée ni nommée dans le CSV de la synthèse, signalée dans le PDF).
- **Remarques sans correction** : le CSV de la synthèse ne signale pas les commandes d'un menu retiré (l'écran et le PDF le font) ; le nom du fichier de la liste écrit la semaine sur deux chiffres (`commandes-2027-S05.csv`) alors que l'adresse accepte `S5`.

### 2026-12-12 · F5.3 Impression et exports · Claude

- **Réalisé** :
  - `Gestion\CommandeController::csv()` : `GET /gestion/commandes/{annee}-S{semaine}/export.csv` ; `Gestion\ProductionController::csv()` et `pdf()` : `GET /gestion/production/export.csv` et `export.pdf` ; filtres partagés avec les pages ; accès `GestionVoter::ACCES`.
  - Services `Export\Csv` (BOM, point-virgule, CRLF, formules neutralisées), `Export\ExportCommandes` (liste filtrée, toutes les pages), `Export\ExportProduction` (CSV : quantités puis liste nominative ; PDF dompdf, A4, paysage au-delà de cinq établissements, pied de page paginé). `ListeCommandes::toutes()`, `CommandeRepository::rechercherToutesPourLaGestion()` (requête de la liste partagée par `requeteListeGestion()`).
  - Gabarit `gestion/production/pdf.html.twig` ; feuille `@media print` dans `gestion.css` ; `.stack` limité à l'écran (`etats.css`) ; contrôleur Stimulus `impression` ; icône `printer` ; boutons dans les en-têtes de la liste et de la synthèse.
  - Dépendance `dompdf/dompdf` 3.1.
- **Revue de F5.2** : voir l'entrée « Revue de F5.2 » ci-dessous (commit ab13b21) : conforme, aucune correction.
- **Critères** : remplis (voir F5.3 au §12). L'ouverture du CSV dans Excel n'a pas pu être faite ici (pas d'Excel) : le format est vérifié par les tests. Pas de migration.
- **Tests** : unitaires (`CsvTest` : BOM, séparateur, CRLF, guillemets et retours à la ligne, formules neutralisées, nombres intacts, réponse de téléchargement) ; fonctionnels (`GestionExportsTest` : accès (anonyme, client, chef, administrateur) aux trois exports, semaine inexistante, boutons avec les filtres et absents sans données ; CSV de la liste (colonnes, tous statuts, ordre des plats, formule neutralisée, filtres et statut, recherche vide, « Non validée à temps »), 52 commandes exportées avec autant de requêtes que pour une ; CSV de la synthèse (quantités = écran, brouillon exclu, liste nominative, filtres, valeur inconnue, date invalide, jour vide) ; PDF (en-têtes HTTP, une page par bon, A4 portrait, paysage à six établissements, jour vide) ; contenu du gabarit PDF (bon, liste nominative, remarques, aucune ressource distante)). `composer qualite` vert (878 tests).
- **Vérifié dans le navigateur** (chef de test supprimé ensuite ; les données déjà en base n'ont pas été touchées) : boutons de la synthèse sur ordinateur en thème sombre et sur mobile en thème clair, bouton « Exporter » de la liste ; feuille d'impression simulée (règles `print` activées) : barre latérale, onglets, filtres et boutons masqués, thème clair, tableaux non empilés. PDF relu sur un jeu de 44 commandes (deux périodes, cinq établissements, remarques longues) : trois pages A4 lisibles, en-tête de la liste nominative répété.
- **Décisions prises** : voir F5.3 au §12 ; RG-11 précisée (décision 1). Libellés d'accessibilité des liens d'export en texte masqué (« Exporter la liste au format CSV… ») plutôt qu'en infobulle, pour que le nom accessible contienne le texte visible.
- **Points d'attention pour la suite** :
  - F5.4 : `SyntheseProduction::construire()` donne la production du jour du tableau de bord.
  - Déploiement (F0.6) : dompdf demande les extensions PHP `dom` et `mbstring` ; il écrit son cache de polices dans `var/cache/<env>/dompdf`.
  - Le dossier `var/cache` du conteneur peut garder un conteneur de services périmé après un changement de constructeur (erreur 500 en dev) : `bin/console cache:clear`.

### 2026-12-11 · Revue de F5.2 Synthèse de production · Claude

- **Conforme** : la description, les deux critères et les trois décisions de F5.2 sont réalisés et testés ; RG-11 (validées seulement), RG-6 (colonnes et filtre sur l'établissement de la commande), RG-19 (filtres limités aux actifs) ; accès chefs et administrateurs (`GestionVoter::ACCES`) ; une requête sans N+1 (`trouverValideesPourLaProduction()`, test du nombre de requêtes) ; totaux et liste nominative calculés sur les mêmes commandes ; contrôleur fin, logique dans `SyntheseProduction` ; `ListeDeChoix` supprime la duplication avec `FiltreCommandesType` ; textes traduits, tableaux accessibles (légendes, en-têtes de ligne et de groupe, zéros lus « 0 »). Rien hors périmètre. `composer qualite` vert (866 tests).
- **Vérifié dans le navigateur** (chef de test supprimé ensuite ; les données déjà en base n'ont pas été touchées) : bon de cuisine et liste nominative sur ordinateur en thème clair, sur mobile en thème sombre (cartes, onglets défilants).
- **Défauts trouvés** : aucun qui demande une correction.

### 2026-12-11 · F5.2 Synthèse de production · Claude

- **Réalisé** :
  - `Gestion\ProductionController` : `GET /gestion/production` (`?date=`, `?periode=`, `?etablissement=`), accès `GestionVoter::ACCES`.
  - Filtres `FiltreProduction` et `FiltreProductionType` (GET sans préfixe) ; `ListeDeChoix` (choix d'entités en chaînes) extrait de `FiltreCommandesType` et partagé.
  - Service `SyntheseProduction` : commandes validées du jour (RG-11) groupées par période ; menus retirés exclus et comptés (`MesCommandes::menuRetire()`) ; quantités par catégorie, plat et établissement de la commande (RG-6) ; couverts ; liste nominative. `CommandeRepository::trouverValideesPourLaProduction()` (une requête avec toutes les associations).
  - Gabarit `gestion/production/synthese.html.twig` (bon de cuisine de la maquette, liste nominative en cartes sur mobile) ; styles `.prod`, `.prod-head`, `.big-n`, `.prod-t`, `.prod-convives` dans `gestion.css` ; onglet « Synthèse de production » relié depuis la liste des commandes.
- **Revue de F5.1** : voir l'entrée « Revue de F5.1 » ci-dessous (commit c1d0c0e) : conforme, aucune correction.
- **Critères** : remplis et testés (voir F5.2 au §12). Pas de migration.
- **Tests** : intégration (`CommandeProductionRepositoryTest` : validées seulement, jour, ordre par période puis convive, filtres de période et d'établissement de la commande (RG-6), associations chargées ; `SyntheseProductionTest` : bon complet (couverts, établissements, quantités par catégorie et par établissement, total = somme), liste nominative et remarques, filtres et un bon par période, jour sans commande, menus retirés (dépublié, retiré à l'établissement, période suspendue) exclus et comptés) ; fonctionnels (`GestionProductionTest` : accès (anonyme, client, chef, administrateur), onglets dans les deux sens, tableau et totaux affichés, brouillon non compté, liste nominative, cartes mobiles, filtres conservés par les flèches et les onglets, RG-19, valeurs inconnues et date invalide, état vide, menus retirés signalés, autant de requêtes pour 1 que pour 20 commandes) ; `GestionCommandesTest` : onglet relié. `composer qualite` vert (866 tests).
- **Vérifié dans le navigateur** (chef, clients et commandes de test supprimés ensuite ; les données déjà en base n'ont pas été touchées) : bon de cuisine, liste nominative et encadré des menus retirés sur ordinateur en thème sombre et sur mobile en thème clair. Corrigé en passant : sur mobile, nom et prénom écartés dans la carte du convive, quantités hors de l'écran (largeur minimale de la colonne des plats).
- **Décisions prises** : voir F5.2 au §12 (le point ouvert du §13 sur les repas dépubliés est retiré). Plats d'une catégorie triés par quantité décroissante (maquette) ; établissements par ordre alphabétique.
- **Points d'attention pour la suite** :
  - F5.3 : la feuille d'impression vise `section.prod` (bon et liste nominative) ; `SyntheseProduction::construire()` fournit les données de l'export CSV et du PDF de la synthèse ; `ListeCommandes` et `CommandeRepository::rechercherPourLaGestion()` celles de la liste filtrée (sans pagination à prévoir).
  - Les commandes validées d'un menu retiré n'apparaissent que dans la liste des commandes (F5.1), qui ne sait pas filtrer sur « Menu retiré » : le lien de l'encadré mène aux commandes validées de la semaine.

### 2026-12-11 · Revue de F5.1 Liste des commandes · Claude

- **Conforme** : la description, les deux critères et les cinq décisions de F5.1 sont réalisés et testés ; accès chefs et administrateurs (`GestionVoter::ACCES`, détail aussi par `CommandeVoter::VOIR`), RG-6 (filtre sur l'établissement de la commande), RG-19 (filtres limités aux actifs), RG-10 (lecture seule) ; requêtes sans N+1 (`Paginator`, test du nombre de requêtes), recherche échappée, filtres conservés partout, textes traduits. Code fin dans le contrôleur, logique dans `ListeCommandes` et le repository, corps du détail partagé avec « Mes commandes ». Rien hors périmètre. `composer qualite` vert (855 tests).
- **Vérifié dans le navigateur** (chef de test supprimé ensuite ; les données déjà en base n'ont pas été touchées) : liste, détail dans le dialogue sur ordinateur en thème sombre ; recherche et cartes sur mobile ; détail seul sur mobile.
- **Défauts trouvés** : aucun qui demande une correction.
- **Remarques sans correction** : le lien « Liste des commandes » du détail seul ramène à la semaine du repas sans les filtres (la page est surtout ouverte depuis une notification) ; un brouillon « Non validée à temps » est barré comme une commande annulée, ce qui est cohérent avec RG-11.

### 2026-12-11 · F5.1 Liste des commandes · Claude

- **Réalisé** :
  - `Gestion\CommandeController` : `GET /gestion/commandes` (semaine en cours, `?date=` pour « Aller à la semaine du… »), `GET /gestion/commandes/{annee}-S{semaine}`, `GET /gestion/commandes/{id}` ; accès `GestionVoter::ACCES`.
  - Filtres `FiltreCommandes` et `FiltreCommandesType` (GET sans préfixe) ; service `ListeCommandes` (50 par page) ; `CommandeRepository::rechercherPourLaGestion()`, `compterParStatutPourLaGestion()`, `trouverPourLaGestion()`, et `requeteDetaillee()` partagée avec `trouverUneDe()`.
  - Gabarits `gestion/commande/liste.html.twig` et `detail.html.twig` ; corps du détail partagé avec « Mes commandes » (`commandes/_detail.html.twig`, blocs `convive`, `fin`, `pied`) et `MesCommandes::detailDe()`. Styles `.commandes-t`, compteurs `.seg a em`, `.commande-seule` dans `gestion.css`.
  - Barre latérale : groupe « Activité » avec « Commandes » pour chefs et administrateurs (« Menus » reste aux administrateurs).
  - `Notificateur::notifierCommande()` : lien vers le détail en gestion (nouvelles notifications seulement).
- **Revue de F4.6** : voir l'entrée « Revue de F4.6 » ci-dessous (commit 35f6a27).
- **Critères** : remplis et testés (voir F5.1 au §12). Pas de migration.
- **Tests** : unitaires (`FiltreCommandesTest` : numéro recherché, paramètres d'URL) ; intégration (`CommandeGestionRepositoryTest` : semaine et bornes, ordre, filtres de période, d'établissement de la commande (RG-6) et de statut, compteurs, recherche par convive, numéro et plat (tous les plats restent chargés), LIKE échappé, pagination, associations chargées, détail ; liens des notifications dans `AnnulationCommandeTest` et `ValidationPanierTest`) ; fonctionnels (`GestionCommandesTest` : accès (anonyme, client même propriétaire, chef, administrateur), barre latérale, onglets, tableau et états, données des cartes mobiles, filtres conservés partout, `?date=` valide ou non, semaine inexistante, valeurs inconnues ignorées, semaines et états vides, 52 commandes : 50 par page avec autant de requêtes que pour une, page trop grande, détail en lecture seule, 404). `composer qualite` vert (855 tests).
- **Vérifié dans le navigateur** (chef, client et commande de test supprimés ensuite ; les données déjà en base n'ont pas été touchées) : liste et détail dans le dialogue sur ordinateur, détail seul, détail en thème sombre dans un volet étroit, recherche et cartes sur mobile en thème clair, sans débordement. Corrigé en passant : compteurs collés au libellé des boutons de statut.
- **Décisions prises** : voir F5.1 au §12. La question de la recherche globale (§13) est rattachée à F5.4. En cours de développement, une recherche numérique ne cherche que le numéro de commande (elle trouvait aussi les plats ou noms contenant ces chiffres).
- **Points d'attention pour la suite** :
  - F5.2 : relier l'onglet « Synthèse de production » (`gestion/commande/liste.html.twig`, lien `inactif`) ; `CommandeRepository::requeteDetaillee()` et `LibelleRepas` sont réutilisables ; le point ouvert sur les repas dépubliés (§13) est à trancher.
  - Les notifications de commande créées avant F5.1 restent sans lien.
  - Le volet du navigateur intégré masqué ralentit fortement les pages (dialogues qui semblent ne pas se charger) : l'afficher avant de vérifier.

### 2026-12-11 · Revue de F4.6 Modification et annulation · Claude

- **Conforme** : la description, les deux critères et les quatre décisions de F4.6 sont réalisés et testés ; RG-9 (D-3) et RG-10 respectées (`CommandeVoter::ANNULER`, workflow en dernier recours, 404 pour une commande d'autrui) ; transaction et verrou dans `AnnulationCommande`, notification `commande_annulee` aux chefs et administrateurs qui l'ont activée, jeton CSRF, textes traduits. Rien hors périmètre. `composer qualite` vert.
- **Vérifié dans le navigateur** (client, repas, commandes et notification de test supprimés ensuite ; les données déjà en base n'ont pas été touchées) : actions « Modifier » et « Annuler » sur les lignes, détail en dialogue, confirmation par-dessus le dialogue, annulation (message, compteurs, liste rechargée) sur ordinateur en thème sombre ; onglet « Annulées » avec « Recommander » et « Annuler ce repas » du plateau sur mobile en thème clair.
- **Défauts trouvés** (mineurs) et corrections :
  - Le contrôleur interceptait toute `\LogicException` levée par l'annulation pour la traiter comme « déjà annulée » : une autre erreur aurait été masquée par une redirection silencieuse. Corrigé : exception dédiée `CommandeNonAnnulableException`, seule interceptée.
  - Le libellé « jeudi 17 décembre · Déjeuner » était construit dans le contrôleur (logique hors service) et le format de date était répété dans `ValidationPanier` et `Notificateur`. Corrigé : `LibelleRepas::jour()` et `LibelleRepas::de()`, repris par les trois.
- **Tests ajoutés** : `LibelleRepasTest` (unitaire) ; `MesCommandesTest::testUneAnnulationInterditeEstRefusee` : un compte non client est renvoyé vers « Mon compte » ; `AnnulationCommandeTest` attend l'exception dédiée. 835 tests.
- **Amélioration non faite** : `MessagesDuplication` (F3.8) garde son propre format de date ; il pourra reprendre `LibelleRepas::jour()` s'il est retouché.

### 2026-12-11 · F4.6 Modification et annulation · Claude

- **Réalisé** :
  - `MesCommandesController::annuler()` : `POST /mes-commandes/{id}/annuler`, jeton CSRF, commande de l'utilisateur seulement (404 sinon), `CommandeVoter::ANNULER` (403 après la date limite ou sur une commande déjà annulée), commande validée seulement (404 pour un brouillon).
  - Service `AnnulationCommande` (transaction, verrou sur le compte, workflow `annuler`, notification `commande_annulee`) ; `Notificateur::notifierCommande()`, repris par `ValidationPanier`.
  - Gabarits : actions « Modifier », « Annuler », « Recommander » sur les lignes (`commandes/_ligne.html.twig`, `.ol-acts`) et dans le pied du détail (`.m-foot`) ; « Annuler ce repas » dans le plateau de la composition ; confirmation partagée `commandes/_annuler.html.twig` ; trame `detail-commande` en `target="_top"`. Styles : `.ol-acts`, déclencheur pleine largeur dans le plateau, `.btn.ghost.danger-txt` (`composants/boutons.css`), ligne annulée estompée sauf « Recommander » (contraste).
- **Revue de F4.5** : voir l'entrée « Revue de F4.5 » ci-dessous (commit 0d33ba4).
- **Critères** : remplis et testés (voir F4.6 au §12). Pas de migration.
- **Tests** : intégration (`AnnulationCommandeTest` : annulation datée, plats et date de validation gardés, notification aux chefs et administrateurs qui l'ont activée, message, sans lien ; refus après la date limite sans rien enregistrer ; brouillon et commande déjà annulée refusés) ; fonctionnels (`MesCommandesTest` : actions selon l'état (validée, brouillon, close, menu retiré, annulée réservable ou non) sur les lignes et dans le détail ; période suspendue : ni « Modifier » ni « Recommander », annulation possible ; parcours d'annulation (message, compteurs, notification, historique) ; refus : anonyme, jeton invalide, brouillon, commande d'autrui, inexistante (404), déjà annulée, après la date limite (403) ; `CompositionTest` : « Annuler ce repas » du plateau, absent pour un brouillon). `composer qualite` vert (833 tests), après la correction des 4 tests qui dépendaient de l'heure (voir les points d'attention).
- **Vérifié dans le navigateur** (client, repas, commandes et notifications de test supprimés ensuite ; les données déjà en base n'ont pas été touchées) : actions sur les lignes et dans le détail, confirmation par-dessus le dialogue du détail, annulation et liste rechargée, notification créée, sur ordinateur en thème sombre ; « Annuler ce repas » du plateau, confirmation, message et onglet « Annulées » avec « Recommander » sur mobile en thème clair, sans débordement ; « Recommander » ouvre la composition (« Vous avez annulé ce repas »). Corrigés en passant : bouton « Annuler ce repas » qui n'était pas rouge, lien « Recommander » estompé avec la ligne annulée.
- **Décisions prises** : voir F4.6 au §12.
- **Points d'attention pour la suite** :
  - Quatre tests antérieurs à F4.6 vérifiaient « Bonjour » sur l'accueil sans simuler l'heure (`ConnexionTest::testUnUtilisateurSeConnecteEtArriveSurLAccueil`, `ConnexionTest::testUnClientRattacheAUnEtablissementResteConnecte`, `ControleAccesTest::testUneSessionSurvitAuxChangementsSansRapportAvecLaSecurite`, `GestionDemandesTest::testApresAcceptationLUtilisateurAccedeAuxMenusSansSeReconnecter`) : ils échouaient après 18 h, heure de Paris (« Bonsoir », F4.1). Corrigés à la demande du responsable du projet, dans un commit séparé : l'heure y est figée à 9 h (`mockTime`). `composer qualite` vert (833 tests), vérifié à 19 h 30. Tout nouveau test qui lit la salutation de l'accueil doit figer l'heure.
  - Les messages temporaires (`addFlash`) sont traduits dans les contrôleurs puis repassés par `trans` dans le gabarit : le profileur les compte comme « manquants ». Comportement antérieur, sans effet visible.
  - F5.1 : relier les notifications `commande_validee` et `commande_annulee` au détail en gestion.

### 2026-12-11 · Revue de F4.5 Mes commandes (avec l'ajout « Aller à une semaine ») · Claude

- **Conforme** : la description, les deux critères et les cinq décisions de F4.5 sont réalisés et testés, ainsi que l'ajout « Aller à une semaine » (ses huit critères et cinq décisions) ; RG-4, RG-10, RG-11 respectées ; contrôleurs fins, logique dans `MesCommandes` et `SemaineIso`, requêtes sans N+1 (`Paginator` pour les pages), textes traduits. Rien hors périmètre. `composer qualite` vert.
- **Vérifié dans le navigateur** (client, repas et commandes de test supprimés ensuite ; les données déjà en base n'ont pas été touchées) : « À venir » (non validée à temps, validée, brouillon avec « Voir le panier »), « Passées », « Annulées », dialogue de détail avec historique et remarque, sur ordinateur en thème sombre ; « Mes commandes » et menus sur mobile en thème clair, sans débordement ; « Aller à la semaine du… » à la souris et au clavier (semaine 53 atteinte), sur les menus et au planning (filtre d'établissement conservé, semaine passée).
- **Défaut trouvé** (mineur) : le détail annonçait « Modifiable jusqu'au … » pour une commande dont le menu a été retiré, alors que `CommandeVoter::MODIFIER` refuse toute modification (repas plus réservable, RG-3). Corrigé : le gabarit affiche la mention selon `is_granted('COMMANDE_MODIFIER', commande)`, seule source de vérité ; `MesCommandes::detail()` ne calcule plus `modifiableJusquau`.
- **Test ajouté** : `MesCommandesTest::testLeDetailNAnnonceUneModificationQueSiElleEstPossible` (date limite atteinte, commande annulée, menu retiré) ; assertions correspondantes retirées du test d'intégration.

### 2026-12-11 · Ajout à F4.5 : aller à une semaine · Claude

- **Réalisé** : à la demande du responsable du projet, champ « Aller à la semaine du… » sur les menus de la semaine du client et sur le planning de la gestion (voir « Ajout : aller à une semaine » sous F4.5 au §12). Puis, à sa demande : plus de bouton « Afficher » (la semaine s'affiche dès la sélection, contrôleur Stimulus `aller-a-semaine`, bouton gardé sans JavaScript) et flèches précédente/suivante sur les menus du client comme au planning (remplace la décision (3) de F4.2 sur « Semaine suivante »). Le développeur suivant le contrôle avec la revue de F4.5.
- **Tests** : unitaires (`SemaineIsoTest::testLeLundiDUnJourSaisi` : dimanche, semaine à cheval sur deux années, saisies invalides) ; fonctionnels (`MenusTest::testAllerAUneSemaine` : champ et `min`, semaine atteinte avec période et vue, semaine en cours, date passée, date invalide, semaine lointaine sans menu ; `PlanningTest::testAllerAUneSemaine` : sans `min`, semaine passée avec filtre, semaine 53, date invalide). `MenusTest::testLesMenusDeLaSemaine` et `testLesSemaines` ajustés aux flèches. `composer qualite` vert (823 tests).
- **Vérifié dans le navigateur** (comptes administrateur de test supprimés ensuite) : menus et planning sur ordinateur en thème clair et sombre (affichage dès la sélection, bouton masqué, flèches du client) ; les deux pages sur mobile en thème sombre, sans débordement (le libellé passe au-dessus du champ). Corrigé en passant : `.btn` imposait son `display` au bouton `hidden` (règle `.weekjump [hidden]`).
- **Points d'attention pour la suite** : F4.6 et les suivantes ne sont pas concernées ; un futur écran organisé par semaine (F5.1, F5.2) peut reprendre le composant `AllerASemaine`.

### 2026-12-11 · F4.5 Mes commandes · Claude

- **Réalisé** :
  - `MesCommandesController` : `GET /mes-commandes` (`?onglet=`, `?page=`) et `GET /mes-commandes/{id}`, accès `RepasVoter::CONSULTER`. Gabarits `commandes/liste.html.twig`, `commandes/_ligne.html.twig`, `commandes/detail.html.twig` ; styles dans `client.css` (`.narrow-l`, `.order-list`, `.og`, `.ol*`, `dialog.modal.drawer`, `.order-detail`, `.od-*`, `.timeline`) ; `.tabs` déplacé de `gestion.css` dans `composants/onglets.css`, avec le compteur `em`.
  - Service `MesCommandes` (`construire()`, `detail()`, `menuRetire()`, `historique()`) ; enums `OngletCommandes` et `EtatCommande` ; `CommandeRepository::compterParOngletDe()`, `trouverParOngletDe()`, `trouverUneDe()` et la constante `REPAS_A_VENIR`, reprise par deux requêtes existantes.
  - Navigation client (entrée « Mes commandes », barre d'onglets mobile, menu du compte) ; liens « Mes commandes » de la confirmation du panier et « Détail de la commande » de l'accueil.
- **Revue de F4.4** : voir l'entrée « Revue de F4.4 » ci-dessous (commit a284eb9).
- **Critères** : remplis et testés (voir F4.5 au §12). Pas de migration.
- **Tests** : intégration (`MesCommandesTest` : onglets, compteurs, commandes d'autrui exclues, repas servis sur trois semaines, ordre et semaines, états dont « Non validée à temps », menu retiré (dépublié, retiré à l'établissement, période suspendue), passage dans « Passées » à l'heure de début, pagination et bornes de page, associations chargées sans N+1, détail, historique à la minute près) ; fonctionnels (`MesCommandesTest` : anonyme, non-clients, « À venir » complet (compteurs, semaines, puces, liens), « Passées » et « Annulées », onglet inconnu, états vides, pagination, détail seul, détail d'un brouillon non validé, commande d'autrui ou inexistante en 404, même pour un administrateur client) ; `AccueilClientTest` et `PanierTest` : liens vers le détail et la liste. `composer qualite` vert (820 tests).
- **Vérifié dans le navigateur** (client, repas et commandes de test supprimés ensuite ; les données déjà en base n'ont pas été touchées) : liste « À venir » (validée, brouillon avec « Voir le panier », menu retiré), dialogue de détail (historique avec dernière modification, remarque, « Modifiable jusqu'au »), fermeture par Échap avec retour du focus, sur ordinateur en thème clair ; onglet « Annulées » et dialogue sur mobile en thème sombre, sans débordement de la page ; détail seul (sans dialogue).
- **Décisions prises** : voir F4.5 au §12 ; le point ouvert sur les repas dépubliés ne vise plus que F5.2 (§13).
- **Points d'attention pour la suite** :
  - F4.6 : ajouter « Modifier » et « Annuler » sur les lignes (`commandes/_ligne.html.twig`, `.ol-acts` de la maquette) et dans le pied du détail (`.m-foot`), seulement avant la date limite ; `CommandeVoter::ANNULER` autorise déjà l'annulation d'une commande d'un repas dépublié. Le détail s'ouvre dans un dialogue chargé par Turbo Frame : un formulaire d'annulation qui s'y trouve doit viser `_top` (`data-turbo-frame="_top"`) pour recharger la liste.
  - F5.1 : `/mes-commandes/{id}` reste réservé au propriétaire ; le détail en gestion est à faire à part.
  - Un brouillon passé (jamais validé) apparaît dans « Passées » comme « Non validée à temps » tant que la purge (F6.2) ne l'a pas supprimé.

### 2026-12-11 · Revue de F4.4 Panier et validation · Claude

- **Conforme** : la description, les trois critères et les cinq décisions de l'analyse sont réalisés et testés ; RG-3, RG-7, RG-8, RG-9, RG-10 et RG-19 respectées ; contrôleur fin, logique dans `Panier` et `ValidationPanier` (transaction, verrou, workflow `valider`, tout ou rien) ; droits par `RepasVoter` et `CommandeVoter` ; jetons CSRF ; deux requêtes pour le panier, une pour le compteur de l'en-tête ; textes traduits. Rien hors périmètre. `composer qualite` vert.
- **Vérifié dans le navigateur** (client et repas de test supprimés ensuite ; les données déjà en base n'ont pas été touchées) : compteur « Ma commande » mis à jour par la composition, brouillon incomplet signalé avec « Compléter » et « Vérifier ma commande » désactivé, brouillon non validé à temps à part, vérification, validation de deux repas, confirmation, un seul e-mail dans Mailpit et une notification par commande, sur ordinateur en thème sombre ; confirmation sur mobile en thème clair, sans débordement de la page.
- **Défaut trouvé** (mineur) : quand le récapitulatif ne partait pas, l'écran de confirmation affirmait tout de même « Un récapitulatif a été envoyé à … », sous le message d'erreur. Corrigé : la session garde aussi si l'e-mail est parti (`PanierController`), et la confirmation dit alors que le récapitulatif n'a pas pu être envoyé (`panier.confirmation.texte_sans_courriel`).
- **Test ajouté** : `PanierTest::testUnRecapitulatifQuiNePartPasEstSignale` (commande validée, message d'erreur, confirmation sans « Un récapitulatif a été envoyé »).

### 2026-12-11 · F4.4 Panier et validation · Claude

- **Réalisé** :
  - `PanierController` : `GET /panier` (étape « Vos repas », ou « Vérification » avec `?etape=verification`), `POST /panier/{id}/retirer`, `POST /panier/valider`, `GET /panier/confirmation`. Accès `RepasVoter::CONSULTER`, jeton CSRF sur chaque action. Gabarits `panier/panier.html.twig`, `panier/confirmation.html.twig`, `panier/_etapes.html.twig` ; e-mail `emails/commandes_validees.html.twig` et `.txt.twig` ; styles dans `client.css` (`.steps`, `.cart-grid`, `.bk*`, `.sum`, `.recap`, `.info-box`, `.confirm`, `.cf-*`, `.ticket`, `.tk-*`).
  - `Panier::construire()` (brouillons validables avec ce qu'il reste à compléter, brouillons non validés à temps), `Panier::estValidable()`, `Panier::platsDansLOrdre()` ; `ValidationPanier::valider()` (transaction, verrou, workflow `valider`, notifications, e-mail unique) ; `PanierInvalideException` ; `ReservationRepas::retirerDuPanier()`.
  - `CommandeRepository::trouverBrouillonsDe()` (deux requêtes, sans N+1), `trouverValideesDe()`, `compterBrouillonsValidablesDe()` ; fonction Twig `repas_au_panier()` (`PanierExtension`) ; bouton « Ma commande » dans `espaces/client.html.twig`.
  - Composition : « Ajouter au panier » mène au panier.
- **Revue de F4.3** : voir l'entrée « Revue de F4.3 » ci-dessous (commit 6f73f19).
- **Critères** : remplis et testés (voir F4.4 au §12). Pas de migration.
- **Tests** : intégration (`ValidationPanierTest` : contenu du panier, ordre et plats dans l'ordre des catégories, RG-8, clôture proche, repas passé, commandes validée, annulée ou d'un autre client exclues ; brouillons non validés à temps (date limite, repas dépublié, période suspendue) et compteur de l'en-tête ; validation de tout, un seul e-mail (contenu texte et HTML), quatre notifications ; refus tout ou rien pour une commande incomplète, un brouillon devenu clos, un panier changé (repas ajouté, retiré, commande d'autrui) ou vide ; brouillon clos non vérifié laissé de côté ; e-mail non parti) ; fonctionnels (`PanierTest` : anonyme, non-clients sans bouton, panier vide, cartes, RG-8 et bouton désactivé, non validés à temps sans action, vérification refusée d'un panier incomplet, retrait, refus du retrait (jeton, autre client, commande validée, inconnue, après la date limite), parcours complet jusqu'à la confirmation et au panier vidé, validation refusée sans rien valider, jeton invalide, confirmation sans validation, « Ajouter au panier » ; `CompositionTest` mis à jour). `composer qualite` vert (804 tests).
- **Vérifié dans le navigateur** (client et repas de test, commandes et notifications créées supprimés ensuite ; les données déjà en base n'ont pas été touchées) : bouton « Ma commande » mis à jour par la composition, panier, vérification, validation, confirmation, e-mail reçu dans Mailpit et notification créée, sur ordinateur en thème clair ; panier avec un repas incomplet sur mobile en thème sombre, sans débordement de la page.
- **Décisions prises** : voir F4.4 au §12.
- **Points d'attention pour la suite** :
  - F4.5 : relier « Mes commandes » sur la confirmation (`panier/confirmation.html.twig`, classe `inactif`) et « Détail de la commande » sur l'accueil ; la navigation client n'a pas encore d'entrée « Mes commandes ».
  - F5.1 : donner un lien aux notifications `commande_validee` (`ValidationPanier::valider()`, troisième argument de `Notificateur::notifier()`, aujourd'hui nul).
  - F4.6 : l'annulation doit aussi passer par le workflow et notifier (`commande_annulee`) dans la même transaction, comme `ValidationPanier`.
  - Un brouillon non validé à la date limite reste en base (RG-11 : non servi) ; il disparaît du panier quand le repas commence.

### 2026-12-11 · Revue de F4.3 Composition du repas · Claude

- **Conforme** : la description, les quatre critères et les six décisions de l'analyse sont réalisés et testés ; RG-3, RG-5, RG-6, RG-7, RG-9, RG-10 et RG-20 respectées ; contrôleur fin, logique dans `ReservationRepas` (changement essayé sur une copie, workflow, transaction et verrou contre le double clic) et `CompositionRepas` (sans N+1) ; droits par `RepasVoter` et `CommandeVoter` ; jetons CSRF sur chaque action ; textes traduits. Rien hors périmètre. `composer qualite` vert.
- **Vérifié dans le navigateur** (client et repas de test supprimés ensuite ; les données déjà en base n'ont pas été touchées) : choix d'un plat, suggestion du chef, plateau, alerte de clôture avec compte à rebours, sur ordinateur en thème sombre ; sur mobile en thème clair, barre « Ajouter » fixe, sans débordement de la page.
- **Défauts trouvés** : aucun dans le code.
- **Tests ajoutés** : après la date limite, « Retirer » une catégorie et la remarque sont aussi refusés (403) et la remarque n'est pas changée (`testApresLaDateLimiteLaPageEstEnLectureSeule`) ; « Retirer » une catégorie absente du repas, suspendue ou inconnue donne 404 (`testRetirerUneCategorieAbsenteDuRepasEstIntrouvable`) ; une remarque sans jeton CSRF valide est refusée (422) sans être enregistrée (`testUneRemarqueSansJetonValideEstRefusee`).
- **Remarque soumise au responsable du projet** : dans les bandeaux de jours (accueil, composition), un jour passé sans menu publié porte l'état « Menu à venir » (`EtatCreneau::SansMenu`, décision 3 de F4.1), lu tel quel par les lecteurs d'écran sur la composition.

### 2026-12-11 · F4.3 Composition du repas · Claude

- **Réalisé** :
  - `CompositionController` : `GET /menus/{date}/{periode}` (page), et en POST : choisir ou retirer un plat (`/menus/repas/{id}/plats/{proposition}/choisir|retirer`), retirer une catégorie, appliquer la suggestion du chef, enregistrer la remarque (« Ajouter au panier » ou « Enregistrer les modifications »). Accès `RepasVoter::CONSULTER` ; chaque modification passe par `RepasVoter::RESERVER` (sans commande ou commande annulée) ou `CommandeVoter::MODIFIER`, avec un jeton CSRF. Gabarit `menus/composition.html.twig`, styles dans `client.css` (`.ribbon`, `.rb*`, `.day-*`, `.cat-block`, `.cb-head`, `.pick*`, `.tray*`, `.m-bar`).
  - `ReservationRepas` : `choisir()`, `retirer()`, `retirerCategorie()`, `appliquerSuggestion()`, `enregistrerRemarque()` ; `CompositionRepas::construire()` ; `CommandeRepository::trouverDeLUtilisateurPour()` ; `CompositionInvalideException` ; `RemarqueType`.
  - Menus de la semaine : « Composer », « Modifier », « Voir » reliés ; accueil : « Composer ce repas » et les jours du bandeau reliés (`AccueilClient` donne la période `cible` de chaque jour).
- **Revue de F4.2** : voir l'entrée « Revue de F4.2 » ci-dessous (commit 1d66a3f).
- **Critères** : remplis et testés (voir F4.3 au §12). Pas de migration.
- **Tests** : intégration (`ReservationRepasTest` : création du brouillon et RG-6, remplacement à la limite de 1, refus au-delà d'une limite supérieure, plat déjà choisi, brouillon vidé supprimé, retrait sans commande, commande validée qui reste complète et refus sans effet, reprise d'une commande annulée, suggestion sans les allergènes du profil ou entièrement écartée, remarque, garde du workflow après la date limite ; `CompositionRepasTest` : page complète, D-2 et RG-2, commande annulée, clôture proche ; `AccueilClientTest` : période cible de chaque jour) ; fonctionnels (`CompositionTest` : anonyme, non-clients, page, adresses invalides et semaine passée, parcours complet, brouillon incomplet, remarque trop longue (422), limite imposée par le serveur, lecture seule et 403 après la date limite, D-2, jeton CSRF, commande validée, commande d'un autre client, reprise ; `MenusTest` et `AccueilClientTest` : liens vers la composition). `composer qualite` vert (783 tests).
- **Vérifié dans le navigateur** (client et repas de test supprimés ensuite ; les données déjà en base n'ont pas été touchées) : choix, remplacement, suggestion du chef, remarque gardée pendant les rafraîchissements, « Ajouter au panier » puis retour aux menus avec « Modifier », alerte de clôture avec compte à rebours, sur ordinateur en thème sombre ; sur mobile en thème clair, sans débordement de la page.
- **Décisions prises** : voir F4.3 au §12.
- **Points d'attention pour la suite** :
  - F4.4 : le panier liste les brouillons du client ; la validation passe par la transition `valider` (gardes de la date limite et de la composition déjà en place) ; « Ajouter au panier » renvoie pour l'instant aux menus de la semaine (`CompositionController::remarque()`), à faire pointer vers le panier ; l'en-tête n'affiche pas encore le nombre de repas du panier.
  - F4.5 : « Détail de la commande » reste sans lien sur l'accueil.
  - F4.6 : le second critère (commander de nouveau un repas annulé) est déjà assuré par `ReservationRepas` (transition `reprendre`) ; il reste à le tester depuis l'écran des commandes. Le bandeau « Vous avez annulé ce repas » s'affiche déjà sur la composition.
  - Toute modification d'une commande doit passer par `ReservationRepas` : elle essaie le changement sur une copie, applique le workflow et verrouille l'utilisateur.

### 2026-12-11 · Revue de F4.2 Menus de la semaine · Claude

- **Conforme** : la description et les deux critères sont réalisés et testés (seuls les repas de l'établissement du client, fiche d'un plat non proposé en 404 ; grille défilante avec colonne des catégories fixe sur mobile) ; les trois décisions de l'analyse sont appliquées ; RG-2, RG-3, RG-4, RG-19 et RG-20 respectées ; contrôleur fin, logique dans `MenusSemaine` et `SemaineIso`, accès par `RepasVoter::CONSULTER`, cinq requêtes au plus sans N+1, heure de Paris, textes traduits, fiche accessible (focus, Échap, retour au plat). Rien hors périmètre. `composer qualite` vert.
- **Vérifié dans le navigateur** (client et repas de test supprimés ensuite ; les données déjà en base n'ont pas été touchées) : grille à 1280, 1100 et 800 px, fiche en dialogue, grille défilante sur mobile, en thème sombre.
- **Défauts trouvés et corrigés** :
  - (gravité moyenne, fidélité à la maquette) entre 761 et 1180 px, les colonnes des jours étaient trop étroites pour la vignette et le nom du plat : les mots étaient coupés en plein milieu (« Carotte s rapées », « Charcut erie »). Comme la maquette, la vignette est masquée et la colonne des catégories réduite à 104 px sous 1180 px (`client.css`).
  - (gravité faible, RG-19) la fiche d'un plat d'une catégorie suspendue restait accessible par son adresse, alors que le plat n'est pas dans la grille : `PlatRepository::estProposeA()` exige maintenant une catégorie active.
- **Remarque sans correction** : la fiche d'un plat proposé dans un repas passé de l'établissement reste accessible (sans risque ; utile au détail d'une commande passée, F4.5).
- **Test ajouté** : `MenusTest::testLaFicheDUnPlatNonProposeAuClientEstIntrouvable()` couvre la catégorie suspendue (il échouait avant la correction).

### 2026-12-11 · F4.2 Menus de la semaine · Claude

- **Réalisé** :
  - `MenusController` : `GET /menus` (semaine en cours), `GET /menus/{annee}-S{semaine}` (`?periode=`, `?vue=jour`), `GET /menus/plats/{id}` (fiche d'un plat) ; accès `RepasVoter::CONSULTER`, non-clients envoyés sur « Mon compte ». Gabarits `menus/semaine.html.twig` (grille en tableau dans un cadre défilant, ou liste des jours) et `menus/plat.html.twig` (trame `fiche-plat`) ; styles dans `client.css` (`.menu-card`, `.mc-*`, `.dl`, `.menu-list`, `.ml-*`, `.legend`, `.warn`, `.fiche-dialog`).
  - `MenusSemaine::construire()` : périodes actives et période choisie, 7 jours (état, action), catégories actives et plats par jour, allergènes du profil et alertes RG-20, semaine suivante ; `MenusSemaine::action()`.
  - `SemaineIso` (lundi d'une semaine ISO, lundi d'un instant, écart, paramètres de route), repris par le planning (F3.8) et l'accueil (F4.1).
  - `RepasRepository::trouverSemaine()` (option `publies`, reprise par l'accueil) et `existePublieApres()` ; `PlatRepository::estProposeA()` et `chargerAllergenes()` (désormais publique).
  - Composant Twig `EtatCreneau` (état d'un créneau, partagé avec l'accueil) ; contrôleur Stimulus `fiche-plat` (dialogue, squelette pendant le chargement, focus sur le titre puis retour au plat) ; `plat/_fiche.html.twig` accepte `signales` (avertissement RG-20).
  - Navigation client : entrée « Menus » ; accueil : « Voir les menus » et « Tous les menus » reliés.
- **Revue de F4.1** : voir l'entrée « Revue de F4.1 » ci-dessous (commit 3276412).
- **Critères** : remplis et testés. Pas de migration.
- **Tests** : unitaires (`SemaineIsoTest` : semaines inexistantes, année ISO, changements d'heure ; `MenusSemaineTest` : action de chaque état) ; intégration (`MenusSemaineTest` : semaine complète avec chaque état, D-2, RG-2, RG-19 pour les périodes et les catégories, ordre des catégories, RG-20, période par défaut, semaine suivante, aucune alerte sans allergène signalé, relations chargées sans N+1) ; fonctionnels (`MenusTest` : anonyme, quatre cas de compte non client, grille complète, filtre par période et vue « Jour », semaines suivantes, passée, inexistantes, fiche d'un plat et 404 pour un plat d'un autre établissement, non publié, d'une période suspendue ou inconnu ; liens de l'accueil et de la navigation).
- **Vérifié dans le navigateur** (client, période, plat et repas de test supprimés ensuite ; les données déjà en base n'ont pas été touchées) : grille, fiche en dialogue (chargement, focus, Échap, retour au plat) et vue « Jour » sur ordinateur en thème clair ; grille défilante avec colonne fixe sur mobile en thème sombre, sans débordement de la page.
- **Décisions prises** : voir F4.2 au §12.
- **Points d'attention pour la suite** :
  - F4.3 : relier les actions des jours (classe `inactif`, `aria-disabled`) dans `menus/semaine.html.twig` et sur l'accueil (« Composer ce repas », jours du bandeau) ; `MenusSemaine::action()` donne déjà « composer », « modifier » ou « voir » ; le bandeau de jours de la composition peut reprendre `SemaineIso` et le composant `EtatCreneau` ; la fiche plat peut être ouverte de la même façon (lien `data-turbo-frame="fiche-plat"` dans un élément `data-controller="fiche-plat"`).
  - Les liens des menus portent toujours la période choisie (`?periode=`), même quand c'est la période par défaut.
  - Les tests tournent sans mode debug (`APP_DEBUG=0`) : le collecteur de requêtes de Doctrine n'y est pas disponible ; l'absence de N+1 se vérifie en contrôlant que les relations sont chargées.

### 2026-12-11 · Revue de F4.1 Accueil client · Claude

- **Conforme** : la description et les deux critères sont réalisés et testés (non-clients envoyés sur « Mon compte » ; compte à rebours mis à jour sans recharger) ; les six décisions de l'analyse sont appliquées ; RG-3, RG-11 et RG-19 respectées ; contrôleur fin, logique dans `AccueilClient` et `EtatCreneau`, accès par `RepasVoter::CONSULTER`, une requête par bloc sans N+1, heure de Paris, textes traduits. Rien hors périmètre. `composer qualite` vert.
- **Vérifié dans le navigateur** (client et repas de test supprimés ensuite ; les données déjà en base n'ont pas été touchées) : accueil vide puis avec une clôture à venir, compte à rebours qui avance seul, sur ordinateur en thème sombre et sur mobile en thème clair (bandeau défilant, sans débordement de la page).
- **Défaut trouvé et corrigé** (gravité faible) : un repas publié d'une période suspendue apparaissait dans « Votre prochain repas » et « Prochaine clôture », mais pas dans le bandeau (RG-19). Décision du responsable du projet : l'écarter aussi des deux cartes (`periode.actif` dans `CommandeRepository::trouverProchaineDe()` et `RepasRepository::trouverProchainACommander()`).
- **Proposition refusée** par le responsable du projet : écrire « vendredi à minuit » au lieu de « samedi à 0 h 00 » pour une date limite à minuit ; l'affichage reste tel quel.
- **Remarques sans correction** : le gabarit compare le statut à une chaîne (`statut.value == 'validee'`) ; `trouverSemaine()` charge aussi les repas non publiés, écartés en PHP. Au premier lancement de la suite, sous forte charge (navigateur ouvert en même temps, plus de 9 minutes), 3 tests ont échoué, dont la limite de `MotDePasseOublieTest` (ligne 139) ; non reproduit ensuite, même avec la même graine Faker : test sensible à la charge, sans lien avec F4.1.
- **Test ajouté** : `AccueilClientRequetesTest::testUnRepasDUnePeriodeSuspendueNEstPasMontre()`.
- **Point d'attention** : F4.2 et F4.3 doivent aussi écarter les repas des périodes suspendues (RG-19).

### 2026-12-11 · F4.1 Accueil client · Claude

- **Réalisé** :
  - `AccueilClient::construire()` : salutation, prochaine commande et ses plats ordonnés (`ordonner()`), illustration, prochaine clôture, bandeau de la semaine, 3 dernières notifications ; `AccueilController` (`/`, `RepasVoter::CONSULTER`) rend `accueil/accueil.html.twig` (maquette `#client-accueil`), styles dans `client.css` (`.hero-band`, `.next-meal`, `.deadline`, `.week-strip`, `.day-tile`, `.tag`, `.inactif`).
  - Enum `EtatCreneau` et `EtatCreneau::determiner(repas, commande, maintenant)`, testée seule.
  - `CommandeRepository` : `trouverProchaineDe()`, `chargerPlatsChoisis()`, `trouverDeLUtilisateurEntre()` ; `RepasRepository::trouverProchainACommander()` (RG-3, sans commande en cours) ; le bandeau reprend `trouverSemaine()` (F3.8), repas publiés seulement.
  - Composant Twig `CompteARebours` (`<twig:CompteARebours :fin="…" />`) et contrôleur Stimulus `compte-a-rebours` : mêmes formats (`compte_a_rebours.*`) et même calcul (`CompteARebours::formater()`).
- **Revue de F3.8** : voir l'entrée « Revue de F3.8 » ci-dessous (commit c6ea8e6).
- **Critères** : remplis et testés. Pas de migration.
- **Tests** : unitaires (`EtatCreneauTest` : chaque état et ses bornes ; `CompteAReboursTest` : formats et bornes ; `AccueilClientTest` : salutation à 18 h de Paris, ordre des plats, illustration) ; intégration (`AccueilClientRequetesTest` : prochaine commande à l'heure de Paris, brouillon clos, annulée, non publiée, autre client ; plats chargés en une requête ; commandes de la semaine ; prochain repas à commander et RG-3 / D-2 ; `AccueilClientTest` : scénario d'une semaine complète et accueil vide) ; fonctionnels (`AccueilClientTest` : anonyme, quatre cas de compte non client envoyés sur « Mon compte », page complète, données du compte à rebours, accueil vide le soir). `ControleAccesTest` fixe désormais l'heure (« Bonjour » avant 18 h).
- **Vérifié dans le navigateur** (client, repas et commande de test supprimés ensuite ; les repas du 11 décembre déjà en base n'ont pas été touchés) : sur ordinateur en thème clair (compte à rebours qui avance sans recharger), sur mobile en thème sombre (bandeau à défilement horizontal).
- **Décisions prises** : voir F4.1 au §12. Précision apportée en développant, dans l'esprit de la décision (2) : un brouillon dont la date limite est atteinte n'est plus « votre prochain repas » (il ne sera pas servi, RG-11).
- **Points d'attention pour la suite** :
  - F4.2, F4.3, F4.5 : relier les actions affichées sans lien sur l'accueil (classe `inactif`, `aria-disabled`) : « Voir les menus », « Composer ce repas », les jours du bandeau (vers le premier créneau à commander, sinon le premier repas), « Détail de la commande ».
  - F4.3 : l'alerte « Clôture dans … » peut reprendre `<twig:CompteARebours>`.
  - L'entrée « Menus » de la navigation client viendra avec F4.2 (`templates/espaces/client.html.twig`, tableau `navigation`).

### 2026-12-11 · Revue de F3.8 Planning de la semaine et duplication · Claude

- **Conforme** : les deux critères sont remplis et testés (pas de doublon date + période + établissement à la duplication d'une semaine, cases signalées établissement par établissement ; aucune commande copiée, D-5) ; les quatre décisions de l'analyse sont réalisées (liste remplacée par le planning avec redirection permanente, copie pour les établissements encore libres, plats suspendus et établissements désactivés écartés et nommés, date et période proposées pour dupliquer un repas) ; RG-1, RG-2, RG-12 et RG-19 respectées ; contrôleurs fins, logique dans `DuplicationRepas` et `PlanningSemaine`, accès par `GestionVoter::CATALOGUE`, jetons CSRF, semaine chargée en une requête, transaction, textes traduits. `composer qualite` vert.
- **Vérifié dans le navigateur** (compte, établissement et repas de test supprimés ensuite ; le repas du 11 décembre déjà en base n'a pas été touché) : planning filtré sur ordinateur en thème sombre, planning complet sur mobile en thème clair.
- **Défaut trouvé et corrigé** (gravité moyenne) : filtré par établissement, le planning annonçait « Publier N brouillons » en ne comptant que les brouillons de l'établissement filtré, alors que « Publier la semaine » (F3.6) publie ceux de tous les établissements ; l'administrateur pouvait publier sans le savoir des menus d'autres casernes. Le nombre compte maintenant les brouillons de la semaine (d'aujourd'hui au dimanche) pour tous les établissements (`RepasRepository::compterEntre()`, paramètre `$publie`), et le bouton filtré le dit : « Publier N brouillons (tous établissements) », comme la duplication qui ignore aussi le filtre.
- **Tests ajoutés ou modifiés** : `PlanningTest::testPublierLaSemaineFiltreeAnnonceTousLesEtablissements()` (libellé, publication du brouillon d'un autre établissement, libellé ordinaire sans filtre) ; `PlanningSemaineTest` (brouillons comptés pour tous les établissements, même filtré) ; `RepasRepositoryTest` (comptage des brouillons et des publiés).

### 2026-12-11 · F3.8 Planning de la semaine et duplication · Claude

- **Réalisé** :
  - `PlanningController` : `GET /gestion/planning` (semaine en cours) et `GET /gestion/planning/{annee}-S{semaine}` (`?etablissement=`), `POST /gestion/planning/{annee}-S{semaine}/dupliquer` (jeton CSRF `repas`, champ `cible` au format AAAA-MM-JJ) ; gabarit `gestion/planning/semaine.html.twig` (grille en tableau, défilement horizontal sur mobile), styles du planning dans `gestion.css`.
  - `PlanningSemaine::construire()` : jours, lignes (périodes actives et suspendues qui ont un repas), cases (repas, passée, créable), brouillons publiables.
  - `DuplicationRepas` : `dupliquer()` (un repas ; refus par `DuplicationImpossibleException`) et `dupliquerSemaine()` (bilan `BilanDuplication` : copies, cases ignorées avec leur raison, plats et établissements écartés), transaction ; `MessagesDuplication` met le bilan en phrases ; `Repas::copier()` (RG-12).
  - `RepasRepository` : `trouverSemaine()` (période, établissements, plats proposés, fiches et catégories en une requête), `trouverOccupationsEntre()`, `compterEntre()`, `cleCase()` ; `rechercherAVenir()` et `compterAVenir()` supprimées avec la liste.
  - `RepasController` : la liste redirige vers le planning ; création pré-remplie par `?date=&periode=&etablissement=` ; `POST /gestion/repas/{id}/dupliquer` (`SaisieDuplicationRepas`, `DuplicationRepasType`, jeton `repas_dupliquer` ; refus en tête du formulaire, 422) ; retours vers le planning de la semaine du repas (`semaineDuRepas()`).
  - À la demande du responsable du projet (pendant le développement) : « Créer une fiche plat », proposé quand la recherche de la composition d'un repas ne trouve rien, ouvre la création pré-remplie avec la recherche (intitulé) et la catégorie (`/gestion/plats/nouveau?libelle=&categorie=&repas=`) ; une fois créée, la fiche est proposée dans le repas (`GestionRepas::proposer()`, mêmes règles) et l'administrateur revient au repas (le retour de la page y mène aussi) ; sans repas, rien ne change. À la création d'une fiche, le curseur est d'emblée dans l'intitulé, et un intitulé pré-rempli déclenche la proposition d'illustration dès qu'on quitte le champ (contrôleur Stimulus `illustration`, valeur `nouvelle` ; un même intitulé n'est proposé qu'une fois ; sur une fiche existante, rien ne change).
- **Revue de F3.7** : voir l'entrée « Revue de F3.7 » ci-dessous (commit e537c7d).
- **Critères** : remplis et testés. Pas de migration.
- **Tests** : unitaire (`Repas::copier()` : ordre, plat du jour, suggestion, filtre des plats) ; dépôt (semaine sans N+1 et filtrée, cases occupées, comptage) ; services (`DuplicationRepasTest` : RG-12, RG-1, D-5, plats suspendus et établissements désactivés écartés, refus, semaine avec conflits par établissement, case pleine, jours passés, période suspendue, semaines invalides ; `PlanningSemaineTest` : lignes, cases, créable, filtre, brouillons) ; fonctionnels (`PlanningTest` : accès anonyme et 403 pour utilisateur, client et chef, grille, création pré-remplie, navigation et filtre, semaines inexistantes, semaine vide, publication, duplication d'une semaine et ses refus, duplication d'un repas depuis sa fiche ; `GestionRepasTest` : fiche créée depuis la composition, pré-remplie, proposée dans le repas, y compris dans une autre catégorie ; sans repas ou repas inconnu, comportement inchangé ; `GestionPlatsTest` : intitulé avec le focus et valeur `nouvelle` à la création seulement).
- **Vérifié dans le navigateur** (compte et repas de test supprimés ensuite ; le repas du 11 décembre déjà en base n'a pas été touché) : planning, dialogue « Dupliquer la semaine » et copie vers la semaine suivante, en thème sombre sur ordinateur ; duplication d'un repas depuis sa fiche, intitulé pré-rempli depuis la recherche, planning, sur mobile en thème clair ; fiche créée depuis la composition puis proposée dans le repas, curseur dans l'intitulé et forme « soupe » proposée en quittant « Velouté de potiron » pré-rempli (fiche, copie et compte de test supprimés), sur ordinateur.
- **Décisions prises** : voir F3.8 au §12. Écart d'implémentation avec l'analyse : l'unicité d'une duplication est contrôlée dans `DuplicationRepas` (`trouverEtablissementsEnConflit()`), sans généraliser la contrainte `RepasSansDoublon`, réservée aux formulaires de création et de modification.
- **Points d'attention pour la suite** :
  - F4.1 et F4.2 : `RepasRepository::trouverSemaine()` charge une semaine sans N+1 (filtrable par établissement) ; le bandeau « Cette semaine » peut s'en servir, en ne gardant que les repas publiés.
  - La duplication ne copie jamais de commande ; une copie reste un brouillon à publier (F3.6, depuis le planning).
  - Le planning compte les brouillons publiables d'aujourd'hui au dimanche, comme `GestionRepas::publierSemaine()`.

### 2026-12-10 · Revue de F3.7 Modification et suppression d'un repas · Claude

- **Conforme** : le critère est rempli et testé (retrait d'un établissement qui a des commandes validées refusé, avec son nom et son nombre de commandes) ; les cinq décisions de l'analyse sont réalisées (date et période figées par des commandes validées, brouillons d'un établissement retiré supprimés, plat retiré enlevé des brouillons, suppression avec les commandes non validées annoncées dans le dialogue, repas passé non modifiable) ; RG-1 (recalcul), RG-13 et RG-19 respectées ; contrôleur fin, logique dans `GestionRepas`, refus portés par des exceptions dédiées, accès par `GestionVoter::CATALOGUE`, jetons CSRF, comptages et suppressions en une requête chacun, transactions, textes traduits. Rien hors périmètre. `composer qualite` vert.
- **Vérifié dans le navigateur** (compte, repas et commande de test supprimés ensuite) : modification de la date et date limite recalculée, refus d'un changement de date avec une commande validée (422, message en tête du formulaire), en thème sombre sur ordinateur ; panneau « Suppression » qui invite à dépublier, puis dialogue de suppression et suppression sur mobile en thème clair.
- **Défaut trouvé et corrigé** (gravité faible) : l'aide de la page de modification citait une référence interne (« (RG-1) ») aux administrateurs ; elle est retirée du texte (`repas.modification.aide`).
- **Tests ajoutés** (`ModificationRepasTest`) : ajouter un établissement reste permis quand le repas a des commandes validées ; un repas passé refuse aussi la modification en POST et se supprime encore sans commande validée (décision 5).
- **Défaut trouvé et corrigé** (gravité moyenne, perte de données possible) : `CommandeRepository::supprimerDuRepas()` supprimait toutes les commandes du repas, validées comprises, en se fiant au contrôle fait juste avant, hors transaction et sans verrou ; une commande validée entre le contrôle et la suppression (possible à partir de F4.4) aurait disparu sans trace. Elle devient `supprimerNonValideesDuRepas()` (statut différent de « validée ») : dans ce cas, la clé étrangère `commande.repas_id` fait échouer la suppression du repas et la transaction est annulée, sans perte.
- **Remarque, sans correction** : les contrôles « commandes validées » de `modifier()` et `retirer()` restent faits sans verrou ; une validation simultanée pourrait laisser une commande validée sur un établissement retiré ou sans le plat retiré (les suppressions ciblées ne touchent que les brouillons). Cas rare, à reprendre avec F4.4 (verrou ou contrôle à la validation) si le responsable du projet le juge utile.

### 2026-12-10 · F3.7 Modification et suppression d'un repas · Claude

- **Réalisé** :
  - `GestionRepas` : `modifier(repas, saisie)` (repas passé, date ou période avec commandes validées, établissement retiré qui en a : `RepasNonModifiableException` avec clé et paramètres de message ; brouillons des établissements retirés supprimés ; date limite recalculée si la date ou la période changent ; transaction), garde RG-13 dans `retirer()` (`PlatNonRetirableException`), `supprimer()` (`RepasNonSupprimableException` ; commandes non validées supprimées puis repas, transaction), `platsChoisisDansDesCommandesValidees()` ; `compterCommandesEnCours()` devient `compterCommandes()` (validées, brouillons, annulées).
  - `CommandeRepository` : `compterDuRepasParStatut()` (remplace `compterEnCoursDuRepas()`, annulées en plus), `compterValideesParEtablissement()`, `compterValideesParPlatPropose()`, `supprimerBrouillonsDesEtablissements()`, `supprimerDuRepas()` (une requête chacune ; les plats choisis suivent par ON DELETE CASCADE).
  - `Repas::isPasse()` ; `SaisieRepas` : repas exclu et `depuisRepas()`, repris par `RepasSansDoublonValidator` ; `RepasType` propose la période et les établissements actuels du repas, même désactivés.
  - `RepasController` : `GET|POST /gestion/repas/{id}/modifier` (repas passé : retour à la fiche ; refus du service en tête du formulaire, 422), `POST /gestion/repas/{id}/supprimer` (jeton CSRF `repas`) ; gabarit `gestion/repas/modifier.html.twig` ; fiche : lien « Modifier », « Retirer » désactivé avec la raison, panneau « Suppression » ; traductions, styles `.modification-aide`.
- **Revue de F3.6** : voir l'entrée « Revue de F3.6 » ci-dessous (commit 826c60a).
- **Critère** : rempli et testé. Pas de migration.
- **Tests** : unitaire (`isPasse()`, bornes à l'heure de Paris) ; dépôts (comptages par statut, par établissement, par plat proposé ; suppressions ciblées avec leurs plats choisis ; période et établissements désactivés proposés) ; service (modification et RG-1, date limite manuelle conservée ou remplacée, publication et composition gardées, refus sur commandes validées et repas passé, critère et suppression des brouillons, retrait d'un plat refusé ou permis, suppression refusée ou complète) ; fonctionnels (`ModificationRepasTest` : accès anonyme et 403 pour utilisateur, client et chef, modification complète, doublon, date passée, sans établissement, CSRF, critère et message, date figée, choix désactivés, repas passé, retrait gardé et requête forgée, suppression avec dialogue et refus, 404).
- **Vérifié dans le navigateur** (compte, établissement, repas et commande de test supprimés ensuite) : fiche avec « Modifier » et « Retirer » désactivé, refus du critère (« … Caserne Magnan (1). »), modification de la date et retrait d'un établissement (brouillon supprimé), en thème clair sur ordinateur ; fiche, dialogue de suppression et suppression sur mobile en thème sombre.
- **Défaut ancien corrigé en passant** (gravité faible, thème de formulaire de F0.4) : les cases d'un choix développé (`choice_widget_expanded`) passaient leur libellé au traducteur même avec `choice_translation_domain: false` (libellés d'établissements signalés « manquants » par la barre de Symfony, à la création d'un repas comme à la modification) ; le libellé est désormais affiché tel quel.
- **Décisions prises** : voir F3.7 au §12.
- **Points d'attention pour la suite** :
  - F3.8 : la duplication (RG-12) peut reprendre `SaisieRepas`, `RepasSansDoublon` et `GestionRepas::creer()` ; `Repas::isPasse()` sert à griser les cases passées du planning.
  - Le contrôle « établissement retiré » repose sur l'établissement enregistré dans la commande (RG-6), pas sur celui de l'utilisateur aujourd'hui.
  - Les commandes annulées d'un établissement retiré sont conservées (historique) ; leur reprise (transition `reprendre`, F4.6) sera refusée puisque le repas n'est plus proposé à cet établissement (RG-3).

### 2026-12-10 · Revue de F3.6 Publication · Claude

- **Conforme** : les deux critères sont remplis et testés (un repas dépublié n'est plus réservable, les Voters exigeant un repas publié ; dépublication d'un repas qui a des commandes confirmée par un dialogue qui les compte, refusée par le serveur sans confirmation) ; les trois décisions de l'analyse sont réalisées (« Publier la semaine » depuis la liste groupée par semaine, date limite passée permise et signalée, commandes conservées sans avis) ; contrôleur fin, logique dans `Repas` et `GestionRepas`, accès par `GestionVoter::CATALOGUE`, jetons CSRF, comptage et chargement de la semaine en une requête chacun, textes traduits, bouton désactivé relié à sa raison (`aria-describedby`). Tests complets (rôles, CSRF, repas et semaines inexistants, requêtes forgées). `composer qualite` vert (650 tests). Rien hors périmètre.
- **Vérifié dans le navigateur** (compte, repas et commande de test supprimés ensuite) : « Publier » désactivé sans plat, publication, dialogue de dépublication (« validées : 1, brouillons : 0 ») puis dépublication confirmée, commande conservée, en thème sombre sur ordinateur ; liste groupée par semaine sur mobile en thème clair.
- **Défaut trouvé et corrigé** (gravité faible, validé par le responsable du projet) : « Publier la semaine » publiait tous les repas non publiés du lundi au dimanche, y compris ceux des jours déjà passés de la semaine en cours, que la liste (repas à partir d'aujourd'hui) ne montre pas : le bouton publiait des repas invisibles et le message en comptait plus que la liste n'en montrait. `GestionRepas::publierSemaine()` ne prend plus que les repas d'aujourd'hui (heure de Paris) au dimanche ; une semaine passée ne publie rien. La décision (2) de F3.6 est inchangée : un repas du jour dont la date limite est passée est toujours publié. `RepasRepository::trouverNonPubliesDeLaSemaine()` devient `trouverNonPubliesEntre(du, au)`.
- **Tests ajoutés** : semaine en cours (lundi et mardi passés laissés en brouillon, repas du jour clos et dimanche publiés), semaine passée sans effet ; le test de la publication d'une semaine fixe désormais l'horloge (il aurait échoué une fois la semaine du 14 décembre 2026 passée).
- **Remarque, sans correction** : pendant que la suite de tests tourne, le serveur local répond en 4 à 15 s par page (même conteneur) ; la piste paratest notée à la revue de F3.5 reste à soumettre.

### 2026-12-10 · F3.6 Publication · Claude

- **Réalisé** :
  - `Repas::publier()` (refuse un repas sans plat : `RepasNonPubliableException`) et `Repas::depublier()`.
  - `GestionRepas` : `publier()`, `depublier(repas, confirme)` (`DepublicationNonConfirmeeException` si des commandes en cours ne sont pas confirmées), `publierSemaine(lundi)` (une écriture ; bilan `PublicationSemaine` : repas publiés, repas sans plat), `compterCommandesEnCours()`.
  - `CommandeRepository::compterEnCoursDuRepas()` (validées et brouillons, une requête, annulées exclues) ; `RepasRepository::trouverNonPubliesDeLaSemaine()` (plats proposés chargés avec, une requête).
  - `RepasController` : `POST /gestion/repas/{id}/publier`, `/depublier` (champ `confirmation`), `/gestion/repas/semaine/{annee}-S{semaine}/publier` (jeton CSRF `repas`) ; liste groupée par semaine (un panneau par semaine, « Publier la semaine ») ; fiche : panneau « Publication » (boutons, dialogue de confirmation, repas clos signalé).
  - Composant `DialogueConfirmation` : propriété `champs` (champs cachés ajoutés à l'envoi). Styles `.semaine-repas` ; traductions.
- **Revue de F3.5** : voir l'entrée « Revue de F3.5 » ci-dessous (commit 08ce4f9).
- **Critères** : les deux sont remplis et testés. Pas de migration (colonne `publie` de F1.3).
- **Tests** : unitaire (publier, sans plat refusé, dépublier) ; dépôt (semaine : bornes lundi-dimanche, repas publiés exclus, plats chargés) ; service (publication, refus sans plat, comptage par statut, confirmation exigée, commandes conservées, semaine avec repas sans plat, déjà publié, autres semaines et date limite passée, lundi exigé) ; fonctionnels (`PublicationRepasTest` : accès anonyme et 403 pour utilisateur, client et chef, publier puis dépublier, bouton désactivé et requête forgée sans plat, repas clos publié et signalé, dialogue avec le nombre de commandes, dépublication non confirmée refusée puis confirmée, CSRF, repas inexistant, semaines 53 et 00 inexistantes, liste groupée par semaine, publication d'une semaine et messages). Le critère « disparaît côté client » s'appuie aussi sur `RepasVoterTest` et `CommandeVoterTest` (repas non publié : ni réservation, ni modification, ni validation).
- **Vérifié dans le navigateur** (compte, plat, repas et commande de test supprimés ensuite) : liste groupée par semaine, « Publier la semaine » (un publié, un sans plat signalé), dialogue de dépublication avec une commande validée puis confirmation (commande conservée), en thème clair sur ordinateur ; liste sur mobile en thème sombre, sans défilement horizontal. En développement, la barre d'outils de Symfony masque le second message en bas de l'écran ; sans elle, les deux s'empilent.
- **Décisions prises** : voir F3.6 au §12.
- **Points d'attention pour la suite** :
  - F3.7 : modifier la date, la période ou les établissements d'un repas publié le laisse publié ; supprimer un repas qui a des commandes validées est refusé (RG-13) : on le dépublie, avec la confirmation de F3.6.
  - F3.8 : le planning reprendra `GestionRepas::publierSemaine()` et la route de la semaine ; la liste groupée par semaine pourra disparaître.
  - Un repas dépublié garde ses commandes : F4.5 (« Mes commandes ») et F5.x devront décider de leur affichage (la synthèse de production ne prend que les commandes validées, RG-11, sans regarder la publication).

### 2026-12-10 · Revue de F3.5 Création et composition d'un repas · Claude

- **Conforme** : les deux critères sont remplis et testés (date limite calculée affichée, modifiable, bornée au début du repas, « Revenir à la date calculée » ; `Repas::isPubliable()` faux sans plat, signalé sur la fiche) ; chaque élément de la description et chaque décision de l'analyse est réalisé (liste des repas à venir, création sur une page sans doublon ni date passée, établissement unique coché d'office, recherche des fiches actives sans tenir compte des accents, plats déjà proposés exclus, ordre, plat du jour, suggestion du chef par catégorie, catégories suspendues qui ont encore des plats) ; RG-1, RG-2, RG-19 et RG-21 respectées ; contrôleur fin, logique dans `GestionRepas` et `Repas`, accès par `GestionVoter::CATALOGUE`, saisies sur `SaisieRepas` et `SaisieDateLimite`, jetons CSRF, fiche en une requête et liste sans N+1, textes traduits. Rien hors périmètre.
- **Vérifié dans le navigateur** (compte, plats et repas de test supprimés ensuite) : création (date vide refusée, doublon signalé avec le nom de l'établissement), recherche « veloute » trouvant « Velouté » dans le cadre Turbo, ajouts, plat du jour et suggestion du chef (page rafraîchie en place, cohérente avec la base), date limite après le début du repas refusée, en thème sombre sur ordinateur ; fiche sur mobile en thème clair, sans défilement horizontal.
- **Défaut trouvé et corrigé** (gravité moyenne, outillage) : `composer qualite` échouait quand le poste était chargé. PHPUnit (611 tests) prend environ 4 min 45 s dans le conteneur, au ras du délai de 300 s que Composer impose à chaque script : une première exécution l'a dépassé (« The process "phpunit" exceeded the timeout of 300 seconds »). Le script `tests` désactive désormais ce délai (`Composer\Config::disableProcessTimeout`), et la suite continuera de grossir.
- **Test ajouté** : période suspendue forgée à la création d'un repas, refusée (RG-19).
- **Demande du responsable du projet (fiches plats, F3.4)** : « Aucun allergène majeur » est coché d'office à la création d'un plat. Pour ne pas rendre la déclaration contradictoire dès qu'un allergène est coché, un contrôleur Stimulus `allergenes` rend les deux choix exclusifs (cocher un allergène décoche « Aucun allergène majeur », et inversement) ; le serveur garde son contrôle de contradiction (sans JavaScript, l'erreur reste affichée). À la modification, la case reflète toujours le plat. Tests : case cochée à la création, attributs Stimulus présents, tests de création adaptés ; comportement vérifié dans le navigateur.
- **Demande du responsable du projet (illustration des fiches plats, F3.4)** :
  - formes d'illustration par ordre alphabétique de leur libellé (`Collator` français), « Assiette neutre (par défaut) » en tête ;
  - couleurs par forme (`FormeAssiette::couleurs()`, reprises en partie de la maquette) : soupe et frites plutôt jaunes, viande et boulettes plutôt rouges, volaille et crème plutôt blanc cassé, etc. ;
  - forme proposée d'après l'intitulé en quittant le champ : service `SuggestionIllustration` (environ 400 mots-clés, comparés sans majuscules ni accents, mot entier au singulier ou au pluriel ; le mot-clé le plus tôt dans l'intitulé l'emporte, à la même place le plus long), interrogé par le contrôleur Stimulus `illustration` sur `GET /gestion/plats/illustration?libelle=…` (`GestionVoter::CATALOGUE`, réponse `{"forme": …}`) ;
  - choix validés par le responsable du projet : la proposition ne remplace jamais une forme choisie à la main (seulement l'assiette neutre ou une forme elle-même proposée), à la création comme à la modification ; les couleurs suivent la forme, proposée ou choisie, tant qu'aucune couleur n'a été retouchée à la main (une fiche existante dont les couleurs ne sont ni celles de sa forme ni celles par défaut est considérée comme retouchée) ; logique en PHP, réutilisable par l'import F6.4 pour illustrer les anciens plats. Sans JavaScript, rien n'est proposé.
  - Tests : unitaires (`SuggestionIllustrationTest` : exemples du responsable du projet, priorités, accents, ligatures, pluriels, mot entier, inconnu ; trois couleurs valides par forme) ; fonctionnels (tri alphabétique, couleurs sur les options, attributs Stimulus, réponses de l'adresse, accès anonyme et 403). Comportement vérifié dans le navigateur (proposition, remplacement d'une forme proposée, choix manuel conservé, couleur retouchée conservée).
- **Remarque, sans correction** : la durée de la suite de tests (près de 5 minutes) mérite d'être surveillée ; une piste, si elle gêne, serait de lancer PHPUnit en parallèle (paratest), à soumettre au responsable du projet.

### 2026-12-10 · F3.5 Création et composition d'un repas · Claude

- **Réalisé** :
  - `RepasController` (`GestionVoter::CATALOGUE`) : liste `/gestion/repas` (GET, repas à venir, 20 par page), création `/gestion/repas/nouveau` (GET, POST ; saisie refusée : 422), fiche `/gestion/repas/{id}` (GET), date limite `/date-limite` (POST, saisie refusée : fiche réaffichée en 422) et `/date-limite/recalculer` (POST), plats à proposer `/proposables/{categorie}` (GET `q`, catégorie suspendue : 404), ajout `/plats` (POST `plat`), actions `/plats/{proposition}/{retirer|monter|descendre|plat-du-jour|suggestion}` (POST ; plat proposé d'un autre repas : 404). Jeton CSRF `repas` pour les boutons de la fiche.
  - `GestionRepas` (service) : `creer()` (RG-1, RG-2), `proposer()` (`PlatNonProposableException` : plat ou catégorie suspendus, plat déjà proposé), `retirer()`, `deplacer()`, `basculerPlatDuJour()` (RG-21), `basculerSuggestion()`, `modifierDateLimite()`, `recalculerDateLimite()`, `dateLimiteCalculee()`, `composition()` (catégories de la fiche).
  - `Repas` : `getPlatsProposesDeCategorie()`, `deplacerPlatPropose()` (catégorie renumérotée de 0 à n − 1), `basculerSuggestion()` (un plat par catégorie, avec un contrôle de validation de dernier recours), `getDebut()`, `isPubliable()`.
  - Saisies `SaisieRepas` (date du jour ou plus tard, période, au moins un établissement, contrainte `RepasSansDoublon` et son validateur) et `SaisieDateLimite` (au plus tard au début du repas) ; `RepasType`, `DateLimiteType` (heure de Paris).
  - `RepasRepository` : `trouverEtablissementsEnConflit()` (avec un repas exclu, pour F3.7), `trouverFiche()` (une requête), `rechercherAVenir()` et `compterAVenir()` (trois requêtes par page). `PlatRepository::rechercherProposables()`.
  - Gabarits `gestion/repas/{liste,nouveau,fiche,proposables}.html.twig`, styles de l'éditeur dans `espaces/gestion.css`, bloc `meta` dans `base.html.twig` (rafraîchissement Turbo par morphing sur la fiche), entrée « Menus » (groupe « Activité ») de la barre latérale, traductions.
- **Revue de F3.4** : voir l'entrée « Revue de F3.4 » ci-dessous (commit e1d7b2a).
- **Critères** : les deux sont remplis et testés (date limite calculée affichée dans le champ de la fiche, modifiable, bornée, recalculable ; `isPubliable()` faux sans plat, signalé sur la fiche). Pas de migration : le schéma de F1.3 suffit.
- **Tests** : unitaires (`RepasTest` : déplacement, bornes, suggestion par catégorie, plat d'un autre repas refusé, `isPubliable()`, `getDebut()`) ; validation (deux suggestions dans une catégorie) ; dépôt (conflits, repas exclu, fiche en une requête, liste triée et paginée sans N+1, recherche des plats à proposer : suspendus, déjà proposés, autre catégorie, accents, jokers, limite) ; service (RG-1, RG-2, refus d'ajout, ordre, RG-21, suggestion, retrait, date limite saisie puis recalculée, ordre des catégories et catégories suspendues) ; fonctionnels (accès anonyme et 403 pour utilisateur, client et chef sur chaque route, barre latérale, liste, création et présélection, huit saisies invalides dont doublons et date passée, CSRF, composition affichée, recherche et ajout, ajouts interdits, composition complète, actions interdites, date limite bornée, passée et recalculée, 404).
- **Vérifié dans le navigateur** (compte, données et repas de test supprimés ensuite) : création, liste, recherche dans le cadre Turbo, ajout, « Monter », plat du jour, suggestion du chef (page rafraîchie en place), date limite refusée après le début du repas puis saisie à la main et « Revenir à la date calculée », en thème sombre sur ordinateur ; fiche sur mobile en thème clair, sans défilement horizontal.
- **Défaut évité en cours de route** : `#[MapEntity(expr: …)]` demande `symfony/expression-language`, absent : le contrôleur appelle `RepasRepository::trouverFiche()` lui-même, sans nouvelle dépendance.
- **Décisions prises** : voir F3.5 au §12.
- **Points d'attention pour la suite** :
  - F3.6 publiera par un bouton de la fiche et devra refuser un repas dont `isPubliable()` est faux ; la liste et la fiche affichent déjà le statut.
  - F3.7 : retirer un plat proposé n'est pas encore gardé par RG-13 (aucune commande ne peut exister tant qu'aucun repas n'est publiable côté client) ; ajouter la garde dans `GestionRepas::retirer()`. Pour l'unicité à la modification, passer le repas modifié à `trouverEtablissementsEnConflit()` (la contrainte `RepasSansDoublon` ne lit aujourd'hui que `SaisieRepas`).
  - F3.8 remplacera la liste par le planning ; l'entrée « Menus » de la barre latérale y mènera.
  - Deux créations simultanées du même repas (date, période, établissement) passeraient toutes deux le contrôle : l'unicité n'est pas garantie par la base (relation plusieurs-à-plusieurs), comme décidé en F1.3.

### 2026-12-10 · Revue de F3.4 Fiches plats · Claude

- **Conforme** : les deux critères sont remplis et testés (illustration générée sans photo, sur la liste, la fiche et l'aperçu ; plat suspendu toujours dans ses repas, absent de `requeteProposables()`) ; chaque élément de la description et chaque décision de l'analyse est réalisé (filtres dans l'adresse gardés par la pagination, intitulé unique dans sa catégorie, « Aucun allergène majeur », forme et couleurs facultatives, photo réduite à 800 px en JPEG, création sur une page, colonne « Menus », suspension et réactivation confirmées) ; RG-19 respectée (catégories actives, plus celle du plat) ; contrôleur fin, logique dans `GestionPlats` et `PhotoPlat`, accès par `GestionVoter::CATALOGUE`, saisie sur `SaisiePlat`, jetons CSRF, liste sans N+1, textes traduits. `composer qualite` vert. Rien hors périmètre.
- **Vérifié dans le navigateur** (compte et plat de test supprimés ensuite) : création avec un allergène, aperçu « comme le convive le verra », liste filtrée par recherche, en thème sombre sur ordinateur ; libellés des cases d'allergènes bien reliés.
- **Défaut trouvé et corrigé** (gravité moyenne, erreur 500) : la photo n'était bornée qu'en poids (2 Mo). Une image légère mais immense (un PNG uni de 12 000 × 12 000 pèse 410 Ko) passait la validation et épuisait la mémoire de PHP (512 Mo) au décodage par GD : erreur fatale. Une photo de téléphone de 48 mégapixels aurait le même effet sur un hébergement à 128 Mo. La photo est désormais bornée à 24 mégapixels (`PhotoPlat::PIXELS_MAXIMUM`, par exemple 6 000 × 4 000 ; limite technique, sans règle métier) : refusée par la validation avec un message (`maxPixels` de la contrainte `Image`), et par `PhotoPlat` avant tout décodage ; l'aide du champ le dit.
- **Tests ajoutés** : photo de plus de 24 mégapixels refusée (422, message) ; refus sans rien écrire et borne exacte acceptée (`PhotoPlatTest`).
- **Point ouvert mis à jour** : F0.6 (`memory_limit` de PHP chez OVH, au moins 256 Mo pour décoder une photo de 24 mégapixels).

### 2026-12-10 · F3.4 Fiches plats · Claude

- **Réalisé** :
  - `PlatController` (`GestionVoter::CATALOGUE`) : liste `/gestion/plats` (GET, filtres dans l'adresse sans préfixe : `q`, `categorie`, `label`, `allergene`, `statut` ; valeur inconnue ignorée ; 20 par page), création `/gestion/plats/nouveau` (GET, POST), fiche `/gestion/plats/{id}` (GET, POST : formulaire et aperçu), `/suspendre` et `/reactiver` (POST, jeton CSRF `plats`). Saisie refusée ou photo illisible : 422, erreur sur le champ.
  - `GestionPlats` (service) : `creer()`, `modifier()` (nouvelle photo écrite avant l'enregistrement, supprimée si celui-ci échoue ; ancienne photo supprimée après), `changerStatut()`. Saisie sur `Form/Donnees/SaisiePlat` (contrôle « Aucun allergène majeur », couleurs par défaut non enregistrées), `PlatType` ; filtres `FiltrePlats`, `FiltrePlatsType`.
  - `PhotoPlat` (service) : lit l'image par GD (`PhotoIllisibleException` sinon), corrige l'orientation EXIF si `exif` est là, réduit à 800 px de côté au plus sur fond blanc, écrit un JPEG qualité 82 au nom aléatoire dans `%dossier_photos_plats%` (`public/medias/plats`, `var/tests/medias/plats` en test) ; ne supprime que des noms qu'il a produits.
  - `Plat` : intitulé unique dans sa catégorie (`UniqueEntity` et index `plat_libelle_categorie`, migration `Version20261210131554`), bornes des valeurs nutritionnelles.
  - `PlatRepository` : `rechercher()` (catégorie jointe, nombre de repas par `COUNT`, allergènes en une seconde requête : pas de N+1), `compterRecherche()`, `compterActifs()`, `requeteProposables()` (actifs, par libellé : pour F3.5). `CategoriePlatRepository::requeteActivesEt()` (actives, plus celle du plat).
  - Composant `VisuelPlat` (photo, sinon `<twig:Assiette>`), aperçu `plat/_fiche.html.twig` (fiche du convive : visuel, catégorie, description, labels, 14 allergènes, valeurs nutritionnelles), gabarits `gestion/plat/*`, styles `composants/plats.css` et `espaces/gestion.css`, entrée « Plats » de la barre latérale, traductions (dont les 31 formes d'assiette).
  - Environnement : extensions `gd` et `exif` dans l'image Docker et la CI, `ext-gd` dans `composer.json` ; `public/medias/` ignoré par git, créé et ouvert en écriture par `docker/php/entrypoint.sh` ; `docs/deploiement.md` complété.
- **Revue de F3.3** : voir l'entrée « Revue de F3.3 » ci-dessous (commit 9f0cc74).
- **Critères** : les deux sont remplis et testés (illustration sans photo sur la liste, la fiche et l'aperçu, et de retour quand la photo est retirée ; plat suspendu toujours dans son repas, compté dans la colonne « Menus », absent des plats proposables). `composer qualite` vert (579 tests) ; migration descendue et remontée, schéma synchronisé.
- **Tests** : fonctionnels (accès anonyme et 403 pour utilisateur, client et chef sur chaque route, barre latérale, colonnes de la liste, filtres combinés gardés par la pagination, filtres inconnus, listes vides, création complète et aperçu, « Aucun allergène majeur », dix saisies invalides dont intitulé en double sans tenir compte des majuscules ni des accents, catégorie désactivée forgée, allergènes non déclarés ou contradictoires, photo GIF, de plus de 2 Mo ou illisible, CSRF, bornes acceptées, envoi sans couleurs, photo ajoutée, redimensionnée, remplacée et retirée, modification avec catégorie désactivée gardée, suspension et réactivation, 404) ; dépôt (tri, pagination, nombre de repas, pas de N+1, chaque filtre, jokers `%` et `_` cherchés tels quels, plats proposables) ; service (création, illustration, modification, cycle de la photo, photo illisible, saisie incomplète, suspension) ; unitaire (`PhotoPlat` : réduction paysage et portrait, petite image gardée, transparence sur fond blanc, noms uniques, fichier illisible, suppression limitée).
- **Vérifié dans le navigateur** (compte, plat et photo de test supprimés ensuite) : création avec allergènes, label, valeurs nutritionnelles, forme et couleur, puis aperçu ; envoi d'une photo (réduite à 800 px, affichée à la place de l'illustration) ; liste et fiche sur ordinateur en thème sombre, liste en cartes et création sur mobile en thème clair, sans défilement horizontal.
- **Défauts évités en cours de route** : un envoi sans les champs de couleur finissait en erreur 500 (valeur nulle sur une propriété typée) : couleurs par défaut (`empty_data`) ; Apache ne pouvait pas créer `public/medias/plats` dans le conteneur (partage Windows sans ACL) : dossier créé et ouvert en écriture par l'entrypoint.
- **Décisions prises** : voir F3.4 au §12 ; points ouverts ajoutés pour F6.4 (doublons de plats dans l'ancienne base) et F0.6 (GD, taille d'envoi, dossier des photos chez OVH).
- **Points d'attention pour la suite** :
  - Reconstruire l'image PHP une fois (`docker compose build php`, puis `docker compose up -d`) : GD et exif y sont ajoutés.
  - Les photos ne sont pas versionnées : elles vivent dans `public/medias/plats/` sur chaque serveur (à sauvegarder ; l'import F6.4 devra y reprendre celles de l'ancienne application).
  - F3.5 choisira les plats par `PlatRepository::requeteProposables()` et les affichera avec `<twig:VisuelPlat>` ; F4.2 pourra reprendre `plat/_fiche.html.twig` pour la fiche du convive.
  - La note de la revue de F1.2 sur `Plat::setCategorie(null)` est sans objet : le formulaire est lié à `SaisiePlat`, jamais à l'entité (catégorie vide = erreur de champ, testé).
  - Deux créations simultanées du même intitulé dans la même catégorie finiraient, pour la seconde, en erreur 500 sur l'index unique (même cas rare que les catégories et les périodes).

### 2026-12-10 · Revue de F3.3 Catégories de plats · Claude

- **Conforme** : le critère est rempli et testé (l'ordre choisi est celui de `requeteActives()` en SQL et de `comparerOrdre()` en PHP, position puis ordre de création) ; chaque élément de la description et chaque décision de l'analyse est réalisé (liste ordonnée, glisser-déposer Stimulus maison, boutons « Monter » / « Descendre » avec retour du focus, ordre complet renuméroté et ordre périmé ou forgé refusé, panneau de création avec position proposée, fiche, suspension et réactivation confirmées, libellé unique sans tenir compte des majuscules ni des accents, limite de 0 à 10) ; RG-19 préparée ; contrôleur fin, logique dans `GestionCategories` (une écriture pour l'ordre), accès par `GestionVoter::CATALOGUE`, saisie sur `SaisieCategorie`, jetons CSRF, textes traduits. Tests complets (accès par rôle, bornes, CSRF, ordres forgés, 404). Rien hors périmètre.
- **Vérifié dans le navigateur** (compte et catégorie de test supprimés ensuite) : création par le panneau, « Monter » et « Descendre » au clavier (focus rendu au bouton encore actif), liste en cartes et fiche sur mobile en thème clair, liste sur ordinateur en thème sombre ; glisser-déposer par événements simulés.
- **Défauts trouvés et corrigés** :
  - (gravité faible) un glisser-déposer abandonné (Échap, ou ligne lâchée hors du tableau) enregistrait quand même l'ordre affiché pendant le glissement. La ligne reprend désormais sa place et rien n'est envoyé ; le dépôt est noté par l'événement `drop` (la ligne glissée, passée sous le pointeur, l'accepte aussi).
  - (gravité faible, aussi dans F3.2) derrière une catégorie ou une période à la position maximale, la position proposée à la création (maximum + 1) était refusée par la validation : `positionSuivante()` est plafonnée à `POSITION_MAXIMUM`.
- **Tests ajoutés** : position suivante plafonnée (catégories et périodes) ; le glisser-déposer n'a pas de test automatisé (pas de test JavaScript dans le projet), vérifié à la main.

### 2026-12-10 · F3.3 Catégories de plats · Claude

- **Réalisé** :
  - `CategoriePlatController` (`GestionVoter::CATALOGUE`) : liste `/gestion/categories` (GET), création `/gestion/categories/nouvelle` (POST ; saisie refusée = liste réaffichée en 422, panneau rouvert), ordre `/gestion/categories/ordre` (POST : `ordre[]` donne toutes les catégories dans l'ordre, `deplacer` = « id:monter » ou « id:descendre » en déplace une d'une place), fiche `/gestion/categories/{id}` (GET, POST), `/suspendre` et `/reactiver` (POST). Jeton CSRF `categories` pour l'ordre et le statut.
  - `GestionCategories` (service) : `creer()`, `modifier()`, `changerStatut()`, `reordonner()` (positions renumérotées de 1 à n en une écriture ; `OrdreCategoriesPerimeException` si la liste ne contient pas exactement toutes les catégories), `deplacer()`. Saisie sur `Form/Donnees/SaisieCategorie`, jamais sur l'entité ; `CategoriePlatType` (obligatoire en interrupteur, aide reliée par `aria-describedby`).
  - `CategoriePlat` : libellé unique (migration `Version20261210093901`), `LIMITE_MAXIMUM` (10), `POSITION_MAXIMUM`, `comparerOrdre()` ; `VerificateurComposition` l'utilise.
  - `CategoriePlatRepository` : `requeteActives()` (RG-19, pour F3.4 et F4.3), `trouverToutes()`, `positionSuivante()`.
  - Contrôleur Stimulus `reordonner` : glisser-déposer HTML natif par la poignée de la ligne, soumission du formulaire au dépôt ; après « Monter » / « Descendre », le focus revient au bouton utilisé (ou à l'autre en bout de liste), retenu dans `sessionStorage`.
  - Gabarits `gestion/categorie/liste.html.twig` (tableau dans le formulaire d'ordre, panneau `dialog.modal.drawer`), `fiche.html.twig`, `_champs.html.twig` (champs communs) ; styles `.ordonnable` (poignée masquée sur écran tactile, carte empilée sur mobile avec les flèches en bas) ; barre latérale.
  - `CategoriePlatFactory` : libellé par défaut unique (« Catégorie N »).
- **Revue de F3.2** : voir l'entrée « Revue de F3.2 » ci-dessous (commit 0d767c3).
- **Critère** : l'ordre choisi est celui des catégories actives proposées (SQL) et de la vérification d'une commande (PHP), testé après un réordonnancement. L'écran client (F4.3) n'existe pas encore : il devra prendre `requeteActives()`. `composer qualite` vert (546 tests) ; migration descendue et remontée.
- **Tests** : fonctionnels (accès anonyme et 403 pour utilisateur, client et chef sur chaque route, barre latérale, liste et ordre, boutons inactifs en bout de liste, liste vide, création, dix saisies invalides dont libellé en double, limite hors bornes et position trop grande, bornes 0, 10 et maximum acceptées, CSRF partout, glisser-déposer, monter et descendre, cinq ordres périmés ou forgés, modification, suspension et réactivation, 404) ; dépôt (ordre, actives, position suivante, même ordre en SQL et en PHP) ; service (création, modification, saisie incomplète, renumérotation inactives comprises, ordres refusés, déplacement, suspension) ; unitaire (`comparerOrdre()`).
- **Vérifié dans le navigateur** (compte et catégories de test supprimés ensuite) : glisser-déposer (par événements simulés : le navigateur de vérification se déclare tactile), « Monter » au clavier avec retour du focus, liste et panneau sur mobile en thème clair, fiche sur ordinateur en thème sombre.
- **Défaut évité en cours de route** : une redirection vers la liste avec une ancre (`#deplacer-…`) n'était pas réaffichée par Turbo (même adresse à l'ancre près) : l'écran gardait l'ancien ordre et le clic suivant envoyait un ordre périmé. D'où le focus retenu côté navigateur.
- **Décisions prises** : voir F3.3 au §12 ; un point ouvert ajouté pour F6.4 (doublons et limites de l'ancienne table `dish_category`).
- **Points d'attention pour la suite** :
  - F3.4 proposera les catégories par `CategoriePlatRepository::requeteActives()` et devra garder la catégorie, désactivée, d'un plat existant.
  - Sur un écran tactile, pas de glisser-déposer (le HTML natif ne le gère pas) : les flèches le remplacent.
  - `composer qualite` dépasse la limite de 300 s de Composer (tests d'environ 3 min) : lancer avec `-e COMPOSER_PROCESS_TIMEOUT=0`, ou ajouter `"process-timeout": 0` à `composer.json` si le responsable du projet le souhaite.
  - Deux créations simultanées du même libellé finiraient, pour la seconde, en erreur 500 sur l'index unique (même cas rare que les périodes).

### 2026-12-10 · Revue de F3.2 Périodes · Claude

- **Conforme** : le critère est rempli et testé (changer le délai ou l'heure ne change pas la date limite d'un repas existant) ; chaque élément de la description et chaque décision de l'analyse est réalisé (liste dans l'ordre d'affichage, panneau de création avec position proposée, fiche, suspension et réactivation confirmées, libellé unique sans tenir compte des majuscules ni des accents, délai de 0 à 336 h, aide sur la fiche) ; RG-19 préparée (`requeteActives()`) ; contrôleur fin, logique dans `GestionPeriodes`, accès par `GestionVoter::CATALOGUE`, saisie sur `SaisiePeriode`, jetons CSRF, textes traduits. Rien hors périmètre.
- **Vérifié dans le navigateur** (compte et périodes de test supprimés ensuite) : liste vide, panneau (focus sur le libellé), création, fiche, thème sombre.
- **Défaut trouvé et corrigé** (gravité moyenne, erreur 500) : une position supérieure au plus grand entier de la colonne (par exemple 3 000 000 000) passait la validation et finissait en erreur 500 à l'enregistrement (« Out of range value for column 'position' »). La position est désormais bornée par `Periode::POSITION_MAXIMUM` (2 147 483 647, limite technique de la colonne, sans nouvelle règle métier), dans `SaisiePeriode`, l'entité et l'attribut `max` du champ.
- **Tests ajoutés** : position trop grande refusée (422, panneau rouvert), position maximale acceptée.
- **Point d'attention** : F3.3 (catégories) a aussi une position ; reprendre la même borne.

### 2026-12-10 · F3.2 Périodes · Claude

- **Réalisé** :
  - `PeriodeController` (`GestionVoter::CATALOGUE`) : liste `/gestion/periodes` (GET), création `/gestion/periodes/nouvelle` (POST ; saisie refusée = liste réaffichée en 422, panneau rouvert), fiche `/gestion/periodes/{id}` (GET, POST), `/suspendre` et `/reactiver` (POST, jeton CSRF `periodes`).
  - `GestionPeriodes` (service) : `creer()`, `modifier()`, `changerStatut()`. Saisie sur `Form/Donnees/SaisiePeriode` (`UniqueEntity`, délai de 0 à `Periode::DELAI_MAXIMUM`), jamais sur l'entité ; `PeriodeType` (heure en `TimeType` `single_text`, délai et position en `IntegerType`, aides reliées par `aria-describedby`).
  - `PeriodeRepository` : `trouverToutes()` (position, libellé), `positionSuivante()`, `requeteActives()` (RG-19, pour F3.5).
  - `Periode` : libellé unique (migration `Version20261210083827`), délai plafonné à 336 h.
  - Gabarits `gestion/periode/liste.html.twig` (panneau `dialog.modal.drawer`, champ libellé en `autofocus`) et `fiche.html.twig` ; heure affichée « 12 h 00 », délai « 24 h avant » ou « À l'heure du service » ; barre latérale.
  - Classes de la fiche réduite de F3.1 rendues communes : `.fiche-etablissement` → `.fiche-reduite`, `.statut-etablissement` → `.statut-fiche`.
  - `PeriodeFactory` : libellé par défaut unique (« Service N ») ; `dejeuner()` et `diner()` donnent les libellés réels.
- **Revue de F3.1** : voir l'entrée « Revue de F3.1 » ci-dessous (commit 2a1e4de).
- **Critère** : changer le délai (et l'heure) d'une période ne change pas la date limite d'un repas existant, testé dans le service et dans le parcours. `composer qualite` vert.
- **Tests** : fonctionnels (accès anonyme et 403 pour utilisateur, client et chef sur chaque route, barre latérale, liste et ordre, liste vide, création, onze saisies invalides dont libellé en double, délai hors limites et heure invalide, bornes 0 et 336 acceptées, CSRF à la création, à la modification et à la suspension, modification, suspension et réactivation, 404) ; dépôt (ordre, actives, position suivante) ; service (création, modification, repas existant intact, saisie incomplète, suspension).
- **Vérifié dans le navigateur** (compte et période de test supprimés ensuite) : liste vide, panneau rouvert sur un délai de 400 h, création, fiche ; ordinateur en thème sombre, liste sur mobile en thème clair.
- **Décisions prises** : voir F3.2 au §12 ; un point ouvert ajouté pour F6.4 (doublons de libellés de périodes dans l'ancienne base).
- **Points d'attention pour la suite** :
  - `IntegerType` arrondit une saisie décimale (« 2,5 ») au lieu de la refuser : comportement standard de Symfony, sans gravité ici (le champ du navigateur est de type nombre).
  - F3.5 (repas) proposera les périodes par `PeriodeRepository::requeteActives()` et devra garder la période, désactivée, d'un repas modifié (F3.7).
  - Deux créations simultanées du même libellé finiraient, pour la seconde, en erreur 500 sur l'index unique (même cas rare que les établissements).

### 2026-12-10 · Revue de F3.1 Établissements · Claude

- **Conforme** : les deux critères sont remplis et testés (libellé unique sans tenir compte des majuscules ni des accents, à la création comme à la modification ; établissement suspendu absent de l'inscription, de retour une fois réactivé) ; chaque élément de la description et chaque décision de l'analyse est réalisé (liste filtrable et paginée, filtres dans l'URL, panneau de création, fiche réduite, suspension et réactivation confirmées avec le nombre de comptes, filtre des utilisateurs avec les établissements désactivés) ; RG-19 respectée ; contrôleur fin, logique dans `GestionEtablissements`, accès par `GestionVoter::CATALOGUE`, saisie sur `SaisieEtablissement` (jamais sur l'entité), jetons CSRF, comptages en une requête (pas de N+1), textes traduits. Rien hors périmètre. Couverture des classes de F3.1 : 100 %. `composer qualite` vert.
- **Vérifié dans le navigateur** (compte et établissement de test supprimés ensuite) : liste, panneau rouvert sur un libellé en double (« caserne MAGNAN » refusé face à « Caserne Magnan »), création, fiche, suspension par la fenêtre de confirmation ; ordinateur en thème sombre, liste filtrée « Inactifs » sur mobile en thème clair.
- **Défaut trouvé et corrigé** (gravité faible, accessibilité) : à l'ouverture du panneau « Nouvel établissement », et surtout à sa réouverture sur une erreur, le focus allait au bouton de fermeture et non au champ à saisir ou à corriger. Le champ porte désormais `autofocus` (pris en compte par `showModal()`, sans effet au chargement de la page, le panneau étant fermé).
- **Tests ajoutés** : `autofocus` du champ du panneau (attributs du champ conservés) ; sur la fiche, libellé vide refusé et jeton CSRF faux refusé sans toucher à l'établissement (seule la création les vérifiait).
- **Remarque** (sans correction) : la page met environ 3 s à charger quand les tests tournent en même temps dans le conteneur ; un clic sur « Nouvel établissement » avant le chargement de Stimulus n'ouvre rien (comportement commun à tous les dialogues).

### 2026-12-10 · F3.1 Établissements · Claude

- **Réalisé** :
  - `EtablissementController` (`GestionVoter::CATALOGUE`) : liste `/gestion/etablissements` (GET), création `/gestion/etablissements/nouveau` (POST ; saisie refusée = liste réaffichée en 422, panneau rouvert par la valeur `ouvert` du contrôleur Stimulus `dialogue`), fiche `/gestion/etablissements/{id}` (GET, POST du libellé), `/suspendre` et `/reactiver` (POST, jeton CSRF `etablissements`).
  - `GestionEtablissements` (service) : `creer()`, `modifier()`, `changerStatut()`. Saisie sur `Form/Donnees/SaisieEtablissement` (`UniqueEntity` avec `entityClass` et `identifierFieldNames`), jamais sur l'entité : une saisie refusée ne touche pas l'établissement affiché.
  - `EtablissementRepository` : `rechercher()` (comptes rattachés par `LEFT JOIN … GROUP BY`, une seule requête), `compterRecherche()`, `compterActifs()`, `trouverTous()` (actifs puis désactivés, pour le filtre des utilisateurs) ; `trouverActifs()` retiré (plus utilisé). `UtilisateurRepository::compterConvives()`.
  - Filtres : `FiltreEtablissementsType` sur `Form/Donnees/FiltreEtablissements` (GET sans préfixe, valeurs inconnues ignorées) ; statut en liens `.seg` (maquette), recherche qui garde le statut, pagination qui garde les deux.
  - Gabarits `gestion/etablissement/liste.html.twig` (panneau `dialog.modal.drawer`) et `fiche.html.twig` ; styles `.seg`, `.drawer`, `.fiche-etablissement` dans `espaces/gestion.css` ; barre latérale : groupe « Référentiels » construit selon les droits.
  - `FiltreUtilisateursType` (F2.8) : tous les établissements, désactivés signalés.
- **Revue de F2.8** : voir l'entrée « Revue de F2.8 » ci-dessous (commit fbf847f).
- **Critères** : libellé unique (« csp cesar » refusé face à « CSP César », à la création comme à la modification ; son propre libellé accepté) ; établissement suspendu absent de l'inscription, puis de retour une fois réactivé. `composer qualite` vert (504 tests).
- **Tests** : fonctionnels (accès anonyme et 403 pour utilisateur, client et chef sur chaque route, barre latérale, liste et comptages, filtres et pagination, filtres inconnus, liste vide, création, libellé en double, vide ou trop long, CSRF, modification, suspension et réactivation, 404) ; dépôt (comptages en une requête, filtres, jokers échappés, tri) ; service ; convives ; filtre des utilisateurs sur un établissement désactivé.
- **Vérifié dans le navigateur** (compte et établissements de test supprimés ensuite) : liste, panneau rouvert sur un libellé en double, renommage, suspension par la fenêtre de confirmation, lien vers les utilisateurs d'un établissement suspendu ; ordinateur en thème sombre, mobile en thème clair.
- **Décisions prises** (validées à l'analyse) : voir F3.1 au §12.
- **Points d'attention pour la suite** :
  - Deux créations simultanées du même libellé finiraient, pour la seconde, en erreur 500 sur l'index unique (même cas rare que les adresses e-mail).
  - Après une création refusée, l'adresse affichée est `/gestion/etablissements/nouveau` : recharger la page renvoie le formulaire (comme les autres formulaires réaffichés en 422).
  - F3.5 (repas) devra proposer les établissements actifs (`requeteActifs()`, RG-19) et garder ceux, désactivés, déjà liés à un repas modifié (`requeteActifsEt()` ne prend qu'un établissement : à généraliser).

### 2026-12-10 · Revue de F2.8 Gestion des utilisateurs · Claude

- **Conforme** : les deux critères sont remplis et testés (un administrateur ne change ni son rôle ni son statut sur sa fiche, envoi forgé compris, et ne s'y supprime pas ; liste sans N+1) ; chaque élément de la description et chaque décision de l'analyse est réalisé (liste filtrable et paginée par 20, filtres dans l'URL, fiche, suppression confirmée, matrice §5, acceptation d'office de la demande sans e-mail) ; RG-19 et RG-22 respectées ; logique dans `GestionUtilisateurs` et `SuppressionCompte` (transactions), contrôleur fin, accès par `GestionVoter`, saisie sur `FicheUtilisateur`, jetons CSRF, textes traduits. Tests complets (accès anonyme et par rôle en 403, 404, CSRF, saisies invalides, établissement désactivé, session de la personne modifiée). Rien hors périmètre. `composer qualite` vert.
- **Vérifié dans le navigateur** (comptes et établissements de test supprimés ensuite) : liste et filtres sur ordinateur en thème sombre et sur mobile en thème clair, fiche d'un client rattaché à un établissement désactivé.
- **Défauts trouvés et corrigés** (gravité faible) :
  - accessibilité : l'aide de l'interrupteur « Compte actif » (et, sur sa propre fiche, l'explication de son blocage) n'était pas reliée au champ ; `aria-describedby` ajouté ;
  - l'établissement désactivé d'un compte, gardé dans la liste de la fiche, ne se distinguait pas des autres : il est affiché « Libellé (désactivé) » (`utilisateur.fiche.etablissement_desactive`).
- **Tests ajoutés** : les deux corrections (libellé de l'établissement désactivé, `aria-describedby` de l'interrupteur).
- **Remarques** (sans correction) : un compte rattaché à un établissement désactivé ne peut pas être retrouvé par le filtre d'établissement, qui ne propose que les actifs (à revoir avec F3.1 si souhaité) ; `?page=abc` répond 404 (comportement de `MapQueryParameter`, comme les autres listes).

### 2026-12-10 · F2.8 Gestion des utilisateurs · Claude

- **Réalisé** :
  - Liste `/gestion/utilisateurs` (`UtilisateurController`, `GestionVoter::UTILISATEURS`) : recherche par nom, prénom ou e-mail (`%` et `_` échappés), filtres rôle, établissement (ou « sans établissement »), statut ; filtres dans l'URL et gardés par la pagination (20 par page), filtres inconnus ignorés ; répartition par rôle en une requête (`compterParRole()`) ; établissement chargé avec les comptes (pas de N+1, testé) ; matrice des permissions (§5) pour information.
  - Fiche `/gestion/utilisateurs/{id}` : prénom, nom, e-mail (unique), rôle, établissement (obligatoire pour un client), actif ; inscription, dernière connexion, état de la demande d'accès. Logique dans `GestionUtilisateurs::modifier()` (transaction, `ModificationDeSoiException`) ; saisie sur `FicheUtilisateur`, jamais sur le compte.
  - `RoleUtilisateur` (enum) : rôle le plus haut d'une liste de rôles (`Utilisateur::getRolePrincipal()`), rôles à enregistrer (`setRolePrincipal()`, qui ne touche pas aux rôles si le plus haut ne change pas, pour ne pas fermer une session sans raison).
  - Suppression après confirmation, partagée avec « Mon compte » : `SuppressionCompte` (sorti de `MonCompte`, tests déplacés), dernier administrateur actif toujours refusé.
  - `DemandeClient::accepterDOffice()` (sans e-mail), que `accepter()` utilise désormais.
- **Revue de F2.7** : voir l'entrée « Revue de F2.7 » ci-dessous (commit 3d949a7).
- **Critères** : un administrateur ne peut changer ni son rôle ni son statut sur sa propre fiche (champs figés, envoi forgé ignoré, service qui refuse) ni supprimer son compte ici (403, lien vers « Mon compte ») ; liste sans N+1. `composer qualite` vert (486 tests).
- **Vérifié dans le navigateur** (comptes, établissement et demande de test supprimés ensuite) : liste et filtres, client sans établissement refusé, acceptation d'office de la demande, sa propre fiche sur mobile en thème sombre, suppression par la fenêtre de confirmation. Libellé de répartition reformulé (« clients : 1 » au lieu de « 1 clients »).
- **Décisions prises** (validées à l'analyse) : voir F2.8 au §12 ; point ouvert F2.8 / §5 retiré du §13, réponse au §5.
- **Points d'attention pour la suite** :
  - L'acceptation d'office s'applique dès que le compte reçoit un rôle client ou plus (chef, administrateur compris) avec un établissement ; l'établissement retenu est celui de la fiche, pas celui de la demande.
  - Le filtre par établissement ne propose que les établissements actifs (RG-19) ; F3.1 pourra en tenir compte.
  - Deux administrateurs peuvent se rétrograder l'un l'autre : risque accepté, seul le dernier administrateur actif est protégé à la suppression.
  - Remarque de F2.6 non traitée : une demande d'un compte désactivé reste proposée à l'acceptation.
  - Les tests de F2.5 sur la barre latérale suivent la nouvelle cible de l'entrée « Utilisateurs ».

### 2026-12-09 · Revue de F2.7 Mon compte · Claude

- **Conforme** : les deux critères sont remplis et testés (unicité de l'e-mail, propre adresse acceptée même écrite autrement ; `getAllergenesSignalesDans()` prête pour F4.2 et F4.3) ; chaque élément de la description et chaque décision de l'analyse est réalisé (mot de passe pour changer d'adresse, dernier administrateur actif, nouvelle demande sans accès aux menus, 5 erreurs par minute) ; RG-14, RG-19, RG-20 respectées ; logique dans `MonCompte` et `DemandesClient`, contrôleur fin, profil saisi sur un objet `Profil` (le compte en session n'est jamais touché par une saisie invalide), jetons CSRF, suppression en une requête et dans une transaction, textes traduits. Rien hors périmètre. `composer qualite` vert.
- **Vérifié dans le navigateur** (compte et établissement de test supprimés ensuite) : chef sans établissement, changement d'adresse sans mot de passe refusé, nouvelle demande envoyée puis affichée « en cours », ordinateur en thème sombre et mobile en thème clair.
- **Défaut trouvé et corrigé** (gravité faible, affichage) : un mot de passe actuel laissé vide affichait deux erreurs, « Saisissez votre mot de passe actuel » et « Ce mot de passe n'est pas le bon » (`UserPassword` refuse aussi le vide), dans les trois formulaires (profil, mot de passe, suppression). Les deux contraintes sont désormais enchaînées par `Assert\Sequentially` (`MotDePasseActuelType`, `Profil`). Les tests vérifiaient le premier message sans compter les erreurs : ils exigent maintenant une seule erreur, et échouent sans la correction.
- **Tests ajoutés** : mot de passe vide dans les trois formulaires ; établissement désactivé envoyé directement dans une nouvelle demande, refusé (RG-19 ; jusqu'ici seule son absence de la liste était testée).
- **Nettoyage** : deux clés de traduction inutilisées supprimées (`compte.identite.mot_de_passe_actuel`, `compte.mot_de_passe.actuel`) ; commentaire de `CompteController::estAccepte()` corrigé : quand les essais sont épuisés, le mot de passe est bien vérifié par le validateur, mais le résultat est ignoré et refusé quel qu'il soit.
- **Remarques** (sans correction) : l'alerte « Accès aux menus fermé » d'un compte sans établissement dit de s'adresser à la cuisine centrale alors que la nouvelle demande est proposée juste en dessous (texte de F2.1, à reformuler si le responsable le souhaite) ; « Annuler les changements » (bouton `reset`) revient aux valeurs de la page affichée, donc à la saisie refusée après une erreur, pas aux valeurs enregistrées.

### 2026-12-09 · F2.7 Mon compte · Claude

- **Réalisé** :
  - `MonCompte` (service) : `modifierProfil()` (identité, régime, allergènes ; notifications reçues, les types que le compte ne peut pas recevoir gardant leur réglage), `changerMotDePasse()` (le lien de réinitialisation en cours ne sert plus), `peutSupprimer()` et `supprimer()` (commandes supprimées en une requête, `CommandeRepository::supprimerDeLUtilisateur()`, puis le compte ; demandes et notifications suivent par `ON DELETE CASCADE`, demandes traitées et invitations créées gardées sans auteur ; dernier administrateur actif refusé, `DernierAdministrateurException`).
  - `DemandesClient::deposer()` : nouvelle demande (RG-14, `DemandeEnAttenteException`), compte verrouillé dans une transaction tenue à la main (comme `traiter()`, pour ne pas fermer l'EntityManager), notification `nouvelle_demande`. `Inscripteur` s'en sert désormais (plus de duplication) ; sa constante `LIEN_DEMANDES` est remplacée par la route.
  - Formulaires : `ProfilType` sur l'objet `Form/Donnees/Profil` (le compte en session n'est jamais modifié par une saisie invalide ; mot de passe actuel exigé par le groupe `changement_email` seulement si l'adresse change), `MotDePasseActuelType` (contrainte `UserPassword`), `ModificationMotDePasseType`, `NouvelleDemandeType` (établissements actifs), `SuppressionCompteType`. `AdresseNonInscrite` accepte l'adresse du compte modifié (`SaisieDUnCompte`).
  - `EssaisMotDePasse` : 5 erreurs par minute et par compte sur le mot de passe actuel (limiteur `mot_de_passe_actuel`) ; essais épuisés = mot de passe refusé sans être vérifié ; un succès remet à zéro.
  - `CompteController` : `/mon-compte` (GET) et quatre envois POST (`/profil`, `/mot-de-passe`, `/demande`, `/suppression`) ; saisie invalide = page réaffichée en 422. Après un changement d'adresse ou de mot de passe, `Security::login()` garde la session ouverte ; les autres sessions sont fermées par `isEqualTo()`. Suppression : `Security::logout(false)` puis connexion avec un message.
  - Entité : `Utilisateur::getTypesNotificationRecevables()` (§9) et `getAllergenesSignalesDans(Plat)` (RG-20, pour F4.2 et F4.3) ; `UtilisateurRepository::compterAdministrateursActifs()`, `AllergeneRepository::requeteParLibelle()`.
  - Gabarit `compte/compte.html.twig` selon la maquette (sections, `grid2`, cases d'allergènes, interrupteurs, pied « Enregistrer » collant sur ordinateur) ; nouvelle demande placée dans la section « Établissement » par l'attribut `form` (pas de formulaire imbriqué) ; fenêtre de suppression rouverte d'elle-même après un mot de passe refusé (valeur `ouvert` du contrôleur Stimulus `dialogue`).
  - Tests (452 au total, tous verts) : unitaires (types recevables par rôle, allergènes signalés), service (profil, réglages de notification gardés, mot de passe, suppression complète, dernier administrateur, `deposer()` et RG-14), parcours (13 : accès anonyme, affichage par rôle, profil, saisie invalide sans effet sur la session, unicité de l'e-mail, mot de passe exigé pour changer d'adresse, session gardée et connexion avec la nouvelle adresse, changement de mot de passe qui ferme l'autre session, limite des essais, nouvelle demande après refus, client validé refusé, CSRF, suppression, dernier administrateur désactivé entre l'affichage et l'envoi).
  - Vérifié dans le navigateur (compte de test supprimé ensuite) : chef sans établissement (nouvelle demande proposée, deux notifications), enregistrement du profil, fenêtre de suppression rouverte avec l'erreur ; ordinateur en thème clair, mobile en thème sombre.
- **Revue de F2.6** : voir l'entrée « Revue de F2.6 » plus bas.
- **Décisions prises** (validées par le responsable du projet à l'analyse) : voir F2.7 (§12). Le point ouvert sur les notifications client par e-mail ou SMS de la maquette est fermé : non retenues.
- **Points d'attention pour la suite** :
  - **F2.8** : reprendre `MonCompte::peutSupprimer()` et `compterAdministrateursActifs()` pour le critère « un administrateur ne peut pas se retirer son rôle ni se désactiver » ; supprimer un utilisateur depuis la gestion = `MonCompte::supprimer()` (commandes d'abord) ;
  - **F4.2 et F4.3** : signaler les plats avec `Utilisateur::getAllergenesSignalesDans($plat)` (RG-20 : avertissement, sans blocage) ; penser à charger `allergenesASignaler` sans N+1 ;
  - `Security::login()` après un changement d'adresse ou de mot de passe passe par `LoginSuccessEvent` : `derniereConnexion` est mise à jour à ce moment-là ;
  - les tests qui comptent des essais limités vident `cache.rate_limiter` dans `setUp()` (les identifiants repartent de 1 à chaque test) ;
  - deux changements d'adresse simultanés vers la même adresse finiraient, pour le second, en erreur 500 sur la contrainte unique (même cas rare que F2.3 et F2.5).

### 2026-12-09 · Revue de F2.6 Traitement des demandes client · Claude

- **Conforme** : les deux critères sont remplis et testés (demande traitée une seule fois, relue et verrouillée en transaction ; accès aux menus à la requête suivante, sans reconnexion) ; RG-14 et RG-15 respectées ; e-mails d'acceptation et de refus (HTML échappé, version texte, sujet « [2CA] ») ; logique dans `DemandesClient`, contrôleur fin, droits par `GESTION_UTILISATEURS`, jetons CSRF, listes sans N+1, textes traduits ; décisions de l'analyse appliquées (option B pour la session, établissement désactivé, motif de 500 caractères). `StockageJetonRolesAJour` relu au regard du pare-feu : ni `remember_me` ni `switch_user` ne sont configurés, seuls les `UsernamePasswordToken` sont recréés. Rien hors périmètre. `composer qualite` vert.
- **Vérifié dans le navigateur** (données locales supprimées ensuite) : liste et badge de la barre latérale, acceptation et refus par les fenêtres de confirmation, motif contenant du HTML affiché échappé dans l'historique et dans l'e-mail, e-mails dans Mailpit ; ordinateur en thème sombre et clair, mobile en thème clair.
- **Défauts trouvés** : aucun dans le code.
- **Tests corrigés ou ajoutés** :
  - `testSeulsLesAdministrateursTraitentLesDemandes` acceptait 302 ou 403 pour chaque rôle : une redirection aurait masqué une action réussie. Il exige désormais une 403 pour l'utilisateur, le client et le chef, en lecture comme en action.
  - Nouveau `testLHistoriqueGardeUneDemandeDontLAdministrateurAEteSupprime` : `traiteePar` vidé en base (`SET NULL`) et mention « par un administrateur supprimé » dans l'historique (branche du gabarit jusqu'ici non testée).
- **Remarques** (sans correction) : une demande d'un compte désactivé peut être acceptée ; l'utilisateur reçoit alors un e-mail lui annonçant l'accès aux menus alors qu'il ne peut pas se connecter (cas rare, non tranché par le document ; à revoir avec F2.8 si besoin). Les messages flash déjà traduits repassent par `|trans` dans `base.html.twig` : sans effet aujourd'hui, mais un message contenant une clé de traduction existante serait remplacé.

### 2026-12-09 · F2.6 Traitement des demandes client · Claude

- **Réalisé** :
  - `DemandesClient` (service) : `accepter()` (RG-15) et `refuser()` (motif facultatif, nettoyé). La demande est relue et verrouillée (`refresh` avec `PESSIMISTIC_WRITE`) dans une transaction tenue à la main : une demande déjà traitée lève `DemandeDejaTraiteeException`, sans fermer l'EntityManager (ce que ferait `wrapInTransaction()`) ; un établissement désactivé empêche l'acceptation (`EtablissementInactifException`). E-mail envoyé par `Courrier` après l'enregistrement : un échec SMTP garde la décision, l'administrateur est prévenu.
  - `DemandeClientRepository` : `trouverATraiter()`, `trouverTraitees()` (paginé ; utilisateur, établissement et administrateur joints, sans N+1), `compterEnAttente()`, `compterTraitees()`.
  - `Gestion\DemandeController` (`GESTION_UTILISATEURS`) : `/gestion/demandes` (en attente, plus anciennes d'abord ; historique paginé), `POST …/{id}/accepter` (jeton CSRF `demandes`, fenêtre de confirmation) et `POST …/{id}/refuser` (`RefusDemandeType`, un formulaire nommé par demande, motif de 500 caractères au plus, dans une fenêtre). Gabarits `gestion/demande/` ; e-mails `demande_acceptee` et `demande_refusee` (HTML et texte).
  - Barre latérale : entrée « Demandes » avec le nombre en attente (fonction Twig `demandes_en_attente()`, `DemandesExtension`), badge `<em>` de la maquette.
  - **Session (option B)** : `Utilisateur::isEqualTo()` ne ferme plus la session quand des rôles ont seulement été ajoutés. `StockageJetonRolesAJour` remplace la classe du service `security.untracked_token_storage` (`services.yaml`) : le jeton relu de la session est recréé avec les rôles du compte avant le contrôle d'accès. Une décoration n'est pas possible : le pare-feu « lazy » exige la classe `TokenStorage`.
  - Tests (429 au total, tous verts) : unitaires (`isEqualTo`, `StockageJetonRolesAJour`), dépôt (tri, statuts, pagination, sans N+1), service (RG-15, refus avec et sans motif, e-mails, demande traitée entre-temps en base, acceptée puis refusée, établissement désactivé, échec SMTP), parcours (accès par rôle et anonyme, liste et badge, état vide, acceptation, refus avec et sans motif, 500 caractères acceptés, 501 refusés, jetons CSRF faux, double traitement, établissement désactivé, 404, échec SMTP, pagination, accès aux menus sans reconnexion, rôle retiré qui ferme la session). Contrôle par mutation : sans la mise à jour du jeton, le test du second critère échoue.
  - Vérifié dans le navigateur (données locales supprimées ensuite) : un utilisateur connecté, en attente, est renvoyé vers « Mon compte » ; sa demande est acceptée depuis une autre session administrateur ; à sa requête suivante, il arrive sur l'accueil client sans se reconnecter. E-mail d'acceptation dans Mailpit ; refus avec motif par la fenêtre ; historique en thème sombre sur ordinateur et en thème clair sur mobile.
- **Revue de F2.5** : voir l'entrée « Revue de F2.5 » plus bas.
- **Décisions prises** (validées par le responsable du projet à l'analyse) : session mise à jour (option B) ; acceptation refusée si l'établissement est désactivé ; motif de 500 caractères au plus.
- **Points d'attention pour la suite** :
  - **F2.7** : « Mon compte » affiche déjà la demande refusée et son motif ; la nouvelle demande après un refus reste à faire (RG-14 : une seule en attente) ;
  - **F2.8** : changer les rôles d'un utilisateur ferme sa session s'il en perd, et la met à jour s'il en gagne ; l'entrée « Demandes » peut rejoindre la page Utilisateurs si le responsable le souhaite ;
  - `loginUser()` des tests crée un `TestBrowserToken`, que `StockageJetonRolesAJour` ne met pas à jour : pour tester un rôle gagné, se connecter par le formulaire (voir `GestionDemandesTest`, `ControleAccesTest`) ;
  - **durée des tests** (corrigée après F2.6, avec l'accord du responsable du projet) : les tests tournent sans debug (`APP_DEBUG=0` dans `phpunit.dist.xml`), car le debug faisait vérifier à chaque démarrage du noyau des centaines de fichiers à travers le partage Windows. Le cache de test est vidé au début de chaque exécution (`tests/bootstrap.php`) pour ne jamais tester un code périmé. OPcache est aussi actif en ligne de commande (`docker/php/php.ini` ; `docker compose up -d --build php` après une mise à jour). La suite passe de 3 min 20 à 1 min 40 environ ; `composer qualite` prend 2 min 25. Ne jamais lancer deux suites en même temps : elles partagent la base et le cache de test.
### 2026-12-09 · Revue de F2.5 Invitations · Claude

- **Conforme** : les trois critères sont remplis et testés (adresse déjà inscrite refusée, invitation expirée ou utilisée refusée, renvoi qui invalide l'ancienne) ; RG-17 respectée (7 jours, usage unique, jeton stocké haché) ; logique dans `Invitations`, transactions explicites, e-mail envoyé hors transaction ; accès par `GESTION_UTILISATEURS` ; jetons CSRF ; établissements actifs seulement (RG-19) ; liste en attente sans N+1 ; textes traduits. Rien hors périmètre.
- **Vérifié dans le navigateur** (données locales supprimées ensuite) : invitation d'un client, liste en attente, e-mail dans Mailpit, activation par le lien, arrivée connecté sur l'accueil client.
- **Défauts trouvés et corrigés** :
  - **Majeur, antérieur à F2.5 (F0.3), révélé par les formulaires de F2.3 à F2.5** : les champs `_csrf_token` écrits à la main (connexion, déconnexion des espaces client et gestion) n'avaient pas `data-controller="csrf-protection"`. Le script de double soumission étant chargé à la demande (`stimulusFetch: 'lazy'`), il manquait sur les pages sans formulaire Symfony. Après un premier envoi double-soumis dans la session (inscription, activation d'invitation, mot de passe oublié), Symfony exige la double soumission : la déconnexion depuis « Mon compte » rechargée renvoyait une 403 « Invalid CSRF token », et la connexion échouait sans message. Reproduit dans le navigateur, puis corrigé (attribut ajouté) ; test `ConnexionTest::testLesJetonsSansEtatChargentLeScriptDeDoubleSoumission`.
  - Mineur : la version texte des e-mails d'invitation et de mot de passe oublié disait « Cliquez sur le bouton ci-dessous » alors qu'elle n'a pas de bouton. Devient « Suivez le lien ci-dessous » ; ligne vide en double retirée de l'e-mail texte d'invitation.
  - Mineur (duplication) : la clé de traduction du rôle était calculée dans le service et dans deux gabarits. Elle est désormais fournie par `Invitation::getCleRole()`, avec un test unitaire.
- **Test manquant ajouté** : échec SMTP côté contrôleur (`GestionInvitationsTest::testUnEnvoiImpossibleGardeLInvitationEtLeSignale` : message à l'administrateur, invitation conservée, renvoi possible).
- **Remarques** (sans correction) : deux activations simultanées du même lien finiraient, pour la seconde, en erreur 500 sur la contrainte unique de l'e-mail (même cas rare que F2.3). La suite de tests dure environ 3 min 20, proche de la limite de 300 s de `composer` : ne jamais lancer deux suites en même temps (même base de test), sinon on obtient de faux échecs et un dépassement de délai. 398 tests, tous verts.

### 2026-12-09 · F2.5 Invitations · Claude

- **Réalisé** :
  - `Invitations` (service) : `inviter()` et `renvoyer()` (même création : refus si l'adresse a déjà un compte, `AdresseDejaInscriteException` ; jeton aléatoire de 64 caractères hexadécimaux, seule l'empreinte en base ; les invitations non utilisées de la même adresse expirent à l'instant, `Invitation::remplacer()` ; enregistrement en transaction, puis e-mail par `Courrier`, hors transaction : un échec SMTP laisse l'invitation, à renvoyer) ; `trouverUtilisable()` (RG-17) ; `accepter()` (compte créé avec le rôle, l'établissement et le mot de passe haché, invitation marquée utilisée, en transaction ; refus si un compte a été créé entre-temps).
  - `InvitationRepository` : `trouverParJeton()`, `trouverNonUtilisees()`, `trouverEnAttente()` (la plus récente de chaque adresse, ni utilisée ni d'une adresse inscrite, valable ou expirée ; établissement joint, sans N+1).
  - Saisie : `Form\Donnees\NouvelleInvitation` (contraintes, établissement obligatoire pour un client) et `InvitationType` (rôles client, chef, administrateur ; établissements actifs, RG-19) ; contrainte `AdresseNonInscrite` (message commun « Un compte existe déjà avec cette adresse e-mail. ») ; `AcceptationInvitationType` (`NouveauMotDePasseType` + consentement de l'inscription).
  - `Gestion\InvitationController` (`GESTION_UTILISATEURS`) : `/gestion/utilisateurs/inviter` (formulaire de la fenêtre « Inviter » de la maquette, invitations en attente avec « Renvoyer ») et `POST /gestion/utilisateurs/invitations/{id}/renvoyer` (jeton CSRF `invitations`). Entrée « Utilisateurs » (groupe « Référentiels ») dans la barre latérale, pour les administrateurs.
  - `InvitationController` : `/invitation/{jeton}` public (`security.yaml`) ; lien invalide ou adresse déjà inscrite → connexion avec un message ; utilisateur connecté → accueil ; `Referrer-Policy: no-referrer` ; connexion par `Security::login()` puis accueil.
  - E-mail `emails/invitation` (HTML et texte) : administrateur, rôle, établissement, lien, date d'expiration. Styles repris de la maquette : `.form-grid`, `.p-head`, `.tbl.dense`, tableau empilé `.stack` sur mobile, `.cell-user`.
  - Tests (393 au total, tous verts) : entité (remplacement, bornes), dépôt (invitations en attente, pas de N+1), service (e-mail, empreinte, 7 jours à la seconde, remplacement, renvoi, adresse inscrite, compte créé avec rôle et établissement, expirée, compte créé entre-temps, échec SMTP), parcours gestion (accès par rôle, barre latérale, listes, client, chef sans établissement, adresse inscrite, neuf saisies invalides, bornes, jeton CSRF, renvoi, renvoi refusé, 404) et activation (page, activation et connexion, connexion ensuite, lien utilisé, expiré, inconnu, tronqué, adresse inscrite entre-temps, saisies invalides sans consommer le lien, jeton CSRF, utilisateur connecté).
  - Vérifié dans le navigateur (données locales supprimées ensuite) : page d'invitation en thème sombre, barre latérale, invitation d'un client, liste en attente, e-mail dans Mailpit, page d'activation sur mobile en thème clair, activation jusqu'à l'accueil client connecté.
- **Revue de F2.4** : voir l'entrée « Revue de F2.4 » plus bas.
- **Décisions prises** (validées par le responsable du projet à l'analyse) : page d'invitation avec la liste des invitations en attente ; renvoi = l'ancienne expire à l'instant (pas de migration) ; consentement puis connexion automatique à l'activation ; établissement facultatif pour un chef ou un administrateur.
- **Points d'attention pour la suite** :
  - **F2.8** : la liste des utilisateurs portera le bouton « Inviter » vers `gestion_invitation` ; l'entrée « Utilisateurs » de la barre latérale (`templates/espaces/gestion.html.twig`) pointera alors vers la liste ;
  - les invitations jamais activées restent dans la liste « en attente » (expirées) tant que personne ne les renvoie : aucune suppression n'est prévue par le document ;
  - les messages flash avec paramètres sont traduits dans le contrôleur, puis repassés dans `|trans` par `base.html.twig` : en dev, le profileur les compte comme traductions manquantes (sans effet à l'écran) ;
  - les dates des e-mails d'invitation forcent `locale: 'fr'` (sans requête, `format_datetime` écrivait « December ») ; ceux de F2.4, envoyés seulement depuis une requête, ne le font pas encore.

### 2026-12-09 · Revue de F2.4 Mot de passe oublié · Claude

- **Conforme** : `composer qualite` passe (354 tests, 1523 assertions) ; les trois critères sont remplis et testés (jeton expiré ou déjà utilisé refusé, jeton stocké haché par `EmpreinteJeton`, e-mail envoyé) ; RG-16 respectée (2 jours à la seconde près, usage unique, un nouveau lien invalide l'ancien) ; même réponse que le compte existe ou non ; pot de miel ; limite de 3 demandes par heure et par adresse ; compte désactivé sans envoi (RG-23) ; connexion automatique et autres sessions déconnectées ; logique dans `ReinitialisationMotDePasse`, contrôleur fin ; jetons CSRF propres aux formulaires ; `Referrer-Policy: no-referrer` sur la page du lien ; expéditeur en variable d'environnement (D-4) ; aucune traduction manquante (`debug:translation`). Couverture des classes de la fonctionnalité : 100 % des lignes, avec des assertions sur les résultats. Rien hors périmètre.
- **Vérifié dans le navigateur** : page de demande (thème sombre), demande pour une adresse inconnue renvoyée vers la connexion, aucun e-mail dans Mailpit pour cette adresse.
- **Défauts trouvés** : aucun qui demande une correction.
- **Remarques** (sans correction) : la limite par adresse permet à un tiers d'empêcher pendant une heure l'envoi d'un lien à une adresse donnée, en faisant trois demandes ; c'est la conséquence de la règle « 3 demandes par heure et par adresse » du document, acceptée. Le message de confirmation est un toast qui disparaît seul (composant de F0.4) : à garder en tête si un utilisateur dit ne pas l'avoir vu.

### 2026-12-09 · F2.4 Mot de passe oublié · Claude

- **Réalisé** :
  - `Courrier::envoyer()` : premier service d'e-mail, réutilisable par F2.5, F2.6 et F4.4 ; envoi synchrone, sujet traduit et préfixé « [2CA] », versions HTML et texte (`templates/emails/<modele>.html.twig` et `.txt.twig`). Expéditeur fixé par `mailer.yaml` (`headers.From`) depuis `MAILER_EXPEDITEUR` (`.env` : `2CA <ne-pas-repondre@2ca-sdis.com>`). Gabarit commun `emails/_base.html.twig` : tableau et styles dans les balises, couleurs du thème clair, sans nouvelle dépendance.
  - `ReinitialisationMotDePasse` : `demander()` (compte actif seulement ; jeton aléatoire de 64 caractères hexadécimaux, seule l'empreinte `EmpreinteJeton` en base, valable 2 jours, remplace le précédent ; e-mail avec lien absolu et date d'expiration ; un échec SMTP est journalisé sans être affiché, pour ne pas révéler le compte) ; `trouverUtilisateur()` (compte actif, jeton valide, RG-16) ; `changerMotDePasse()` (hache, rend le jeton inutilisable, un seul `flush`). `UtilisateurRepository::trouverParJetonReinitialisation()`.
  - `MotDePasseOublieController` : `/mot-de-passe-oublie` (redirection vers la connexion avec le même message dans tous les cas ; limiteur `mot_de_passe_oublie`, fenêtre glissante, 3 par heure et par adresse en minuscules, consommé sur un formulaire valide) ; `/mot-de-passe-oublie/{jeton}` (lien invalide → retour à la demande avec un message ; nouveau mot de passe, connexion par `Security::login()`, accueil). Routes publiques dans `security.yaml`.
  - Formulaires partagés, repris par `InscriptionType` : `NouveauMotDePasseType` (deux saisies, 8 à 4096 caractères) et `PotDeMielType` (`PotDeMielType::estRempli()`). `DelaiAttente::enMinutes()` sert les deux messages de limite. Clés de traduction du mot de passe déplacées de `inscription.*` vers `nouveau_mot_de_passe.*`.
  - Pages au style de la connexion ; champ identifiant caché (`autocomplete="username"`) sur la page du nouveau mot de passe, pour les gestionnaires de mots de passe.
  - `.env.test` : `MAILER_DSN=null://null` (aucun e-mail réellement envoyé en test). `docs/deploiement.md` : `MAILER_EXPEDITEUR` ajouté au `.env.local` du serveur.
  - Tests (354 au total, tous verts) : service (e-mail, sujet, expéditeur, destinataire, date au fuseau de Paris, empreinte en base, expiration à la seconde près, nouveau lien qui invalide l'ancien, adresse inconnue, compte désactivé avant et après l'envoi, usage unique, échec SMTP journalisé) ; parcours (lien depuis la connexion, même message que le compte existe ou non, compte désactivé, saisies invalides et jeton CSRF faux, pot de miel, quatrième demande refusée, limite aussi pour une adresse inconnue, nouveau mot de passe et connexion automatique, connexion avec le nouveau mot de passe, lien déjà utilisé, expiré, inconnu ou tronqué, lien d'un compte désactivé, mots de passe invalides sans consommer le lien, utilisateur connecté, autres sessions déconnectées, lien depuis l'inscription). Contrôle par mutation : sans `consommerJetonReinitialisation()` ou sans le contrôle du compte actif, les tests échouent.
  - Vérifié dans le navigateur : lien de la connexion, demande et message sur la connexion, e-mail dans Mailpit (rendu, lien, « valable jusqu'au 11 décembre à 19 h 05 »), page du nouveau mot de passe sur mobile en thème clair, erreur de mot de passe trop court, changement puis arrivée connecté sur « Mon compte ». Compte et e-mail de test supprimés ensuite.
- **Revue de F2.3** : voir l'entrée « Revue de F2.3 » plus bas.
- **Décisions prises** (validées par le responsable du projet à l'analyse) : expéditeur en variable d'environnement plutôt qu'en paramètre modifiable (option 1) ; limite sur toute adresse avec message d'attente ; pot de miel et compte désactivé sans envoi, même réponse ; jeton laissé dans l'URL comme le prévoit le document, protégé par `Referrer-Policy: no-referrer`.
- **Points d'attention pour la suite** :
  - **Recette et production** : ajouter `MAILER_EXPEDITEUR` au `.env.local` du serveur, avec une adresse autorisée par le compte SMTP ; `DEFAULT_URI` sert aux liens des e-mails envoyés depuis la console ;
  - **F2.5, F2.6, F4.4** : envoyer par `Courrier::envoyer()` avec un gabarit qui étend `emails/_base.html.twig` (blocs `contenu` et `action`) et une version texte ; les tests lisent les e-mails avec `assertEmailCount()` et `getMailerMessage()` ;
  - **F2.5** : reprendre le schéma jeton haché (`EmpreinteJeton`) et `NouveauMotDePasseType` pour le choix du mot de passe de la personne invitée ;
  - l'envoi est synchrone : une demande pour un compte existant répond un peu plus lentement, limite acceptée à l'analyse (pas de worker chez OVH) ;
  - le limiteur `mot_de_passe_oublie` partage le cache `cache.rate_limiter` : `MotDePasseOublieTest` le vide avant chaque test.

### 2026-12-09 · Revue de F2.3 Inscription · Claude

- **Conforme** : `composer qualite` passe (329 tests avant revue) ; les trois critères sont remplis et testés (adresse déjà utilisée, pot de miel, limite) ; RG-14 et RG-22 respectées, notifications `nouvelle_inscription` et `nouvelle_demande` aux administrateurs ; logique dans `Inscripteur` avec une transaction ; établissements actifs seulement (RG-19), identifiant d'un établissement désactivé refusé ; jeton CSRF propre au formulaire ; mot de passe haché ; e-mail stocké en minuscules ; textes dans les traductions. Rien hors périmètre.
- **Vérifié dans le navigateur** (données de test locales, supprimées ensuite) : lien « Demander un accès » de la connexion ; formulaire vide refusé (422) avec les erreurs en français sous chaque champ ; inscription complète jusqu'à « Mon compte » avec la demande en attente ; compte sans rôle ni établissement, `derniereConnexion` renseignée, deux notifications pour l'administrateur avec leurs liens.
- **Test manquant** (mineur) : les valeurs aux bornes acceptées n'étaient pas vérifiées (seules les valeurs refusées l'étaient). **Ajouté** : `InscriptionTest::testLesValeursAuxBornesSontAcceptees` (mot de passe de 8 caractères, prénom et nom de 60 caractères accentués). 330 tests.
- **Remarques** (sans correction) : deux envois simultanés de la même adresse passeraient tous deux le contrôle d'unicité de l'entité, et le second finirait en erreur 500 sur la contrainte unique de la base (cas rare : Turbo désactive le bouton pendant l'envoi). La limite par adresse IP suppose que l'IP du visiteur est bien lue derrière le proxy OVH : à vérifier avec le point ouvert F0.6 (`trusted_proxies`), sinon tous les visiteurs partageraient la même limite.

### 2026-12-09 · F2.3 Inscription · Claude

- **Réalisé** :
  - `InscriptionType` (lié à `Utilisateur`) : prénom, nom, e-mail (contraintes et unicité de l'entité) ; mot de passe deux fois, 8 à 4096 caractères ; établissement parmi les actifs, par ordre alphabétique (`EtablissementRepository::requeteActifs()`, RG-19), non lié au compte ; consentement obligatoire ; pot de miel `siteWeb` (hors écran, `aria-hidden`, `tabindex=-1`). Jeton CSRF de session `inscription`.
  - `Inscripteur::inscrire()` : retire tout rôle et tout établissement (RG-22), hache le mot de passe, crée la `DemandeClient` en attente (RG-14), notifie `nouvelle_inscription` et `nouvelle_demande` (liens `Inscripteur::LIEN_UTILISATEUR` et `LIEN_DEMANDES`), le tout dans une transaction.
  - `InscriptionController` (`/inscription`, public dans `security.yaml`) : utilisateur connecté renvoyé vers l'accueil ; pot de miel rempli → redirection vers la connexion sans rien créer ; limiteur `inscription` (`config/packages/rate_limiter.yaml`, fenêtre glissante, 5 par heure et par IP) consommé seulement sur un formulaire valide, message « Réessayez dans N minutes » ; connexion par `Security::login()` (met à jour `derniereConnexion`) puis « Mon compte » avec un message.
  - Gabarit au style de la connexion ; panneau d'assiettes extrait dans `connexion/_table_dressee.html.twig`, partagé ; lien « Demander un accès » sur la connexion et « Se connecter » sur l'inscription ; lien « Connectez-vous avec cette adresse » sous une adresse déjà inscrite (le message de l'entité reste commun aux autres formulaires).
  - Tests (329 au total, tous verts) : service (compte, rôles, mot de passe haché, demande datée, notifications et liens, transaction annulée si une notification échoue) ; parcours (lien depuis la connexion, établissements actifs triés, cas nominal avec e-mail en majuscules, e-mail déjà utilisé, dix saisies invalides dont établissement désactivé ou inexistant, jeton faux, pot de miel, sixième inscription refusée puis acceptée depuis une autre IP, saisies invalides non comptées, utilisateur connecté).
  - Vérifié dans le navigateur : page d'inscription sur ordinateur (mise en page mesurée) et sur mobile en thème sombre, erreurs affichées en français, inscription complète jusqu'à « Mon compte », notifications de l'administrateur en base. Données de test locales supprimées ensuite.
- **Revue de F2.2** : voir l'entrée « Revue de F2.2 » plus bas.
- **Décisions prises** (validées par le responsable du projet à l'analyse) : texte du consentement provisoire (point ouvert ajouté au §13 pour F6.3) ; liens des notifications vers les pages à venir ; refus silencieux du pot de miel par une redirection vers la connexion ; message de l'adresse déjà inscrite, sans mention du mot de passe oublié.
- **Points d'attention pour la suite** :
  - **F2.4** : ajouter le lien « Mot de passe oublié ? » de la maquette sur la connexion (composant `Champ`, `lienHref`) et, si on le souhaite, sous une adresse déjà inscrite (`.email-connu`) ; reprendre le schéma pot de miel + limiteur de F2.3 ; la route doit être ajoutée en `PUBLIC_ACCESS` ;
  - **F2.6 et F2.8** : les notifications créées pointent vers `/gestion/demandes` et `/gestion/utilisateurs/{id}` ; garder ces URL, ou remplacer les constantes de `Inscripteur` par les routes ;
  - le limiteur garde ses compteurs dans `cache.app` (fichiers) : `InscriptionTest` vide `cache.rate_limiter` avant chaque test ;
  - les formulaires Symfony utilisent par défaut le jeton CSRF sans état `submit` ; un formulaire public testé avec un jeton faux gagne à prendre un `csrf_token_id` propre, comme `InscriptionType`.

### 2026-12-09 · Revue de F2.2 Notifications internes · Claude

- **Conforme** : `composer qualite` passe (315 tests, 1237 assertions) ; les deux critères sont remplis et testés (seulement ses notifications, type désactivé non créé) ; destinataires conformes au §9, comptes inactifs exclus ; `NotificationVoter` conforme au §5 ; jeton CSRF et méthode POST sur chaque action ; redirections limitées aux chemins du site (lien de la notification et page d'origine, hôte comparé) ; aucune requête N+1 (liste et cloche en requêtes simples, « tout marquer comme lu » en un `UPDATE`) ; textes dans les traductions ; aucun test de rôle hors `is_granted()`. Rien hors périmètre.
- **Vérifié dans le navigateur** (compte administrateur de test local, supprimé ensuite) : cloche de la gestion avec pastille et libellé « Notifications, 2 non lues », menu des dernières (thème sombre) ; ouverture d'une notification qui mène à son lien et la marque comme lue ; liste sur mobile en thème clair ; « Tout marquer comme lu ».
- **Défauts trouvés** : aucun qui demande une correction.
- **Remarques** (sans correction) : dans `UtilisateurRepository::trouverDestinatairesNotification()`, le `_` des valeurs cherchées par `LIKE` (`"ROLE_ADMIN"`, `"commande_validee"`) est un joker d'un caractère ; sans effet aujourd'hui (aucune valeur voisine possible, les rôles et types sont des constantes), à échapper si un jour des valeurs libres y passent. La page `/notifications` compte les non lues deux fois (page et cloche) : une requête `COUNT` de plus, négligeable.

### 2026-12-09 · F2.2 Notifications internes · Claude

- **Réalisé** :
  - Service `Notificateur::notifier(type, paramètres, lien)` : une notification par destinataire du type (§9 : administrateurs pour les inscriptions et les demandes, chefs et administrateurs pour les commandes ; `TypeNotification::rolesDestinataires()`), compte actif, type activé dans ses préférences. Destinataires trouvés en une requête (`UtilisateurRepository::trouverDestinatairesNotification()`, `LIKE` sur les listes JSON des rôles et des préférences). Message traduit à la création (`notification.message.<type>`, textes du §9), tronqué à 255 caractères. Les notifications sont persistées sans `flush` : l'appelant les enregistre avec l'action, dans sa transaction.
  - `NotificationVoter` (`NOTIFICATION_GERER`, §5) : seul le destinataire actif.
  - `NotificationController` : `GET /notifications` (les siennes, des plus récentes aux plus anciennes, 20 par page, page hors limites ramenée à la plus proche) ; `POST /notifications/{id}/ouvrir` (marque comme lue, mène au lien) ; `POST /notifications/tout-lu` (une requête `UPDATE`) ; `POST /notifications/{id}/supprimer`. Jeton CSRF `notifications` obligatoire (403 sinon) ; après une action, retour à la page d'origine si elle est sur le site.
  - `CheminInterne::estSur()` : une redirection (lien d'une notification, page d'origine) ne mène jamais hors du site (`//…`, `/\…`, adresses absolues refusés) ; `Notification::getLienInterne()`.
  - Composant `Cloche` dans les en-têtes client et gestion : pastille et libellé accessible avec le nombre de non lues, menu des 5 dernières, « Tout marquer comme lu », « Voir toutes les notifications ». Gabarit partagé `notification/_notification.html.twig` (icône par type, « Non lue » pour les lecteurs d'écran). Styles de la maquette dans `assets/styles/composants/notifications.css`.
  - Le contrôleur Stimulus `menu` garde un menu large dans l'écran (le menu des notifications débordait à gauche sur mobile).
  - Fabrique : `NotificationFactory::lue()`.
  - Tests (315 au total, tous verts) : destinataires selon le type, le rôle (administrateur enregistré avec ou sans `ROLE_CHEF`), le compte inactif et les préférences ; aucun destinataire ; rien en base avant le `flush` de l'appelant ; message de chaque type ; troncature ; Voter pour les 12 profils ; chemins sûrs et dangereux ; parcours de la cloche (compte, cinq dernières, seulement les siennes, sans notification), de la liste (ordre, mise en page selon le rôle, pagination et bornes), de l'ouverture (lien, sans lien, lien externe), de la notification d'un autre (403, inchangée), inexistante (404), jeton faux (403) et méthode GET (405) sur chaque action, tout marquer comme lu (seulement les siennes, retour, page d'origine externe), suppression, anonyme. Contrôle par mutation : neutraliser le filtre des préférences ou le contrôle du destinataire dans le Voter fait échouer les tests.
  - Vérifié dans le navigateur : cloche et menu de la gestion (thème sombre), liste sur ordinateur et sur mobile en thème clair, ouverture qui marque comme lue, cloche de l'espace client sur mobile, « Tout marquer comme lu » et son message. Le compte de test local a été supprimé ensuite.
- **Revue de F2.1** : voir l'entrée « Revue de F2.1 » plus bas.
- **Décisions prises** (validées par le responsable du projet à l'analyse) : cloche montrée à tous les utilisateurs, même sans type qui les concerne aujourd'hui ; mise en page de `/notifications` selon l'accès à la gestion ; aucune purge des notifications en F2.2 (question reportée au §13 pour F6.2) ; date et heure courtes ; `NotificationVoter` ajouté au §5.
- **Points d'attention pour la suite** :
  - **F2.3, F4.4, F4.6** : appeler `Notificateur::notifier()` dans la transaction de l'action, puis `flush` ; les paramètres attendus sont ceux des messages `notification.message.*` (`%utilisateur%`, `%etablissement%`, `%date%`, `%periode%`) ; le lien est un chemin interne (`/gestion/...`), sinon l'ouverture mène à la liste ;
  - tant que rien n'utilise `Notificateur`, Symfony le retire du conteneur : `NotificateurTest` le construit lui-même ; dès F2.3, il pourra le lire dans le conteneur ;
  - les comptes désactivés ne reçoivent rien ; un administrateur qui n'a que `ROLE_ADMIN` en base reçoit les types destinés aux chefs ;
  - en saisissant des données de test par la ligne de commande MySQL, passer `--default-character-set=utf8mb4`, sinon les accents sont abîmés.

### 2026-12-09 · Revue de F2.1 Voters et contrôle d'accès · Claude

- **Conforme** : `composer qualite` passe (267 tests avant revue) ; les trois critères sont remplis et testés ; les trois Voters respectent §5, RG-3, RG-9, RG-10 et les décisions de l'analyse ; `isEqualTo()` compare bien l'utilisateur de la session (empreinte CRC32C du mot de passe) à celui relu en base ; le `UserChecker` ne révèle pas l'existence d'un compte ; aucun test de rôle dans les contrôleurs ni les gabarits ; « Mon compte » vérifié dans le navigateur (utilisateur sans rattachement, redirection depuis l'accueil). Rien hors périmètre.
- **Défaut trouvé** (mineur) : un compte rattaché à un établissement actif mais sans rôle client (cas possible quand un administrateur retirera le rôle en F2.8) voyait sa carte d'établissement et, juste en dessous, « Vous n'êtes rattaché à aucun établissement ». **Corrigé** : message propre à ce cas (`compte.acces.sans_role_client`).
- **Test ajouté** (268 au total) : `ControleAccesTest::testUnCompteRattacheSansRoleClientNEstPasDitSansEtablissement`, qui échoue sans la correction.
- **Remarque** (sans correction) : le lien « Accueil » reste affiché dans la navigation d'un utilisateur pas encore client ; il le renvoie sur « Mon compte » avec un message. À revoir avec l'accueil client (F4.1) si besoin.

### 2026-12-09 · F2.1 Voters et contrôle d'accès · Claude

- **Réalisé** :
  - `GestionVoter` (`GESTION_ACCES` : chef ou administrateur ; `GESTION_CATALOGUE`, `GESTION_UTILISATEURS`, `GESTION_PARAMETRES` : administrateur). Les rôles passent par le gestionnaire de décisions (hiérarchie) ; un compte désactivé n'a aucun droit.
  - `RepasVoter` : `REPAS_CONSULTER` (sans sujet : client validé = actif, rôle client, établissement actif) et `REPAS_RESERVER` (RG-3 : en plus, repas publié, date limite non atteinte à la seconde près, proposé à l'établissement du client).
  - `CommandeVoter` (RG-9, RG-10) : `COMMANDE_VOIR` (propriétaire, chef, administrateur) ; `COMMANDE_MODIFIER` (propriétaire, non annulée, avant la date limite, `REPAS_RESERVER`) ; `COMMANDE_VALIDER` (idem, brouillon ; la composition RG-7/RG-8 reste au workflow, qui l'explique) ; `COMMANDE_ANNULER` (propriétaire, non annulée, avant la date limite, même repas dépublié ou établissement changé).
  - `VerificateurUtilisateur` (`UserChecker`, RG-23) : contrôle **après** le mot de passe, pour ne pas révéler l'existence d'un compte ; message « Ce compte est désactivé. Contactez votre administrateur. » (`translations/security.fr.yaml`).
  - `Utilisateur::isEqualTo()` : mêmes contrôles que Symfony (identifiant, mot de passe via son empreinte CRC32C, rôles) plus `actif` : un compte désactivé pendant sa session est déconnecté à sa requête suivante.
  - `DerniereConnexionSubscriber` : `derniereConnexion` mise à jour à chaque connexion réussie (horloge).
  - `GestionnaireAccesRefuse` (`access_denied_handler`) : un refus de `REPAS_CONSULTER` envoie sur « Mon compte » avec un message ; tout autre refus reste un 403.
  - « Mon compte » minimal (`/mon-compte`, `CompteController`, maquette `#client-compte`) : identité, établissement, état de la dernière demande (en attente, refusée avec motif), établissement désactivé, aucun rattachement. `DemandeClientRepository::trouverDerniere()`, `DemandeClient::isRefusee()`. Entrée « Mon compte » dans la navigation et le menu du compte.
  - Accueil client protégé par `#[IsGranted(REPAS_CONSULTER)]`, accueil gestion par `#[IsGranted(GESTION_ACCES)]` (la règle `^/gestion` → `ROLE_CHEF` reste dans `access_control`) ; le gabarit client teste `GESTION_ACCES`.
  - Tests (267 au total, tous verts) : matrice de chaque attribut des trois Voters pour 12 profils (anonyme, utilisateur, client, sans établissement, établissement désactivé, compte désactivé, chef et administrateur avec ou sans établissement) ; cas limites (non publié, date limite à la seconde, autre établissement, commande d'un autre, validée, annulée, repas dépublié, client qui a changé d'établissement) ; parcours fonctionnels (redirection et message, demande en attente ou refusée, établissement désactivé, 403 de la gestion, compte désactivé à la connexion et en session, mauvais mot de passe sur compte désactivé, changement de prénom sans déconnexion, changement de rôles, dernière connexion). Contrôle par mutation : neutraliser l'établissement actif, la date limite de `CommandeVoter`, `actif` dans `isEqualTo()` ou le `UserChecker` fait échouer au moins un test.
  - Vérifié dans le navigateur : redirection et toast, « Mon compte » d'un utilisateur en attente (ordinateur clair et sombre, mobile) et d'un client, message du compte désactivé, 403 de la gestion pour un client. Les comptes de test locaux ont été supprimés ensuite.
- **Revue de F1.5** : voir l'entrée « Revue de F1.5 » plus bas.
- **Décisions prises** (validées par le responsable du projet à l'analyse) : « Mon compte » minimal dès F2.1 ; `REPAS_CONSULTER` ajouté à `RepasVoter` (§5 mis à jour) ; chefs et administrateurs sans établissement envoyés sur « Mon compte » depuis l'espace client, mais gardent la gestion ; déconnexion d'un compte désactivé en cours de session ; établissement désactivé = pas d'accès aux menus ; règles de `CommandeVoter` ci-dessus ; message de compte désactivé après le mot de passe.
- **Points d'attention pour la suite** :
  - **F2.6** : un changement de rôles ferme la session (comportement de Symfony, testé) ; le critère « accède aux menus à sa prochaine requête » demande une décision (noté dans F2.6) ;
  - toute nouvelle page de l'espace client doit porter `#[IsGranted(RepasVoter::CONSULTER)]` (ou un attribut plus fort) ; toute page de gestion, `GestionVoter::ACCES` ou l'attribut de sa rubrique ; les pages ouvertes à tout utilisateur connecté (« Mon compte », notifications) n'en portent pas ;
  - la reprise d'une commande annulée (F4.3) se contrôle par `REPAS_RESERVER`, pas par `COMMANDE_MODIFIER` ;
  - en environnement de test, une page 403 est la page de débogage de Symfony : vérifier le code, pas le titre.

### 2026-12-09 · F1.6 Import des données déplacée en F6.4 · Claude

- **Décision du responsable du projet** : l'import est développé à la fin, sur le schéma définitif, plutôt que maintenant (aucune fonctionnalité n'en dépend avant la bascule, et le modèle évoluera encore). F1.6 devient F6.4 ; « Recette complète et bascule » devient F6.5. Les références à F1.6 dans les entrées plus anciennes de ce journal désignent désormais F6.4.
- **Réalisé** : première analyse de l'import (ancien schéma lu dans les migrations du dépôt `2ca`), consignée dans F6.4 ; ses huit propositions sont au §13. Correction de la correspondance : la table de liaison s'appelle `order_dish`, pas `orders_dish`.
- **Copie de la base de production** : déposée par le responsable du projet dans `dump/`, à la racine du projet, et exclue de git (`.gitignore`). Ne jamais la committer.
- **Points d'attention pour la suite** : la copie peut servir avant F6.4 pour repérer, par de simples requêtes, des anomalies utiles à F2.6 (demandes périmées), F3.4 (plats en double) et F5.1 (volumes).

### 2026-12-09 · Revue de F1.5 Utilisateur complet, demandes, invitations, notifications, paramètres · Claude

- **Conforme** : `composer qualite` passe (234 tests avant revue) ; `doctrine:schema:validate` OK ; les deux critères sont remplis (migration, ligne de `Parametre` créée par migration et testée) ; §6 respecté pour les cinq entités et les trois enums ; RG-14, RG-15, RG-16, RG-17, RG-22 testées, aux bornes pour les expirations ; seules les empreintes des jetons sont en base ; cascades à la suppression d'un utilisateur testées ; la page de connexion répond toujours (aucun écran dans F1.5) ; rien hors périmètre.
- **Défaut trouvé** (mineur) : l'e-mail de `Utilisateur` n'avait pas de contrainte de longueur (celui de l'invitation l'a) : une adresse de plus de 180 caractères passait la validation et échouait en base (erreur 500 à l'inscription ou dans « Mon compte »). **Corrigé** : `Assert\Length(max: 180)`.
- **Test ajouté** (235 au total) : contraintes de `Utilisateur` (e-mail à 180 et 181 caractères, e-mail invalide, prénom et nom vides ou de 61 caractères). Il échoue sans la correction.
- **Point d'attention** (sans correction) : `Utilisateur::horodaterCreation()` (`PrePersist`) écrase toujours `dateCreation` par l'heure courante ; si l'import (F1.6) doit reprendre une date de l'ancienne base, il faudra le prévoir.

### 2026-12-09 · F1.5 Utilisateur complet, demandes, invitations, notifications, paramètres · Claude

- **Réalisé** :
  - `Utilisateur` complété (§6) : `actif`, `regime`, allergènes à signaler (table `utilisateur_allergene`), types de notification reçus (tous par défaut, liste JSON comme les labels des plats), `dateCreation` (horloge, à l'enregistrement), `derniereConnexion`, jeton de réinitialisation. Seule l'empreinte du jeton est enregistrée (`EmpreinteJeton`, SHA-256, colonne unique) ; `definirJetonReinitialisation()`, `isJetonReinitialisationValide()` (comparaison `hash_equals`, valable 2 jours, RG-16), `consommerJetonReinitialisation()` (une seule fois) ; `ajouterRole()`.
  - La session ne garde de l'utilisateur que l'identifiant, l'e-mail, les rôles, `actif` et l'empreinte CRC32C du mot de passe : les relations (établissement, allergènes) n'y vont plus. Un test fonctionnel vérifie qu'un client rattaché à un établissement reste connecté d'une requête à l'autre.
  - Enums `Regime`, `StatutDemande`, `TypeNotification`, traduisibles.
  - `DemandeClient` : naît en attente ; `accepter()` donne le rôle client et l'établissement (RG-15) ; `refuser()` avec motif facultatif ; une demande traitée ne peut plus l'être ; `DemandeClientRepository::trouverEnAttente()` (RG-14).
  - `Invitation` : e-mail normalisé, rôle client, chef ou administrateur (`Assert\Choice`), établissement obligatoire pour un client (`Callback`), empreinte du jeton (unique), expiration à 7 jours, `isUtilisable()`, `marquerUtilisee()` une seule fois (RG-17), `correspondAuJeton()`.
  - `Notification` : destinataire, type, message (255), lien, date, `marquerLue()` ; index (destinataire, lue) pour la cloche.
  - `Parametre` et `ParametreRepository::obtenir()` ; durées positives ou nulles.
  - Suppression d'un utilisateur : ses demandes, notifications et allergènes à signaler sont supprimés ; `traiteePar` et `creePar` sont remis à vide.
  - Migration `Version20261209121306` : les comptes existants reçoivent actif, aucun régime, tous les types de notification et la date de la migration comme date de création ; la ligne de `parametre` est insérée (0, 0). Vérifiée sur la base de développement (un compte existant) et sur base vide (montée, descente, remontée, `doctrine:schema:validate`).
  - Fabriques `DemandeClientFactory`, `InvitationFactory`, `NotificationFactory` ; `UtilisateurFactory::chef()`, `admin()`, `inactif()`.
  - Tests (234 au total, tous verts) : valeurs par défaut ; préférences ; RG-15 ; refus ; double traitement refusé (quatre combinaisons) ; RG-14 (recherche de la demande en attente) ; RG-16 et RG-17 aux bornes (une seconde avant, à la seconde), usage unique, jeton remplacé ; seule l'empreinte est en base ; unicité des jetons ; validations aux bornes ; ligne de paramètres créée par la migration ; cascades ; libellés des enums ; contenu de la session. Les tests de bornes échouent si l'expiration est comparée avec `<=`. Couverture de 100 % des nouvelles classes (hors `Parametre::getId()`, couvert depuis).
- **Revue de F1.4** : voir l'entrée suivante.
- **Décisions prises** (validées par le responsable du projet à l'analyse) :
  - `derniereConnexion` est mise à jour en F2.1 (ajouté à ses critères) ; F1.5 ne crée que le champ ;
  - `Invitation.creePar` facultatif, vidé à la suppression de l'administrateur (§6 mis à jour) ;
  - RG-14 contrôlée par l'application (MySQL n'a pas d'index unique partiel) : F2.3 et F2.7 doivent appeler `trouverEnAttente()` avant de créer une demande ;
  - les méthodes métier (accepter, refuser, utiliser une invitation, poser et consommer un jeton) sont dans les entités ; services, e-mails et notifications restent pour F2.x.
- **Points d'attention pour la suite** :
  - générer les jetons avec `bin2hex(random_bytes(32))` et ne jamais les enregistrer ni les journaliser en clair ; les retrouver par `EmpreinteJeton::calculer()` ;
  - F2.5 « renvoyer une invitation invalide l'ancienne » : aucune méthode n'existe encore pour cela (par exemple la marquer utilisée ou la supprimer) ;
  - F2.7 « supprimer le compte et ses commandes » : la clé étrangère `commande.utilisateur_id` refuse la suppression d'un utilisateur qui a des commandes ; le service doit supprimer les commandes d'abord ;
  - `Parametre` est lu par `ParametreRepository::obtenir()`, qui lève une exception si la migration n'a pas été jouée.

### 2026-12-09 · Revue de F1.4 Commandes : entité et cycle de vie · Claude

- **Conforme** : CI verte sur `71c17b6` (confirmé par le responsable du projet) ; `composer qualite` passe (193 tests) ; les deux critères sont remplis ; RG-5, RG-6, RG-7, RG-8, RG-9 testées aux bornes ; les gardes sont réellement vérifiées (tests en échec quand on les retire) ; migration réversible et vérifiée sur base vide ; rien hors périmètre (pas d'écran, pas de Voter). Revue faite dans la même session que le développement : à relire aussi par le développeur suivant.
- **Défauts trouvés** : aucun.
- **Points d'attention** (sans correction) :
  - `CommandeFactory` crée par défaut un client et un repas d'établissements différents : sans conséquence pour F1.4, mais les tests de réservation (RG-3, F4.3) devront passer un client et un repas du même établissement ;
  - seul `choisirPlat()` refuse une commande annulée ; `retirerPlat()` et `setRemarque()` s'en remettent au workflow (`modifier` est impossible depuis l'état annulé). Les services de F4.3 et F4.6 doivent donc toujours appliquer `modifier` avant de toucher une commande.

### 2026-12-09 · F1.4 Commandes : entité et cycle de vie · Claude

- **Réalisé** :
  - Dépendance `symfony/workflow` (7.4). Le poste Windows n'a pas Composer : son `vendor/` (pour l'éditeur seulement) n'a pas le nouveau paquet.
  - Enum `StatutCommande` (`brouillon`, `validee`, `annulee`), traduisible (`statut_commande.*`).
  - Entité `Commande` (§6) : naît en brouillon avec l'établissement de l'utilisateur (RG-6 ; refusée si l'utilisateur n'en a pas) ; `choisirPlat()` refuse un plat d'un autre repas (D-2), un choix sur une commande annulée et le dépassement de la limite de la catégorie (RG-7, `LimiteCategorieAtteinteException`) ; `retirerPlat()`, `compterPlatsDeCategorie()` ; remarque de 140 caractères au plus (vide = nulle) ; dates de création et de modification par l'horloge ; contrainte unique (utilisateur, repas) en base (RG-5).
  - Workflow `commande` (`config/packages/workflow.yaml`, `state_machine`, état stocké dans l'enum) : `valider`, `modifier` (brouillon → brouillon, validée → validée : dit si la commande est encore modifiable), `annuler` (depuis brouillon ou validée), `reprendre`.
  - `WorkflowCommandeSubscriber` : garde RG-9 sur toutes les transitions (`Repas::isDateLimiteAtteinte()`, figée dès la seconde même), garde de composition sur `valider`, messages traduits (`commande.garde.*`, `commande.composition.*`) et codes de blocage ; chaque transition date la commande ; `reprendre` vide les plats et efface les dates de validation et d'annulation.
  - Service `VerificateurComposition` (RG-7, RG-8 et commande vide), réutilisable par le panier (F4.4).
  - `Utilisateur.etablissement` (facultatif), avancé de F1.5.
  - Migration `Version20261209103356` (tables `commande`, `commande_plat_repas`, colonne `utilisateur.etablissement_id`), vérifiée sur base vide (montée, descente, remontée, `doctrine:schema:validate`).
  - Fabriques : `CommandeFactory` (`avecPlats()`, `validee()`, `annulee()`, sans passer par les gardes) ; `UtilisateurFactory::client(?établissement)`.
  - Tests (193 au total, tous verts) : chaque transition depuis chaque état ; transitions hors du cycle refusées ; RG-9 une seconde avant, à la seconde et après la limite, pour chaque transition ; RG-8 (commande vide, une ou plusieurs catégories manquantes, catégorie inactive ou absente du repas ignorée) ; RG-7 (limite atteinte, illimité, limite abaissée après coup, singulier et pluriel) ; RG-6 ; RG-5 en base ; reprise ; dates ; cascade quand un plat est retiré d'un repas ; suppression d'un repas commandé refusée ; remarque à 140 et 141 caractères. Sans la garde RG-9, 12 tests du workflow échouent ; sans la garde de composition, 3. Couverture de 100 % sur `Commande`, `VerificateurComposition`, `StatutCommande` ; le reste de `WorkflowCommandeSubscriber` est `getSubscribedEvents()`, appelé à la compilation du conteneur.
- **Revue de F1.3** : voir l'entrée suivante.
- **Décisions prises** (validées par le responsable du projet à l'analyse) :
  - `Utilisateur.etablissement` avancé de F1.5 : la commande le copie à sa création (RG-6) ;
  - une commande sans aucun plat ne peut pas être validée (précisé au §8) ;
  - la reprise efface les dates de validation et d'annulation (précisé au §8) ; la remarque est conservée.
- **Interprétation à confirmer** : les catégories obligatoires de RG-8 sont celles, actives (RG-19), des plats proposés dans le repas. Une catégorie obligatoire sans plat dans ce repas n'empêche pas de valider (précisé au §8).
- **Points d'attention pour la suite** :
  - le statut ne change que par le workflow (`WorkflowInterface $commandeStateMachine`) ; `setStatut()` et `enregistrer*()` sont `@internal` ;
  - avant de changer les plats ou la remarque d'une commande, appliquer la transition `modifier` (elle vérifie RG-9 et date la modification) ; ajouter ou retirer seulement des plats ne déclenche pas `PreUpdate` ;
  - la garde RG-3 (repas réservable : publié, bon établissement, client actif) et RG-10 (propriétaire) relèvent des Voters (F2.1, F4.3), pas du workflow ;
  - un repas qui a des commandes ne peut pas être supprimé (clé étrangère) : F3.7 décide de leur sort (RG-13). Retirer un plat proposé le retire des commandes (cascade) : F3.7 doit d'abord vérifier RG-13 ;
  - les listes de commandes (F4.5, F5.1) doivent joindre repas, période, plats choisis et plats dans la requête (N+1).

### 2026-12-09 · Revue de F1.3 Repas et plats proposés : entités · Claude

- **Conforme** : CI verte sur `0910849` ; `composer qualite` passe ; `doctrine:schema:validate` OK ; les deux critères sont remplis (RG-1 sur 12 cas dont les changements d'heure, RG-21 garantie par l'entité et la validation) ; RG-2 testée ; couverture de 100 % sur `Repas`, `PlatRepas`, `CalculateurDateLimite` et `Kernel`, avec de vraies assertions ; rien hors périmètre (pas d'écran, donc pas de vérification dans le navigateur). L'absence de `PlatRepasFactory` (écart signalé) est justifiée.
- **Défaut trouvé** (mineur) : `Repas::setDateLimite()` gardait le fuseau de la date reçue. La colonne `DATETIME` ne stocke pas le fuseau : une date limite fournie en UTC (par exemple 10 h UTC en juillet) était enregistrée à 10 h et relue à 10 h, heure de Paris, soit deux heures trop tôt. **Corrigé** : la date limite est ramenée à l'heure de Paris dans le setter.
- **Tests ajoutés** (138 au total) : date limite ramenée à l'heure de Paris (unitaire) ; date limite d'été fournie en UTC relue à la bonne heure après passage en base ; suppression d'un repas qui supprime ses plats proposés et ses liaisons aux établissements sans toucher au plat ni à l'établissement (cascade annoncée mais non testée). Les deux premiers échouent sans la correction.
- **Points d'attention** (sans correction) :
  - la suppression d'un établissement supprime ses liaisons `repas_etablissement` (`ON DELETE CASCADE`) : un repas pourrait se retrouver sans établissement. F3.1 doit désactiver un établissement plutôt que le supprimer, ou interdire la suppression s'il a des repas ;
  - `Repas::setPeriode()` n'accepte pas `null`, comme `Plat::setCategorie()` (voir la revue de F1.2) : à vérifier par un test fonctionnel dans F3.5.

### 2026-12-09 · F1.3 Repas et plats proposés : entités · Claude

- **Réalisé** :
  - Service `CalculateurDateLimite::calculer(date, période)` (RG-1) : date du repas à l'heure de début de la période (heure et minutes seulement), moins le délai en heures d'horloge, résultat à l'heure de Paris. Le recul est fait en UTC (sans changement d'heure) puis relu à Paris, pour ne pas dépendre du comportement de `modify()` selon les versions de PHP.
  - `Kernel` impose le fuseau `Europe/Paris` au démarrage (`Kernel::FUSEAU`), quel que soit le réglage du serveur.
  - Entité `Repas` : date (jour seul), période, établissements (au moins un, table `repas_etablissement`), date limite, `publie` faux à la création (RG-2), plats proposés triés par position, `dateCreation` et `dateModification` remplies à l'enregistrement par l'horloge de Symfony (`symfony/clock`, ajoutée en dépendance explicite). Méthodes : `proposerPlat()` (après les plats de la même catégorie ; deux fois le même plat refusé), `retirerPlatPropose()`, `designerPlatDuJour()`, `getPlatDuJour()`.
  - Entité `PlatRepas` : repas, plat, position, plat du jour, suggestion du chef ; unicité (repas, plat) en base ; supprimée avec son repas ou quand elle est retirée.
  - RG-21 : seul `Repas::designerPlatDuJour()` coche la case (en décochant l'ancien) ; `PlatRepas::marquerPlatDuJour()` est marqué `@internal` ; une contrainte `Callback` sur `Repas` refuse deux plats du jour.
  - Migration `Version20261209100713` (tables `repas`, `repas_etablissement`, `plat_repas`), vérifiée sur base vide (montée, descente, remontée, `doctrine:schema:validate`).
  - Fabrique `RepasFactory` (`publie()`, `pour(établissements…)`, `avecPlats(plats…)` dont le premier devient plat du jour ; date limite calculée automatiquement).
  - Tests (135 au total, tous verts) : RG-1 sur 12 cas (délais de 0 à 48 h, changements de mois, d'année, année bissextile, passage à l'heure d'été et d'hiver, été), fuseau du serveur différent, heure relue au 1er janvier 1970, période sans heure ; RG-21 (désignation, remplacement, retrait, plat d'un autre repas refusé, validation de deux plats du jour) ; RG-2 ; positions des plats proposés ; doublons refusés en mémoire et en base ; relecture complète d'un repas ; horodatage avec une horloge figée ; fuseau imposé par le `Kernel`. Couverture de 100 % des nouvelles classes. Les tests de RG-1 échouent bien (4 cas de changement d'heure) si le délai est compté en durée écoulée.
- **Revue de F1.2** : voir l'entrée suivante.
- **Décisions prises** (validées par le responsable du projet à l'analyse) :
  - RG-1 en heures d'horloge (précisé au §7) ;
  - RG-21 : la case `platDuJour` du §6 est conservée, garantie par l'entité et la validation, pas par la base ;
  - le contrôle « un repas par date, période et établissement » est reporté à F3.5, qui le liste dans ses règles.
- **Écart à l'analyse** : pas de `PlatRepasFactory`. Un plat proposé ne se crée que par `Repas::proposerPlat()` : la fabrique `RepasFactory::avecPlats()` suffit et évite de contourner cette règle.
- **Points d'attention pour la suite** :
  - les services de F3.5 et F3.7 doivent appeler `CalculateurDateLimite` à la création et quand la date ou la période changent (l'entité ne recalcule rien d'elle-même) ;
  - une heure limite qui tomberait dans le trou du passage à l'heure d'été (entre 2 h et 3 h) est repoussée d'une heure par PHP : sans conséquence avec des repas à midi et le soir ;
  - `dateModification` n'est mise à jour que si une colonne du repas change : retirer ou ajouter seulement des plats ne la modifie pas ;
  - dans les tests, figer l'heure avec `ClockSensitiveTrait::mockTime()` ;
  - la liste des repas (F3.8, F4.2) doit joindre période, établissements et plats proposés dans la requête (N+1).

### 2026-12-09 · Revue de F1.2 Allergènes et plats : entités · Claude

- **Conforme** : CI verte sur `3252293` ; `composer qualite` passe (99 tests) ; les deux critères sont remplis ; couverture de 100 % sur `Plat` et `LabelPlat` (seul `Allergene::getId()` était non couvert, couvert depuis) ; migration réversible et vérifiée sur base vide ; rien hors périmètre (pas d'écran, pas de requête de liste). Revue faite dans la même session que le développement : à relire aussi par le développeur suivant.
- **Défauts trouvés** : aucun.
- **Points d'attention** (sans correction) :
  - `Plat::setCategorie()` et `Periode::setHeureDebut()` n'acceptent pas `null` : un formulaire soumis avec ce champ vide doit afficher une erreur de champ et non lever une exception. À vérifier par un test fonctionnel dans F3.2 et F3.4 (sinon rendre le paramètre nullable, la contrainte `NotNull` restant le garde-fou) ;
  - les données de démonstration des fabriques (`AllergeneFactory::defaults()`) créent un allergène fictif si on appelle `createOne()` : ne s'en servir que pour retrouver les allergènes existants (`find`, `parCodes`).

### 2026-12-09 · F1.2 Allergènes et plats : entités · Claude

- **Réalisé** :
  - Entité `Allergene` (`code` unique, `libelle`), en lecture seule pour Doctrine, sans création dans l'application. La migration `Version20261209094719` insère les 14 allergènes dans l'ordre réglementaire, avec les codes et libellés de la maquette ; la liste est recopiée dans la migration, sans dépendance au code de l'application.
  - Enum `LabelPlat` (`vegetarien`, `bio`, `local`, `maison`, `peche_durable`), traduisible (`TranslatableInterface`, clés `label_plat.*` déjà présentes depuis F0.4).
  - Entité `Plat` (§6) : libellé (débarrassé des espaces), catégorie obligatoire, description (vide = nulle), allergènes (table `plat_allergene`, sans doublon), labels (liste JSON sans doublon, `hasLabel()`), valeurs nutritionnelles facultatives et positives (kcal et grammes entiers ; sel en `decimal(4,2)`, chaîne en PHP, de 0 à 99,99), photo, actif, et illustration : `forme` et `couleurs` facultatives, avec `getFormeIllustration()` et `getCouleursIllustration()` qui retombent sur une assiette neutre commune.
  - Repositories vides `AllergeneRepository`, `PlatRepository`.
  - Fabriques `AllergeneFactory` (retrouve les allergènes existants : `parCodes('gluten', 'lait')`) et `PlatFactory` (`avecAllergenes()`, `avecLabels()`, `inactif()`).
  - Tests (99 au total, tous verts) : les 14 allergènes présents, dans l'ordre, avec leurs libellés ; un plat enregistré et relu avec plusieurs allergènes, plusieurs labels, nutrition et illustration ; plat minimal relu ; allergènes partagés entre plats ; catégorie exigée en base ; chaque contrainte de validation aux bornes ; dédoublonnage ; illustration par défaut, dessinée sans erreur par `GenerateurAssiette` ; libellé traduit de chaque label. Couverture de 100 % sur `Plat` et `LabelPlat`.
  - Migration vérifiée sur une base vide (montée, descente, remontée, `doctrine:schema:validate`, 14 lignes).
- **Revue de F1.1** : voir l'entrée suivante.
- **Décisions prises** (validées par le responsable du projet à l'analyse) :
  - **illustration** : `forme` et `couleurs` facultatives sur `Plat` ; à défaut, une assiette neutre commune (`FormeAssiette::LegumeMix`, `#C9B79C`, `#E8DCC8`, `#7C9A4E`). Pas de défaut par catégorie (possible plus tard sans toucher aux données). Point retiré du §13, colonnes ajoutées au §6 ;
  - pas d'unicité du libellé d'un plat : l'import (F1.6) dédoublonne lui-même ;
  - kcal, protéines, glucides et lipides en entiers, sel en décimal à deux chiffres, comme dans la maquette.
- **Points d'attention pour la suite** :
  - pour afficher un plat : `<twig:Assiette :forme="plat.formeIllustration" :couleurs="plat.couleursIllustration" :libelle="plat.libelle" />` ;
  - `Plat::getSel()` renvoie une chaîne (`'0.70'`) : la formater à l'affichage (`format_number`) ;
  - les allergènes d'un plat sont chargés à la demande : une liste de plats (F3.4, F4.2) doit les joindre dans le repository (`addSelect`) pour éviter le N+1 ;
  - la comparaison avec les allergènes du profil (RG-20) viendra avec `Utilisateur.allergenesASignaler` (F1.5).

### 2026-12-09 · Revue de F1.1 Établissements, périodes et catégories : entités · Claude

- **Conforme** : CI verte sur `cb41acf` ; `composer qualite` passe (81 tests) ; couverture de 100 % des lignes et méthodes des trois entités et des trois repositories, chaque ligne étant vérifiée par une assertion (valeurs, bornes, messages) ; les deux critères sont remplis ; rien hors périmètre (pas de relation vers `Utilisateur`, pas d'écran). Revue faite dans la même session que le développement : à relire aussi par le développeur suivant.
- **Défauts trouvés** : aucun.
- **Points d'attention** (sans correction) :
  - `Periode::getHeureDebut()` relu depuis la base porte la date du 1er janvier 1970 (colonne `TIME`) : `CalculateurDateLimite` (F1.3, RG-1) ne doit en prendre que l'heure et les minutes, appliquées à la date du repas en Europe/Paris ;
  - `CategoriePlatFactory` tire une position au hasard : un test qui dépend de l'ordre des catégories (RG-19) doit fixer les positions explicitement.

### 2026-12-09 · F1.1 Établissements, périodes et catégories : entités · Claude

- **Réalisé** :
  - Entités `Etablissement`, `Periode`, `CategoriePlat` (§6) : libellés débarrassés des espaces autour, contraintes `NotBlank`, `Length`, `PositiveOrZero`, `NotNull` (heure de début) ; libellé d'établissement unique en base et par `UniqueEntity` (message `etablissement.libelle_deja_utilise` dans `validators.fr.yaml`) ; défauts : `actif` vrai, `position` et `limiteChoix` à 0 (`CategoriePlat::SANS_LIMITE`), `obligatoire` faux.
  - Repositories vides (`EtablissementRepository`, `PeriodeRepository`, `CategoriePlatRepository`).
  - Migration `Version20261209083932` : tables `etablissement`, `periode`, `categorie_plat`. Vérifiée sur une base vide (montée, descente, remontée, `doctrine:schema:validate`).
  - Fabriques `EtablissementFactory` (`inactif()`), `PeriodeFactory` (`dejeuner()`, `diner()`, `inactive()`), `CategoriePlatFactory` (`obligatoire()`, `limiteeA()`, `inactive()`).
  - Tests (81 au total, tous verts) : valeurs par défaut et normalisation (unitaires) ; chaque contrainte de validation, aux bornes (longueur maximale acceptée, +1 refusée ; 0 accepté, −1 refusé) ; unicité du libellé, y compris en changeant la casse, et contrainte en base ; enregistrement et relecture par les fabriques ; `SchemaTest` : le schéma produit par les migrations depuis une base vide correspond au mapping (vérifié en faussant volontairement une longueur : le test échoue).
- **Revue de F0.6** : voir l'entrée suivante.
- **Décisions prises** (validées par le responsable du projet à l'analyse) :
  - la catégorie **obligatoire** est retenue (point retiré du §13) ;
  - les repositories restent vides : les requêtes (par exemple « actifs triés par position », RG-19) sont ajoutées avec le premier écran qui s'en sert ;
  - l'unicité du libellé d'établissement ne tient compte ni de la casse ni des accents (classement MySQL `utf8mb4_0900_ai_ci`).
- **Hors analyse, mineur** : `phpstan.dist.neon` active `doctrine.allowNullablePropertyForRequiredField` : une propriété obligatoire en base (`Periode::$heureDebut`) peut être nulle en PHP tant que l'entité n'est pas validée, comme l'exigent les formulaires ; sa présence est garantie par `Assert\NotNull`. Servira aussi pour `Plat::$categorie`, `Repas::$periode`…
- **Points d'attention pour la suite** :
  - `Utilisateur.etablissement` n'existe pas encore : il arrive avec F1.5 ;
  - la base de développement locale doit recevoir la migration (`doctrine:migrations:migrate`) ; la base de test est reconstruite par les migrations à chaque lancement (Foundry `ResetDatabase`) ;
  - pas d'écran : rien à vérifier dans le navigateur pour cette fonctionnalité.

### 2026-12-09 · Revue de F0.6 Déploiement et recette · Claude

- **Conforme** : `composer qualite` passe (60 tests) ; CI verte sur les deux derniers commits, tâche « production » comprise. `bin/deployer` réalise les cinq étapes prévues, s'arrête à la première erreur, est exécutable dans git (`100755`) et syntaxiquement valide. `composer.lock` : seul le déplacement de `monolog` (et ses dépendances) de `packages-dev` vers `packages`, sans changement de version. Aucun secret versionné : `.env` a un `APP_SECRET` vide, `.env.local` est ignoré (D-4). `docs/deploiement.md` est complet (préparation, premier déploiement, déploiements suivants, retour arrière, journaux, répétition).
- **Vérifié à la main** : répétition locale refaite selon `docs/deploiement.md` §7 (conteneur jetable, base `jadica_recette`) : premier déploiement (migration appliquée), page de connexion servie en `prod` avec les ressources compilées et les polices locales, échec de connexion affiché « Identifiants invalides », page 404 de l'application ; second déploiement sans changement sans effet (« Already at the latest version »). Conteneur et base supprimés ensuite.
- **Défauts trouvés** : aucun bloquant, aucune correction de code.
- **Remarques** (sans correction) :
  - `.ovhconfig` contient `http.firewall=none` (pare-feu applicatif OVH désactivé, valeur par défaut d'OVH). Le passer à `security` protège davantage mais peut bloquer des formulaires légitimes : ajouté aux points ouverts (§13, ligne F0.6), à trancher au premier déploiement ;
  - `git pull` peut remplacer `bin/deployer` pendant son exécution : sans danger (git écrit un nouveau fichier, le shell garde l'ancien), mais une modification du script ne s'applique qu'au déploiement suivant ;
  - l'emplacement de `.ovhconfig` (racine du projet alors que le multisite pointe sur `public/`) reste le principal risque du premier déploiement (déjà au §13).
- **Tests** : sans objet (script shell et configuration, vérifiés par la CI et la répétition).

### 2026-12-08 · F0.6 Déploiement et recette · Claude

- **Réalisé** :
  - `bin/deployer` (shell POSIX, exécutable) : vérifie `.env.local` (`APP_ENV=prod`), PHP 8.4 et l'absence de fichier suivi modifié sur le serveur, puis `git pull --ff-only`, `composer install --no-dev --optimize-autoloader`, `asset-map:compile`, migrations, `cache:clear`. S'arrête à la première erreur. Commandes PHP et Composer réglables (`PHP`, `COMPOSER_BIN` ; pas `COMPOSER`, qui est le nom du fichier `composer.json` pour Composer).
  - `.ovhconfig` : PHP 8.4, `environment=production`.
  - `public/.htaccess` existait déjà (`symfony/apache-pack`), inchangé.
  - `docs/deploiement.md` : préparation OVH, PHP et Composer en SSH, premier déploiement, modèle de `.env.local`, premier administrateur, déploiements suivants, retour arrière, journaux, répétition locale.
  - CI : tâche « production » (shellcheck du script, `composer install --no-dev`, `lint:container` en `prod`, `asset-map:compile`).
  - Répétition locale dans un conteneur jetable (image de développement, Apache, base `jadica_recette`) : premier déploiement (migration appliquée), page de connexion et page 404 servies en `prod` avec les ressources compilées ; second déploiement sans changement sans effet ni casse ; mise à jour réelle (nouveau commit) prise en compte ; garde-fous vérifiés (fichier modifié sur le serveur, `.env.local` absent).
- **Revue de F0.5** : voir l'entrée suivante.
- **Défaut trouvé et corrigé** : `symfony/monolog-bundle` était en `require-dev` alors que le bundle est actif dans tous les environnements : `composer install --no-dev` aurait rendu l'application inutilisable en production. Il passe en `require` (mêmes versions). En production, les journaux vont dans `var/log/prod-AAAA-MM-JJ.log` (30 jours) au lieu de `php://stderr`, peu accessible sur un mutualisé ; les dépréciations ne sont plus journalisées en production.
- **Décisions prises** (propositions de l'analyse, sans objection du responsable du projet) : `develop` en recette et `main` en production ; recette non protégée (elle n'affiche que la connexion) ; HTTPS imposé par l'option SSL du multisite OVH, pas par `.htaccess` ; `.env.local` ajoute `APP_DEBUG=0` et `DEFAULT_URI` aux variables prévues ; pas de `composer dump-env prod`.
- **Points d'attention pour la suite** :
  - **F0.6 n'est pas encore ✅** : le premier critère demande la recette réelle sur OVH, à laquelle je n'ai pas accès. Le responsable du projet a reporté son installation : **on peut enchaîner F1.1 en attendant**. Le jour venu, suivre `docs/deploiement.md`, vérifier la page de connexion en HTTPS, cocher le critère, passer le statut à ✅ et vérifier les points du §13 (PHP 8.4, `.ovhconfig`, HTTPS derrière le proxy) ;
  - la tâche « production » de la CI est verte (premier passage après le push de F0.6) ;
  - le critère « déployée et vérifiée en recette » (§11) s'appliquera aux fonctionnalités suivantes une fois la recette en place ; d'ici là, il est sans objet ;
  - aucune identité git n'est configurée sur ce poste : les commits sont faits avec celle des commits précédents (`git -c user.name=… -c user.email=…`).

### 2026-12-08 · Revue de F0.5 Pages d'erreur · Claude

- **Conforme** : les deux critères (retour à l'accueil, aucune trace technique sans débogage) ; pages 403, 404, 500 et générique en français, vues en clair, sombre et mobile ; gabarit commun sans dépendance à l'utilisateur, à la base ni à la session ; textes dans les traductions ; pas de code PHP ajouté, donc pas de couverture à mesurer.
- **Défauts trouvés et corrigés** :
  - *moyen, accessibilité (RGAA 9.1)* : les pages d'erreur n'avaient aucun titre de niveau 1, leur titre était un `h3`. Le composant `EtatVide` prend un paramètre `niveau` (3 par défaut) ; les pages d'erreur passent `niveau="1"`. `etats.css` garde la même apparence quel que soit le niveau ;
  - *moyen, test* : le test de la page 500 rendait le gabarit directement, sans passer par Symfony. Il passe maintenant par le service `error_renderer`, celui qu'appelle le contrôleur d'erreur sur une exception non rattrapée (choix du gabarit, mode sans débogage, code 500) ;
  - *moyen, environnement de test* : les tests sans débogage (pages d'erreur) compilaient les gabarits une fois pour toutes dans `var/cache/test` : une modification de gabarit n'était plus vue et ces tests restaient verts à tort. `twig.auto_reload: true` en environnement de test (`config/packages/twig.yaml`) ;
  - *mineur* : apostrophe typographique isolée dans `erreur.code`, alignée sur le reste du fichier.
- **Tests** : chaque page vérifie un seul `h1`, son texte exact, le code d'erreur et le libellé du bouton de retour ; la page générique (405) vérifie aussi l'absence de trace technique. Les corrections ont été retirées une à une pour s'assurer que les tests échouent sans elles. Un test « la 404 n'envoie pas de cookie de session » a été essayé puis écarté : il passait aussi sans le bloc `toasts` vidé (une session vide n'envoie pas de cookie), il ne prouvait donc rien.

### 2026-12-08 · F0.5 Pages d'erreur · Claude

- **Réalisé** :
  - Gabarits `templates/bundles/TwigBundle/Exception/` : `_erreur.html.twig` (logo, composant `EtatVide`, bouton « Revenir à l'accueil », code d'erreur), `error404`, `error403`, `error500` et `error.html.twig` (générique, pour les autres codes : 405…). Chaque page ne fait que fixer `cle` (textes `erreur.<cle>.*`) et `icone`.
  - Style `assets/styles/espaces/erreur.css` (panneau centré, comme la connexion), importé dans `app.css`.
  - Textes dans `translations/messages.fr.yaml` (`erreur.*`).
  - `base.html.twig` : les toasts des messages flash sont dans un bloc `toasts`, vidé par les pages d'erreur pour ne pas ouvrir de session.
  - `PagesErreurTest` (client avec `debug => false`, comme en production) : 404, 403, 405 générique et 500 ; chacune propose le retour à l'accueil et n'affiche aucune trace technique (pile d'appels, chemins, classes PHP, message SQL). 60 tests, tous verts.
  - Vérifié dans le navigateur en clair, sombre et mobile.
- **Vérification de F0.4** : conforme (`composer qualite`, gabarits, connexion, thèmes). Défaut corrigé : `ConnexionTest::testLaConnexionEstBloqueeApresCinqEchecsEnUneMinute` échouait par intermittence, le compteur de limitation restant dans le cache entre deux lancements ; le test utilise maintenant une adresse différente à chaque lancement.
- **Décisions prises** : aucune hors de l'analyse validée.
- **Points d'attention pour la suite** :
  - ces pages d'erreur ne s'affichent qu'avec `APP_DEBUG=0` : la recette et la production (F0.6) doivent tourner avec `APP_ENV=prod` et `APP_DEBUG=0`, sinon Symfony montre sa page de débogage ;
  - en développement, aperçu par `/_error/404`, `/_error/403`, `/_error/500` : il faut être connecté, car l'`access_control` couvre toutes les routes ;
  - les pages d'erreur ne dépendent pas de l'utilisateur connecté ni de la base : à conserver, une erreur 500 pouvant venir de la base elle-même.

### 2026-12-08 · F0.4 Charte graphique et gabarits · Claude

- **Réalisé** :
  - CSS natif dans `assets/styles/` : `variables.css` (couleurs claires et sombres en `light-dark()`, `--green` renommé `--accent`, rayons, ombres, espacements), `polices.css`, `base.css`, `composants/*.css`, `espaces/{connexion,client,gestion}.css` ; `app.css` ne fait que les `@import`.
  - Polices Fraunces (droit et italique, axes `opsz` et `wght`) et Instrument Sans en `woff2` latin dans `assets/fonts/` (178 Ko), licence SIL OFL jointe ; source Fontsource 5.3.1.
  - `symfony/ux-twig-component`, configuré sur `templates/composants/` (`<twig:Nom>`). Composants : `Bouton`, `Lien`, `Puce`, `Etiquette`, `Champ`, `CaseACocher`, `Interrupteur`, `Alerte`, `Toast`, `DialogueConfirmation` (`<dialog>` natif), `EtatVide`, `Squelette`, `Pagination`, `Logo`, `Avatar`, `Icone` (44 pictogrammes de la maquette), `Assiette`.
  - Illustrations d'assiettes : enum `FormeAssiette` (31 formes) et service `GenerateurAssiette`, port de `ui.js`, tirage reproductible à partir d'une graine (le libellé par défaut).
  - Thème de formulaires `templates/formulaires/theme.html.twig` : blocs `.field`, astérisque des champs obligatoires, erreurs reliées au champ (`aria-invalid`, `aria-describedby`).
  - Gabarits `base.html.twig` (messages flash en toasts), `espaces/client.html.twig` (en-tête, menu du compte en `popover`, barre d'onglets mobile, pied de page) et `espaces/gestion.html.twig` (barre latérale repliable, date du jour, bloc utilisateur, lien vers l'espace client). Contrôleurs Stimulus : `toast`, `dialogue`, `menu`, `barre-laterale`.
  - Page de connexion au style de la maquette, nom 2CA ; page provisoire `/gestion` (`ROLE_CHEF`, `access_control`) ; catalogue des composants `/_charte`, en environnement de développement uniquement.
  - Déconnexion par formulaire POST avec jeton CSRF (`logout.enable_csrf`), route `/deconnexion` en POST seulement.
  - `twig/intl-extra` ajouté pour les dates en français (`format_date`).
  - 56 tests, tous verts (générateur d'assiettes, gabarits, accès à l'espace gestion, absence de ressource externe, thème de formulaires, déconnexion).
- **Vérification de F0.3** : `composer qualite` passait ; connexion, erreur en français, casse de l'e-mail conformes. Défauts trouvés et corrigés (commit `Vérification de F0.3`) :
  - textes écrits en dur dans les gabarits (§11) : passés dans `translations/messages.fr.yaml` et `translations/validators.fr.yaml` ;
  - limitation à 5 tentatives par minute sans test : `ConnexionTest::testLaConnexionEstBloqueeApresCinqEchecsEnUneMinute` ajouté ;
  - environnement local à ~9 s par page (partage de fichiers Windows / Docker) : avec l'accord du responsable du projet, `vendor/` et `var/` sont des volumes Docker (`compose.yaml`, `docker/php/entrypoint.sh`, droits de `var/` par ACL). Une page répond en moins d'une seconde, les tests en 20 s ;
  - trouvé pendant F0.4 : les tests appelaient `loginUser()` sans nom de pare-feu, donc sur `main` au lieu de `principal`. L'utilisateur n'était jamais connecté et le test de déconnexion passait à tort. Tous les appels passent maintenant `'principal'`.
- **Décisions prises** (validées par le responsable du projet lors de l'analyse) :
  - en thème clair, `--muted`, `--terra`, `--ochre` et `--ok` légèrement foncés (#746B62, #A44926, #8A5E0E, #4B7645) pour atteindre 4,5:1 (RGAA AA) ; le thème sombre reprend la maquette telle quelle ;
  - la navigation client et la barre latérale ne listent que les pages qui existent : chaque fonctionnalité ajoute son entrée (`navigation` dans `espaces/client.html.twig`, `groupes` dans `espaces/gestion.html.twig`, libellés dans `navigation.*` et `gestion.rubrique.*`) ;
  - établissement, cloche et panier de l'en-tête client ne sont pas affichés : le bloc Twig `outils` les accueillera (F1.5, F2.2, F4.4) ;
  - liens « Mot de passe oublié ? » et « Demander un accès » absents de la connexion jusqu'à F2.4 et F2.3 ;
  - accroche de connexion : « Restauration collective des casernes de sapeurs-pompiers. » ; logo : pictogramme de la maquette suivi de « 2CA » ;
  - les classes CSS reprennent celles de la maquette (`btn`, `chip`, `c-top`, `g-side`…) pour que ses écrans se transposent directement.
- **Points d'attention pour la suite** :
  - une page client étend `espaces/client.html.twig`, fixe `{% set rubrique = '…' %}` et remplit le bloc `contenu` ; une page gestion fait de même avec `espaces/gestion.html.twig` ;
  - le composant `Assiette` attend une forme et trois couleurs : leur stockage pour les plats est à trancher en F1.2 (§13) ;
  - les messages flash utilisent les types `ok`, `info` ou `err` et sont traduits (`addFlash('ok', 'cle.de.traduction')`) ;
  - après un `composer require` dans le conteneur, lancer aussi `composer install` sur le poste pour que l'éditeur voie la dépendance (§2) ;
  - le compte `recette@exemple.test` (administrateur, mot de passe des fabriques de test) existe dans la base de développement locale, pas ailleurs.

### 2026-12-08 · F0.1 à F0.3 Socle, qualité, connexion · Claude

- **Réalisé** :
  - Environnement Docker (PHP 8.4 + Apache, MySQL 8.0, Mailpit).
  - Squelette Symfony 7.4 avec AssetMapper, Stimulus et Turbo ; JS des dépendances versionné (`assets/vendor/` retiré du `.gitignore`).
  - PHPStan niveau 8, PHP-CS-Fixer, PHPUnit 12, Foundry, DAMA ; scripts Composer ; workflow GitHub Actions.
  - Entité `Utilisateur` minimale (email, nom, prénom, rôles, mot de passe), `UtilisateurRepository` avec re-hash des anciens mots de passe, connexion par formulaire avec CSRF et limitation à 5 tentatives par minute, déconnexion, hiérarchie des rôles.
  - Commande `jadica:utilisateur:creer` (mot de passe demandé de façon masquée).
  - 9 tests (unitaires et fonctionnels), tous verts.
- **Vérification de la fonctionnalité précédente** : sans objet (première passation).
- **Décisions prises** : aucune hors de ce document.
- **Points d'attention pour la suite** :
  - L'existant est commité sur `develop` (`F0.1 à F0.3 : environnement, qualité et connexion`), avec un `.gitattributes` qui impose les fins de ligne LF (indispensable pour `bin/console` dans le conteneur). La branche `develop` est poussée sur GitHub (dépôt public, `develop` est la branche par défaut) ; `main` n'existe pas encore.
  - La page de connexion et `assets/styles/app.css` ont un style **provisoire** : F0.4 les remplace entièrement par la charte de la maquette.
  - La CI GitHub tourne sur chaque push vers `develop` et `main` et sur les pull requests ; son premier passage est vert.
  - Les tests prennent environ 1 min 15 sous Windows, à cause du partage de fichiers entre Windows et Docker. Placer le projet dans WSL accélère nettement. (Corrigé depuis : voir l'entrée F0.4.)
  - Le binaire `docker` peut ne pas être dans le PATH d'un terminal ouvert avant l'installation de Docker Desktop : rouvrir le terminal.
