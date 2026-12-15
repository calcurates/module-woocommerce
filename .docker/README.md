# Local development with Docker

Run from the repository root; Compose reads `.env`.

## First run

```bash
# once per machine: shared network with the other Calcurates projects
docker network create calcurates-dev

cp .env.example .env
docker compose up -d --build
```

`init` prepares WordPress in the `wordpress_data` volume, installs Composer
dependencies and activates WooCommerce, WP Mail Logging and the module.

- Storefront: `$WP_URL`
- Admin: `$WP_URL/wp-admin/` (credentials from `.env`)

WordPress lives in `wordpress_data`; the repository is mounted at
`wp-content/plugins/calcurates-for-woocommerce`.

## Commands

All tools live in the `php` container:

```bash
docker compose exec -T php wp db export - > /tmp/calcurates.sql
docker compose exec php composer install
docker compose exec php php vendor/bin/php-cs-fixer fix
docker compose exec php php -d memory_limit=-1 vendor/bin/phpstan
docker compose exec php tail -f /var/www/html/wp-content/debug.log
```

It runs as `LOCAL_UID:LOCAL_GID`, so generated files belong to the host user.

## WordPress update & scheduled actions

```bash
docker compose pull --ignore-buildable
docker compose up -d --build --remove-orphans --wait

docker compose exec -T php wp core update
docker compose exec -T php wp core update-db

# local Docker: WP-Cron loopback doesn't work, run scheduled actions manually
docker compose exec -T php wp action-scheduler run
```

## Local integration

`calcurates-dev` is shared with the Calcurates backend when it runs from
`docker-compose.dev.yml`.

- From `php`, the local backend is `http://calcurates-angie`.
- From the backend, this site is `http://woocommerce-angie`.
- WordPress blocks requests to private addresses. `.docker/php/mu-plugins/allow-local-hosts.php` is mounted as `wp-content/mu-plugins/` and allows them when `WP_ENVIRONMENT_TYPE` is `local`.

For the external Calcurates API, set its public URL in WooCommerce instead.

## Reset

```bash
# removes MySQL and WordPress data
docker compose down -v
docker compose up -d --build
```

## Notes

- `WP_URL` is the local site URL and must match `WEBSERVER_PORT`.
- Xdebug: set `XDEBUG_MODE=debug` and `XDEBUG_PORT=9003` in `.env`. It connects to `host.docker.internal`.
- `WP_ADMIN_*` is used only by the first install.
