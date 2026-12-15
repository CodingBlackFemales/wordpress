<?php

namespace WPMailSMTP\Pro\Alerts;

use WP_Error;
use WPMailSMTP\Helpers\SecretHint;
use WPMailSMTP\Options;
use WPMailSMTP\Settings\ArgsRegistry;
use WPMailSMTP\Settings\Registry;
use WPMailSMTP\Settings\Writer;

/**
 * Alert connections repository.
 *
 * @since 4.11.0
 */
class AlertsRepository {

	/**
	 * Flags shadowed by a wp-config constant in the last write.
	 *
	 * @since 4.11.0
	 *
	 * @var string[]
	 */
	private $shadowed = [];

	/**
	 * Channel slugs that have an `alert.<channel>.enabled` flag.
	 *
	 * @since 4.11.0
	 *
	 * @return string[]
	 */
	public function get_channels() {

		$channels = [];

		foreach ( ( new Registry() )->get_args() as $arg ) {
			$parts = explode( '.', $arg['flag'] );

			if ( count( $parts ) === 3 && $parts[0] === 'alert' && $parts[2] === 'enabled' ) {
				$channels[] = $parts[1];
			}
		}

		return $channels;
	}

	/**
	 * Channels whose connections can be added without entering a secret: none of their fields is sensitive.
	 *
	 * @since 4.11.0
	 *
	 * @return string[]
	 */
	public function get_addable_channels() {

		$addable = [];

		foreach ( $this->get_channels() as $channel ) {
			$args = $this->get_row_args( $channel, 0 );

			if ( ! empty( $args ) && ! in_array( true, array_map( 'boolval', array_column( $args, 'sensitive' ) ), true ) ) {
				$addable[] = $channel;
			}
		}

		return $addable;
	}

	/**
	 * Row field args for a channel: its first-row flags re-pointed at `$index`,
	 * named by their last segment, all required, without the env fallback.
	 *
	 * @since 4.11.0
	 *
	 * @param string $channel Channel slug.
	 * @param int    $index   Row index to write to.
	 *
	 * @return array
	 */
	public function get_row_args( $channel, $index ) {

		$fields = [];

		foreach ( ( new Registry() )->get_args() as $arg ) {
			if (
				strpos( $arg['flag'], "alert.{$channel}." ) !== 0 ||
				strpos( $arg['storage_path'] ?? '', '.connections.0.' ) === false
			) {
				continue;
			}

			$arg['flag']         = substr( strrchr( $arg['flag'], '.' ), 1 );
			$arg['storage_path'] = str_replace( '.connections.0.', ".connections.{$index}.", $arg['storage_path'] );
			$arg['required']     = true;
			$arg['env_var']      = '';

			unset( $arg['required_if'] );

			$fields[] = $arg;
		}

		return $fields;
	}

	/**
	 * Maximum rows a channel allows, or -1 for unlimited.
	 *
	 * @since 4.11.0
	 *
	 * @param string $channel Channel slug.
	 *
	 * @return int
	 */
	public function get_max_rows( $channel ) {

		$group = $this->get_group( $channel );

		if ( is_wp_error( $group ) ) {
			return -1;
		}

		foreach ( ( new Loader() )->get_options_all() as $options ) {
			if ( $options->get_group() === $group ) {
				return $options->get_max_connections_count();
			}
		}

		return -1;
	}

	/**
	 * Options group of a channel, e.g. `alert_slack_webhook` for `slack`.
	 *
	 * @since 4.11.0
	 *
	 * @param string $channel Channel slug as used in `alert.<channel>.*` flags.
	 *
	 * @return string|WP_Error
	 */
	public function get_group( $channel ) {

		$arg = ( new Registry() )->find( "alert.{$channel}.enabled" );

		if ( $arg === null ) {
			return $this->error(
				'wp_mail_smtp_alert_unknown_channel',
				sprintf(
					/* translators: %1$s is the alert channel that was passed. %2$s is a comma-separated list of channel slugs. */
					__( 'Unknown alert channel: %1$s (allowed: %2$s)', 'wp-mail-smtp-pro' ),
					$channel,
					implode( ', ', $this->get_channels() )
				)
			);
		}

		return strstr( $arg['storage_path'], '.', true );
	}

	/**
	 * Flags a wp-config constant shadowed during the last ::add() or ::remove() call.
	 *
	 * @since 4.11.0
	 *
	 * @return string[]
	 */
	public function get_shadowed() {

		return $this->shadowed;
	}

	/**
	 * Check that a channel exists and accepts new connections.
	 *
	 * @since 4.11.0
	 *
	 * @param string $channel Channel slug.
	 *
	 * @return true|WP_Error
	 */
	public function validate_addable( $channel ) {

		$group = $this->get_group( $channel );

		if ( is_wp_error( $group ) ) {
			return $group;
		}

		if ( empty( $this->get_row_args( $channel, 0 ) ) ) {
			return $this->error(
				'wp_mail_smtp_alert_channel_not_addable',
				sprintf(
					/* translators: %s is an alert channel slug (e.g. push). */
					__( 'Connections for the %s alert channel cannot be added here.', 'wp-mail-smtp-pro' ),
					$channel
				)
			);
		}

		$max = $this->get_max_rows( $channel );

		if ( $max > 0 && count( $this->rows( $group ) ) >= $max ) {
			return $this->error(
				'wp_mail_smtp_alert_channel_full',
				sprintf(
					/* translators: %1$s is an alert channel slug (e.g. email). %2$d is the maximum number of connections. */
					__( 'The %1$s alert channel allows at most %2$d connections.', 'wp-mail-smtp-pro' ),
					$channel,
					$max
				)
			);
		}

		return true;
	}

