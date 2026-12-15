<?php
namespace PublishPress\Permissions;

\defined('ABSPATH') || exit;

class CompatHooks
{
    var $doing_nav_menu = false;
    var $doing_beaver_layout = false;

    function __construct() 
    {
        require_once(PRESSPERMIT_COMPAT_ABSPATH . '/db-config.php');
        
        // Advanced Custom Fields
        if (class_exists('ACF') && $this->isModuleEnabled('acf_compatibility')) {
            require_once(PRESSPERMIT_COMPAT_CLASSPATH . '/ACF.php');
            new Compat\ACF();
        }

        // bbPress Forums
        if (function_exists('bbp_get_version') && $this->isModuleEnabled('bbpress_compatibility')) {
            require_once(PRESSPERMIT_COMPAT_CLASSPATH . '/BBPress.php');
            new Compat\BBPress();
        }

        // BuddyPress
        if (class_exists('BuddyPress', false) && $this->isModuleEnabled('buddypress_compatibility')) {
            require_once(PRESSPERMIT_COMPAT_CLASSPATH . '/BuddyPress.php');
            new Compat\BuddyPress();
        }

        // Co-Authors Plus
        if (defined('COAUTHORS_PLUS_VERSION')) {
            require_once(PRESSPERMIT_COMPAT_CLASSPATH . '/CoAuthors.php');
            new Compat\CoAuthors();
        }

        // The Events Calendar
        if ((defined('EVENTS_CALENDAR_PRO_FILE') || class_exists('Tribe__Events__Pro__Main')) && $this->isModuleEnabled('events_calendar_compatibility')) {
            require_once(PRESSPERMIT_COMPAT_CLASSPATH . '/TheEventsCalendar.php');
            new Compat\TheEventsCalendar();
        }

        // WooCommerce
        if (class_exists('WooCommerce') && $this->isModuleEnabled('woocommerce_compatibility')) {
            require_once(PRESSPERMIT_COMPAT_CLASSPATH . '/WooCommerce.php');
            new Compat\WooCommerce();
        }

        // WPML
        if (defined('ICL_SITEPRESS_VERSION') && $this->isModuleEnabled('wpml_compatibility')) {
            require_once(PRESSPERMIT_COMPAT_CLASSPATH . '/WPML.php');
            new Compat\WPML();
        }

        // Yoast SEO
        if (defined('WPSEO_VERSION') && $this->isModuleEnabled('yoast_seo_compatibility')) {
            require_once(PRESSPERMIT_COMPAT_CLASSPATH . '/YoastSEO.php');
            new Compat\YoastSEO();
        }

        // Elementor
        if (defined('ELEMENTOR_VERSION') && $this->isModuleEnabled('elementor_compatibility')) {
            add_filter('user_has_cap', [$this, 'fltElementorEditPostsCap'], 10, 3);
            add_action('admin_enqueue_scripts', [$this, 'elementorDocumentContext']);
            add_filter('heartbeat_received', [$this, 'refreshElementorDocumentContext'], 10, 2);
        }

        // Beaver Builder (FL Builder)
        if (defined('FL_BUILDER_VERSION') && $this->isModuleEnabled('beaver_compatibility')) {
            add_filter('presspermit_get_posts_operation', function($operation, $args) {
                if ((!defined('REST_REQUEST') || ! REST_REQUEST) && PWP::isFront() && (PWP::is_REQUEST('fl_builder') || !PWP::empty_REQUEST('page_id'))) {
                    return 'edit';
                }

                return $operation;
            }, 50, 2);
        }

        // Breakdance
        if (defined('__BREAKDANCE_VERSION')) {
            add_filter(
                'presspermit_get_posts_operation',
                function ($operation, $args) {
                    if (!PWP::empty_REQUEST('breakdance_iframe') && !PWP::empty_REQUEST('breakdance_open_document')) {
                        $operation = 'edit';
                    }
                    
                    return $operation;
                },
                10, 2
            );
        }

        // PeepSo
        if (class_exists('PeepSo')) {
            add_filter(
                'presspermit_unfiltered', 
                function($is_unfiltered, $args) {
                    if (0 === strpos(PWP::SERVER_url('REQUEST_URI'), '/peepsoajax/')) {
                        $is_unfiltered = true;
                    }
            
                    return $is_unfiltered;
                }
            , 10, 2);
        }

        // YooTheme
        if (defined('YOOTHEME_VERSION') && $this->isModuleEnabled('yootheme_compatibility')) {
            add_filter('presspermit_get_terms_filter_id_parent',
                function($do_filter, $terms, $taxonomies, $args) {
                    if (PWP::isFront()) {
                        if ($theme = wp_get_theme()) {
                            if ('YOOtheme' == $theme->Name) {
                                return false;
                            }
                            
                            if ($parent_theme = $theme->parent()) {
                                if ('YOOtheme' == $parent_theme->Name) {
                                    return false;
                                }
                            }
                        }
                    }
                    
                    return $do_filter;
                },
                10, 4
            );
        }

        // WordPress Grid Builder  ?wpgb-ajax=refresh&_news_paginator=2
        add_action('pre_get_posts', [$this, 'actSetRequiredOperation']);

        // User Posts Limit
        if (class_exists('WP_UPL')) {
            add_filter('upl_query', function($args) {
                $args['pp_unfiltered'] = true;
                return $args;
            });
        }

        add_filter(
            'presspermit_is_front', 
            function($is_front) {
                if (!is_admin() && (!defined('REST_REQUEST') || !REST_REQUEST) && !PWP::empty_REQUEST('wpgb-ajax')) {
                    return true;
                }

                if ($is_front && defined('WPB_VC_VERSION') && function_exists('vc_manager')) {
                    $vc = vc_manager();

                    if (method_exists($vc, 'mode')) {
                        if ('page_editable' == $vc->mode()) {
                            $is_front = false;
                        }
                    }
                }

                return $is_front;
            }
        );

        add_filter('presspermit_default_options', [$this, 'default_options']);

        if (is_multisite()) {
            $this->net_options();
        
            add_action('presspermit_pre_init', [$this, 'net_options']);
            add_action('presspermit_refresh_options', [$this, 'net_options']);
            add_filter('presspermit_netwide_options', [$this, 'netwide_options']);

            if (defined('PP_MULTISITE_ALLOW_UNFILTERED_HTML') && (!defined('DISALLOW_UNFILTERED_HTML') || !constant('DISALLOW_UNFILTERED_HTML'))) {
                add_filter('map_meta_cap', [$this, 'networkAllowUnfilteredHtml'], 10, 4);
            }
        }

        add_filter('presspermit_operations', [$this, 'operations']);

        add_filter('presspermit_meta_caps', [$this, 'flt_meta_caps']);
        add_filter('presspermit_exception_post_type', [$this, 'exception_post_type'], 10, 3);
        add_filter('presspermit_exception_clause', [$this, 'exception_clause'], 10, 4);
        add_filter('presspermit_additions_clause', [$this, 'additions_clause'], 20, 4);
        add_filter('presspermit_unrevisable_types', [$this, 'unrevisable_types']);
        add_filter('presspermit_has_post_additions', [$this, 'has_post_additions'], 10, 5);

        add_filter('presspermit_disabled_pattern_role_post_types', [$this, 'flt_disabled_pattern_role_post_types']);  // @todo: is this applied?
        add_filter('presspermit_default_direct_roles', [$this, 'flt_default_direct_roles']);

        add_filter('get_terms_args', [$this, 'fltGetTermsArgs'], 50, 2);

        add_filter('presspermit_unfiltered', [$this, 'fltPressPermitUnfiltered'], 10, 2);
        
        add_action('presspermit_deleted_group', [$this, 'deleted_group'], 10, 2);

        if (is_multisite()) {
            if (did_action('plugins_loaded'))
                $this->load_options();
            else
                add_action('plugins_loaded', [$this, 'load_options'], 8);  // register group type before BP Groups for UI order
        }

        // workaround for unexplained issue with Blackfyre theme's get_edit_user_link() call 
        if (defined('PP_UNFILTERED_EDIT_USERS_CAP') && PP_UNFILTERED_EDIT_USERS_CAP) {
            add_filter('user_has_cap', [$this, 'unfilter_edit_user'], 999, 3);
        }

        add_filter('wp_nav_menu_args', [$this, 'flt_nav_menu_start']);
        add_filter('wp_nav_menu', [$this, 'flt_nav_menu_end'], 10, 2);
        add_filter('fl_builder_insert_layout_render', [$this, 'flt_beaver_layout_start'], 10, 3);

        add_filter('presspermit_unfiltered', [$this, 'flt_user_unfiltered'], 10, 2);

        add_action('init', [$this, 'loadInitFilters']);
    }

