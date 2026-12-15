<?php

namespace PublishPress\WordPressLicenseScreen;

/**
 * Renders the license box used under Settings > License.
 */
class LicenseBox
{
    /**
     * Product page for the Hub. The install button does not use this URL.
     */
    public const HUB_URL = 'https://publishpress.com/hub';

    /**
     * @var LicenseBoxPolicy
     */
    private $policy;

    public function __construct(?LicenseBoxPolicy $policy = null)
    {
        $this->policy = $policy ?? new LicenseBoxPolicy();
    }

    public function hubIsActive(): bool
    {
        return defined('PUBLISHPRESS_HUB_VERSION');
    }

    /**
     * A posted key is stored only when the site already has one.
     */
    public function acceptsSubmittedKey(string $storedKey): bool
    {
        return $this->policy->acceptsSubmittedKey($storedKey);
    }

    /**
     * The key field is visible only while Hub is inactive and a key is stored.
     */
    public function showsKeyField(string $storedKey): bool
    {
        return $this->policy->showsKeyField($storedKey, $this->hubIsActive());
    }

    /**
     * @param array $args {
     *     @type string $stored_key    Raw stored key. Empty hides the input.
     *     @type string $display_value Masked key shown in the input.
     *     @type string $input_name
     *     @type string $input_id      Wrapper id. The input id is this value plus "_field".
     *     @type string $status        License status code from the EDD library. "valid" is active.
     *     @type string $plugin_slug   Plugin slug sent with reset and activate.
     *     @type bool   $hub_active    Null detects PUBLISHPRESS_HUB_VERSION.
     * }
     */
    public function render(array $args): string
    {
        $storedKey = isset($args['stored_key']) ? (string) $args['stored_key'] : '';
        $displayValue = isset($args['display_value']) ? (string) $args['display_value'] : '';
        $inputName = isset($args['input_name']) ? (string) $args['input_name'] : 'license_key';
        $inputId = isset($args['input_id']) ? (string) $args['input_id'] : 'license_key';
        $status = isset($args['status']) ? (string) $args['status'] : '';
        $pluginSlug = isset($args['plugin_slug']) ? (string) $args['plugin_slug'] : '';
        $hubActive = array_key_exists('hub_active', $args)
            ? (bool) $args['hub_active']
            : $this->hubIsActive();

        $showKey = $this->policy->showsKeyField($storedKey, $hubActive);
        $showHub = $this->policy->showsHubInstallMessage($hubActive);
        $statusClass = $status === 'valid' ? 'valid' : 'invalid';
        $tone = $showKey ? $statusClass : 'hub';

        self::ensureStyle();

        $html = '<div class="publishpress-license-screen publishpress-license-screen--' . esc_attr($tone)
            . '" id="' . esc_attr($inputId) . '">';

        if ($showKey) {
            $html .= '<div class="publishpress-license-screen__key">';
            $html .= '<input type="text" class="regular-text" name="' . esc_attr($inputName) . '" id="'
                . esc_attr($inputId . '_field') . '" value="' . esc_attr($displayValue)
                . '" aria-label="' . esc_attr__('License key', 'publishpress-wordpress-license-screen') . '" />';

            $html .= '<div class="publishpress-license-screen__status publishpress-license-screen__status--'
                . esc_attr($statusClass) . '">'
                . esc_html__('Status: ', 'publishpress-wordpress-license-screen')
                . '<span>' . esc_html($this->statusLabel($status)) . '</span></div>';
            $html .= '</div>';

            $html .= '<p class="description">' . esc_html__(
                'Enter the license key to enable plugin updates. Entering a new key replaces the existing one.',
                'publishpress-wordpress-license-screen'
            ) . '</p>';

            $html .= self::actionControls($pluginSlug, $status);
        }

        if ($showHub) {
            $html .= HubInstaller::renderButton($showKey);
        } elseif (! $showKey) {
            $html .= '<p class="description">' . esc_html__(
                'PublishPress Hub manages the license for this plugin.',
                'publishpress-wordpress-license-screen'
            ) . '</p>';
        }

        if ($hubActive) {
            $url = function_exists('admin_url')
                ? admin_url('admin.php?page=' . HubInstaller::LICENSE_PAGE)
                : '';
            $html .= HubInstaller::licensePageLinkHtml($url);
        }

        $html .= '</div>';
        $html .= self::rowScript();

        return $html;
    }

