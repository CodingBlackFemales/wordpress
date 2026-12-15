<?php

namespace PublishPress\WordPressLicenseScreen;

/**
 * Resets a plugin license when the plugin registers its option.
 *
 * The option stays intact. Only the key field and the status field change.
 */
class LicenseStore
{
    /**
     * @var array<string, array>
     */
    private static $plugins = [];

    /**
     * @param array $config {
     *     @type string $plugin_slug
     *     @type string $option_name
     *     @type string $key_field
     *     @type string $status_field
     *     @type object $license_manager
     *     @type int|string $item_id
     * }
     */
    public static function register(array $config)
    {
        $slug = isset($config['plugin_slug']) ? (string) $config['plugin_slug'] : '';

        if ($slug === '') {
            return;
        }

        self::$plugins[$slug] = $config;
    }

    /**
     * @param string $slug
     */
    public static function reset($slug)
    {
        if (! isset(self::$plugins[$slug]) || ! function_exists('get_option') || ! function_exists('update_option')) {
            return;
        }

        $config = self::$plugins[$slug];
        $optionName = isset($config['option_name']) ? (string) $config['option_name'] : '';
        $keyField = isset($config['key_field']) ? (string) $config['key_field'] : '';
        $statusField = isset($config['status_field']) ? (string) $config['status_field'] : '';

        if ($optionName === '' || $keyField === '' || $statusField === '') {
            return;
        }

        $options = get_option($optionName);

        if (! is_object($options)) {
            $options = (object) (is_array($options) ? $options : []);
        }

        $storedKey = isset($options->{$keyField}) ? (string) $options->{$keyField} : '';
        $result = (new LicenseKey())->clearStoredKey(
            $config['license_manager'],
            $storedKey,
            $config['item_id']
        );
        $options->{$keyField} = $result['key'];
        $options->{$statusField} = $result['status'];
        update_option($optionName, $options);
    }
}
