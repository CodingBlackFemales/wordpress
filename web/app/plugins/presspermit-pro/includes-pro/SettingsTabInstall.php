<?php

namespace PublishPress\Permissions\UI;

use PublishPress\Permissions\Factory;

\defined('ABSPATH') || exit;

class SettingsTabInstall
{
    public function __construct()
    {
        add_filter('presspermit_option_tabs', [$this, 'optionTabs'], 90);
        add_filter('presspermit_section_captions', [$this, 'sectionCaptions']);
        add_filter('presspermit_option_captions', [$this, 'optionCaptions']);
        add_filter('presspermit_option_sections', [$this, 'optionSections']);

        add_action('presspermit_install_options_ui', [$this, 'optionsUI']);
    }

    public function optionTabs($tabs)
    {
        $tabs['install'] = esc_html__('License', 'presspermit-pro');
        return $tabs;
    }

    public function sectionCaptions($sections)
    {
        $new = [
            'key' => esc_html__('License Key', 'presspermit-pro'),
            'version' => esc_html__('Version', 'presspermit-pro'),
            'help' => PWP::__wp('Help'),
        ];

        $key = 'key';
        $sections[$key] = (isset($sections[$key])) ? array_merge($sections[$key], $new) : $new;
        return $sections;
    }

    public function optionCaptions($captions)
    {
        $opt = [
            'key' => esc_html__('settings', 'presspermit-pro'),
            'help' => esc_html__('settings', 'presspermit-pro'),
        ];

        return array_merge($captions, $opt);
    }

    public function optionSections($sections)
    {
        $new = [
            'key' => ['edd_key'],
            'beta_updates' => ['beta_updates'],
            'help' => ['no_option'],
        ];

        $key = 'install';
        $sections[$key] = (isset($sections[$key])) ? array_merge($sections[$key], $new) : $new;
        return $sections;
    }

    public function optionsUI()
    {
        $pp = presspermit();

        $ui = SettingsAdmin::instance();
        $tab = 'install';

        $use_network_admin = $this->useNetworkUpdates();
        $suppress_updates = $use_network_admin && !is_super_admin();

        $section = 'key'; // --- LICENSE SECTION ---
        if (!empty($ui->form_options[$tab][$section]) && !$suppress_updates) : ?>
            <tr>
                <td scope="row" colspan="2">
                    <?php
                    if (!defined('PRESSPERMIT_LICENSE_KEY_NO_AUTOREFRESH')) {
                        if (!get_transient('presspermit-refresh-update-info')) {
                            $pp->keyStatus(true);
                            set_transient('presspermit-refresh-update-info', true, 86400);
                        }
                    }
                    ?>

                    <div class="pp-key-wrap">
                        <?php echo \PublishPress\Permissions\LicenseScreen::renderBox(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- LicenseBox escapes its values. ?>
                    </div>
                </td>
            </tr>
        <?php

            do_action('presspermit_support_key_ui');
        endif; // any options accessable in this section

        $section = 'version'; // --- VERSION SECTION ---
        ?>
        <tr>
            <td colspan="2">

                <?php
                $update_info = [];

                if (!$suppress_updates) {
                    $wp_plugin_updates = get_site_transient('update_plugins');
                    if (
                        $wp_plugin_updates && isset($wp_plugin_updates->response[plugin_basename(PRESSPERMIT_PRO_FILE)])
                        && !empty($wp_plugin_updates->response[plugin_basename(PRESSPERMIT_PRO_FILE)]->new_version)
                        && version_compare($wp_plugin_updates->response[plugin_basename(PRESSPERMIT_PRO_FILE)]->new_version, PRESSPERMIT_PRO_VERSION, '>')
                    ) {
                        $do_info_link = true;
                    }
                }

                ?>
                <p>
                    <?php
                    if (!empty($do_info_link)) {
                        $slug = 'presspermit-pro';

                        $_url = "plugin-install.php?tab=plugin-information&plugin=$slug&section=changelog&TB_iframe=true&width=600&height=800";
                        $info_url = ($use_network_admin) ? network_admin_url($_url) : admin_url($_url);

                        printf(
                            esc_html__('Permissions Pro Version: %1$s %2$s', 'presspermit-pro'),
                            esc_html(PRESSPERMIT_PRO_VERSION),

                            "&nbsp;<span class='update-message'> &bull;&nbsp;&nbsp;<a href='" . esc_url($info_url) . "' class='thickbox'>"
                                . sprintf(esc_html__('view %s&nbsp;details', 'presspermit-pro'), esc_html($wp_plugin_updates->response[plugin_basename(PRESSPERMIT_PRO_FILE)]->new_version))
                                . '</a></span>'
                        );
                    } else {
                        printf(esc_html__('Permissions Pro Version: %1$s %2$s', 'presspermit-pro'), esc_html(PRESSPERMIT_PRO_VERSION), '');
                    }

                    if (current_user_can('update_plugins')) :
                        $url = wp_nonce_url(
                            admin_url("admin.php?page=presspermit-settings&presspermit_refresh_updates=1"),
                            'presspermit_refresh_updates'
                        );
                    ?>

                        &nbsp;&nbsp;&bull;&nbsp;&nbsp;<a href="<?php echo esc_url($url); ?>"><?php esc_html_e('update check / install', 'presspermit-pro'); ?></a>
                    <?php endif; ?>

                    <br />
                    <span style="display:none"><?php printf(esc_html__("Database Schema Version: %s", 'presspermit-pro'), esc_html(PRESSPERMIT_DB_VERSION)); ?><br /></span>
                </p>

                <?php
                if ($ver_history = get_option('ppperm_version_history')) : ?>
                    <br />
                    <div>
                        <?php
                        if ($ver_history = (array) json_decode($ver_history)) :
                            $ver_history = array_reverse($ver_history, true);
                        ?>
                            <div class="agp-vtight"><?php esc_html_e('Installation History', 'presspermit-pro'); ?></div>
                            <?php
                            echo '<textarea id="pp_version_history" name="pp_version_history" rows="5" cols="30" style="width: 250px; height: 85px" readonly="readonly">';

                            for ($i = 0; $i < count($ver_history); $i++) {
                                if ($i) {
                                    echo "\r\n";
                                }

                                $ver_data = current($ver_history);
                                next($ver_history);

                                if (!is_object($ver_data) || empty($ver_data->version)) {
                                    continue;
                                }

                                $version = (!empty($ver_data->isPro)) ? $ver_data->version . ' Pro' : $ver_data->version;

                                if (!empty($ver_data->date)) {
                                    echo esc_html($version) . ' : ' .  esc_html($ver_data->date);
                                } else {
                                    printf(
                                        esc_html__('%s (previous install)', 'presspermit-pro'),
                                        esc_html($version)
                                    );
                                }
                            }

                            echo '</textarea>';
                            ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <br />
                <p>
                    <?php

                    global $wp_version;
                    printf(esc_html__("WordPress Version: %s", 'presspermit-pro'), esc_html($wp_version));
                    ?>
                </p>
                <p>
                    <?php printf(esc_html__("PHP Version: %s", 'presspermit-pro'), esc_html(phpversion())); ?>
                </p>
            </td>
        </tr>
<?php

    }

    private function useNetworkUpdates()
    {
        // @todo: confirm removal

        // phpcs:ignore Squiz.PHP.CommentedOutCode.Found
        return false; //(is_multisite() && (is_network_admin() || PWP::isNetworkActivated() || PWP::isMuPlugin()));
    }
} // end class
