# Image de développement : même serveur web (Apache) et même version de PHP qu'en production chez OVH.
FROM php:8.4-apache

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends acl git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions intl pdo_mysql zip gd exif opcache xdebug \
    && a2enmod rewrite

# La racine du site est le dossier public/, comme sur l'hébergement OVH.
ENV APACHE_DOCUMENT_ROOT=/var/www/app/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf \
    && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf

COPY php.ini /usr/local/etc/php/conf.d/zz-jadica.ini

WORKDIR /var/www/app

# Prépare les volumes vendor/ et var/ avant de lancer Apache (voir compose.yaml).
COPY entrypoint.sh /usr/local/bin/entrypoint-jadica
RUN chmod +x /usr/local/bin/entrypoint-jadica
ENTRYPOINT ["entrypoint-jadica"]
CMD ["apache2-foreground"]
