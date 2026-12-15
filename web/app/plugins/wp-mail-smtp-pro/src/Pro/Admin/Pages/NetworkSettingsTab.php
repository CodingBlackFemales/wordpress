<?php

namespace WPMailSMTP\Pro\Admin\Pages;

use WPMailSMTP\Admin\Pages\SettingsTab;
use WPMailSMTP\Helpers\UI;
use WPMailSMTP\Options;

/**
 * General tab in the multisite network admin.
 *
 * @since 4.10.5
 */
class NetworkSettingsTab extends SettingsTab {

	/**
	 * Display the multisite plugin setting, then the rest of the settings when they are global network-wide.
	 *
	 * @since 4.10.5
	 */
	protected function display_sections() {

		$this->display_network_wide_setting();

		if ( Options::init()->get( 'general', 'network_wide' ) ) {
			parent::display_sections();
		}
	}

	/**
	 * Display the multisite network_wide plugin setting.
	 *
	 * @since 4.10.5
	 */
	private function display_network_wide_setting() {

		// Fetch fresh plugin options with updated general->network_wide setting.
		$global_settings_enabled = (bool) Options::init()->get( 'general', 'network_wide' );
		?>
		<!-- Multisite Section Title -->
		<div class="wp-mail-smtp-setting-row wp-mail-smtp-setting-row-content wp-mail-smtp-clear section-heading no-desc" id="wp-mail-smtp-setting-row-multisite-heading">
			<div class="wp-mail-smtp-setting-field">
				<h2><?php esc_html_e( 'Multisite', 'wp-mail-smtp-pro' ); ?></h2>
			</div>
		</div>

		<!-- Network wide setting -->
		<div id="wp-mail-smtp-setting-row-multisite" class="wp-mail-smtp-setting-row wp-mail-smtp-setting-row-multisite wp-mail-smtp-clear">
			<div class="wp-mail-smtp-setting-label">
				<label for="wp-mail-smtp-setting-network-wide"><?php esc_html_e( 'Settings control', 'wp-mail-smtp-pro' ); ?></label>
			</div>
			<div class="wp-mail-smtp-setting-field">
				<?php
				UI::toggle(
					[
						'name'    => 'wp-mail-smtp[general][network_wide]',
						'id'      => 'wp-mail-smtp-setting-network-wide',
						'value'   => 'true',
						'checked' => $global_settings_enabled,
						'label'   => esc_html__( 'Make the plugin settings global network-wide', 'wp-mail-smtp-pro' ),
					]
				);
				?>

				<p class="desc">
					<?php esc_html_e( 'If disabled, each subsite of this multisite will have its own WP Mail SMTP settings page that has to be configured separately.', 'wp-mail-smtp-pro' ); ?>
					<br>
					<?php esc_html_e( 'If enabled, these global settings will manage email sending for all subsites of this multisite.', 'wp-mail-smtp-pro' ); ?>
				</p>
			</div>
		</div>

		<?php
	}
}