    /**
     * Check if a specific integration module is enabled
     * @param string $module_id The module ID to check
     * @return bool True if module is enabled, false otherwise
     */
    private function isModuleEnabled($module_id)
    {
        $const_name = str_replace('-', '_', strtoupper($module_id));
        return !defined($const_name);
    }

    public function loadInitFilters() {
        if (PWP::isFront()) {
            require_once(PRESSPERMIT_COMPAT_CLASSPATH . '/PostFiltersFront.php');
            new Compat\PostFiltersFront();
        }
    }

    function default_options($def)
    {
        $new = [
            'topics_teaser' => 1,
            'tease_topic_replace_content' => esc_html__("[This topic requires additional permissions or membership.]", 'presspermit-pro'),
            'tease_topic_replace_other_content' => esc_html__("[...]", 'presspermit-pro'),
            'tease_topic_replace_content_anon' => esc_html__("[This topic requires site login.]", 'presspermit-pro'),
            'tease_topic_replace_other_content_anon' => esc_html__("[login required]", 'presspermit-pro'),
            'tease_reply_replace_content' => esc_html__("[This topic requires additional permissions or membership.]", 'presspermit-pro'),
            'tease_reply_replace_other_content' => esc_html__("[...]", 'presspermit-pro'),
            'tease_reply_replace_content_anon' => esc_html__("[This reply requires site login.]", 'presspermit-pro'),
            'tease_reply_replace_other_content_anon' => esc_html__("[login required]", 'presspermit-pro'),
            'forum_teaser_hide_author_link' => 1,
        ];

        if (is_multisite()) {
            $new['netwide_groups'] = 0;
        }

        return array_merge($def, $new);
    }

