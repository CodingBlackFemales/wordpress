<?php
defined('ABSPATH') || exit; // phpcs:ignore PublishPressStandards.Security.RequireDirectAccessGuard.WrongPosition -- The use declarations below are compile-time imports.

use PublishPress\WordPressLicenseScreen\LicenseActions;
use PublishPress\WordPressLicenseScreen\LicenseBox;
use PublishPress\WordPressLicenseScreen\LicenseKey;
use PublishPress\WordPressLicenseScreen\LicenseStore;

/**
 * Connects Settings > License to the shared PublishPress license screen.
 *
 * The key and status stay in the edd_key option, which is stored as a site option.
 */
class RevisionaryProLicenseScreen
{
    const PLUGIN_SLUG = 'revisionary-pro';

    const OPTION_NAME = 'rvy_edd_key';

    /**
     * Runs on admin_init before LicenseActions dispatches the posted action.
     */
    public static function register()
    {
        require_once(REVISIONARY_PRO_ABSPATH . '/includes-pro/library/Factory.php');
        $container = \PublishPress\Revisions\Factory::get_container();

        LicenseStore::register([
            'plugin_slug' => self::PLUGIN_SLUG,
            'option_name' => self::OPTION_NAME,
            'key_field' => 'license_key',
            'status_field' => 'license_status',
            'license_manager' => $container['edd_container']['license_manager'],
            'item_id' => REVISIONARY_EDD_ITEM_ID,
        ]);

        add_action(LicenseActions::ACTIVATE, [self::class, 'activateLicense']);
    }

    /**
     * @param string $slug
     */
    public static function activateLicense($slug)
    {
        if ($slug !== self::PLUGIN_SLUG) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- LicenseActions checks the nonce before this action.
        $submitted = isset($_POST['edd_key']) ? sanitize_text_field(wp_unslash($_POST['edd_key'])) : '';

        $opt_val = (array) revisionary()->getOption('edd_key');
        $stored_key = isset($opt_val['license_key']) ? (string) $opt_val['license_key'] : '';

        if (! (new LicenseBox())->acceptsSubmittedKey($stored_key)) {
            return;
        }

        require_once(REVISIONARY_PRO_ABSPATH . '/includes-pro/library/Factory.php');
        $container = \PublishPress\Revisions\Factory::get_container();

        $result = (new LicenseKey())->applySubmittedKey(
            $container['edd_container']['license_manager'],
            $stored_key,
            $submitted,
            REVISIONARY_EDD_ITEM_ID
        );

        $opt_val['license_key'] = $result['key'];

        if ($result['status'] !== null) {
            $opt_val['license_status'] = $result['status'];
        }

        revisionary()->updateOption('edd_key', $opt_val);
    }
}
