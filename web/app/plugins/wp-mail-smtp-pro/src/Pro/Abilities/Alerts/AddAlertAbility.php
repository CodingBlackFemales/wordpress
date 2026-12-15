<?php

namespace WPMailSMTP\Pro\Abilities\Alerts;

use WP_Error;
use WPMailSMTP\Pro\Alerts\AlertsRepository;
use WPMailSMTP\Settings\ArgsRegistry;
use WPMailSMTP\Settings\Writer;

/**
 * Ability: add a connection to an alert channel that needs no secret.
 *
 * @since 4.11.0
 */
class AddAlertAbility extends AbstractAlertAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'add-alert';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Add Alert', 'wp-mail-smtp-pro' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Add a connection to an alert channel, for example an email recipient. Channels that need a webhook URL, token or other secret can\'t be added this way: the user enters them on the Alerts page. The channel must also be enabled, which update-settings can change with alert.<channel>.enabled.', 'wp-mail-smtp-pro' );
	}

	/**
	 * Input schema.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_input_schema() {

		return [
			'type'                 => 'object',
			'properties'           => [
				'channel' => [
					'description' => esc_html__( 'Alert channel, as listed by list-alerts with addable true.', 'wp-mail-smtp-pro' ),
					'type'        => 'string',
				],
				'fields'  => [
					'description' => esc_html__( 'Connection fields, for example send_to for the email channel.', 'wp-mail-smtp-pro' ),
					'type'        => 'object',
				],
			],
			'required'             => [ 'channel', 'fields' ],
			'additionalProperties' => false,
		];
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
				'index' => [ 'type' => 'integer' ],
			],
		];
	}

	/**
	 * Adding a connection does not delete anything.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_destructive(): bool {

		return false;
	}

	/**
	 * Each call adds another connection.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return false;
	}

	/**
	 * Add the connection.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return array|WP_Error
	 */
	protected function run( array $args ) {

		$this->changed = [];

		// A fresh repository per run: it remembers the shadowed flags of its last write.
		$repository = new AlertsRepository();
		$channel    = is_string( $args['channel'] ?? null ) ? $args['channel'] : '';
		$fields     = $args['fields'] ?? [];
		$fields     = is_object( $fields ) ? (array) $fields : $fields;

		if ( ! is_array( $fields ) ) {
			return $this->invalid( esc_html__( 'The fields must be an object.', 'wp-mail-smtp-pro' ) );
		}

		$group = $repository->get_group( $channel );

		if ( is_wp_error( $group ) ) {
			return $group;
		}

		$secret_keys = $this->get_secret_keys( $repository, $fields );

		if ( $secret_keys || ! in_array( $channel, $repository->get_addable_channels(), true ) ) {
			return $this->secret_refusal( $secret_keys );
		}

		$resolved = $this->resolve_fields( $repository, $channel, $fields );

		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$index = $repository->add( $channel, $resolved );

		if ( is_wp_error( $index ) ) {
			return $index;
		}

		$this->changed = [ "{$group}.connections" ];

		return [ 'index' => $index ];
	}

	/**
	 * Error for a channel or field that only the user may fill in.
	 *
	 * @since 4.11.0
	 *
	 * @param string[] $keys Sensitive field names that were passed.
	 *
	 * @return WP_Error
	 */
	private function secret_refusal( array $keys ) {

		return new WP_Error(
			'wp_mail_smtp_secret_manual_entry',
			sprintf(
				/* translators: %s is the URL of the plugin alerts page. */
				esc_html__( 'API keys, passwords and webhook URLs can\'t be set by an AI assistant. Ask the user to enter them here: %s', 'wp-mail-smtp-pro' ),
				$this->get_alerts_url()
			),
			[
				'status' => 400,
				'keys'   => $keys,
			]
		);
	}

	/**
	 * Coerce the passed fields, rejecting unknown keys and non-scalar values.
	 *
	 * @since 4.11.0
	 *
	 * @param AlertsRepository $repository Alerts repository.
	 * @param string           $channel    Channel slug.
	 * @param array            $fields     Passed fields.
	 *
	 * @return array|WP_Error Field values keyed by the short field flag.
	 */
	private function resolve_fields( AlertsRepository $repository, $channel, array $fields ) {

		$registry = new ArgsRegistry( $repository->get_row_args( $channel, 0 ) );
		$writer   = new Writer( $registry );
		$resolved = [];
		$unknown  = [];

		foreach ( $fields as $key => $value ) {
			$arg = $registry->find( (string) $key );

			if ( $arg === null ) {
				$unknown[] = (string) $key;
			} elseif ( ! is_scalar( $value ) ) {
				return $this->invalid(
					sprintf(
						/* translators: %s is the name of a connection field. */
						esc_html__( 'The %s field must be a single value.', 'wp-mail-smtp-pro' ),
						$key
					)
				);
			} else {
				$resolved[ $arg['flag'] ] = $writer->coerce( $arg, $value );
			}
		}

		if ( $unknown ) {
			return $this->invalid(
				sprintf(
					/* translators: %s is a comma-separated list of connection field names. */
					esc_html__( 'Unknown fields: %s', 'wp-mail-smtp-pro' ),
					implode( ', ', $unknown )
				)
			);
		}

		return $resolved;
	}

	/**
	 * Names of the passed fields that are sensitive on any channel.
	 *
	 * @since 4.11.0
	 *
	 * @param AlertsRepository $repository Alerts repository.
	 * @param array            $fields     Passed fields.
	 *
	 * @return string[]
	 */
	private function get_secret_keys( AlertsRepository $repository, array $fields ) {

		$secret = [];

		foreach ( $repository->get_channels() as $slug ) {
			foreach ( $repository->get_row_args( $slug, 0 ) as $arg ) {
				if ( ! empty( $arg['sensitive'] ) ) {
					$secret[] = $arg['flag'];
				}
			}
		}

		return array_values( array_map( 'strval', array_intersect( array_keys( $fields ), $secret ) ) );
	}

	/**
	 * Build a bad-input error.
	 *
	 * @since 4.11.0
	 *
	 * @param string $message Error message.
	 *
	 * @return WP_Error
	 */
	private function invalid( $message ) {

		return new WP_Error( 'wp_mail_smtp_alert_invalid', $message, [ 'status' => 400 ] );
	}
}
