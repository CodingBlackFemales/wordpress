<?php
namespace PublishPress\Permissions\FileAccess;

\defined('ABSPATH') || exit;

class Network {
    public static function msBlogsRewriting()
    {
        return is_multisite() && get_site_option('ms_files_rewriting');
    }

    public static function networkActivating() 
    {
        return isset($_SERVER['REQUEST_URI']) && strpos(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])), 'network/plugins.php')
        && ( !PWP::empty_REQUEST('activate') || PWP::is_REQUEST('action', 'activate'));
    }
}
