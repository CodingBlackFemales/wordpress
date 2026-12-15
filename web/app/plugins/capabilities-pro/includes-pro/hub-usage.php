<?php

/**
 * Registers local PublishPress Hub Usage counts for PublishPress Capabilities Pro.
 */

defined('ABSPATH') || exit;

class PP_Capabilities_Pro_Hub_Usage
{
    /**
     * Adds the Pro Usage section when Hub requests it.
     */
    public static function register(array $sections): array
    {
        $sections[] = [
            'id' => 'capabilities',
            'label' => __('PublishPress Capabilities Pro', 'capabilities-pro'),
            'edition' => 'pro',
            'items' => [
                self::item('roles', 'format_roles'),
                self::item('editor_restrictions', 'format_editor_restrictions'),
                self::item('admin_features', 'format_admin_features'),
                self::item('admin_menus', 'format_admin_menus'),
                self::item('redirects', 'format_redirects'),
                self::item('custom_admin_menus', 'format_custom_admin_menus'),
                self::item('custom_admin_rules', 'format_custom_admin_rules'),
                self::item('custom_editor_rules', 'format_custom_editor_rules'),
            ],
            'count' => [self::class, 'count'],
        ];

        return $sections;
    }

    private static function item(string $id, string $formatter): array
    {
        $callback = [self::class, $formatter];

        return [
            'id' => $id,
            'screen' => $callback,
            'email' => $callback,
        ];
    }

    public static function count(): array
    {
        $editorConfigurations = 0;
        foreach (get_post_types() as $postType) {
            $editorConfigurations += self::countConfiguredRoles('capsman_feature_restrict_' . $postType);
            $editorConfigurations += self::countConfiguredRoles('capsman_feature_restrict_classic_' . $postType);
        }

        $adminMenuRoles = array_filter((array) get_option('capsman_admin_menus', []))
            + array_filter((array) get_option('capsman_admin_child_menus', []));

        $customAdminRules = self::countConfiguredRoles('ppc_admin_feature_block_url_custom_data')
            + self::countConfiguredRoles('ppc_admin_feature_css_hide_custom_data');
        $customEditorRules = self::countConfiguredRoles('ppc_feature_post_gutenberg_custom_data')
            + self::countConfiguredRoles('ppc_feature_post_classic_custom_data')
            + self::countConfiguredRoles('ppc_feature_post_metaboxes_data');

        return [
            'roles' => count(wp_roles()->roles),
            'editor_restrictions' => $editorConfigurations,
            'admin_features' => self::countConfiguredRoles('capsman_disabled_admin_features'),
            'admin_menus' => count($adminMenuRoles),
            'redirects' => self::countConfiguredRoles('capsman_role_redirects'),
            'custom_admin_menus' => self::countConfiguredRoles('ppc_admin_menus_custom_menus'),
            'custom_admin_rules' => $customAdminRules,
            'custom_editor_rules' => $customEditorRules,
        ];
    }

    private static function countConfiguredRoles(string $option): int
    {
        return count(array_filter((array) get_option($option, [])));
    }

    public static function format_roles(int $count): string
    {
        // translators: %d: Number of roles.
        return sprintf(_n('%d registered role', '%d registered roles', $count, 'capabilities-pro'), $count);
    }

    public static function format_editor_restrictions(int $count): string
    {
        // translators: %d: Number of editor restrictions.
        return sprintf(_n('%d editor restriction configuration', '%d editor restriction configurations', $count, 'capabilities-pro'), $count);
    }

    public static function format_admin_features(int $count): string
    {
        // translators: %d: Number of admin features.
        return sprintf(_n('%d role with admin feature restrictions', '%d roles with admin feature restrictions', $count, 'capabilities-pro'), $count);
    }

    public static function format_admin_menus(int $count): string
    {
        // translators: %d: Number of admin menus.
        return sprintf(_n('%d role with admin menu restrictions', '%d roles with admin menu restrictions', $count, 'capabilities-pro'), $count);
    }

    public static function format_redirects(int $count): string
    {
        // translators: %d: Number of redirects.
        return sprintf(_n('%d role with redirect settings', '%d roles with redirect settings', $count, 'capabilities-pro'), $count);
    }

    public static function format_custom_admin_menus(int $count): string
    {
        // translators: %d: Number of custom admin menus.
        return sprintf(_n('%d custom admin menu', '%d custom admin menus', $count, 'capabilities-pro'), $count);
    }

    public static function format_custom_admin_rules(int $count): string
    {
        // translators: %d: Number of custom admin rules.
        return sprintf(_n('%d saved custom admin URL or CSS rule', '%d saved custom admin URL or CSS rules', $count, 'capabilities-pro'), $count);
    }

    public static function format_custom_editor_rules(int $count): string
    {
        // translators: %d: Number of custom editor rules.
        return sprintf(_n('%d saved custom editor or metabox rule', '%d saved custom editor or metabox rules', $count, 'capabilities-pro'), $count);
    }
}

add_filter('publishpress_hub_usage_stats', [PP_Capabilities_Pro_Hub_Usage::class, 'register']);
