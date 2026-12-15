<?php
namespace PublishPress\Permissions\FileAccess;

\defined('ABSPATH') || exit;

class Cli
{
    /**
     * Rebuild File Access rules for the current site.
     *
     * ## OPTIONS
     *
     * [--post=<id>]
     * : Update routes for this post’s attachments.
     *
     * [--incremental]
     * : Force scoped processing even when the setting is disabled. Requires --post.
     *
     * ## EXAMPLES
     *
     *     wp presspermit file-access rebuild --url=https://example.com
     *     wp presspermit file-access rebuild --post=123 --incremental
     */
    public static function rebuild($args, $assoc_args)
    {
        $post_id = 0;
        if (isset($assoc_args['post'])) {
            if (is_multisite() || defined('PP_NGINX_CFG_PATH')) {
                \WP_CLI::error('Post-scoped rebuilds require single-site Apache. Run a full rebuild for this site.');
            }
            $post_id = filter_var($assoc_args['post'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$post_id || !get_post($post_id)) {
                \WP_CLI::error('--post must identify an existing post on this site.');
            }
            if (empty($assoc_args['incremental']) && !presspermit()->getOption('incremental_file_rules')) {
                \WP_CLI::error('Enable incremental file rules or specify --incremental with --post.');
            }
        } elseif (!empty($assoc_args['incremental'])) {
            \WP_CLI::error('--incremental requires --post.');
        }

        if (!FileAccess::flushFileRules(['force' => true, 'incremental_post_id' => $post_id, 'regenerate_keys' => !$post_id, 'prepare_incremental' => !$post_id])) {
            \WP_CLI::error($post_id
                ? 'Unable to update this post’s file routes incrementally. Run a site-wide rebuild to refresh the ownership index.'
                : 'File Access rules could not be rebuilt. Check the PHP error log and whether a rebuild is already running.');
        }

        \WP_CLI::success($post_id
            ? 'File routes updated for this post’s attachments.'
            : 'File Access rules rebuilt for the current site.');
    }
}
