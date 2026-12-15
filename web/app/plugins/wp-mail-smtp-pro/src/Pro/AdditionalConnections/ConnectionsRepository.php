<?php

namespace WPMailSMTP\Pro\AdditionalConnections;

use WP_Error;
use WPMailSMTP\Options;
use WPMailSMTP\Settings\ArgsRegistry;
use WPMailSMTP\Settings\Registry;
use WPMailSMTP\Settings\Writer;

/**
 * Additional Connections repository.
 *
 * @since 4.11.0
 */
class ConnectionsRepository {

	/**
	 * Registry args a connection stores: `connection.name`, `mail.*`, `smtp.*`
	 * and the mailer groups, with the env fallback off.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_args() {

		$groups = array_merge( [ 'mail' ], Options::$mailers );
		$args   = [
			[
				'flag'     => 'connection.name',
				'type'     => 'string',
				'required' => true,
			],
		];

		foreach ( ( new Registry() )->get_args() as $arg ) {
			$path = ! empty( $arg['storage_path'] ) ? $arg['storage_path'] : $arg['flag'];

			if ( in_array( strstr( $path, '.', true ), $groups, true ) ) {
				$args[] = $arg;
			}
		}

		return array_map(
			static function ( $arg ) {

				$arg['env_var'] = '';

				return $arg;
			},
			$args
		);
	}

	/**
	 * Add an Additional Connection.
	 *
	 * @since 4.11.0
	 *
	 * @param array $resolved      Map of flag => coerced value; must hold `connection.name` and `mail.mailer`.
	 * @param bool  $defer_secrets Skip validation of sensitive args, so the secrets can be entered later.
	 * @param array $defer_flags   Further flags to skip validation of, so the user can enter them later.
	 *
	 * @return string|WP_Error The new connection ID.
	 */
	public function add( array $resolved, $defer_secrets = false, array $defer_flags = [] ) {

		$name = isset( $resolved['connection.name'] ) ? sanitize_text_field( $resolved['connection.name'] ) : '';

		if ( $name === '' ) {
			return $this->error( 'wp_mail_smtp_connection_name_empty', __( 'The connection name cannot be empty.', 'wp-mail-smtp-pro' ), 400 );
		}

		$args = $this->get_args();

		if ( $defer_secrets || $defer_flags ) {
			$args = array_values(
				array_filter(
					$args,
					static function ( $arg ) use ( $defer_secrets, $defer_flags ) {

						return ! ( $defer_secrets && ! empty( $arg['sensitive'] ) ) && ! in_array( $arg['flag'], $defer_flags, true );
					}
				)
			);
		}

		$errors = ( new Writer( new ArgsRegistry( $args ) ) )->get_errors( $resolved );

		if ( ! empty( $errors ) ) {
			return $this->invalid( $errors );
		}

		$connection_id = uniqid();

		$result = ( new Writer( new ArgsRegistry( $this->get_args() ), new ConnectionOptions( $connection_id ) ) )->store( $resolved );

		if ( empty( $result['written'] ) ) {
			return $this->not_stored( $result['shadowed'] );
		}

		return $connection_id;
	}

	/**
	 * Update settings of an Additional Connection.
	 *
	 * @since 4.11.0
	 *
	 * @param string $connection_id Connection ID.
	 * @param array  $resolved      Map of flag => coerced value.
	 *
	 * @return array|WP_Error Result of Writer::store(): `written` and `shadowed` flags.
	 */
	public function update( $connection_id, array $resolved ) {

		if ( ! $this->exists( $connection_id ) ) {
			return $this->not_found( $connection_id );
		}

		$writer = new Writer( new ArgsRegistry( $this->get_args() ), new ConnectionOptions( $connection_id ) );
		$errors = [];

		foreach ( $resolved as $flag => $value ) {
			$errors = array_merge( $errors, $writer->get_single_errors( $flag, $value ) );
		}

		if ( ! empty( $errors ) ) {
			return $this->invalid( $errors );
		}

		return $writer->store( $resolved );
	}

	/**
	 * Remove an Additional Connection unless it is the Backup Connection or used by a Smart Routing rule.
	 *
	 * @since 4.11.0
	 *
	 * @param string $connection_id Connection ID.
	 *
	 * @return true|WP_Error
	 */
	public function remove( $connection_id ) {

		if ( ! $this->exists( $connection_id ) ) {
			return $this->not_found( $connection_id );
		}

		$options = Options::init();

		if ( $options->get( 'backup_connection', 'connection_id' ) === $connection_id ) {
			return $this->error(
				'wp_mail_smtp_connection_is_backup',
				__( 'This connection is the Backup Connection. Clear the Backup Connection first.', 'wp-mail-smtp-pro' ),
				409
			);
		}

		$routes = $options->get( 'smart_routing', 'routes' );

		if ( is_array( $routes ) && in_array( $connection_id, array_column( $routes, 'connection_id' ), true ) ) {
			return $this->error(
				'wp_mail_smtp_connection_in_routing',
				__( 'This connection is used by a Smart Routing rule. Remove the rule first.', 'wp-mail-smtp-pro' ),
				409
			);
		}

		wp_mail_smtp()->get_pro()->get_additional_connections()->remove_connection( $connection_id );

		return true;
	}

