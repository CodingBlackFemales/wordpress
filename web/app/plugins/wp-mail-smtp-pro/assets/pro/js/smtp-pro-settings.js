/* eslint-disable no-prototype-builtins */
/* global wp_mail_smtp, wp_mail_smtp_pro, ajaxurl */
'use strict';

var WPMailSMTP = window.WPMailSMTP || {};
WPMailSMTP.Admin = WPMailSMTP.Admin || {};
WPMailSMTP.Admin.Settings = WPMailSMTP.Admin.Settings || {};

/**
 * WP Mail SMTP Admin area module.
 *
 * @since 1.5.0
 */
WPMailSMTP.Admin.Settings.Pro = WPMailSMTP.Admin.Settings.Pro || ( function( document, window, $ ) {

	/**
	 * Private functions and properties.
	 *
	 * @since 1.5.0
	 *
	 * @type {object}
	 */
	var __private = {

		/**
		 * Whether the email is valid.
		 *
		 * @since 1.5.0
		 *
		 * @param {string} email Email address.
		 *
		 * @returns {boolean} Whether email is valid or not.
		 */
		isEmailValid: function( email ) {
			var re = /^(([^<>()\[\]\\.,;:\s@"]+(\.[^<>()\[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/;
			return re.test( String( email ).toLowerCase() );
		},
	};

	/**
	 * Public functions and properties.
	 *
	 * @since 1.5.0
	 *
	 * @type {object}
	 */
	var app = {

		/**
		 * Flag variable if AJAX request is being processed.
		 *
		 * @since 2.4.0
		 */
		doingAjax: false,

		/**
		 * Start the engine. DOM is not ready yet, use only to init something.
		 *
		 * @since 1.5.0
		 */
		init: function() {

			// Do that when DOM is ready.
			$( app.ready );
		},

		/**
		 * DOM is fully loaded.
		 *
		 * @since 1.5.0
		 */
		ready: function() {

			app.pageHolder = $( '.wp-mail-smtp-tab-settings' );

			app.settingsForm = $( '.wp-mail-smtp-connection-settings-form' );

			app.bindActions();
		},

		/**
		 * Process all generic actions/events, mostly custom that were fired by our API.
		 *
		 * @since 1.5.0
		 */
		bindActions: function() {

			app.license.bindActions();
			app.amazonses.bindActions();
			app.amazonses.loadIdentities();
			app.gmail.bindActions();
			app.outlook.bindActions();
			app.multisite.bindActions();
			app.webhooks.bindActions();
			app.additionalConnections.bindActions();
			app.miscSettings.bindActions();
			app.whatsappAlerts.bindActions();

			// Email Log Importer dismiss admin notice.
			$( document ).on( 'click', '.notice-wp_mail_logging_importer .notice-dismiss', function( e ) {
				e.preventDefault();

				var $notice = $( this ).parent( '.notice' );

				if ( $notice.length <= 0 || ! $notice.data( 'nonce' ) ) {
					return;
				}

				$.post(
					ajaxurl,
					{
						action: 'wp_mail_smtp_wp_mail_logging_importer_notice_dismiss',
						nonce: $notice.data( 'nonce' )
					}
				);
			} );
		},

		/**
		 * License management.
		 *
		 * @since 1.5.0
		 *
		 * @type {object}
		 */
		license: {

			/**
			 * Generate a notice about performed action.
			 *
			 * @since 1.5.0
			 *
			 * @param {string} noticeType CSS class that represents the notice type.
			 * @param {string} message    Message to display to a user.
			 *
			 * @returns {string} Process HTML ready to be inserted into DOM.
			 */
			getNoticeHtml: function( noticeType, message ) {
				return '<div class="notice ' + noticeType + ' wp-mail-smtp-license-notice is-dismissible"><p>' + message + '</p>';
			},

			/**
			 * Show or clear the message rejecting the license key, under the field it was
			 * typed into. A dialog would stack a second one over the dialog the field can
			 * itself be rendered in.
			 *
			 * @since 4.10.0
			 *
			 * @param {jQuery} $field  The license key field wrapper.
			 * @param {string} message The message, or an empty string to clear it.
			 */
			setFieldError: function( $field, message ) {

				var $error = $( '.js-wp-mail-smtp-license-key-error', $field ),
					$input = $( '.js-wp-mail-smtp-license-key', $field );

				// The CSS hides the region while it is :empty, so writing the message is also
				// what reveals it; a role="alert" written to while hidden is not announced.
				// Every license error arrives as escaped markup, some of it with links.
				$error.html( message );

				if ( message ) {
					$input.attr( 'aria-invalid', 'true' ).attr( 'aria-describedby', $error.attr( 'id' ) );

					return;
				}

				$input.removeAttr( 'aria-invalid' ).removeAttr( 'aria-describedby' );
			},

			/**
			 * Process all license-related actions/events.
			 *
			 * @since 1.5.0
			 */
			bindActions: function() {

				// Delegated from the document: the field also renders inside a dialog
				// jQuery-confirm appends to the body, outside `app.pageHolder`.
				$( document ).on( 'keydown', '.js-wp-mail-smtp-license-key', this.inputEnter );
				$( document ).on( 'click', '.js-wp-mail-smtp-license-key-verify', this.verify );
				$( document ).on( 'click', '.js-wp-mail-smtp-license-key-deactivate', this.deactivate );
				$( document ).on( 'click', '.js-wp-mail-smtp-license-key-refresh', this.refresh );
			},

			/**
			 * Verify a license key. Ajaxified.
			 *
			 * @since 1.5.0
			 *
			 * @param {object} event jQuery event.
			 */
			verify: function( event ) {

				event.preventDefault();

				var $btn = jQuery( event.target ),
					$field = $btn.closest( '.wpms-license-key-field' ),
					$licenseKey = $( '.js-wp-mail-smtp-license-key', $field ),
					data = {
						action: 'wp_mail_smtp_pro_license_ajax',
						task: 'license_verify',
						nonce: wp_mail_smtp.nonce,
						license: $licenseKey.val()
					};

				$btn.prop( 'disabled', true );

				$.post( ajaxurl, data, function( response ) {

					if ( ! response.success ) {
						$licenseKey.prop( 'disabled', false );
						app.license.setFieldError( $field, response.data );
						$btn.prop( 'disabled', false );

						return;
					}

					app.license.setFieldError( $field, '' );

					app.license.displayModal( response.data.message, 'check-circle-solid-green', 'green', function() {
						if ( $btn.closest( '.wp-mail-smtp-mailer-options' ).length ) {
							window.location.hash = 'wp-mail-smtp-mailer-options';
						}

						window.location.reload();
					} );

					$btn.prop( 'disabled', false );

				} ).fail( function( xhr ) {
					console.log( xhr.responseText );
				} );
			},

			/**
			 * Trigger license verification with enter key press in license key input.
			 *
			 * @since 2.4.0
			 *
			 * @param {object} event jQuery event.
			 */
			inputEnter: function( event ) {

				if ( event.keyCode === 13 ) {
					event.preventDefault();

					$( event.target ).closest( '.wpms-license-key-field' ).find( '.js-wp-mail-smtp-license-key-verify' ).trigger( 'click' );
				}
			},

			/**
			 * Deactivate a license key. Ajaxified.
			 *
			 * @since 1.5.0
			 *
			 * @param {object} event jQuery event.
			 */
			deactivate: function( event ) {

				event.preventDefault();

				var $btn = jQuery( event.target ),
					$field = $btn.closest( '.wpms-license-key-field' ),
					data = {
						action: 'wp_mail_smtp_pro_license_ajax',
						task: 'license_deactivate',
						nonce: wp_mail_smtp.nonce
					};

				$btn.prop( 'disabled', true );

				$.post( ajaxurl, data, function( response ) {

					$( '.js-wp-mail-smtp-license-key', $field ).prop( 'disabled', false );

					if ( ! response.success ) {
						app.license.setFieldError( $field, response.data );
						$btn.prop( 'disabled', false );

						return;
					}

					app.license.setFieldError( $field, '' );

					// The key always leaves the site; a server that could not confirm the
					// release is not a clean success.
					var isReleased = response.data.is_released !== false;

					app.license.displayModal(
						response.data.message,
						isReleased ? 'check-circle-solid-green' : 'exclamation-circle-solid-orange',
						isReleased ? 'green' : 'orange',
						function() {
							window.location.reload();
						}
					);

					$btn.prop( 'disabled', false );

				} ).fail( function( xhr ) {
					console.log( xhr.responseText );
				} );
			},

			/**
			 * Refresh a license key (get its type/status). Ajaxified.
			 *
			 * @since 1.5.0
			 *
			 * @param {object} event jQuery event.
			 */
			refresh: function( event ) {

				event.preventDefault();

				var $btn = jQuery( event.target ),
					$field = $btn.closest( '.wpms-license-key-field' ),
					data = {
						action: 'wp_mail_smtp_pro_license_ajax',
						task: 'license_refresh',
						nonce: wp_mail_smtp.nonce
					};

				$btn.prop( 'disabled', true );

				$.post( ajaxurl, data, function( response ) {

					if ( ! response.success ) {
						$( '.js-wp-mail-smtp-license-key', $field ).prop( 'disabled', false );
						app.license.setFieldError( $field, response.data );
						$btn.prop( 'disabled', false );

						return;
					}

					app.license.setFieldError( $field, '' );

					app.license.displayModal( response.data.message, 'check-circle-solid-green', 'green', function() {
						window.location.reload();
					} );

					$btn.prop( 'disabled', false );

				} ).fail( function( xhr ) {
					console.log( xhr.responseText );
				} );
			},

			/**
			 * Display the modal with provided text and icon.
			 *
			 * @since 2.1.0
			 * @since 3.3.0 Moved to app level.
			 *
			 * @param {string} message The message to be displayed in the modal.
			 * @param {string} icon    The icon name from /assets/images/font-awesome/ to be used in modal.
			 * @param {string} type    The type of the message (red, green, orange, blue, purple, dark).
			 * @param {Function} actionCallback The action callback function.
			 */
			displayModal: function( message, icon, type, actionCallback ) {
				app.displayModal( message, icon, type, actionCallback );
			}
		},

		/**
		 * AmazonSES specific methods.
		 *
		 * @since 1.5.0
		 *
		 * @type {object}
		 */
		amazonses: {

			/**
			 * Process all AmazonSES actions/events.
			 *
			 * @since 1.5.0
			 */
			bindActions: function() {

				$( document ).on( 'click', '.js-wp-mail-smtp-providers-amazonses-register-identity', this.processIdentityRegistration );
				$( document ).on( 'change', '.js-wp-mail-smtp-providers-amazonses-register-identity-radio-button', this.processIdentityTypeToggling );
				$( document ).on( 'click', '.js-wp-mail-smtp-ses-dkim-records-copy-btn', this.processTxtCodeCopy );
				$( document ).on( 'blur', '#wp-mail-smtp-providers-amazonses-domain-input', function() {
					var $this = $( this );

					// Cleanup from the protocol, otherwise SES API will fail.
					$this.val(
						$this.val().replace( 'https://', '' ).replace( 'http://', '' )
					);
				} );
				$( document ).on( 'keydown', '#wp-mail-smtp-providers-amazonses-domain-input, #wp-mail-smtp-providers-amazonses-email-input', function( event ) {
					if ( event.which === 13 ) {
						$( '.js-wp-mail-smtp-providers-amazonses-register-identity' ).trigger( 'click' );
					}
				} );
				app.settingsForm.on( 'click', '.js-wp-mail-smtp-providers-amazonses-register-identity-modal-button', this.openRegisterIdentityModal );
				app.settingsForm.on( 'click', '.js-wp-mail-smtp-providers-amazonses-identity-delete', this.processIdentityDelete );
				app.settingsForm.on( 'click', '.js-wp-mail-smtp-providers-amazonses-email-resend', this.processEmailResend );
				app.settingsForm.on( 'click', '.js-wp-mail-smtp-providers-amazonses-domain-dns-record', this.displayDnsRecord );
				app.settingsForm.on( 'submit', this.maybePreventSettingsSave );

				$( document ).on( 'focus', '.js-wp-mail-smtp-ses-dkim-records-input', function() {
					$( this ).trigger( 'select' );
				} );
			},

			/**
			 * Load the SES identities setting on page load via AJAX.
			 *
			 * @since 2.4.0
			 */
			loadIdentities: function() {

				if ( $( '.js-wp-mail-smtp-setting-mailer-radio-input:checked' ).val() !== 'amazonses' ) {
					return;
				}

				var $identitiesWrapper = $( '.js-wp-mail-smtp-ses-identities-setting' );
				var nonce = $identitiesWrapper.siblings( 'input[name="wp_mail_smtp_pro_amazonses_load_ses_identities"]' ).val();

				if ( typeof nonce !== 'undefined' && nonce.length ) {
					$.ajax( {
						url: ajaxurl,
						type: 'POST',
						dataType: 'json',
						data: {
							'action': 'wp_mail_smtp_pro_providers_ajax',
							'task': 'load_ses_identities',
							'connection_id': wp_mail_smtp_pro.connection_id,
							'mailer': 'amazonses',
							'nonce': nonce
						},
						beforeSend: function() {
							app.doingAjax = true;
						}
					} )
						.done( function( response ) {
							if ( response.hasOwnProperty( 'success' ) && response.success ) {
								$identitiesWrapper.html( response.data );
							} else {
								$identitiesWrapper.html( '<p class="response response-error">' + wp_mail_smtp_pro.ses_text_no_identities + '</p>' );
							}
						} )
						.fail( function() {
							$identitiesWrapper.html( '<p class="response response-error">' + wp_mail_smtp_pro.ses_text_no_identities + '</p>' );
						} )
						.always( function() {
							app.doingAjax = false;
						} );
				}
			},

			/**
			 * Process the identity type radio button toggling.
			 *
			 * @since 2.4.0
			 */
			processIdentityTypeToggling: function() {

				var $formWrapper = $( this ).closest( '#wp-mail-smtp-providers-amazonses-register-identity' );
				var $domainInput = $formWrapper.find( '#wp-mail-smtp-providers-amazonses-domain-input' );
				var $domainDesc = $formWrapper.find( '#wp-mail-smtp-providers-amazonses-domain-desc' );
				var $emailInput = $formWrapper.find( '#wp-mail-smtp-providers-amazonses-email-input' );
				var $emailDesc = $formWrapper.find( '#wp-mail-smtp-providers-amazonses-email-desc' );

				if ( this.value === 'domain' ) {
					$domainInput.show();
					$domainDesc.show();
					$emailInput.hide();
					$emailDesc.hide();
				} else {
					$domainInput.hide();
					$domainDesc.hide();
					$emailInput.show();
					$emailDesc.show();
				}
			},

			/**
			 * Process the click on an Verify button.
			 *
			 * @since 2.4.0
			 *
			 * @param {object} event jQuery event.
			 *
			 * @returns {boolean} Whether identity registration processed or not.
			 */
			processIdentityRegistration: function( event ) {

				event.preventDefault();

				var $btn = $( event.target );
				var $formWrapper = $btn.closest( '#wp-mail-smtp-providers-amazonses-register-identity' );
				var $domainInput = $formWrapper.find( '#wp-mail-smtp-providers-amazonses-domain-input' );
				var $emailInput = $formWrapper.find( '#wp-mail-smtp-providers-amazonses-email-input' );
				var nonce = $formWrapper.find( 'input[name="wp_mail_smtp_pro_amazonses_register_identity"]' ).val();
				var type =  $formWrapper.find( 'input[name="identity-type"]:checked' ).val();
				var value = ( type === 'email' ) ? $emailInput.val() : $domainInput.val();

				if ( $btn.hasClass( 'disabled' ) ) {
					return false;
				}

				if ( type === 'email' && ! __private.isEmailValid( value ) ) {
					$formWrapper.find( 'p.response' ).remove();
					$formWrapper.append( '<p class="response error">' + wp_mail_smtp_pro.ses_text_email_invalid + '</p>' );

					return false;
				}

				if ( value.length && nonce.length ) {

					// Send ajax request.
					$.ajax(
						app.amazonses.getIdentityRegistrationRequestData(
							type,
							value,
							nonce,
							function() {
								$formWrapper.find( 'p.response' ).remove();
								$btn.html( wp_mail_smtp_pro.loader_white_small ).addClass( 'disabled with-loader' );
								app.doingAjax = true;
							}
						)
					)
						.done( function( response ) {
							if ( response.hasOwnProperty( 'success' ) && response.success ) {
								$domainInput.val( '' );
								$emailInput.val( '' );

								app.amazonses.loadIdentities();
							}

							$formWrapper.slideUp( 500, function() {
								$formWrapper.empty().append( response.data ).slideDown( 300, function() {
									$( '.js-wp-mail-smtp-btn-close' ).show();
								} );
							} );
						} )
						.fail( function() {
							$formWrapper.slideUp( 500, function() {
								$formWrapper.empty().append( '<p>' + wp_mail_smtp_pro.ses_text_smth_wrong + '</p>' ).slideDown( 300, function() {
									$( '.js-wp-mail-smtp-btn-close' ).show();
								} );
							} );
						} )
						.always( function() {
							$btn.removeClass( 'disabled' );
							app.doingAjax = false;
						} );
				}
			},

			/**
			 * Prepare the AJAX data for identity registration request.
			 *
			 * @since 2.4.0
			 *
			 * @param {string}   type       The type of identity: "email" or "domain".
			 * @param {string}   value      The value of the identity.
			 * @param {string}   nonce      The WP nonce for security.
			 * @param {Function} beforeSend The function to execute before the AJAX request is triggered.
			 *
			 * @returns {object} AJAX data object.
			 */
			getIdentityRegistrationRequestData: function( type, value, nonce, beforeSend ) {

				return {
					url: ajaxurl,
					type: 'POST',
					dataType: 'json',
					data: {
						'action': 'wp_mail_smtp_pro_providers_ajax',
						'task': 'identity_registration',
						'connection_id': wp_mail_smtp_pro.connection_id,
						'mailer': 'amazonses',
						'type': type,
						'value': value,
						'nonce': nonce
					},
					beforeSend: beforeSend
				};
			},

			/**
			 * Open the register identity modal window.
			 *
			 * @since 2.4.0
			 *
			 * @param {object} event jQuery event.
			 */
			openRegisterIdentityModal: function( event ) {

				event.preventDefault();

				$.alert( {
					backgroundDismiss: false,
					escapeKey: true,
					animationBounce: 1,
					closeIcon: true,
					type: 'blue',
					boxWidth: '550px',
					title: wp_mail_smtp_pro.ses_add_identity_modal_title,
					content: wp_mail_smtp_pro.ses_add_identity_modal_content,
					buttons: {
						cancel: {
							text: wp_mail_smtp_pro.ses_text_done,
							btnClass: 'js-wp-mail-smtp-btn-close btn-hide btn-confirm',
						}
					},
					onOpenBefore: function() {
						this.$body.addClass( 'wp-mail-smtp-providers-amazonses-register-identity-modal' );
					}
				} );
			},

			/**
			 * Process the click on an Delete link for emails or domains.
			 *
			 * @since 2.4.0
			 *
			 * @param {object} event jQuery event.
			 */
			processIdentityDelete: function( event ) {

				event.preventDefault();

				var $link = $( event.target ).closest( 'a' );
				var value = $link.data( 'identity' );
				var type = $link.data( 'type' );
				var nonce = $link.data( 'nonce' ).toString();

				app.amazonses.deleteIdentity( $link, type, value, nonce );
			},

			/**
			 * Open the delete identity confirm and process the deletion if user confirms.
			 *
			 * @since 2.4.0
			 *
			 * @param {object} $link jQuery object of the link that was clicked.
			 * @param {string} type  The type of the identity ("email" or "domain").
			 * @param {string} value The actual email address or domain name.
			 * @param {string} nonce The WP nonce for security.
			 */
			deleteIdentity: function( $link, type, value, nonce ) {

				$.confirm( {
					backgroundDismiss: false,
					escapeKey: true,
					animationBounce: 1,
					type: 'orange',
					boxWidth: '450px',
					icon: '"></i><img src="' + wp_mail_smtp_pro.plugin_url + '/assets/images/font-awesome/exclamation-circle-solid-orange.svg" style="width: 40px; height: 40px;" alt="' + wp_mail_smtp_pro.icon + '"><i class="',
					title: false,
					content: wp_mail_smtp_pro['ses_text_' + type + '_delete'],
					buttons: {
						confirm: {
							text: wp_mail_smtp_pro.ses_text_yes,
							btnClass: 'btn-confirm',
							keys: [ 'enter' ],
							action: function() {
								app.amazonses.deleteIdentityAction( $link, type, value, nonce );
							}
						},
						cancel: {
							text: wp_mail_smtp_pro.ses_text_cancel,
							btnClass: 'btn-cancel',
						}
					}
				} );
			},

			/**
			 * The identity delete action.
			 * Verify passed data and process an AJAX request.
			 *
			 * @since 2.4.0
			 *
			 * @param {object} $link jQuery object of the link that was clicked.
			 * @param {string} type  The type of the identity ("email" or "domain").
			 * @param {string} value The actual email address or domain name.
			 * @param {string} nonce The WP nonce for security.
			 */
			deleteIdentityAction: function( $link, type, value, nonce ) {

				if ( value.length && nonce.length ) {

					// Send ajax request.
					$.ajax( {
						url: ajaxurl,
						type: 'POST',
						dataType: 'json',
						data: {
							'action': 'wp_mail_smtp_pro_providers_ajax',
							'task': 'identity_delete',
							'connection_id': wp_mail_smtp_pro.connection_id,
							'mailer': 'amazonses',
							'type': type,
							'value': value,
							'nonce': nonce,
						},
						beforeSend: function() {
							app.doingAjax = true;
						}
					} )
						.done( function( response ) {
							if ( response.hasOwnProperty( 'success' ) && response.success ) {
								$link.closest( 'tr' ).fadeOut( 'fast', function() {
									this.remove();
								} );
							} else {
								alert( response.data );
							}
						} )
						.fail( function() {
							alert( wp_mail_smtp_pro.ses_text_smth_wrong );
						} )
						.always( function() {
							app.doingAjax = false;
						} );
				}
			},

			/**
			 * Process the click on an Resend link.
			 *
			 * @since 1.5.0
			 * @since 2.4.0 AJAX request changes.
			 *
			 * @param {object} event jQuery event.
			 *
			 * @returns {boolean} Whether email was resent.
			 */
			processEmailResend: function( event ) {

				event.preventDefault();

				var $link = $( event.target ).closest( 'a' );
				var email = $link.data( 'email' );
				var nonce = $link.data( 'nonce' ).toString();

				if ( $link.hasClass( 'disabled' ) ) {
					return false;
				}

				if ( ! __private.isEmailValid( email ) ) {
					alert( wp_mail_smtp_pro.ses_text_smth_wrong );
					return false;
				}

				if ( email.length && nonce.length ) {

					// Send ajax request.
					$.ajax(
						app.amazonses.getIdentityRegistrationRequestData(
							'email',
							email,
							nonce,
							function() {
								$link.addClass( 'disabled' );
								$link.text( wp_mail_smtp_pro.ses_text_sending );
								app.doingAjax = true;
							}
						)
					)
						.done( function( response ) {
							if ( response.hasOwnProperty( 'success' ) && response.success ) {
								$link
									.html( '<span class="dashicons dashicons-yes"></span> ' + wp_mail_smtp_pro.ses_text_sent )
									.fadeOut( 1000, function() {
										$( this ).text( wp_mail_smtp_pro.ses_text_resend );
										$( this ).fadeIn( 'fast' );
									} );
							} else {
								$link
									.html( '<span class="dashicons dashicons-no"></span> ' + wp_mail_smtp_pro.ses_text_resend_failed )
									.addClass( 'error' );
							}
						} )
						.fail( function() {
							alert( wp_mail_smtp_pro.ses_text_smth_wrong );
						} )
						.always( function() {
							$link.removeClass( 'disabled' );
							app.doingAjax = false;
						} );
				}
			},

			/**
			 * Open a modal window and display DKIM DNS records info.
			 *
			 * @since 2.4.0
			 * @since 3.3.0 Switched to popup content loading via AJAX.
			 *
			 * @param {object} event jQuery event.
			 */
			displayDnsRecord: function( event ) {

				event.preventDefault();

				var $link = $( event.target ).closest( 'a' ),
					domain = $link.data( 'domain' ),
					nonce = $link.data( 'nonce' );

				$.alert( {
					backgroundDismiss: true,
					escapeKey: true,
					animationBounce: 1,
					boxWidth: '550px',
					content: function() {
						return app.amazonses.loadDnsRecords( domain, nonce, this );
					},
					buttons: {
						confirm: {
							text: wp_mail_smtp_pro.ses_text_close,
							btnClass: 'btn-confirm',
							keys: [ 'enter' ]
						},
					},
				} );
			},

			/**
			 * Load a DKIM DNS records info to modal window.
			 *
			 * @since 3.3.0
			 *
			 * @param {string} domain The domain.
			 * @param {string} nonce  The WP nonce for security.
			 * @param {object} modal  jquery-confirm object.
			 *
			 * @returns {jqXHR} xhr object for this request.
			 */
			loadDnsRecords: function( domain, nonce, modal ) {

				return $.ajax( {
					url: ajaxurl,
					type: 'POST',
					dataType: 'json',
					data: {
						'action': 'wp_mail_smtp_pro_providers_ajax',
						'task': 'load_dns_records',
						'connection_id': wp_mail_smtp_pro.connection_id,
						'domain': domain,
						'mailer': 'amazonses',
						'nonce': nonce
					},
					beforeSend: function() {
						app.doingAjax = true;
						modal.setTitle( wp_mail_smtp_pro.ses_text_loading );
					}
				} ).done( function( response ) {
					if ( response.hasOwnProperty( 'success' ) && response.success ) {
						modal.setTitle( wp_mail_smtp_pro.ses_text_dns_dkim_title );
						modal.setType( 'blue' );
						modal.setIcon( app.getModalIcon( 'info-circle-blue' ) );
					} else {
						modal.setTitle( '' );
						modal.setType( 'red' );
						modal.setIcon( app.getModalIcon( 'exclamation-circle-regular-red' ) );
					}

					modal.setContent( response.data );
				} )
					.fail( function() {
						modal.setTitle( '' );
						modal.setType( 'red' );
						modal.setIcon( app.getModalIcon( 'exclamation-circle-regular-red' ) );
						modal.setContent( wp_mail_smtp_pro.ses_text_smth_wrong );
					} )
					.always( function() {
						app.doingAjax = false;

						// If modal was closed by click to background, open it after getting response.
						if ( ! modal.isOpen() ) {
							modal.open();
						}
					} );
			},

			/**
			 * Maybe prevent plugin settings save/submit if an AJAX request is being processed.
			 *
			 * @since 2.4.0
			 *
			 * @returns {boolean} False if the plugin settings save/submit should be prevented.
			 */
			maybePreventSettingsSave: function() {

				if ( app.doingAjax === true ) {
					return false;
				}
			},

			/**
			 * Process the record code copy.
			 *
			 * @param {object} event jQuery event.
			 */
			processTxtCodeCopy: function( event ) {

				event.preventDefault();

				var target = $( this ).siblings( 'input' );

				target.select();
				document.execCommand( 'Copy' );

				wp.a11y.speak( wp_mail_smtp_pro.a11y.record_copied );

				var $buttonIcon = $( this ).find( '.dashicons' );

				$buttonIcon
					.removeClass( 'dashicons-admin-page' )
					.addClass( 'wp-mail-smtp-dashicons-yes-alt-green' )
					.fadeOut( 1000, 'swing', function() {
						$buttonIcon
							.removeClass( 'wp-mail-smtp-dashicons-yes-alt-green' )
							.addClass( 'dashicons-admin-page' )
							.fadeIn( 200 );
					} );
			}
		},

		/**
		 * Gmail specific methods.
		 *
		 * @since 3.11.0
		 *
		 * @type {object}
		 */
		gmail: {

			/**
			 * Process all Gmail actions/events.
			 *
			 * @since 3.11.0
			 */
			bindActions: function() {

				$( document ).on( 'change', '#wp-mail-smtp-setting-gmail-one_click_setup_enabled', this.processOneClickSetupToggling );
			},

			/**
			 * Switch between one-click and custom app setup.
			 *
			 * @since 3.11.0
			 */
			processOneClickSetupToggling: function() {

				var $oneClickSetup = $( '.wp-mail-smtp-mailer-option__group--gmail-one_click_setup' ),
					$customSetup = $( '.wp-mail-smtp-mailer-option__group--gmail-custom' );

				if ( $( this ).is( ':checked' ) ) {
					$oneClickSetup.show();
					$customSetup.hide();
				} else {
					$oneClickSetup.hide();
					$customSetup.show();
				}
			},
		},

		/**
		 * Outlook specific methods.
		 *
		 * @since 4.3.0
		 *
		 * @type {object}
		 */
		outlook: {

			/**
			 * Process all Outlook actions/events.
			 *
			 * @since 4.3.0
			 */
			bindActions: function() {

				$( document ).on( 'change', '#wp-mail-smtp-setting-outlook-one_click_setup_enabled', this.processOneClickSetupToggling );
			},

			/**
			 * Switch between one-click and custom app setup.
			 *
			 * @since 4.3.0
			 */
			processOneClickSetupToggling: function() {

				var $oneClickSetup = $( '.wp-mail-smtp-mailer-option__group--outlook-one_click_setup' ),
					$customSetup = $( '.wp-mail-smtp-mailer-option__group--outlook-custom' );

				if ( $( this ).is( ':checked' ) ) {
					$oneClickSetup.show();
					$customSetup.hide();
				} else {
					$oneClickSetup.hide();
					$customSetup.show();
				}
			},
		},

		/**
		 * Webhooks specific methods.
		 *
		 * @since 3.3.0
		 *
		 * @type {object}
		 */
		webhooks: {

			/**
			 * Register all webhooks events.
			 *
			 * @since 3.3.0
			 */
			bindActions: function() {

				$( document ).on( 'click', '.js-wp-mail-smtp-webhooks-subscribe', this.subscribe );
				$( document ).on( 'click', '.js-wp-mail-smtp-webhooks-unsubscribe', this.unsubscribe );
			},

			/**
			 * Create subscription.
			 *
			 * @since 3.3.0
			 *
			 * @param {object} event jQuery event.
			 */
			subscribe: function( event ) {

				event.preventDefault();

				var $self = $( this );

				$self.addClass( 'wp-mail-smtp-loading-spin' );

				$.ajax( {
					url: ajaxurl,
					type: 'POST',
					dataType: 'json',
					data: {
						action: 'wp_mail_smtp_pro_webhooks_subscribe',
						nonce: wp_mail_smtp_pro.nonce,
					},
					beforeSend: function() {
						app.doingAjax = true;
					}
				} )
					.done( function( response ) {
						var message = response.data,
							icon = 'check-circle-solid-green',
							type = 'green',
							callback = function() {
								location.reload();
								return false;
							};

						if ( ! response.success ) {
							icon = 'exclamation-circle-regular-red';
							type = 'red';
						}

						app.displayModal( message, icon, type, callback );
					} )
					.fail( function() {
						app.displayModal( wp_mail_smtp_pro.error_occurred, 'exclamation-circle-regular-red', 'red' );
					} )
					.always( function() {
						app.doingAjax = false;
						$self.removeClass( 'wp-mail-smtp-loading-spin' );
					} );
			},

			/**
			 * Remove subscription.
			 *
			 * @since 3.3.0
			 *
			 * @param {object} event jQuery event.
			 */
			unsubscribe: function( event ) {

				event.preventDefault();

				var $self = $( this );

				$self.addClass( 'wp-mail-smtp-loading-spin' );

				$.ajax( {
					url: ajaxurl,
					type: 'POST',
					dataType: 'json',
					data: {
						action: 'wp_mail_smtp_pro_webhooks_unsubscribe',
						nonce: wp_mail_smtp_pro.nonce,
					},
					beforeSend: function() {
						app.doingAjax = true;
					}
				} )
					.done( function( response ) {
						var message = response.data,
							icon = 'check-circle-solid-green',
							type = 'green',
							callback = function() {
								location.reload();
								return false;
							};

						if ( ! response.success ) {
							icon = 'exclamation-circle-regular-red';
							type = 'red';
						}

						app.displayModal( message, icon, type, callback );
					} )
					.fail( function() {
						app.displayModal( wp_mail_smtp_pro.error_occurred, 'exclamation-circle-regular-red', 'red' );
					} )
					.always( function() {
						app.doingAjax = false;
						$self.removeClass( 'wp-mail-smtp-loading-spin' );
					} );
			}
		},

		/**
		 * Multisite specific methods.
		 *
		 * @since 2.6.0
		 *
		 * @type {object}
		 */
		multisite: {

			/**
			 * Register all multisite events.
			 *
			 * @since 2.6.0
			 */
			bindActions: function() {
				$( document ).on( 'click', '.js-wp-mail-smtp-clear-network-wide-error-notices', this.clearErrorMessages );
			},

			/**
			 * AJAX call to clear the error notices.
			 *
			 * @since 2.6.0
			 *
			 * @param {object} event The jQuery event object.
			 *
			 * @returns {boolean} If additional processing was skipped.
			 */
			clearErrorMessages: function( event ) {
				event.preventDefault();

				if ( app.doingAjax ) {
					return false;
				}

				$.ajax( {
					url: ajaxurl,
					type: 'POST',
					dataType: 'json',
					data: {
						action: 'wp_mail_smtp_pro_multisite_clear_error_notices',
						_ajax_nonce: wp_mail_smtp_pro.nonce
					},
					beforeSend: function() {
						app.doingAjax = true;
					}
				} )
					.done( function( response ) {
						if ( response.success ) {
							window.location.reload();
							return false;
						}
					} )
					.always( function() {
						app.doingAjax = false;
					} );
			}
		},

		/**
		 * Additional Connections specific methods.
		 *
		 * @since 3.7.0
		 *
		 * @type {object}
		 */
		additionalConnections: {

			/**
			 * Register all events.
			 *
			 * @since 3.7.0
			 */
			bindActions: function() {

				$( document ).on( 'click', '.js-wp-mail-smtp-delete-additional-connection', this.processConnectionDelete );
				$( document ).on( 'click', '.js-wp-mail-smtp-switch-additional-connection-with-primary', this.processConnectionSwitchWithPrimary );
			},

			/**
			 * Process the click on delete connection link.
			 *
			 * @since 3.7.0
			 *
			 * @param {object} event jQuery event.
			 */
			processConnectionDelete: function( event ) {

				event.preventDefault();

				var $self = $( this ),
					relation = $self.data( 'relation' ),
					content = wp_mail_smtp_pro.text_delete_connection;

				if ( relation === 'backup' ) {
					content = wp_mail_smtp_pro.text_delete_backup_connection;
				} else if ( relation === 'routing' ) {
					content = wp_mail_smtp_pro.text_delete_smart_routing_connection;
				}

				$.confirm( {
					backgroundDismiss: false,
					escapeKey: true,
					animationBounce: 1,
					type: relation === 'none' ? 'orange' : 'red',
					icon: app.getModalIcon( 'exclamation-circle-solid-' + ( relation === 'none' ? 'orange' : 'red' ) ),
					title: wp_mail_smtp_pro.text_heads_up_title,
					content: content,
					buttons: {
						confirm: {
							text: wp_mail_smtp_pro.text_yes_delete,
							btnClass: 'btn-confirm',
							keys: [ 'enter' ],
							action: function() {
								window.location = $self.attr( 'href' );
							}
						},
						cancel: {
							text: wp_mail_smtp_pro.text_cancel,
							btnClass: 'btn-cancel',
						}
					}
				} );
			},

			/**
			 * Process the click on switch with primary connection link.
			 *
			 * @since 3.10.0
			 *
			 * @param {object} event jQuery event.
			 */
			processConnectionSwitchWithPrimary: function( event ) {

				event.preventDefault();

				var $self = $( this );

				$.confirm( {
					backgroundDismiss: false,
					escapeKey: true,
					animationBounce: 1,
					type: 'orange',
					icon: app.getModalIcon( 'exclamation-circle-solid-orange' ),
					title: wp_mail_smtp_pro.text_heads_up_title,
					content: wp_mail_smtp_pro.text_switch_witch_primary_connection,
					buttons: {
						confirm: {
							text: wp_mail_smtp_pro.text_yes,
							btnClass: 'btn-confirm',
							keys: [ 'enter' ],
							action: function() {
								window.location = $self.attr( 'href' );
							}
						},
						cancel: {
							text: wp_mail_smtp_pro.text_cancel,
							btnClass: 'btn-cancel',
						}
					}
				} );
			}
		},

		/**
		 * Misc Settings specific methods.
		 *
		 * @since 4.5.0
		 *
		 * @type {object}
		 */
		miscSettings: {

			/**
			 * Process all Misc Settings actions/events.
			 *
			 * @since 4.5.0
			 */
			bindActions: function() {

				var $doNotSendToggle = $( '#wp-mail-smtp-setting-do_not_send' );
				var $logBlockedEmailsContainer = $( '#wp-mail-smtp-setting-log_blocked_emails' ).closest( 'div' );

				// Initial visibility
				if ( ! $doNotSendToggle.is( ':checked' ) ) {
					$logBlockedEmailsContainer.hide();
				}

				// Toggle visibility on change
				$doNotSendToggle.on( 'change', function() {
					if ( $( this ).is( ':checked' ) ) {
						$logBlockedEmailsContainer.show();
					} else {
						$logBlockedEmailsContainer.hide();
					}
				} );
			}
		},

		/**
		 * WhatsApp Alerts specific methods.
		 *
		 * @since 4.5.0
		 *
		 * @type {object}
		 */
		whatsappAlerts: {

			/**
			 * Register all WhatsApp alerts events.
			 *
			 * @since 4.5.0
			 */
			bindActions: function() {

				$( '.wp-mail-smtp-tab-alerts' ).on( 'click', '.wp-mail-smtp-whatsapp-recheck-status', this.recheckStatus );
			},

			/**
			 * Recheck template status.
			 *
			 * @since 4.5.0
			 *
			 * @param {Event} e Event object.
			 */
			recheckStatus: function( e ) {
				e.preventDefault();

				var $button = $( this ),
					connectionId = $button.data( 'connection-id' ),
					$statusField = $button.closest( '.wp-mail-smtp-setting-field' );

				// Prevent multiple clicks.
				if ( $button.prop( 'disabled' ) ) {
					return;
				}

				// Disable button, add loading class, and show loading text.
				$button.prop( 'disabled', true ).addClass( 'loading' );
				$button.find( 'span' ).text( wp_mail_smtp_pro.whatsapp_text_checking );

				// Send AJAX request.
				$.post(
					ajaxurl,
					{
						action: 'wp_mail_smtp_whatsapp_recheck_status',
						nonce: wp_mail_smtp_pro.nonce,
						connection_id: connectionId // eslint-disable-line camelcase
					}
				).done( function( response ) {
					if ( response.success ) {
						$statusField.html( response.data.html );
					} else {
						app.displayModal(
							response.data.message || wp_mail_smtp_pro.whatsapp_text_check_error,
							'exclamation-circle-regular-red',
							'red'
						);

						// Reset button.
						$button.prop( 'disabled', false ).removeClass( 'loading' );
						$button.find( 'span' ).text( wp_mail_smtp_pro.whatsapp_text_recheck );
					}
				} ).fail( function() {
					app.displayModal(
						wp_mail_smtp_pro.whatsapp_text_check_error,
						'exclamation-circle-regular-red',
						'red'
					);

					// Reset button.
					$button.prop( 'disabled', false ).removeClass( 'loading' );
					$button.find( 'span' ).text( wp_mail_smtp_pro.whatsapp_text_recheck );
				} );
			}
		},

		/**
		 * Display the modal with provided text and icon.
		 *
		 * @since 3.3.0
		 *
		 * @param {string} message The message to be displayed in the modal.
		 * @param {string} icon    The icon name from /assets/images/font-awesome/ to be used in modal.
		 * @param {string} type    The type of the message (red, green, orange, blue, purple, dark).
		 * @param {Function} actionCallback The action callback function.
		 */
		displayModal: function( message, icon, type, actionCallback ) {

			type = type || 'default';
			actionCallback = actionCallback || function() {};

			$.alert( {
				backgroundDismiss: true,
				escapeKey: true,
				animationBounce: 1,
				type: type,
				title: false,
				icon: icon ? app.getModalIcon( icon ) : '',
				content: message,
				buttons: {
					confirm: {
						text: wp_mail_smtp_pro.ok,
						btnClass: 'btn-confirm',
						keys: [ 'enter' ],
						action: actionCallback
					}
				},
				onClose: actionCallback
			} );
		},

		/**
		 * Returns prepared modal icon.
		 *
		 * @since 3.3.0
		 *
		 * @param {string} icon The icon name from /assets/images/font-awesome/ to be used in modal.
		 *
		 * @returns {string} Modal icon HTML.
		 */
		getModalIcon: function( icon ) {

			return '"></i><img src="' + wp_mail_smtp_pro.plugin_url + '/assets/images/font-awesome/' + icon + '.svg" style="width: 40px; height: 40px;" alt="' + wp_mail_smtp_pro.icon + '"><i class="';
		},
	};

	// Provide access to public functions/properties.
	return app;
}( document, window, jQuery ) );

// Initialize.
WPMailSMTP.Admin.Settings.Pro.init();
