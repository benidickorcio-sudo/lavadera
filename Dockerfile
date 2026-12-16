FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev \
    && docker-php-ext-install mysqli mbstring \
    && a2enmod headers rewrite \
    && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && printf '%s\n' 'RewriteEngine On' 'RewriteRule ^/?$ /client/ [R=302,L]' \
        > /etc/apache2/conf-available/lavadera-root.conf \
    && a2enconf lavadera-root \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# Only copy the two web portals; database dumps and device firmware stay out
# of the Apache document root and the resulting image.
COPY client/ ./client/
COPY admin/ ./admin/

EXPOSE 80
