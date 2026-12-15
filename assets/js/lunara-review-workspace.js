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
		images: [ '#lunara-review-image-studio' ]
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

		function decodeEntities( input ) {
			return String( input || '' )
				.replace( /&nbsp;/gi, ' ' )
				.replace( /&amp;/gi, '&' )
				.replace( /&lt;/gi, '<' )
				.replace( /&gt;/gi, '>' )
				.replace( /&quot;/gi, '"' )
				.replace( /&#0*39;|&apos;|&rsquo;|&#8217;/gi, "'" )
				.replace( /&mdash;|&ndash;|&#8212;|&#8211;/gi, ' ' )
				.replace( /&#x([0-9a-f]+);/gi, function ( _m, hex ) {
					var code = parseInt( hex, 16 );
					return code > 0 ? String.fromCodePoint( code ) : ' ';
				} )
				.replace( /&#(\d+);/g, function ( _m, dec ) {
					var code = parseInt( dec, 10 );
					return code > 0 ? String.fromCodePoint( code ) : ' ';
				} );
		}

		function stripInlineDebrief( raw ) {
			var text = String( raw || '' ).replace( /\r\n?/g, '\n' );
			text = text.replace( /<!--[\s\S]*?-->/g, ' ' );
			text = text.replace( /<!--\s*LUNARA\s+METADATA\b[\s\S]*$/i, '' );

			var patterns = [
				/<(?:strong|b|h[1-6]|p|div)\b[^>]*>\s*(?:(?:<(?:strong|b|em|span)\b[^>]*>\s*)*)LUNARA\s+(?:FILM\s+)?DEBRIEF\s*(?:(?:<\/(?:strong|b|em|span)>\s*)*)<\/(?:strong|b|h[1-6]|p|div)>/i,
				/^\s*LUNARA\s+(?:FILM\s+)?DEBRIEF\s*$/im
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
			text = text.replace( /<(script|style)\b[^>]*>[\s\S]*?<\/\1>/gi, ' ' );
			text = text.replace( /\[\/[a-z][a-z0-9_-]*\]/gi, ' ' );
			text = text.replace( /\[[a-z][a-z0-9_-]*(?:\s+[a-z0-9_-]+\s*=\s*(?:"[^"]*"|'[^']*'|[^\s\]]+))+\s*\/?\]/gi, ' ' );
			text = text.replace( /\[(?:gallery|caption|audio|video|playlist|embed|[a-z][a-z0-9-]*_[a-z0-9_-]*)(?:\s[^\]]*)?\]/gi, ' ' );
			text = text.replace( /<\/?(?:p|div|li|ul|ol|h[1-6]|blockquote|section|article|header|footer|aside|nav|tr|td|th|dt|dd|figcaption|figure|pre|hr|br)\b[^>]*>/gi, ' ' );
			text = text.replace( /<[^>]+>/g, '' );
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
					var optionText = selectedOption ? String( selectedOption.textContent || '' ).trim() : '';
					var reasonVal = note ? String( note.value || '' ).trim() : '';
					var ok = true;

					if ( ! movieVal || movieVal === '0' ) {
						ok = false;
					} else {
						if ( / - Draft$/i.test( optionText ) || /Missing Film Dossier/i.test( optionText ) ) {
							ok = false;
						}
						if ( reviewedMovieId && reviewedMovieId !== '0' && movieVal === reviewedMovieId ) {
							ok = false;
						}
						if ( seen[ movieVal ] ) {
							ok = false;
						}
						seen[ movieVal ] = role.key;
					}

					if ( ! reasonVal ) {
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
			legacyInputs.forEach( function ( entry ) {
				var value = entry.node ? String( entry.node.value || '' ).trim() : '';
				if ( value && /\btt\d{6,10}\b/i.test( value ) ) {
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
			var raw = String( input.value || '' ).trim();
			if ( raw === '' ) {
				return { status: 'fail', summary: 'Missing — enter 0 to 5 in 0.5 steps' };
			}
			if ( ! /^\d+(?:\.\d+)?$/.test( raw ) ) {
				return { status: 'fail', summary: 'Invalid ("' + raw + '") — use 0 to 5 in 0.5 steps' };
			}
			var num = parseFloat( raw );
			var isHalf = Math.abs( num * 2 - Math.round( num * 2 ) ) < 1e-9;
			if ( num < 0 || num > 5 || ! isHalf ) {
				return { status: 'fail', summary: 'Invalid ("' + raw + '") — use 0 to 5 in 0.5 steps' };
			}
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
			var raw = String( input.value || '' ).trim();
			if ( raw === '' ) {
				return { status: 'fail', summary: 'Missing IMDb title ID' };
			}
			var match = /\b(tt\d{6,10})\b/i.exec( raw );
			if ( ! match ) {
				return { status: 'fail', summary: 'Invalid ("' + raw + '") — use tt followed by 6–10 digits' };
			}
			return {
				status: 'pass',
				summary: match[ 1 ].toLowerCase() + ' verified'
			};
		}

		function evaluateScreeningNote() {
			var input = document.getElementById( 'lunara_screening_note' );
			if ( ! input ) {
				return null;
			}
			var present = String( input.value || '' ).trim() !== '';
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

		function updateReadiness() {
			applyItem( 'debrief', evaluateDebrief() );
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

		var formRoot = document.getElementById( 'post' ) || document;
		formRoot.addEventListener( 'input', updateReadiness );
		formRoot.addEventListener( 'change', updateReadiness );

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
