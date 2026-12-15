<?php

/**
 * @package     WPPF2
 * @author      PublishPress <help@publishpress.com>
 * @copyright   copyright (C) 2019 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.0
 */

namespace WPPF2\WP;

abstract class HooksAbstract
{
    public const ACTION_INIT = 'init';

    public const ACTION_PLUGINS_LOADED = 'plugins_loaded';

    public const ACTION_ADMIN_INIT = 'admin_init';
}
