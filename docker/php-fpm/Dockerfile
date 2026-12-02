ARG PHP_IMAGE_TAG=8.5-fpm-alpine
FROM php:${PHP_IMAGE_TAG}

LABEL org.opencontainers.image.source="https://github.com/cakephp/cakephp"

RUN set -eux; \
    apk upgrade --no-cache; \
    apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        freetype-dev \
        gettext-dev \
        gmp-dev \
        icu-dev \
        libjpeg-turbo-dev \
        linux-headers \
        libpng-dev \
        libwebp-dev \
        libxml2-dev \
        libxslt-dev \
        libzip-dev \
        postgresql-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp; \
    docker-php-ext-install -j "$(nproc)" \
        bcmath exif gd gettext gmp intl mysqli pcntl \
        pdo_mysql pdo_pgsql pgsql soap sockets xsl zip; \
    runDeps="$( \
        scanelf --needed --nobanner --format '%n#p' --recursive /usr/local/lib/php/extensions \
            | tr ',' '\n' \
            | sort -u \
            | awk 'system("[ -e /usr/local/lib/" $1 " ]") == 0 { next } { print "so:" $1 }' \
    )"; \
    apk add --no-cache --virtual .php-ext-rundeps $runDeps; \
    apk del .build-deps; \
    php -r 'foreach (["bcmath", "exif", "gd", "gettext", "gmp", "intl", "mysqli", "pcntl", "pdo_mysql", "pdo_pgsql", "pdo_sqlite", "pgsql", "soap", "sockets", "sqlite3", "xsl", "zip"] as $extension) { if (!extension_loaded($extension)) { fwrite(STDERR, "Missing PHP extension: $extension\n"); exit(1); } }'; \
    php-fpm -t

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
