# Official WordPress image: WordPress core and the PHP extensions required by
# WordPress/WooCommerce are already included.
FROM wordpress:php8.5-fpm

ARG LOCAL_UID=1000
ARG LOCAL_GID=1000

# Composer and WP-CLI live in the same container as php-fpm. The cache
# directories are writable by www-data.
ENV COMPOSER_HOME=/var/www/.composer \
    WP_CLI_CACHE_DIR=/tmp/wp-cli-cache

# `wp db ...` needs the MySQL client binaries; the official WordPress image
# does not include them.
RUN set -xe \
    && apt-get update \
    && apt-get install -y --no-install-recommends default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

# Xdebug is the only PHP extension added to the official image.
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN set -xe \
    && install-php-extensions xdebug \
    \
    # WP-CLI
    && curl -fsSL \
        https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar \
        --output /usr/local/bin/wp \
    && chmod 755 /usr/local/bin/wp \
    && wp --allow-root --version >/dev/null 2>&1 \
    \
    # Run php-fpm and CLI tools as the host user. The official entrypoint
    # copies WordPress with --owner www-data, so the volume gets the same UID.
    && groupmod -o -g "${LOCAL_GID}" www-data \
    && usermod -o -u "${LOCAL_UID}" -g "${LOCAL_GID}" www-data \
    && mkdir -p "${COMPOSER_HOME}" \
    && chown -R www-data:www-data "${COMPOSER_HOME}" \
    \
    # php-fpm cannot setuid when it runs as www-data already.
    && sed -i '/^user = /d; /^group = /d' /usr/local/etc/php-fpm.d/www.conf
