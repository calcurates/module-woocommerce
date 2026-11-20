### Calcurates WooCommerce module

Calcurates shipping integration for WooCommerce: real-time carrier rates and shipping methods at checkout.

#### Requirements
- PHP >= 7.4
- MySQL >= 8.0
- WordPress >= 5.3
- WooCommerce >= 4.3

#### Docker setup (development only)

```bash
# once per machine: shared network with the other Calcurates projects
docker network create calcurates-dev

cp .env.example .env
docker compose up -d --build
```

The first start installs WordPress, Composer dependencies, WooCommerce, WP Mail Logging and activates the module. URLs, credentials and helper commands: [.docker/README.md](.docker/README.md).

#### Configure
- Admin: http://localhost/wp-admin/ (credentials from `.env`)
- Shipping: WooCommerce → Settings → Shipping → add a zone with the Calcurates method
- API: WooCommerce → Settings → Shipping → Calcurates; set the API URL and key. For the local backend on `calcurates-dev`, use `http://calcurates-angie`; otherwise use the external URL
- Checkout: add products, go to the shop/cart/checkout; email log: http://localhost/wp-admin/tools.php?page=wpml_plugin_log

#### Dev tools

```bash
docker compose exec php php vendor/bin/php-cs-fixer fix
docker compose exec php php -d memory_limit=-1 vendor/bin/phpstan
docker compose exec -T php wp db export - > /tmp/calcurates.sql
```
