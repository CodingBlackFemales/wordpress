<?php
defined('ABSPATH') || exit;

class RevisionaryLicenseSettings {
    function display($sitewide, $customize_defaults) {
        if ($customize_defaults || (is_multisite() && !$sitewide && rvy_is_network_activated())) {
            return;
        }

        $ui = RvyOptionUI::instance(compact('sitewide', 'customize_defaults'));

        $tab = 'features';

        $use_network_admin = false; !empty($args['use_network_admin']);
        $suppress_updates = false;

        $license_box = new \PublishPress\WordPressLicenseScreen\LicenseBox();
        $hub_managed = $license_box->hubIsActive();

        $section = 'license'; // --- UPDATE KEY SECTION ---
        ?>
        <tr>
            <td<?php if ($hub_managed) { echo ' class="rvy-hub-managed-license"'; } ?>>
                <?php
                if (!get_transient('revisionary-pro-refresh-update-info')) {
                    revisionary()->keyStatus(true);
                    set_transient('revisionary-pro-refresh-update-info', true, 86400);
                }

                $opt_val = (array) revisionary()->getOption('edd_key');

                $stored_key = isset($opt_val['license_key']) ? (string) $opt_val['license_key'] : '';
                $status = isset($opt_val['license_status']) ? (string) $opt_val['license_status'] : '';
                $activated = ('valid' === $status);
                $expired = ('expired' === $status);

                $license_key = new \PublishPress\WordPressLicenseScreen\LicenseKey();
                ?>

                <p><label for="edd_key_field"><strong><?php esc_html_e('License Key', 'revisionary-pro'); ?></strong></label></p>

                <?php // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- LicenseBox escapes its dynamic values.
                echo $license_box->render(
                    [
                        'stored_key' => $stored_key,
                        'display_value' => $license_key->maskedLicenseKey($stored_key),
                        'input_name' => 'edd_key',
                        'input_id' => 'edd_key',
                        'plugin_slug' => 'revisionary-pro',
                        'status' => $status,
                    ]
                ); // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
                ?>
            </td>
        </tr>
        <?php

        do_action('revisionary_support_key_ui');
        self::footer_js($activated, $expired);

        if ($hub_managed) {
            return;
        }

        $section = 'version'; // --- VERSION SECTION ---
        ?>
            <tr>
                <td>

                    <?php
                    $update_info = [];

                    $info_link = '';

                    if (!$suppress_updates) {
                        $wp_plugin_updates = get_site_transient('update_plugins');
                        if (
                            $wp_plugin_updates && isset($wp_plugin_updates->response[plugin_basename(REVISIONARY_PRO_FILE)])
                            && !empty($wp_plugin_updates->response[plugin_basename(REVISIONARY_PRO_FILE)]->new_version)
                            && version_compare($wp_plugin_updates->response[plugin_basename(REVISIONARY_PRO_FILE)]->new_version, PUBLISHPRESS_REVISIONS_PRO_VERSION, '>')
                        ) {
                            $slug = 'revisionary-pro';

                            $_url = "plugin-install.php?tab=plugin-information&plugin=$slug&section=changelog&TB_iframe=true&width=600&height=800";
                            $info_url = ($use_network_admin) ? network_admin_url($_url) : admin_url($_url);

                            $do_info_link = true;
                        }
                    }

                    ?>
                    <div class="pp-key-label " style="float:left">
                        <?php printf(
                            esc_html__('%1$s PublishPress Revisions Pro %2$s %3$s', 'revisionary-pro'),
                            sprintf(esc_html__('%1$sInstalled Version:%2$s', 'revisionary-pro'), '<span class="pp-key-inactive">', '</span>'),
                            esc_html(PUBLISHPRESS_REVISIONS_PRO_VERSION),
                            ''
                        );

                        if (!empty($do_info_link)) {
                            echo "&nbsp;<span class='update-message'> &bull;&nbsp;&nbsp;<a href='" . esc_url($info_url) . "' class='thickbox'>"
                                . sprintf(esc_html__('view %s&nbsp;details', 'revisionary-pro'), esc_html($wp_plugin_updates->response[plugin_basename(REVISIONARY_PRO_FILE)]->new_version))
                                . '</a></span>';
                        }

                        if (current_user_can('update_plugins')) :
                            $url = wp_nonce_url(
                                admin_url("admin.php?page=revisionary-settings&rvy_refresh_updates=1"),
                                'rvy_refresh_updates'
                            );
                        ?>
                            &nbsp;&nbsp;&bull;&nbsp;&nbsp;<a href="<?php echo esc_url($url);?>"><?php esc_html_e('update check / install', 'revisionary-pro'); ?></a>
                        <?php endif;
                        ?>
                    </div>
                </td>
            </tr>
    <?php
    }

