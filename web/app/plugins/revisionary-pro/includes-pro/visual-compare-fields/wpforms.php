<?php
defined('ABSPATH') || exit;

return ['wpforms' => ['label' => 'WPForms', 'classifications' => array_fill_keys([
    '_wpforms_ai_revisions', 'wpforms_form_locations', 'wpforms_entries_count',
    'wpforms_entries_count_previous_week', 'wpforms_entries_count_previous_week_skip_trends',
    'wpforms_lite_connect_form_entries_count', 'wpforms_product_events_published',
    'wpforms_product_events_integrations', 'wpforms_product_events_entries',
], 'internal')]];
