#!/bin/sh
# Starts php-fpm. The container working directory is the plugin, so
# `docker compose exec php composer ...` and `... php vendor/bin/phpstan` work
# without extra -w flags.
set -eu

WP_DIR=/var/www/html
PLUGIN_DIR="$WP_DIR/wp-content/plugins/calcurates-for-woocommerce"

cd "$WP_DIR"

# init has already prepared the volume. This is a no-op on normal starts and
# keeps `docker compose up php` safe if the volume was recreated.
/usr/local/bin/docker-ensure-installed.sh true

cd "$PLUGIN_DIR"
exec php-fpm
