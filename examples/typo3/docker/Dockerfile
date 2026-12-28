FROM php:8.5-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip mariadb-client libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev graphicsmagick \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" gd intl mysqli pdo_mysql zip \
 && a2enmod rewrite headers

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY php.ini /usr/local/etc/php/conf.d/typo3.ini
COPY apache.conf /etc/apache2/sites-available/000-default.conf
COPY entrypoint.sh /usr/local/bin/typo3-entrypoint

ENTRYPOINT ["typo3-entrypoint"]
CMD ["apache2-foreground"]
