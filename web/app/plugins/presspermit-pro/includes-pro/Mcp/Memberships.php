<?php
namespace PublishPress\Permissions\Mcp\Pro;

use PublishPress\Permissions\Mcp\Access;
use PublishPress\Permissions\Mcp\Groups;
use PublishPress\Permissions\Mcp\Input;

\defined('ABSPATH') || exit;

/** Preserve native membership storage while enforcing edition and related-user access. */
class Memberships
{
    public function schema()
    {
        $date = ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$'];
        return Input::schema(['id' => ['type' => 'integer', 'minimum' => 1], 'user_id' => ['type' => 'integer', 'minimum' => 1],
            'changes' => Input::schema(['date_limited' => ['type' => 'boolean'], 'start_date_gmt' => $date, 'end_date_gmt' => $date,
                'status' => ['type' => 'string', 'enum' => ['active', 'scheduled', 'expired']]]),
            'revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'], 'dry_run' => ['type' => 'boolean']],
            ['id', 'user_id', 'changes', 'revision']);
    }

    private function validDate($value)
    {
        if ($value === PRESSPERMIT_MIN_DATE_STRING || $value === PRESSPERMIT_MAX_DATE_STRING) {
            return true;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d H:i:s') === $value;
    }

    public function update($input)
    {
        $input = Input::validate($input, $this->schema());
        if (is_wp_error($input) || !$input['changes']) {
            return is_wp_error($input) ? $input : Input::error();
        }
        if (Access::networkGroups()) {
            return Access::denied();
        }
        if (!active('membership') || is_wp_error(Access::group($input['id'], 'pp_manage_members'))
            || !current_user_can('edit_user', $input['user_id'])) {
            return Access::denied();
        }
        $before = (new Groups())->read(['id' => $input['id']]);
        if (is_wp_error($before)) {
            return $before;
        }
        if (!$before['custom_group']) {
            return Access::denied();
        }
        $stale = Access::stale($input['revision'], $before['revision']);
        if (is_wp_error($stale)) {
            return $stale;
        }
        $members = array_column($before['members'], null, 'user_id');
        if (!isset($members[$input['user_id']])) {
            return Input::error();
        }
        foreach (['start_date_gmt', 'end_date_gmt'] as $field) {
            if (isset($input['changes'][$field]) && !$this->validDate($input['changes'][$field])) {
                return Input::error();
            }
        }
        $old = $members[$input['user_id']];
        $args = array_intersect_key($input['changes'] + $old, array_flip(['date_limited', 'start_date_gmt', 'end_date_gmt', 'status']));
        if ($args['date_limited'] && (!$this->validDate($args['start_date_gmt']) || !$this->validDate($args['end_date_gmt'])
            || $args['start_date_gmt'] > $args['end_date_gmt'])) {
            return Input::error();
        }
        if ('active' === $args['status'] || 'scheduled' === $args['status']) {
            foreach (array_keys(presspermit()->getRoles($input['id'], 'pp_group')) as $role) {
                if (!Access::roleAllowed($role)) {
                    return Access::denied();
                }
            }
        }
        if (!empty($input['dry_run'])) {
            return ['dry_run' => true, 'id' => $input['id'], 'user_id' => $input['user_id'], 'changes' => (object) $args];
        }
        presspermit()->groups()->updateGroupUser($input['id'], [$input['user_id']], $args);
        do_action('presspermit_trigger_cache_flush');
        $after = (new Groups())->read(['id' => $input['id']]);
        if (is_wp_error($after)) {
            return Access::unconfirmed();
        }
        $members = array_column($after['members'], null, 'user_id');
        if (!isset($members[$input['user_id']])) {
            return Access::unconfirmed();
        }
        foreach ($args as $key => $value) {
            if ($members[$input['user_id']][$key] !== $value) {
                return Access::unconfirmed();
            }
        }
        return $after;
    }
}
