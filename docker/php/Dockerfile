# syntax=docker/dockerfile:1

# Image PHP 8.3 partagée par les 5 services Laravel (contexte de build = services/<service>).
# Construction en deux étapes : dépendances Composer puis runtime minimal.

# ---------------------------------------------------------------------------
# 1. Dépendances Composer (mise en cache tant que composer.json/lock ne changent pas)
# ---------------------------------------------------------------------------
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./

# Par défaut on installe aussi les dépendances de développement : cette pile est
# une pile de développement local (tests, Pint). En production, passer
# COMPOSER_INSTALL_FLAGS="--no-dev --prefer-dist --no-interaction --no-scripts --no-autoloader".
# --ignore-platform-req=ext-sockets : l'image composer:2 de cette étape de build
# n'a pas l'extension sockets, alors que l'image runtime l'installe explicitement
# (php-amqplib en a besoin à l'exécution, pas à la résolution des dépendances).
ARG COMPOSER_INSTALL_FLAGS="--prefer-dist --no-interaction --no-scripts --no-autoloader --ignore-platform-req=ext-sockets"
RUN composer install ${COMPOSER_INSTALL_FLAGS}

COPY . .

RUN composer dump-autoload --optimize --no-scripts

# ---------------------------------------------------------------------------
# 2. Runtime PHP-FPM/CLI 8.3
# ---------------------------------------------------------------------------
FROM php:8.3-cli-bookworm AS runtime

# pdo_mysql : MySQL ; bcmath : montants/quantités ; sockets : RabbitMQ ; pcntl : workers
RUN apt-get update \
    && apt-get install -y --no-install-recommends curl unzip \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath sockets pcntl \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

# Composer disponible dans le conteneur (commandes de développement, diagnostic).
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Configuration PHP adaptée au conteneur
RUN { \
        echo 'memory_limit=256M'; \
        echo 'upload_max_filesize=20M'; \
        echo 'post_max_size=20M'; \
        echo 'expose_php=Off'; \
        echo 'date.timezone=Africa/Casablanca'; \
    } > /usr/local/etc/php/conf.d/souk.ini

WORKDIR /var/www/html

COPY --from=vendor --chown=www-data:www-data /app /var/www/html

# Fichier .env de secours pour les commandes artisan (tests, tinker) lancées dans
# le conteneur. Les variables fournies par Compose restent prioritaires : dotenv
# ne remplace jamais une variable d'environnement déjà définie.
RUN cp .env.example .env

RUN mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

EXPOSE 8000

# --no-reload est indispensable : sans lui, Laravel n'hérite au serveur PHP que
# d'une liste restreinte de variables, et les APP_KEY/DB_* fournies par Compose
# seraient remplacées par les valeurs de .env (vides ou locales) au runtime.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]
