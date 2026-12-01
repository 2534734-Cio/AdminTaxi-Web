# Admin Taxi (app web PHP) para Railway
# PHP 8.4 + Apache + driver ODBC 18 de Microsoft + extensiones sqlsrv / pdo_sqlsrv
FROM php:8.4-apache-bookworm

ENV ACCEPT_EULA=Y \
    DEBIAN_FRONTEND=noninteractive

# 1) Driver ODBC de Microsoft y extensiones de PHP para SQL Server
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        $PHPIZE_DEPS curl gnupg2 ca-certificates apt-transport-https unixodbc-dev unzip git \
    && curl -sSL https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg \
    && curl -sSL https://packages.microsoft.com/config/debian/12/prod.list -o /etc/apt/sources.list.d/mssql-release.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends msodbcsql18 \
    && pecl install sqlsrv pdo_sqlsrv \
    && docker-php-ext-enable sqlsrv pdo_sqlsrv \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

# 2) Configuracion de PHP para produccion (no muestra errores en pantalla) y de Apache
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

# 3) Dependencias de PHP (PHPMailer y Dompdf) con Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --optimize-autoloader

# 4) Codigo de la aplicacion
COPY . /var/www/html/
COPY docker/seguridad.conf /etc/apache2/conf-available/seguridad.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN a2enconf seguridad \
    && sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh \
    && chown -R www-data:www-data /var/www/html/vendor/dompdf

CMD ["entrypoint.sh"]
