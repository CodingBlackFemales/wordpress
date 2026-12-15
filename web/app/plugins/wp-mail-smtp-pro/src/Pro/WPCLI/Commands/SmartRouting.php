<?php

namespace WPMailSMTP\Pro\WPCLI\Commands;

use WP_CLI;
use WP_CLI\Utils;
use WPMailSMTP\Pro\SmartRouting\RoutingRulesRepository;
use WPMailSMTP\WPCLI\Options\Writer;

/**
 * Manage Smart Routing rules.
 *
 * @since 4.11.0
 */
class SmartRouting {

	/**
	 * Add a routing rule that sends matching emails through a connection.
	 *
	 * Rules are checked in order; the first match wins. Smart Routing must also be
	 * enabled: `wp wp-mail-smtp option set smart_routing.enabled 1`.
	 *
	 * ## OPTIONS
	 *
	 * --connection=<id>
	 * : Connection ID, as shown by `wp wp-mail-smtp connection list`.
	 *
	 * --property=<property>
	 * : Email property to test.
	 * ---
	 * options:
	 *   - subject
	 *   - message
	 *   - from_email
	 *   - from_name
	 *   - to_email
	 *   - cc
	 *   - bcc
	 *   - reply_to
	 *   - header_name
	 *   - header_value
	 *   - initiator
	 * ---
	 *
	 * --operator=<operator>
	 * : Comparison.
	 * ---
	 * options:
	 *   - contains
	 *   - not_contains
	 *   - is
	 *   - is_not
	 *   - starts_with
	 *   - ends_with
	 * ---
	 *
	 * --value=<value>
	 * : Value to compare against.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wp-mail-smtp smart-routing add --connection=6512ab34cd56e --property=subject --operator=contains --value=Invoice
	 *
	 * @since 4.11.0
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public function add( $args, $assoc_args ) {

		// WP-CLI accepts a comma list of allowed values (e.g. `contains,is`), so check for a single one.
		if ( ! isset( RoutingRulesRepository::OPERATORS[ $assoc_args['operator'] ] ) || ! in_array( $assoc_args['property'], RoutingRulesRepository::PROPERTIES, true ) ) {
			WP_CLI::error( __( 'Pass exactly one --property and one --operator value.', 'wp-mail-smtp-pro' ) );
		}

		$repository = new RoutingRulesRepository();
		$key        = $repository->add( $assoc_args['connection'], $assoc_args['property'], $assoc_args['operator'], $assoc_args['value'] );

		$this->maybe_error( $key );

		WP_CLI::success(
			sprintf(
				/* translators: %s is a routing rule key (e.g. route-0). */
				__( 'Added routing rule %s.', 'wp-mail-smtp-pro' ),
				$key
			)
		);

		if ( ! $repository->is_enabled() ) {
			WP_CLI::warning( __( 'Smart Routing is disabled. Enable it with `wp wp-mail-smtp option set smart_routing.enabled 1`.', 'wp-mail-smtp-pro' ) );
		}
	}

	/**
	 * Remove a routing rule.
	 *
	 * ## OPTIONS
	 *
	 * <key>
	 * : Rule key, as shown by `wp wp-mail-smtp smart-routing list`.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Positional args.
	 *
	 * @return void
	 */
	public function remove( $args ) {

		$key = $args[0];

		$this->maybe_error( ( new RoutingRulesRepository() )->remove( $key ) );

		WP_CLI::success(
			sprintf(
				/* translators: %s is a routing rule key (e.g. route-0). */
				__( 'Removed routing rule %s.', 'wp-mail-smtp-pro' ),
				$key
			)
		);
	}

	/**
	 * List routing rules in evaluation order.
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

		$items = [];

		foreach ( ( new RoutingRulesRepository() )->get_all() as $rule ) {
			$items[] = [
				'key'        => $rule['key'],
				'connection' => $rule['connection_id'],
				'name'       => $rule['connection_name'],
				'conditions' => $rule['conditions'],
			];
		}

		Utils\format_items( $assoc_args['format'], $items, [ 'key', 'connection', 'name', 'conditions' ] );
	}

	/**
	 * Stop with the CLI error for a failed repository call, after printing any shadowed-flag warnings.
	 *
	 * @since 4.11.0
	 *
	 * @param mixed $result Repository result.
	 *
	 * @return void
	 */
	private function maybe_error( $result ) {

		if ( ! is_wp_error( $result ) ) {
			return;
		}

		$data = (array) $result->get_error_data();

		foreach ( $data['shadowed'] ?? [] as $flag ) {
			WP_CLI::warning( ( new Writer() )->get_shadowed_message( $flag ) );
		}

		WP_CLI::error( $result->get_error_message() );
	}
}
