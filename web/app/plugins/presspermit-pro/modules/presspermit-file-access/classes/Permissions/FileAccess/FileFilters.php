<?php
namespace PublishPress\Permissions\FileAccess;

\defined('ABSPATH') || exit;

class FileFilters
{
    public static function userCanReadFile($file, &$return_attachment_id, &$matched_published_post, $uploads = '')
    {
        global $wpdb, $current_user;

        $pp = presspermit();

        // don't filter the direct file URL request if filtering is disabled, or if the request is from wp-admin
        if (!presspermit()->filteringEnabled()) {
            return true;
        }

        $user = presspermit()->getUser();

        if ($can_read = $pp->isContentAdministrator()) {
            return true;
        }

        $owners = get_option('presspermit_protected_file_owners', []);
        if (!is_array($owners)) {
            return false; // Malformed ownership metadata must fail closed.
        }
        if (array_key_exists($file, $owners) && !$owners[$file]) {
            return false; // Ambiguous physical ownership fails closed.
        }
        $results = self::getFilePosts($file, compact('uploads'));

        $matched_published_post = [];
        $return_attachment_id = 0;

        $listed_post_tt_ids = [];

        // A client-controlled Referer is never proof of attachment access.

        if (empty($results)) {
            $type_obj = get_post_type_object('attachment');
            return $can_read || !empty($current_user->allcaps[$type_obj->cap->edit_others_posts]);
        } else {
            $media_filtered = in_array('attachment', $pp->getEnabledPostTypes(), true);

            $post_ids = [];
            foreach ($results as $attachment) {
                $post_ids []= $attachment->ID;
            }

            $post_id_csv = implode("','", $post_ids);

            foreach ($results as $attachment) {
                $check_id = 0;

                // If multiple attachment records matched the filename but the current result has no key stored, continue to next result 
                if (count($results) > 1) {
                    if (!isset($result_num)) $result_num = 0;
                    $result_num++;

                    if ($result_num < count($results) && !$key = get_post_meta($attachment->ID, '_rs_file_key')) {
                        continue;
                    }
                }

                // exceptions assigned directly for file
                if ($media_filtered && !$can_read) {
                    $user->retrieveExceptions('read', 'post', ['post_types' => 'attachment', 'via_item_source' => 'post', 'item_id' => $attachment->ID, 'assign_for' => 'item']);

                    foreach (['include', 'exclude', 'additional'] as $mod) {
                        if (isset($user->except['read_post']['post'][''][$mod]['attachment']['']) && in_array($attachment->ID, $user->except['read_post']['post'][''][$mod]['attachment'][''])) {
                            $check_id = $attachment->ID;
                            break;
                        }
                    }
                        
                    if (empty($check_id)) {
                        // exceptions assigned for a term which the file has assigned to it
                        $user->retrieveExceptions('read', 'post', ['post_types' => 'attachment', 'via_item_source' => 'term', 'assign_for' => 'item']);
                        
                        if (!empty($user->except['read_post']['term'])) {
                            foreach(array_keys($user->except['read_post']['term']) as $taxonomy ) {
                                if (!empty($user->except['read_post']['term'][$taxonomy]['additional']['attachment'][''])) {
                                    if (!isset($listed_post_tt_ids[$taxonomy])) {

                                        // phpcs Note: Direct query on posts table during low-level filtering operation to query to retrieve posts without further filtering

                                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                                        $results = $wpdb->get_results(
                                            "SELECT object_id, term_taxonomy_id"                                    // phpcs Note: Post ID clause construced and sanitized above
                                            . "FROM $wpdb->term_relationships WHERE object_id IN ('$post_id_csv')"  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                                        );

                                        foreach($results as $row) {
                                            $listed_post_tt_ids[$taxonomy][$row->object_id][] = $row->term_taxonomy_id;
                                        }
                                    }

                                    if (
                                        !empty($listed_post_tt_ids[$taxonomy][$row->object_id]) 
                                        && array_intersect(
                                            $listed_post_tt_ids[$taxonomy][$row->object_id], 
                                            $user->except['read_post']['term'][$taxonomy]['additional']['attachment']['']
                                        )
                                    ) {
                                        $check_id = $attachment->ID;
                                        break;
                                    }
                                }
                            }
                        }
                    }

                    $user->except = [];
                }

                if (empty($check_id)) {
                    if (!$attachment->post_parent && defined('PRESSPERMIT_ATTACHMENT_POSTMETA_QUERY')) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                        if ($post_parent_id = $wpdb->get_var(
                            $wpdb->prepare(
                                "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_thumbnail_id' AND meta_value = %d ORDER BY post_id LIMIT 1",
                                $attachment->ID
                            )
                        )) {
                            $attachment->post_parent = $post_parent_id;
                        }
                    }

                    if ($attachment->post_parent) {
                        if ($parent_post = get_post($attachment->post_parent)) {
                            // Only return content that is attached to published (potentially including private) posts/pages
                            // If some other statuses for published posts are introduced in later WP versions, 
                            // the failure mode here will be to overly suppress attachments
                            $status_obj = get_post_status_object($parent_post->post_status);

                            if (empty($status_obj) || ($status_obj->internal && ('trash' != $parent_post->post_status))) {  // allow for preview viewing when parent post is unpublished but editable, viewing attachments to trashed posts if they have exceptions directly assigned
                                continue;
                            }

                            $matched_published_post[$parent_post->post_type] = $attachment->post_name;

                            $check_id = $attachment->post_parent;
                        }
                    }
                }

                if ($can_read || current_user_can("read_post", $check_id) || current_user_can("edit_post", $check_id)) {  // edit_post allowance is for preview viewing when parent post is unpublished but editable
                    $return_attachment_id = $attachment->ID;
                    break;

                // Teaser: pass through file under some conditions
                } elseif (defined('PRESSPERMIT_TEASER_VERSION') && !defined('PPTX_DISABLE_THUMB_PASSTHRU')) {
                    // phpcs Note: Direct query on posts table during low-level filtering operation to query to retrieve posts without further filtering

                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    if ($thumbnail_post_ids = $wpdb->get_col(
                        $wpdb->prepare(
                            "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_thumbnail_id' AND meta_value = %d",
                            $attachment->ID
                        )
                    )) {
                        $teased_post_types = apply_filters('presspermit_teased_post_types', []);

                        $teased_types_csv = implode("','", array_map('sanitize_key', $teased_post_types));
                        $thumbnail_ids_csv = implode("','", array_map('intval', $thumbnail_post_ids));

                        // phpcs Note: Direct query on posts table during low-level filtering operation to query to retrieve posts without further filtering

                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                        if ($thumbnail_posts = $wpdb->get_results(
                            "SELECT DISTINCT post_type, post_status FROM $wpdb->posts"
                            . " WHERE post_type IN ('$teased_types_csv') AND ID IN ('$thumbnail_ids_csv')"  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        )) {
                            $valid_stati = get_post_stati(['public' => true], 'names');

                            // also account for posts/pages which are teased due to private visibility (but not if all relevant private posts/pages are hidden)
                            if ($pp->getOption('teaser_hide_custom_private_only')) {
                                $valid_stati[] = 'private';
                            }

                            $private_stati = get_post_stati(['private' => true], 'names');

                            // "Featured Image" / "Private Posts" are single global teaser
                            // settings now (see issue #2518), not per-post-type.
                            $hide_thumbnail = $pp->getOption('teaser_opt_hide_thumbnail');
                            $public_posts_only = $pp->getOption('teaser_opt_public_posts_only');

                            foreach ($thumbnail_posts as $_post) {
                                if ($hide_thumbnail) {
                                    continue; // Skip passthrough if hiding thumbnails
                                }

                                if (in_array($_post->post_status, $valid_stati, true) || (in_array($_post->post_status, $private_stati, true) && !$public_posts_only)) {
                                    $teaser_passthrough = true;
                                    break;
                                }
                            }
                        }
                    }

                    if (!empty($teaser_passthrough)) {
                        $return_attachment_id = $attachment->ID;
                        break;
                    }
                }
            }
        }

