FROM php:8.0-apache

# curl, mbstring and pdo_sqlite are compiled into the official image; pdo_mysql is not.
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers \
    && a2dismod -f deflate \
    && mkdir -p /data && chown www-data:www-data /data

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini

WORKDIR /var/www/app
COPY bootstrap.php ./
COPY public ./public
COPY prompts ./prompts
COPY src ./src

ENV APP_DATA_DIR=/data
VOLUME ["/data"]
