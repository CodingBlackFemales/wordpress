<?php

namespace WPMailSMTP\Pro\Abilities\Connections;

use WPMailSMTP\Pro\AdditionalConnections\ConnectionsRepository;

/**
 * Ability: set or clear the Backup Connection.
 *
 * @since 4.11.0
 */
class SetBackupConnectionAbility extends AbstractConnectionAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'set-backup-connection';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Set Backup Connection', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Set the Backup Connection used when the primary connection fails to send. An empty connection ID clears it.', 'wp-mail-smtp-pro' );
	}

	/**
	 * Input schema.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_input_schema() {

		$schema = $this->connection_id_schema();

		$schema['description'] = esc_html__( 'ID of the connection to use as backup, or an empty string to clear the Backup Connection.', 'wp-mail-smtp-pro' );

		unset( $schema['minLength'] );

		return [
			'type'                 => 'object',
			'properties'           => [
				'connection_id' => $schema,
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
				'backup_connection_id' => [
					'description' => esc_html__( 'ID of the Backup Connection, empty when cleared.', 'wp-mail-smtp-pro' ),
					'type'        => 'string',
				],
			],
		];
	}

	/**
	 * Replaces the setting, no data is removed.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_destructive(): bool {

		return false;
	}

	/**
	 * Setting the same backup again leaves the same state.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return true;
	}

	/**
	 * Store the Backup Connection.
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

		$result = ( new ConnectionsRepository() )->set_backup( $connection_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->changed = [ 'backup_connection.connection_id' ];

		return [ 'backup_connection_id' => $connection_id ];
	}
}
