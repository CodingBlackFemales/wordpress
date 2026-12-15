<?php
defined('ABSPATH') || exit;

return [
    'theme_popularfx' => [
        'label' => 'PopularFX',
        'fields' => [
            'pagelayer_template_type' => RevisionaryVisualCompareFieldProviders::field('Template type', 'Template', ['header' => 'Header', 'footer' => 'Footer', 'archive' => 'Archive', 'single' => 'Single']),
        ],
    ],
];
