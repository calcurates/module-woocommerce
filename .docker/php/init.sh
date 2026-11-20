#!/bin/sh
# One-shot preparation, runs as root before php-fpm starts.
set -eu

WP_DIR=/var/www/html
PLUGIN_DIR="$WP_DIR/wp-content/plugins/calcurates-for-woocommerce"

cd "$WP_DIR"

# The official image entrypoint has a dedicated "ensure installed" mode: it
# copies WordPress core and creates wp-config.php, then exits via `exec true`.
/usr/local/bin/docker-ensure-installed.sh true

# Dependencies and the site itself are installed as the same user that
# php-fpm runs as.
exec runuser -u www-data -- sh "$PLUGIN_DIR/.docker/php/install.sh"
