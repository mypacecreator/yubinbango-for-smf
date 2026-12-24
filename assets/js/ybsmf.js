/**
 * YubinBango for Snow Monkey Forms.
 *
 * Fills in the prefecture, city and town fields of a Snow Monkey Forms form
 * when a 7-digit postal code is entered. Fields are specified by CSS classes:
 * ybsmf-postal, ybsmf-region, ybsmf-locality, ybsmf-street.
 *
 * Snow Monkey Forms re-renders its controls, so events are delegated to the
 * document instead of being bound to the inputs.
 */
( function () {
	'use strict';

	var config = window.ybsmfConfig || {};
	var strings = config.strings || {};

	// Class names are kept in one place so they are easy to adjust.
	var CLASSES = {
		postal: 'ybsmf-postal',
		regionId: 'ybsmf-region-id',
		region: 'ybsmf-region',
		locality: 'ybsmf-locality',
		street: 'ybsmf-street',
		extended: 'ybsmf-extended',
		message: 'ybsmf-message',
	};

	var PREFECTURES = [
		'',
		'北海道', '青森県', '岩手県', '宮城県', '秋田県', '山形県', '福島県',
		'茨城県', '栃木県', '群馬県', '埼玉県', '千葉県', '東京都', '神奈川県',
		'新潟県', '富山県', '石川県', '福井県', '山梨県', '長野県', '岐阜県',
		'静岡県', '愛知県', '三重県', '滋賀県', '京都府', '大阪府', '兵庫県',
		'奈良県', '和歌山県', '鳥取県', '島根県', '岡山県', '広島県', '山口県',
		'徳島県', '香川県', '愛媛県', '高知県', '福岡県', '佐賀県', '長崎県',
		'熊本県', '大分県', '宮崎県', '鹿児島県', '沖縄県',
	];

	var cache = {}; // prefix => Promise of data object.
	var state = new WeakMap(); // postal input => { searched, token, filled }.

	/**
	 * Convert full-width digits to half-width and keep digits only.
	 *
	 * @param {string} value Raw input.
	 * @return {string} Digits only.
	 */
	function normalize( value ) {
		return String( value )
			.replace( /[０-９]/g, function ( c ) {
				return String.fromCharCode( c.charCodeAt( 0 ) - 0xfee0 );
			} )
			.replace( /\D/g, '' );
	}

	/**
	 * Remove non-address words from the town name.
	 *
	 * @param {string} street Town name from the data.
	 * @return {string} Cleaned town name.
	 */
	function cleanStreet( street ) {
		var result = String( street || '' );
		if ( result.indexOf( '以下に掲載がない場合' ) !== -1 ) {
			return '';
		}
		result = result.replace( /[（(]?[^（()）]*の次に番地がくる場合[）)]?/g, '' );
		if ( config.stripNotes !== false ) {
			result = result.replace( /[（(][^）)]*[）)]/g, '' );
		}
		return result.trim();
	}

	/**
	 * Whether a URL is on the current origin.
	 *
	 * Credentials are sent only to the same origin so that sites behind Basic
	 * authentication can load the bundled data, while external data sources
	 * never receive them.
	 *
	 * @param {string} url URL.
	 * @return {boolean} True when same origin.
	 */
	function isSameOrigin( url ) {
		try {
			return new URL( url, window.location.href ).origin === window.location.origin;
		} catch ( e ) {
			return false;
		}
	}

	/**
	 * Load the data for the first 3 digits of a postal code.
	 *
	 * @param {string} prefix First 3 digits.
	 * @return {Promise<Object>} Data keyed by 7-digit postal code.
	 */
	function loadData( prefix ) {
		if ( ! cache[ prefix ] ) {
			var url = config.dataUrl + prefix + '.json' +
				( config.dataVersion ? '?ver=' + encodeURIComponent( config.dataVersion ) : '' );
			cache[ prefix ] = window
				.fetch( url, { credentials: isSameOrigin( url ) ? 'same-origin' : 'omit' } )
				.then( function ( response ) {
					if ( 404 === response.status ) {
						return {}; // No data file for this prefix: no such postal code.
					}
					if ( ! response.ok ) {
						throw new Error( 'HTTP ' + response.status );
					}
					return response.json();
				} )
				.catch( function ( error ) {
					delete cache[ prefix ];
					throw error;
				} );
		}
		return cache[ prefix ];
	}

	/**
	 * Resolve the control for an element carrying a class. The class may be on
	 * the control itself or on a wrapper element.
	 *
	 * @param {HTMLElement} el Element with the class.
	 * @return {HTMLElement|null} Control.
	 */
	function resolveControl( el ) {
		if ( /^(INPUT|SELECT|TEXTAREA)$/.test( el.tagName ) ) {
			return el;
		}
		return el.querySelector( 'input, select, textarea' );
	}

	/**
	 * Show a message next to the postal code field.
	 *
	 * @param {HTMLElement} postal  Postal code input.
	 * @param {string}      text    Message. Empty to clear.
	 * @param {boolean}     isError Whether it is an error.
	 */
	function showMessage( postal, text, isError ) {
		var host = postal.closest( '.smf-item__controls' ) || postal.parentNode;
		var box = host.querySelector( '.' + CLASSES.message );
		if ( ! text ) {
			if ( box ) {
				box.textContent = '';
			}
			return;
		}
		if ( ! box ) {
			box = document.createElement( 'p' );
			box.className = CLASSES.message;
			box.setAttribute( 'role', 'status' );
			box.setAttribute( 'aria-live', 'polite' );
			host.appendChild( box );
		}
		box.classList.toggle( CLASSES.message + '--error', !! isError );
		box.textContent = text;
	}

	/**
	 * Set a value and notify Snow Monkey Forms and other listeners.
	 *
	 * @param {HTMLElement} field Field.
	 * @param {string}      value New value.
	 */
	function setValue( field, value ) {
		field.value = value;
		field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	/**
	 * Select the option matching a prefecture, by value (code or name) or label.
	 *
	 * @param {HTMLSelectElement} select Select element.
	 * @param {string}            code   Prefecture code ("13").
	 * @param {string}            name   Prefecture name.
	 * @return {string|null} Option value, or null when nothing matches.
	 */
	function findOptionValue( select, code, name ) {
		var plain = String( parseInt( code, 10 ) );
		var padded = plain.length < 2 ? '0' + plain : plain;
		var options = select.options;
		for ( var i = 0; i < options.length; i++ ) {
			var v = options[ i ].value;
			var t = options[ i ].textContent.trim();
			if ( v && ( v === name || v === plain || v === padded || t === name ) ) {
				return v;
			}
		}
		return null;
	}

	/**
	 * Fill one field.
	 *
	 * Existing input is kept unless overwriting is enabled. A value filled by
	 * this script earlier is replaced. For free text fields, anything the
	 * visitor typed after it (for example a street number in a combined
	 * address field) is preserved. Other fields (select boxes, prefecture
	 * codes) are compared exactly, because a different value that merely
	 * starts with the old one (1 and 13) is not an appended suffix.
	 *
	 * @param {WeakMap}     filled      Values filled earlier, per field.
	 * @param {HTMLElement} field       Field.
	 * @param {string}      value       New value.
	 * @param {boolean}     keepSuffix  Whether to preserve text typed after the filled value.
	 */
	function fill( filled, field, value, keepSuffix ) {
		var current = field.value;
		var last = filled.get( field );
		var next = value;

		if ( current ) {
			if ( last && keepSuffix && 0 === current.indexOf( last ) ) {
				next = value + current.slice( last.length );
			} else if ( last && current === last ) {
				next = value;
			} else if ( ! config.overwrite ) {
				return;
			}
		}
		if ( current !== next ) {
			setValue( field, next );
		}
		filled.set( field, value );
	}

	/**
	 * Apply a search result to the form.
	 *
	 * Like yubinbango.js, one field may carry several classes. Their values
	 * are joined in this order: region, city, town, rest of the address.
	 *
	 * @param {HTMLFormElement} form   Form.
	 * @param {WeakMap}         filled Values filled earlier.
	 * @param {Array}           row    [ prefecture code, city, town, rest ].
	 */
	function applyResult( form, filled, row ) {
		var code = row[ 0 ];
		var name = PREFECTURES[ parseInt( code, 10 ) ] || '';
		var parts = [
			[ CLASSES.regionId, code ],
			[ CLASSES.region, name ],
			[ CLASSES.locality, row[ 1 ] || '' ],
			[ CLASSES.street, cleanStreet( row[ 2 ] ) ],
			[ CLASSES.extended, row[ 3 ] || '' ],
		];
		var fields = new Map(); // Control => { values, text }, in class order.

		parts.forEach( function ( part ) {
			form.querySelectorAll( '.' + part[ 0 ] ).forEach( function ( el ) {
				var control = resolveControl( el );
				if ( ! control ) {
					return;
				}
				if ( ! fields.has( control ) ) {
					fields.set( control, { values: [], text: false } );
				}
				var entry = fields.get( control );
				entry.values.push( part[ 1 ] );
				// A region ID alone is not free text.
				entry.text = entry.text || CLASSES.regionId !== part[ 0 ];
			} );
		} );

		fields.forEach( function ( entry, control ) {
			var value = entry.values.join( '' );
			var keepSuffix = entry.text && 'SELECT' !== control.tagName;
			if ( 'SELECT' === control.tagName ) {
				// A select can only hold the prefecture.
				value = findOptionValue( control, code, name );
				if ( null === value ) {
					return;
				}
			}
			fill( filled, control, value, keepSuffix );
		} );
	}

	/**
	 * Search for the postal code in the field and fill the form.
	 *
	 * @param {HTMLInputElement} postal Postal code input.
	 */
	function search( postal ) {
		var digits = normalize( postal.value );
		var info = state.get( postal );
		if ( ! info ) {
			info = { searched: '', token: 0, filled: new WeakMap() };
			state.set( postal, info );
		}

		if ( 7 !== digits.length ) {
			info.searched = '';
			info.token++;
			showMessage( postal, '' );
			return;
		}
		if ( digits === info.searched ) {
			return;
		}
		info.searched = digits;
		var token = ++info.token;
		var form = postal.closest( 'form' ) || document;

		loadData( digits.slice( 0, 3 ) )
			.then( function ( data ) {
				if ( token !== info.token ) {
					return; // A newer search has started.
				}
				var row = data[ digits ];
				if ( ! row ) {
					showMessage( postal, strings.notFound, true );
					return;
				}
				showMessage( postal, '' );
				applyResult( form, info.filled, row );
			} )
			.catch( function () {
				if ( token === info.token ) {
					info.searched = '';
					showMessage( postal, strings.error, true );
				}
			} );
	}

	/**
	 * Delegated handler.
	 *
	 * @param {Event} event Input, change or keyup event.
	 */
	function onEvent( event ) {
		var target = event.target;
		if ( ! target || ! target.closest || ! /^INPUT$/.test( target.tagName ) ) {
			return;
		}
		if ( target.closest( '.' + CLASSES.postal ) ) {
			search( target );
		}
	}

	/**
	 * Forget the search state when a form is reset. A native reset clears the
	 * controls without firing input/change, so the same postal code could not
	 * be searched again otherwise.
	 *
	 * @param {Event} event Reset event.
	 */
	function onReset( event ) {
		var form = event.target;
		if ( ! form || ! form.querySelectorAll ) {
			return;
		}
		form.querySelectorAll( '.' + CLASSES.postal ).forEach( function ( el ) {
			var postal = /^INPUT$/.test( el.tagName ) ? el : el.querySelector( 'input' );
			if ( ! postal ) {
				return;
			}
			var previous = state.get( postal );
			if ( previous ) {
				previous.token++; // Discard a search still in flight.
			}
			state.set( postal, { searched: '', token: 0, filled: new WeakMap() } );
			showMessage( postal, '' );
		} );
	}

	document.addEventListener( 'reset', onReset );

	[ 'input', 'change', 'keyup' ].forEach( function ( type ) {
		document.addEventListener( type, onEvent );
	} );
}() );
