<?php

declare(strict_types=1);

// Local dev reaches other containers by name, which resolves to a private IP.
// WordPress blocks such requests unless the host is marked as external.
add_filter('http_request_host_is_external', static function ($external) {
    return 'local' === \wp_get_environment_type() ? true : $external;
});
