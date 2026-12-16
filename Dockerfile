FROM node:20-alpine AS assets

WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY tailwind.config.js ./
COPY app ./app
COPY public ./public
RUN npm run build

FROM php:8.3-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev libicu-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd intl opcache pdo_mysql zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV APACHE_DOCUMENT_ROOT=/var/www/wms/public \
    PHP_OPCACHE_ENABLE=1

RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

WORKDIR /var/www/wms
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-autoloader --no-interaction --prefer-dist --no-progress
COPY . .
COPY --from=assets /build/public/css/app.min.css /var/www/wms/public/css/app.min.css
RUN composer dump-autoload --no-dev --optimize
COPY docker/entrypoint.sh /usr/local/bin/wms-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/wms-entrypoint \
    && chmod +x /usr/local/bin/wms-entrypoint \
    && mkdir -p storage/framework/sessions storage/framework/cache storage/logs \
    && chown -R www-data:www-data storage

EXPOSE 80
ENTRYPOINT ["wms-entrypoint"]
CMD ["apache2-foreground"]