	/**
	 * Add a connection to an alert channel.
	 *
	 * @since 4.11.0
	 *
	 * @param string $channel  Channel slug.
	 * @param array  $resolved Field values keyed by the short field flag (e.g. `send_to`).
	 *
	 * @return int|WP_Error The new row index.
	 */
	public function add( $channel, array $resolved ) {

		$addable = $this->validate_addable( $channel );

		if ( is_wp_error( $addable ) ) {
			return $addable;
		}

		$rows   = $this->rows( $this->get_group( $channel ) );
		$index  = empty( $rows ) ? 0 : max( array_keys( $rows ) ) + 1;
		$writer = new Writer( new ArgsRegistry( $this->get_row_args( $channel, $index ) ) );
		$errors = $writer->get_errors( $resolved );

		if ( ! empty( $errors ) ) {
			return $this->error(
				'wp_mail_smtp_alert_invalid',
				__( 'The connection settings are not valid.', 'wp-mail-smtp-pro' ),
				[ 'errors' => $errors ]
			);
		}

		$result         = $writer->store( $resolved );
		$this->shadowed = $result['shadowed'];

		if ( empty( $result['written'] ) ) {
			return $this->not_stored( $result['shadowed'] );
		}

		return $index;
	}

	/**
	 * Remove a connection from an alert channel. The remaining rows are renumbered from 0.
	 *
	 * @since 4.11.0
	 *
	 * @param string          $channel Channel slug.
	 * @param int|string|null $index   Row index, or null for the last row.
	 *
	 * @return int|string|WP_Error The removed index.
	 */
	public function remove( $channel, $index = null ) {

		$group = $this->get_group( $channel );

		if ( is_wp_error( $group ) ) {
			return $group;
		}

		$rows = $this->rows( $group );

		if ( empty( $rows ) ) {
			return $this->error(
				'wp_mail_smtp_alert_not_found',
				sprintf(
					/* translators: %s is an alert channel slug (e.g. slack). */
					__( 'The %s alert channel has no connections.', 'wp-mail-smtp-pro' ),
					$channel
				),
				[],
				404
			);
		}

		if ( $index === null ) {
			$keys  = array_keys( $rows );
			$index = end( $keys );
		}

		if ( ! ctype_digit( (string) $index ) || ! array_key_exists( (int) $index, $rows ) ) {
			return $this->error(
				'wp_mail_smtp_alert_not_found',
				sprintf(
					/* translators: %1$s is an alert channel slug (e.g. slack). %2$s is the index that was passed. */
					__( 'No %1$s alert connection at index %2$s.', 'wp-mail-smtp-pro' ),
					$channel,
					$index
				),
				[],
				404
			);
		}

		unset( $rows[ (int) $index ] );

		$result         = ( new Writer() )->store( [ "{$group}.connections" => array_values( $rows ) ] );
		$this->shadowed = $result['shadowed'];

		if ( empty( $result['written'] ) ) {
			return $this->not_stored( $result['shadowed'] );
		}

		return $index;
	}

	/**
	 * Every stored connection, with sensitive fields replaced by a hint and undescribed keys hidden.
	 *
	 * @since 4.11.0
	 *
	 * @return array[] Items of `channel`, `index` and `fields`.
	 */
	public function get_all() {

		$items = [];

		foreach ( $this->get_channels() as $channel ) {
			$args = [];

			foreach ( $this->get_row_args( $channel, 0 ) as $arg ) {
				$args[ substr( strrchr( $arg['storage_path'], '.' ), 1 ) ] = ! empty( $arg['sensitive'] );
			}

			$rows = $this->raw_rows( $channel );

			foreach ( $rows as $index => $row ) {
				$fields = [];

				foreach ( (array) $row as $key => $value ) {
					$is_known = isset( $args[ $key ] );

					// Unknown keys are hidden without a hint.
					$fields[ $key ] = ! $is_known || $args[ $key ] ? SecretHint::describe( $value, $is_known ) : $value;
				}

				$items[] = [
					'channel' => $channel,
					'index'   => $index,
					'fields'  => $fields,
				];
			}
		}

		return $items;
	}

	/**
	 * Stored rows of a channel, with secrets in plain text.
	 *
	 * @since 4.11.0
	 *
	 * @param string $channel Channel slug.
	 *
	 * @return array
	 */
	private function raw_rows( $channel ) {

		$group = $this->get_group( $channel );

		return is_wp_error( $group ) ? [] : $this->rows( $group );
	}

	/**
	 * Stored rows of an options group.
	 *
	 * @since 4.11.0
	 *
	 * @param string $group Options group.
	 *
	 * @return array
	 */
	private function rows( $group ) {

		$rows = Options::init()->get( $group, 'connections' );

		return is_array( $rows ) ? $rows : [];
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

		return $this->error(
			'wp_mail_smtp_not_stored',
			__( 'Nothing was stored.', 'wp-mail-smtp-pro' ),
			[ 'shadowed' => $shadowed ],
			500
		);
	}

	/**
	 * Build an error with an HTTP status.
	 *
	 * @since 4.11.0
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param array  $data    Extra error data.
	 * @param int    $status  HTTP status.
	 *
	 * @return WP_Error
	 */
	private function error( $code, $message, array $data = [], $status = 400 ) {

		return new WP_Error( $code, $message, [ 'status' => $status ] + $data );
	}
}
