<?php

namespace WPMailSMTP\Pro\Abilities\SmartRouting;

use WPMailSMTP\Abilities\AbstractAbility;
use WPMailSMTP\Pro\SmartRouting\RoutingRulesRepository;

/**
 * Ability: list Smart Routing rules.
 *
 * @since 4.11.0
 */
class ListRoutingRulesAbility extends AbstractAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'list-routing-rules';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'List Routing Rules', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'List Smart Routing rules in evaluation order; the first matching rule wins. Rules only apply while Smart Routing is enabled: turn it on with update-settings and smart_routing.enabled.', 'wp-mail-smtp-pro' );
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
			'default'              => [],
			'properties'           => [],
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
				'enabled' => [ 'type' => 'boolean' ],
				'rules'   => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'key'             => [ 'type' => 'string' ],
							'connection_id'   => [ 'type' => 'string' ],
							'connection_name' => [ 'type' => 'string' ],
							'conditions'      => [ 'type' => 'string' ],
						],
					],
				],
			],
		];
	}

	/**
	 * Capability needed to manage Smart Routing.
	 *
	 * @since 4.11.0
	 *
	 * @return true|\WP_Error
	 */
	public function check_permission() {

		if ( ! current_user_can( wp_mail_smtp()->get_capability_manage_global_options() ) ) {
			return $this->forbidden();
		}

		return true;
	}

	/**
	 * List the rules.
	 *
	 * @since 4.11.0
	 *
	 * @param mixed $input Raw ability input.
	 *
	 * @return array
	 */
	public function execute( $input ) {

		$repository = new RoutingRulesRepository();

		return [
			'enabled' => $repository->is_enabled(),
			'rules'   => $repository->get_all(),
		];
	}
}
