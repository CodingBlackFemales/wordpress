/* global wp_mail_smtp_product_events */
'use strict';

var WPMailSMTP = window.WPMailSMTP || {};

/**
 * Product events sent from the browser: page views, clicks on tagged controls and changes of settings.
 *
 * @since 4.11.0
 */
WPMailSMTP.ProductEvents = WPMailSMTP.ProductEvents || ( function( document, window ) {

	/**
	 * Events waiting to be sent.
	 *
	 * @since 4.11.0
	 *
	 * @type {Array}
	 */
	var queue = [];

	/**
	 * Containers whose tagged controls are reported. The license gate modal is mounted on the body.
	 *
	 * @since 4.11.0
	 *
	 * @type {string}
	 */
	var rootSelector = '#wp-mail-smtp, #wp-mail-smtp-flyout, .wp-mail-smtp-footer-promotion, .wpms-license-key-card, .wpms-license-key-field';

	/**
	 * Click properties of the control that opened each confirm modal.
	 *
	 * @since 4.11.0
	 *
	 * @type {WeakMap}
	 */
	var modalOpeners = new WeakMap();

	/**
	 * The last tagged click, waiting for the confirm modal it may open.
	 *
	 * @since 4.11.0
	 *
	 * @type {object|null}
	 */
	var pendingOpener = null;

	/**
	 * Confirm modals whose confirm was already queued: a modal counts once, however many
	 * times its confirm is clicked or arrives as both a jQuery-triggered and a native click.
	 *
	 * @since 4.11.0
	 *
	 * @type {WeakSet}
	 */
	var confirmedModals = new WeakSet();

	/**
	 * Wrap a callback so an error inside it never reaches the console or the page.
	 *
	 * @since 4.11.0
	 *
	 * @param {Function} callback Callback to run.
	 *
	 * @returns {Function} The wrapped callback.
	 */
	const silent = ( callback ) => ( ...args ) => {
		try {
			return callback( ...args );
		} catch ( error ) {
			return undefined;
		}
	};

	/**
	 * The `data-prop-*` names that are sent. Other `data-prop-*` attributes are ignored, so a
	 * value that holds user data is never reported by adding one.
	 *
	 * @since 4.11.0
	 *
	 * @type {string[]}
	 */
	var allowedProperties = [ 'mailer', 'snippet_id', 'plugin', 'channel', 'feature', 'connection', 'doc', 'network' ];

	/**
	 * Whether the element sits under a license gate's veil, where the gate swallows every interaction.
	 *
	 * @since 4.11.0
	 *
	 * @param {Element} element Element to check.
	 *
	 * @returns {boolean} True when the interaction never reaches the control.
	 */
	var isGated = ( element ) => !! element.closest( '.wpms-license-gate' ) && ! element.closest( '.wpms-license-gate__exempt' );

	/**
	 * The value of an attribute on the element or its nearest ancestor that carries it.
	 *
	 * @since 4.11.0
	 *
	 * @param {Element} element   Element to start from.
	 * @param {string}  attribute Attribute name.
	 *
	 * @returns {string} The value, or empty when no ancestor carries one.
	 */
	var closestValue = ( element, attribute ) => element.closest( '[' + attribute + ']' )?.getAttribute( attribute ) ?? '';

	/**
	 * How the control works: loads a page here, loads one elsewhere, or acts on this page.
	 *
	 * @since 4.11.0
	 *
	 * @param {Element} control Clicked control.
	 *
	 * @returns {string} link, external_link or trigger.
	 */
	var getControlType = ( control ) => {
		const href = control.getAttribute( 'href' ) || '#';

		if ( control.tagName !== 'A' || /^(#|javascript:)/.test( href ) ) {
			return 'trigger';
		}

		return control.host === window.location.host ? 'link' : 'external_link';
	};

	/**
	 * The control's action. An expand control reports the direction its toggle is about to move in.
	 *
	 * @since 4.11.0
	 *
	 * @param {Element} control Clicked control.
	 *
	 * @returns {string} Action id.
	 */
	var getAction = ( control ) => {
		const action = control.dataset.control;

		const toggle = control.querySelector( '[aria-expanded]' ) || control;

		if ( action.startsWith( 'expand_' ) && toggle.getAttribute( 'aria-expanded' ) === 'true' ) {
			return action.replace( 'expand_', 'collapse_' );
		}

		return action;
	};

	/**
	 * An attribute value as the type it stands for.
	 *
	 * @since 4.11.0
	 *
	 * @param {string} value Attribute value.
	 *
	 * @returns {number|boolean|string} An int for digits, a bool for true and false, else the string.
	 */
	var getTypedValue = ( value ) => {
		if ( /^\d+$/.test( value ) ) {
			return parseInt( value, 10 );
		}

		if ( value === 'true' || value === 'false' ) {
			return value === 'true';
		}

		return value;
	};

	/**
	 * The `data-prop-*` values on the control and its ancestors, nearest first.
	 *
	 * @since 4.11.0
	 *
	 * @param {Element} control Clicked control.
	 *
	 * @returns {object} Properties: digits as ints, true and false as bools, the rest as strings.
	 */
	var getExtraProperties = ( control ) => {
		const properties = {};

		for ( let element = control; element; element = element.parentElement ) {
			Array.from( element.attributes )
				.filter( ( attribute ) => attribute.name.startsWith( 'data-prop-' ) )
				.forEach( ( attribute ) => {
					const name = attribute.name.slice( 10 ).replace( /-/g, '_' );

					if ( allowedProperties.includes( name ) && ! ( name in properties ) ) {
						properties[ name ] = getTypedValue( attribute.value );
					}
				} );

		}

		return properties;
	};

	/**
	 * The action of a bulk "Apply" button: the id the page maps the selected bulk action to.
	 *
	 * @since 4.11.0
	 *
	 * @param {Element} button Clicked button.
	 *
	 * @returns {string} Action id, or empty when the selected action has none.
	 */
	var getBulkAction = ( button ) => {
		const select = button.closest( '.bulkactions' ).querySelector( 'select' );

		return wp_mail_smtp_product_events.bulk_controls[ select.value ] || '';
	};

	/**
	 * Controls inside the roots that are never reported when changed.
	 *
	 * @since 4.11.0
	 *
	 * @type {string}
	 */
	var excludedFieldSelector = '.wpms-license-key-field, .wpms-license-key-card';

	/**
	 * Input types reported as `text`: the ones where a person types the value.
	 *
	 * @since 4.11.0
	 *
	 * @type {string[]}
	 */
	var textInputTypes = [ 'text', 'email', 'password', 'number', 'url', 'tel', 'search' ];

	/**
	 * The setting a control changes: its `data-field`, else its `name` without the `wp-mail-smtp[` prefix,
	 * keys joined with dots and list and rule positions dropped (`wp-mail-smtp[logs][enabled]` is `logs.enabled`).
	 *
	 * @since 4.11.0
	 *
	 * @param {Element} control Form control.
	 *
	 * @returns {string} Setting key, or empty when the control is not a setting.
	 */
	var getFieldKey = ( control ) => {
		if ( control.dataset.field ) {
			return control.dataset.field;
		}

		const match = ( control.getAttribute( 'name' ) || '' ).match( /^wp-mail-smtp\[(.+)]$/ );

		if ( ! match ) {
			return '';
		}

		return match[ 1 ].split( '][' ).filter( ( key ) => ! /^(route-|group-|rule-)?\d+$/.test( key ) ).join( '.' );
	};

	/**
	 * How the control is operated.
	 *
	 * @since 4.11.0
	 *
	 * @param {Element} control Form control.
	 *
	 * @returns {string} toggle, checkbox, radio, select or text, or empty for any other control.
	 */
	var getFieldType = ( control ) => {
		if ( control.tagName === 'SELECT' ) {
			return 'select';
		}

		if ( control.tagName === 'TEXTAREA' || textInputTypes.includes( control.type ) ) {
			return 'text';
		}

		if ( control.type === 'checkbox' ) {
			return control.closest( '.wp-mail-smtp-toggle' ) ? 'toggle' : 'checkbox';
		}

		return control.type === 'radio' ? 'radio' : '';
	};

	/**
	 * The value a changed control reports: on or off for toggles and checkboxes, the chosen option
	 * for radios and selects whose options are a fixed list, and nothing for anything else, so
	 * typed text and user data are never sent.
	 *
	 * @since 4.11.0
	 *
	 * @param {Element} control Form control.
	 * @param {string}  type    Field type.
	 * @param {string}  key     Setting key.
	 *
	 * @returns {boolean|string|undefined} The value, or undefined when none is reported.
	 */
	var getFieldValue = ( control, type, key ) => {
		if ( type === 'toggle' || type === 'checkbox' ) {
			return control.checked;
		}

		const isFixedList = ( type === 'radio' || type === 'select' ) && ! control.multiple &&
			wp_mail_smtp_product_events.fixed_value_fields.includes( key );

		return isFixedList ? control.value : undefined;
	};

	/**
	 * Public functions and properties.
	 *
	 * @since 4.11.0
	 *
	 * @type {object}
	 */
	var app = {

		/**
		 * Queue the page view and start listening for clicks and the page being hidden.
		 *
		 * @since 4.11.0
		 */
		init: silent( () => {

			app.track( 'page_viewed', wp_mail_smtp_product_events.properties );

			document.addEventListener( 'click', silent( app.trackClick ), true );
			document.addEventListener( 'change', silent( app.trackFieldChange ), true );
			document.addEventListener( 'keydown', silent( app.trackLicenseKeyEnter ), true );

			// jquery-confirm runs a button bound to Enter with a jQuery-triggered click.
			if ( window.jQuery ) {
				window.jQuery( document ).on( 'click', '.jconfirm .btn-confirm', silent( ( event ) => app.trackConfirm( event.currentTarget ) ) );
			}

			new MutationObserver( silent( app.linkAddedModals ) ).observe( document.body, { childList: true } );
			window.addEventListener( 'pagehide', silent( app.flush ) );
			document.addEventListener( 'visibilitychange', silent( () => {
				if ( document.visibilityState === 'hidden' ) {
					app.flush();
				}
			} ) );
		} ),

		/**
		 * Queue an event, tagged with the current page and tab, and the page's plugin and feature when it has them.
		 *
		 * @since 4.11.0
		 *
		 * @param {string} name       Event name.
		 * @param {object} properties Event properties.
		 */
		track: silent( ( name, properties ) => {

			const merged = Object.assign(
				{
					page: wp_mail_smtp_product_events.page,
					tab: wp_mail_smtp_product_events.tab,
				},
				wp_mail_smtp_product_events.plugin ? { plugin: wp_mail_smtp_product_events.plugin } : {},
				wp_mail_smtp_product_events.feature ? { feature: wp_mail_smtp_product_events.feature } : {},
				properties
			);

			// Pages without tabs and controls the page already places carry no tab or section.
			[ 'tab', 'section', 'sub_section' ].forEach( ( key ) => {
				if ( merged[ key ] === '' ) {
					delete merged[ key ];
				}
			} );

			queue.push( { event_name: name, properties: merged } );
		} ),

		/**
		 * Queue a click on a tagged control. Clicks only queue: a click that navigates away
		 * is sent with the rest when the page hides.
		 *
		 * @since 4.11.0
		 *
		 * @param {Event} event Click event.
		 */
		trackClick: function( event ) {

			if ( ! ( event.target instanceof Element ) ) {
				return;
			}

			const confirmButton = event.target.closest( '.jconfirm .btn-confirm' );

			if ( confirmButton ) {
				app.trackConfirm( confirmButton );

				return;
			}

			const bulkButton = event.target.closest( '.bulkactions .button.action' );

			// Core clicks the top Apply for the bottom one, so only the person's own click counts.
			if ( bulkButton && ! event.isTrusted ) {
				return;
			}

			if ( bulkButton ) {
				app.trackControl( bulkButton, getBulkAction( bulkButton ) );

				return;
			}

			app.trackControl( event.target.closest( '[data-control]' ) );
		},

		/**
		 * Queue a change of a setting inside the plugin's pages. Text fields change when they lose
		 * focus. Only the setting and how it was changed are sent, plus the value of toggles,
		 * checkboxes and fixed lists.
		 *
		 * @since 4.11.0
		 *
		 * @param {Event} event Change event.
		 */
		trackFieldChange: function( event ) {

			const control = event.target;

			if ( ! ( control instanceof Element ) || ! control.closest( rootSelector ) || control.closest( excludedFieldSelector ) || isGated( control ) ) {
				return;
			}

			const key = getFieldKey( control );
			const type = getFieldType( control );

			if ( ! key || ! type ) {
				return;
			}

			const value = getFieldValue( control, type, key );
			const properties = getExtraProperties( control );
			const mailer = properties.mailer;
			const field = mailer && key.startsWith( mailer + '.' ) ? key.slice( mailer.length + 1 ) : key;
			const subSection = closestValue( control, 'data-sub-section' );

			// A row named after its own field adds nothing to `field`.
			const rowName = subSection === field ? '' : subSection;

			app.track(
				'field_changed',
				Object.assign(
					properties,
					{
						section: closestValue( control, 'data-section' ),
						sub_section: rowName,
						field,
						field_type: type,
					},
					value === undefined ? {} : { value }
				)
			);
		},

		/**
		 * Queue the confirm of a modal opened by a tagged control, as that control's click plus `confirmed`.
		 *
		 * @since 4.11.0
		 *
		 * @param {Element} button Confirm button.
		 */
		trackConfirm: function( button ) {

			const modal = button.closest( '.jconfirm' );
			const properties = modalOpeners.get( modal );

			if ( confirmedModals.has( modal ) ) {
				return;
			}

			if ( properties && modal.querySelector( '.btn-cancel' ) ) {
				confirmedModals.add( modal );
				app.track( 'control_clicked', Object.assign( {}, properties, { control_type: 'trigger', confirmed: true } ) );
			}
		},

		/**
		 * Remember a tagged click, so the confirm modal it opens is linked to it.
		 *
		 * @since 4.11.0
		 *
		 * @param {object} properties Click properties of the opener.
		 */
		linkModals: function( properties ) {

			pendingOpener = { properties, time: Date.now() };
		},

		/**
		 * Link a modal added to the page to the tagged click just before it. jquery-confirm
		 * adds its dialog a tick after the click, so this waits for the node instead.
		 *
		 * @since 4.11.0
		 *
		 * @param {MutationRecord[]} mutations Body child changes.
		 */
		linkAddedModals: function( mutations ) {

			if ( ! pendingOpener || Date.now() - pendingOpener.time > 1000 ) {
				return;
			}

			mutations.forEach( ( mutation ) => {
				mutation.addedNodes.forEach( ( node ) => {
					if ( pendingOpener && node instanceof Element && node.matches( '.jconfirm' ) ) {
						modalOpeners.set( node, pendingOpener.properties );
						pendingOpener = null;
					}
				} );
			} );
		},

		/**
		 * Queue a license key verify started with Enter, which clicks Verify without a native click.
		 *
		 * @since 4.11.0
		 *
		 * @param {KeyboardEvent} event Keydown event.
		 */
		trackLicenseKeyEnter: function( event ) {

			if ( event.key !== 'Enter' || ! ( event.target instanceof Element ) || ! event.target.matches( '.js-wp-mail-smtp-license-key' ) ) {
				return;
			}

			app.trackControl( event.target.closest( '.wpms-license-key-field' ).querySelector( '[data-control="activate_license"]' ) );
		},

		/**
		 * Queue a click on a tagged control inside the plugin's pages.
		 *
		 * @since 4.11.0
		 *
		 * @param {Element|null} control  Tagged control, or null.
		 * @param {string}       [action] Action id, when not read from the control's `data-control`.
		 */
		trackControl: function( control, action ) {

			if ( ! control || ! control.closest( rootSelector ) || isGated( control ) ) {
				pendingOpener = null;

				return;
			}

			const properties = Object.assign(
				getExtraProperties( control ),
				{
					section: closestValue( control, 'data-section' ),
					sub_section: closestValue( control, 'data-sub-section' ),
					action: action === undefined ? getAction( control ) : action,
					control_type: getControlType( control ),
				}
			);

			if ( ! properties.action ) {
				return;
			}

			app.track( 'control_clicked', properties );
			app.linkModals( properties );
		},

		/**
		 * Send every queued event in one request, when the Product API client is on the page.
		 *
		 * @since 4.11.0
		 */
		flush: function() {

			if ( ! queue.length || typeof window.wp_mail_smtp_log !== 'function' ) {
				return;
			}

			window.wp_mail_smtp_log( queue.splice( 0 ) );
		},
	};

	return app;

}( document, window ) );

WPMailSMTP.ProductEvents.init();
