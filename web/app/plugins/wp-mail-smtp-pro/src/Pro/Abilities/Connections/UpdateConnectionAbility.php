<?php

namespace WPMailSMTP\Pro\Abilities\Connections;

use WP_Error;
use WPMailSMTP\Pro\AdditionalConnections\ConnectionsRepository;

/**
 * Ability: change settings of an Additional Connection.
 *
 * @since 4.11.0
 */
class UpdateConnectionAbility extends AbstractConnectionAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'update-connection';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Update Connection', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Change settings of an Additional Connection. SMTP host, port and encryption are set by the user on the connection page. API keys and passwords can\'t be set through this ability; ask the user to enter them on the connection page.', 'wp-mail-smtp-pro' );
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
				'settings'      => [
					'description'          => esc_html__( 'Map of setting key to new value.', 'wp-mail-smtp-pro' ),
					'type'                 => 'object',
					'properties'           => $this->get_settings_access()->get_input_properties(),
					'patternProperties'    => $this->get_settings_access()->get_pattern_properties(),
					'additionalProperties' => false,
					'minProperties'        => 1,
				],
			],
			'required'             => [ 'connection_id', 'settings' ],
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
				'written'  => [
					'description' => esc_html__( 'Keys that were stored.', 'wp-mail-smtp-pro' ),
					'type'        => 'array',
					'items'       => [ 'type' => 'string' ],
				],
				'shadowed' => [
					'description' => esc_html__( 'Keys skipped because a wp-config constant overrides them.', 'wp-mail-smtp-pro' ),
					'type'        => 'array',
					'items'       => [ 'type' => 'string' ],
				],
			],
		];
	}

	/**
	 * Settings are changed in place, not removed.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_destructive(): bool {

		return false;
	}

	/**
	 * Storing the same values again leaves the same state.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return true;
	}

	/**
	 * Validate the input and store the settings.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return array|WP_Error
	 */
	protected function run( array $args ) {

		$this->changed = [];

		$connections   = wp_mail_smtp()->get_pro()->get_additional_connections();
		$connection_id = $this->get_connection_id( $args );

		if ( is_wp_error( $connection_id ) ) {
			return $connection_id;
		}

		$connection = $connections->get_connection( $connection_id );

		if ( ! $connection ) {
			return $this->connection_not_found();
		}

		$values = isset( $args['settings'] ) ? $this->normalize_input( $args['settings'] ) : [];

		if ( ! $values ) {
			return new WP_Error(
				'wp_mail_smtp_invalid_setting',
				esc_html__( 'Provide at least one setting to update.', 'wp-mail-smtp-pro' ),
				[ 'status' => 400 ]
			);
		}

		$resolved = $this->resolve_settings(
			$this->get_settings_access( $connection->get_options() ),
			$values,
			$connections->get_connection_admin_page_url( $connection )
		);

		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$result = ( new ConnectionsRepository() )->update( $connection->get_id(), $resolved );

		if ( ! is_wp_error( $result ) ) {
			$this->changed = $result['written'];
		}

		return $result;
	}
}
