<?php

namespace WPMailSMTP\Pro\Abilities;

use WP_Error;

/**
 * Strict connection ID handling shared by the abilities that take a `connection_id`.
 *
 * @since 4.11.0
 */
trait ConnectionIdTrait {

	/**
	 * Connection ID from the input, rejected when sanitization would change it.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return string|WP_Error
	 */
	protected function get_connection_id( array $args ) {

		$raw = $args['connection_id'] ?? '';

		if ( is_scalar( $raw ) && sanitize_key( (string) $raw ) === (string) $raw ) {
			return (string) $raw;
		}

		return $this->connection_not_found();
	}

	/**
	 * Error for a connection ID that matches no connection.
	 *
	 * @since 4.11.0
	 *
	 * @return WP_Error
	 */
	protected function connection_not_found() {

		return new WP_Error(
			'wp_mail_smtp_connection_not_found',
			esc_html__( 'No connection with this ID.', 'wp-mail-smtp-pro' ),
			[ 'status' => 404 ]
		);
	}
}
