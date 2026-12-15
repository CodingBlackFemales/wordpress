<?php
namespace PublishPress\Permissions\FileAccess;

\defined('ABSPATH') || exit;

class PostSave
{
    public static function maybeFlushFileRules($object_id, $args = [])
    {
        $defaults = ['current_attachment_ids' => false, 'check_status' => true];
        foreach (array_keys($defaults) as $var) {
            $$var = (isset($args[$var])) ? $args[$var] : $defaults[$var];
        }

        $flush_rules = false;

        $object_type = get_post_field('post_type', $object_id);

        if ($check_status && isset($args['post_before'], $args['post_after'])) {
            $before = $args['post_before'];
            $after = $args['post_after'];
            $flush_rules = !defined('PRESSPERMIT_LIMIT_HTACCESS_STATUS_REGEN')
                && ($before->post_status !== $after->post_status || $before->post_type !== $after->post_type);
        }

        // if exceptions were modified for this object, regenerate file filtering rules
        if (did_action('pp_inserted_exception_item') || did_action('pp_removed_exception_items')) {
            if (!defined('PRESSPERMIT_LIMIT_HTACCESS_EXCEPTION_REGEN')) {
                $flush_rules = true;
            }
        }

        global $wpdb;
        if (!is_array($current_attachment_ids)) {
            // phpcs Note: Direct query on posts table during low-level filtering operation to query to retrieve posts without further filtering

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $current_attachment_ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT ID FROM $wpdb->posts WHERE post_type = 'attachment' AND post_parent = %d",
                    $object_id
                )
            );
        }

        // proceed to logging attachment ids and assigned terms even if flush_rules flag is already set
        $last_attachment_ids = (array)get_post_meta($object_id, '_last_attachment_ids', true);

        // if attachment ids have changed since last post update, regenerate file filtering rules
        if (!$flush_rules && (array_diff($last_attachment_ids, $current_attachment_ids) || array_diff($current_attachment_ids, $last_attachment_ids))) {
            if (!defined('PRESSPERMIT_LIMIT_HTACCESS_ATTACHMENT_REGEN')) {
                $flush_rules = true;
            }
        }

        if ($current_attachment_ids || $last_attachment_ids)
            update_post_meta($object_id, '_last_attachment_ids', $current_attachment_ids);

        // if terms assignment has changed, regenerate file filtering rules
        $last_terms = [];
        foreach (presspermit()->getEnabledTaxonomies(compact('object_type')) as $taxonomy) {
            if (!$flush_rules) {
                $last_terms = (array)get_post_meta($object_id, "_last_{$taxonomy}_ids", true);
                foreach (array_keys($last_terms) as $_key) {
                    if (is_object($last_terms[$_key]))  // storage was fixed in PPFF 2.1.2-beta
                        $last_terms[$_key] = $last_terms[$_key]->term_id;
                    else
                        break;
                }
            }

            $current_terms = wp_get_object_terms($object_id, $taxonomy, ['fields' => 'ids']);

            if (!$flush_rules && (array_diff($last_terms, $current_terms) || array_diff($current_terms, $last_terms))) {
                if (!defined('PRESSPERMIT_LIMIT_HTACCESS_TERM_REGEN')) {
                    $flush_rules = true;
                }
            }

            update_post_meta($object_id, "_last_{$taxonomy}_ids", $current_terms);
        }

        if ($flush_rules) {
            if (!empty($args['post_before'])
                && $args['post_before']->post_type === $object_type
                && presspermit()->getOption('incremental_file_rules')
                && $current_attachment_ids
                && !array_diff($last_attachment_ids, $current_attachment_ids)
                && FileAccess::flushFileRules(['incremental_post_id' => $object_id])) {
                return;
            }

            FileAccess::expireFileRules();
        }
    }

    public static function refreshPostRoutes($post_id)
    {
        global $wpdb;

        // Read only attachments belonging to the selected post.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM $wpdb->posts WHERE post_type = 'attachment' AND post_parent = %d LIMIT 101",
            $post_id
        ));

        if ($wpdb->last_error || !is_array($ids)) {
            return false;
        }

        if (!$ids) {
            return true;
        }

        return self::refreshRoutes($ids);
    }

    public static function refreshRoutes(array $ids, $refresh_inventory = false)
    {
        if (count($ids) > 100 || defined('PP_NGINX_CFG_PATH') || is_multisite()
            || get_option('presspermit_file_rules_expired')
            || get_option('presspermit_file_rules_publication_pending')
            || !get_option('presspermit_file_htaccess_date')) {
            return false;
        }

        $explicit = get_option('presspermit_file_explicit_owners', null);
        $owners = get_option('presspermit_protected_file_owners', null);
        if (!is_array($explicit) || !is_array($owners)) {
            return false;
        }

        $paths_by_id = get_option('presspermit_file_attachment_paths', null);
        if (!is_array($paths_by_id) || (!$refresh_inventory && array_diff($ids, array_keys($paths_by_id)))) {
            return false;
        }

        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/Analyst.php');
        $protected = Analyst::identifyProtectedAttachments($ids);
        $inventory_args = [];
        if ($refresh_inventory) {
            $old_explicit = $explicit;
            $old_inventory = $paths_by_id;
            foreach ($ids as $id) {
                AttachmentFiles::checkBudget();
                $attachment = get_post($id);
                if (!$attachment || 'attachment' !== $attachment->post_type) {
                    return false;
                }

                $guid = isset($protected[$id]) ? $protected[$id]->guid : $attachment->guid;
                $known = AttachmentFiles::paths($id, $guid, false);
                $paths = AttachmentFiles::paths($id, $guid);
                if (!$known || array_diff($paths_by_id[$id] ?? [], $paths)) {
                    // Reconcile removed paths and deletions through the full ownership scan.
                    return false;
                }

                if (array_diff(array_keys($explicit, (int) $id, true), $known)) {
                    return false;
                }

                sort($paths, SORT_STRING);
                $old_paths = $paths_by_id[$id] ?? [];
                sort($old_paths, SORT_STRING);
                $new_paths = array_fill_keys($paths, true);
                foreach ($paths_by_id as $other_id => $other_paths) {
                    AttachmentFiles::checkBudget();
                    if ((int) $other_id !== (int) $id && array_intersect_key($new_paths, array_fill_keys($other_paths, true))) {
                        return false;
                    }
                }

                foreach ($known as $path) {
                    if (isset($explicit[$path]) && (int) $explicit[$path] !== (int) $id) {
                        return false;
                    }
                    $explicit[$path] = (int) $id;
                }
                if ($paths !== $old_paths) {
                    $paths_by_id[$id] = $paths;
                }
            }
            if ($explicit !== $old_explicit || $paths_by_id !== $old_inventory) {
                $inventory_args = ['incremental_explicit' => $explicit, 'incremental_paths' => $paths_by_id];
            }
        }

        $affected = array_fill_keys($ids, true);
        $updated = $owners;
        foreach ($owners as $path => $owner) {
            AttachmentFiles::checkBudget();
            if (isset($affected[$owner])) {
                unset($updated[$path]);
            }
        }

        foreach ($protected as $attachment) {
            $id = (int) $attachment->ID;
            if ('0' === (string) get_post_meta($id, '_pp_file_filtering', true)) {
                continue;
            }

            foreach ($paths_by_id[$id] as $path) {
                AttachmentFiles::checkBudget();
                if (array_key_exists($path, $explicit) && $explicit[$path] && $explicit[$path] !== $id) {
                    continue;
                }

                $owner = $explicit[$path] ?? $id;
                if (isset($updated[$path]) && $updated[$path] !== $owner) {
                    // A full inventory can resolve collisions with other attachments.
                    return false;
                }
                $updated[$path] = $owner;
            }
        }

        if (!$inventory_args && $updated == $owners) {
            return true;
        }

        return RewriteRules::updateSiteFileRules(['incremental_owners' => $updated] + $inventory_args);
    }
}
