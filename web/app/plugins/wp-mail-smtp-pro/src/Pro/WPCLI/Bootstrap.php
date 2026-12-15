<?php

namespace WPMailSMTP\Pro\WPCLI;

use WP_CLI;

/**
 * Registers the Pro WP-CLI subcommands under the `wp-mail-smtp` namespace.
 *
 * @since 4.11.0
 */
class Bootstrap {

	/**
	 * Register the Pro subcommands.
	 *
	 * @since 4.11.0
	 *
	 * @return void
	 */
	public function register() {

		WP_CLI::add_command( 'wp-mail-smtp connection', Commands\Connection::class );
		WP_CLI::add_command( 'wp-mail-smtp backup-connection', Commands\BackupConnection::class );
		WP_CLI::add_command( 'wp-mail-smtp smart-routing', Commands\SmartRouting::class );
		WP_CLI::add_command( 'wp-mail-smtp alert', Commands\Alert::class );
	}
}
