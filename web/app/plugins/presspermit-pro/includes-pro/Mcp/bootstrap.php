<?php
namespace PublishPress\Permissions\Mcp\Pro;

use PublishPress\Permissions\Mcp\Access;
use PublishPress\Permissions\Mcp\Registry;

\defined('ABSPATH') || exit;

// Older bundled Free versions keep working until their dependency is updated.
if (!class_exists(Registry::class) || !class_exists('PublishPress\\Permissions\\Mcp\\NativeOptions')) {
    return;
}
require_once __DIR__ . '/Memberships.php';
require_once __DIR__ . '/Circles.php';
require_once __DIR__ . '/Sync.php';
require_once __DIR__ . '/FileMaintenance.php';

function active($module)
{
    return defined('PRESSPERMIT_PRO_VERSION') && presspermit()->moduleActive($module);
}

function settings($definitions, $captions)
{
    $modules = [
        'circles' => ['access_circles_limit_revisions'],
        'file-access' => ['unattached_files_private', 'attached_files_private', 'file_access_apply_redirect', 'small_thumbnails_unfiltered'],
        'compatibility' => ['topics_teaser', 'forum_teaser_hide_author_link'],
    ];
    foreach ($modules as $module => $names) {
        if (!active($module)) {
            continue;
        }
        if ('file-access' === $module) {
            require_once PRESSPERMIT_PRO_ABSPATH . '/modules/presspermit-file-access/classes/Permissions/FileAccess/UI/SettingsTabFileAccess.php';
            $names = array_filter($names, [\PublishPress\Permissions\FileAccess\UI\SettingsTabFileAccess::class, 'optionAvailable']);
        }
        foreach ($names as $name) {
            if (array_key_exists($name, presspermit()->default_options)) {
                $definitions[$name] = ['schema' => ['type' => 'boolean'], 'label' => $captions[$name] ?? $name,
                    'default' => presspermit()->default_options[$name], 'capability' => 'pp_manage_settings'];
            }
        }
    }
    return $definitions;
}
add_filter('presspermit_mcp_setting_definitions', __NAMESPACE__ . '\settings', 10, 2);

function features($features)
{
    $features['membership'] = ['edition' => 'pro', 'active' => active('membership'), 'reads' => ['get-group'],
        'writes' => active('membership') ? ['set-group-membership'] : [], 'capabilities' => ['pp_edit_groups', 'pp_manage_members', 'list_users']];
    foreach (['circles', 'compatibility', 'file-access', 'sync'] as $module) {
        $features[$module] = ['edition' => 'pro', 'active' => active($module), 'reads' => 'circles' === $module ? ['get-settings', 'get-circles'] : ['get-settings'],
            'writes' => 'sync' === $module ? [] : ('circles' === $module ? ['update-settings', 'set-circles'] : ['update-settings'])];
    }
    foreach (['circles', 'compatibility', 'file-access', 'sync'] as $module) {
        if (!active($module) || 'sync' === $module) {
            $features[$module]['reads'] = [];
            $features[$module]['writes'] = [];
        }
    }
    if (active('sync')) {
        $features['sync']['reads'] = ['get-sync-settings', 'get-sync-plan'];
        $features['sync']['writes'] = ['update-sync-settings', 'run-sync'];
    }
    if (active('file-access')) {
        $features['file-access']['reads'][] = 'get-file-maintenance';
        $features['file-access']['writes'][] = 'run-file-maintenance';
    }
    return $features;
}
add_filter('presspermit_mcp_features', __NAMESPACE__ . '\features');

