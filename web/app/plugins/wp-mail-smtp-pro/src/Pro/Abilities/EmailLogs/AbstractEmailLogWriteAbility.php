<?php

namespace WPMailSMTP\Pro\Abilities\EmailLogs;

use WP_Error;
use WPMailSMTP\Abilities\AbstractWriteAbility;

/**
 * Base for the email log write abilities: capability, `email_ids` input and its validation.
 *
 * @since 4.11.0
 */
abstract class AbstractEmailLogWriteAbility extends AbstractWriteAbility {

	/**
	 * Most email IDs a single call accepts.
	 *
	 * @since 4.11.0
	 *
	 * @var int
	 */
	private const MAX_EMAIL_IDS = 100;

	/**
	 * Capability needed to manage email logs.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	protected function get_capability(): string {

		return wp_mail_smtp()->get_pro()->get_logs()->get_manage_capability();
	}

	/**
	 * Input schema: the email IDs, plus any extra properties.
	 *
	 * @since 4.11.0
	 *
	 * @param array $extra Extra schema properties.
	 *
	 * @return array
	 */
	protected function build_input_schema( array $extra = [] ) {

		return [
			'type'                 => 'object',
			'properties'           => array_merge(
				[
					'email_ids' => [
						'description' => esc_html__( 'IDs of the logged emails.', 'wp-mail-smtp-pro' ),
						'type'        => 'array',
						'items'       => [
							'type'    => 'integer',
							'minimum' => 1,
						],
						'uniqueItems' => true,
						'minItems'    => 1,
						'maxItems'    => self::MAX_EMAIL_IDS,
					],
				],
				$extra
			),
			'required'             => [ 'email_ids' ],
			'additionalProperties' => false,
		];
	}

	/**
	 * Validated email IDs from the input.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return int[]|WP_Error
	 */
	protected function get_email_ids( array $args ) {

		$ids = isset( $args['email_ids'] ) && is_array( $args['email_ids'] )
			? array_values(
				array_unique(
					array_filter(
						array_map( 'intval', $args['email_ids'] ),
						function ( $id ) {
							return $id > 0;
						}
					)
				)
			)
			: [];

		if ( ! $ids || count( $ids ) > self::MAX_EMAIL_IDS ) {
			return new WP_Error(
				'wp_mail_smtp_invalid_email_ids',
				sprintf( /* translators: %d - maximum number of email IDs. */
					esc_html__( 'Provide between 1 and %d email IDs.', 'wp-mail-smtp-pro' ),
					self::MAX_EMAIL_IDS
				),
				[ 'status' => 400 ]
			);
		}

		return $ids;
	}

	/**
	 * Audit summary: the affected email IDs only, never recipients or content.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return string[]
	 */
	protected function get_changed_keys( array $args ) {

		$ids = $this->get_email_ids( $args );

		return is_wp_error( $ids ) ? [] : [ 'email_ids ' . implode( ',', $ids ) ];
	}
}
