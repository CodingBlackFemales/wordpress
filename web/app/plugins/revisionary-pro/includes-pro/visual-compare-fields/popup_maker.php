<?php
defined('ABSPATH') || exit;

return ['popup_maker' => ['label' => 'Popup Maker', 'classifications' => array_fill_keys([
    'data_version', '_pum_built_in', '_pum_user_modified', 'popup_analytic_last_opened',
    'popup_analytic_opened_count', 'popup_conversion_count', 'popup_count_reset',
    'popup_last_opened', 'popup_open_count', 'popup_open_count_total',
    'popup_old_easy_modal_id', 'popup_theme_defaults_set', 'popup_theme_old_easy_modal_id',
], 'internal')]];
