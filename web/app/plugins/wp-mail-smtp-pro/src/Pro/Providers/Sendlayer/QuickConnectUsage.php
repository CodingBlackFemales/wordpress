<?php

namespace WPMailSMTP\Pro\Providers\Sendlayer;

use WPMailSMTP\Pro\Multisite;
use WPMailSMTP\Providers\Sendlayer\QuickConnectUsage as LiteQuickConnectUsage;

/**
 * Quick Connect usage state kept in the main site's record when network-wide
 * settings are enabled: the SendLayer connection lives on the main site then, so
 * every subsite has to agree on one view of the usage notices.
 *
 * @since 4.10.5
 */
class QuickConnectUsage extends LiteQuickConnectUsage {

	/**
	 * Read the state record from the database.
	 *
	 * @since 4.10.5
	 *
	 * @return mixed
	 */
	protected function get_stored_state() {

		if ( ! Multisite::use_global_plugin_settings() ) {
			return parent::get_stored_state();
		}

		return get_blog_option( get_main_site_id(), self::STATE_OPTION, [] );
	}

	/**
	 * Write the state record to the database.
	 *
	 * @since 4.10.5
	 *
	 * @param array $state State to save.
	 */
	protected function update_stored_state( array $state ) {

		if ( ! Multisite::use_global_plugin_settings() ) {
			parent::update_stored_state( $state );

			return;
		}

		update_blog_option( get_main_site_id(), self::STATE_OPTION, $state );
	}
}
