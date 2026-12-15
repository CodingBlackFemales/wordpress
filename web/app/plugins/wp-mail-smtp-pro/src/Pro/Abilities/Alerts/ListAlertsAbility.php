<?php

namespace WPMailSMTP\Pro\Abilities\Alerts;

use WPMailSMTP\Abilities\AbstractAbility;
use WPMailSMTP\Pro\Alerts\AlertsRepository;
use WPMailSMTP\Settings\Reader;
use WPMailSMTP\Settings\Registry;

/**
 * Ability: list alert channels and their connections.
 *
 * @since 4.11.0
 */
class ListAlertsAbility extends AbstractAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'list-alerts';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'List Alerts', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'List alert channels with their connections. Secrets are masked. Only channels marked addable can get new connections from add-alert; the others are set up on the Alerts page given in alerts_url. A channel sends alerts only while it is enabled, which update-settings can change with alert.<channel>.enabled.', 'wp-mail-smtp-pro' );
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
				'channels'   => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'channel' => [ 'type' => 'string' ],
							'enabled' => [ 'type' => 'boolean' ],
							'addable' => [ 'type' => 'boolean' ],
							'rows'    => [
								'type'  => 'array',
								'items' => [
									'type'       => 'object',
									'properties' => [
										'index'  => [ 'type' => 'integer' ],
										'fields' => [ 'type' => 'object' ],
									],
								],
							],
						],
					],
				],
				'alerts_url' => [ 'type' => 'string' ],
			],
		];
	}

	/**
	 * Capability needed to manage alerts.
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
	 * List the channels.
	 *
	 * @since 4.11.0
	 *
	 * @param mixed $input Raw ability input.
	 *
	 * @return array
	 */
	public function execute( $input ) {

		$repository = new AlertsRepository();
		$registry   = new Registry();
		$reader     = new Reader();
		$addable    = $repository->get_addable_channels();
		$rows       = [];

		foreach ( $repository->get_all() as $item ) {
			$rows[ $item['channel'] ][] = [
				'index'  => (int) $item['index'],
				'fields' => $item['fields'],
			];
		}

		$channels = [];

		foreach ( $repository->get_channels() as $channel ) {
			$arg = $registry->find( "alert.{$channel}.enabled" );

			$channels[] = [
				'channel' => $channel,
				'enabled' => $arg !== null && (bool) $reader->get( $arg ),
				'addable' => in_array( $channel, $addable, true ),
				'rows'    => $rows[ $channel ] ?? [],
			];
		}

		return [
			'channels'   => $channels,
			'alerts_url' => add_query_arg( 'tab', 'alerts', wp_mail_smtp()->get_admin()->get_admin_page_url() ),
		];
	}
}
