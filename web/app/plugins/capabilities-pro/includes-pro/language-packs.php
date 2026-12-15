<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/hub-language-packs.php';

function pp_capabilities_pro_init_translations()
{
    static $initialized = false;
    if ($initialized) {
        return;
    }
    $initialized = true;

    if (class_exists(\PublishPress\BundledTranslations\BundledTranslations::class)) {
        $translations = new \PublishPress\BundledTranslations\BundledTranslations(
            'capabilities-pro',
            dirname(__DIR__) . '/languages',
            dirname(__DIR__) . '/capabilities-pro.php'
        );
        $translations->init();
    }
    $packs = new PP_Capabilities_Hub_Language_Packs(
        'capabilities-pro',
        'publishpress-capabilities-pro',
        'PUBLISHPRESS_CAPS_PRO_VERSION'
    );
    $packs->register();

    // The temporary Free dependency may predate its Hub loader implementation.
    if (!function_exists('pp_capabilities_init_translations') && !pp_capabilities_pro_is_free_plugin_active()) {
        $freePacks = new PP_Capabilities_Hub_Language_Packs(
            'capability-manager-enhanced',
            'publishpress-capabilities',
            'CAPSMAN_VERSION'
        );
        $freePacks->register();
    }
}