    /**
     * The settings row label is the left column of a form table.
     * Hide that cell and let this box use the full row.
     */
    private static function rowScript()
    {
        return '<script>(function(){var box=document.currentScript&&document.currentScript.previousElementSibling;'
            . 'if(!box||!box.classList||!box.classList.contains("publishpress-license-screen")){return;}'
            . 'var wpdk=box.closest&&box.closest(".wpdk_settings-field");'
            . 'if(wpdk&&wpdk.getAttribute("data-pp-license-row")!=="1"){'
            . 'wpdk.setAttribute("data-pp-license-row","1");wpdk.style.display="block";'
            . 'wpdk.style.gridTemplateColumns="none";wpdk.style.padding="0";wpdk.style.border="0";'
            . 'wpdk.style.background="transparent";var title=wpdk.querySelector(".wpdk_settings-title");'
            . 'var fieldset=wpdk.querySelector(".wpdk_settings-fieldset");'
            . 'if(title){title.hidden=true;}if(fieldset){fieldset.style.cssFloat="none";fieldset.style.width="100%";'
            . 'fieldset.style.maxWidth="none";}box.style.width="100%";box.style.maxWidth="none";}'
            . 'var td=box.closest&&box.closest("td");var tr=td&&td.parentElement;'
            . 'if(!tr||tr.getAttribute("data-pp-license-row")==="1"){return;}'
            . 'tr.setAttribute("data-pp-license-row","1");var span=tr.cells.length;var i;'
            . 'for(i=0;i<span;i++){if(tr.cells[i].tagName==="TH"){tr.cells[i].hidden=true;}}'
            . 'if(span>1){td.colSpan=span;}})();</script>';
    }

    /**
     * Label for a license status code. An unknown value is shown as stored.
     *
     * @param string $status
     * @return string
     */
    public function statusLabel($status)
    {
        switch ((string) $status) {
            case 'valid':
                return esc_html__('Activated', 'publishpress-wordpress-license-screen');
            case 'expired':
                return esc_html__('Your license key is expired', 'publishpress-wordpress-license-screen');
            case 'revoked':
                return esc_html__('Your license key has been disabled', 'publishpress-wordpress-license-screen');
            case 'site_inactive':
                return esc_html__('Your license is not active for this URL', 'publishpress-wordpress-license-screen');
            case 'item_name_mismatch':
                return esc_html__(
                    'This appears to be an invalid license key for this product',
                    'publishpress-wordpress-license-screen'
                );
            case 'no_activations_left':
                return esc_html__(
                    'Your license key has reached its activation limit',
                    'publishpress-wordpress-license-screen'
                );
            case '':
            case 'invalid':
            case 'missing':
            case 'failed':
                return esc_html__('Invalid license', 'publishpress-wordpress-license-screen');
            default:
                return (string) $status;
        }
    }

    /**
     * Reset clears a stored key. Activate saves the key in the field.
     * A valid license uses the same action, with a label that says the key is replaced.
     *
     * @param string $pluginSlug
     * @param string $status
     */
    private static function actionControls($pluginSlug, $status)
    {
        if ($pluginSlug === '') {
            return '';
        }

        $html = '<div class="publishpress-license-screen__actions">';
        $html .= '<input type="hidden" name="publishpress_license_screen_plugin" value="'
            . esc_attr($pluginSlug) . '" />';

        if (function_exists('wp_create_nonce')) {
            $html .= '<input type="hidden" name="publishpress_license_screen_nonce" value="'
                . esc_attr(wp_create_nonce('publishpress_license_screen')) . '" />';
        }

        $activateLabel = $status === 'valid'
            ? esc_html__('Replace and activate the license', 'publishpress-wordpress-license-screen')
            : esc_html__('Activate the license', 'publishpress-wordpress-license-screen');

        $html .= '<button type="submit" class="button button-primary" name="publishpress_license_screen_action" value="activate">'
            . $activateLabel
            . '</button>';

        $html .= '<button type="submit" class="button" name="publishpress_license_screen_action" value="reset">'
            . esc_html__('Reset license', 'publishpress-wordpress-license-screen')
            . '</button>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Print the license screen stylesheet.
     *
     * The box renders in the admin page body, after the normal style hook.
     * Print the stylesheet there when that hook has already run.
     */
    private static function ensureStyle()
    {
        static $done = false;

        if ($done || ! function_exists('wp_enqueue_style') || ! function_exists('plugins_url')) {
            return;
        }

        $done = true;
        $handle = 'publishpress-license-screen';
        $path = __DIR__ . '/license-screen.css';

        wp_register_style($handle, plugins_url('license-screen.css', __FILE__), [], (string) filemtime($path));
        wp_enqueue_style($handle);

        if (
            function_exists('wp_print_styles')
            && function_exists('did_action')
            && (did_action('admin_print_styles') || did_action('wp_print_styles'))
        ) {
            wp_print_styles($handle);
        }
    }
}
