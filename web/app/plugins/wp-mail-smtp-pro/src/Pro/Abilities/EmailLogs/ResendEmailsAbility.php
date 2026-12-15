<?php

namespace WPMailSMTP\Pro\Abilities\EmailLogs;

use WP_Error;
use WPMailSMTP\Pro\Abilities\ConnectionIdTrait;
use WPMailSMTP\Pro\Emails\Logs\CanResendEmailTrait;
use WPMailSMTP\Pro\Emails\Logs\Email;

/**
 * Ability: resend logged emails to their original recipients.
 *
 * @since 4.11.0
 */
class ResendEmailsAbility extends AbstractEmailLogWriteAbility {

	use CanResendEmailTrait;
	use ConnectionIdTrait;

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'resend-emails';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Resend Emails', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Resend logged emails to their original recipients. One email is sent now, several are queued.', 'wp-mail-smtp-pro' );
	}

	/**
	 * Input schema. There is no recipient input: a resend always goes to the original recipients.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_input_schema() {

		return $this->build_input_schema(
			[
				'connection_id' => [
					'description' => esc_html__( 'ID of the connection to send through.', 'wp-mail-smtp-pro' ),
					'type'        => 'string',
					'default'     => 'primary',
				],
			]
		);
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
				'sent'   => [
					'description' => esc_html__( 'Number of emails sent now.', 'wp-mail-smtp-pro' ),
					'type'        => 'integer',
				],
				'queued' => [
					'description' => esc_html__( 'Number of emails queued for sending.', 'wp-mail-smtp-pro' ),
					'type'        => 'integer',
				],
			],
		];
	}

	/**
	 * A resend removes nothing.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_destructive(): bool {

		return false;
	}

	/**
	 * Every call sends another email.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return false;
	}

	/**
	 * Send now for one email, queue for several.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return array|WP_Error
	 */
	protected function run( array $args ) {

		$ids = $this->get_email_ids( $args );

		if ( is_wp_error( $ids ) ) {
			return $ids;
		}

		$connection_id = $this->get_connection_id( $args );

		if ( is_wp_error( $connection_id ) ) {
			return $connection_id;
		}

		$connection_id = $connection_id === '' ? 'primary' : $connection_id;
		$connection    = wp_mail_smtp()->get_connections_manager()->get_connection( $connection_id, false );

		if ( ! $connection ) {
			return $this->connection_not_found();
		}

		if ( count( $ids ) > 1 ) {
			$this->schedule_emails_send( $ids, $connection_id );

			wp_mail_smtp()->get_pro()->get_product_events()->track_email_resent( true );

			return [
				'sent'   => 0,
				'queued' => count( $ids ),
			];
		}

		$email = new Email( $ids[0] );

		if ( $email->get_id() === 0 ) {
			return new WP_Error(
				'wp_mail_smtp_email_not_found',
				esc_html__( 'Email log not found.', 'wp-mail-smtp-pro' ),
				[ 'status' => 404 ]
			);
		}

		wp_mail_smtp()->get_pro()->get_product_events()->track_email_resent( false );

		$is_sent = $this->send_email( $email, null, $connection );

		if ( is_wp_error( $is_sent ) ) {
			return new WP_Error(
				'wp_mail_smtp_resend_failed',
				$is_sent->get_error_message(),
				[ 'status' => 500 ]
			);
		}

		return [
			'sent'   => $this->is_resent_email_queued ? 0 : 1,
			'queued' => $this->is_resent_email_queued ? 1 : 0,
		];
	}
}