        if (!empty($attachment) && !$matched_published_post) {
           $matched_published_post['attachment'] = $attachment->post_name;
        }

        return !empty($return_attachment_id);
    }

    // handle access to uploaded file where request was a direct file URL, which was rewritten according to our .htaccess addition
    public static function parseQueryForDirectAccess(&$query)
    {
        $file = $query->query_vars['attachment'];
        $pending = get_option('presspermit_file_rules_publication_pending');
        if (is_array($pending)) {
            require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/AttachmentFiles.php');
            $path = AttachmentFiles::relativePath($file);
            if ($path && (isset($pending['uncertain'][$path])
                || ($pending['previous'][$path] ?? null) !== ($pending['next'][$path] ?? null))) {
                nocache_headers();
                status_header(404);
                exit;
            }
        }

        $uploads = FileAccess::getUploadInfo();

        $return_attachment_id = 0;
        $matched_published_post = [];
        if (self::userCanReadFile($file, $return_attachment_id, $matched_published_post, $uploads)) {
            self::returnFile($file, $return_attachment_id);
            return;
        }

        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/FileDenial.php');
        FileDenial::response404($file, $matched_published_post, $uploads, $return_attachment_id);
    }

    private static function getFilePostIds($file, $args = [])
    {
        $ids = [];

        if ($results = self::getFilePosts($file, $args)) {
            foreach ($results as $row)
                $ids [] = $row->ID;
        }

        return $ids;
    }

    private static function getFilePosts($file, $args = [])
    {
        $defaults = ['uploads' => false];
        $args = array_merge($defaults, (array)$args);
        foreach (array_keys($defaults) as $var) {
            $$var = $args[$var];
        }

        global $wpdb;

        if (!is_array($uploads) || empty($uploads['basedir'])) {
            $uploads = FileAccess::getUploadInfo();
        }


        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/AttachmentFiles.php');
        $relative = AttachmentFiles::relativePath($file);
        if (!$relative) {
            return [];
        }
        $owners = get_option('presspermit_protected_file_owners', []);
        if (isset($owners[$relative])) {
            $post = get_post((int) $owners[$relative]);
            return $post && 'attachment' === $post->post_type ? [$post->ID => $post] : [];
        }

        // auto-resized copies have -NNNxNNN suffix, but the base filename is stored as attachment.  Strip the suffix out for db query.
        $orig_file = preg_replace("/-[0-9]{2,4}x[0-9]{2,4}\./", '.', $file);

        // manually resized copies have -eNNNNNNNNNNNNN suffix, but the base filename is stored as attachment.  Strip the suffix out for db query.
        $orig_file = preg_replace("/-e[0-9]{13}\./", '.', $orig_file);

        $orig_file_url = $uploads['baseurl'] . "/$orig_file";

        $rewrite_base = $uploads['baseurl'];
        if (defined('PP_FILE_ROOT')) {
            $pos = strpos($rewrite_base, PP_FILE_ROOT);
            if ($pos) {
                $rewrite_base = substr($rewrite_base, $pos);
            }
        }

        $relative_path = str_replace(trailingslashit($rewrite_base), '', $orig_file_url);

        // phpcs Note: Direct query on posts table during low-level filtering operation to query to retrieve a post without further filtering

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $post_ids = $wpdb->get_col($wpdb->prepare("SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_wp_attached_file' AND meta_value = %s", $relative_path));

        $id_csv = ($post_ids) ? implode("','", array_map('intval', $post_ids)) : '';

        // phpcs Note: Direct query on posts table during low-level filtering operation to query to retrieve a post without further filtering

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_parent, post_name FROM $wpdb->posts WHERE post_type = 'attachment'"
                . " AND (guid = %s OR ID IN ('$id_csv')) ORDER BY ID ASC LIMIT 1",   // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

                $orig_file_url
            ), 
            OBJECT_K
        );

        return $results;
    }


    /** A bounded single-range response; unsupported multi-ranges fall back to full delivery. */
    private static function fileResponseRange($size, $method, $range = '', $if_range = '') {
        $full = ['status' => 200, 'start' => 0, 'length' => $size, 'content_range' => ''];
        // We issue no reusable validators, so an If-Range condition cannot be confirmed.
        if ('GET' !== $method || $if_range !== '' || !is_string($range) || strlen($range) > 128
            || !preg_match('/^bytes=([0-9]*)-([0-9]*)$/D', $range, $match)
            || ($match[1] === '' && $match[2] === '')) {
            return $full;
        }
        $unsatisfied = ['status' => 416, 'start' => 0, 'length' => 0, 'content_range' => 'bytes */' . $size];
        if (!$size) return $unsatisfied;
        if ($match[1] === '') {
            $suffix = (int) $match[2];
            if (!$suffix) return $unsatisfied;
            $start = max(0, $size - $suffix);
            $end = $size - 1;
        } else {
            $start = (int) $match[1];
            $end = $match[2] === '' ? $size - 1 : min($size - 1, (int) $match[2]);
            if ($start >= $size || $end < $start) return $unsatisfied;
        }
        return ['status' => 206, 'start' => $start, 'length' => $end - $start + 1,
            'content_range' => 'bytes ' . $start . '-' . $end . '/' . $size];
    }

    private static function streamFileBytes($handle, $start, $length) {
        if (fseek($handle, $start) !== 0) return false;
        while ($length > 0 && !feof($handle) && !connection_aborted()) {
            $chunk = fread($handle, min(65536, $length)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded binary streaming requires a local file handle; path is confined by realpath to the uploads directory.
            if ($chunk === false || $chunk === '') return false;
            echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Authorized binary file response must preserve exact bytes; HTML escaping would corrupt downloads.
            $length -= strlen($chunk);
        }
        return $length === 0;
    }

    private static function returnFile($file_path, $attachment_id = 0)
    {
        $uploads = FileAccess::getUploadInfo();
        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/AttachmentFiles.php');
        $relative = AttachmentFiles::relativePath($file_path);
        $root = realpath($uploads['basedir']);
        $path = $relative && $root ? realpath($root . DIRECTORY_SEPARATOR . $relative) : false;
        if (!$path || 0 !== strpos($path, $root . DIRECTORY_SEPARATOR) || !is_file($path) || !is_readable($path)) {
            status_header(404);
            exit;
        }
        $handle = fopen($path, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Bounded binary streaming requires a local file handle; path is confined by realpath to the uploads directory.
        if (!$handle || false === ($stat = fstat($handle))) {
            if ($handle) fclose($handle); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Bounded binary streaming requires a local file handle; path is confined by realpath to the uploads directory.
            status_header(500);
            exit;
        }
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Compare the HTTP method only; this value is not stored or rendered.
        $range = self::fileResponseRange($stat['size'], $method,
            $_SERVER['HTTP_RANGE'] ?? '', $_SERVER['HTTP_IF_RANGE'] ?? ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- fileResponseRange strictly validates byte-range syntax and uses If-Range only to force full delivery.
        nocache_headers();
        status_header($range['status']);
        header('Accept-Ranges: bytes');
        if ($range['content_range'] !== '') header('Content-Range: ' . $range['content_range']);
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        $type = wp_check_filetype($path);
        header('Content-Type: ' . ($type['type'] ?: 'application/octet-stream'));
        header('Content-Length: ' . $range['length']);
        header('Content-Disposition: inline; filename*=UTF-8\'\'' . rawurlencode(basename($path)));
        if ('HEAD' !== $method && $range['status'] !== 416) {
            self::streamFileBytes($handle, $range['start'], $range['length']);
        }
        fclose($handle); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Bounded binary streaming requires a local file handle; path is confined by realpath to the uploads directory.
        exit;
    }
}
