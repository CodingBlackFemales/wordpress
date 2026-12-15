<?php
defined('ABSPATH') || exit;

class RevisionaryWPMLTM {
    function __construct() {
        if (!defined('PP_REVISIONS_DISABLE_WPMLTM_INTEGRATION')) {
            add_action('revision_applied', [$this, 'flagTranslationsAfterRevision']);
        }

        if (is_admin()) {
            if (!empty($_REQUEST['rvy_wpml_sync_needs_update'])) {
                if (!current_user_can('manage_options')) {
                    wp_die('', '', ['response' => 403]);
                }

                check_admin_referer('wpml-sync-update');
                $this->transManageSyncNeedsUpdate();
            }

            if (isset($_REQUEST['needs_update_sync_done'])) {
                add_action('all_admin_notices', [$this, 'confirmationNotice']);
            }

            if (!defined('PP_REVISIONS_DISABLE_WPMLTM_INTEGRATION')) {
                add_filter('wpml_tm_dashboard_post_statuses', [$this, 'fltDashboardStatuses']);

                if (!empty($_GET['page']) && (false !== strpos(sanitize_text_field(wp_unslash($_GET['page'])), 'wpml-translation-management')) && empty($_POST)) {
                    add_filter('get_post_status', [$this, 'fltTMgetStatus'], 10, 2);

                    add_action('rvy_init', [$this, 'actRvyInit']);
                }
            }
        }
    }

    public function fltDashboardStatuses($statuses) {
        foreach(rvy_revision_statuses() as $status) {
            if ($status_obj = get_post_status_object($status)) {
                $statuses[$status] = $status_obj->label;
            }
        }

        return $statuses;
    }

    public function fltTMgetStatus($status, $post) {
        if (rvy_in_revision_workflow($post) && rvy_is_revision_status($post->post_mime_type)) {
            if ('draft-revision' != $post->post_mime_type) {
                $status = $post->post_mime_type;
            }
        }

        return $status;
    }

    public function actRvyInit() {
        global $revisionary;

        $revisionary->is_revisions_query = true;
    }

    public function flagTranslationsAfterRevision($post_id) {
        // WPML handles this through save_post when Revisions runs the normal update actions.
        if (rvy_get_option('trigger_post_update_actions') && !defined('RVY_NO_SAVE_POST_ACTION')) {
            return;
        }

        $post_type = get_post_type($post_id);
        if (!$post_type) {
            return;
        }

        global $wpdb;

        // Limit the fallback to existing translations of the original post just updated.
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "UPDATE {$wpdb->prefix}icl_translation_status st"
                . " INNER JOIN {$wpdb->prefix}icl_translations t ON t.translation_id = st.translation_id"
                . " INNER JOIN {$wpdb->prefix}icl_translations source_t ON source_t.trid = t.trid"
                . " AND source_t.element_type = t.element_type AND source_t.source_language_code IS NULL"
                . " INNER JOIN $wpdb->posts AS source_p ON source_p.ID = source_t.element_id"
                . " INNER JOIN $wpdb->posts AS trans_p ON trans_p.ID = t.element_id"
                . " SET st.needs_update = 1"
                . " WHERE source_t.element_id = %d AND source_t.element_type = %s"
                . " AND t.source_language_code IS NOT NULL AND st.needs_update = 0"
                . " AND source_p.post_modified_gmt > trans_p.post_modified_gmt",
                $post_id,
                "post_{$post_type}"
            )
        );
    }

    public function transManageSyncNeedsUpdate() {
        global $wpdb;

        /*
        - Find the original post through the WPML translation group.
        - Flag each translation whose post_modified_gmt is older than the original's.
        */

        $new_flagged = 0;

        if (!$flagged_posts = get_option('_revisionary_wpml_flagged_posts')) {
            $flagged_posts = [];
        }

        if (!$flagged_post_ids = get_option('_revisionary_wpml_flagged_post_ids')) {
            $flagged_post_ids = [];
        }

        $revision_statuses = array_diff(array_map('sanitize_key', rvy_revision_statuses()), ['draft-revision']);
        $revision_status_csv = implode("','", $revision_statuses);

        foreach(get_post_types(['public' => true]) as $post_type) {
            $translations = $wpdb->get_results(         // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "SELECT t.translation_id, source_p.ID AS source_post_id FROM {$wpdb->prefix}icl_translations t"
                    . " INNER JOIN {$wpdb->prefix}icl_translations source_t ON source_t.trid = t.trid"
                    . " AND source_t.element_type = t.element_type AND source_t.source_language_code IS NULL"
                    . " INNER JOIN $wpdb->posts AS source_p ON source_p.ID = source_t.element_id"
                    . " INNER JOIN $wpdb->posts AS trans_p ON trans_p.ID = t.element_id"
                    . " INNER JOIN {$wpdb->prefix}icl_translation_status st ON st.translation_id = t.translation_id "
                    . " WHERE t.element_type = %s AND t.source_language_code IS NOT NULL"
                    . " AND source_p.post_status NOT IN ('$revision_status_csv') AND st.needs_update != 1" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The list contains only sanitized status keys.
                    . " AND source_p.post_modified_gmt > trans_p.post_modified_gmt",  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "post_{$post_type}"
                )
            );

            foreach($translations as $translation) {
                $new_flagged++;
                $flagged_posts[$translation->translation_id] = true;
                $flagged_post_ids[$translation->source_post_id] = true;

                $wpdb->query(                           // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $wpdb->prepare(
                        "UPDATE {$wpdb->prefix}icl_translation_status SET needs_update = 1 WHERE translation_id = %d",
                        $translation->translation_id
                    )
                );
            }
        }

        if (!empty($new_flagged)) {
            update_option('_revisionary_wpml_flagged_posts', $flagged_posts);
            update_option('_revisionary_wpml_flagged_post_ids', $flagged_post_ids);
        }

        $redirect_url = add_query_arg(
            ['needs_update_sync_done' => $new_flagged, '_wpnonce' => wp_create_nonce('rvy-update-sync')],
            admin_url('admin.php?page=revisionary-settings')
        );
        wp_safe_redirect($redirect_url);
        exit;
    }

    function confirmationNotice() {
        if (isset($_REQUEST['needs_update_sync_done'])) {
            check_admin_referer('rvy-update-sync');
            $num_flagged = (int) $_REQUEST['needs_update_sync_done'];
        } else {
            $num_flagged = 0;
        }

        if (!empty($_REQUEST['needs_update_sync_done'])) {
            $msg = sprintf(_n( 'WPML Translation Management: %s translation flagged.', 'WPML Translation Management: %s translations flagged.', $num_flagged, 'revisionary-pro' ), $num_flagged);
        } else {
            $msg = __('WPML Translation Management: Flags already synchronized', 'revisionary-pro');
        }

        echo '<div class="notice"><p>' . esc_html($msg) . '</p></div>';
    }

}
