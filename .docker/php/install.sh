#!/bin/sh
# Runs as www-data: installs Composer dependencies, WordPress and plugins.
set -eu

WP_DIR=/var/www/html
PLUGIN_DIR="$WP_DIR/wp-content/plugins/calcurates-for-woocommerce"

if [ -z "${WP_URL:-}" ]; then
    echo "WP_URL is not set" >&2
    exit 1
fi

# WP-CLI's own dependencies emit PHP 8.5 deprecations. The web container keeps
# WP_DEBUG on; the bootstrap does not need it.
export WORDPRESS_DEBUG=0

cd "$WP_DIR"

echo "Installing Composer dependencies..."
(cd "$PLUGIN_DIR" && composer install --no-interaction --no-progress)

if ! wp core is-installed 2>/dev/null; then
    echo "Installing WordPress..."
    wp core install \
        --url="$WP_URL" \
        --title="Calcurates" \
        --admin_user="${WP_ADMIN_USER:-admin}" \
        --admin_password="${WP_ADMIN_PASSWORD:-admin}" \
        --admin_email="${WP_ADMIN_EMAIL:-admin@example.com}" \
        --skip-email
fi

# WooCommerce has to be active before Calcurates: its activation hook
# requires WC_VERSION.
for plugin in woocommerce wp-mail-logging; do
    if ! wp plugin is-installed "$plugin"; then
        wp plugin install "$plugin"
    fi
    if ! wp plugin is-active "$plugin"; then
        wp plugin activate "$plugin" >/dev/null
    fi
done

if [ -f "$PLUGIN_DIR/vendor/autoload.php" ] && \
    ! wp plugin is-active calcurates-for-woocommerce; then
    wp plugin activate calcurates-for-woocommerce >/dev/null
fi

# New WooCommerce stores start in "coming soon" mode.
wp option update woocommerce_coming_soon no >/dev/null 2>&1 || true

# Angie routes everything through index.php, so .htaccess is not needed.
wp option update permalink_structure '/%postname%/' >/dev/null
wp rewrite flush >/dev/null

echo "WordPress is ready: $WP_URL"
