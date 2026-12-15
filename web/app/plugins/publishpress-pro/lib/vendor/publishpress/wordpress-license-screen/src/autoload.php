<?php

if (! function_exists('publishpress_wordpress_license_screen_register_autoload')) {
    function publishpress_wordpress_license_screen_register_autoload()
    {
        spl_autoload_register(static function ($class) {
            $prefix = 'PublishPress\\WordPressLicenseScreen\\';

            if (strpos($class, $prefix) !== 0) {
                return;
            }

            $relative = substr($class, strlen($prefix));
            $path = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';

            if (is_file($path)) {
                require_once $path;
            }
        });
    }
}

publishpress_wordpress_license_screen_register_autoload();

if (! defined('PUBLISHPRESS_LICENSE_SCREEN_TEXT_DOMAIN_LOADED')) {
    define('PUBLISHPRESS_LICENSE_SCREEN_TEXT_DOMAIN_LOADED', true);

    if (function_exists('determine_locale') && function_exists('load_textdomain')) {
        $publishpressLicenseScreenMo = dirname(__DIR__) . '/languages/publishpress-wordpress-license-screen-' . determine_locale() . '.mo';
        load_textdomain('publishpress-wordpress-license-screen', $publishpressLicenseScreenMo);
    }
}

require_once __DIR__ . '/bootstrap.php';
