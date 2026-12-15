<?php
namespace PublishPress\Permissions\Mcp\Pro;

use PublishPress\Permissions\Mcp\Access;
use PublishPress\Permissions\Mcp\Input;

\defined('ABSPATH') || exit;

/** Current-site native file protection maintenance without exposing access keys or paths. */
class FileMaintenance
{
    public function schema($write)
    {
        $fields = ['operation' => ['type' => 'string', 'enum' => ['rebuild', 'rotate_keys', 'scan_attachments']]];
        $required = ['operation'];
        if ($write) {
            $fields['revision'] = ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'];
            $fields['dry_run'] = ['type' => 'boolean'];
            $required[] = 'revision';
        }
        return Input::schema($fields, $required);
    }

    private function access()
    {
        if (!active('file-access') || is_wp_error(Access::requireCaps(['pp_manage_settings', 'pp_manage_permissions', 'upload_files']))) {
            return Access::denied();
        }
        if (is_multisite() && (!current_user_can('manage_network_options') || get_site_option('ms_files_rewriting'))) {
            return Access::denied();
        }
        return true;
    }

    private function guardAttachment($attachment)
    {
        $uploads = wp_upload_dir();
        $url = $attachment['guid'] ?? '';
        $base = trailingslashit($uploads['baseurl']);
        $path = rawurldecode((string) wp_parse_url($url, PHP_URL_PATH));
        $id = (int) ($attachment['post_parent'] ?? 0);
        if (!str_starts_with($url, $base) || preg_match('~(?:^|/)\.\.(?:/|$)|[\x00-\x1f\\\\]~', $path)
            || wp_parse_url($url, PHP_URL_QUERY) || wp_parse_url($url, PHP_URL_FRAGMENT)
            || !current_user_can('read_post', $id) || !current_user_can('edit_post', $id)
            || !current_user_can('edit_user', (int) ($attachment['post_author'] ?? 0))) {
            throw new \RuntimeException('Native attachment scan scope is not authorized.');
        }
        foreach (get_object_taxonomies('attachment', 'objects') as $taxonomy) {
            if (!current_user_can($taxonomy->cap->assign_terms)) {
                throw new \RuntimeException('Native attachment taxonomy is not authorized.');
            }
        }
    }

    public function read($input)
    {
        $input = Input::validate($input, $this->schema(false));
        if (is_wp_error($input)) {
            return $input;
        }
        if (is_wp_error($this->access())) {
            return Access::denied();
        }
        $types = array_values(get_post_types(['public' => true, 'show_ui' => true], 'names', 'or'));
        $types[] = 'attachment';
        $ids = Access::postIds(array_values(array_unique($types)));
        if (count($ids) > 1000) {
            return Input::error();
        }
        _prime_post_caches($ids, false, true);
        $snapshot = [];
        $authorized = [];
        foreach ($ids as $id) {
            $parent = (int) wp_get_post_parent_id($id);
            foreach ([$id, $parent] as $object_id) {
                if (!$object_id || isset($authorized[$object_id])) {
                    continue;
                }
                if (!current_user_can('read_post', $object_id) || !current_user_can('edit_post', $object_id)) {
                    return Access::denied();
                }
                $authorized[$object_id] = true;
            }
            $snapshot[$id] = [(array) get_post($id), get_post_meta($id, '_wp_attached_file', true), get_post_meta($id, '_rs_file_key', true)];
        }
        $scan = null;
        if ('scan_attachments' === $input['operation']) {
            require_once PRESSPERMIT_FILEACCESS_CLASSPATH . '/UI/SettingsUtility.php';
            $scan = \PublishPress\Permissions\FileAccess\UI\SettingsUtility::attachLinkedUploads(false, false,
                ['dry_run' => true, 'return_result' => true, 'before_insert' => [$this, 'validateAttachment'], 'before_file' => [$this, 'validateAttachment']]);
            if (!is_array($scan) || $scan['found'] > 1000) {
                return Access::unconfirmed();
            }
        }
        $settings = [];
        foreach (['unattached_files_private', 'attached_files_private', 'file_access_apply_redirect', 'small_thumbnails_unfiltered', 'deactivated_modules'] as $name) {
            $settings[$name] = presspermit()->getOption($name);
        }
        $uploads = \PublishPress\Permissions\FileAccess::getUploadInfo();
        return ['operation' => $input['operation'], 'scope' => 'current_site', 'checked_objects' => count($ids),
            'new_attachments' => $scan['found'] ?? 0, 'busy' => (bool) get_transient('presspermit_flushing_file_rules'),
            'revision' => Access::revision([$snapshot, $settings, $scan, get_option('presspermit_file_htaccess_date'),
                get_option('home'), get_option('siteurl'), get_option('upload_path'), get_option('permalink_structure'), $uploads])];
    }

    public function validateAttachment($attachment)
    {
        $this->guardAttachment($attachment);
    }

    public function run($input)
    {
        $input = Input::validate($input, $this->schema(true));
        if (is_wp_error($input)) {
            return $input;
        }
        $before = $this->read(['operation' => $input['operation']]);
        if (is_wp_error($before)) {
            return $before;
        }
        $stale = Access::stale($input['revision'], $before['revision']);
        if (is_wp_error($stale)) {
            return $stale;
        }
        if ($before['busy']) {
            return Access::unconfirmed();
        }
        if (!empty($input['dry_run'])) {
            return ['dry_run' => true] + $before;
        }
        if ('scan_attachments' === $input['operation']) {
            $result = \PublishPress\Permissions\FileAccess\UI\SettingsUtility::attachLinkedUploads(false, false,
                ['return_result' => true, 'before_insert' => [$this, 'validateAttachment'], 'before_file' => [$this, 'validateAttachment']]);
            if (!is_array($result) || $result['failed']) {
                return Access::unconfirmed();
            }
            \PublishPress\Permissions\FileAccess::expireFileRules();
            return ['operation' => $input['operation'], 'created' => $result['created'], 'rules_expired' => true];
        }
        $ok = \PublishPress\Permissions\FileAccess::flushFileRules(['regenerate_keys' => 'rotate_keys' === $input['operation'], 'force' => true]);
        return $ok ? ['operation' => $input['operation'], 'completed' => true, 'scope' => 'current_site'] : Access::unconfirmed();
    }
}
