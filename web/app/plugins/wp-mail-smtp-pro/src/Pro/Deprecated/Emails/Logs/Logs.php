<?php

namespace WPMailSMTP\Pro\Deprecated\Emails\Logs;

/**
 * Deprecated WPMailSMTP\Pro\Emails\Logs\Logs methods, kept for backward compatibility.
 *
 * @since 4.11.0
 */
trait Logs {

	/**
	 * Detect log retention period constant change.
	 *
	 * @since      2.8.0
	 * @deprecated 4.11.0
	 *
	 * @return void
	 */
	public function detect_log_retention_period_constant_change() {

		_deprecated_function( __METHOD__, '4.11.0' );
	}
}
