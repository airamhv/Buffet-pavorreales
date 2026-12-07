FROM php:8.3-apache-bookworm
ENV CI_ENVIRONMENT=production PORT=8080
RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libonig-dev unzip \
    && docker-php-ext-install intl mbstring mysqli \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize \
    && mkdir -p writable/cache writable/logs writable/session writable/uploads \
    && chown -R www-data:www-data writable
COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
RUN chmod +x deploy/start.sh
CMD ["sh", "deploy/start.sh"]
