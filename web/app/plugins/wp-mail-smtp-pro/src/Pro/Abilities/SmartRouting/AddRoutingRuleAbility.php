<?php

namespace WPMailSMTP\Pro\Abilities\SmartRouting;

use WPMailSMTP\Pro\SmartRouting\RoutingRulesRepository;

/**
 * Ability: add a Smart Routing rule.
 *
 * @since 4.11.0
 */
class AddRoutingRuleAbility extends AbstractRoutingRuleAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'add-routing-rule';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Add Routing Rule', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Add a Smart Routing rule that sends emails matching one condition through a connection. The rule is appended after existing rules; the first match wins. The result reports whether Smart Routing is enabled, which update-settings can change with smart_routing.enabled.', 'wp-mail-smtp-pro' );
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
				'connection_id' => [
					'description' => esc_html__( 'ID of the connection to route through, as returned by list-connections.', 'wp-mail-smtp-pro' ),
					'type'        => 'string',
					'minLength'   => 1,
				],
				'property'      => [
					'description' => esc_html__( 'Email property to test.', 'wp-mail-smtp-pro' ),
					'type'        => 'string',
					'enum'        => RoutingRulesRepository::PROPERTIES,
				],
				'operator'      => [
					'description' => esc_html__( 'How the property is compared to the value.', 'wp-mail-smtp-pro' ),
					'type'        => 'string',
					'enum'        => array_keys( RoutingRulesRepository::OPERATORS ),
				],
				'value'         => [
					'description' => esc_html__( 'Value to compare against.', 'wp-mail-smtp-pro' ),
					'type'        => 'string',
				],
			],
			'required'             => [ 'connection_id', 'property', 'operator', 'value' ],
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
				'key'     => [ 'type' => 'string' ],
				'enabled' => [ 'type' => 'boolean' ],
			],
		];
	}

	/**
	 * Adding a rule does not delete anything.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_destructive(): bool {

		return false;
	}

	/**
	 * Each call adds another rule.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return false;
	}

	/**
	 * Add the rule.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return array|WP_Error
	 */
	protected function run( array $args ) {

		$this->changed = [];

		$connection_id = $this->get_connection_id( $args );

		if ( is_wp_error( $connection_id ) || $connection_id === '' ) {
			return is_wp_error( $connection_id ) ? $connection_id : $this->connection_not_found();
		}

		// The repository rejects an unknown property or operator, including the empty string of a non-string input.
		$property = $this->string_arg( $args, 'property' );
		$operator = $this->string_arg( $args, 'operator' );
		$value    = $this->string_arg( $args, 'value' );

		$repository = new RoutingRulesRepository();
		$key        = $repository->add( $connection_id, $property, $operator, $value );

		if ( is_wp_error( $key ) ) {
			return $key;
		}

		$this->changed = [ 'smart_routing.rules', $key ];

		return [
			'key'     => $key,
			'enabled' => $repository->is_enabled(),
		];
	}

	/**
	 * Scalar input as a string; anything else becomes an empty string.
	 *
	 * @since 4.11.0
	 *
	 * @param array  $args Normalized input.
	 * @param string $name Input name.
	 *
	 * @return string
	 */
	private function string_arg( array $args, $name ) {

		return is_scalar( $args[ $name ] ?? null ) ? (string) $args[ $name ] : '';
	}
}
