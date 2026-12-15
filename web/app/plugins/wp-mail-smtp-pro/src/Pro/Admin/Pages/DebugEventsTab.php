<?php

namespace WPMailSMTP\Pro\Admin\Pages;

use WPMailSMTP\Admin\Pages\DebugEventsTab as DebugEventsTabLite;
use WPMailSMTP\Pro\Multisite;

/**
 * Pro variant of the Debug Events page: its settings are the network's when
 * network-wide settings are enabled, so only a network admin can change them.
 *
 * @since 4.10.5
 */
class DebugEventsTab extends DebugEventsTabLite {

	/**
	 * Display the debug events settings form, or only the page heading to those who cannot change the network's settings.
	 *
	 * @since 4.10.5
	 */
	protected function display_settings() {

		if ( ! $this->is_restricted() ) {
			parent::display_settings();

			return;
		}

		?>
		<!-- Debug Events Section Title -->
		<div class="wp-mail-smtp-setting-row wp-mail-smtp-setting-row-content wp-mail-smtp-clear section-heading" id="wp-mail-smtp-setting-row-email-heading">
			<div class="wp-mail-smtp-setting-field">
				<h2><?php esc_html_e( 'Debug Events', 'wp-mail-smtp-pro' ); ?></h2>
			</div>
			<p>
				<?php esc_html_e( 'On this page, you can view different plugin debugging events and email sending errors.', 'wp-mail-smtp-pro' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Process tab form submission ($_POST ).
	 *
	 * @since 4.10.5
	 *
	 * @param array $data Post data specific for the plugin.
	 */
	public function process_post( $data ) {

		if ( $this->is_restricted() ) {
			wp_die( esc_html__( 'You don\'t have the capability to perform this action.', 'wp-mail-smtp-pro' ) );
		}

		parent::process_post( $data );
	}

	/**
	 * Whether the current user is kept from the network's debug events settings.
	 *
	 * The capability is a literal on purpose: this is the floor for a write to the
	 * network's settings, and a filterable capability could be lowered.
	 *
	 * @since 4.10.5
	 *
	 * @return bool
	 */
	private function is_restricted() {

		return Multisite::use_global_plugin_settings() && ! current_user_can( 'manage_network_options' );
	}
}