    function netwide_options($def)
    {
        $new = array_keys($this->default_options([]));
        return array_merge($def, $new);
    }

    function net_options()
    {
        global $wpdb;

        $pp = presspermit();

        if (empty($pp->net_options)) {
            $pp->net_options = [];
        }

        // phpcs Note: Single direct query on sitemeta table to retrieve all plugin sitemeta

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        foreach ($wpdb->get_results(
            "SELECT meta_key, meta_value FROM $wpdb->sitemeta WHERE meta_key LIKE 'presspermit_%'"
        ) as $row) {
            $pp->net_options[$row->meta_key] = $row->meta_value;
        }

        $pp->net_options = apply_filters('presspermit_net_options', $pp->net_options);
    }

    function load_options()
    {
        if (get_site_option('presspermit_netwide_groups')) {
            require_once(PRESSPERMIT_COMPAT_CLASSPATH . '/NetwideGroups.php');
            new Compat\NetwideGroups();
        }
    }

    function fltPressPermitUnfiltered($unfiltered, $args) {
        if (!empty($args['query_obj']) && !empty($args['query_obj']->tribe_is_event_venue)) {
            $unfiltered = true;
        }

        return $unfiltered;
    }

    function actSetRequiredOperation($query_obj)
    {
        static $read_operation_query_args;

        if (!isset($read_operation_query_args)) {
            // WordPress Grid Builder, PostX Grid Blocks
            $read_operation_query_args = apply_filters(
                'pp_ajax_read_actions', 
                ['wpgb-ajax', 'ultp_next_prev'], 
                $query_obj // phpcs:ignore WordPressVIPMinimum.Hooks.PreGetPosts.PreGetPosts
            );
        }

        foreach ($read_operation_query_args as $q_arg) {
            if (
            (!defined('REST_REQUEST') || !REST_REQUEST) 
            && !PWP::empty_REQUEST($q_arg)
            ) {
                // phpcs:ignore WordPressVIPMinimum.Hooks.PreGetPosts.PreGetPosts
                $query_obj->query_vars['required_operation'] = 'read';
                break;
            }
        }
    }

