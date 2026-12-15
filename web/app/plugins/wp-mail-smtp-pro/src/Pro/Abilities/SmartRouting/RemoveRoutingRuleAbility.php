<?php

namespace WPMailSMTP\Pro\Abilities\SmartRouting;

use WP_Error;
use WPMailSMTP\Pro\SmartRouting\RoutingRulesRepository;

/**
 * Ability: remove a Smart Routing rule.
 *
 * @since 4.11.0
 */
class RemoveRoutingRuleAbility extends AbstractRoutingRuleAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'remove-routing-rule';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Remove Routing Rule', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Permanently remove a Smart Routing rule by its key, as returned by list-routing-rules.', 'wp-mail-smtp-pro' );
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
				'key' => [
					'description' => esc_html__( 'Rule key, for example route-0.', 'wp-mail-smtp-pro' ),
					'type'        => 'string',
					'minLength'   => 1,
				],
			],
			'required'             => [ 'key' ],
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
				'removed' => [ 'type' => 'boolean' ],
			],
		];
	}

	/**
	 * Removing deletes the rule.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_destructive(): bool {

		return true;
	}

	/**
	 * Removing again leaves the same state.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return true;
	}

	/**
	 * Remove the rule.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return array|WP_Error
	 */
	protected function run( array $args ) {

		$this->changed = [];

		$key = $args['key'] ?? '';

		if ( ! is_string( $key ) || $key === '' ) {
			return new WP_Error(
				'wp_mail_smtp_routing_rule_not_found',
				esc_html__( 'No routing rule with this key.', 'wp-mail-smtp-pro' ),
				[ 'status' => 404 ]
			);
		}

		$result = ( new RoutingRulesRepository() )->remove( $key );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->changed = [ 'smart_routing.rules', $key ];

		return [ 'removed' => true ];
	}
}
