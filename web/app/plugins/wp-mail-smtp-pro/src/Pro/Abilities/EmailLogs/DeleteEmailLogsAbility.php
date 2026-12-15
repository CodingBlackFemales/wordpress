<?php

namespace WPMailSMTP\Pro\Abilities\EmailLogs;

use WPMailSMTP\Pro\Emails\Logs\EmailsCollection;

/**
 * Ability: delete logged emails.
 *
 * @since 4.11.0
 */
class DeleteEmailLogsAbility extends AbstractEmailLogWriteAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'delete-email-logs';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Delete Email Logs', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Permanently delete logged emails, with their attachments and tracking events.', 'wp-mail-smtp-pro' );
	}

	/**
	 * Input schema.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_input_schema() {

		return $this->build_input_schema();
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
				'deleted' => [
					'description' => esc_html__( 'Number of deleted email logs.', 'wp-mail-smtp-pro' ),
					'type'        => 'integer',
				],
			],
		];
	}

	/**
	 * Deleting removes data.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_destructive(): bool {

		return true;
	}

	/**
	 * Deleting the same IDs again leaves the same state.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return true;
	}

	/**
	 * Delete the logs.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return array|\WP_Error
	 */
	protected function run( array $args ) {

		$ids = $this->get_email_ids( $args );

		if ( is_wp_error( $ids ) ) {
			return $ids;
		}

		return [ 'deleted' => ( new EmailsCollection( [ 'ids' => $ids ] ) )->delete() ];
	}
}
