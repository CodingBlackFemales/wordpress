<?php

namespace WPMailSMTP\Pro\Admin\SetupWizard;

use WPMailSMTP\Admin\SetupWizard\Launcher as LiteLauncher;
use WPMailSMTP\Pro\Multisite;

/**
 * Pro entry point of the Setup Wizard: wires the Pro side of both wizard variants.
 *
 * @since 4.10.5
 */
class Launcher extends LiteLauncher {

	/**
	 * Register hooks.
	 *
	 * @since 4.10.5
	 *
	 * @return void
	 */
	public function hooks() {

		// Both wizard variants are always wired; the launcher decides per request
		// which one renders. The hosted side augments REST routes, so it cannot be
		// gated on is_admin(); the bundled side is admin-only.
		( new Hosted() )->hooks();

		if ( is_admin() ) {
			( new Local() )->hooks();
			( new ContinueSetupNotice() )->hooks();
		}

		parent::hooks();
	}

	/**
	 * Whether this activation may be followed by a redirect to the Setup Wizard.
	 *
	 * @since 4.10.5
	 *
	 * @return bool
	 */
	protected function is_activation_redirect_allowed() {

		return parent::is_activation_redirect_allowed() && ! Multisite::use_global_plugin_settings();
	}
}