function register($registry)
{
    if (!defined('PRESSPERMIT_PRO_VERSION')) {
        return;
    }
    $sync = new Sync();
    foreach (['get-sync-settings' => false, 'update-sync-settings' => true] as $name => $write) {
        $registry->action($name, __('Permissions post-to-user synchronization settings', 'presspermit-pro'),
            __('Read global synchronization switches or pass a post_type to read its native new/existing-user switches, roles, match fields, quantity, parent and status. Use exact native names and JSON booleans/lists/integers. Templates accept discovered safe user fields. Unknown or secret metadata is rejected. Updates preserve other types, require a revision and support dry_run.', 'presspermit-pro'),
            $sync->schema($write), [$sync, $write ? 'update' : 'read'], ['pp_manage_settings', 'pp_manage_permissions', 'list_users'], !$write);
    }
    foreach (['get-sync-plan' => false, 'run-sync' => true] as $name => $write) {
        $registry->action($name, __('Synchronize existing users and posts', 'presspermit-pro'),
            __('Read get-sync-plan for an enabled existing-user synchronization scope and revision. Native synchronization may create posts, change authors, enable filtering and assign scoped author permissions. All affected users, posts, metadata and statuses must be authorized; scopes are limited to 1,000 objects. dry_run validates without writes. Read back after unconfirmed native failures.', 'presspermit-pro'),
            $sync->jobSchema($write), [$sync, $write ? 'run' : 'plan'], ['pp_manage_settings', 'pp_manage_permissions', 'list_users'], !$write, false);
    }
    $maintenance = new FileMaintenance();
    foreach (['get-file-maintenance' => false, 'run-file-maintenance' => true] as $name => $write) {
        $registry->action($name, __('Permissions file protection maintenance', 'presspermit-pro'),
            __('Preview current-site native rebuild, rotate_keys or scan_attachments maintenance and supply its revision. Active File Access, native settings permissions, upload_files and access to every affected object are required. Network legacy uploads require native administration. Keys and filesystem paths are never returned. dry_run writes nothing; rewrites report actual native write failures.', 'presspermit-pro'),
            $maintenance->schema($write), [$maintenance, $write ? 'run' : 'read'], ['pp_manage_settings', 'pp_manage_permissions', 'upload_files'], !$write, false);
    }
    $circles = new Circles();
    foreach (['get-circles' => false, 'set-circles' => true] as $name => $write) {
        $registry->action($name, __('Permissions visibility and editorial circles', 'presspermit-pro'),
            __('Read group circle rows, native exemption locks and revision before patching explicit operation/post_type/enabled rows. Circles restrict viewing or editing to content authored by fellow members; they do not grant editing capabilities. Active Pro Circles and native group/user/content permissions are required. All affected content is checked within a 1,000-object bound. dry_run writes nothing.', 'presspermit-pro'),
            $circles->schema($write), [$circles, $write ? 'update' : 'read'], ['pp_manage_permissions', 'pp_edit_groups', 'list_users'], !$write);
    }
    $membership = new Memberships();
    $registry->action('set-group-membership', __('Permissions membership schedule', 'presspermit-pro'),
        __('Read get-group and supply its revision before patching an existing custom-group member. Requires active Pro Membership, native group permissions and edit_user for the member. Uses UTC YYYY-MM-DD HH:MM:SS dates and JSON date_limited boolean. Omitted dates are preserved. dry_run saves nothing.', 'presspermit-pro'),
        $membership->schema(), [$membership, 'update'], ['pp_edit_groups', 'pp_manage_members', 'list_users'], false);
}
add_action('presspermit_mcp_register_actions', __NAMESPACE__ . '\register');

/** Include native circle restrictions in custom-group deletion authorization and revisions. */
function groupDeletionScope($scope, $id)
{
    if (is_wp_error($scope) || !active('circles')) {
        return $scope;
    }
    $circles = new Circles();
    $state = $circles->read(['id' => $id]);
    if (is_wp_error($state)) {
        return $state;
    }
    if ($state['circles']) {
        $changes = [];
        foreach ($state['circles'] as $row) {
            $changes[] = ['operation' => $row['operation'], 'post_type' => $row['post_type'], 'enabled' => false];
        }
        $checked = $circles->update(['id' => $id, 'revision' => $state['revision'], 'changes' => $changes, 'dry_run' => true]);
        if (is_wp_error($checked)) {
            return $checked;
        }
    }
    $scope['circles'] = $state['revision'];
    return $scope;
}
add_filter('presspermit_mcp_group_deletion_scope', __NAMESPACE__ . '\groupDeletionScope', 10, 2);
