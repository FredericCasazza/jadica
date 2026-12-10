#!/bin/sh
# Prépare les volumes vendor/ et var/, qui ne passent pas par le partage de fichiers Windows (voir compose.yaml).
set -e

mkdir -p var
# Apache (www-data) et la console (root) écrivent tous deux dans var/ : droits par ACL, hérités par les nouveaux fichiers.
setfacl -R -m u:www-data:rwX -m d:u:www-data:rwX var

# Photos des fiches plats (F3.4) : envoyées par Apache dans public/medias/ (hors de git). Le partage de fichiers
# Windows ne gère pas les ACL : le dossier est ouvert en écriture à tous (poste de développement seulement).
mkdir -p public/medias/plats
chmod -R a+rwX public/medias

# Au premier démarrage, le volume vendor/ est vide.
if [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction --no-progress
fi

exec docker-php-entrypoint "$@"