	/**
	 * Set the Backup Connection; an empty ID clears it.
	 *
	 * @since 4.11.0
	 *
	 * @param string $connection_id Connection ID, or an empty string.
	 *
	 * @return true|WP_Error
	 */
	public function set_backup( $connection_id ) {

		if ( $connection_id !== '' ) {
			$usable = $this->check_usable( $connection_id );

			if ( is_wp_error( $usable ) ) {
				return $usable;
			}
		}

		$result = ( new Writer() )->store( [ 'backup_connection.connection_id' => $connection_id ] );

		if ( empty( $result['written'] ) ) {
			return $this->not_stored( $result['shadowed'] );
		}

		return true;
	}

	/**
	 * Get all Additional Connections.
	 *
	 * @since 4.11.0
	 *
	 * @return array[] Items with `id`, `name`, `mailer` and `is_backup`.
	 */
	public function get_all() {

		$backup_id = Options::init()->get( 'backup_connection', 'connection_id' );
		$items     = [];

		foreach ( wp_mail_smtp()->get_pro()->get_additional_connections()->get_connections() as $connection ) {
			// An all-digit ID comes back as an int, since PHP turns numeric array keys into integers.
			$id = (string) $connection->get_id();

			$items[] = [
				'id'        => $id,
				'name'      => $connection->get_name(),
				'mailer'    => $connection->get_mailer_slug(),
				'is_backup' => $id === (string) $backup_id,
			];
		}

		return $items;
	}

	/**
	 * Check that a connection exists and its mailer is fully set up, so it can send email.
	 *
	 * @since 4.11.0
	 *
	 * @param string $connection_id Connection ID.
	 *
	 * @return true|WP_Error
	 */
	public function check_usable( $connection_id ) {

		$additional_connections = wp_mail_smtp()->get_pro()->get_additional_connections();
		$connection             = $additional_connections->get_connection( $connection_id );

		if ( $connection === false ) {
			return $this->not_found( $connection_id );
		}

		if ( ! $connection->get_mailer()->is_mailer_complete() ) {
			return $this->error(
				'wp_mail_smtp_connection_incomplete',
				sprintf(
					/* translators: %s is the URL of the connection's settings page. */
					__( 'This connection is not fully set up yet. Finish it here first: %s', 'wp-mail-smtp-pro' ),
					$additional_connections->get_connection_admin_page_url( $connection )
				),
				400
			);
		}

		return true;
	}

	/**
	 * Whether the connection exists.
	 *
	 * @since 4.11.0
	 *
	 * @param string $connection_id Connection ID.
	 *
	 * @return bool
	 */
	private function exists( $connection_id ) {

		return wp_mail_smtp()->get_pro()->get_additional_connections()->connection_exists( $connection_id );
	}

	/**
	 * Build the not-found error.
	 *
	 * @since 4.11.0
	 *
	 * @param string $connection_id Connection ID.
	 *
	 * @return WP_Error
	 */
	private function not_found( $connection_id ) {

		return $this->error(
			'wp_mail_smtp_connection_not_found',
			sprintf(
				/* translators: %s is a connection ID. */
				__( 'No connection with ID %s.', 'wp-mail-smtp-pro' ),
				$connection_id
			),
			404
		);
	}

	/**
	 * Build the nothing-stored error.
	 *
	 * @since 4.11.0
	 *
	 * @param string[] $shadowed Flags skipped because a wp-config constant is defined.
	 *
	 * @return WP_Error
	 */
	private function not_stored( array $shadowed ) {

		return new WP_Error(
			'wp_mail_smtp_not_stored',
			__( 'Nothing was stored.', 'wp-mail-smtp-pro' ),
			[
				'status'   => 500,
				'shadowed' => $shadowed,
			]
		);
	}

	/**
	 * Build the validation error.
	 *
	 * @since 4.11.0
	 *
	 * @param string[] $errors Validation messages.
	 *
	 * @return WP_Error
	 */
	private function invalid( array $errors ) {

		return new WP_Error(
			'wp_mail_smtp_connection_invalid',
			__( 'The connection settings are not valid.', 'wp-mail-smtp-pro' ),
			[
				'status' => 400,
				'errors' => $errors,
			]
		);
	}

	/**
	 * Build an error with an HTTP status.
	 *
	 * @since 4.11.0
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param int    $status  HTTP status.
	 *
	 * @return WP_Error
	 */
	private function error( $code, $message, $status ) {

		return new WP_Error( $code, $message, [ 'status' => $status ] );
	}
}
