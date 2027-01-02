# Vertragsverwaltung – ein Image für Webanwendung, Hintergrunddienst und Datenbankeinrichtung.
# Läuft als www-data auf Port 8080 mit schreibgeschütztem Dateisystem (siehe docker-compose.yml).

FROM node:24-alpine AS oberflaeche
WORKDIR /build
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-fund --no-audit
COPY vite.config.js ./
COPY resources ./resources
COPY lang ./lang
RUN npm run build

FROM composer:2 AS vendor
WORKDIR /build
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --ignore-platform-req=ext-*
COPY . .
RUN composer dump-autoload --no-dev --no-scripts --optimize

FROM php:8.5-apache
# Erweiterungen bauen und danach alles entfernen, was nur zum Bauen nötig ist: Compiler, Kernel- und Entwicklerdateien.
# $PHPIZE_DEPS nennt die Bauwerkzeuge des Grundimages.
RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev libpq5 \
 && docker-php-ext-install pdo_pgsql pcntl \
 && apt-mark manual libpq5 \
 && apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false libpq-dev libc6-dev $PHPIZE_DEPS \
 && php -m | grep -q pdo_pgsql \
 && a2enmod rewrite headers \
 && a2dismod -f status autoindex negotiation \
 && a2disconf other-vhosts-access-log serve-cgi-bin localized-error-pages \
 && rm -rf /var/lib/apt/lists/* /etc/apache2/sites-enabled/* \
 && echo 'Listen 8080' > /etc/apache2/ports.conf
# Sicherheits-Updates der Debian-Pakete. deploy.sh übergibt das Datum, damit Docker diesen Schritt nicht aus dem Zwischenspeicher nimmt.
ARG PAKETSTAND=
RUN echo "Paketstand: ${PAKETSTAND:-unbekannt}" && apt-get update && apt-get upgrade -y && rm -rf /var/lib/apt/lists/*
# Laufzeitdateien nach /tmp (tmpfs), alles andere bleibt schreibgeschützt
ENV APACHE_RUN_DIR=/tmp/apache2 APACHE_LOCK_DIR=/tmp/apache2 APACHE_PID_FILE=/tmp/apache2/apache2.pid VIEW_COMPILED_PATH=/tmp/ansichten
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-vertragsverwaltung.ini
COPY docker/apache.conf /etc/apache2/sites-enabled/vertragsverwaltung.conf
COPY --chmod=755 docker/start.sh /usr/local/bin/start.sh
WORKDIR /var/www/app
COPY --from=vendor /build ./
COPY --from=oberflaeche /build/public/build ./public/build
RUN php artisan package:discover
USER www-data
EXPOSE 8080
ENTRYPOINT ["start.sh"]
CMD ["web"]
