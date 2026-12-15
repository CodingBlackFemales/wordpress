<?php

/**
 * Escape Yoast column values before Content Overview / Content Board echo them.
 *
 * Called from the fallthrough of:
 * - modules/content-overview-pro/content-overview-pro.php
 * - modules/content-board-pro/content-board-pro.php
 *
 * @package PublishPress
 */

if (! class_exists('PP_Pro_Yoast_Column_Value')) {
    class PP_Pro_Yoast_Column_Value
    {
        /**
         * @param string $column_name Yoast key after the ppch_co_yoast_seo__yoast_wpseo_ prefix.
         * @param mixed  $raw_value   Value from WPSEO_Meta::get_value().
         * @return string
         */
        public static function format($column_name, $raw_value)
        {
            if (! is_scalar($raw_value) || $raw_value === '' || $raw_value === false) {
                return '';
            }

            $raw_value = (string) $raw_value;

            if (in_array($column_name, ['opengraph-image', 'twitter-image'], true)) {
                $url = esc_url($raw_value);
                if ($url === '') {
                    return '';
                }

                return '<a target="_blank" rel="noopener noreferrer" href="' . $url . '">' . esc_html($raw_value) . '</a>';
            }

            return esc_html($raw_value);
        }
    }
}