    private function footer_js($activated, $expired)
    {
        $vars = [
            'activated' => ($activated || !empty($expired)) ? true : false,
            'expired' => !empty($expired),
            'activateCaption' => esc_html__('Activate Key', 'revisionary-pro'),
            'deactivateCaption' => esc_html__('Deactivate Key', 'revisionary-pro'),
            'connectingCaption' => esc_html__('Connecting to publishpress.com server...', 'revisionary-pro'),
            'noConnectCaption' => esc_html__('The request could not be processed due to a connection failure.', 'revisionary-pro'),
            'noEntryCaption' => esc_html__('Please enter the license key shown on your order receipt.', 'revisionary-pro'),
            'errCaption' => esc_html__('An unidentified error occurred.', 'revisionary-pro'),
            'keyStatus' => wp_json_encode([
                'deactivated' => esc_html__('The key has been deactivated.', 'revisionary-pro'),
                'valid' => esc_html__('The key has been activated.', 'revisionary-pro'),
                'expired' => esc_html__('The key has expired.', 'revisionary-pro'),
                'invalid' => esc_html__('The key is invalid.', 'revisionary-pro'),
                '-100' => esc_html__('An unknown activation error occurred.', 'revisionary-pro'),
                '-101' => esc_html__('The key provided is not valid. Please double-check your entry.', 'revisionary-pro'),
                '-102' => esc_html__('This site is not valid to activate the key.', 'revisionary-pro'),
                '-103' => esc_html__('The key provided could not be validated by publishpress.com.', 'revisionary-pro'),
                '-104' => esc_html__('The key provided is already active on another site.', 'revisionary-pro'),
                '-105' => esc_html__('The key has already been activated on the allowed number of sites.', 'revisionary-pro'),
                '-200' => esc_html__('An unknown deactivation error occurred.', 'revisionary-pro'),
                '-201' => esc_html__('Unable to deactivate because the provided key is not valid.', 'revisionary-pro'),
                '-202' => esc_html__('This site is not valid to deactivate the key.', 'revisionary-pro'),
                '-203' => esc_html__('The key provided could not be validated by publishpress.com.', 'revisionary-pro'),
                '-204' => esc_html__('The key provided is not active on the specified site.', 'revisionary-pro'),
            ]),
            'activateURL' => wp_nonce_url(admin_url(''), 'wp_ajax_pp_activate_key'),
            'deactivateURL' => wp_nonce_url(admin_url(''), 'wp_ajax_pp_deactivate_key'),
            'refreshURL' => wp_nonce_url(admin_url(''), 'wp_ajax_pp_refresh_version'),
            'activationHelp' => sprintf(esc_html__('If this is incorrect, <a href="%s">request activation help</a>.', 'revisionary-pro'), 'https://publishpress.com/contact/'),
            'supportOptChanged' => esc_html__('Please save settings before uploading site configuration.', 'revisionary-pro'),
        ];

        wp_localize_script('revisionary-pro-settings', 'revisionarySettings', $vars);
    }
} // end class
