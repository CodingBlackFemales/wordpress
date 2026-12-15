<?php
namespace PublishPress\Permissions\FileAccess;

\defined('ABSPATH') || exit;

if (is_multisite() && get_site_option('ms_files_rewriting')) {
    require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/RewriteRulesNetLegacy.php');
}

/**
 * RewriteRules class
 *
 * @package PressPermit
 * @author Kevin Behrens <kevin@agapetry.net>
 * @copyright Copyright (c) 2011-2024, PublishPress
 *
 */
class RewriteRules
{
    public static function insertWithMarkers($file_path, $marker_text, $insertion)
    {
        return self::replaceMarkedRules($file_path, $marker_text, $insertion);
    }

    /** Serialize reads and replacements using a lock that survives renaming the rules file. */
    public static function replaceMarkedRules($filename, $marker, $rules, array $obsolete_markers = [], $replace_legacy_in_place = false)
    {
        if ('' === trim($rules) && !file_exists($filename) && !is_link($filename)) {
            return true;
        }

        $lock = fopen($filename . '.pp-lock', 'c'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Use a local sidecar lock that survives atomic replacement.
        if (!$lock) {
            return false;
        }

        $temporary = false;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_flock -- Serialize local rule reads and writes.
                return false;
            }

            clearstatcache(true, $filename);
            if (is_link($filename)) {
                return false;
            }

            $exists = file_exists($filename);
            $metadata = $exists ? stat($filename) : null;
            if ($exists && (!$metadata || !is_file($filename) || !wp_is_writable($filename))) {
                return false;
            }

            $original = $exists ? file_get_contents($filename) : ''; // phpcs:ignore WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- Read the local rules file while holding the lock.
            if (false === $original) {
                return false;
            }

            $contents = $original;
            $markers = array_merge($obsolete_markers, [$marker]);
            $replacement_marker = $marker;
            if ($replace_legacy_in_place && '' !== trim($rules)) {
                // Keep an existing canonical block in place, or reuse the first legacy block.
                foreach (array_merge([$marker], $obsolete_markers) as $candidate) {
                    if (preg_match('~^# BEGIN ' . preg_quote($candidate, '~') . '[ \t]*\r?$~m', $original)) {
                        $replacement_marker = $candidate;
                        break;
                    }
                }
            }

            foreach ($markers as $old_marker) {
                $escaped = preg_quote($old_marker, '~');
                $boundaries = '~^# (?:BEGIN|END) ' . $escaped . '[ \t]*\r?$~m';
                $count = preg_match_all($boundaries, $contents);
                if (false === $count || ($count && 2 !== $count)) {
                    return false;
                }

                $pattern = '~^# BEGIN ' . $escaped . '[ \t]*\r?$.*?^# END ' . $escaped . '[ \t]*\r?(?:\n|$)~ms';
                $block = ($old_marker === $replacement_marker && '' !== trim($rules))
                    ? "# BEGIN {$marker}\n" . rtrim($rules, "\r\n") . "\n# END {$marker}\n"
                    : '';
                if ($count) {
                    $contents = preg_replace_callback($pattern, static function () use ($block) {
                        return $block;
                    }, $contents, 1, $replaced);
                    if (null === $contents || 1 !== $replaced) {
                        return false;
                    }
                } elseif ('' !== $block) {
                    if ('' !== $contents && "\n" !== substr($contents, -1)) {
                        $contents .= "\n";
                    }
                    $contents .= $block;
                }
            }

            if ($contents === $original) {
                return true;
            }

            $directory = dirname($filename);
            $temporary = tempnam($directory, '.htaccess.pp-'); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_tempnam -- Stage the replacement in the same directory for an atomic rename.
            if (!$temporary || realpath(dirname($temporary)) !== realpath($directory)
                || file_put_contents($temporary, $contents) !== strlen($contents) // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_put_contents -- Write the local temporary file before replacing live rules.
                || !self::preserveRuleFilePermissions($temporary, $metadata)) {
                return false;
            }

            return rename($temporary, $filename); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_rename -- Atomically replace the local rules file.
        } finally {
            if ($temporary && file_exists($temporary)) {
                wp_delete_file($temporary);
            }
            fclose($lock);
        }
    }

    private static function preserveRuleFilePermissions($temporary, $metadata)
    {
        if (!$metadata) {
            return chmod($temporary, 0644); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.chmod_chmod -- Set the default mode for a new local rules file.
        }

        if (fileowner($temporary) !== $metadata['uid'] && !chown($temporary, $metadata['uid'])) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.chmod_chown -- Preserve the existing rules file owner before replacement.
            return false;
        }
        if (filegroup($temporary) !== $metadata['gid'] && !chgrp($temporary, $metadata['gid'])) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.chmod_chgrp -- Preserve the existing rules file group before replacement.
            return false;
        }

        $mode = $metadata['mode'] & 07777;
        if (!chmod($temporary, $mode)) { // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.chmod_chmod -- Preserve the existing rules file mode before replacement.
            return false;
        }

        clearstatcache(true, $temporary);
        $replacement = stat($temporary);
        return $replacement
            && $replacement['uid'] === $metadata['uid']
            && $replacement['gid'] === $metadata['gid']
            && ($replacement['mode'] & 07777) === $mode;
    }

    public static function siteConfigSupportsRewrite()
    {
        // don't risk leaving custom .htaccess files in content folder at deactivation due to difficulty of reconstructing custom path for each blog
        if (is_multisite() && get_site_option('ms_files_rewriting')) {
            global $pagenow;

            $blog_id = get_current_blog_id();

            if ('site-new.php' == $pagenow)
                return true;

            if (UPLOADS != UPLOADBLOGSDIR . "/$blog_id/files/")
                return false;

            if (BLOGUPLOADDIR != WP_CONTENT_DIR . "/blogs.dir/$blog_id/files/")
                return false;
        }

        return true;
    }

    public static function updateSiteFileRules($args = [])
    {
        $blog_id = get_current_blog_id();

        $defaults = ['include_pp_rules' => true, 'regenerate_keys' => false];
        $args = array_merge($defaults, (array)$args);
        foreach (array_keys($defaults) as $var) {
            $$var = $args[$var];
        }

        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/AttachmentFiles.php');
        $owners = null;
        $explicit = null;
        $saved_paths = null;

        if (!self::siteConfigSupportsRewrite()) {
            return false;
        } else {
            $rules = ($include_pp_rules) ? self::buildSiteFileRules($args, $owners, $explicit, $saved_paths) : '';

            if (defined('PP_NGINX_CFG_PATH')) {
                require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/RewriteRulesNginx.php');
                $args['regenerate_keys'] = false;
                $rules_nginx = ($include_pp_rules) ? RewriteRulesNginx::buildSiteFileConfig($args, $owners) : '';
            }
        }

        AttachmentFiles::checkBudget();
        $pending = get_option('presspermit_file_rules_publication_pending');
        $was_pending = (bool) $pending;
        $publication = [
            'id' => wp_generate_uuid4(),
            'previous' => $pending['previous'] ?? (array) get_option('presspermit_protected_file_owners', []),
            'next' => $include_pp_rules ? (array) $owners : [],
        ];
        if (is_array($pending) && isset($pending['next'])) {
            $publication['uncertain'] = $pending['uncertain'] ?? [];
            foreach ($pending['previous'] + $pending['next'] as $path => $owner) {
                if (($pending['previous'][$path] ?? null) !== ($pending['next'][$path] ?? null)) {
                    $publication['uncertain'][$path] = true;
                }
            }
        }
        update_option('presspermit_file_rules_publication_pending', $publication, false);
        if (get_option('presspermit_file_rules_publication_pending') !== $publication) {
            return false;
        }

        $success = true;
        $published = false;
        $uploads = FileAccess::getUploadInfo();

        // If a filter has changed MU basedir, don't filter file attachments for this site because we might not be able to regenerate the basedir for rule removal at RS deactivation
        if (!is_multisite() || !get_site_option('ms_files_rewriting') || (strpos($uploads['basedir'], "/blogs.dir/$blog_id/files") || (false !== strpos($uploads['basedir'], trailingslashit(WP_CONTENT_DIR) . 'uploads')))) {

            if (!defined('PP_NGINX_CFG_PATH') || !defined('PP_NO_HTACCESS')) {
                $htaccess_path = trailingslashit($uploads['basedir']) . '.htaccess';
                $success = self::replaceMarkedRules(
                    $htaccess_path,
                    'PublishPress Permissions',
                    $rules,
                    ['PressPermit', 'Press Permit'],
                    true
                );
                $published = $success;
            }

            if (defined('PP_NGINX_CFG_PATH')) {
                if (!RewriteRulesNginx::replaceSiteRules(
                    PP_NGINX_CFG_PATH,
                    $blog_id,
                    $rules_nginx,
                    is_multisite() && is_main_site()
                )) {
                    $success = false;
                } else {
                    $published = true;
                }
            }
        }
        if (!$success) {
            if (!$published && !$was_pending) {
                delete_option('presspermit_file_rules_publication_pending');
            }
            FileAccess::expireFileRules();
            return false;
        }

        $options = [];
        if ($include_pp_rules) {
            $options['presspermit_protected_file_owners'] = $owners;
            $options['presspermit_file_htaccess_date'] = self::timeGMT();
        } else {
            $options['presspermit_protected_file_owners'] = null;
            $options['presspermit_file_htaccess_date'] = null;
        }
        if (isset($args['incremental_paths'], $args['incremental_explicit'])) {
            $options['presspermit_file_attachment_paths'] = $args['incremental_paths'];
            $options['presspermit_file_explicit_owners'] = $args['incremental_explicit'];
        } elseif (!isset($args['incremental_owners'])) {
            $options['presspermit_file_attachment_paths'] = $saved_paths;
            $options['presspermit_file_explicit_owners'] = $explicit;
        }

        foreach ($options as $name => $value) {
            if (null === $value) {
                delete_option($name);
            } else {
                update_option($name, $value, false);
            }
            if (get_option($name, null) !== (is_int($value) ? (string) $value : $value)
                && get_option($name, null) !== $value) {
                FileAccess::expireFileRules();
                return false;
            }
        }

        delete_option('presspermit_file_rules_publication_pending');
        if (get_option('presspermit_file_rules_publication_pending')) {
            FileAccess::expireFileRules();
            return false;
        }

        return $success;
    }

    static function &buildSiteFileRules($args = [], &$owners = null, &$explicit = null, &$saved_paths = null)
    {
        $defaults = ['regenerate_keys' => false];
        $args = array_merge($defaults, (array)$args);
        foreach (array_keys($defaults) as $var) {
            $$var = $args[$var];
        }

        global $wpdb;

        $home_root = wp_parse_url(get_option('home'));
        $home_root = (isset($home_root['path'])) ? trailingslashit($home_root['path']) : '/';

        $uploads = FileAccess::getUploadInfo();

        $baseurl = trailingslashit($uploads['baseurl']);

        $arr_url = wp_parse_url($baseurl);
        $rewrite_base = $arr_url['path'];

        $new_rules = '';

        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/AttachmentFiles.php');
        if (isset($args['incremental_owners'])) {
            $owners = $args['incremental_owners'];
        } else {
            require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/Analyst.php');
            AttachmentFiles::checkBudget();
            $attachment_results = Analyst::identifyProtectedAttachments();
            AttachmentFiles::checkBudget();
            if ((!empty($args['prepare_incremental']) || presspermit()->getOption('incremental_file_rules')) && !is_multisite()
                && !defined('PP_NGINX_CFG_PATH')) {
                $owners = AttachmentFiles::inventory($attachment_results ?: [], $explicit, $saved_paths, true);
            } else {
                $owners = $attachment_results ? AttachmentFiles::inventory($attachment_results) : [];
            }
        }

        if (!$owners) {
            return $new_rules;
        }

        $apache_ver = (function_exists('apache_get_version')) ? apache_get_version() : '';
        $matches = [];
        preg_match('/Apache[\/ ]([0-9.]+)/', $apache_ver, $matches);

        if (!empty($matches[1]) && version_compare($matches[1], '2.4', '>')) {
            $new_rules .= "<files .htaccess>\n";
            $new_rules .= "Require all denied\n";
            $new_rules .= "</files>\n\n";
        } else {
            $new_rules .= "<files .htaccess>\n";
            $new_rules .= "order allow,deny\n";
            $new_rules .= "deny from all\n";
            $new_rules .= "</files>\n\n";
        }

        $new_rules .= "<IfModule mod_rewrite.c>\n";
        $new_rules .= "RewriteEngine On\n";
        $new_rules .= "RewriteBase $rewrite_base\n\n";

        foreach ($owners as $path => $owner) {
            AttachmentFiles::checkBudget();
            $pattern = preg_quote($path, '#');
            $pattern = str_replace([' ', "\t", '"'], ['\\x20', '\\x09', '\\x22'], $pattern);
            // mod_rewrite reads %N in a substitution as a RewriteCond backreference, so "%2F" would
            // collapse to "F". Escape each % so the encoded path reaches PHP intact.
            $target = str_replace('%', '\\%', rawurlencode($path));
            // Every request re-enters PHP authorization, including URLs bearing old keys.
            $new_rules .= "RewriteRule ^{$pattern}$ {$home_root}index.php?attachment={$target}&pp_rewrite=1 [NC,L,NE]\n";
        }


        if (is_multisite() && Network::msBlogsRewriting()) {
            $file_filtered_sites = (array)get_site_option('presspermit_file_filtered_sites');
            
            if (!in_array(get_current_blog_id(), $file_filtered_sites)) {
                // this site needs a file redirect rule in root .htaccess
                NetworkLegacy::flushMainRules();
            }
        }

        $new_rules .= "</IfModule>\n";

        return $new_rules;
    }

    // called by agp_returnFile() in abnormal cases where file access is approved, but key for protected file is lost/corrupted in postmeta record or .htaccess file
    public static function resyncFileRules()
    {
        // Don't allow this to execute too frequently, to prevent abuse or accidental recursion
        if (self::timeGMT() - get_option('presspermit_last_htaccess_resync') > 30) {
            update_option('presspermit_last_htaccess_resync', self::timeGMT());

            // Only the files / uploads .htaccess for current site is regenerated
            FileAccess::flushFileRules();

            usleep(10000); // Allow 10 milliseconds for server to regather itself following .htaccess update
        }
    }

    public static function timeGMT()
    {
        return strtotime(gmdate("Y-m-d H:i:s"));
    }
}
