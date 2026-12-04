FROM php:8.2-apache

# curl eklentisini kur (kod CURLOPT_* kullanıyor)
RUN apt-get update && apt-get install -y \
    libcurl4-openssl-dev \
    && docker-php-ext-install curl \
    && rm -rf /var/lib/apt/lists/*

# Apache'de .htaccess ve query string için rewrite aç
RUN a2enmod rewrite

# Uygulama dosyalarını kopyala
WORKDIR /var/www/html
COPY . /var/www/html/

# keys.json yazılabilir olsun
RUN touch /var/www/html/keys.json \
    && chown -R www-data:www-data /var/www/html \
    && chmod 664 /var/www/html/keys.json

EXPOSE 80
