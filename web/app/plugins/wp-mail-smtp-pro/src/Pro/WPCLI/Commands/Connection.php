<?php

namespace WPMailSMTP\Pro\WPCLI\Commands;

use WP_CLI;
use WP_CLI\Utils;
use WPMailSMTP\Pro\AdditionalConnections\ConnectionsRepository;
use WPMailSMTP\WPCLI\Options\ArgsRegistry;
use WPMailSMTP\WPCLI\Options\Writer;

/**
 * Manage Additional Connections.
 *
 * @since 4.11.0
 */
class Connection {

	/**
	 * Add an Additional Connection.
	 *
	 * Takes the same `mail.*` and mailer flags as `wp wp-mail-smtp setup`. Values come
	 * from the flag or its `-file` variant; WPMS_* environment variables are not read.
	 *
	 * ## OPTIONS
	 *
	 * <mailer>
	 * : Mailer slug (e.g. smtp, sendgrid, postmark). OAuth mailers are not supported.
	 *
	 * --name=<name>
	 * : Connection name shown in the admin.
	 *
	 * [--<field>=<value>]
	 * : Any `mail.*` flag or flag of the chosen mailer, as listed by `wp help wp-mail-smtp setup`.
	 *
	 * [--porcelain]
	 * : Output only the new connection ID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wp-mail-smtp connection add postmark --name="Transactional" \
	 *         --mail.from_email=noreply@example.com --mail.from_name="Example" \
	 *         --postmark.api_key-file=/run/secret/postmark
	 *
	 * @since 4.11.0
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public function add( $args, $assoc_args ) {

		$is_porcelain = isset( $assoc_args['porcelain'] );

		$assoc_args['connection.name'] = isset( $assoc_args['name'] ) ? $assoc_args['name'] : '';
		$assoc_args['mail.mailer']     = $args[0];

		unset( $assoc_args['name'], $assoc_args['porcelain'] );

		$repository = new ConnectionsRepository();
		$registry   = new ArgsRegistry( $repository->get_args() );

		$registry->reject_unknown( $assoc_args );

		$connection_id = $repository->add( ( new Writer( $registry ) )->resolve( $assoc_args ) );

		$this->exit_on_error( $connection_id );

		if ( $is_porcelain ) {
			WP_CLI::line( $connection_id );

			return;
		}

		WP_CLI::success(
			sprintf(
				/* translators: %s is the new connection ID. */
				__( 'Added connection %s.', 'wp-mail-smtp-pro' ),
				$connection_id
			)
		);
	}

	/**
	 * Remove an Additional Connection.
	 *
	 * Refused while the connection is the Backup Connection or is used by a Smart Routing rule.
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
	public function remove( $args ) {

		$connection_id = sanitize_key( $args[0] );
		$result        = ( new ConnectionsRepository() )->remove( $connection_id );

		if ( is_wp_error( $result ) && $result->get_error_code() === 'wp_mail_smtp_connection_is_backup' ) {
			WP_CLI::error( __( 'This connection is the Backup Connection. Run `wp wp-mail-smtp backup-connection clear` first.', 'wp-mail-smtp-pro' ) );
		}

		$this->exit_on_error( $result );

		WP_CLI::success(
			sprintf(
				/* translators: %s is a connection ID. */
				__( 'Removed connection %s.', 'wp-mail-smtp-pro' ),
				$connection_id
			)
		);
	}

	/**
	 * List Additional Connections.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * @subcommand list
	 *
	 * @since 4.11.0
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public function list_( $args, $assoc_args ) {

		$items = array_map(
			static function ( $item ) {

				unset( $item['is_backup'] );

				return $item;
			},
			( new ConnectionsRepository() )->get_all()
		);

		Utils\format_items( $assoc_args['format'], $items, [ 'id', 'name', 'mailer' ] );
	}

	/**
	 * Print a WP_Error as a CLI error.
	 *
	 * @since 4.11.0
	 *
	 * @param mixed $result Repository result.
	 *
	 * @return void
	 */
	private function exit_on_error( $result ) {

		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();

			if ( ! empty( $data['errors'] ) ) {
				WP_CLI::error( ( new Writer() )->format_errors( $data['errors'] ) );
			}

			WP_CLI::error( $result->get_error_message() );
		}
	}
}
