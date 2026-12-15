<?php
namespace PublishPress\StatusCapabilities;
\defined('ABSPATH') || exit;
class StatusSavePro
{
    public static function save($status, $new = false)
    {
        check_admin_referer('edit-status');

        if (!current_user_can('pp_manage_statuses') && !current_user_can('manage_options')) {
            return;
        }
        
        if (isset($_REQUEST['status_capability_status'])) {
            \PublishPress\StatusCapabilities::updateCapabilityStatus($status, sanitize_key($_REQUEST['status_capability_status']));
        }

        if (isset($_REQUEST['status_caps']) && is_array($_REQUEST['status_caps'])) {
            // Role capability administration is more privileged than status definition.
            if (!\PublishPress_Statuses::isContentAdministrator()) {
                return;
            }

            $allowed_caps = self::editableStatusCaps($status);

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            foreach (wp_unslash($_REQUEST['status_caps']) as $role_name => $set_status_caps) { // array elements sanitized below
                $role_name = sanitize_key($role_name);

                if (!is_array($set_status_caps)) {
                    continue;
                }

                $set_status_caps = array_intersect_key(
                    array_map('boolval', $set_status_caps),
                    array_fill_keys($allowed_caps, true)
                );

                if (!\PP_Statuses_Functions::isEditableRole($role_name)) {
                    continue;
                }

                $role = get_role($role_name);

                if ($add_caps = array_diff_key(
                    array_filter($set_status_caps),
                    array_filter($role->capabilities)
                )) {
                    foreach (array_keys($add_caps) as $cap_name) {
                        $cap_name = sanitize_key($cap_name);
                        $role->add_cap($cap_name);
                    }
                }

                $set_false_status_caps = array_diff_key($set_status_caps, array_filter($set_status_caps));

                foreach(array_keys($set_false_status_caps) as $cap_name) {
                    $cap_name = sanitize_key($cap_name);

                    if (!empty($role->capabilities[$cap_name])) {
                        $role->remove_cap($cap_name);
                    }
                }
            }
        }
    }

    /** Resolve the same server-owned status mappings used by the capability editor. */
    private static function editableStatusCaps($status)
    {
        if (!$status_obj = get_post_status_object($status)) {
            return [];
        }

        $allowed = ['status_change_' . str_replace('-', '_', sanitize_key($status))];
        $attributes = \PublishPress\StatusCapabilities::instance();
        $options = \PublishPress_Statuses::instance()->options;
        $types = array_intersect_key(
            \PublishPress\StatusCapabilities::getEnabledPostTypes(),
            array_filter((array) ($options->post_types ?? []))
        );
        $base_caps = [];
        foreach (get_post_types([], 'objects') as $type) {
            $base_caps = array_merge($base_caps, (array) $type->cap);
        }

        if (\PublishPress\StatusCapabilities::customStatusPostMetaPermissions()) {
            foreach ($types as $name => $type) {
                if (!empty($status_obj->post_type) && !in_array($name, (array) $status_obj->post_type, true)) {
                    continue;
                }
                foreach ($attributes->condition_metacap_map[$name] ?? [] as $conditions) {
                    $allowed = array_merge($allowed, (array) ($conditions['post_status'][$status] ?? []));
                }
                foreach ((array) $type->cap as $base_cap) {
                    $allowed = array_merge($allowed,
                        (array) ($attributes->condition_cap_map[$base_cap]['post_status'][$status] ?? []));
                }
                // The List column derives its capability from the mapped Edit capability.
                if (!empty($status_obj->private)) {
                    foreach ((array) ($attributes->condition_metacap_map[$name]['edit_post']['post_status'][$status] ?? []) as $cap) {
                        $allowed[] = str_replace('edit_', 'list_', $cap);
                    }
                }
            }
        }

        // Shared base capabilities are not status-specific editor controls.
        $allowed = array_diff($allowed, $base_caps);
        if ('private' === $status) {
            foreach ($types as $type) {
                foreach (['read_private_posts', 'edit_private_posts', 'delete_private_posts'] as $property) {
                    if (!empty($type->cap->$property)
                        && ('read_private_posts' === $property
                            || (defined('PPS_CUSTOM_PRIVACY_EDIT_CAPS') && PPS_CUSTOM_PRIVACY_EDIT_CAPS))) {
                        $allowed[] = $type->cap->$property;
                    }
                }
                if (!empty($type->cap->edit_private_posts)) {
                    $allowed[] = str_replace('edit_', 'list_', $type->cap->edit_private_posts);
                }
            }
        }
        return array_values(array_unique($allowed));
    }

    public static function handleAjaxToggleStatusPostAccess() {
        // Check for proper nonce
        check_ajax_referer('pp-permissions-statuses-nonce');

        // Only allow users with the proper caps
        if (!current_user_can('manage_options') && !current_user_can('pp_manage_statuses')) {
            wp_die(esc_html__('Sorry, you do not have permission to edit custom statuses.', 'publishpress-statuses-pro'));
        }

        $status = !empty($_REQUEST['name']) ? sanitize_key($_REQUEST['name']) : '';

        $params = [];

        $all_capability_statuses = get_option('presspermit_status_capability_status');

        // existing capability status
        $capability_status = (!empty($all_capability_statuses[$status])) ? $all_capability_statuses[$status] : '';

        // new capability status
        $capability_status = ($capability_status == $status) ? '' : $status;

        $return = \PublishPress\StatusCapabilities::updateCapabilityStatus($status, $capability_status);
        if (is_wp_error($return)) {
            self::printAjaxResponse('error', '', [], $params);
            exit;
        }

        $message = '';

        if ($capability_status) {
            if ($capability_status == $status) {
                $display = __('Custom', 'publishpress-statuses-pro');
            } else {
                $cap_status_obj = get_post_status_object($capability_status);
                $cap_status_caption = (!empty($cap_status_obj) && !empty($cap_status_obj->label)) ? $cap_status_obj->label : $capability_status;
                $display = sprintf(__('Same as %s', 'publishpress-statuses-pro'), $cap_status_caption);
            }
        } else {
            $display = __('Standard', 'publishpress-statuses-pro');
        }

        $data = [
            'statusName' => $status,
            'display' => $display
        ];

        self::printAjaxResponse('success', '', $data, $params);
        exit;
    }

    private static function printAjaxResponse($request_status, $message = '', $data = null, $params = null)
    {
        header('Content-type: application/json;');

        $result = [
            'status'  => $request_status,
            'message' => $message,
        ];

        if (!is_null($data)) {
            $result['data'] = $data;
        }

        if (!is_null($params)) {
            $result['params'] = $params;
        }

        echo wp_json_encode($result);

        exit;
    }
}
