<?php
namespace PublishPress\Permissions\FileAccess;

\defined('ABSPATH') || exit;

/**
 * Rewrite class
 *
 * Nginx configuration file generation.
 * 
 * Currently requires separate server intervention to trigger Nginx config reload.
 * To output Nginx rewrite rules, define the following constants in wp-config.php:
 *	
 *		define( 'PP_NGINX_CFG_PATH', '/path/to/your/supplemental/file.conf' );
 *		define( 'PP_FILE_ROOT', '/wp-content' );  // typical configuration (modify with actual path to folder your uploads folder is in, relative to http root) 
 *
 *	NOTE that you will need to provide your own server scripts to trigger an Nginx reload upon config file update.
 *	
 *	On network installations, rules from all sites are inserted into the same file, specified by PP_NGINX_CFG_PATH.  Each site's rules are preceded by a distinguishing comment tag.
 *	
 *	To disable .htaccess output, define the following constant (in addition to PP_NGINX_CFG_PATH) :
 *	
 *		define( 'PP_NO_HTACCESS', true );
 *	
 *	You may manually force regeneration of Nginx or .htaccess rules by creating the file defined in this constant:
 *	
 *		define( 'PP_FILE_REGEN_TRIGGER', '/path/to/your/trigger/file' ); 
 * 
 * @package PressPermit
 * @author Kevin Behrens <kevin@agapetry.net>
 * @copyright Copyright (c) 2011-2018, Agapetry Creations LLC
 *
 */
class RewriteRulesNginx
{
    static function &buildSiteFileConfig($args = [], &$owners = null)
    {
        $defaults = ['regenerate_keys' => false];
        $args = array_merge($defaults, (array)$args);
        foreach (array_keys($defaults) as $var) {
            $$var = $args[$var];
        }

        global $wpdb;

        $home_root = wp_parse_url(get_option('home'));

        if (!isset($home_root['path'])) {
            $home_root['path'] = '/';
        }

        $home_root = trailingslashit($home_root['path']);

        $uploads = FileAccess::getUploadInfo();

        $baseurl = trailingslashit($uploads['baseurl']);

        $arr_url = wp_parse_url($baseurl);

        $rewrite_base = $arr_url['path'];

        if (defined('PP_FILE_ROOT')) {
            $pos = strpos($rewrite_base, PP_FILE_ROOT);
            if ($pos) {
                $rewrite_base = substr($rewrite_base, $pos);
            }
        }

        $new_rules = "\n";

        if (null === $owners) {
            require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/Analyst.php');
            $attachment_results = Analyst::identifyProtectedAttachments();
            $owners = $attachment_results ? AttachmentFiles::inventory($attachment_results) : [];
        }

        if (!$owners) {
            return $new_rules;
        }

        if (is_multisite())
            $new_rules .= "location ~* $rewrite_base" . ' {' . "\n";
        else
            $new_rules .= "location $rewrite_base" . ' {' . "\n";

        require_once(PRESSPERMIT_FILEACCESS_CLASSPATH . '/AttachmentFiles.php');
        foreach ($owners as $path => $owner) {
            AttachmentFiles::checkBudget();
            $pattern = preg_quote($rewrite_base . $path, '#');
            $pattern = str_replace(['"', '\$'], ['\\x22', '\\x24'], $pattern);
            $target = rawurlencode($path);
            $new_rules .= 'rewrite "^' . $pattern . '$" "' . $home_root . 'index.php?attachment=' . $target . '&pp_rewrite=1" last;' . "\n";
        }


        $new_rules .= '}' . "\n";

        return $new_rules;
    }

    public static function replaceSiteRules($filename, $blog_id, $rules, $remove_legacy)
    {
        return RewriteRules::replaceMarkedRules(
            $filename,
            'Press Permit - site ' . (int) $blog_id,
            $rules,
            $remove_legacy ? ['Press Permit'] : []
        );
    }
}
