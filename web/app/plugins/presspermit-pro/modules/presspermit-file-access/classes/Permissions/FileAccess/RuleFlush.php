<?php
namespace PublishPress\Permissions\FileAccess;

\defined('ABSPATH') || exit;

class RuleFlush
{
    const REBUILD_HOOK = 'presspermit_external_file_rules_rebuild';

    public static function requestedFileRuleFlush()
    {
        if (defined('PRESSPERMIT_LIMIT_HTACCESS_REQUESTED_REGEN')) {
            return;
        }

        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/MaintenanceAuthorization.php');
        MaintenanceAuthorization::check('presspermit-expire-file-rules', '_pp_file_maintenance_nonce');
        $job_id = wp_generate_uuid4();
        self::saveJob($job_id, 'queued', 0);
        $scheduled = wp_schedule_single_event(time(), self::REBUILD_HOOK, [$job_id], true);
        if (is_wp_error($scheduled) || !$scheduled) {
            self::saveJob($job_id, 'failed', 0);
            wp_send_json(['error' => 'file_rules_job_not_scheduled', 'job_id' => $job_id], 503);
        }

        wp_send_json(['job_id' => $job_id, 'status' => 'queued'], 202);
    }

    private static function saveJob($job_id, $status, $attempt)
    {
        set_transient('presspermit_file_job_' . $job_id, compact('status', 'attempt'), WEEK_IN_SECONDS);
    }

    public static function runQueuedRebuild($job_id)
    {
        $job = get_transient('presspermit_file_job_' . $job_id);
        if ($job && in_array($job['status'], ['complete', 'failed'], true)) {
            return;
        }

        $attempt = 1 + (int) ($job['attempt'] ?? 0);
        self::saveJob($job_id, 'running', $attempt);

        // Schedule recovery before running so a terminated PHP process can be retried.
        $retry = false;
        if ($attempt < 3) {
            $retry = wp_schedule_single_event(time() + 300, self::REBUILD_HOOK, [$job_id], true);
        }

        try {
            $success = FileAccess::flushFileRules(['force' => true, 'prepare_incremental' => true]);
        } catch (\Throwable $error) {
            $success = false;
        }

        if (!$success && true === $retry) {
            self::saveJob($job_id, 'queued', $attempt);
            return;
        }

        self::saveJob($job_id, $success ? 'complete' : 'failed', $attempt);
        if ($success) {
            wp_clear_scheduled_hook(self::REBUILD_HOOK, [$job_id]);
        } else {
            error_log('PublishPress File Access rebuild did not complete. Use WP-CLI to retry. Job: ' . sanitize_key($job_id)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }

        do_action('presspermit_external_file_rules_rebuild_completed', $job_id, $success);
    }

    public static function requestedFlushAllFileRules($args = [])
    {
        $updated = FileAccess::flushFileRules(['regenerate_keys' => true]);

        if (!empty($args['echo'])) {
            if ($updated) {
                esc_html_e("File attachment access keys and rewrite rules were regenerated for this site (" . get_bloginfo() . ")");
            } else {
                esc_html_e('File attachment access rules could not be regenerated for this site.', 'presspermit');
            }
            echo '<br /><br />';
        }

        if (is_multisite()) {
            require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/RuleFlushBatch.php');
            $scheduled = RuleFlushBatch::start(get_current_blog_id());

            if (!empty($args['echo'])) {
                if ($scheduled) {
                    esc_html_e('Rule expiration for other network sites has been queued and will process in the background via WP-Cron.', 'presspermit');
                } else {
                    esc_html_e('A background rule-expiration batch for other sites is already in progress.', 'presspermit');
                }
            }
        }
    }

    public static function flushAllFileRules($args=[])
    {
        self::requestedFlushAllFileRules($args);
    }

    public static function expireRemoteSiteFileRules()
    {
        global $wpdb;

        // phpcs Note: Direct query on posts table during admin operation for efficient and reliable bulk deletion of postmeta

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query("DELETE FROM $wpdb->postmeta WHERE meta_key = '_rs_file_key'");
        \PublishPress\Permissions\FileAccess::expireFileRules();
        update_option('presspermit_regenerate_file_keys', true);
    }

    // remove rules from every .htaccess file in the wp-MU "files" folders
    public static function clearAllFileRules()
    {
        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/RewriteRules.php');

        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $id) {
            switch_to_blog($id);
            try {
                if (RewriteRules::updateSiteFileRules(['include_pp_rules' => false])) {
                    delete_option('presspermit_file_rules_expired');
                }
            } finally {
                restore_current_blog();
            }
        }
    }
}
