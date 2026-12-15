<?php

/** Native Pro settings and delivery extensions for the shared Planner abilities. */

namespace PublishPress\Addon\Mcp;

defined('ABSPATH') || exit;
use PublishPress\Core\Mcp\Registry;

if (!class_exists(Registry::class)) {
    return;
}

class Extension
{
    public static function register()
    {
        if (!Registry::pro()) {
            return;
        }
        Registry::add(
            'test-slack-connection',
            __('Test the configured Planner Slack connection', 'publishpress-pro'),
            __('Send the native synthetic test message to Planner\'s configured Slack destination. No arbitrary destination or message is accepted. Requires active Slack and manage_options. dry_run checks configuration without sending.', 'publishpress-pro'),
            Registry::object(['dry_run' => ['type' => 'boolean']]),
            static function ($input) {
                return Registry::module('slack')->testConfiguredConnection(!empty($input['dry_run']));
            },
            static function () {
                return Registry::pro() && Registry::module('slack') && current_user_can('manage_options');
            },
            true,
        );
    }

    public static function fields($fields, $module)
    {
        if (!Registry::pro()) {
            return $fields;
        }
        if ($module === 'reminders' && Registry::module('reminders', false)) {
            $fields['before_publishing_check_interval'] = ['type' => 'string', 'enum' => array_merge(['never'], array_keys(wp_get_schedules()))];
        }
        if ($module === 'prosettings') {
            $fields['display_branding'] = ['type' => 'boolean', 'default' => true];
        }
        if ($module === 'slack' && Registry::module('slack', false)) {
            $fields['default_slack_channel'] = ['type' => 'string', 'maxLength' => 200];
            $fields['notification_theme'] = ['type' => 'string', 'enum' => [\PP_Slack::THEME_FULL, \PP_Slack::THEME_CLEAN]];
        }
        return $fields;
    }

    public static function saved($module)
    {
        if ($module === 'reminders' && Registry::pro() && ($native = Registry::module('reminders'))) {
            $native->refreshBeforePublishingSchedule();
        }
    }

    public static function preferences($result, $userId, $rows)
    {
        if (is_wp_error($result)) {
            return $result;
        }
        foreach ($rows as $row) {
            if (!array_key_exists('slack_channel', $row)) {
                continue;
            }
            if (!Registry::pro() || !Registry::module('slack')) {
                return Registry::denied();
            }
            $saved = \PublishPress\Addon\Slack\Workflow\Step\Channel\Slack::saveSlackPreference($userId, $row['workflow_id'], $row['slack_channel']);
            if (is_wp_error($saved)) {
                return $saved;
            }
        }
        return $result;
    }
}
add_filter('publishpress_planner_mcp_setting_fields', [Extension::class, 'fields'], 10, 2);
add_action('publishpress_planner_mcp_settings_saved', [Extension::class, 'saved']);
add_filter('publishpress_planner_save_notification_preferences', [Extension::class, 'preferences'], 10, 3);
add_action('publishpress_planner_mcp_register', [Extension::class, 'register']);
