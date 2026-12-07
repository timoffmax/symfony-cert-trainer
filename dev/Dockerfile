# Dev image for compose.yaml: the official FrankenPHP 1.14.1 image with PHP 8.6.0, plus make, the zip
# extension that Composer needs to unpack the packages, and mbstring for PHPUnit.
FROM dunglas/frankenphp:1.14.1-php8.6.0

RUN install-php-extensions zip mbstring \
    && apt-get update \
    && apt-get install -y --no-install-recommends make \
    && rm -rf /var/lib/apt/lists/*
