<?php
namespace PublishPress\Permissions\Mcp\Pro;

use PublishPress\Permissions\Mcp\Access;
use PublishPress\Permissions\Mcp\Groups;
use PublishPress\Permissions\Mcp\Input;

\defined('ABSPATH') || exit;

/** Native visibility/editorial circles with bounded affected-user and content checks. */
class Circles
{
    public function schema($write)
    {
        $fields = ['id' => ['type' => 'integer', 'minimum' => 1]];
        $required = ['id'];
        if ($write) {
            $fields['changes'] = ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => Input::schema([
                'operation' => ['type' => 'string', 'enum' => ['read', 'edit']], 'post_type' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                'enabled' => ['type' => 'boolean']], ['operation', 'post_type', 'enabled'])];
            $fields['revision'] = ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'];
            $fields['dry_run'] = ['type' => 'boolean'];
            $required = array_merge($required, ['changes', 'revision']);
        }
        return Input::schema($fields, $required);
    }

    public function read($input)
    {
        $input = Input::validate($input, $this->schema(false));
        if (is_wp_error($input)) {
            return $input;
        }
        if (!active('circles') || is_wp_error(Access::requireCaps(['pp_manage_permissions']))) {
            return Access::denied();
        }
        $group = (new Groups())->read($input);
        if (is_wp_error($group)) {
            return $group;
        }
        require_once PRESSPERMIT_CIRCLES_CLASSPATH . '/DB/Groups.php';
        $stored = \PublishPress\Permissions\Circles\DB\Groups::getGroupCircles('pp_group', $input['id']);
        $types = array_values(presspermit()->getEnabledPostTypes());
        $role = 'wp_role' === $group['metagroup_type'] ? get_role($group['metagroup_id']) : null;
        $locked = [];
        foreach (['read', 'edit'] as $operation) {
            $locked[$operation] = $role && !empty($role->capabilities['pp_exempt_' . $operation . '_circle']);
        }
        $rows = [];
        foreach ($stored[$input['id']] ?? [] as $operation => $items) {
            foreach ($items as $type => $id) {
                $rows[] = ['operation' => $operation, 'post_type' => $type, 'id' => (int) $id];
            }
        }
        return ['id' => $input['id'], 'circles' => $rows, 'post_types' => $types, 'locked_operations' => (object) $locked,
            'revision' => Access::revision([$stored, $group['revision'], $locked, $types])];
    }

    public function update($input)
    {
        $input = Input::validate($input, $this->schema(true));
        if (is_wp_error($input)) {
            return $input;
        }
        $before = $this->read(['id' => $input['id']]);
        if (is_wp_error($before)) {
            return $before;
        }
        $stale = Access::stale($input['revision'], $before['revision']);
        if (is_wp_error($stale)) {
            return $stale;
        }
        $group = (new Groups())->read(['id' => $input['id']]);
        if (is_wp_error($group)) {
            return $group;
        }
        $users = array_column($group['members'], 'user_id');
        if ('wp_role' === $group['metagroup_type'] && 'wp_anon' !== $group['metagroup_id']) {
            $query = ['fields' => 'ID', 'number' => 1001];
            if ('wp_all' !== $group['metagroup_id']) {
                $query['role'] = $group['metagroup_id'];
            }
            $users = get_users($query);
        }
        if (count($users) > 1000) {
            return Input::error();
        }
        foreach ($users as $id) {
            if (!current_user_can('edit_user', (int) $id)) {
                return Access::denied();
            }
        }
        $remove = $seen = $checked_types = [];
        $add = ['read' => [], 'edit' => []];
        foreach ($input['changes'] as $change) {
            $key = $change['operation'] . ':' . $change['post_type'];
            if (isset($seen[$key]) || !in_array($change['post_type'], $before['post_types'], true)
                || !empty($before['locked_operations']->{$change['operation']})) {
                return Input::error();
            }
            $seen[$key] = true;
            if (!isset($checked_types[$change['post_type']])) {
                $type = get_post_type_object($change['post_type']);
                if (!$type || !current_user_can($type->cap->edit_others_posts) || !current_user_can($type->cap->read_private_posts)) {
                    return Access::denied();
                }
                $objects = Access::postIds([$change['post_type']]);
                if (count($objects) > 1000) {
                    return Input::error();
                }
                _prime_post_caches($objects, false, false);
                foreach ($objects as $id) {
                    if (!current_user_can('read_post', $id) || !current_user_can('edit_post', $id)) {
                        return Access::denied();
                    }
                }
                $checked_types[$change['post_type']] = true;
            }
            $existing = null;
            foreach ($before['circles'] as $row) {
                if ($row['operation'] === $change['operation'] && $row['post_type'] === $change['post_type']) {
                    $existing = $row['id'];
                }
            }
            if ($change['enabled'] && !$existing) {
                $add[$change['operation']][] = $change['post_type'];
            } elseif (!$change['enabled'] && $existing) {
                $remove[] = $existing;
            }
        }
        if (!empty($input['dry_run'])) {
            return ['dry_run' => true, 'id' => $input['id'], 'changes' => $input['changes']];
        }
        \PublishPress\Permissions\Circles\DB\Groups::applyChanges('pp_group', $input['id'], $remove, $add);
        do_action('presspermit_trigger_cache_flush');
        $after = $this->read(['id' => $input['id']]);
        if (is_wp_error($after)) {
            return Access::unconfirmed();
        }
        foreach ($input['changes'] as $change) {
            $present = false;
            foreach ($after['circles'] as $row) {
                if ($row['operation'] === $change['operation'] && $row['post_type'] === $change['post_type']) {
                    $present = true;
                }
            }
            if ($present !== $change['enabled']) {
                return Access::unconfirmed();
            }
        }
        return $after;
    }
}
