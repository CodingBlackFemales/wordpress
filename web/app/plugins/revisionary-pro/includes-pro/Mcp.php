<?php

/** Pro-native extensions to the shared Revisions abilities. */

namespace PublishPress\Revisions\Mcp;

\defined('ABSPATH') || exit;
if (!class_exists(Registry::class)) {
    return;
}
class Pro
{
    public static function settings(): void
    {
        if (!class_exists('RevisionaryProSettingsUI')) {
            require_once REVISIONARY_PRO_ABSPATH . '/includes-pro/SettingsProUI.php';
            new \RevisionaryProSettingsUI();
        }
    }
    public static function register(): void
    {

        if (!Registry::pro()) {
            return;
        }
        $scope = ['type' => 'string', 'enum' => ['ignored', 'suppressed']];
        $prefsOutput = Registry::object(['scope' => $scope, 'fields' => Registry::listOf(Registry::text(200), 500), 'expected_hash' => Registry::revision(), 'dry_run' => ['type' => 'boolean']]);
        Registry::add('get-comparison-preferences', __('Read comparison field preferences', 'revisionary-pro'), __('Read your own ignored comparison field identifiers or site-wide suppressed identifiers. Does not return field values. Uses native current-user read capability or manage_options for global suppression.', 'revisionary-pro'), Registry::object(['scope' => $scope], ['scope']), [self::class, 'preferences'], static fn() => Registry::pro() && is_user_logged_in(), false, false, $prefsOutput);
        Registry::add('update-comparison-preferences', __('Update comparison field preferences', 'revisionary-pro'), __('Replace the selected native ignored/suppressed field list using its revision. Retain or remove saved field identifiers. Add new fields from an authorized Visual Compare screen. Empty arrays clear the list. Personal preferences never change another user. dry_run does not save.', 'revisionary-pro'), Registry::object(['scope' => $scope, 'fields' => Registry::listOf(Registry::text(200), 500), 'expected_hash' => Registry::revision(), 'dry_run' => ['type' => 'boolean']], ['scope', 'fields', 'expected_hash']), [self::class, 'updatePreferences'], static fn() => Registry::pro() && is_user_logged_in(), true, false, $prefsOutput);
        Registry::add('get-comparison-fields', __('Read native Pro field comparison', 'revisionary-pro'), __('Read the native authorized Pro custom-field comparison with the source or compare_to revision of the same source. Native sensitive/internal-field and provider filters apply. No preview URLs or browser credentials are included. Requires actual source and revision read access; additional native comparison authorization is enforced.', 'revisionary-pro'), Registry::object(['id' => Registry::id(), 'compare_to' => Registry::id()], ['id']), [self::class, 'comparison'], static fn() => Registry::pro() && is_user_logged_in(), false, false, Registry::object(['id' => Registry::id(), 'fields' => ['type' => 'object']]));
        Registry::add('get-deletion-request', __('Inspect a post deletion request', 'revisionary-pro'), __('Read native deletion-request state and revision for one supported readable post, including a post without a request. Use this token before requesting deletion.', 'revisionary-pro'), Registry::object(['id' => Registry::id()], ['id']), [self::class, 'requestState'], [self::class, 'enabled'], false, false, Registry::object(['id' => Registry::id(), 'title' => Registry::text(), 'requested' => ['type' => 'boolean'], 'date' => ['type' => 'integer'], 'expected_hash' => Registry::revision()]));
        Registry::add('get-deletion-requests', __('Read Revisions deletion requests', 'revisionary-pro'), __('Read a bounded page of native Pro deletion requests. Requires the enabled deletion queue and native per-post read plus request/delete permission. No customer/payment/user account records are included.', 'revisionary-pro'), Registry::object(Registry::page()), [self::class, 'listing'], [self::class, 'enabled']);
        $item = Registry::object(['id' => Registry::id(), 'expected_hash' => Registry::revision()], ['id', 'expected_hash']);
        Registry::add('manage-deletion-requests', __('Manage Pro deletion requests', 'revisionary-pro'), __('Request deletion, clear a request or approve deletion of up to 50 explicit supported posts using revisions. Approval permanently deletes the post through the native Pro workflow and requires an existing request plus delete_post. All targets are validated before writes; previews do not send notifications. Partial outcomes report confirmed IDs.', 'revisionary-pro'), Registry::object(['operation' => ['type' => 'string', 'enum' => ['request', 'clear', 'approve']], 'items' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 50, 'items' => $item], 'dry_run' => ['type' => 'boolean']], ['operation', 'items']), [self::class, 'manage'], [self::class, 'enabled'], true, true, Registry::object(['complete' => ['type' => 'boolean'], 'dry_run' => ['type' => 'boolean'], 'applied_ids' => Registry::listOf(Registry::id()), 'failed_id' => Registry::id()]));
    }
    public static function preferences(array $input)
    {
        $state = $GLOBALS['revisionary_compat']->comparisonPreferences($input['scope']);
        if (is_wp_error($state)) {
            return $state;
        }
        return ['scope' => $input['scope'], 'fields' => $state['ignoredFields'], 'expected_hash' => Registry::hash($state), 'dry_run' => false];
    }
    public static function updatePreferences(array $input)
    {
        $before = self::preferences($input);
        if (is_wp_error($before)) {
            return $before;
        }
        if (!hash_equals($input['expected_hash'], $before['expected_hash'])) {
            return Registry::error(__('Comparison preferences changed. Read them again.', 'revisionary-pro'), 409);
        }
        // The settings and profile UIs can remove stored choices. Adding a
        // choice requires a concrete Visual Compare view and its field catalog.
        foreach ($input['fields'] as $field) {
            if ($field === '' || sanitize_text_field($field) !== $field || !in_array($field, $before['fields'], true)) {
                return Registry::error(__('Only previously saved comparison fields can be retained. Add new fields in Visual Compare.', 'revisionary-pro'));
            }
        }
        if (!empty($input['dry_run'])) {
            return ['scope' => $input['scope'], 'fields' => $input['fields'], 'expected_hash' => $before['expected_hash'], 'dry_run' => true];
        }
        $fresh = self::preferences($input);
        if (is_wp_error($fresh)) {
            return $fresh;
        }
        if (!hash_equals($before['expected_hash'], $fresh['expected_hash'])) {
            return Registry::error(__('Comparison preferences changed. Read them again.', 'revisionary-pro'), 409);
        }
        $saved = $GLOBALS['revisionary_compat']->saveComparisonPreferences($input['scope'], 'replace', $input['fields']);
        return is_wp_error($saved) ? $saved : self::preferences($input);
    }
    public static function comparison(array $input)
    {
        $read = Revisions::read($input);
        if (is_wp_error($read)) {
            return $read;
        }
        require_once RVY_ABSPATH . '/includes/visual-post-compare/visual-post-compare.php';
        require_once REVISIONARY_PRO_ABSPATH . '/includes-pro/VisualCompareFields.php';
        $authorized = \PublishPress\Visual_Post_Compare::authorized_comparison($input['id']);
        if (is_wp_error($authorized)) {
            return $authorized;
        }
        $post = get_post($input['id']);
        $source = Revisions::source($post);
        $comparison = ['authorizationRevisionId' => $post->ID, 'revision' => ['id' => $post->ID]];
        if (isset($input['compare_to'])) {
            $base = Revisions::read(['id' => $input['compare_to']]);
            if (is_wp_error($base)) {
                return $base;
            }
            if ($base['post_id'] !== $read['post_id']) {
                return Registry::error(__('Both revisions must belong to the same source.', 'revisionary-pro'));
            }
            $comparison['comparisonBase'] = ['id' => $input['compare_to']];
        }
        // Transport policy: native extension filters cannot opt authentication material into MCP output.
        $safeField = static fn($allowed, $key) => $allowed && !preg_match('/(?:^|[_-])(?:password|passwd|token|secret|api_key|consumer_key|private_key|license_key|authorization|cookie|session|nonce)(?:[_-]|$)/i', (string) $key);
        add_filter('revisionary_visual_compare_can_view_meta_key', $safeField, PHP_INT_MAX, 2);
        try {
            $payload = \RevisionaryVisualCompareFields::filterPayload($comparison, $source, [$post]);
        } finally {
            remove_filter('revisionary_visual_compare_can_view_meta_key', $safeField, PHP_INT_MAX);
        }
        return ['id' => $post->ID, 'fields' => (object) ($payload['fieldComparisons'] ?? [])];
    }
    public static function enabled(): bool
    {
        return Registry::pro() && rvy_get_option('deletion_queue') && is_user_logged_in();
    }
    private static function post(int $id)
    {
        $post = get_post($id);
        return $post && !rvy_in_revision_workflow($post) && !empty($GLOBALS['revisionary']->enabled_post_types[$post->post_type]) && current_user_can('read_post', $id) && (current_user_can('copy_post', $id) || current_user_can('delete_post', $id)) ? $post : null;
    }
    private static function hash($post): string
    {
        return Registry::hash([Revisions::snapshot($post), in_array($post->ID, array_map('intval', (array) get_option('rvy_deletion_requests')), true), get_post_meta($post->ID, '_rvy_deletion_request_date', true)]);
    }
    public static function requestState(array $input)
    {
        $post = self::post($input['id']);
        if (!$post) {
            return Registry::denied();
        }
        return ['id' => $post->ID, 'title' => $post->post_title, 'requested' => in_array($post->ID, array_map('intval', (array) get_option('rvy_deletion_requests')), true), 'date' => (int) get_post_meta($post->ID, '_rvy_deletion_request_date', true), 'expected_hash' => self::hash($post)];
    }
    public static function listing(array $input)
    {
        $size = $input['per_page'] ?? 20;
        $ids = array_values(array_unique(array_map('intval', (array) get_option('rvy_deletion_requests'))));
        if (count($ids) > 1000) {
            return Registry::error(__('Use native administration to browse a deletion queue larger than 1,000 requests.', 'revisionary-pro'), 413);
        }
        $readable = [];
        foreach ($ids as $id) {
            if ($post = self::post($id)) {
                $readable[] = $post;
            }
        }
        $offset = (($input['page'] ?? 1) - 1) * $size;
        $rows = array_slice($readable, $offset, $size + 1);
        $items = [];
        foreach (array_slice($rows, 0, $size) as $post) {
            $items[] = ['id' => $post->ID, 'title' => $post->post_title, 'date' => (int) get_post_meta($post->ID, '_rvy_deletion_request_date', true), 'expected_hash' => self::hash($post)];
        }
        return ['items' => $items, 'has_more' => count($rows) > $size];
    }
    public static function manage(array $input)
    {
        require_once REVISIONARY_PRO_ABSPATH . '/includes-pro/deletion-queue-load.php';
        $seen = [];
        $requests = array_map('intval', (array) get_option('rvy_deletion_requests'));
        foreach ($input['items'] as $row) {
            $post = self::post($row['id']);
            if (!$post) {
                return Registry::denied();
            }
            if (isset($seen[$row['id']])) {
                return Registry::error(__('Each deletion-request target must appear only once.', 'revisionary-pro'));
            }
            if (!hash_equals(self::hash($post), $row['expected_hash'])) {
                return Registry::error(__('This deletion request changed. Read it again before saving.', 'revisionary-pro'), 409);
            }
            $listed = in_array($post->ID, $requests, true);
            if ($input['operation'] === 'request'
                ? ($listed || !\RevisionaryProDeletionQueueAdmin::canOfferDeletionRequest($post))
                : (!$listed || !current_user_can('delete_post', $post->ID))) {
                return Registry::denied();
            }
            $seen[$row['id']] = true;
        }
        if (!empty($input['dry_run'])) {
            return ['dry_run' => true, 'applied_ids' => []];
        }
        $done = [];
        $operation = ['request' => 'request_deletion', 'clear' => 'clear_deletion_request', 'approve' => 'apply_deletion'][$input['operation']];
        foreach ($input['items'] as $row) {
            $post = self::post($row['id']);
            $listed = in_array($row['id'], array_map('intval', (array) get_option('rvy_deletion_requests')), true);
            if (!self::enabled() || !$post || !hash_equals(self::hash($post), $row['expected_hash'])
                || ($input['operation'] === 'request'
                    ? ($listed || !\RevisionaryProDeletionQueueAdmin::canOfferDeletionRequest($post))
                    : (!$listed || !current_user_can('delete_post', $post->ID)))) {
                return ['complete' => false, 'applied_ids' => $done, 'failed_id' => $row['id']];
            }
            try {
                \RevisionaryProDeletionQueueAdmin::performDeletionAction('', $operation, [$post->ID]);
            } catch (\Throwable $error) {
                return ['complete' => false, 'applied_ids' => $done, 'failed_id' => $row['id']];
            }
            $listed = in_array($post->ID, array_map('intval', (array) get_option('rvy_deletion_requests')), true);
            if (($input['operation'] === 'request') !== $listed || ($input['operation'] === 'approve' && get_post($post->ID))) {
                return ['complete' => false, 'applied_ids' => $done, 'failed_id' => $row['id']];
            }
            $done[] = $post->ID;
        }
        return ['complete' => true, 'applied_ids' => $done, 'dry_run' => false];
    }
}
add_action('publishpress_revisions_mcp_before_settings', [Pro::class, 'settings']);
add_action('publishpress_revisions_mcp_register', [Pro::class, 'register']);
