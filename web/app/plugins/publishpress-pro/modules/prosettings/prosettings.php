<?php

use Alledia\EDD_SL_Plugin_Updater;
use PublishPress\WordPressLicenseScreen\LicenseActions;
use PublishPress\WordPressLicenseScreen\LicenseBox;
use PublishPress\WordPressLicenseScreen\LicenseKey;
use PublishPressPro\Factory;
use WPPF2\Plugin\ServicesAbstract;

/**
 * @package     PublishPressPro
 * @author      PublishPress <help@publishpress.com>
 * @copyright   copyright (C) 2019 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.0
 */

/**
 * Class class PP_ProSettings extends Module
 *
 * @todo Refactor this module and all the modules system to use DI.
 */
#[\AllowDynamicProperties]
class PP_ProSettings extends PP_Module
{
    public const OPTIONS_GROUP_NAME = 'publishpress_prosettings_options';

    public const PLUGIN_SLUG = 'publishpress-pro';

    public const LICENSE_STATUS_VALID = 'valid';

    public const LICENSE_STATUS_INVALID = 'invalid';

    public const SETTINGS_SLUG = 'pp-prosettings-prosettings';

    public $module_name = 'prosettings';

    /**
     * Instance for the module
     *
     * @var stdClass
     */
    public $module;

    /**
     * @var LegacyPlugin
     */
    private $legacyPlugin;

    /**
     * @var string
     */
    private $pluginFile;

    /**
     * @var string
     */
    private $pluginVersion;

    /**
     * @var EDDContainer
     */
    private $eddConnector;

    /**
     * @var string
     */
    private $licenseKey;

    /**
     * @var string
     */
    private $licenseStatus;

    /**
     * @var bool
     */
    private $displayBranding = true;

    /**
     * @var EDD_SL_Plugin_Updater
     */
    private $updateManager;

    /**
     * Construct the PPCH_WooCommerce class
     *
     * @todo: Fix to inject the dependencies in the constructor as params.
     */
    public function __construct()
    {
        $container = Factory::getContainer();

        $this->legacyPlugin    = $container[ServicesAbstract::LEGACY_PLUGIN];
        $this->eddConnector    = $container[ServicesAbstract::EDD_CONNECTOR];
        $this->licenseKey      = $container[ServicesAbstract::LICENSE_KEY];
        $this->licenseStatus   = $container[ServicesAbstract::LICENSE_STATUS];
        $this->displayBranding = $container[ServicesAbstract::DISPLAY_BRANDING];
        $this->updateManager   = $this->eddConnector['update_manager'];

        $this->module_url = $this->get_module_url(__FILE__);
        $this->viewsPath = dirname(dirname(dirname(__FILE__))) . '/views';

        // Register the module with PublishPress
        $args = [
            'title'           => __('License', 'publishpress-pro'),
            'module_url'      => $this->module_url,
            'icon_class'      => 'dashicons dashicons-feedback',
            'slug'            => 'prosettings',
            'default_options' => [
                'enabled'        => 'on',
                'license_key'    => '',
                'license_status' => '',
            ],
            'options_page'    => true,
            'configure_page_cb' => 'print_configure_view',
        ];
        // Apply a filter to the default options
        $args['default_options'] = apply_filters('pp_prosettings_requirements_default_options', $args['default_options']);

        $this->module = PublishPress()->register_module($this->module_name, $args);

        parent::__construct();
    }

    /**
     * Print the content of the configure tab.
     */
    public function print_configure_view()
    {
        $view = new \PublishPress\Core\View();

        $view->display(
            'settings-tab',
            [
                'form_action' => menu_page_url($this->module->settings_slug, false),
                'options_group_name' => $this->module->options_group_name,
                'module_name' => $this->module->slug,
            ],
            PUBLISHPRESS_PRO_DIR_PATH . '/views',
        );
    }

    /**
     * Initialize the module. Conditionally loads if the module is enabled
     */
    public function init()
    {
        $this->setHooks();
    }

    private function setHooks()
    {
        add_action('admin_init', [$this, 'registerSettings']);
        add_action(LicenseActions::RESET, [$this, 'resetLicense']);
        add_action(LicenseActions::ACTIVATE, [$this, 'activateLicense']);
        add_filter('publishpress_validate_module_settings', [$this, 'validateModuleSettings'], 10, 2);
        add_filter('publishpress_show_footer', [$this, 'filterDisplayBranding'], 11);
    }

    public function registerSettings()
    {
        $section_id = $this->module->options_group_name . '_prosettings';


        add_settings_section(
            $section_id,
            '',
            '__return_false',
            $this->module->options_group_name,
        );

        add_settings_field(
            'license_key',
            __('License key:', 'publishpress-pro'),
            [$this, 'settingsLicenseKeyOption'],
            $this->module->options_group_name,
            $section_id,
        );

        add_settings_field(
            'display_branding',
            __('Display PublishPress branding in the admin:', 'publishpress-pro'),
            [$this, 'settingsBrandingOption'],
            $this->module->options_group_name,
            $section_id,
        );
    }

