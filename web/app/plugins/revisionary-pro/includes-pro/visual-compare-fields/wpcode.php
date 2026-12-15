<?php
defined('ABSPATH') || exit;

return ['wpcode' => ['label' => 'WPCode', 'classifications' => array_fill_keys([
    '_wpcode_compiled_code', '_wpcode_last_error', '_wpcode_recently_deactivated',
    '_wpcode_recently_deactivated_error_line', '_wpcode_cloud_id', '_wpcode_library_id',
    '_wpcode_library_version', '_wpcode_library_author', '_wpcode_snippet_version',
], 'internal')]];
