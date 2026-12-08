#!/bin/sh
# Prépare les volumes vendor/ et var/, qui ne passent pas par le partage de fichiers Windows (voir compose.yaml).
set -e

mkdir -p var
# Apache (www-data) et la console (root) écrivent tous deux dans var/ : droits par ACL, hérités par les nouveaux fichiers.
setfacl -R -m u:www-data:rwX -m d:u:www-data:rwX var

# Au premier démarrage, le volume vendor/ est vide.
if [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction --no-progress
fi

exec docker-php-entrypoint "$@"
