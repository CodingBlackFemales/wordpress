<?php
defined('ABSPATH') || exit;

return [
    'theme_go' => [
        'label' => 'Go',
        'fields' => [
            'hide_page_title' => RevisionaryVisualCompareFieldProviders::field('Hide page title', 'Content visibility', ['enabled' => 'Hidden', 'disabled' => 'Visible']),
        ],
    ],
];
