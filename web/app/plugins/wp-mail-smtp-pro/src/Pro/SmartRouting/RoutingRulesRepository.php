<?php

namespace WPMailSMTP\Pro\SmartRouting;

use WP_Error;
use WPMailSMTP\Pro\AdditionalConnections\ConnectionsRepository;
use WPMailSMTP\Options;
use WPMailSMTP\Settings\Writer;

/**
 * Smart Routing rules repository.
 *
 * @since 4.11.0
 */
class RoutingRulesRepository {

	/**
	 * Operator-facing operator names mapped to their stored symbols.
	 *
	 * @since 4.11.0
	 *
	 * @var array
	 */
	const OPERATORS = [
		'contains'     => 'c',
		'not_contains' => '!c',
		'is'           => '==',
		'is_not'       => '!=',
		'starts_with'  => '^',
		'ends_with'    => '~',
	];

	/**
	 * Email properties a rule can test.
	 *
	 * @since 4.11.0
	 *
	 * @var array
	 */
	const PROPERTIES = [ 'subject', 'message', 'from_email', 'from_name', 'to_email', 'cc', 'bcc', 'reply_to', 'header_name', 'header_value', 'initiator' ];

	/**
	 * Add a routing rule that sends matching emails through a connection.
	 *
	 * @since 4.11.0
	 *
	 * @param string $connection_id Connection ID.
	 * @param string $property      One of self::PROPERTIES.
	 * @param string $operator      One of the self::OPERATORS names.
	 * @param string $value         Value to compare against.
	 *
	 * @return string|WP_Error The new rule key.
	 */
	public function add( $connection_id, $property, $operator, $value ) {

		if ( ! isset( self::OPERATORS[ $operator ] ) || ! in_array( $property, self::PROPERTIES, true ) ) {
			return new WP_Error(
				'wp_mail_smtp_routing_invalid_rule',
				__( 'Use a valid property and operator.', 'wp-mail-smtp-pro' ),
				[ 'status' => 400 ]
			);
		}

		$connection_id = sanitize_key( $connection_id );

		$usable = ( new ConnectionsRepository() )->check_usable( $connection_id );

		if ( is_wp_error( $usable ) ) {
			return $usable;
		}

		$routes = $this->routes();
		$n      = 0;

		while ( isset( $routes[ "route-{$n}" ] ) ) {
			++$n;
		}

		$key = "route-{$n}";

		$routes[ $key ] = [
			'connection_id' => $connection_id,
			'conditionals'  => [
				[
					[
						'property' => $property,
						'operator' => self::OPERATORS[ $operator ],
						'value'    => $value,
					],
				],
			],
		];

		$stored = $this->store( $routes );

		return is_wp_error( $stored ) ? $stored : $key;
	}

	/**
	 * Remove a routing rule.
	 *
	 * @since 4.11.0
	 *
	 * @param string $key Rule key.
	 *
	 * @return true|WP_Error
	 */
	public function remove( $key ) {

		$routes = $this->routes();

		if ( ! isset( $routes[ $key ] ) ) {
			return new WP_Error(
				'wp_mail_smtp_routing_rule_not_found',
				sprintf(
					/* translators: %s is a routing rule key (e.g. route-0). */
					__( 'No routing rule %s.', 'wp-mail-smtp-pro' ),
					$key
				),
				[ 'status' => 404 ]
			);
		}

		unset( $routes[ $key ] );

		return $this->store( $routes );
	}

	/**
	 * Get all routing rules in evaluation order.
	 *
	 * @since 4.11.0
	 *
	 * @return array[] Items with `key`, `connection_id`, `connection_name` and `conditions`.
	 */
	public function get_all() {

		$connections = wp_mail_smtp()->get_pro()->get_additional_connections();
		$items       = [];

		foreach ( $this->routes() as $key => $route ) {
			$connection_id = $route['connection_id'] ?? '';
			$connection    = $connections->get_connection( $connection_id );

			$items[] = [
				'key'             => $key,
				'connection_id'   => $connection_id,
				'connection_name' => $connection !== false ? $connection->get_name() : '',
				'conditions'      => $this->describe_conditionals( (array) ( $route['conditionals'] ?? [] ) ),
			];
		}

		return $items;
	}

	/**
	 * Whether Smart Routing is enabled.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	public function is_enabled() {

		return (bool) Options::init()->get( 'smart_routing', 'enabled' );
	}

	/**
	 * Store the routes.
	 *
	 * @since 4.11.0
	 *
	 * @param array $routes Routes.
	 *
	 * @return true|WP_Error
	 */
	private function store( array $routes ) {

		$result = ( new Writer() )->store( [ 'smart_routing.routes' => $routes ] );

		if ( ! empty( $result['written'] ) ) {
			return true;
		}

		return new WP_Error(
			'wp_mail_smtp_not_stored',
			__( 'Nothing was stored.', 'wp-mail-smtp-pro' ),
			[
				'status'   => 500,
				'shadowed' => $result['shadowed'],
			]
		);
	}

	/**
	 * Render a route's OR-groups of AND-rules as one line, e.g. `subject contains Invoice OR to_email is a@example.com`.
	 *
	 * @since 4.11.0
	 *
	 * @param array $conditionals Stored conditionals.
	 *
	 * @return string
	 */
	private function describe_conditionals( array $conditionals ) {

		$operators = array_flip( self::OPERATORS );
		$groups    = [];

		foreach ( $conditionals as $group ) {
			$groups[] = implode( ' AND ', array_map( [ $this, 'describe_rule' ], (array) $group, array_fill( 0, count( (array) $group ), $operators ) ) );
		}

		return implode( ' OR ', $groups );
	}

	/**
	 * Render one rule as `property operator value`.
	 *
	 * @since 4.11.0
	 *
	 * @param array $rule      Stored rule.
	 * @param array $operators Stored symbol => operator name map.
	 *
	 * @return string
	 */
	private function describe_rule( $rule, array $operators ) {

		$operator = $rule['operator'] ?? '';

		return implode( ' ', [ $rule['property'] ?? '', $operators[ $operator ] ?? $operator, $rule['value'] ?? '' ] );
	}

	/**
	 * Stored routes.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	private function routes() {

		$routes = Options::init()->get( 'smart_routing', 'routes' );

		return is_array( $routes ) ? $routes : [];
	}
}
