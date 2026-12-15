<?php
namespace PublishPress\Permissions\Compat;

\defined('ABSPATH') || exit;

class PostFiltersFront
{
    function __construct() {
        // Shared Free integration is loaded independently of this optional Pro module.
    }

    public function previewPost($post_id, $query) {
        require_once(PRESSPERMIT_CLASSPATH . '/Compat/PublicPreview.php');
        return PublicPreview::postForQuery($post_id, $query);
    }
}
