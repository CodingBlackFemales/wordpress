<?php
/**
 * Settings > License screen backed by the shared PublishPress license screen library.
 */

namespace PublishPress\Permissions;

use PublishPress\WordPressLicenseScreen\LicenseActions;
use PublishPress\WordPressLicenseScreen\LicenseBox;
use PublishPress\WordPressLicenseScreen\LicenseKey;
use PublishPress\WordPressLicenseScreen\LicenseStore;

\defined('ABSPATH') || exit;

class LicenseScreen
{
    const PLUGIN_SLUG = 'publishpress-permissions-pro';

    /** Presspermit option basename that holds the license array (license_key, license_status, expire_date). */
    const OPTION_BASENAME = 'edd_key';

    /** Stored option row that LicenseStore resets. */
    const OPTION_NAME = 'presspermit_edd_key';

    const INPUT_NAME = 'edd_key[license_key]';

    const INPUT_ID = 'edd_key';

    public static function register()
    {
        // Priority 1 runs before LicenseActions::onAdminInit (priority 10), so a reset finds the store.
        add_action('admin_init', [self::class, 'registerStore'], 1);
        add_action(LicenseActions::ACTIVATE, [self::class, 'activateLicense']);
        add_filter('presspermit_custom_sanitize_setting', [self::class, 'saveSubmittedKey'], 10, 4);
    }

    public static function registerStore()
    {
        $licenseManager = self::licenseManager();

        if (! $licenseManager) {
            return;
        }

        LicenseStore::register([
            'plugin_slug'     => self::PLUGIN_SLUG,
            'option_name'     => self::OPTION_NAME,
            'key_field'       => 'license_key',
            'status_field'    => 'license_status',
            'license_manager' => $licenseManager,
            'item_id'         => PRESSPERMIT_EDD_ITEM_ID,
        ]);
    }

    /**
     * Markup for the License Key row in Settings > License.
     *
     * @return string
     */
    public static function renderBox()
    {
        $storedKey = self::storedKey();

        return (new LicenseBox())->render([
            'stored_key'    => $storedKey,
            'display_value' => (new LicenseKey())->maskedLicenseKey($storedKey),
            'input_name'    => self::INPUT_NAME,
            'input_id'      => self::INPUT_ID,
            'plugin_slug'   => self::PLUGIN_SLUG,
            'status'        => self::storedStatus(),
        ]);
    }

    /**
     * Activate button. LicenseActions has already checked the nonce.
     *
     * @param string $slug
     */
    public static function activateLicense($slug)
    {
        if ($slug !== self::PLUGIN_SLUG) {
            return;
        }

        $licenseManager = self::licenseManager();

        if (! $licenseManager) {
            return;
        }

        $submitted = self::submittedKey();
        $storedKey = self::storedKey();

        $result = (new LicenseKey())->applySubmittedKey(
            $licenseManager,
            $storedKey,
            $submitted === null ? '' : $submitted,
            PRESSPERMIT_EDD_ITEM_ID
        );

        self::save($result, $storedKey);
    }

    /**
     * Settings save for the edd_key option. Always returns true, so the core does not write the posted array.
     *
     * @param bool   $handled
     * @param string $optionBasename
     * @param string $defaultPrefix
     * @param array  $args
     * @return bool
     */
    public static function saveSubmittedKey($handled, $optionBasename, $defaultPrefix = '', $args = [])
    {
        if ($optionBasename !== self::OPTION_BASENAME) {
            return $handled;
        }

        $submitted = self::submittedKey();

        if ($submitted === null) {
            return true;
        }

        $storedKey = self::storedKey();

        // A site with no stored key cannot save a new key. It uses the Hub installer.
        if (! (new LicenseBox())->acceptsSubmittedKey($storedKey)) {
            return true;
        }

        $licenseManager = self::licenseManager();

        if (! $licenseManager) {
            return true;
        }

        // Revalidate the stored key when it is not valid yet.
        $revalidateStored = $storedKey !== '' && self::storedStatus() !== 'valid';

        $result = (new LicenseKey())->applySubmittedKey(
            $licenseManager,
            $storedKey,
            $submitted,
            PRESSPERMIT_EDD_ITEM_ID,
            $revalidateStored
        );

        self::save($result, $storedKey);

        return true;
    }

    /**
     * @return object|null EDD license manager, or null when the EDD services are unavailable.
     */
    private static function licenseManager()
    {
        require_once(PRESSPERMIT_PRO_ABSPATH . '/includes-pro/library/Factory.php');

        $container = \PublishPress\Permissions\Factory::get_container();
        $eddContainer = $container['edd_container'];

        return $eddContainer ? $eddContainer['license_manager'] : null;
    }

    /**
     * @return string|null Posted key (sanitized), or null when the field was not posted.
     */
    private static function submittedKey()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The settings save and LicenseActions check the nonce.
        if (! isset($_POST[self::OPTION_BASENAME]) || ! is_array($_POST[self::OPTION_BASENAME])) {
            return null;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The settings save and LicenseActions check the nonce.
        $posted = wp_unslash($_POST[self::OPTION_BASENAME]);

        return isset($posted['license_key']) ? sanitize_text_field($posted['license_key']) : '';
    }

    /**
     * @param array  $result    Keys: key, status.
     * @param string $storedKey Key before the change.
     */
    private static function save(array $result, $storedKey)
    {
        $options = (array) presspermit()->getOption(self::OPTION_BASENAME);

        if ($result['key'] !== $storedKey) {
            unset($options['expire_date']);
        }

        $options['license_key'] = $result['key'];

        if ($result['status'] !== null) {
            $options['license_status'] = $result['status'];
        }

        presspermit()->updateOption(self::OPTION_BASENAME, $options);
    }

    /**
     * @return string
     */
    private static function storedKey()
    {
        $options = (array) presspermit()->getOption(self::OPTION_BASENAME);

        return isset($options['license_key']) ? (string) $options['license_key'] : '';
    }

    /**
     * Raw status code from the license server. An empty string means no status yet.
     *
     * @return string
     */
    private static function storedStatus()
    {
        $options = (array) presspermit()->getOption(self::OPTION_BASENAME);

        return isset($options['license_status']) ? (string) $options['license_status'] : '';
    }
}
