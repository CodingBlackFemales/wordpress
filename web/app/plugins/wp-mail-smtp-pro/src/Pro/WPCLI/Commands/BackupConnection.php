<?php

namespace WPMailSMTP\Pro\WPCLI\Commands;

use WP_CLI;
use WPMailSMTP\Pro\AdditionalConnections\ConnectionsRepository;
use WPMailSMTP\WPCLI\Options\Writer;

/**
 * Set or clear the Backup Connection.
 *
 * @since 4.11.0
 */
class BackupConnection {

	/**
	 * Use an Additional Connection as the Backup Connection.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Connection ID, as shown by `wp wp-mail-smtp connection list`.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Positional args.
	 *
	 * @return void
	 */
	public function set( $args ) {

		$connection_id = sanitize_key( $args[0] );

		// An empty ID would clear the Backup Connection in the repository.
		if ( $connection_id === '' ) {
			WP_CLI::error(
				sprintf(
					/* translators: %s is a connection ID. */
					__( 'No connection with ID %s.', 'wp-mail-smtp-pro' ),
					$connection_id
				)
			);
		}

		$this->exit_on_error( ( new ConnectionsRepository() )->set_backup( $connection_id ) );

		WP_CLI::success(
			sprintf(
				/* translators: %s is a connection ID. */
				__( 'Backup Connection set to %s.', 'wp-mail-smtp-pro' ),
				$connection_id
			)
		);
	}

	/**
	 * Stop using a Backup Connection.
	 *
	 * @since 4.11.0
	 *
	 * @return void
	 */
	public function clear() {

		$this->exit_on_error( ( new ConnectionsRepository() )->set_backup( '' ) );

		WP_CLI::success( __( 'Backup Connection cleared.', 'wp-mail-smtp-pro' ) );
	}

	/**
	 * Print a WP_Error as a CLI error, warning first about keys shadowed by a wp-config constant.
	 *
	 * @since 4.11.0
	 *
	 * @param mixed $result Repository result.
	 *
	 * @return void
	 */
	private function exit_on_error( $result ) {

		if ( ! is_wp_error( $result ) ) {
			return;
		}

		$data = $result->get_error_data();

		if ( ! empty( $data['shadowed'] ) ) {
			WP_CLI::warning( ( new Writer() )->get_shadowed_message( 'backup_connection.connection_id' ) );
		}

		WP_CLI::error( $result->get_error_message() );
	}
}
