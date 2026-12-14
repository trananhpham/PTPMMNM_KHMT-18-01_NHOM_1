FROM php:8.3-cli

RUN apt-get update && apt-get install -y --no-install-recommends \
    libcurl4-openssl-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libwebp-dev \
    libfreetype6-dev \
    libpq-dev \
    libzip-dev \
    libonig-dev \
    libsqlite3-dev \
    curl \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pdo pdo_mysql pdo_pgsql pdo_sqlite gd curl mbstring fileinfo zip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . /var/www/html

RUN mkdir -p php-app/public/storage/uploads/originals php-app/public/storage/uploads/thumbs \
    && chmod -R 775 php-app/public/storage

EXPOSE 8080

CMD ["sh", "-c", "php database/seed.php && php -S 0.0.0.0:8080 -t php-app/public php-app/public/index.php"]
