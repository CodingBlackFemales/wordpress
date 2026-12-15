<?php

namespace WPMailSMTP\Pro\Deprecated;

/**
 * Deprecated WPMailSMTP\Pro\Multisite methods, kept for backward compatibility.
 *
 * @since 4.10.5
 */
trait Multisite {

	/**
	 * Add the multisite network_wide plugin setting HTML output.
	 *
	 * @deprecated 4.10.5
	 *
	 * @since 2.2.0
	 *
	 * @param string $settings_output Default HTML output for General settings tab.
	 *
	 * @return string
	 */
	public function add_multisite_network_wide_setting( $settings_output ) {

		_deprecated_function( __CLASS__ . '::' . __FUNCTION__, '4.10.5', '\WPMailSMTP\Pro\Admin\Pages\NetworkSettingsTab::display()' );

		return $settings_output;
	}

	/**
	 * Use the global plugin settings crypto secret key if network-wide setting is enabled.
	 *
	 * @deprecated 4.11.0
	 *
	 * @since 2.5.3
	 *
	 * @param string $key Default crypto secret key.
	 *
	 * @return string
	 */
	public function filter_crypto_secret_key( $key ) {

		_deprecated_function( __METHOD__, '4.11.0', '\WPMailSMTP\Pro\Multisite::filter_crypto_secret_key_blog_id' );

		return $key;
	}
}
