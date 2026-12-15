<?php

namespace WPMailSMTP\Pro\Abilities\Connections;

use WPMailSMTP\Abilities\AbstractAbility;
use WPMailSMTP\Abilities\Settings\SettingsAccess;
use WPMailSMTP\Pro\AdditionalConnections\ConnectionsRepository;

/**
 * Ability: list Additional Connections.
 *
 * @since 4.11.0
 */
class ListConnectionsAbility extends AbstractAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'list-connections';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'List Connections', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'List Additional Connections with their settings. Secrets are never returned, only whether they are set.', 'wp-mail-smtp-pro' );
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
				'connections' => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'id'           => [ 'type' => 'string' ],
							'name'         => [ 'type' => 'string' ],
							'mailer'       => [ 'type' => 'string' ],
							'is_backup'    => [ 'type' => 'boolean' ],
							'settings_url' => [
								'description' => esc_html__( 'Page where the user enters the connection\'s API key or password.', 'wp-mail-smtp-pro' ),
								'type'        => 'string',
							],
							'settings'     => [
								'description' => esc_html__( 'Connection settings; secrets are reported as set or not set.', 'wp-mail-smtp-pro' ),
								'type'        => 'object',
							],
						],
					],
				],
			],
		];
	}

	/**
	 * Capability needed to manage connections.
	 *
	 * @since 4.11.0
	 *
	 * @return true|\WP_Error
	 */
	public function check_permission() {

		if ( ! current_user_can( wp_mail_smtp()->get_pro()->get_additional_connections()->get_manage_capability() ) ) {
			return $this->forbidden();
		}

		return true;
	}

	/**
	 * List the connections.
	 *
	 * @since 4.11.0
	 *
	 * @param mixed $input Raw ability input.
	 *
	 * @return array
	 */
	public function execute( $input ) {

		$repository  = new ConnectionsRepository();
		$connections = wp_mail_smtp()->get_pro()->get_additional_connections();
		$items       = [];

		foreach ( $repository->get_all() as $item ) {
			$connection = $connections->get_connection( $item['id'] );

			if ( $connection ) {
				$item['settings_url'] = $connections->get_connection_admin_page_url( $connection );
			}

			$item['settings'] = $connection ? $this->read_settings( new SettingsAccess( $repository->get_args(), $connection->get_options() ) ) : [];

			$items[] = $item;
		}

		return [ 'connections' => $items ];
	}

	/**
	 * Read a connection's settings, leaving out the other mailers' settings.
	 *
	 * @since 4.11.0
	 *
	 * @param SettingsAccess $access Settings access over the connection's options.
	 *
	 * @return array<string, mixed>
	 */
	private function read_settings( SettingsAccess $access ) {

		$settings      = $access->read();
		$other_mailers = array_diff( $access->find( 'mail.mailer' )['enum'], [ 'mail', $settings['mail.mailer'] ?? '' ] );

		return array_filter(
			$settings,
			fn( $flag ) => ! in_array( strstr( $flag, '.', true ), $other_mailers, true ),
			ARRAY_FILTER_USE_KEY
		);
	}
}
