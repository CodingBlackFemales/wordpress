<?php

namespace WPMailSMTP\Pro\WPCLI\Commands;

use WP_CLI;
use WP_CLI\Utils;
use WPMailSMTP\Options;
use WPMailSMTP\Pro\Alerts\AlertsRepository;
use WPMailSMTP\WPCLI\Commands\Option;
use WPMailSMTP\WPCLI\Options\ArgsRegistry;
use WPMailSMTP\WPCLI\Options\Writer;

/**
 * Manage alert connections (the rows under each alert channel).
 *
 * @since 4.11.0
 */
class Alert {

	/**
	 * Add a connection to an alert channel.
	 *
	 * Field flags are the last segment of the channel's `alert.<channel>.*` flags,
	 * e.g. `--webhook_url` for slack or `--account_sid` for twilio, and all are required.
	 * Values come from the flag or its `-file` variant; WPMS_* environment
	 * variables are not read. Push connections are browser subscriptions and are
	 * added from the admin.
	 *
	 * ## OPTIONS
	 *
	 * <channel>
	 * : Alert channel: email, slack, discord, teams, webhook, twilio or whatsapp.
	 *
	 * [--<field>=<value>]
	 * : Connection field.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wp-mail-smtp alert add slack --webhook_url-file=/run/secret/slack_hook
	 *     wp wp-mail-smtp alert add email --send_to=ops@example.com
	 *
	 * @since 4.11.0
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public function add( $args, $assoc_args ) {

		$channel    = $args[0];
		$repository = new AlertsRepository();
		$result     = $repository->validate_addable( $channel );

		if ( is_wp_error( $result ) && $result->get_error_code() === 'wp_mail_smtp_alert_channel_not_addable' ) {
			WP_CLI::error(
				sprintf(
					/* translators: %s is an alert channel slug (e.g. push). */
					__( 'Connections for the %s alert channel cannot be added from the command line.', 'wp-mail-smtp-pro' ),
					$channel
				)
			);
		}

		$this->exit_on_error( $result );

		$registry = new ArgsRegistry( $repository->get_row_args( $channel, 0 ) );

		$registry->reject_unknown( $assoc_args );

		$index = $repository->add( $channel, ( new Writer( $registry ) )->resolve( $assoc_args ) );

		$this->exit_on_error( $index );
		$this->warn_shadowed( $repository );

		WP_CLI::success(
			sprintf(
				/* translators: %1$s is an alert channel slug (e.g. slack). %2$d is the new connection's index. */
				__( 'Added %1$s alert connection %2$d.', 'wp-mail-smtp-pro' ),
				$channel,
				$index
			)
		);
	}

	/**
	 * Remove a connection from an alert channel. The remaining rows are renumbered from 0.
	 *
	 * ## OPTIONS
	 *
	 * <channel>
	 * : Alert channel: email, slack, discord, teams, webhook, twilio, whatsapp or push.
	 *
	 * [--index[=<index>]]
	 * : Row index, as shown by `wp wp-mail-smtp alert list <channel>`. Default: the last row.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public function remove( $args, $assoc_args ) {

		$channel    = $args[0];
		$repository = new AlertsRepository();
		$index      = $assoc_args['index'] ?? null;

		if ( $index === true ) {
			$this->exit_on_bare_index( $repository, $channel );
		}

		$index = $repository->remove( $channel, $index );

		$this->exit_on_error( $index );
		$this->warn_shadowed( $repository );

		WP_CLI::success(
			sprintf(
				/* translators: %1$s is an alert channel slug (e.g. slack). %2$s is the removed index. */
				__( 'Removed %1$s alert connection %2$s.', 'wp-mail-smtp-pro' ),
				$channel,
				$index
			)
		);
	}

	/**
	 * List the connections of an alert channel.
	 *
	 * ## OPTIONS
	 *
	 * <channel>
	 * : Alert channel: email, slack, discord, teams, webhook, twilio, whatsapp or push.
	 *
	 * [--show-sensitive]
	 * : Show sensitive values instead of masking them.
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

		$channel           = $args[0];
		$repository        = new AlertsRepository();
		$group             = $repository->get_group( $channel );
		$is_show_sensitive = isset( $assoc_args['show-sensitive'] );
		$items             = [];

		$this->exit_on_error( $group );

		// A channel never saved returns an empty string, which would cast to one empty row.
		$rows = array_filter( (array) Options::init()->get( $group, 'connections' ) );

		[ $columns, $sensitive ] = $this->list_columns( $repository, $channel, $rows );

		foreach ( $rows as $index => $row ) {
			$item = [];

			foreach ( $columns as $column => $key ) {
				$value = $column === 'index' ? $index : ( $row[ $key ] ?? '' );

				if ( ! $is_show_sensitive && $value !== '' && in_array( $column, $sensitive, true ) ) {
					$value = Option::MASK;
				}

				$item[ $column ] = $value;
			}

			$items[] = $item;
		}

		Utils\format_items( $assoc_args['format'], $items, array_keys( $columns ) );
	}

	/**
	 * Columns of `alert list` mapped to the stored key they show, plus the sensitive columns.
	 *
	 * @since 4.11.0
	 *
	 * @param AlertsRepository $repository Alerts repository.
	 * @param string           $channel    Channel slug.
	 * @param array            $rows       Stored rows.
	 *
	 * @return array Two items: column => stored key, and the sensitive column names.
	 */
	private function list_columns( AlertsRepository $repository, $channel, array $rows ) {

		$columns   = [ 'index' => 'index' ];
		$sensitive = [];

		// Named by the `alert add` flag, which may store under a different key.
		foreach ( $repository->get_row_args( $channel, 0 ) as $arg ) {
			$columns[ $arg['flag'] ] = substr( strrchr( $arg['storage_path'], '.' ), 1 );

			if ( ! empty( $arg['sensitive'] ) ) {
				$sensitive[] = $arg['flag'];
			}
		}

		foreach ( $rows as $row ) {
			foreach ( array_keys( (array) $row ) as $key ) {
				if ( ! in_array( $key, $columns, true ) ) {
					$columns[ $key ] = $key;
				}
			}
		}

		return [ $columns, $sensitive ];
	}

	/**
	 * Error out for a bare `--index`, reporting an unknown or empty channel first.
	 *
	 * The synopsis keeps a bare `--index` as `true`, so it errors instead of falling back to the last row.
	 *
	 * @since 4.11.0
	 *
	 * @param AlertsRepository $repository Alerts repository.
	 * @param string           $channel    Channel slug.
	 *
	 * @return void
	 */
	private function exit_on_bare_index( AlertsRepository $repository, $channel ) {

		$group = $repository->get_group( $channel );

		$this->exit_on_error( $group );

		// An empty channel has nothing to remove, so the repository reports that first.
		if ( empty( Options::init()->get( $group, 'connections' ) ) ) {
			$this->exit_on_error( $repository->remove( $channel ) );
		}

		WP_CLI::error( __( 'The --index flag needs a value.', 'wp-mail-smtp-pro' ) );
	}

	/**
	 * Warn about each flag the last repository write skipped because a wp-config constant is defined.
	 *
	 * @since 4.11.0
	 *
	 * @param AlertsRepository $repository Alerts repository.
	 *
	 * @return void
	 */
	private function warn_shadowed( AlertsRepository $repository ) {

		foreach ( $repository->get_shadowed() as $flag ) {
			WP_CLI::warning( ( new Writer() )->get_shadowed_message( $flag ) );
		}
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

		foreach ( $data['shadowed'] ?? [] as $flag ) {
			WP_CLI::warning( ( new Writer() )->get_shadowed_message( $flag ) );
		}

		if ( ! empty( $data['errors'] ) ) {
			WP_CLI::error( ( new Writer() )->format_errors( $data['errors'] ) );
		}

		WP_CLI::error( $result->get_error_message() );
	}
}
