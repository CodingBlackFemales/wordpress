<?php
namespace PublishPress\Permissions\Mcp\Pro;

use PublishPress\Permissions\Mcp\Access;
use PublishPress\Permissions\Mcp\Input;
use PublishPress\Permissions\Mcp\NativeOptions;
use PublishPress\Permissions\SyncPosts\UI\SettingsTabSyncPosts;

\defined('ABSPATH') || exit;

/** Native synchronization settings with reviewed user fields and full job preflight. */
class Sync extends NativeOptions
{
    protected function definitions($scope)
    {
        require_once PRESSPERMIT_PRO_ABSPATH . '/modules/presspermit-sync/classes/Permissions/SyncPosts/UI/SettingsTabSyncPosts.php';
        $captions = (new SettingsTabSyncPosts(false))->optionCaptions([]);
        $captions += ['sync_posts_to_users_new' => __('Create posts for new users', 'presspermit-pro'),
            'sync_posts_to_users_existing' => __('Synchronize existing users', 'presspermit-pro')];
        $defs = [];
        $add = static function ($suffix, $schema, $default, $extra = []) use (&$defs, $captions) {
            $name = 'sync_posts_to_users' . $suffix;
            $defs[$name] = ['schema' => $schema, 'default' => $default, 'label' => $captions[$name] ?? $name] + $extra;
        };
        if (!$scope) {
            $add('', ['type' => 'boolean'], false, ['false' => '']);
            $add('_apply_permissions', ['type' => 'boolean'], true, ['false' => '']);
            $defs['reveal_author_col'] = ['schema' => ['type' => 'boolean'], 'default' => false, 'false' => '', 'label' => __('Display Author Column', 'presspermit-pro')];
            return $defs;
        }
        foreach (['_new', '_existing'] as $suffix) {
            $add($suffix, ['type' => 'boolean'], false, ['false' => '']);
        }
        $add('_post_field', ['type' => 'string', 'minLength' => 1, 'maxLength' => 100], 'post_title');
        $add('_user_field', ['type' => 'string', 'minLength' => 1, 'maxLength' => 500], 'display_name');
        $add('_role', ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100]], []);
        $add('_post_parent', ['type' => 'integer', 'minimum' => 0], 0);
        $add('_quantity', ['type' => 'integer', 'minimum' => 1, 'maximum' => 100], 1);
        $add('_status', ['type' => 'string', 'enum' => array_keys(SettingsTabSyncPosts::statusChoices())], 'draft');
        return $defs;
    }

    protected function authorize($scope)
    {
        if (!active('sync') || is_wp_error(Access::requireCaps(['pp_manage_settings', 'pp_manage_permissions', 'list_users']))) {
            return Access::denied();
        }
        if ($scope) {
            require_once PRESSPERMIT_PRO_ABSPATH . '/modules/presspermit-sync/classes/Permissions/SyncPosts/UI/SettingsTabSyncPosts.php';
            $type = SettingsTabSyncPosts::postTypeChoices()[$scope] ?? null;
            if (!$type
                || !current_user_can($type->cap->edit_others_posts) || !current_user_can($type->cap->create_posts)) {
                return Access::denied();
            }
        }
        return true;
    }

    private function fields($kind, $scope)
    {
        $fields = 'user' === $kind ? ['ID', 'user_login', 'user_email', 'user_nicename', 'display_name', 'first_name', 'last_name', 'nickname'] : ['post_title', 'post_name'];
        $registered = array_merge(get_registered_meta_keys($kind, ''), get_registered_meta_keys($kind, 'post' === $kind ? $scope : ''));
        foreach ($registered as $name => $args) {
            if (empty($args['single']) || !in_array($args['type'], ['string', 'integer', 'number', 'boolean'], true)
                || is_protected_meta($name, $kind) || preg_match('/pass|secret|token|credential|key|session/i', $name)) {
                continue;
            }
            $fields[] = $name;
        }
        return array_values(array_unique($fields));
    }

    private function validateFields($scope, $values)
    {
        $post_field = $values['sync_posts_to_users_post_field'];
        $user_field = $values['sync_posts_to_users_user_field'];
        if (!in_array($post_field, $this->fields('post', $scope), true)) {
            return Input::error();
        }
        $user_fields = $this->fields('user', $scope);
        if (!in_array($user_field, $user_fields, true)) {
            preg_match_all('/\[([^\]]+)\]/', $user_field, $matches);
            if (!$matches[1] || array_diff($matches[1], array_merge($user_fields, ['field_value', 'quantity_number']))) {
                return Input::error();
            }
            if (preg_replace('/[^a-zA-Z0-9\s\[\]_\-:@.]+/', '', $user_field) !== $user_field) {
                return Input::error();
            }
        }
        return true;
    }

    public function read($input)
    {
        $result = parent::read($input);
        if (is_wp_error($result)) {
            return $result;
        }
        $scope = $result['post_type'];
        $result['post_fields'] = $this->fields('post', $scope);
        $result['user_fields'] = $this->fields('user', $scope);
        $result['roles'] = array_keys(wp_roles()->roles);
        $result['roles'][] = '(any)';
        return $result;
    }

    private function requireConfigured($scope, array $changes = [])
    {
        foreach (['post_field', 'user_field', 'status'] as $suffix) {
            $name = 'sync_posts_to_users_' . $suffix;
            if (!array_key_exists($name, $changes) && !presspermit()->getTypeOption($name, $scope)) {
                return new \WP_Error('presspermit_mcp_sync_incomplete', __('Store match fields and a post status explicitly before enabling synchronization.', 'presspermit-pro'));
            }
        }
        return true;
    }
    protected function checkPatch($scope, $values, $changes)
    {
        if (!$scope) {
            // Enabling automatic permission grants must authorize every configured scope.
            if ((!empty($changes['sync_posts_to_users']) && !presspermit()->getOption('sync_posts_to_users'))
                || (!empty($changes['sync_posts_to_users_apply_permissions']) && !presspermit()->getOption('sync_posts_to_users_apply_permissions'))) {
                $maps = array_merge(array_filter((array) presspermit()->getOption('sync_posts_to_users_new')), array_filter((array) presspermit()->getOption('sync_posts_to_users_existing')));
                foreach (array_keys(array_filter($maps)) as $type) {
                    $state = $this->read(['post_type' => $type]);
                    if (is_wp_error($state)) {
                        return $state;
                    }
                    $current = [];
                    foreach ((array) $state['settings'] as $name => $row) {
                        $current[$name] = $row['value'];
                    }
                    $configured = $this->requireConfigured($type);
                    if (is_wp_error($configured)) {
                        return $configured;
                    }
                    $check = $this->preflight($type, $current, !empty($values['sync_posts_to_users_apply_permissions']));
                    if (is_wp_error($check)) {
                        return $check;
                    }
                }
            }
            return true;
        }
        if (!empty($values['sync_posts_to_users_new']) || !empty($values['sync_posts_to_users_existing'])) {
            $configured = $this->requireConfigured($scope, $changes);
            if (is_wp_error($configured)) {
                return $configured;
            }
        }
        $check = $this->preflight($scope, $values, (bool) presspermit()->getOption('sync_posts_to_users_apply_permissions'));
        return is_wp_error($check) ? $check : true;
    }

    private function preflight($scope, $values, $apply_permissions)
    {
        $fields = $this->validateFields($scope, $values);
        if (is_wp_error($fields)) {
            return $fields;
        }
        $roles = $values['sync_posts_to_users_role'];
        if (count($roles) !== count(array_unique($roles)) || array_diff($roles, array_merge(array_keys(wp_roles()->roles), ['(any)']))) {
            return Input::error();
        }
        if (($values['sync_posts_to_users_new'] || $values['sync_posts_to_users_existing']) && !$roles) {
            return Input::error();
        }
        $type = get_post_type_object($scope);
        $status = $values['sync_posts_to_users_status'];
        if (in_array($status, ['publish', 'private'], true) && !current_user_can($type->cap->publish_posts)) {
            return Access::denied();
        }
        if ($apply_permissions && (!Access::roleAllowed('author:post:' . $scope) || !current_user_can($type->cap->read_private_posts))) {
            return new \WP_Error('presspermit_mcp_sync_role_denied', __('The native scoped author role cannot be granted by this session.', 'presspermit-pro'));
        }
        if ($apply_permissions) {
            $filtering = new \PublishPress\Permissions\Mcp\ContentTypes();
            $state = $filtering->read(['scope' => 'post_types']);
            if (is_wp_error($state)) {
                return $state;
            }
            $types = array_column($state['types'], null, 'name');
            if (empty($types[$scope]['enabled'])) {
                $preview = $filtering->update(['scope' => 'post_types', 'revision' => $state['revision'],
                    'changes' => [['name' => $scope, 'enabled' => true]], 'dry_run' => true]);
                if (is_wp_error($preview)) {
                    return $preview;
                }
            }
            $groups = presspermit()->groups()->getGroups('pp_group', ['limit' => 1001]);
            if (count($groups) > 1000) {
                return Input::error();
            }
            foreach ($groups as $id => $group) {
                if ('wp_role' === $group->metagroup_type && in_array($group->metagroup_id, $roles, true)
                    && is_wp_error(Access::group((int) $id))) {
                    return Access::denied();
                }
            }
        }
        $parent = $values['sync_posts_to_users_post_parent'];
        if ($parent && (!$type->hierarchical || !get_post($parent) || get_post_type($parent) !== $scope || !current_user_can('read_post', $parent) || !current_user_can('edit_post', $parent))) {
            return Access::denied();
        }
        \PublishPress\Permissions\SyncPosts::userSync();
        $engine = \PublishPress\Permissions\SyncPosts\UserSync::class;
        $selection = $engine::selectUsers($scope, $values['sync_posts_to_users_user_field'], $roles, 0, '', 1001);
        if (!is_array($selection['users']) || count($selection['users']) > 1000) {
            return Input::error();
        }
        $users = [];
        foreach ($selection['users'] as $user) {
            if (!is_object($user) || empty($user->ID) || false === filter_var($user->ID, FILTER_VALIDATE_INT)) {
                return Input::error();
            }
            $users[] = (int) $user->ID;
        }
        if (count($users) !== count(array_unique($users))) {
            return Input::error();
        }
        $selection['posts'] = $engine::selectPosts($scope, $values['sync_posts_to_users_post_field'], 1001);
        $posts = $apply_permissions ? Access::postIds([$scope]) : array_map(static function ($row) { return (int) $row->ID; }, $selection['posts']);
        if (count($selection['posts']) > 1000 || count($posts) > 1000 || count($users) * $values['sync_posts_to_users_quantity'] > 1000) {
            return Input::error();
        }
        $selected = $values['sync_posts_to_users_user_field'];
        preg_match_all('/\\[([^\\]]+)\\]/', $selected, $matches);
        $used = $matches[1] ?: [$selected];
        $user_fields = array_intersect($this->fields('user', $scope), array_merge($used, ['ID', 'display_name']));
        cache_users($users);
        _prime_post_caches($posts, false, true);
        $user_state = $post_state = [];
        foreach ($users as $id) {
            if (!current_user_can('edit_user', (int) $id)) {
                return new \WP_Error('presspermit_mcp_sync_user_denied', 'A related synchronization user cannot be edited.');
            }
            $user = get_userdata($id);
            $data = [];
            foreach ($user_fields as $field) {
                if (!in_array($field, ['ID', 'user_login', 'user_email', 'user_nicename', 'display_name'], true)
                    && !current_user_can('edit_user_meta', (int) $id, $field)) {
                    return new \WP_Error('presspermit_mcp_sync_meta_denied', 'A selected synchronization user field is not authorized.');
                }
                $data[$field] = $user->$field;
            }
            $user_state[$id] = [$user->roles, $data];
        }
        foreach ($posts as $id) {
            if (!current_user_can('read_post', $id) || !current_user_can('edit_post', $id)
                || (!in_array($values['sync_posts_to_users_post_field'], ['post_title', 'post_name'], true)
                    && !current_user_can('edit_post_meta', $id, $values['sync_posts_to_users_post_field']))) {
                return new \WP_Error('presspermit_mcp_sync_post_denied', 'A related synchronization post or match field cannot be edited.');
            }
            $post_state[$id] = [(array) get_post($id), get_post_meta($id, $values['sync_posts_to_users_post_field'], true)];
        }
        return ['users' => array_map('intval', $users), 'posts' => array_map('intval', $posts),
            'selection' => $selection, 'revision' => Access::revision([$values, $user_state, $post_state, $apply_permissions, $selection])];
    }

    public function jobSchema($write)
    {
        $fields = ['post_type' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100]];
        $required = ['post_type'];
        if ($write) {
            $fields['revision'] = ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'];
            $fields['dry_run'] = ['type' => 'boolean'];
            $required[] = 'revision';
        }
        return Input::schema($fields, $required);
    }

    private function jobState($post_type)
    {
        $settings = $this->read(['post_type' => $post_type]);
        if (is_wp_error($settings)) {
            return $settings;
        }
        $values = [];
        foreach ((array) $settings['settings'] as $name => $row) {
            $values[$name] = $row['value'];
        }
        if (!presspermit()->getOption('sync_posts_to_users') || !$values['sync_posts_to_users_existing']) {
            return Access::denied();
        }
        foreach (['post_field', 'user_field', 'status'] as $suffix) {
            if (!presspermit()->getTypeOption('sync_posts_to_users_' . $suffix, $post_type)) {
                return new \WP_Error('presspermit_mcp_sync_incomplete', __('Save explicit match fields and a post status before running synchronization.', 'presspermit-pro'));
            }
        }
        $scope = $this->preflight($post_type, $values, (bool) presspermit()->getOption('sync_posts_to_users_apply_permissions'));
        if (is_wp_error($scope)) {
            return $scope;
        }
        return ['settings' => $settings, 'values' => $values, 'scope' => $scope];
    }

    private function jobPlan($state)
    {
        return ['post_type' => $state['settings']['post_type'], 'user_count' => count($state['scope']['users']),
            'existing_post_count' => count($state['scope']['posts']),
            'maximum_new_posts' => count($state['scope']['users']) * $state['values']['sync_posts_to_users_quantity'],
            'revision' => Access::revision([$state['settings']['revision'], $state['scope']['revision']])];
    }

    public function plan($input)
    {
        $input = Input::validate($input, $this->jobSchema(false));
        if (is_wp_error($input)) {
            return $input;
        }
        $state = $this->jobState($input['post_type']);
        return is_wp_error($state) ? $state : $this->jobPlan($state);
    }
    public function run($input)
    {
        $input = Input::validate($input, $this->jobSchema(true));
        if (is_wp_error($input)) {
            return $input;
        }
        $state = $this->jobState($input['post_type']);
        if (is_wp_error($state)) {
            return $state;
        }
        $plan = $this->jobPlan($state);
        $stale = Access::stale($input['revision'], $plan['revision']);
        if (is_wp_error($stale)) {
            return $stale;
        }
        if (!empty($input['dry_run'])) {
            return ['dry_run' => true] + $plan;
        }
        $counts = null;
        $done = static function ($type, $updated, $inserted) use (&$counts, $input) {
            if ($type === $input['post_type']) {
                $counts = ['updated' => (int) $updated, 'created' => (int) $inserted];
            }
        };
        $allowed_users = array_fill_keys($state['scope']['users'], true);
        $allowed_posts = array_fill_keys($state['scope']['posts'], true);
        $expected_write = null;
        $guard = static function ($post, $user_id) use ($input, $allowed_users, $allowed_posts, &$expected_write) {
            $type = get_post_type_object($input['post_type']);
            if (!isset($allowed_users[$user_id]) || (!empty($post['ID']) && !isset($allowed_posts[(int) $post['ID']]))
                || !get_userdata($user_id) || !current_user_can('edit_user', $user_id)
                || !current_user_can($type->cap->create_posts)
                || (!empty($post['ID']) && (!current_user_can('edit_post', $post['ID']) || !current_user_can('read_post', $post['ID'])))
                || (!empty($post['post_type']) && $post['post_type'] !== $type->name)
                || (!empty($post['post_parent']) && !current_user_can('edit_post', $post['post_parent']))
                || (!empty($post['post_status']) && (!get_post_status_object($post['post_status'])
                    || ((get_post_status_object($post['post_status'])->public || get_post_status_object($post['post_status'])->private)
                        && !current_user_can($type->cap->publish_posts))))) {
                throw new \RuntimeException('Native synchronization authorization changed.');
            }
            $expected_write = ['ID' => (int) ($post['ID'] ?? 0), 'user_id' => (int) $user_id];
        };
        $post_guard = static function ($data, $postarr) use (&$expected_write, $guard, $input) {
            if (null === $expected_write) {
                return $data;
            }
            $expected = $expected_write;
            $expected_write = null;
            $id = (int) ($postarr['ID'] ?? 0);
            if ($id !== $expected['ID'] || (int) $data['post_author'] !== $expected['user_id'] || $data['post_type'] !== $input['post_type']) {
                throw new \RuntimeException('Native synchronization changed the approved target.');
            }
            $guard($data + ['ID' => $id], $expected['user_id']);
            $expected_write = null;
            return $data;
        };
        add_filter('wp_insert_post_data', $post_guard, PHP_INT_MAX, 2);
        add_action('presspermit_sync_posts_to_users_done', $done, 10, 3);
        try {
            \PublishPress\Permissions\SyncPosts::userSync()->syncPostsToUsers(['post_types' => [$input['post_type']], 'before_write' => $guard, 'selection' => [$input['post_type'] => $state['scope']['selection']]]);
        } finally {
            remove_action('presspermit_sync_posts_to_users_done', $done, 10);
            remove_filter('wp_insert_post_data', $post_guard, PHP_INT_MAX);
        }
        do_action('presspermit_trigger_cache_flush');
        return null === $counts ? Access::unconfirmed() : ['post_type' => $input['post_type']] + $counts;
    }
}
