<?php

namespace PublishPress\WordPressLicenseScreen;

if (! function_exists('publishpress_license_screen_register_hub_installer')) {
    /**
     * Register the Hub installer once, even when several plugins load this library.
     */
    function publishpress_license_screen_register_hub_installer()
    {
        HubInstaller::register();
        LicenseActions::register();
    }
}

if (function_exists('add_action')) {
    add_action('plugins_loaded', __NAMESPACE__ . '\\publishpress_license_screen_register_hub_installer');
}