    public function elementorDocumentContext()
    {
        global $pagenow;
        if ('post.php' !== $pagenow || 'GET' !== ($_SERVER['REQUEST_METHOD'] ?? '') // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Compare the HTTP method only; it is not stored or rendered.
            || !isset($_GET['action'], $_GET['post']) || !is_string($_GET['action']) || !is_scalar($_GET['post']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only editor routing, followed by exact edit_post authorization.
            || 'elementor' !== sanitize_key(wp_unslash($_GET['action']))) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only editor context, authorized against its document below.
            return;
        }
        $post_id = absint(wp_unslash($_GET['post'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Exact edit_post authorization below.
        $post = get_post($post_id);
        if (!$post || 'elementor_library' === $post->post_type || !current_user_can('edit_post', $post_id)) {
            return;
        }
        $url = plugins_url('common/js/elementor-context.js', PRESSPERMIT_COMPAT_FILE);
        wp_enqueue_script('presspermit-elementor-context', $url, ['jquery', 'wp-api-fetch', 'heartbeat'], PRESSPERMIT_PRO_VERSION, false);
        wp_add_inline_script('presspermit-elementor-context', 'window.ppElementorContext = ' . wp_json_encode([
            'post' => $post_id,
            'nonce' => wp_create_nonce('pp-elementor-document_' . get_current_blog_id() . '_' . $post_id),
            'root' => rest_url(),
        ]) . ';', 'before');
    }

    public function refreshElementorDocumentContext($response, $data)
    {
        $post_id = isset($data['pp_elementor_post']) ? absint($data['pp_elementor_post']) : 0;
        $post = $post_id ? get_post($post_id) : null;
        if ($post && 'elementor_library' !== $post->post_type && current_user_can('edit_post', $post_id)) {
            $response['pp_elementor_nonce'] = wp_create_nonce('pp-elementor-document_' . get_current_blog_id() . '_' . $post_id);
        }
        return $response;
    }

    // Work around Elementor requiring edit_posts capability regardless of what post type is being edited
    function fltElementorEditPostsCap($wp_sitecaps, $orig_reqd_caps, $args = [])
    {
        global $current_user, $pagenow;

        if (
            empty($args[0])
            || !empty($wp_sitecaps['edit_posts'])
            || 'edit_posts' !== $args[0]
            || 'edit_posts' !== reset($orig_reqd_caps)
            || (int) ($args[1] ?? 0) !== (int) $current_user->ID
        ) {
            return $wp_sitecaps;
        }

        $request_method = strtoupper($_SERVER['REQUEST_METHOD'] ?? ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Compare the HTTP method only; this value is not stored or rendered.

        // Elementor asks for the primitive capability while loading an existing
        // document editor. Keep the temporary allowance on this read-only screen.
        if (
            is_admin()
            && 'GET' === $request_method
            && 'post.php' === $pagenow
            && isset($_GET['action'], $_GET['post']) && is_string($_GET['action']) && is_scalar($_GET['post']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only Elementor editor routing; post-specific edit authorization is checked below.
            && 'elementor' === sanitize_key(wp_unslash($_GET['action'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only Elementor editor routing; post-specific edit authorization is checked below.
        ) {
            $post_id = absint(wp_unslash($_GET['post'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only Elementor editor routing; post-specific edit authorization is checked below.
            $post = $post_id ? get_post($post_id) : null;

            if (
                $post
                && post_type_exists($post->post_type)
                && 'elementor_library' !== $post->post_type
                && current_user_can('edit_post', $post_id)
            ) {
                $wp_sitecaps['edit_posts'] = true;
            }

            return $wp_sitecaps;
        }

        // Elementor's globals endpoint follows the editor request. Bind its
        // clearance to that exact document and to a read-only REST request.
        if (
            defined('REST_REQUEST')
            && REST_REQUEST
            && in_array($request_method, ['GET', 'HEAD'], true)
            && function_exists('rest_get_server')
        ) {
            $rest_server = rest_get_server();
            if (method_exists($rest_server, 'get_current_route')) {
                $route = $rest_server->get_current_route();
            } else {
                global $wp;
                $route = isset($wp->query_vars['rest_route']) ? (string) $wp->query_vars['rest_route'] : '';
            }

            if ('/elementor/v1/globals' === untrailingslashit($route)) {
                $post_id = isset($_GET['_pp_elementor_post']) ? absint(wp_unslash($_GET['_pp_elementor_post'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Document nonce verified below.
                $nonce = isset($_GET['_pp_elementor_nonce']) && is_string($_GET['_pp_elementor_nonce']) ? sanitize_text_field(wp_unslash($_GET['_pp_elementor_nonce'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Document nonce verified below.
                $post = $post_id ? get_post($post_id) : null;

                if (
                    $post
                    && wp_verify_nonce($nonce, 'pp-elementor-document_' . get_current_blog_id() . '_' . $post_id)
                    && post_type_exists($post->post_type)
                    && 'elementor_library' !== $post->post_type
                    && current_user_can('edit_post', $post_id)
                ) {
                    $wp_sitecaps['edit_posts'] = true;
                }
            }
        }

        return $wp_sitecaps;
    }

    function flt_meta_caps($caps)
    {
        if (defined('PP_BBP_DELETE_VIA_MODERATION_EXCEPTION')) {
            return array_merge(
                $caps, 
                [
                    'read_forum' => 'read', 
                    'read_topic' => 'read', 
                    'read_reply' => 'read', 
                    'edit_forum' => 'edit', 
                    'edit_topic' => 'edit', 
                    'edit_reply' => 'edit', 
                    'delete_topic' => 'edit', 
                    'delete_reply' => 'edit'
                    ]
                );
        } else {
            return array_merge(
                $caps, 
                [
                    'read_forum' => 'read', 
                    'read_topic' => 'read', 
                    'read_reply' => 'read', 
                    'edit_forum' => 'edit', 
                    'edit_topic' => 'edit', 
                    'edit_reply' => 'edit', 
                    'delete_topic' => 'delete', 
                    'delete_reply' => 'delete'
                ]
            );
        }
    }

    public function networkAllowUnfilteredHtml($reqd_caps, $orig_cap, $user_id, $args)
    {
        if ('unfiltered_html' == $orig_cap && !in_array('unfiltered_html', $reqd_caps)) {
            $reqd_caps = array_diff($reqd_caps, ['do_not_allow']);
            $reqd_caps []= 'unfiltered_html';
        }

        return $reqd_caps;
    }

    function exception_post_type($post_type, $required_operation, $args)
    {
        if (in_array($post_type, ['topic', 'reply'], true))
            return 'forum';

        return $post_type;
    }

    function exception_clause($exc_clause, $operation, $post_type, $args)
    {
        // args array keys: ids, logic, src_table, via_item_source
        global $wpdb;

        if ((isset($args['via_item_source']) && ('post' == $args['via_item_source'])) 
        || (isset($args['src_table']) && ($args['src_table'] == $wpdb->posts))
        ) {
            switch ($post_type) {
                case 'topic' :
                    // Apply query parameters for Forum exceptions to Topics via post_parent clause

                    $exc_clause = "{$args['src_table']}.post_parent {$args['logic']} ('" . implode("','", $args['ids']) . "')";
                    break;

                case 'reply' :
                    // phpcs Note: Direct subquery on posts table to apply Forum exeptions to Replies

                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $exc_clause = "{$args['src_table']}.post_parent IN ( SELECT ID FROM $wpdb->posts"
                    . " WHERE {$args['src_table']}.post_parent {$args['logic']} ('" . implode("','", $args['ids']) . "') )";
                    
                    break;
            }
        }

        return $exc_clause;
    }

    function additions_clause($additions_clause, $operation, $post_type, $args)
    {
        // args array keys: _status, in_clause, src_table, via_item_source

        switch ($post_type) {
            case 'topic' :
                // Apply query parameters for Forum exceptions to Topics via post_parent clause

                $additions_clause = "{$args['src_table']}.post_parent {$args['in_clause']}";
                break;

            case 'reply' :
                global $wpdb;
                // phpcs Note: Direct subquery on posts table to apply Forum exeptions to Replies

                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $additions_clause = "{$args['src_table']}.post_parent IN ( SELECT ID FROM $wpdb->posts"
                . " WHERE post_parent {$args['in_clause']} )";

                break;
        }

        return $additions_clause;
    }

    function has_post_additions($has_additions, $additional_ids, $post_type, $post_id, $args)
    {
        switch ($post_type) {
            case 'topic' :
                $forum_id = $post_id ? get_post_field('post_parent', $post_id) : 0;
                return (!$forum_id || in_array($forum_id, $additional_ids));
                break;

            case 'reply' :
                global $wpdb;

                $forum_id = $post_id ? get_post_field('post_parent', get_post_field('post_parent', $post_id)) : 0;
                return (!$forum_id || in_array($forum_id, $additional_ids));
                break;
        }

        return $has_additions;
    }

    function unrevisable_types($unrevisable_types)
    {
        return array_merge($unrevisable_types, ['forum']);
    }

    function flt_disabled_pattern_role_post_types($types)
    {
        if (class_exists('bbPress', false)) {
            $types = array_merge($types, ['forum', 'topic', 'reply']);
        }
        return $types;
    }

    function flt_default_direct_roles($roles)
    {
        if (class_exists('bbPress', false)) {
            $roles = ['bbp_participant', 'bbp_spectator', 'bbp_moderator'];
        }
        return $roles;
    }

    function operations($operations)
    {
        return (defined('PRESSPERMIT_COLLAB_VERSION')) 
        ? array_merge($operations, ['publish_topics', 'publish_replies']) 
        : $operations;
    }

    function fltGetTermsArgs($args, $taxonomies)
    {
        if (empty($pp_terms_filter) || apply_filters('presspermit_terms_skip_filtering', $taxonomies, $args)) {
            return $args;
        }

        if (!presspermit()->isContentAdministrator() && empty($args['required_operation'])) {
            global $plugin_page;

            // support Quick Post Widget plugin
            if (!empty($args['name']) && ('quick_post_cat' == $args['name'])) {
                $args['required_operation'] = 'edit';
                $args['post_type'] = 'post';

                // support Subscribe2 plugin
            } elseif (is_admin() && !empty($plugin_page) && ('s2' == $plugin_page)) {
                $args['required_operation'] = 'read';
            }
        }

        return $args;
    }

    function deleted_group($group_id, $agent_type)
    {
        if ('pp_net_group' == $agent_type) {
            require_once(PRESSPERMIT_ABSPATH . '/library/api-legacy.php');
            ppc_delete_agent_permissions($group_id, $agent_type);

            if (is_multisite()) {
                NetworkGroupCleanupBatch::start('network_group', $group_id, get_current_blog_id());
            }
        }
    }

    function unfilter_edit_user($wp_sitecaps, $orig_reqd_caps, $args)
    {
        global $current_user;

        if ($args[1] != $current_user->ID) {
            return $wp_sitecaps;
        }

        $args = (array)$args;
        $orig_cap = reset($args);
        if ('edit_user' == $orig_cap) {
            if (in_array('edit_users', array_filter($current_user->allcaps), true)) {
                $wp_sitecaps['edit_users'] = true;
            }
        }

        return $wp_sitecaps;
    }

    public function flt_nav_menu_start($args) {
        $this->doing_nav_menu = true;
        return $args;
    }

    public function flt_nav_menu_end($items, $args) {
        $this->doing_nav_menu = false;
        return $items;
    }

    public function flt_beaver_layout_start($render, $attrs, $args) {
        $this->doing_beaver_layout = true;
        return $render;
    }

    function flt_user_unfiltered($is_unfiltered, $args) {
        if ($this->doing_nav_menu && $this->doing_beaver_layout) {
            return true;
        }

        return $is_unfiltered;
    }
}
