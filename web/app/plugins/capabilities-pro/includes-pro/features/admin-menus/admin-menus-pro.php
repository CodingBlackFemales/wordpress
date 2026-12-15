<?php
namespace PublishPress\Capabilities;

/** New menu creation extends the shared Free screen. @since 2.53.0 */
class AdminMenusPro
{
    public function __construct()
    {
        add_filter('pp_capabilities_admin_menus_new_menu_enabled', '__return_true');
        add_action('pp_capabilities_admin_menus_enqueue_scripts', [$this, 'enqueueScripts']);
        add_action('admin_init', [$this, 'registerAjaxHandler']);
    }

    public function registerAjaxHandler()
    {
        if (function_exists('pp_capabilities_feature_enabled') && pp_capabilities_feature_enabled('admin-menus')) {
            add_action('wp_ajax_ppc_add_new_admin_menu', [$this, 'ajaxAddNewAdminMenu']);
        }
    }

    public function enqueueScripts()
    {
        wp_enqueue_script('pp-capabilities-pro-new-admin-menu',
            plugins_url('', PUBLISHPRESS_CAPS_PRO_FILE) . '/includes-pro/features/admin-menus/assets/js/admin-menus-pro.js',
            ['pp-capabilities-pro-admin-menu-js'], PUBLISHPRESS_CAPS_VERSION, true);
    }

    public function ajaxAddNewAdminMenu() {

        $response['status']  = 'error';
        $response['message'] = __('An error occured!', 'capabilities-pro');
        $response['content'] = '';

        // Verify nonce and capabilities
        if (empty($_POST['nonce']) || !wp_verify_nonce(sanitize_key($_POST['nonce']), 'ppc-admin-menu-nonce')) {
            $response['message'] =  __('Security check failed', 'capabilities-pro');
        } elseif (!current_user_can('manage_capabilities_admin_menus')) {
            $response['message'] =  __('Permission denied', 'capabilities-pro');
        } else {
            $form_menu_type      = !empty($_POST['form_menu_type']) ? sanitize_text_field($_POST['form_menu_type']) : '';
            $menu_type   = !empty($_POST['menu_type']) ? sanitize_text_field($_POST['menu_type']) : '';
            $menu_position = !empty($_POST['menu_position']) ? sanitize_text_field($_POST['menu_position']) : 0;
            $menu_position_after    = !empty($_POST['menu_position_after']) ? sanitize_text_field($_POST['menu_position_after']) : '';
            $menu_parent    = !empty($_POST['menu_parent']) ? sanitize_text_field($_POST['menu_parent']) : '';
            $menu_data        = !empty($_POST['menu_data']) ? map_deep($_POST['menu_data'], 'sanitize_text_field') : [];
            $menu_order        = !empty($_POST['menu_order']) ? map_deep($_POST['menu_order'], 'sanitize_text_field') : [];
            $separator_color   = !empty($_POST['separator_color']) ? sanitize_hex_color(wp_unslash($_POST['separator_color'])) : '';

            $custom_admin_menus = !empty(get_option('ppc_admin_menus_custom_menus')) ? (array) get_option('ppc_admin_menus_custom_menus', []) : [];

            $raw_url = is_array($menu_data) ? ($menu_data[2] ?? '') : '';
            if (!is_string($raw_url) || $raw_url === '' || !in_array($menu_type, ['menu', 'submenu'], true)) {
                $response['message'] = __('Invalid custom menu.', 'capabilities-pro');
                wp_send_json($response);
                return;
            }

            $url = pp_capabilities_normalize_custom_admin_menu_url($raw_url);
            $group = $menu_type === 'menu' ? 'menus' : 'submenus';
            if (pp_capabilities_find_custom_admin_menu_key($url, (array) ($custom_admin_menus[$group] ?? [])) !== null) {
                $response['message'] = __('A custom menu with this URL already exists.', 'capabilities-pro');
                wp_send_json($response);
                return;
            }

            $menu_data[2] = $url;
            $new_menu = [
                'form_menu_type' => $form_menu_type,
                'menu_type' => $menu_type,
                'menu_position' => $menu_position,
                'menu_position_after' => $menu_position_after,
                'menu_data' => $menu_data,
            ];

            if ($separator_color) {
                $new_menu['separator_color'] = $separator_color;
            }

            if ($menu_type === 'submenu') {
                $new_menu['menu_parent'] = pp_capabilities_normalize_custom_admin_menu_url($menu_parent);
            }
            $custom_admin_menus[$group][$url] = $new_menu;

            if ($raw_url !== $url) {
                $normalized_order = [];
                foreach ($menu_order as $parent => $children) {
                    $parent_key = $menu_type === 'menu' && $parent === $raw_url ? $url : $parent;
                    $normalized_order[$parent_key] = array_map(
                        static function ($child) use ($raw_url, $url) {
                            return $child === $raw_url ? $url : $child;
                        },
                        (array) $children
                    );
                }
                $menu_order = $normalized_order;
            }

            // update new menu
            update_option('ppc_admin_menus_custom_menus', $custom_admin_menus);

            // update menu order
            update_option('ppc_admin_menus_order', $menu_order);

            // Force the next request to rebuild its menu snapshots with the new item.
            Admin_Menus_Filters::instance()->clearStoredData();

            $response['status']  = 'success';
            $response['redirect']  = admin_url('admin.php?page=pp-capabilities-admin-menus');
            $response['message'] = __('New menu added successfully. Reloading page...', 'capabilities-pro');
        }

        wp_send_json($response);
    }

}

new AdminMenusPro();
