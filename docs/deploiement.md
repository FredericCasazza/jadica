# Déploiement de 2CA

Procédure de déploiement sur l'hébergement mutualisé OVH (offre Pro ou Performance, accès SSH), pour la **recette** et la **production**. Les deux sites tournent sur le même hébergement, chacun dans son dossier, avec sa propre base et son propre `.env.local`.

| Site | Adresse (exemple) | Dossier sur l'hébergement | Branche | Base |
| --- | --- | --- | --- | --- |
| Recette | `recette.2ca-sdis.com` | `~/recette` | `develop` | base de recette dédiée |
| Production | `2ca-sdis.com` | `~/production` | `main` | base de production |

La mise en production, qui remplace l'ancienne application, suit `docs/bascule.md` (F6.6) : recette complète, import des données, fermeture de l'ancienne application, bascule du domaine et retour arrière.

Le déploiement se fait **en SSH, sur le serveur**, avec le script `bin/deployer`. Il ne transfère rien depuis le poste de travail : le serveur récupère le code sur GitHub (dépôt public, lecture en HTTPS, sans clé).

---

## 1. Préparer l'hébergement (une fois par site)

Dans l'espace client OVH :

1. **Base de données** : créer une base MySQL pour le site. Noter le serveur, le nom de la base, l'utilisateur, le mot de passe et la **version de MySQL** (à reporter dans `DATABASE_URL`).
2. **Multisite** : ajouter le domaine ou le sous-domaine, avec comme dossier racine `recette/public` (ou `production/public`). La racine du site est toujours le dossier `public/` : le reste du projet (`.env.local`, `var/`, `vendor/`) n'est pas accessible depuis le web.
3. **SSL** : activer le certificat (Let's Encrypt) sur le multisite, puis la redirection vers HTTPS proposée par OVH. Rien n'est forcé dans `public/.htaccess`.
4. **SSH** : vérifier que l'accès SSH est actif et que la connexion fonctionne (`ssh <identifiant>@<serveur>`).

## 2. Vérifier PHP et Composer en SSH (une fois)

```sh
php -v
composer --version
```

- **PHP** doit être en version 8.4. Le fichier `.ovhconfig` du projet demande PHP 8.4 pour le site (`app.engine.version=8.4`, `environment=production`). Si `php -v` donne une autre version en SSH, utiliser le binaire complet, par exemple `/usr/local/php8.4/bin/php -v`, et le passer au script par la variable `PHP` (voir §5). Après le premier déploiement, vérifier aussi la version vue par le site : en cas d'écart, Composer affiche une erreur de version de PHP au lieu de la page de connexion.
- **Composer** : s'il est absent, l'installer dans le dossier personnel (pas dans le projet) :

  ```sh
  mkdir -p ~/bin
  cd ~/bin
  php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
  php composer-setup.php --filename=composer
  rm composer-setup.php
  ```

  puis lancer le script avec `COMPOSER_BIN="php $HOME/bin/composer"` (ou ajouter `~/bin` au `PATH` dans `~/.profile`).

## 3. Premier déploiement d'un site

```sh
cd ~
git clone --branch develop https://github.com/FredericCasazza/jadica.git recette
cd recette
```

(`--branch main` et le dossier `production` pour la production.)

Créer `.env.local` **à la main, sur le serveur** (il n'est jamais versionné) :

```sh
# Recette 2CA : secrets et réglages du serveur. Ne jamais versionner ce fichier.
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=<32 caractères hexadécimaux, voir ci-dessous>
DATABASE_URL="mysql://<utilisateur>:<mot de passe>@<serveur>:3306/<base>?serverVersion=<version MySQL, ex. 8.0.40>&charset=utf8mb4"
MAILER_DSN=smtp://<adresse e-mail OVH>:<mot de passe>@ssl0.ovh.net:587
MAILER_EXPEDITEUR="2CA <ne-pas-repondre@2ca-sdis.com>"
DEFAULT_URI=https://recette.2ca-sdis.com
```

- `APP_SECRET` : une valeur différente par site, générée par `php -r "echo bin2hex(random_bytes(16)), PHP_EOL;"`.
- `APP_DEBUG=0` : indispensable, sinon Symfony affiche sa page de débogage au lieu des pages d'erreur de l'application.
- `MAILER_DSN` : les e-mails partent par le serveur SMTP d'OVH, `ssl0.ovh.net` (port 587, chiffrement STARTTLS négocié par Symfony ; ou `smtps://…@ssl0.ovh.net:465`), avec l'adresse complète d'une boîte e-mail OVH comme utilisateur (encodée : `@` devient `%40`). « Données personnelles » (F6.3) l'annonce : un changement de prestataire est à y reporter.
- `MAILER_EXPEDITEUR` : expéditeur de tous les e-mails ; une adresse que le compte SMTP de `MAILER_DSN` a le droit d'utiliser, sinon les e-mails sont refusés ou classés en indésirables.
- `DEFAULT_URI` : adresse du site, utilisée pour les liens des e-mails envoyés depuis la console.
- Un mot de passe qui contient des caractères spéciaux (`@`, `:`, `/`, `#`…) doit être encodé dans `DATABASE_URL` (`@` devient `%40`).
- Protéger le fichier : `chmod 600 .env.local`.

Lancer le déploiement :

```sh
bin/deployer
```

Le script crée les tables (migrations). Créer ensuite le premier administrateur (le mot de passe est demandé de façon masquée) ; **pas en production** : les comptes, administrateurs compris, viennent de l'import (`docs/bascule.md`, §2) :

```sh
php bin/console jadica:utilisateur:creer
```

Vérifier dans le navigateur : l'adresse du site affiche la page de connexion 2CA, en HTTPS ; une adresse inexistante affiche la page « Page introuvable » de l'application.

Planifier enfin la purge des commandes (§8) et celle des comptes inactifs (§9). En production, la purge des comptes inactifs n'est planifiée qu'une semaine après la bascule ; en recette, aucune purge tant que la base contient les vrais comptes importés (`docs/bascule.md`, §1 et §8).

## 4. Déploiements suivants

Pousser d'abord le code sur GitHub (`develop` pour la recette, `main` pour la production), puis :

```sh
cd ~/recette
bin/deployer
```

Le script :

1. vérifie que `.env.local` existe et contient `APP_ENV=prod`, que PHP est en version 8.4 et qu'aucun fichier suivi n'a été modifié sur le serveur ;
2. récupère le code (`git pull --ff-only`, sans fusion) ;
3. installe les dépendances PHP sans celles de développement (`composer install --no-dev --optimize-autoloader`) ;
4. compile les ressources dans `public/assets/` (`asset-map:compile`) ;
5. applique les migrations (`doctrine:migrations:migrate`) ;
6. vide le cache (`cache:clear`).

Il s'arrête à la première erreur, avec un message en français. Il peut être relancé autant de fois que nécessaire : sans changement, chaque étape ne fait rien.

Les photos des fiches plats sont envoyées dans `public/medias/plats/`, hors de git : le déploiement n'y touche pas. Ce dossier doit être accessible en écriture par PHP et compté dans les sauvegardes. Composer refuse l'installation si l'extension PHP `gd` (redimensionnement des photos) manque.

Pendant le déploiement (quelques dizaines de secondes), le site peut répondre en erreur : déployer la production en dehors des heures de commande.

## 5. Variables du script

| Variable | Rôle | Défaut |
| --- | --- | --- |
| `PHP` | Commande PHP 8.4 | `php` |
| `COMPOSER_BIN` | Commande Composer | `composer` |

Exemple :

```sh
PHP=/usr/local/php8.4/bin/php COMPOSER_BIN="/usr/local/php8.4/bin/php $HOME/bin/composer" bin/deployer
```

## 6. En cas de problème

- **Le script refuse de démarrer car des fichiers ont été modifiés** : on ne modifie jamais le code sur le serveur. Voir les fichiers avec `git status`, les annuler avec `git checkout -- <fichier>`, corriger dans le dépôt et redéployer.
- **`git pull` refuse la mise à jour (historique divergent)** : la branche a été réécrite sur GitHub. Vérifier avec le responsable du projet avant de lancer `git reset --hard origin/<branche>`.
- **Revenir à la version précédente** : `git log --oneline -5` pour retrouver la version, puis `git checkout <version>` et relancer les étapes 3 à 6 du script à la main. Une migration déjà appliquée n'est pas annulée : en tenir compte avant de revenir en arrière. Revenir ensuite sur la branche (`git checkout develop`) avant le prochain `bin/deployer`.
- **Erreur 500** : consulter les journaux de l'application, `var/log/prod-AAAA-MM-JJ.log` (un fichier par jour, gardé 30 jours). Seules les erreurs y sont écrites, avec les messages qui les précèdent.
- **Les liens générés ou les cookies ne sont pas en HTTPS** : l'application ne voit pas qu'elle est derrière le proxy HTTPS d'OVH. Il faut alors déclarer ce proxy à Symfony (`framework.trusted_proxies` et `trusted_headers`, valeur lue dans une variable `TRUSTED_PROXIES` de `.env.local`) : c'est une modification du dépôt, à faire comme une correction, pas sur le serveur.

## 7. Répéter un déploiement en local

Pour tester `bin/deployer` sans serveur, dans un conteneur jetable construit sur l'image de développement :

```powershell
docker compose exec bdd mysql -uroot -pracine -e "CREATE DATABASE IF NOT EXISTS jadica_recette; GRANT ALL ON jadica_recette.* TO 'jadica'@'%';"
docker run -d --name jadica-repetition --network jadica_default -p 8091:80 -v "${PWD}:/depot:ro" --entrypoint sleep jadica-php infinity
```

Puis, dans le conteneur (`docker exec -it -w / jadica-repetition bash`) : cloner `/depot` dans `/var/www/app`, y créer un `.env.local` de production pointant sur `mysql://jadica:jadica@bdd:3306/jadica_recette`, lancer `bin/deployer`, donner `var/` à Apache (`chown -R www-data var`) et le démarrer (`apache2ctl start`). Le site répond sur http://localhost:8091. Supprimer ensuite le conteneur (`docker rm -f jadica-repetition`) et la base.

## 8. Tâche planifiée : purge des commandes (une fois par site)

La commande `jadica:commandes:purger` supprime les commandes des repas de plus de 90 jours et les notifications de plus de 90 jours (F6.2, RG-18 ; durée fixée par le paramètre `duree_conservation_commandes` de `config/services.yaml`, 0 = jamais). Elle se lance chaque nuit par une tâche planifiée OVH.

Avant de la planifier, vérifier en SSH ce qu'elle supprimerait, sans rien supprimer :

```sh
cd ~/recette
php bin/console jadica:commandes:purger --simulation
```

Dans l'espace client OVH, **Hébergement › Tâches planifiées - Cron › Ajouter une planification** :

| Champ | Valeur |
| --- | --- |
| Commande à exécuter | `recette/bin/console jadica:commandes:purger` (chemin depuis le dossier personnel ; `production/…` pour la production) |
| Langage | PHP 8.4 |
| Fréquence | Tous les jours, à 3 h (aucun repas ni aucune commande à cette heure) |
| Rapport | Envoyé par e-mail en cas d'erreur seulement |

La commande lit `.env.local` comme le site (`APP_ENV=prod`, `DATABASE_URL`). Elle s'exécute en quelques secondes (mesuré en local sur un volume équivalent à la production : environ 5 600 commandes, 84 000 plats choisis, 7 900 notifications).

**À vérifier à la première planification** (voir F0.6) : si OVH refuse les arguments après le chemin du script, créer hors du dépôt un script `~/purger-recette.sh` (droits `chmod 700`), le planifier avec le langage « Autre », et vérifier le premier rapport :

```sh
#!/bin/sh
cd "$HOME/recette" && /usr/local/php8.4/bin/php bin/console jadica:commandes:purger --no-interaction
```

## 9. Tâche planifiée : purge des comptes inactifs (une fois par site)

La commande `jadica:comptes:purger` (F6.4) :

- envoie un e-mail d'avertissement, une seule fois, à chaque compte actif sans connexion depuis 335 jours (ou, jamais connecté, créé depuis 335 jours) ;
- supprime, avec ses commandes, chaque compte averti depuis 30 jours qui ne s'est pas reconnecté, et lui envoie un e-mail de confirmation ;
- n'avertit ni ne supprime jamais le dernier administrateur actif, ni les comptes désactivés ;
- supprime les invitations expirées depuis plus de 90 jours.

Durées : paramètres `duree_inactivite_comptes` (365 jours) et `preavis_suppression_comptes` (30 jours) de `config/services.yaml` ; invitations : `duree_conservation_commandes` (0 = jamais).

Avant de la planifier, vérifier en SSH ce qu'elle ferait, sans rien modifier ni envoyer :

```sh
cd ~/recette
php bin/console jadica:comptes:purger --simulation
```

Planification OVH comme au §8, avec :

| Champ | Valeur |
| --- | --- |
| Commande à exécuter | `recette/bin/console jadica:comptes:purger` (`production/…` pour la production) |
| Langage | PHP 8.4 |
| Fréquence | Tous les jours, à 3 h 15 (après la purge des commandes) |
| Rapport | Envoyé par e-mail en cas d'erreur seulement |

La commande échoue (rapport envoyé) si un e-mail n'a pas pu partir : un avertissement non envoyé est retenté le lendemain ; une suppression a lieu même si la confirmation ne part pas. Même précaution qu'au §8 si OVH refuse les arguments (script `~/purger-comptes-recette.sh`).

**Après l'import (F6.5)** : l'ancienne base n'a ni date de création ni date de dernière connexion. L'import donne pour dernière connexion la dernière commande, et la date de l'import moins 1 an aux comptes sans activité connue (sauf administrateurs, chefs et inscrits depuis moins de 3 mois) : **la première purge après l'import avertit d'un coup tous ces comptes** (294 sur la copie de production du 8 décembre 2026), puis les supprime 30 jours après s'ils ne se connectent pas (voir §10).

## 10. Import des données de l'ancienne application (recette, puis bascule)

La commande `jadica:donnees:importer` (F6.5) **remplace toutes les données** de la nouvelle base (comptes, menus, plats, commandes, demandes, invitations, notifications ; seul le référentiel des allergènes est conservé) par celles de l'ancienne application, dans une seule transaction : en cas d'erreur, rien n'est modifié. Elle se relance sans risque : elle redonne le même résultat.

Ce qui est repris (décisions de l'analyse de F6.5) : les établissements, périodes (« Midi » devient « Déjeuner », « Soir » « Dîner ») et catégories actifs ; les repas depuis le 1er janvier 2026 et leurs plats, dédoublonnés ; les commandes des repas depuis le 1er septembre 2026 ; tous les comptes, avec leur mot de passe ; les demandes d'accès en attente. Les notifications et l'ancienne configuration ne sont pas reprises.

1. Donner l'accès à l'ancienne base dans `.env.local` (lecture seule suffit) :

   ```sh
   ANCIENNE_DATABASE_URL="mysql://<utilisateur>:<mot de passe>@<serveur>:3306/<ancienne base>?serverVersion=8.0.46&charset=utf8mb4"
   ```

   L'ancienne base de production tourne sous MySQL 8.0.46 (en-tête de la copie du 8 décembre 2026). Au jour de la bascule, l'import porte sur les données du jour : l'ancienne base elle-même, ou sa sauvegarde prise après la fermeture de l'ancienne application et rechargée dans une base temporaire (`docs/bascule.md`, §3 à 5) ; jamais une sauvegarde plus ancienne.

2. Sauvegarder la nouvelle base si elle contient déjà des données à garder (export phpMyAdmin ou `mysqldump`).

3. Lancer l'import ; il demande confirmation (`--force` pour s'en passer) :

   ```sh
   cd ~/recette
   php bin/console jadica:donnees:importer
   ```

4. Lire le rapport : pour chaque ancienne table, lignes lues, importées et ignorées, avec la raison ; plats créés ; points à reprendre à la main (repas en double à corriger, commandes hors des règles actuelles importées telles quelles, nombre de comptes qui seront avertis par la purge des comptes inactifs).

5. Vérifier : un ancien utilisateur se connecte avec son mot de passe habituel (PHP doit savoir vérifier les mots de passe argon2i de l'ancienne application : `php -r 'var_dump(defined("PASSWORD_ARGON2I"));'` doit afficher `true`) ; les menus de la semaine, la liste des commandes et la synthèse de production s'affichent.

6. Retirer ensuite `ANCIENNE_DATABASE_URL` de `.env.local` (la commande ne sert plus).

En local, la copie de production (`dump/`, jamais versionnée) se charge dans la base `jadica_ancienne` du conteneur MySQL, que `.env` désigne déjà :

```powershell
docker compose exec -T bdd mysql -uroot -pracine -e "CREATE DATABASE IF NOT EXISTS jadica_ancienne CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
cmd /c "docker compose exec -T bdd mysql -uroot -pracine jadica_ancienne < dump\<fichier>"
docker compose exec php bin/console jadica:donnees:importer
```
