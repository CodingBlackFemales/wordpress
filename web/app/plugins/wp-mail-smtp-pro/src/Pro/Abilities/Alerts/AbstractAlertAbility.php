<?php

namespace WPMailSMTP\Pro\Abilities\Alerts;

use WPMailSMTP\Abilities\AbstractWriteAbility;

/**
 * Base for the alert write abilities: capability, audit keys and channel helpers.
 *
 * @since 4.11.0
 */
abstract class AbstractAlertAbility extends AbstractWriteAbility {

	/**
	 * Audit keys written by the last run.
	 *
	 * @since 4.11.0
	 *
	 * @var string[]
	 */
	protected $changed = [];

	/**
	 * Capability needed to manage alerts.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	protected function get_capability(): string {

		return wp_mail_smtp()->get_capability_manage_global_options();
	}

	/**
	 * Audit summary: the options group, never a field value.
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
	 * URL of the Alerts settings tab.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	protected function get_alerts_url() {

		return add_query_arg( 'tab', 'alerts', wp_mail_smtp()->get_admin()->get_admin_page_url() );
	}
}
