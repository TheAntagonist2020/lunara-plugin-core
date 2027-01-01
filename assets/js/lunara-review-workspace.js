( function () {
	'use strict';

	var workspace = document.querySelector( '[data-lunara-review-workspace]' );
	if ( ! workspace ) {
		return;
	}

	var stage = workspace.querySelector( '[data-lunara-review-stage]' );
	var empty = workspace.querySelector( '[data-lunara-review-empty]' );
	var tabs = Array.prototype.slice.call( workspace.querySelectorAll( '[data-lunara-review-tab]' ) );
	var storageKey = 'lunaraReviewStudioActiveTab';
	var sources = {
		intake: [ '#lunara_review_draft_import' ],
		details: [ '#lunara_debrief_meta', '#lunara_review_details_meta' ],
		debrief: [ '#lunara_debrief_studio' ],
		images: [ '#lunara-review-image-studio', '#lunara-image-framing-studio' ]
	};
	var panels = {};
	var availableTabs = [];

	if ( ! stage || ! tabs.length ) {
		return;
	}

	function uniqueNodes( selectors ) {
		var nodes = [];
		selectors.forEach( function ( selector ) {
			Array.prototype.forEach.call( document.querySelectorAll( selector ), function ( node ) {
				if ( nodes.indexOf( node ) === -1 ) {
					nodes.push( node );
				}
			} );
		} );
		return nodes;
	}

	tabs.forEach( function ( tab ) {
		var slug = tab.getAttribute( 'data-lunara-review-tab' );
		var boxes = uniqueNodes( sources[ slug ] || [] );
		if ( ! boxes.length ) {
			tab.hidden = true;
			return;
		}

		var panel = document.createElement( 'section' );
		panel.className = 'lunara-review-workspace__panel';
		panel.id = 'lunara-review-workspace-panel-' + slug;
		panel.setAttribute( 'role', 'tabpanel' );
		panel.setAttribute( 'aria-labelledby', tab.id );
		panel.hidden = true;

		boxes.forEach( function ( box ) {
			box.classList.add( 'lunara-review-workspace__box' );
			box.classList.remove( 'closed' );
			box.classList.remove( 'hide-if-js' );
			box.hidden = false;
			box.style.display = '';
			box.setAttribute( 'data-lunara-review-workspace-box', slug );
			var toggle = box.querySelector( '.handlediv' );
			if ( toggle ) {
				toggle.setAttribute( 'aria-expanded', 'true' );
			}
			panel.appendChild( box );
		} );

		stage.appendChild( panel );
		panels[ slug ] = panel;
		availableTabs.push( tab );
	} );

	if ( ! availableTabs.length ) {
		workspace.hidden = false;
		if ( empty ) {
			empty.hidden = false;
		}
		return;
	}

	function remember( slug ) {
		try {
			window.sessionStorage.setItem( storageKey, slug );
		} catch ( error ) {
			// Storage can be disabled without affecting the workspace.
		}
	}

	function activate( slug, focusTab ) {
		if ( ! panels[ slug ] ) {
			return;
		}

		availableTabs.forEach( function ( tab ) {
			var tabSlug = tab.getAttribute( 'data-lunara-review-tab' );
			var selected = tabSlug === slug;
			tab.setAttribute( 'aria-selected', selected ? 'true' : 'false' );
			tab.setAttribute( 'tabindex', selected ? '0' : '-1' );
			tab.classList.toggle( 'is-active', selected );
			panels[ tabSlug ].hidden = ! selected;
		} );

		remember( slug );
		if ( focusTab ) {
			var activeTab = workspace.querySelector( '[data-lunara-review-tab="' + slug + '"]' );
			if ( activeTab ) {
				activeTab.focus();
			}
		}
		document.dispatchEvent(
			new window.CustomEvent( 'lunara:workspace-tab-activated', {
				detail: { tab: slug, panel: panels[ slug ] }
			} )
		);
	}

	availableTabs.forEach( function ( tab, index ) {
		tab.addEventListener( 'click', function () {
			activate( tab.getAttribute( 'data-lunara-review-tab' ), false );
		} );

		tab.addEventListener( 'keydown', function ( event ) {
			var nextIndex = index;
			if ( event.key === 'ArrowRight' ) {
				nextIndex = ( index + 1 ) % availableTabs.length;
			} else if ( event.key === 'ArrowLeft' ) {
				nextIndex = ( index - 1 + availableTabs.length ) % availableTabs.length;
			} else if ( event.key === 'Home' ) {
				nextIndex = 0;
			} else if ( event.key === 'End' ) {
				nextIndex = availableTabs.length - 1;
			} else {
				return;
			}
			event.preventDefault();
			activate( availableTabs[ nextIndex ].getAttribute( 'data-lunara-review-tab' ), true );
		} );
	} );

	stage.addEventListener( 'invalid', function ( event ) {
		var panel = event.target.closest( '.lunara-review-workspace__panel' );
		if ( panel ) {
			activate( panel.id.replace( 'lunara-review-workspace-panel-', '' ), false );
		}
	}, true );

	var observer = new MutationObserver( function () {
		var errorField = stage.querySelector( '.form-invalid, [aria-invalid="true"]' );
		var errorPanel = errorField ? errorField.closest( '.lunara-review-workspace__panel' ) : null;
		if ( errorPanel ) {
			activate( errorPanel.id.replace( 'lunara-review-workspace-panel-', '' ), false );
		}
	} );
	observer.observe( stage, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'class', 'aria-invalid' ] } );

	var requested = '';
	try {
		requested = window.sessionStorage.getItem( storageKey ) || '';
	} catch ( error ) {
		requested = '';
	}
	if ( window.location.hash === '#lunara-artwork' ) {
		requested = 'images';
	}
	if ( ! panels[ requested ] ) {
		requested = availableTabs[ 0 ].getAttribute( 'data-lunara-review-tab' );
	}

	activate( requested, false );
	workspace.hidden = false;
	document.body.classList.add( 'lunara-review-workspace-ready' );

	// Live Press & Debrief Readiness indicator (strictly read-only; never
	// mutates form controls or dispatches synthetic input/change events).
	var readinessEl = workspace.querySelector( '[data-lunara-review-readiness]' );
	if ( readinessEl ) {
		var minWords = parseInt( readinessEl.getAttribute( 'data-min-words' ), 10 );
		if ( ! minWords || minWords < 1 ) {
			minWords = 300;
		}
		var reviewedMovieId = String( readinessEl.getAttribute( 'data-reviewed-movie-id' ) || '' ).trim();
		var headlineEl = readinessEl.querySelector( '[data-lunara-readiness-headline]' );
		var badgeEl = readinessEl.querySelector( '[data-lunara-readiness-badge]' );
		var roleOrder = [
			{ key: 'theme_echo', label: 'Theme Echo', legacyId: 'lunara_theme_echo' },
			{ key: 'counter_program', label: 'Counter Program', legacyId: 'lunara_counter_program' },
			{ key: 'career_context', label: 'Career Context', legacyId: 'lunara_career_context' }
		];

		function trimAscii( value ) {
			return String( value || '' ).replace( /^[ \t\n\r\v\f]+|[ \t\n\r\v\f]+$/g, '' );
		}

		function trimUnicode( value ) {
			return String( value || '' ).replace( /^[\s\p{Z}\p{Cf}]+|[\s\p{Z}\p{Cf}]+$/gu, '' );
		}

		function extractImdbId( value ) {
			var match = /\b(tt\d{6,10})\b/i.exec( String( value || '' ) );
			return match ? match[ 1 ].toLowerCase() : '';
		}

		function parseStrictImdbId( value ) {
			var str = String( value || '' );
			if ( str.indexOf( '\0' ) !== -1 ) {
				return '';
			}
			var trimmed = trimAscii( str );
			// A copied ID can end with the period of its sentence.
			if ( /^tt\d{6,10}\.?$/i.test( trimmed ) ) {
				return trimmed.toLowerCase().replace( '.', '' );
			}
			var urlMatch = /^https?:\/\/(?:(?:www|m)\.)?imdb\.com\/title\/(tt\d{6,10})(?:\/(?:[^\s]*)?|\?[^\s]*)?$/i.exec( trimmed );
			return urlMatch ? urlMatch[ 1 ].toLowerCase() : '';
		}

		var reviewedImdbFromAttr = extractImdbId( readinessEl.getAttribute( 'data-reviewed-imdb-id' ) || '' );

		// Inert detached textarea RCDATA decoder: matches PHP html_entity_decode(ENT_HTML5),
		// never double-decodes &amp;, never executes markup, and never throws RangeError.
		var entityDecoder = document.createElement( 'textarea' );
		function decodeEntities( input ) {
			entityDecoder.innerHTML = String( input || '' );
			return entityDecoder.value;
		}

		function stripInlineDebrief( raw ) {
			var text = String( raw || '' ).replace( /\r\n?/g, '\n' );
			text = text.replace( /<!--[\s\S]*?-->/g, ' ' );
			text = text.replace( /<!--\s*LUNARA\s+METADATA\b[\s\S]*$/i, '' );

			var patterns = [
				/<(strong|b|em|h[1-6]|p|div)\b[^>]*>\s*(?:(?:<(?:strong|b|em|span)\b[^>]*>\s*)*)(?:THE\s+)?LUNARA\s+(?:FILM\s+)?DEBRIEF\s*:?\s*(?:(?:<\/(?:strong|b|em|span)>\s*)*)<\/\1\s*>/i,
				/(?:<(?:p|div)\b[^>]*>|<br\b[^>]*>)\s*(?:(?:<(?:strong|b|em|span)\b[^>]*>\s*)*)(?:THE\s+)?LUNARA\s+(?:FILM\s+)?DEBRIEF\s*:?\s*(?:(?:<\/(?:strong|b|em|span)>\s*)*)(?:<br\b|<\/(?:p|div)\s*>)/i,
				/^\s*(?:THE\s+)?LUNARA\s+(?:FILM\s+)?DEBRIEF\s*:?\s*$/im
			];
			var cut = -1;
			patterns.forEach( function ( pattern ) {
				var match = pattern.exec( text );
				if ( match && ( cut === -1 || match.index < cut ) ) {
					cut = match.index;
				}
			} );
			if ( cut !== -1 ) {
				text = text.slice( 0, cut );
			}
			return text;
		}

		function countWords( raw ) {
			var text = stripInlineDebrief( raw );
			if ( ! text.trim() ) {
				return 0;
			}
			text = text.replace( /<(script|style)\b[^>]*>[\s\S]*?<\/\1\s*>/gi, ' ' );
			text = text.replace( /\[(caption|wp_caption|embed|audio|video|playlist|lunara_debrief|lunara_pair_it_with)(?:\s[^\]]*)?\][\s\S]*?\[\/\1\]/gi, ' ' );
			text = text.replace( /\[\/[a-z][a-z0-9_-]*\]/gi, ' ' );
			text = text.replace( /\[[a-z][a-z0-9_-]*(?:\s+[a-z0-9_-]+\s*=\s*(?:"[^"]*"|'[^']*'|[^\s\]]+))+\s*\/?\]/gi, ' ' );
			text = text.replace( /\[(?:gallery|caption|wp_caption|audio|video|playlist|embed|[a-z][a-z0-9-]*_[a-z0-9_-]*)(?:\s[^\]]*)?\]/gi, ' ' );
			text = text.replace( /<\/?(?:p|div|li|ul|ol|h[1-6]|blockquote|section|article|header|footer|aside|nav|tr|td|th|dt|dd|figcaption|figure|pre|hr|br)\b[^>]*>/gi, ' ' );
			text = text.replace( /<\/?[a-zA-Z!][^>]*>/g, '' );
			text = decodeEntities( text );
			var matches = text.match( /[\p{L}\p{N}]+(?:['\u2019\-][\p{L}\p{N}]+)*/gu );
			return matches ? matches.length : 0;
		}

		function readEditorContent() {
			if ( window.tinymce && typeof window.tinymce.get === 'function' ) {
				var editor = window.tinymce.get( 'content' );
				if ( editor && typeof editor.isHidden === 'function' && ! editor.isHidden() ) {
					return String( editor.getContent( { format: 'raw' } ) || '' );
				}
			}
			if ( window.wp && window.wp.data && typeof window.wp.data.select === 'function' ) {
				var coreEditor = window.wp.data.select( 'core/editor' );
				if ( coreEditor && typeof coreEditor.getEditedPostContent === 'function' ) {
					var content = coreEditor.getEditedPostContent();
					if ( typeof content === 'string' ) {
						return content;
					}
				}
			}
			var textarea = document.getElementById( 'content' );
			return textarea ? String( textarea.value || '' ) : null;
		}

		function formatScore( value ) {
			var isWhole = Math.abs( value - Math.round( value ) ) < 1e-9;
			return ( isWhole ? String( Math.round( value ) ) : value.toFixed( 1 ) ) + '/5';
		}

		function buildSourceIdentities() {
			var map = {};
			if ( reviewedMovieId && reviewedMovieId !== '0' ) {
				map[ 'movie:' + reviewedMovieId ] = true;
			}
			if ( reviewedImdbFromAttr ) {
				map[ 'imdb:' + reviewedImdbFromAttr ] = true;
			}
			var imdbInput = document.getElementById( 'lunara_imdb_title_id' );
			if ( imdbInput ) {
				var liveImdb = parseStrictImdbId( imdbInput.value );
				if ( liveImdb ) {
					map[ 'imdb:' + liveImdb ] = true;
				}
			}
			return map;
		}

		function hasIntersection( list, map ) {
			for ( var i = 0; i < list.length; i++ ) {
				if ( map[ list[ i ] ] ) {
					return true;
				}
			}
			return false;
		}

		function parseLegacyPairing( raw ) {
			var text = decodeEntities( String( raw || '' ).replace( /<\/?[a-zA-Z!][^>]*>/g, '' ) );
			text = text.replace( /[\s\u00A0]+/g, ' ' ).trim();
			if ( ! text ) {
				return { valid: false, imdbId: '', reason: '' };
			}
			var matches = text.match( /\btt\d{6,10}\b/gi ) || [];
			var uniqueIds = [];
			matches.forEach( function ( item ) {
				var lower = item.toLowerCase();
				if ( uniqueIds.indexOf( lower ) === -1 ) {
					uniqueIds.push( lower );
				}
			} );
			if ( uniqueIds.length !== 1 ) {
				return { valid: false, imdbId: '', reason: '' };
			}
			var imdbId = uniqueIds[ 0 ];
			var escaped = imdbId;
			var parts = /^(.*?)\s*\((\d{4})\)(.*)$/.exec( text );
			// The ID parts the film from the reason when no plain "(Year)" does, as in
			// Lunara_Debrief_Contract::split_pairing_at_id().
			if ( ! parts || extractImdbId( parts[ 1 ] ) ) {
				return splitPairingAtId( text, imdbId );
			}
			var title = trimUnicode( parts[ 1 ] );
			var tail = String( parts[ 3 ] || '' );
			tail = tail.replace( new RegExp( '(?:\\|\\s*)?imdb(?:\\s+(?:title\\s*)?id)?\\s*:?\\s*[\\[(]?\\s*' + escaped + '\\s*[\\])]?', 'gi' ), ' ' );
			tail = tail.replace( new RegExp( 'https?:\\/\\/(?:www\\.)?imdb\\.com\\/title\\/' + escaped + '\\/?', 'gi' ), ' ' );
			tail = tail.replace( new RegExp( '\\[\\s*' + escaped + '\\s*\\]', 'gi' ), ' ' );
			tail = tail.replace( new RegExp( '\\(\\s*' + escaped + '\\s*\\)', 'gi' ), ' ' );
			tail = tail.replace( new RegExp( '\\b' + escaped + '\\b', 'gi' ), ' ' );
			tail = tail.replace( /\[\s*\]|\(\s*\)/g, ' ' );
			tail = tail.replace( /[\s\u00A0]+/g, ' ' ).trim();
			tail = tail.replace( /(?:\s*\|\s*)+$/, '' );
			tail = tail.replace( /^(?:(?:\||--+|[-\u2013\u2014.:;])\s*)+/, '' );
			var reason = trimUnicode( tail );
			return {
				valid: title !== '' && reason !== '',
				imdbId: imdbId,
				title: title,
				year: parts[ 2 ],
				reason: reason
			};
		}

		function splitPairingAtId( text, imdbId ) {
			var at = text.search( new RegExp( '[\\s|\\[(]*(?:imdb(?:\\s+(?:title\\s*)?id)?\\s*:?\\s*)?[\\[(]?\\s*(?:https?:\\/\\/(?:www\\.)?imdb\\.com\\/title\\/)?\\b' + imdbId + '\\b', 'i' ) );
			var title = text.slice( 0, at ).replace( /\(\s*\)/g, '' ).trim();
			var reason = text.slice( text.toLowerCase().indexOf( imdbId, at ) + imdbId.length );
			reason = reason.replace( /^\/?\s*[\])]*\s*/, '' ).replace( /^(?:(?:\||--+|[-\u2013\u2014.:;])\s*)+/, '' ).trim();
			var ends = reason === '' ? /^(.+?)\s+(?:--+|[-\u2013\u2014|])\s+(.+)$/.exec( title ) : null;
			if ( ends ) {
				title = ends[ 1 ];
				reason = ends[ 2 ];
			}
			var dated = /^(.*?)\s*\([^()]*?(\d{4})[^()]*\)$/.exec( title.trim() );
			title = trimUnicode( ( dated ? dated[ 1 ] : title ).replace( /[\s|.,:;\u2013\u2014-]+$/, '' ) );
			reason = trimUnicode( reason.replace( /(?:\s*\|\s*)+$/, '' ) );
			return {
				valid: title !== '' && reason !== '' && !! dated,
				imdbId: imdbId,
				title: title,
				year: dated ? dated[ 2 ] : '',
				reason: reason
			};
		}

		// The same answers as reason_text(), other_film_in_note() and film_without_id()
		// of Lunara_Debrief_Contract.
		function noteGivesReason( note ) {
			var parsed = parseLegacyPairing( note );
			return !! note && ( ! parsed.imdbId || parsed.reason !== '' || ( parsed.title !== '' && ! parsed.year ) );
		}

		function filmAtStart( note ) {
			var start = /^\s*(?:[^()]*(?:\([^()]*\)[^()]*?)*\([^()]*\d{4}[^()]*\))?[\s|\[(]*(?:\)\s*)?(?:imdb\s*:?\s*)?(?:https?:\/\/(?:www\.)?imdb\.com\/title\/)?(tt\d{6,10})\b/i.exec( note );
			return start ? start[ 1 ].toLowerCase() : '';
		}

		function filmWithoutId( note ) {
			var parts = extractImdbId( note ) ? null : /^(.{1,100}?)\s*\((\d{4})\)\s*(?:$|[.:;|\u2013\u2014-]|\p{Lu})/u.exec( note );
			return parts ? { title: trimUnicode( parts[ 1 ] ), year: parts[ 2 ] } : null;
		}

		function sameTitle( one, other ) {
			var letters = function ( text ) {
				return String( text || '' ).toLowerCase().replace( /[^a-z0-9]+/g, ' ' ).trim();
			};
			return letters( one ) === letters( other );
		}

		function evaluateWordCount() {
			var content = readEditorContent();
			if ( content === null ) {
				return null;
			}
			var words = countWords( content );
			var passed = words >= minWords;
			return {
				status: passed ? 'pass' : 'fail',
				summary: passed
					? words + ' words (meets ' + minWords + '-word press minimum)'
					: words + ' / ' + minWords + ' words (' + ( minWords - words ) + ' more needed)'
			};
		}

		function evaluateDebrief() {
			var sourceIdentities = buildSourceIdentities();
			var studio = document.getElementById( 'lunara_debrief_studio' );
			if ( studio ) {
				var paired = 0;
				var missingLabels = [];
				var seen = {};
				var foundAnyControl = false;

				roleOrder.forEach( function ( role ) {
					var select = studio.querySelector( '#lunara-debrief-' + role.key + '_movie' ) ||
						studio.querySelector( 'select[name="lunara_debrief_studio[' + role.key + '_movie]"]' );
					var note = studio.querySelector( '#lunara-debrief-' + role.key + '_note' ) ||
						studio.querySelector( 'textarea[name="lunara_debrief_studio[' + role.key + '_note]"]' );
					if ( ! select && ! note ) {
						return;
					}
					foundAnyControl = true;

					var movieVal = select ? String( select.value || '' ).trim() : '';
					var selectedOption = select && select.selectedIndex >= 0 ? select.options[ select.selectedIndex ] : null;
					var optionImdb = selectedOption ? extractImdbId( selectedOption.getAttribute( 'data-imdb-id' ) || '' ) : '';
					var noteText = note ? trimUnicode( note.value ) : '';
					// The retained note of the Review answers for an empty Studio note, and for
					// one that names no film. It does not answer for a note about another film.
					var retainedImdb = select ? extractImdbId( select.getAttribute( 'data-retained-imdb-id' ) || '' ) : '';
					var ownFilm = filmWithoutId( noteText );
					var retainedYear = Number( select ? select.getAttribute( 'data-retained-year' ) : 0 );
					var answers = ! ownFilm || !! select && sameTitle( ownFilm.title, select.getAttribute( 'data-retained-title' ) ) &&
						( ! retainedYear || Math.abs( retainedYear - Number( ownFilm.year ) ) <= 1 );
					var noteImdb = extractImdbId( noteText ) || ( answers ? retainedImdb : '' );
					var hasReason = noteText !== '' ? noteGivesReason( noteText ) : !! ( select && select.getAttribute( 'data-retained-reason' ) );
					var isMissing = !! selectedOption && selectedOption.getAttribute( 'data-status' ) === 'missing';
					var hasChoice = movieVal !== '' && movieVal !== '0' && ! isMissing;
					var filmImdb = hasChoice ? optionImdb : noteImdb;
					var ok = filmImdb !== '';

					// The chosen film and the note must name the same film.
					var namedImdb = noteText === '' ? retainedImdb : ( noteText.toLowerCase().indexOf( optionImdb || '-' ) === -1 ? filmAtStart( noteText ) : '' );
					if ( hasChoice && optionImdb && namedImdb && namedImdb !== optionImdb ) {
						ok = false;
					}

					if ( hasChoice || filmImdb ) {
						var identities = hasChoice ? [ 'movie:' + movieVal ] : [];
						if ( filmImdb ) {
							identities.push( 'imdb:' + filmImdb );
						}
						if ( hasIntersection( identities, sourceIdentities ) ) {
							ok = false;
						}
						if ( hasIntersection( identities, seen ) ) {
							ok = false;
						}
						identities.forEach( function ( identityKey ) {
							seen[ identityKey ] = role.key;
						} );
					}

					if ( ! hasReason ) {
						ok = false;
					}

					if ( ok ) {
						paired++;
					} else {
						missingLabels.push( role.label );
					}
				} );

				if ( ! foundAnyControl ) {
					return null;
				}
				var passed = paired === 3 && missingLabels.length === 0;
				return {
					status: passed ? 'pass' : 'fail',
					summary: passed
						? '3 of 3 pairings complete (Theme Echo, Counter Program, Career Context)'
						: paired + ' of 3 pairings complete — needs ' + missingLabels.join( ', ' )
				};
			}

			var legacyInputs = roleOrder.map( function ( role ) {
				return { role: role, node: document.getElementById( role.legacyId ) };
			} );
			var hasLegacy = legacyInputs.some( function ( entry ) {
				return !! entry.node;
			} );
			if ( ! hasLegacy ) {
				return null;
			}
			var legacyPaired = 0;
			var legacyMissing = [];
			var seenLegacy = {};
			legacyInputs.forEach( function ( entry ) {
				var value = entry.node ? String( entry.node.value || '' ) : '';
				var parsed = parseLegacyPairing( value );
				var key = parsed.imdbId ? 'imdb:' + parsed.imdbId : '';
				var ok = parsed.valid && key !== '';

				if ( key !== '' ) {
					if ( sourceIdentities[ key ] || seenLegacy[ key ] ) {
						ok = false;
					}
					seenLegacy[ key ] = entry.role.key;
				}

				if ( ok ) {
					legacyPaired++;
				} else {
					legacyMissing.push( entry.role.label );
				}
			} );
			var legacyPassed = legacyPaired === 3;
			return {
				status: legacyPassed ? 'pass' : 'fail',
				summary: legacyPassed
					? '3 of 3 pairings complete (Theme Echo, Counter Program, Career Context)'
					: legacyPaired + ' of 3 pairings complete — needs ' + legacyMissing.join( ', ' )
			};
		}

		function evaluateScore() {
			var input = document.getElementById( 'lunara_score' );
			if ( ! input ) {
				return null;
			}
			var rawStr = String( input.value || '' );
			if ( rawStr.indexOf( '\0' ) !== -1 ) {
				var cleanNull = trimAscii( rawStr.replace( /\0/g, '' ) );
				return {
					status: 'fail',
					summary: cleanNull
						? 'Invalid ("' + cleanNull + '") — use 0 to 5 in 0.5 steps'
						: 'Invalid — use 0 to 5 in 0.5 steps'
				};
			}
			var raw = trimAscii( rawStr );
			if ( raw === '' ) {
				return { status: 'fail', summary: 'Missing — enter 0 to 5 in 0.5 steps' };
			}
			if ( ! /^(?:0*[0-4](?:\.[05]0*)?|0*5(?:\.0+)?)$/.test( raw ) ) {
				return { status: 'fail', summary: 'Invalid ("' + raw + '") — use 0 to 5 in 0.5 steps' };
			}
			var num = parseFloat( raw );
			return {
				status: 'pass',
				summary: formatScore( num ) + ' (valid 0–5 half-star scale)'
			};
		}

		function evaluateImdb() {
			var input = document.getElementById( 'lunara_imdb_title_id' );
			if ( ! input ) {
				return null;
			}
			var rawStr = String( input.value || '' );
			if ( rawStr.indexOf( '\0' ) !== -1 ) {
				var cleanNull = trimAscii( rawStr.replace( /\0/g, '' ) );
				return {
					status: 'fail',
					summary: cleanNull
						? 'Invalid ("' + cleanNull + '") — use tt followed by 6–10 digits'
						: 'Invalid — use tt followed by 6–10 digits'
				};
			}
			var raw = trimAscii( rawStr );
			if ( raw === '' ) {
				return { status: 'fail', summary: 'Missing IMDb title ID' };
			}
			var normalized = parseStrictImdbId( raw );
			if ( ! normalized ) {
				return { status: 'fail', summary: 'Invalid ("' + raw + '") — use tt followed by 6–10 digits' };
			}
			return {
				status: 'pass',
				summary: normalized + ' verified'
			};
		}

		function evaluateScreeningNote() {
			var input = document.getElementById( 'lunara_screening_note' );
			if ( ! input ) {
				return null;
			}
			var present = trimUnicode( input.value ) !== '';
			return {
				status: present ? 'pass' : 'advisory',
				summary: present ? 'Disclosure recorded' : 'Optional — none recorded'
			};
		}

		function applyItem( key, result ) {
			if ( ! result ) {
				return;
			}
			var item = readinessEl.querySelector( '[data-lunara-readiness-item="' + key + '"]' );
			if ( ! item ) {
				return;
			}
			item.setAttribute( 'data-status', result.status );
			item.classList.remove( 'is-pass', 'is-fail', 'is-advisory' );
			item.classList.add( 'is-' + result.status );
			var summaryEl = item.querySelector( '[data-lunara-readiness-summary]' );
			if ( summaryEl ) {
				summaryEl.textContent = result.summary;
			}
		}

		// Preserve authoritative server-rendered Debrief readiness on initial load
		// (e.g., legacy fallback pairings or incomplete Movie dossiers) until an
		// editor actually interacts with a Debrief control or reviewed IMDb ID.
		var debriefItemEl = readinessEl.querySelector( '[data-lunara-readiness-item="debrief"]' );
		var debriefSummaryEl = debriefItemEl ? debriefItemEl.querySelector( '[data-lunara-readiness-summary]' ) : null;
		var hasServerDebrief = !! (
			debriefItemEl &&
			( debriefItemEl.getAttribute( 'data-status' ) === 'pass' || debriefItemEl.getAttribute( 'data-status' ) === 'fail' ) &&
			debriefSummaryEl &&
			debriefSummaryEl.textContent.trim() !== ''
		);
		var debriefLive = ! hasServerDebrief;

		function studioHasActiveSelection() {
			var studio = document.getElementById( 'lunara_debrief_studio' );
			if ( ! studio ) {
				return false;
			}
			return roleOrder.some( function ( role ) {
				var select = studio.querySelector( '#lunara-debrief-' + role.key + '_movie' ) ||
					studio.querySelector( 'select[name="lunara_debrief_studio[' + role.key + '_movie]"]' );
				var note = studio.querySelector( '#lunara-debrief-' + role.key + '_note' ) ||
					studio.querySelector( 'textarea[name="lunara_debrief_studio[' + role.key + '_note]"]' );
				var movieVal = select ? String( select.value || '' ).trim() : '';
				var noteVal = note ? trimUnicode( note.value ) : '';
				return ( movieVal !== '' && movieVal !== '0' ) || noteVal !== '';
			} );
		}

		function isDebriefControlTarget( target ) {
			if ( ! target || target.nodeType !== 1 ) {
				return false;
			}
			if ( target.hasAttribute && target.hasAttribute( 'data-lunara-debrief-movie-search' ) ) {
				return false;
			}
			var id = target.id || '';
			var name = target.name || '';
			if (
				( target.matches && target.matches( 'select[data-lunara-debrief-movie]' ) ) ||
				/^lunara-debrief-(?:theme_echo|counter_program|career_context)_(?:movie|note)$/.test( id ) ||
				/^lunara_debrief_studio\[(?:theme_echo|counter_program|career_context)_(?:movie|note)\]$/.test( name ) ||
				id === 'lunara_theme_echo' ||
				id === 'lunara_counter_program' ||
				id === 'lunara_career_context'
			) {
				return true;
			}
			if ( id === 'lunara_imdb_title_id' ) {
				if ( ! document.getElementById( 'lunara_debrief_studio' ) || studioHasActiveSelection() ) {
					return true;
				}
				if ( debriefItemEl && debriefItemEl.getAttribute( 'data-status' ) !== 'pass' ) {
					return true;
				}
			}
			return false;
		}

		function updateReadiness() {
			if ( debriefLive ) {
				applyItem( 'debrief', evaluateDebrief() );
			}
			applyItem( 'word_count', evaluateWordCount() );
			applyItem( 'score', evaluateScore() );
			applyItem( 'imdb_id', evaluateImdb() );
			applyItem( 'screening_note', evaluateScreeningNote() );

			var requiredItems = Array.prototype.slice.call(
				readinessEl.querySelectorAll( '[data-lunara-readiness-item][data-required="1"]' )
			);
			var passedCount = requiredItems.filter( function ( item ) {
				return item.getAttribute( 'data-status' ) === 'pass';
			} ).length;
			var totalCount = requiredItems.length;
			var ready = totalCount > 0 && passedCount === totalCount;
			var state = ready ? 'ready' : 'attention';

			readinessEl.setAttribute( 'data-state', state );
			readinessEl.classList.toggle( 'is-ready', ready );
			readinessEl.classList.toggle( 'is-attention', ! ready );

			if ( badgeEl ) {
				badgeEl.textContent = ready
					? passedCount + ' / ' + totalCount + ' Ready'
					: passedCount + ' / ' + totalCount + ' Complete';
				badgeEl.classList.toggle( 'is-ready', ready );
				badgeEl.classList.toggle( 'is-attention', ! ready );
			}
			if ( headlineEl ) {
				headlineEl.textContent = ready
					? 'Ready for Lunara Film press publication.'
					: 'Complete all four press-readiness checks before publishing.';
			}
		}

		function handleFormEvent( event ) {
			if ( event && isDebriefControlTarget( event.target ) ) {
				debriefLive = true;
			}
			updateReadiness();
		}

		var formRoot = document.getElementById( 'post' ) || document;
		formRoot.addEventListener( 'input', handleFormEvent );
		formRoot.addEventListener( 'change', handleFormEvent );

		function bindTinyMceEditor( editor ) {
			if ( ! editor || editor._lunaraReadinessBound || typeof editor.on !== 'function' ) {
				return;
			}
			editor._lunaraReadinessBound = true;
			editor.on( 'input change undo redo paste keyup SetContent', updateReadiness );
		}

		if ( window.tinymce ) {
			if ( Array.isArray( window.tinymce.editors ) ) {
				window.tinymce.editors.forEach( bindTinyMceEditor );
			}
			if ( typeof window.tinymce.on === 'function' ) {
				window.tinymce.on( 'AddEditor', function ( event ) {
					if ( event && event.editor ) {
						bindTinyMceEditor( event.editor );
						updateReadiness();
					}
				} );
			}
		}

		if ( window.wp && window.wp.data && typeof window.wp.data.subscribe === 'function' && typeof window.wp.data.select === 'function' ) {
			var lastBlockContent = null;
			window.wp.data.subscribe( function () {
				var coreEditor = window.wp.data.select( 'core/editor' );
				if ( ! coreEditor || typeof coreEditor.getEditedPostContent !== 'function' ) {
					return;
				}
				var current = coreEditor.getEditedPostContent();
				if ( current !== lastBlockContent ) {
					lastBlockContent = current;
					updateReadiness();
				}
			} );
		}

		Array.prototype.forEach.call( readinessEl.querySelectorAll( '[data-lunara-readiness-jump]' ), function ( button ) {
			button.addEventListener( 'click', function () {
				var target = button.getAttribute( 'data-lunara-readiness-jump' );
				if ( target === 'editor' ) {
					var bodyInput = document.getElementById( 'content' );
					if ( bodyInput && typeof bodyInput.focus === 'function' ) {
						bodyInput.focus();
					}
					var bodyWrap = document.getElementById( 'post-body-content' ) || bodyInput;
					if ( bodyWrap && typeof bodyWrap.scrollIntoView === 'function' ) {
						bodyWrap.scrollIntoView( { block: 'start' } );
					}
					return;
				}
				if ( panels[ target ] ) {
					activate( target, false );
				}
			} );
		} );

		updateReadiness();
	}
}() );
