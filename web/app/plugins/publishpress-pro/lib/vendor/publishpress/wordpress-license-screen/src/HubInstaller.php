<?php

namespace PublishPress\WordPressLicenseScreen;

/**
 * Sends the Hub install through the WordPress plugin installer.
 *
 * update.php?action=install-plugin asks plugins_api for a download_link.
 * The filter below answers with the current Hub package.
 */
class HubInstaller
{
    public const PLUGIN_SLUG = 'publishpress-hub';

    public const PLUGIN_FILE = 'publishpress-hub/publishpress-hub.php';

    public const LICENSE_PAGE = 'publishpress-hub-plugins-dashboard';

    /**
     * @var bool
     */
    private static $registered = false;

    public static function register()
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;

        add_filter('plugins_api', [self::class, 'filterPluginsApi'], 10, 3);
    }

    /**
     * @param mixed  $result
     * @param string $action
     * @param mixed  $args
     * @return mixed
     */
    public static function filterPluginsApi($result, $action, $args)
    {
        if ($action !== 'plugin_information') {
            return $result;
        }

        $slug = is_object($args) && isset($args->slug) ? (string) $args->slug : '';

        if ($slug !== self::PLUGIN_SLUG) {
            return $result;
        }

        if (function_exists('current_user_can') && ! current_user_can('install_plugins')) {
            return $result;
        }

        return (object) [
            'name' => 'PublishPress Hub',
            'slug' => self::PLUGIN_SLUG,
            'download_link' => HubRelease::DOWNLOAD_URL,
            'homepage' => 'https://publishpress.com/hub',
        ];
    }

    /**
     * Button that installs the Hub through the WordPress updates script.
     *
     * The button is not a form. The license screen already has a form, and a
     * nested form would submit that screen instead of installing the plugin.
     */
    public static function isInstalled()
    {
        if (defined('PUBLISHPRESS_HUB_VERSION')) {
            return true;
        }

        return self::installedPluginFile() !== '';
    }

    /**
     * Link to the Hub screen where licenses are managed.
     *
     * @param string $url
     */
    public static function licensePageLinkHtml($url)
    {
        if ($url === '') {
            return '';
        }

        return '<p class="description publishpress-license-screen__hub-license"><a href="' . esc_url($url) . '">'
            . esc_html__('Manage licenses in the Hub', 'publishpress-wordpress-license-screen')
            . '</a></p>';
    }

    public static function isActive()
    {
        return defined('PUBLISHPRESS_HUB_VERSION');
    }

    public static function licensePageLink()
    {
        if (! self::isActive() || ! function_exists('admin_url')) {
            return '';
        }

        return self::licensePageLinkHtml(
            admin_url('admin.php?page=' . self::LICENSE_PAGE)
        );
    }

    /**
     * Plugin file relative to the plugins directory, or an empty string.
     */
    public static function installedPluginFile()
    {
        if (! defined('WP_PLUGIN_DIR')) {
            return '';
        }

        $path = WP_PLUGIN_DIR . '/' . self::PLUGIN_FILE;

        return is_file($path) ? self::PLUGIN_FILE : '';
    }

    /**
     * @param bool $suggest True when the plugin already has a license key.
     */
    public static function renderButton($suggest = false)
    {
        return self::controlHtml(self::installedPluginFile(), $suggest);
    }

    /**
     * Install button, or Activate when the Hub files are already on disk.
     *
     * A stored key gets a suggestion. An empty key gets a requirement.
     *
     * @param string $installedFile Plugin basename. Empty when the Hub is not installed.
     * @param bool   $suggest       True when the plugin already has a license key.
     */
    public static function controlHtml($installedFile, $suggest = false)
    {
        $html = '<div class="publishpress-license-screen__hub plugin-card-' . esc_attr(self::PLUGIN_SLUG) . '">';

        if ($installedFile !== '' && $suggest) {
            $message = esc_html__(
                'Activate PublishPress Hub to manage licenses and update your Pro plugins. This license key keeps working in this plugin.',
                'publishpress-wordpress-license-screen'
            );
        } elseif ($suggest) {
            $message = esc_html__(
                'Install PublishPress Hub to manage licenses and update your Pro plugins. This license key keeps working in this plugin.',
                'publishpress-wordpress-license-screen'
            );
        } else {
            $message = esc_html__(
                'Install PublishPress Hub to activate a new license. It also installs and updates your Pro plugins.',
                'publishpress-wordpress-license-screen'
            );
        }

        $html .= '<p class="description">' . $message . '</p>';

        if ($installedFile !== '') {
            $html .= self::activationLink($installedFile);
        } else {
            $canInstall = ! function_exists('current_user_can') || current_user_can('install_plugins');

            if ($canInstall) {
                self::enqueueInstallerScript();
                $html .= '<button type="button" class="button button-primary install-now" data-slug="'
                    . esc_attr(self::PLUGIN_SLUG) . '" data-name="PublishPress Hub">'
                    . esc_html__('Install the Hub', 'publishpress-wordpress-license-screen')
                    . '</button>';
            }
        }

        $html .= '</div>';

        return $html;
    }

    private static function activationLink($pluginFile)
    {
        if (function_exists('current_user_can') && ! current_user_can('activate_plugins')) {
            return '';
        }

        if (! function_exists('wp_nonce_url') || ! function_exists('self_admin_url')) {
            return '';
        }

        $url = wp_nonce_url(
            self_admin_url('plugins.php?action=activate&plugin=' . rawurlencode($pluginFile)),
            'activate-plugin_' . $pluginFile
        );

        return '<a class="button button-primary" href="' . esc_url($url) . '">'
            . esc_html__('Activate the Hub', 'publishpress-wordpress-license-screen')
            . '</a>';
    }

    private static function enqueueInstallerScript()
    {
        static $enqueued = false;

        if ($enqueued || ! function_exists('wp_enqueue_script') || ! function_exists('wp_add_inline_script')) {
            return;
        }

        $enqueued = true;

        wp_enqueue_script('updates');
        wp_add_inline_script('updates', self::installerScript());
    }

    private static function installerScript()
    {
        $slug = self::PLUGIN_SLUG;
        $installed = function_exists('esc_js')
            ? esc_js(__('Installed!', 'publishpress-wordpress-license-screen'))
            : 'Installed!';
        $activate = function_exists('esc_js')
            ? esc_js(__('Activate the Hub', 'publishpress-wordpress-license-screen'))
            : 'Activate the Hub';
        $failed = function_exists('esc_js')
            ? esc_js(__('The Hub could not be installed.', 'publishpress-wordpress-license-screen'))
            : 'The Hub could not be installed.';

        return <<<JS
(function ($) {
    $(document).on('click', '.publishpress-license-screen__hub .install-now', function (event) {
        event.preventDefault();

        var \$button = $(this);

        if (\$button.hasClass('updating-message') || \$button.prop('disabled')) {
            return;
        }

        wp.updates.installPlugin({
            slug: \$button.data('slug') || '{$slug}',
            success: function (response) {
                \$button.removeClass('updating-message').prop('disabled', true).text('{$installed}');

                if (response && response.activateUrl) {
                    \$button.after(
                        ' <a class="button button-primary" href="' + response.activateUrl + '">{$activate}</a>'
                    );
                }
            },
            error: function (response) {
                if (response && wp.updates.maybeHandleCredentialError(response, 'install-plugin')) {
                    \$button.removeClass('updating-message');
                    return;
                }

                var message = response && response.errorMessage
                    ? response.errorMessage
                    : '{$failed}';

                \$button.removeClass('updating-message').prop('disabled', false);

                var \$error = \$button.siblings('.publishpress-license-screen__hub-error');

                if (! \$error.length) {
                    \$error = $('<p class="publishpress-license-screen__hub-error" role="alert"></p>').insertAfter(\$button);
                }

                \$error.text(message);
            }
        });
    });
})(jQuery);
JS;
    }
}
