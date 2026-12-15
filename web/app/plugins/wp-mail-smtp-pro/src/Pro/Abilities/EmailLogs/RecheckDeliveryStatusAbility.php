<?php

namespace WPMailSMTP\Pro\Abilities\EmailLogs;

use WP_Error;
use WPMailSMTP\Pro\Emails\Logs\DeliveryVerification\DeliveryVerification;
use WPMailSMTP\Pro\Tasks\Logs\BulkVerifySentStatusTask;

/**
 * Ability: recheck the delivery status of logged emails.
 *
 * @since 4.11.0
 */
class RecheckDeliveryStatusAbility extends AbstractEmailLogWriteAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'recheck-delivery-status';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Recheck Delivery Status', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Recheck the delivery status of logged emails with the mailer. One email is checked now, several are queued.', 'wp-mail-smtp-pro' );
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
				'verified' => [
					'description' => esc_html__( 'Whether a single email status was confirmed. Always false when queued.', 'wp-mail-smtp-pro' ),
					'type'        => 'boolean',
				],
				'queued'   => [
					'description' => esc_html__( 'Number of emails queued for a recheck.', 'wp-mail-smtp-pro' ),
					'type'        => 'integer',
				],
			],
		];
	}

	/**
	 * A recheck removes nothing.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_destructive(): bool {

		return false;
	}

	/**
	 * Rechecking again asks the mailer the same question.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return true;
	}

	/**
	 * Recheck now for one email, queue for several.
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

		if ( count( $ids ) > 1 ) {
			$task = new BulkVerifySentStatusTask();

			foreach ( array_chunk( $ids, BulkVerifySentStatusTask::EMAILS_PER_BATCH ) as $chunk ) {
				$task->schedule( $chunk );
			}

			return [
				'verified' => false,
				'queued'   => count( $ids ),
			];
		}

		$verifier = ( new DeliveryVerification() )->get_verifier( $ids[0] );

		if ( is_wp_error( $verifier ) ) {
			return new WP_Error(
				$verifier->get_error_code(),
				$verifier->get_error_message(),
				[ 'status' => 400 ]
			);
		}

		$verifier->verify();

		return [
			'verified' => (bool) $verifier->is_verified(),
			'queued'   => 0,
		];
	}
}
