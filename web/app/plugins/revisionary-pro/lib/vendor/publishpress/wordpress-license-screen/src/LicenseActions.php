<?php

namespace PublishPress\WordPressLicenseScreen;

/**
 * Fires reset and activate for one plugin slug.
 *
 * The plugin checks the slug, then changes its own license option.
 */
class LicenseActions
{
    public const RESET = 'publishpress_license_screen_reset';

    public const ACTIVATE = 'publishpress_license_screen_activate';

    public static function register()
    {
        if (! function_exists('add_action')) {
            return;
        }

        add_action('admin_init', [self::class, 'onAdminInit']);
    }

    public static function onAdminInit()
    {
        if (! isset($_POST['publishpress_license_screen_action'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce is checked below.
            return;
        }

        if (function_exists('current_user_can') && ! current_user_can('manage_options')) {
            return;
        }

        $nonce = isset($_POST['publishpress_license_screen_nonce'])
            ? (string) $_POST['publishpress_license_screen_nonce']
            : '';

        if (function_exists('wp_verify_nonce') && ! wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)), 'publishpress_license_screen')) {
            return;
        }

        $request = function_exists('wp_unslash') ? wp_unslash($_POST) : $_POST;
        self::dispatch(is_array($request) ? $request : []);
    }

    /**
     * @param array $request Posted fields. The nonce is already checked.
     */
    public static function dispatch(array $request)
    {
        if (! function_exists('do_action')) {
            return;
        }

        $action = isset($request['publishpress_license_screen_action'])
            ? (string) $request['publishpress_license_screen_action']
            : '';
        $slug = self::pluginSlug(
            isset($request['publishpress_license_screen_plugin'])
                ? (string) $request['publishpress_license_screen_plugin']
                : ''
        );

        if ($slug === '') {
            return;
        }

        if ($action === 'reset') {
            LicenseStore::reset($slug);
            do_action(self::RESET, $slug);
        }

        if ($action === 'activate') {
            do_action(self::ACTIVATE, $slug);
        }
    }

    /**
     * @param string $value
     */
    private static function pluginSlug($value)
    {
        $value = strtolower($value);

        if (function_exists('sanitize_key')) {
            return sanitize_key($value);
        }

        return preg_replace('/[^a-z0-9_\-]/', '', $value);
    }
}
