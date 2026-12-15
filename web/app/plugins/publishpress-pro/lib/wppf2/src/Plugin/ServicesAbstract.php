<?php

/**
 * @package     WPPF2
 * @author      PublishPress <help@publishpress.com>
 * @copyright   copyright (C) 2019 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.0
 */

namespace WPPF2\Plugin;

abstract class ServicesAbstract
{
    public const PLUGIN_NAME = 'pluginName';

    public const PLUGIN_TITLE = 'pluginTitle';

    public const PLUGIN_VERSION = 'pluginVersion';

    public const PLUGIN_FILE = 'pluginFile';

    public const PLUGIN_DIR_PATH = 'pluginDirPath';

    public const MODULES_DIR_PATH = 'modulesDirPath';

    public const TEXT_DOMAIN = 'textDomain';

    public const TRANSLATOR = 'translator';

    public const HOOKS_HANDLER = 'hooksLoader';

    public const PLUGINS_HANDLER = 'pluginsLoader';

    public const PLUGIN_INITIALIZER = 'pluginInitializer';

    public const TEMPLATE_LOADER = 'templateLoader';

    public const ACTIVE_STYLE_SHEET_PATH = 'activeStyleSheetPath';

    public const ACTIVE_THEME_PATH = 'activeThemePath';

    public const FILESYSTEM = 'filesystem';

    public const BUFFER = 'buffer';

    public const EDD_CONNECTOR = 'eddConnector';

    public const LICENSE_KEY = 'licenseKey';

    public const LICENSE_STATUS = 'licenseStatus';

    public const LEGACY_PLUGIN = 'legacyPlugin';

    public const MAIN_MODULE = 'mainModule';

    public const MATH_HELPER = 'mathHelper';

    public const SETTINGS_HANDLER = 'settingsHandler';

    public const DISPLAY_BRANDING = 'display_branding';

    public const SETTINGS = 'settings';
}
