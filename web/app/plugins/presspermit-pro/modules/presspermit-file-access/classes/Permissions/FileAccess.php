<?php
namespace PublishPress\Permissions;

\defined('ABSPATH') || exit;

class FileAccess {
    private static $instance = null;
    public $doing_rest = false; 

    public static function instance() {
        if ( is_null(self::$instance) ) {
            self::$instance = new FileAccess();
        }

        return self::$instance;
    }

    private function __construct()
    {
        
    }

    public static function expireFileRules()
    {
        update_option('presspermit_file_rules_expired', wp_generate_uuid4(), false);
    }

    private static function rebuildLockName()
    {
        global $wpdb;
        return 'presspermit-files-' . md5(DB_NAME . ':' . $wpdb->options);
    }

    private static function rebuildInProgress()
    {
        global $wpdb;
        return null !== $wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)', self::rebuildLockName())); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Check the current database advisory lock state.
    }

    private static function expirationGeneration()
    {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the current generation directly to avoid stale option cache values.
            "SELECT option_value FROM $wpdb->options WHERE option_name = %s",
            'presspermit_file_rules_expired'
        ));
    }

    private static function clearProcessedExpiration($generation)
    {
        global $wpdb;
        if (null !== $generation) {
            $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Delete only the generation that was processed in one atomic statement.
                "DELETE FROM $wpdb->options WHERE option_name = %s AND option_value = %s",
                'presspermit_file_rules_expired',
                $generation
            ));
        }
        wp_cache_delete('presspermit_file_rules_expired', 'options');
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');
    }

    public static function flushFileRules($args = [])
    {
        static $done;
        // Explicit maintenance can follow an earlier automatic flush in the same request.
        // The active flushing transient still prevents overlapping native writes.
        if (!empty($done) && empty($args['force'])) {
            return false;
        }
        $attachment_ids = $args['incremental_attachment_ids'] ?? [];
        if (empty($args['incremental_post_id']) && !$attachment_ids) {
            $done = true;
        }

        global $wpdb;
        $lock = self::rebuildLockName();
        if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Acquire a connection-scoped advisory lock atomically.
            return false;
        }

        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/RewriteRules.php');
        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/AttachmentFiles.php');
        $post_id = (int) ($args['incremental_post_id'] ?? 0);
        if ($post_id || $attachment_ids) {
            require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/PostSave.php');
        }
        FileAccess\AttachmentFiles::beginBuild();

        try {
            $generation = self::expirationGeneration();
            if ($attachment_ids) {
                $updated = FileAccess\PostSave::refreshRoutes($attachment_ids, true);
            } elseif ($post_id) {
                $updated = FileAccess\PostSave::refreshPostRoutes($post_id);
            } else {
                $updated = FileAccess\RewriteRules::updateSiteFileRules($args);
            }
            if ($updated && !$post_id && !$attachment_ids) {
                self::clearProcessedExpiration($generation);
                delete_transient('presspermit_file_rules_retry_delay');
            }
        } catch (FileAccess\FileRuleBuildLimit $error) {
            self::expireFileRules();
            set_transient('presspermit_file_rules_retry_delay', true, 300);
            error_log($error->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return false;
        } finally {
            FileAccess\AttachmentFiles::endBuild();
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the connection-scoped advisory lock.
        }

        return (bool) $updated;
    }

    public static function flushAllFileRules($args=[])
    {
        if (is_multisite() && (PWP::isNetworkActivated() || FileAccess\Network::networkActivating())) {
            require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/RuleFlush.php');
            FileAccess\RuleFlush::flushAllFileRules($args);
        } else {
            FileAccess::flushFileRules(['regenerate_keys' => true]);

            if (!empty($args['echo'])) {
                esc_html_e("File attachment access keys and rewrite rules were regenerated for this site.", 'presspermit');
            }
        }
    }

    public static function clearAllFileRules()
    {
        delete_option('presspermit_file_rules_expired');

        // this is important, so if a flush is in progress, schedule a shutdown function to wait it out
        if (self::rebuildInProgress()) {
            register_shutdown_function([__CLASS__, 'ruleClearingQueue']);
        } else {
            self::doClearAllFileRules();
        }
    }

    public static function ruleClearingQueue()
    {
        for ($i = 0; $i < 240; $i++) { // this is important, so let the shutdown operation wait up to 60 seconds
            if (!self::rebuildInProgress()) {
                $ok = true;
                break;
            }

            usleep(250000); // 250 milliseconds
        }

        if (!empty($ok))
            self::doClearAllFileRules();
        else {
            $log = get_option('presspermit_deactivation_log');
            if (!$log)
                $log = [];

            $log[] = current_time('mysql', 1) . ' : file_rule_flush_failed';
            update_option('presspermit_file_rules', $log);
        }
    }

    private static function doClearAllFileRules()
    {
        if (is_multisite() && PWP::isNetworkActivated()) {
            require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/RuleFlush.php');
            FileAccess\RuleFlush::clearAllFileRules();
        } else {
            require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/RewriteRules.php');
            FileAccess\RewriteRules::updateSiteFileRules(['include_pp_rules' => false]);
        }
    }

    public static function getUploadInfo()
    {
        // prevent determination and creation of date-based upload subfolders
        add_filter('option_uploads_use_yearmonth_folders', [__CLASS__, 'fltReturnFalse'], 99);
        
        $upload_info = wp_upload_dir();
        remove_filter('option_uploads_use_yearmonth_folders', [__CLASS__, 'fltReturnFalse'], 99);

        return $upload_info;
    }

    public static function fltReturnFalse($a)
    {
        return false;
    }
}
