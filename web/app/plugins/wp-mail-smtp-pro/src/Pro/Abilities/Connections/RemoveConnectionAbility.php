<?php

namespace WPMailSMTP\Pro\Abilities\Connections;

use WPMailSMTP\Pro\AdditionalConnections\ConnectionsRepository;

/**
 * Ability: remove an Additional Connection.
 *
 * @since 4.11.0
 */
class RemoveConnectionAbility extends AbstractConnectionAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'remove-connection';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Remove Connection', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Permanently remove an Additional Connection. Refused while it is the Backup Connection or is used by a Smart Routing rule.', 'wp-mail-smtp-pro' );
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
				'connection_id' => $this->connection_id_schema(),
			],
			'required'             => [ 'connection_id' ],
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
				'removed' => [ 'type' => 'boolean' ],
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
	 * Removing again leaves the same state.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return true;
	}

	/**
	 * Remove the connection.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return array|\WP_Error
	 */
	protected function run( array $args ) {

		$this->changed = [];

		$connection_id = $this->get_connection_id( $args );

		if ( is_wp_error( $connection_id ) ) {
			return $connection_id;
		}

		$result = ( new ConnectionsRepository() )->remove( $connection_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->changed = [ 'connection_id' ];

		return [ 'removed' => true ];
	}
}
