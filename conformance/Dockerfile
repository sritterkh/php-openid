FROM composer:2 AS composer

FROM php:8.4-cli
COPY --from=composer /usr/bin/composer /usr/bin/composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libgmp-dev socat openssl \
    && docker-php-ext-install gmp \
    && rm -rf /var/lib/apt/lists/*
# TLS endpoint "https://rp" for request objects passed by reference (the suite fetches them; self-signed is enough).
RUN openssl req -x509 -newkey rsa:2048 -nodes -days 3650 -subj "/CN=rp" -addext "subjectAltName=DNS:rp" \
    -keyout /etc/ssl/private/rp.key -out /etc/ssl/certs/rp.crt \
    && cat /etc/ssl/private/rp.key /etc/ssl/certs/rp.crt > /etc/ssl/private/rp.pem
WORKDIR /app/conformance
