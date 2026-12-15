<?php

namespace WPMailSMTP\Pro\Abilities\Alerts;

use WP_Error;
use WPMailSMTP\Pro\Alerts\AlertsRepository;

/**
 * Ability: remove a connection from an alert channel.
 *
 * @since 4.11.0
 */
class RemoveAlertAbility extends AbstractAlertAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'remove-alert';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Remove Alert', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Permanently remove a connection from an alert channel. The remaining connections are renumbered from 0. Without an index the last connection is removed.', 'wp-mail-smtp-pro' );
	}

	/**
	 * Input schema.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_input_schema() {

		return [
			'type'                 => 'object',
			'properties'           => [
				'channel' => [
					'description' => esc_html__( 'Alert channel, as listed by list-alerts.', 'wp-mail-smtp-pro' ),
					'type'        => 'string',
					'enum'        => ( new AlertsRepository() )->get_channels(),
				],
				'index'   => [
					'description' => esc_html__( 'Connection index, as returned by list-alerts. Defaults to the last connection.', 'wp-mail-smtp-pro' ),
					'type'        => 'integer',
					'minimum'     => 0,
				],
			],
			'required'             => [ 'channel' ],
			'additionalProperties' => false,
		];
	}

	/**
	 * Output schema.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_output_schema() {

		return [
			'type'       => 'object',
			'properties' => [
				'removed_index' => [ 'type' => 'integer' ],
			],
		];
	}

	/**
	 * Removing deletes the connection.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_destructive(): bool {

		return true;
	}

	/**
	 * Rows renumber after a removal, so repeating a call removes a different row.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return false;
	}

	/**
	 * Remove the connection.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return array|WP_Error
	 */
	protected function run( array $args ) {

		$this->changed = [];

		// A fresh repository per run: it remembers the shadowed flags of its last write.
		$repository = new AlertsRepository();
		$channel    = is_string( $args['channel'] ?? null ) ? $args['channel'] : '';
		$index      = $args['index'] ?? null;

		if ( $index !== null && ! is_int( $index ) && ! ( is_string( $index ) && ctype_digit( $index ) ) ) {
			return new WP_Error(
				'wp_mail_smtp_alert_invalid',
				esc_html__( 'The index must be a whole number.', 'wp-mail-smtp-pro' ),
				[ 'status' => 400 ]
			);
		}

		$removed = $repository->remove( $channel, $index );

		if ( is_wp_error( $removed ) ) {
			return $removed;
		}

		$this->changed = [ $repository->get_group( $channel ) . '.connections' ];

		return [ 'removed_index' => (int) $removed ];
	}
}