    public function settingsLicenseKeyOption()
    {
        $storedKey = (string) $this->licenseKey;
        $status = (string) $this->licenseStatus;
        $licenseBox = new LicenseBox();

        $licenseBoxHtml = $licenseBox->render(
            [
                'stored_key' => $storedKey,
                'display_value' => (new LicenseKey())->maskedLicenseKey($storedKey),
                'input_name' => self::OPTIONS_GROUP_NAME . '[license_key]',
                'input_id' => 'publishpress_pro_license_key',
                'plugin_slug' => self::PLUGIN_SLUG,
                'status' => $status,
            ]
        );

        echo $licenseBoxHtml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- LicenseBox escapes its values.
    }

    /**
     * Branding options
     *
     * @since 0.7
     */
    public function settingsBrandingOption()
    {
        $id = self::OPTIONS_GROUP_NAME . '_display_branding';

        echo '<label for="' . esc_attr($id) . '">';
        echo '<input id="' . esc_attr($id) . '" name="'
            . esc_attr(self::OPTIONS_GROUP_NAME) . '[display_branding]"';
        checked($this->displayBranding, true);
        echo ' type="checkbox" value="on" /></label>';
    }

    public function validateModuleSettings($options, $moduleName)
    {
        if ($moduleName === 'prosettings') {
            $storedKey = (string) $this->licenseKey;
            $submitted = isset($options['license_key']) ? (string) $options['license_key'] : '';
            $licenseBox = new LicenseBox();

            if (! $licenseBox->acceptsSubmittedKey($storedKey)) {
                $options['license_key'] = '';
            } else {
                $revalidateStored = $storedKey !== ''
                    && ($this->licenseStatus === '' || $this->licenseStatus !== self::LICENSE_STATUS_VALID);
                $result = (new LicenseKey())->applySubmittedKey(
                    $this->eddConnector['license_manager'],
                    $storedKey,
                    $submitted,
                    PUBLISHPRESS_PRO_ITEM_ID,
                    $revalidateStored
                );
                $options['license_key'] = $result['key'];

                if ($result['status'] !== null) {
                    $options['license_status'] = $result['status'];
                }
            }

            if (!isset($options['display_branding'])) {
                $options['display_branding'] = 'off';
            }
        }

        return $options;
    }

    /**
     * @param string $slug
     */
    public function resetLicense($slug)
    {
        if ($slug !== self::PLUGIN_SLUG) {
            return;
        }

        $options = $this->licenseOptions();
        $licenseKey = isset($options->license_key) ? (string) $options->license_key : '';
        $result = (new LicenseKey())->clearStoredKey(
            $this->eddConnector['license_manager'],
            $licenseKey,
            PUBLISHPRESS_PRO_ITEM_ID
        );
        $options->license_key = $result['key'];
        $options->license_status = $result['status'];
        update_option(self::OPTIONS_GROUP_NAME, $options);
    }

    /**
     * @param string $slug
     */
    public function activateLicense($slug)
    {
        if ($slug !== self::PLUGIN_SLUG) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- LicenseActions checks the nonce before this action.
        $posted = isset($_POST[self::OPTIONS_GROUP_NAME]) ? wp_unslash($_POST[self::OPTIONS_GROUP_NAME]) : [];
        $submitted = isset($posted['license_key']) ? sanitize_text_field($posted['license_key']) : '';
        $storedKey = (string) $this->licenseKey;
        $options = $this->licenseOptions();
        $result = (new LicenseKey())->applySubmittedKey(
            $this->eddConnector['license_manager'],
            $storedKey,
            $submitted,
            PUBLISHPRESS_PRO_ITEM_ID
        );
        $options->license_key = $result['key'];

        if ($result['status'] !== null) {
            $options->license_status = $result['status'];
        }

        update_option(self::OPTIONS_GROUP_NAME, $options);
    }

    /**
     * @return object
     */
    private function licenseOptions()
    {
        $options = get_option(self::OPTIONS_GROUP_NAME);

        if (! is_object($options)) {
            $options = (object) (array) $options;
        }

        return $options;
    }

    public function filterDisplayBranding($shouldDisplay = true)
    {
        global $current_screen;

        $conditions = [
            $current_screen->base === 'toplevel_page_pp-calendar',
            $current_screen->base === 'planner_page_pp-content-overview',
            $current_screen->base === 'planner_page_pp-notif-log',
            $current_screen->base === 'planner_page_pp-manage-roles',
            $current_screen->base === 'planner_page_pp-modules-settings',
            $current_screen->base === 'post' && $current_screen->post_type === 'psppnotif_workflow',
            $current_screen->base === 'edit' && $current_screen->post_type === 'psppnotif_workflow',
        ];

        if (in_array(true, $conditions)) {
            $shouldDisplay = true;
        }

        if ($shouldDisplay) {
            return $this->displayBranding;
        }

        return $shouldDisplay;
    }
}
