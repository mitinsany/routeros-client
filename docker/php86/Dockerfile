FROM php:8.6-cli

# PHPUnit needs mbstring; it is not a runtime dependency of the library.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev \
    && docker-php-ext-install -j"$(nproc)" mbstring \
    && rm -rf /var/lib/apt/lists/*
