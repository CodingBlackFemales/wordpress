<?php

namespace WPMailSMTP\Pro\Abilities\SmartRouting;

use WPMailSMTP\Abilities\AbstractWriteAbility;
use WPMailSMTP\Pro\Abilities\ConnectionIdTrait;

/**
 * Base for the Smart Routing write abilities: capability and audit keys.
 *
 * @since 4.11.0
 */
abstract class AbstractRoutingRuleAbility extends AbstractWriteAbility {

	use ConnectionIdTrait;

	/**
	 * Audit keys written by the last run.
	 *
	 * @since 4.11.0
	 *
	 * @var string[]
	 */
	protected $changed = [];

	/**
	 * Capability needed to manage Smart Routing.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	protected function get_capability(): string {

		return wp_mail_smtp()->get_capability_manage_global_options();
	}

	/**
	 * Audit summary: the rule key, never the match value.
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
}
