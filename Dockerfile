# SecurePC - image ứng dụng Laravel 13 trên PHP 8.4 FPM (chạy non-root).
# Ghim digest sau khi xác minh (chưa xác minh được digest trong môi trường này):
#   docker buildx imagetools inspect php:8.4.28-fpm-bookworm
#   rồi thêm @sha256:<digest> vào dòng FROM.
FROM php:8.4.28-fpm-bookworm

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1 \
    COMPOSER_HOME=/tmp/composer

# Driver Microsoft ODBC 18 (msodbcsql18) + extension sqlsrv/pdo_sqlsrv (pin theo msphpsql 5.13.0, hỗ trợ PHP 8.4)
RUN apt-get update \
 && apt-get install -y --no-install-recommends ca-certificates curl gnupg unixodbc-dev libicu-dev libzip-dev \
      libwebp-dev libjpeg62-turbo-dev libpng-dev libfreetype-dev \
 && curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg \
 && curl -fsSL https://packages.microsoft.com/config/debian/12/prod.list \
      -o /etc/apt/sources.list.d/mssql-release.list \
 && sed -i 's#\[arch=amd64,arm64,armhf\] #[arch=amd64,arm64,armhf signed-by=/usr/share/keyrings/microsoft-prod.gpg] #' /etc/apt/sources.list.d/mssql-release.list \
 && apt-get update \
 && ACCEPT_EULA=Y apt-get install -y --no-install-recommends msodbcsql18 \
 && apt-get install -y --no-install-recommends $PHPIZE_DEPS \
 && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" gd intl zip opcache \
 && pecl install sqlsrv-5.13.0 pdo_sqlsrv-5.13.0 \
 && docker-php-ext-enable sqlsrv pdo_sqlsrv \
 && apt-get purge -y --auto-remove $PHPIZE_DEPS gnupg curl \
 && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2.8 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www

# Lớp cache: cài phụ thuộc trước, mã nguồn copy sau.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress \
 && composer audit --no-dev

COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative \
 && php artisan package:discover --ansi \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs \
      bootstrap/cache public/uploads \
 && chown -R www-data:www-data storage bootstrap/cache public/uploads \
 && chmod -R u=rwX,go=rX storage bootstrap/cache public/uploads \
 && rm -rf /tmp/composer

COPY deploy/php/php.ini /usr/local/etc/php/conf.d/zz-securepc.ini
COPY deploy/php/php-fpm.conf /usr/local/etc/php-fpm.conf
COPY deploy/php/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY deploy/php/app-entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod 0755 /usr/local/bin/app-entrypoint

USER www-data
EXPOSE 9000

ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm", "-F"]
