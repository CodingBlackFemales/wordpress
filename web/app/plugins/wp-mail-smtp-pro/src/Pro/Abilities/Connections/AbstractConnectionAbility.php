<?php

namespace WPMailSMTP\Pro\Abilities\Connections;

use WPMailSMTP\Abilities\AbstractWriteAbility;
use WPMailSMTP\Abilities\Settings\SettingsAccess;
use WPMailSMTP\Pro\Abilities\ConnectionIdTrait;
use WPMailSMTP\Pro\AdditionalConnections\ConnectionsRepository;

/**
 * Base for the connection write abilities: capability, connection ID handling and settings access.
 *
 * @since 4.11.0
 */
abstract class AbstractConnectionAbility extends AbstractWriteAbility {

	use ConnectionIdTrait;

	/**
	 * Flags written by the last run.
	 *
	 * @since 4.11.0
	 *
	 * @var string[]
	 */
	protected $changed = [];

	/**
	 * Capability needed to manage connections.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	protected function get_capability(): string {

		return wp_mail_smtp()->get_pro()->get_additional_connections()->get_manage_capability();
	}

	/**
	 * Audit summary: the written flag names, never values.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return string[]
	 */
	protected function get_changed_keys( array $args ) {

		return $this->changed;
	}

	/**
	 * Schema for the `connection_id` input.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	protected function connection_id_schema() {

		return [
			'description' => esc_html__( 'ID of the connection, as returned by list-connections.', 'wp-mail-smtp-pro' ),
			'type'        => 'string',
			'minLength'   => 1,
		];
	}

	/**
	 * Settings access over the connection registry args.
	 *
	 * @since 4.11.0
	 *
	 * @param object|null $options Connection options; the plugin options when omitted.
	 *
	 * @return SettingsAccess
	 */
	protected function get_settings_access( $options = null ) {

		return new SettingsAccess( ( new ConnectionsRepository() )->get_args(), $options );
	}

	/**
	 * Validate and coerce raw settings values.
	 *
	 * @since 4.11.0
	 *
	 * @param SettingsAccess $access       Settings access.
	 * @param array          $values       Map of flag => raw value.
	 * @param string         $settings_url Page where the user can enter secrets.
	 *
	 * @return array|\WP_Error Map of flag => coerced value.
	 */
	protected function resolve_settings( SettingsAccess $access, array $values, $settings_url ) {

		$valid = $access->validate( $values, $settings_url );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$writer   = $access->get_writer();
		$resolved = [];

		foreach ( $values as $flag => $value ) {
			$resolved[ $flag ] = $writer->coerce( $access->find( $flag ), $value );
		}

		return $resolved;
	}
}
