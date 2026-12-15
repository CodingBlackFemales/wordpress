<?php

namespace WPMailSMTP\Pro\Abilities\Connections;

use WP_Error;
use WPMailSMTP\Abilities\Settings\SettingsAccess;
use WPMailSMTP\Pro\AdditionalConnections\ConnectionOptions;
use WPMailSMTP\Pro\AdditionalConnections\ConnectionsRepository;

/**
 * Ability: add an Additional Connection.
 *
 * @since 4.11.0
 */
class AddConnectionAbility extends AbstractConnectionAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'add-connection';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Add Connection', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Add an Additional Connection. SMTP host, port and encryption are set by the user on the connection page. API keys and passwords can\'t be set through this ability: the connection is added without them, and the result holds a link where the user enters them.', 'wp-mail-smtp-pro' );
	}

	/**
	 * Input schema.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_input_schema() {

		$properties = $this->get_settings_access()->get_input_properties();

		unset( $properties['connection.name'] );

		return [
			'type'                 => 'object',
			'properties'           => [
				'name'     => [
					'description' => esc_html__( 'Connection name shown in the admin.', 'wp-mail-smtp-pro' ),
					'type'        => 'string',
					'minLength'   => 1,
				],
				'settings' => [
					'description'          => esc_html__( 'Map of setting key to value. Must include mail.mailer.', 'wp-mail-smtp-pro' ),
					'type'                 => 'object',
					'properties'           => $properties,
					'patternProperties'    => $this->get_settings_access()->get_pattern_properties(),
					'required'             => [ 'mail.mailer' ],
					'additionalProperties' => false,
				],
			],
			'required'             => [ 'name', 'settings' ],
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
				'id'           => [
					'description' => esc_html__( 'ID of the new connection.', 'wp-mail-smtp-pro' ),
					'type'        => 'string',
				],
				'settings_url' => [
					'description' => esc_html__( 'Page where the user enters the connection\'s API key or password.', 'wp-mail-smtp-pro' ),
					'type'        => 'string',
				],
			],
		];
	}

	/**
	 * Adding creates a new connection, it does not remove data.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_destructive(): bool {

		return false;
	}

	/**
	 * Each call adds another connection.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return false;
	}

	/**
	 * Validate the input and add the connection.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return array|WP_Error
	 */
	protected function run( array $args ) {

		$this->changed = [];

		$name   = isset( $args['name'] ) && is_scalar( $args['name'] ) ? (string) $args['name'] : '';
		$values = isset( $args['settings'] ) ? $this->normalize_input( $args['settings'] ) : [];

		$access   = $this->get_settings_access( new ConnectionOptions( 'new' ) );
		$list_url = add_query_arg( 'tab', 'connections', wp_mail_smtp()->get_admin()->get_admin_page_url() );
		$resolved = $this->resolve_settings( $access, $values, $list_url );

		if ( is_wp_error( $resolved ) ) {
			return $this->point_refusal_to_new_connection( $resolved );
		}

		$resolved['connection.name'] = $name;

		$connection_id = ( new ConnectionsRepository() )->add( $resolved, true, SettingsAccess::USER_ONLY_FLAGS );

		if ( is_wp_error( $connection_id ) ) {
			return $connection_id;
		}

		$this->changed = array_keys( $resolved );
		$connections   = wp_mail_smtp()->get_pro()->get_additional_connections();
		$connection    = $connections->get_connection( $connection_id );

		return [
			'id'           => $connection_id,
			'settings_url' => $connection ? $connections->get_connection_admin_page_url( $connection ) : $list_url,
		];
	}

	/**
	 * Tell the assistant to add the connection without the settings only the user may enter.
	 *
	 * @since 4.11.0
	 *
	 * @param WP_Error $error Validation error.
	 *
	 * @return WP_Error
	 */
	private function point_refusal_to_new_connection( WP_Error $error ) {

		if ( ! in_array( $error->get_error_code(), [ 'wp_mail_smtp_secret_manual_entry', 'wp_mail_smtp_secret_bound_setting' ], true ) ) {
			return $error;
		}

		return new WP_Error(
			$error->get_error_code(),
			esc_html__( 'API keys, passwords and the SMTP host, port and encryption can\'t be set by an AI assistant. Add the connection without them, then ask the user to enter them at the settings_url in the result.', 'wp-mail-smtp-pro' ),
			$error->get_error_data()
		);
	}
}
