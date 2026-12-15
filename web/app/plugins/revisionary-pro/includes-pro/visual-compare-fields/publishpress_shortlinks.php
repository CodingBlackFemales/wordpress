<?php
defined('ABSPATH') || exit;

return ['publishpress_shortlinks' => ['label' => 'PublishPress Shortlinks', 'classification_prefixes' => ['_tinypress_migration_' => 'internal', '_pb_settings_errors_' => 'internal'], 'classifications' => array_fill_keys(['is_revision_link', 'source_post_id', 'source_post_type'], 'internal')]];
