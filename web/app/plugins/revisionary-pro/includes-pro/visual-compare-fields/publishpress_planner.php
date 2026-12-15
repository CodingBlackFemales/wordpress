<?php
defined('ABSPATH') || exit;

return [
    'publishpress_planner' => [
        'label' => 'PublishPress Planner',
        'prefixes' => ['_pp_editorial_meta_'],
        'caption_prefixes' => ['_pp_editorial_meta_'],
        'prefix_group' => 'Editorial Metadata',
        'fields' => [],
        'blacklist' => ['_psp_default_workflow_name'],
    ],
];
