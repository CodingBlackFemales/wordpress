<?php

namespace WPMailSMTP\Pro;

use WPMailSMTP\Options as LiteOptions;

/**
 * Plugin options that live in the main site's record when network-wide settings are enabled.
 *
 * @since 4.10.5
 */
class Options extends LiteOptions {

	/**
	 * Read the options record from the database.
	 *
	 * @since 4.10.5
	 *
	 * @return array
	 */
	protected function get_stored_options() {

		if ( ! Multisite::use_global_plugin_settings() ) {
			return parent::get_stored_options();
		}

		return get_blog_option( get_main_site_id(), static::META_KEY, [] );
	}

	/**
	 * Write the options record to the database.
	 *
	 * @since 4.10.5
	 *
	 * @param array $options Options to save.
	 */
	protected function update_stored_options( $options ) {

		if ( ! Multisite::use_global_plugin_settings() ) {
			parent::update_stored_options( $options );

			return;
		}

		update_blog_option( get_main_site_id(), static::META_KEY, $options );
	}
}
