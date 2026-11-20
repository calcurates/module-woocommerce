<?php

declare(strict_types=1);

/**
 * Plugin Name:       Calcurates for WooCommerce
 * Plugin URI:        https://github.com/calcurates/module-woocommerce
 * Description:       Connect your WooCommerce with Calcurates. Take full control of your shipping displayed at the checkout.
 * Version:           1.6.21
 * Requires at least: 5.3
 * Requires PHP:      7.4
 * Author:            Calcurates s.r.o.
 * Author URI:        https://calcurates.com
 * Text Domain:       wc-calcurates
 */

namespace Calcurates;

// Stop direct HTTP access.
if (!\defined('ABSPATH')) {
    exit;
}

if (!\defined('CALCURATES_PLUGIN_FILE')) {
    \define('CALCURATES_PLUGIN_FILE', __FILE__);
}

/**
 * Composer autoload.
 */
require_once plugin_dir_path(__FILE__).'vendor/autoload.php';

/*
 * Register activation hook
 */
register_activation_hook(__FILE__, [__NAMESPACE__.'\Activator', 'activate']);

(new WCCalcurates())->run();
