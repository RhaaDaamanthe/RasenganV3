FROM php:8.4-cli

# pdo_mysql pour la base, gd (webp + freetype) pour l'éditeur de cartes, zip pour composer
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql gd zip \
 && printf "upload_max_filesize=20M\npost_max_size=25M\nmemory_limit=512M\n" > /usr/local/etc/php/conf.d/app.ini
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app
