<?php
namespace PublishPress\Permissions\FileAccess;

\defined('ABSPATH') || exit;

class Triggers
{
    private $dirty_attachments = [];

    function __construct() {
        // Actions that may trigger file rules expiration or regen
        add_action('presspermit_init', [$this, 'actDetectFlushRequest']);
        add_action('presspermit_file_replay_cleanup', static function($key) {
            if (is_string($key) && 0 === strpos($key, 'pp_file_replay_')) {
                delete_option($key);
            }
        });
        add_action('shutdown', [$this, 'refreshDirtyAttachments'], 9);
        add_action('shutdown', [$this, 'actCheckExpirationFlag']);

        add_action('presspermit_activate', ['\PublishPress\Permissions\FileAccess', 'expireFileRules']);

        add_filter('wp_handle_upload_overrides', [$this, 'prepareUploadFilename']);

        add_action('wp_after_insert_post', [$this, 'actSavePost'], 20, 4);
        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, [$this, 'attachmentMetadataChanged'], 20, 4);
        }
        if (get_option('presspermit_file_authorization_version') !== '4') {
            FileAccess::expireFileRules();
            update_option('presspermit_file_authorization_version', '4', false);
        }

        if (!defined('PP_DISABLE_ATTACHMENT_RULES_REGEN')) {
            add_action('add_attachment', [$this, 'actSaveAttachment'], 20);
            add_action('edit_attachment', [$this, 'actSaveAttachment'], 20);
        }

        // To avoid redundant regen of uploads/.htaccess, allow main post save operation to trigger it (possibly after changing visibility)
        if (empty($_SERVER['SCRIPT_NAME']) || (false === strpos(esc_url_raw(wp_unslash($_SERVER['SCRIPT_NAME'])), 'async-upload.php'))) {
            if (!defined('PRESSPERMIT_LIMIT_HTACCESS_ATTMOD_REGEN')) {
                add_action('add_attachment', [$this, 'invalidateAttachment']);
                add_action('edit_attachment', [$this, 'invalidateAttachment']);
                add_action('delete_attachment', ['\PublishPress\Permissions\FileAccess', 'expireFileRules']);
            }
        }

        /* This trigger is not currently needed, but left as a pattern for possible third party integration issues
        add_action('presspermit_attach_media', [$this, 'actDetectPostAttachment'], 10, 2);
        */
        
        if (!defined('PRESSPERMIT_LIMIT_HTACCESS_REDIRECT_REGEN')) {
            // Preserve the opt-out for rule updates from Media Library Attach and Detach.
            add_action('wp_media_attach_action', [$this, 'actChangeAttachmentParent'], 10, 2);
        }

        // Enable additional actions
        add_filter(
            'presspermit_exception_item_deletion_hooks', 
            function()
            {
                return true;
            }
        );
        
        if (!defined('PRESSPERMIT_LIMIT_HTACCESS_EXCMOD_REGEN')) {
            // Exception insertion / removal may affect attachment access.
            add_action('presspermit_removed_exception_item', [$this, 'actRemovedExceptionItem'], 10, 2);
            add_action('presspermit_inserted_exception_item', [$this, 'actInsertedExceptionItem']);
        }

        // Option changes which trigger file rule expiration
        if (!defined('PRESSPERMIT_LIMIT_HTACCESS_OPTION_REGEN')) {
            foreach (['incremental_file_rules', 'unattached_files_private', 'attached_files_private', 'enabled_post_types', 'enabled_taxonomies'] as $option) {
                add_action("update_option_presspermit_{$option}", [$this, 'actExpireOnOptionChange'], 10, 2);
                foreach (['add_option', 'delete_option'] as $hook) {
                    add_action("{$hook}_presspermit_{$option}", ['\PublishPress\Permissions\FileAccess', 'expireFileRules'], 10, 0);
                }
            }
        }

        if (!defined('PRESSPERMIT_LIMIT_HTACCESS_OPTION_RESET_REGEN')) {
            add_action('admin_head', [$this, 'actDetectOptionsReset']);
        }
    }

    public function prepareUploadFilename($overrides)
    {
        if ($this->useAttachmentRefresh() && empty($overrides['unique_filename_callback'])) {
            $overrides = (array) $overrides;
            $overrides['unique_filename_callback'] = [$this, 'randomizeUploadFilename'];
        }
        return $overrides;
    }

    public function randomizeUploadFilename($directory, $name, $extension)
    {
        // WordPress validates the upload and supplies the extension with its leading dot.
        do {
            $filename = bin2hex(random_bytes(16)) . $extension;
        } while (file_exists(trailingslashit($directory) . $filename));

        return $filename;
    }

    private function useAttachmentRefresh()
    {
        return !is_multisite() && !defined('PP_NGINX_CFG_PATH')
            && presspermit()->getOption('incremental_file_rules');
    }

    public function invalidateAttachment($id)
    {
        if ($this->useAttachmentRefresh()) {
            $this->dirty_attachments[(int) $id] = (int) $id;
        } else {
            FileAccess::expireFileRules();
        }
    }

    function attachmentMetadataChanged($meta_id, $post_id, $key, $value)
    {
        if (in_array($key, ['_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes', '_pp_file_filtering'], true)
            && 'attachment' === get_post_type($post_id)) {
            $this->invalidateAttachment($post_id);
        }
    }

    function actSaveAttachment($attachment_id)
    {
        if ($this->useAttachmentRefresh()) {
            $this->invalidateAttachment($attachment_id);
        } else {
            FileAccess::flushFileRules();
        }
    }

    public function refreshDirtyAttachments()
    {
        if (!$this->dirty_attachments) {
            return;
        }

        $ids = array_values($this->dirty_attachments);
        if (count($ids) > 100 || !FileAccess::flushFileRules(['incremental_attachment_ids' => $ids])) {
            FileAccess::expireFileRules();
        }
    }

    function actSavePost($post_id, $post, $update, $post_before)
    {
        if (!empty(presspermit()->flags['ignore_save_post'])) {
            return;
        }

        // No need to flush file rules unless this post has at least one attachment
        global $wpdb;

        // phpcs Note: Direct query on posts table during admin operation to query to retrieve posts without further filtering

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($current_attachment_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT ID FROM $wpdb->posts WHERE post_type = 'attachment' AND post_parent = %d",
                $post_id
            )
        )) {
            require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/PostSave.php');
            PostSave::maybeFlushFileRules($post_id, ['current_attachment_ids' => $current_attachment_ids, 'post_before' => $post_before, 'post_after' => $post]);
        }
    }

    /* This trigger is not currently needed, but left as a pattern for possible third party integration issues
    function actDetectPostAttachment($attachment_id, $post_id) {
        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/PostSave.php');
        PostSave::maybeFlushFileRules($post_id);
    }
    */

    public function actChangeAttachmentParent($action, $attachment_id)
    {
        // Core fires this before clearing the attachment cache. Refresh during shutdown.
        $this->invalidateAttachment($attachment_id);
    }

    function actInsertedExceptionItem($eitem)
    {
        static $expired = null;
        if (!is_null($expired)) {
            return;
        }

        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/Analyst.php');
        if (Analyst::exceptionsAffectAttachments($eitem)) {
            $expired = true;
            FileAccess::expireFileRules();
        }
    }

    function actRemovedExceptionItem($eitem_id, $eitem)
    {
        $this->actInsertedExceptionItem($eitem);
    }

    function actExpireOnOptionChange($new_option_value, $old_option_value)
    {
        if ($old_option_value !== $new_option_value) {
            FileAccess::expireFileRules();
        }

        return $new_option_value;
    }

    function actDetectOptionsReset()
    {
        if (PWP::is_POST('presspermit_defaults')) {
            check_admin_referer('pp-update-options');

            // User asked to restore default options, so restore htaccess rule for attachment filtering (if it's not disabled)
            if (is_multisite() && Network::msBlogsRewriting()) {
                NetworkLegacy::flushMainRules();
            }

            FileAccess::expireFileRules();
        }
    }

    // Executes on init
    function actDetectFlushRequest()
    {
        if (PWP::is_GET('action', 'presspermit-expire-file-rules')) {
            require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/RuleFlush.php');
            RuleFlush::requestedFileRuleFlush();

        } elseif (PWP::is_GET('action', 'presspermit-attachment-utility')) {
            require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/UI/SettingsUtility.php');
            UI\SettingsUtility::requestedAttachFiles();
        } else {
            $this->actCheckExpirationFlag();
        }
    }

    // Executes on shutdown
    function actCheckExpirationFlag()
    {
        // Keep signed requests and cron setup from performing an automatic full rebuild.
        if (wp_doing_cron() || PWP::is_GET('action', 'presspermit-expire-file-rules')) {
            return;
        }

        // Don't process a queued regen on an Ajax request or plugin (de)activation. There are dedicated handlers for PP/PPF (de)activation.
        if (is_admin() && ((defined('DOING_AJAX') && DOING_AJAX) || presspermit()->admin()->isPluginAction())) {
            return;
        }

        if (get_transient('presspermit_file_rules_retry_delay')) {
            return;
        }

        if (defined('WP_CLI') && WP_CLI && method_exists('\WP_CLI', 'get_runner')) {
            $arguments = (array) \WP_CLI::get_runner()->arguments;
            if (['presspermit', 'file-access', 'rebuild'] === array_slice($arguments, 0, 3)) {
                return;
            }
        }

        $regen_triggered = false;
        if (!defined('PRESSPERMIT_LIMIT_HTACCESS_TRIGGER_REGEN')) {
            $regen_trigger_file = (defined('PP_FILE_REGEN_TRIGGER')) ? PP_FILE_REGEN_TRIGGER : '';
            if ($regen_triggered = $regen_trigger_file && file_exists($regen_trigger_file)) {
                @wp_delete_file($regen_trigger_file); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_unlink
            }
        }

        if (get_option('presspermit_file_rules_expired') || get_option('presspermit_file_rules_publication_pending') || $regen_triggered) {
            if ($regen_triggered) {
                FileAccess::expireFileRules();
            }
            
            $_args = [];

            if (presspermit()->getOption('regenerate_file_keys') || $regen_triggered) {
                $_args['regenerate_keys'] = true;
                update_option('presspermit_regenerate_file_keys', true);
            }

            if (FileAccess::flushFileRules($_args)) {
                if (!empty($_args['regenerate_keys'])) {
                    delete_option('presspermit_regenerate_file_keys');
                }
            }
        }
    }
}

