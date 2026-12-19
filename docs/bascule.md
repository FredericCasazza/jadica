# Bascule de l'ancienne application vers 2CA

Procédure de la recette complète et de la mise en production (F6.6) : l'ancienne application (Symfony 4.4, dépôt `2ca`) laisse la place à la nouvelle sur `www.2ca-sdis.com`, avec toutes ses données reprises (F6.5).

Elle se fait deux fois : **en recette d'abord** (répétition complète, sans toucher à l'ancienne application ni au domaine), **puis en production**. Le déploiement lui-même suit `docs/deploiement.md`, auquel ce guide renvoie.

| Élément | Valeur |
| --- | --- |
| Hébergement | Le même hébergement mutualisé OVH pour l'ancienne et la nouvelle application (décision 7 de F6.6) : pas de changement de DNS, la bascule change le dossier du multisite |
| Ancienne application | Dossier `~/<ancien dossier>` (racine du site : `~/<ancien dossier>/public`), base `<ancienne base>` (MySQL 8.0.46) |
| Nouvelle application | Dossier `~/production` (racine : `~/production/public`), branche `main`, base de production dédiée |
| Recette | Dossier `~/recette`, branche `develop`, `recette.2ca-sdis.com` (`docs/deploiement.md`) |
| Durée de la fermeture | Une trentaine de minutes : maintenance, sauvegarde, import (moins d'une minute), bascule, vérifications |

Les valeurs entre chevrons sont à relever dans l'espace client OVH (§1 de `docs/deploiement.md`) et à noter dans le tableau de suivi (§9), **jamais dans le dépôt**.

---

## 1. Recette complète (avant le jour J)

1. Installer la recette en suivant `docs/deploiement.md` (§1 à 3) et cocher le premier critère de F0.6.
2. Vérifier en SSH les points du §13 des spécifications (ligne F0.6) :

   ```sh
   cd ~/recette
   php -v                                                     # 8.4
   php -m | grep -Ei '^(gd|exif|dom|mbstring|pdo_mysql)$'     # les cinq extensions
   php -r 'var_dump(defined("PASSWORD_ARGON2I"));'            # true : mots de passe de l'ancienne application
   php -i | grep -E '^(upload_max_filesize|post_max_size|memory_limit)'   # 2M, 2M, 256M au moins
   ```

3. Importer les données réelles en recette (§10 de `docs/deploiement.md`), avec `ANCIENNE_DATABASE_URL` vers l'ancienne base de production : l'import ne fait que la lire (§4 et §5 ci-dessous, empreinte). La source B du §5 (sauvegarde rechargée dans une base temporaire) peut y être répétée aussi.
4. Faire la recette, avec un compte d'administrateur créé pour l'occasion et, si possible, un convive volontaire qui se connecte avec son mot de passe habituel :
   - connexion, mot de passe oublié (e-mail reçu), inscription ;
   - menus de la semaine, composition, panier, validation (e-mail récapitulatif reçu), modification, annulation ;
   - planning, fiche d'un repas, publication, duplication ;
   - liste des commandes, synthèse de production, impression, PDF et CSV (ouvert dans Excel) ;
   - tableau de bord, utilisateurs, demandes, établissements, périodes, catégories, fiches plats (envoi d'une photo) ;
   - anciennes adresses : `https://recette.2ca-sdis.com/login` mène à la connexion, `/booking` aux menus ;
   - page inexistante (page « Page introuvable » de l'application), en HTTPS partout.
5. Répéter la maintenance (§3) **sur la recette** : copier `maintenance.html` et la règle dans `~/recette/public` sous les noms prévus (après avoir renommé `public/.htaccess` en `public/.htaccess.avant-bascule`), vérifier la page et le code 503, puis remettre `public/.htaccess` en place.
6. Noter la durée de l'import et ses comptages : ce sont les valeurs de comparaison du jour J (§6).
7. **Ne pas planifier** les purges en recette tant que la base contient les vrais comptes : la purge des comptes inactifs leur enverrait les e-mails d'avertissement (§8). Retirer ensuite `ANCIENNE_DATABASE_URL` de `~/recette/.env.local`.

## 2. Préparer la production (quelques jours avant)

1. Fusionner `develop` dans `main`, sur décision du responsable du projet, et pousser `main` sur GitHub.
2. Créer la base de production et installer la nouvelle application dans `~/production` (`docs/deploiement.md`, §1 à 3, avec `--branch main`) **sans encore toucher au multisite de `www.2ca-sdis.com`**. Dans `.env.local` :
   - `DEFAULT_URI=https://www.2ca-sdis.com` ;
   - `MAILER_DSN` et `MAILER_EXPEDITEUR` de production ;
   - `ANCIENNE_DATABASE_URL` vers l'ancienne base (retirée au §8).
3. Lancer `bin/deployer`. Ne **pas** créer d'administrateur : les comptes viennent de l'import.
4. Vérifier que l'application répond, sans domaine : `php bin/console about` (environnement `prod`, debug désactivé) et `php bin/console doctrine:migrations:status` (aucune migration en attente).
5. Prévenir les convives (message sur l'ancienne application, e-mail ou affichage dans les casernes) :
   - le jour et l'heure de la fermeture ;
   - ils gardent leur adresse e-mail et leur mot de passe ;
   - ceux qui ne se sont pas connectés depuis longtemps recevront un e-mail les invitant à se connecter pour garder leur compte (§8).

## 3. Choisir le créneau et fermer l'ancienne application (jour J)

Le créneau ne doit tomber près d'aucune date limite : un convive ne doit pas perdre la possibilité de commander. Lister les clôtures des 48 prochaines heures dans l'ancienne base (dates à l'heure de Paris, comme l'ancienne application les enregistre) :

```sh
mysql -h <serveur ancienne base> -u <utilisateur> -p <ancienne base> -e "SELECT m.date, p.label, m.book_date_limit FROM meal m JOIN period p ON p.id = m.period_id WHERE m.published = 1 AND m.book_date_limit BETWEEN NOW() - INTERVAL 1 HOUR AND NOW() + INTERVAL 48 HOUR ORDER BY m.book_date_limit"
```

Choisir une heure à plus de 2 heures de toute clôture (de préférence le soir, ou le week-end), hors des heures de commande.

Fermer l'ancienne application **avant toute sauvegarde** : à partir de là, plus aucune commande n'entre dans l'ancienne base, et la sauvegarde du §4 contient exactement ce qui est importé au §5.

```sh
cd ~/<ancien dossier>/public
[ -f .htaccess ] && mv .htaccess .htaccess.avant-bascule
cp ~/production/docs/bascule/maintenance.html maintenance.html
cp ~/production/docs/bascule/htaccess-maintenance .htaccess
```

Vérifier dans un navigateur : `https://www.2ca-sdis.com` et `https://www.2ca-sdis.com/login` affichent « Votre service de réservation fait peau neuve » ; `curl -sI https://www.2ca-sdis.com/ | head -1` répond `503`.

Noter l'heure de fermeture dans le tableau de suivi.

## 4. Sauvegardes (jour J, ancienne application fermée)

```sh
mkdir -p ~/sauvegardes-bascule && cd ~/sauvegardes-bascule
mysqldump --single-transaction --routines -h <serveur ancienne base> -u <utilisateur> -p <ancienne base> | gzip > ancienne-base-$(date +%Y%m%d-%H%M).sql.gz
tar czf ancien-dossier-$(date +%Y%m%d-%H%M).tar.gz -C ~ <ancien dossier>
```

Prendre l'**empreinte de l'ancienne base** : elle prouve après l'import que l'ancienne base n'a pas changé (retour arrière, §7) et, pour un import depuis la sauvegarde (§5, source B), que la sauvegarde rechargée est complète. Seule la seconde colonne (la somme de contrôle de chaque table) est gardée, pour comparer des bases de noms différents :

```sh
mysql -h <serveur ancienne base> -u <utilisateur> -p <ancienne base> -N -e "CHECKSUM TABLE user, establishment, period, dish_category, dish, meal, meal_establishment, orders, order_dish, customer_request, notification, configuration" | awk '{print $2}' > empreinte-avant.txt
```

Vérifier que les trois fichiers ne sont pas vides (`ls -lh`), puis les copier aussi hors de l'hébergement (téléchargement par SFTP). Le dossier `~/sauvegardes-bascule` est hors de tout site : il n'est pas accessible depuis le web.

**Une sauvegarde de la veille ne convient pas** comme source de l'import : les commandes passées entre cette sauvegarde et la fermeture seraient perdues. Seule la sauvegarde prise ici, ancienne application fermée, contient toutes les données.

## 5. Import final

L'import lit l'ancienne base désignée par `ANCIENNE_DATABASE_URL` (`~/production/.env.local`). Deux sources donnent le même résultat, puisque l'ancienne application est fermée depuis le §3 :

- **A. L'ancienne base elle-même** (par défaut) : `ANCIENNE_DATABASE_URL` pointe sur `<ancienne base>`, que l'import ne fait que lire.
- **B. La sauvegarde du jour J**, rechargée dans une base temporaire : l'ancienne base de production n'est alors jamais lue par la nouvelle application. Créer la base dans l'espace client OVH (**Hébergement › Bases de données**, `<base temporaire>`), puis :

  ```sh
  cd ~/sauvegardes-bascule
  gunzip < ancienne-base-<date>.sql.gz | mysql -h <serveur base temporaire> -u <utilisateur temporaire> -p <base temporaire>
  mysql -h <serveur base temporaire> -u <utilisateur temporaire> -p <base temporaire> -N -e "CHECKSUM TABLE user, establishment, period, dish_category, dish, meal, meal_establishment, orders, order_dish, customer_request, notification, configuration" | awk '{print $2}' > empreinte-sauvegarde.txt
  diff empreinte-avant.txt empreinte-sauvegarde.txt && echo "Sauvegarde complète"
  ```

  et faire pointer `ANCIENNE_DATABASE_URL` sur `<base temporaire>`. La base temporaire est supprimée après les vérifications du §6 (§8).

Lancer l'import :

```sh
cd ~/production
php bin/console jadica:donnees:importer
```

Lire le rapport (§10 de `docs/deploiement.md`) :

- pour chaque ancienne table, **lues = importées + ignorées** ; une raison d'ignorer inconnue de la répétition en recette est à comprendre avant d'aller plus loin ;
- les comptages sont proches de ceux de la recette (commandes et comptes créés depuis en plus) ; pour ordre de grandeur seulement, la copie du 8 décembre 2026 utilisée pour les répétitions locales donnait 369 comptes, 9 établissements, 2 périodes, 5 catégories, 732 repas, 557 plats créés, 12 439 plats proposés, 401 commandes, 1 967 plats choisis, 16 demandes ;
- **repas en double** (six paires sur la copie du 8 décembre, toutes passées : du 2 janvier au 1er octobre 2026) : le rapport les nomme. Pour un repas à venir, garder dans le planning celui qui a les commandes, et retirer l'établissement en double de l'autre (fiche du repas, « Modifier ») ou le supprimer s'il n'a pas de commande validée. Un repas passé peut rester tel quel.

Vérifier que l'ancienne base n'a pas changé :

```sh
cd ~/sauvegardes-bascule
mysql -h <serveur ancienne base> -u <utilisateur> -p <ancienne base> -N -e "CHECKSUM TABLE user, establishment, period, dish_category, dish, meal, meal_establishment, orders, order_dish, customer_request, notification, configuration" | awk '{print $2}' > empreinte-apres.txt
diff empreinte-avant.txt empreinte-apres.txt && echo "Ancienne base intacte"
```

En cas d'erreur de l'import, rien n'est écrit dans la nouvelle base (une seule transaction) : corriger, relancer, ou revenir en arrière (§7).

## 6. Bascule du domaine et vérifications

Dans l'espace client OVH, **Hébergement › Multisite** : modifier `www.2ca-sdis.com` (et `2ca-sdis.com`) pour que le dossier racine soit `production/public` au lieu de `<ancien dossier>/public`. Garder le certificat SSL et la redirection vers HTTPS. La modification prend quelques minutes.

Vérifier, dans une fenêtre de navigation privée (aucune session de l'ancienne application) :

1. `https://www.2ca-sdis.com` affiche la page de connexion 2CA, en HTTPS ; `/login` y mène aussi ;
2. un administrateur se connecte avec son ancien mot de passe ; le tableau de bord s'affiche ;
3. un convive (volontaire, ou le compte d'un membre de l'équipe) se connecte, voit les menus de la semaine de son établissement, compose et valide une commande, reçoit l'e-mail récapitulatif, puis l'annule ;
4. la liste des commandes et la synthèse de production du prochain repas montrent les commandes reprises ;
5. une page inexistante affiche « Page introuvable » ; `var/log/` ne contient pas d'erreur (`ls ~/production/var/log/`).

Noter l'heure de réouverture. Si un point échoue sans correction rapide : retour arrière (§7).

## 7. Retour arrière

Possible tant que la nouvelle application n'a pas reçu de commandes à garder (en pratique : le jour même). L'ancienne application et sa base sont intactes : l'import n'a fait que lire l'ancienne base, ou n'a lu que sa sauvegarde (empreinte du §5), et la fermeture n'a ajouté que deux fichiers dans son dossier.

1. Multisite : remettre `<ancien dossier>/public` comme racine de `www.2ca-sdis.com` (et `2ca-sdis.com`).
2. Rouvrir l'ancienne application :

   ```sh
   cd ~/<ancien dossier>/public
   rm .htaccess maintenance.html
   [ -f .htaccess.avant-bascule ] && mv .htaccess.avant-bascule .htaccess
   ```

3. Vérifier que l'ancienne application répond et qu'un convive s'y connecte.
4. Si l'ancienne base avait été modifiée malgré tout, la restaurer depuis la sauvegarde du §4 (`gunzip < ancienne-base-….sql.gz | mysql …`) ; si l'ancien dossier l'avait été, le restaurer depuis l'archive.
5. Les commandes passées entre-temps dans la nouvelle application ne sont pas reprises dans l'ancienne : prévenir les convives concernés (liste des commandes de la gestion).

La nouvelle installation reste en place pour une nouvelle tentative : l'import se relance sans risque (il remplace toutes les données).

## 8. Après la bascule

- **Le jour J** :
  - planifier la purge des commandes, à 3 h (`docs/deploiement.md`, §8) ; vérifier d'abord avec `--simulation` (la première nuit, elle supprime les commandes importées dont le repas a plus de 90 jours : 89 à la répétition du 19 décembre 2026) ;
  - retirer `ANCIENNE_DATABASE_URL` de `~/production/.env.local` ; avec la source B du §5, supprimer la base temporaire dans l'espace client OVH ;
  - changer les secrets restés en clair dans l'ancienne base (défaut D-4) : mot de passe de la boîte e-mail utilisée par l'ancienne application pour l'envoi (puis mettre à jour `MAILER_DSN` si la nouvelle application utilise la même boîte) ; clé reCAPTCHA de l'ancienne application, à supprimer de la console Google.
- **Une semaine après** (décision 5 de F6.6), une fois les convives prévenus : planifier la purge des comptes inactifs à 3 h 15 (`docs/deploiement.md`, §9). La première nuit, elle avertit d'un coup les comptes sans activité connue depuis 335 jours (294 sur la copie du 8 décembre) ; ceux qui ne se connectent pas sont supprimés 30 jours plus tard. Vérifier d'abord avec `--simulation`.
- **Quelques mois après** : l'ancien dossier, hors ligne depuis la bascule (plus aucun domaine ne pointe dessus), et l'ancienne base sont supprimés sur décision du responsable du projet ; garder les sauvegardes du §4 hors de l'hébergement.

## 9. Tableau de suivi du jour J

| Étape | Heure | Fait | Remarque |
| --- | --- | --- | --- |
| Clôtures des 48 h vérifiées, créneau confirmé | | | |
| Ancienne application fermée (503 vérifié) | | | |
| Sauvegarde de l'ancienne base (après la fermeture), taille | | | |
| Archive de l'ancien dossier, taille | | | |
| Empreinte avant import | | | |
| Source de l'import : A (ancienne base) ou B (sauvegarde rechargée, empreinte identique) | | | |
| Import : durée, lues = importées + ignorées | | | |
| Comptages comparés à la recette | | | |
| Repas en double corrigés | | | |
| Empreinte après import identique | | | |
| Multisite basculé, HTTPS vérifié | | | |
| Vérifications 1 à 5 du §6 | | | |
| Réouverture annoncée aux convives | | | |
| Purge des commandes planifiée | | | |
| `ANCIENNE_DATABASE_URL` retirée (base temporaire supprimée), secrets changés | | | |
| Purge des comptes planifiée (J + 7) | | | |

## 10. Répétition locale

La procédure a été répétée en local le 19 décembre 2026 (journal de passation, F6.6), sur la copie de la base de production du 8 décembre 2026 (`dump/`, jamais versionnée, chargée dans `jadica_ancienne`), dans le conteneur jetable du §7 de `docs/deploiement.md` :

- déploiement de production par `bin/deployer` sur une base vide (23 s, 12 migrations), `APP_ENV=prod`, debug désactivé ;
- import en 1,8 s : comptages du §5, lues = importées + ignorées pour chaque table, six repas en double tous passés ; empreinte de l'ancienne base identique avant et après ;
- source B du §5 : sauvegarde `mysqldump` de `jadica_ancienne` rechargée dans une autre base, empreintes (seconde colonne de `CHECKSUM TABLE`) identiques ;
- simulations des purges : 89 commandes supprimées, 294 comptes avertis, aucun supprimé ;
- anciennes adresses redirigées (301), page inexistante en 404 ; tableau de bord, liste des commandes et synthèse de production affichés sur les données importées (administrateur temporaire, supprimé ensuite) ;
- fermeture devant une copie factice d'ancien dossier, avec les commandes du §3 : 503 et page de maintenance sur toute adresse (`Retry-After` et `Cache-Control` quand `mod_headers` est actif, comme chez OVH), page lisible sur mobile, en thème clair et sombre ; réouverture avec les commandes du §7 : l'ancien dossier retrouve exactement ses fichiers.

Seul écart propre au conteneur : `.env.local` (droits 600) doit appartenir à l'utilisateur d'Apache ; chez OVH, PHP tourne sous l'utilisateur du compte, propriétaire du fichier.

Restent à faire sur le serveur, par le responsable du projet : la recette (§1), puis la bascule (§2 à 8). Une fois la répétition en recette faite, cocher le premier critère de F6.6 ; une fois la bascule réussie, le second, et passer F6.6 à ✅.
