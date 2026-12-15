<?php
namespace PublishPress\Permissions\FileAccess;

\defined('ABSPATH') || exit;

class MaintenanceAuthorization
{
    public static function check($action, $nonce_name = '_wpnonce')
    {
        nocache_headers();
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '')) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Compare the HTTP method only; this value is not stored or rendered.
            wp_die('POST required.', '', ['response' => 405]);
        }
        if (is_user_logged_in() && current_user_can('pp_manage_settings') && current_user_can('manage_options')) {
            check_admin_referer('pp-file-maintenance_' . $action, $nonce_name);
            return;
        }
        // Job clients sign each POST; the signing secret never appears in a URL.
        $rate = 'pp_file_rate_' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown'); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__REMOTE_ADDR__, WordPressVIPMinimum.Variables.ServerVariables.UserControlledHeaders -- Hash the connection address only as a best-effort rate-limit bucket; authentication requires a signed POST and replay check; response is uncached.
        $attempts = (int) get_transient($rate);
        if ($attempts >= 10) {
            wp_die('Rate limit exceeded.', '', ['response' => 429]);
        }
        $key = presspermit()->getOption('file_filtering_regen_key');
        $stamp = $_SERVER['HTTP_X_PP_TIMESTAMP'] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Raw signed header is validated below against exact timestamp or hex syntax and HMAC; do not normalize signed bytes.
        $nonce = $_SERVER['HTTP_X_PP_NONCE'] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Raw signed header is validated below against exact timestamp or hex syntax and HMAC; do not normalize signed bytes.
        $signature = $_SERVER['HTTP_X_PP_SIGNATURE'] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Raw signed header is validated below against exact timestamp or hex syntax and HMAC; do not normalize signed bytes.
        $valid = is_string($key) && preg_match('/^[a-f0-9]{64}$/D', $key)
            && ctype_digit($stamp) && abs(time() - (int) $stamp) <= 300
            && preg_match('/^[a-f0-9]{32}$/D', $nonce)
            && preg_match('/^[a-f0-9]{64}$/D', $signature)
            && hash_equals(hash_hmac('sha256', $stamp . "\n" . $nonce . "\n" . $action, $key), $signature);
        $replay = 'pp_file_replay_' . hash('sha256', $signature);
        if (!$valid || !add_option($replay, time(), '', false)) {
            set_transient($rate, $attempts + 1, 60);
            wp_die('Permission denied.', '', ['response' => 403]);
        }
        wp_schedule_single_event(time() + 600, 'presspermit_file_replay_cleanup', [$replay]);
    }
}
