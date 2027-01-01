<?php
/**
 * Press & Debrief Readiness evaluator and non-destructive publish notice.
 *
 * The evaluator is pure, read-only, and safe on every request (admin, REST,
 * WP-CLI, and unit harnesses). Admin hooks are registered only when
 * Lunara_Review_Readiness::init() is explicitly invoked inside wp-admin.
 *
 * @package Lunara_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-lunara-review-metadata.php';
require_once __DIR__ . '/class-lunara-form-copy.php';
require_once __DIR__ . '/class-lunara-debrief-contract.php';

final class Lunara_Review_Readiness {

	const MIN_WORDS  = 300;
	const SCORE_MIN  = 0.0;
	const SCORE_MAX  = 5.0;
	const SCORE_STEP = 0.5;
	const NOTICE_TTL = 300;

	/**
	 * Register admin-only, non-destructive publish notice hooks.
	 *
	 * Priority 50 runs after Review Controls (10), Debrief Studio (20), and
	 * Review Intake inline Debrief harvest (40).
	 */
	public static function init() {
		add_action( 'save_post_review', array( __CLASS__, 'record_publish_notice' ), 50, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'render_publish_notice' ) );
	}

	/**
	 * Strip HTML/block comments and any inline Debrief section from Review markup.
	 *
	 * @param mixed $content Raw Review body HTML or plain text.
	 * @return string
	 */
	public static function strip_inline_debrief( $content ) {
		$text = is_scalar( $content ) && ! is_bool( $content ) ? (string) $content : '';
		if ( '' === $text ) {
			return '';
		}

		$text = self::scrub_utf8( $text );
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = (string) preg_replace( '/<!--.*?-->/s', ' ', $text );
		$text = (string) preg_replace( '/<!--\s*LUNARA\s+METADATA\b.*$/is', '', $text );

		$cut      = null;
		$patterns = array(
			'/<(strong|b|em|h[1-6]|p|div)\b[^>]*>\s*(?:(?:<(?:strong|b|em|span)\b[^>]*>\s*)*)(?:THE\s+)?LUNARA\s+(?:FILM\s+)?DEBRIEF\s*:?\s*(?:(?:<\/(?:strong|b|em|span)>\s*)*)<\/\1\s*>/iu',
			'/(?:<(?:p|div)\b[^>]*>|<br\b[^>]*>)\s*(?:(?:<(?:strong|b|em|span)\b[^>]*>\s*)*)(?:THE\s+)?LUNARA\s+(?:FILM\s+)?DEBRIEF\s*:?\s*(?:(?:<\/(?:strong|b|em|span)>\s*)*)(?:<br\b|<\/(?:p|div)\s*>)/iu',
			'/^\s*(?:THE\s+)?LUNARA\s+(?:FILM\s+)?DEBRIEF\s*:?\s*$/imu',
		);
		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $text, $match, PREG_OFFSET_CAPTURE ) ) {
				$offset = (int) $match[0][1];
				if ( null === $cut || $offset < $cut ) {
					$cut = $offset;
				}
			}
		}
		if ( null !== $cut ) {
			$text = substr( $text, 0, $cut );
		}

		return $text;
	}

	/**
	 * Count UTF-8 prose words in a Review body after stripping comments,
	 * shortcodes, scripts/styles, markup, and any inline Debrief block.
	 *
	 * @param mixed $content Raw Review body HTML or plain text.
	 * @return int
	 */
	public static function count_words( $content ) {
		$text = self::strip_inline_debrief( $content );
		if ( '' === trim( $text ) ) {
			return 0;
		}

		$text = (string) preg_replace( '/<(script|style)\b[^>]*>.*?<\/\1\s*>/is', ' ', $text );
		if ( function_exists( 'strip_shortcodes' ) ) {
			$text = strip_shortcodes( $text );
		}
		// Strip enclosing bodies of known WordPress and Lunara Film shortcodes
		// so standalone PHP and browser JS agree with strip_shortcodes().
		$text = (string) preg_replace(
			'/\[(caption|wp_caption|embed|audio|video|playlist|lunara_debrief|lunara_pair_it_with)(?:\s[^\]]*)?\].*?\[\/\1\]/is',
			' ',
			$text
		);
		// Fallback shortcode-tag stripping for standalone harnesses or unregistered tags.
		$text = (string) preg_replace( '/\[\/[a-z][a-z0-9_-]*\]/i', ' ', $text );
		$text = (string) preg_replace(
			'/\[[a-z][a-z0-9_-]*(?:\s+[a-z0-9_-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s\]]+))+\s*\/?\]/i',
			' ',
			$text
		);
		$text = (string) preg_replace(
			'/\[(?:gallery|caption|wp_caption|audio|video|playlist|embed|[a-z][a-z0-9-]*_[a-z0-9_-]*)(?:\s[^\]]*)?\]/i',
			' ',
			$text
		);

		$text = (string) preg_replace(
			'/<\/?(?:p|div|li|ul|ol|h[1-6]|blockquote|section|article|header|footer|aside|nav|tr|td|th|dt|dd|figcaption|figure|pre|hr|br)\b[^>]*>/i',
			' ',
			$text
		);
		$text = strip_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = self::scrub_utf8( $text );

		$count = preg_match_all( "/[\p{L}\p{N}]+(?:['\x{2019}\-][\p{L}\p{N}]+)*/u", $text, $matches );
		return false === $count ? 0 : (int) $count;
	}

	/**
	 * Validate a Review score against the locked 0–5 half-star scale.
	 *
	 * Numeric zero ('0' and '0.0') is explicitly valid. Booleans, non-scalars,
	 * NUL bytes, and non-half-star decimals are rejected.
	 *
	 * @param mixed $raw Raw score value.
	 * @return array<string,mixed>
	 */
	public static function validate_score( $raw ) {
		if ( null === $raw || '' === $raw ) {
			return array(
				'valid'   => false,
				'raw'     => '',
				'value'   => null,
				'display' => '',
				'code'    => 'missing',
				'message' => __( 'Add a 0–5 half-star review score (0.0 through 5.0).', 'lunara-core' ),
			);
		}

		if ( ! is_scalar( $raw ) || is_bool( $raw ) ) {
			return array(
				'valid'   => false,
				'raw'     => '',
				'value'   => null,
				'display' => '',
				'code'    => 'invalid_format',
				'message' => __( 'Score must be a number from 0 to 5 in half-star steps (for example 0, 3.5, or 5).', 'lunara-core' ),
			);
		}

		$string = (string) $raw;
		if ( false !== strpos( $string, "\0" ) ) {
			return array(
				'valid'   => false,
				'raw'     => trim( str_replace( "\0", '', $string ), " \t\n\r\v\f" ),
				'value'   => null,
				'display' => '',
				'code'    => 'invalid_format',
				'message' => __( 'Score must be a number from 0 to 5 in half-star steps (for example 0, 3.5, or 5).', 'lunara-core' ),
			);
		}

		$trimmed = trim( $string, " \t\n\r\v\f" );
		if ( '' === $trimmed ) {
			return array(
				'valid'   => false,
				'raw'     => '',
				'value'   => null,
				'display' => '',
				'code'    => 'missing',
				'message' => __( 'Add a 0–5 half-star review score (0.0 through 5.0).', 'lunara-core' ),
			);
		}

		if ( ! preg_match( '/^(?:0*[0-4](?:\.[05]0*)?|0*5(?:\.0+)?)$/', $trimmed ) ) {
			$is_numeric_like = 1 === preg_match( '/^-?\d+(?:\.\d+)?$/', $trimmed );
			return array(
				'valid'   => false,
				'raw'     => $trimmed,
				'value'   => null,
				'display' => '',
				'code'    => $is_numeric_like ? 'out_of_range' : 'invalid_format',
				'message' => $is_numeric_like
					? __( 'Score must be between 0 and 5 in 0.5-star increments.', 'lunara-core' )
					: __( 'Score must be a number from 0 to 5 in half-star steps (for example 0, 3.5, or 5).', 'lunara-core' ),
			);
		}

		$value = (float) $trimmed;

		return array(
			'valid'   => true,
			'raw'     => $trimmed,
			'value'   => $value,
			'display' => self::format_score( $value ),
			'code'    => 'valid',
			'message' => '',
		);
	}

	/**
	 * Validate a Review's IMDb title ID (bare tt\d{6,10} or canonical IMDb title URL).
	 *
	 * @param mixed $raw Raw IMDb ID or canonical IMDb title URL.
	 * @return array<string,mixed>
	 */
	public static function validate_imdb_id( $raw ) {
		if ( null === $raw || '' === $raw ) {
			return array(
				'valid'      => false,
				'raw'        => '',
				'normalized' => '',
				'code'       => 'missing',
				'message'    => __( 'Add a valid IMDb title ID (tt followed by 6–10 digits).', 'lunara-core' ),
			);
		}

		if ( ! is_scalar( $raw ) || is_bool( $raw ) ) {
			return array(
				'valid'      => false,
				'raw'        => '',
				'normalized' => '',
				'code'       => 'invalid',
				'message'    => __( 'IMDb title ID must match tt followed by 6–10 digits.', 'lunara-core' ),
			);
		}

		$string = (string) $raw;
		if ( false !== strpos( $string, "\0" ) ) {
			return array(
				'valid'      => false,
				'raw'        => trim( str_replace( "\0", '', $string ), " \t\n\r\v\f" ),
				'normalized' => '',
				'code'       => 'invalid',
				'message'    => __( 'IMDb title ID must match tt followed by 6–10 digits.', 'lunara-core' ),
			);
		}

		$trimmed = trim( $string, " \t\n\r\v\f" );
		if ( '' === $trimmed ) {
			return array(
				'valid'      => false,
				'raw'        => '',
				'normalized' => '',
				'code'       => 'missing',
				'message'    => __( 'Add a valid IMDb title ID (tt followed by 6–10 digits).', 'lunara-core' ),
			);
		}

		$normalized = self::parse_strict_imdb_id( $trimmed );
		if ( '' === $normalized ) {
			return array(
				'valid'      => false,
				'raw'        => $trimmed,
				'normalized' => '',
				'code'       => 'invalid',
				'message'    => __( 'IMDb title ID must match tt followed by 6–10 digits.', 'lunara-core' ),
			);
		}

		return array(
			'valid'      => true,
			'raw'        => $trimmed,
			'normalized' => $normalized,
			'code'       => 'valid',
			'message'    => '',
		);
	}

	/**
	 * Evaluate Press & Debrief Readiness for a Review without writing anything.
	 *
	 * Required checks (4):
	 *  1. debrief    — 3-of-3 unique, publicly renderable companion pairings + reasons (no self-pairing)
	 *  2. word_count — at least 300 UTF-8 prose words (NTFCA/DFWFCA minimum)
	 *  3. score      — valid 0–5 half-star rating ('0' and '0.0' valid)
	 *  4. imdb_id    — valid IMDb tt-ID (tt\d{6,10})
	 *
	 * Advisory check (1, never blocks readiness):
	 *  5. screening_note — optional _lunara_screening_note disclosure
	 *
	 * @param int                 $review_id Review post ID (0 allowed with overrides).
	 * @param array<string,mixed> $overrides Optional overrides: post_content/content, score, imdb_title_id/imdb_id, screening_note, debrief_record.
	 * @return array<string,mixed>
	 */
	public static function evaluate( $review_id, $overrides = array() ) {
		$review_id = absint( $review_id );
		$overrides = is_array( $overrides ) ? $overrides : array();

		if ( array_key_exists( 'post_content', $overrides ) ) {
			$content = is_scalar( $overrides['post_content'] ) && ! is_bool( $overrides['post_content'] ) ? (string) $overrides['post_content'] : '';
		} elseif ( array_key_exists( 'content', $overrides ) ) {
			$content = is_scalar( $overrides['content'] ) && ! is_bool( $overrides['content'] ) ? (string) $overrides['content'] : '';
		} elseif ( $review_id > 0 && function_exists( 'get_post' ) ) {
			$post    = get_post( $review_id );
			$content = is_object( $post ) && isset( $post->post_content ) ? (string) $post->post_content : '';
		} elseif ( $review_id > 0 && function_exists( 'get_post_field' ) ) {
			$content = (string) get_post_field( 'post_content', $review_id );
		} else {
			$content = '';
		}

		if ( array_key_exists( 'score', $overrides ) ) {
			$raw_score = $overrides['score'];
		} else {
			$raw_score = $review_id > 0 ? Lunara_Review_Metadata::read( $review_id, '_lunara_score' ) : '';
		}

		if ( array_key_exists( 'imdb_title_id', $overrides ) ) {
			$raw_imdb = $overrides['imdb_title_id'];
		} elseif ( array_key_exists( 'imdb_id', $overrides ) ) {
			$raw_imdb = $overrides['imdb_id'];
		} else {
			$raw_imdb = $review_id > 0 ? Lunara_Review_Metadata::read( $review_id, '_lunara_imdb_title_id' ) : '';
		}

		if ( array_key_exists( 'screening_note', $overrides ) ) {
			$raw_screening = is_scalar( $overrides['screening_note'] ) && ! is_bool( $overrides['screening_note'] ) ? (string) $overrides['screening_note'] : '';
		} elseif ( $review_id > 0 && function_exists( 'get_post_meta' ) ) {
			$meta_screening = get_post_meta( $review_id, '_lunara_screening_note', true );
			$raw_screening  = is_scalar( $meta_screening ) && ! is_bool( $meta_screening ) ? (string) $meta_screening : '';
		} else {
			$raw_screening = '';
		}

		if ( array_key_exists( 'debrief_record', $overrides ) && is_array( $overrides['debrief_record'] ) ) {
			$record = Lunara_Debrief_Contract::normalize_record( $overrides['debrief_record'] );
		} elseif ( $review_id > 0 ) {
			$record = Lunara_Debrief_Contract::record_from_review( $review_id );
		} else {
			$record = Lunara_Debrief_Contract::normalize_record( array() );
		}

		$score_result = self::validate_score( $raw_score );
		$imdb_result  = self::validate_imdb_id( $raw_imdb );
		$word_count   = self::count_words( $content );
		$words_passed = $word_count >= self::MIN_WORDS;

		// Check 1: 3-of-3 Debrief pairings.
		$reviewed_film = $record['reviewed_film'];
		if ( ! empty( $reviewed_film['movie_id'] ) && '' === $reviewed_film['imdb_title_id'] ) {
			$hydrated_reviewed = Lunara_Debrief_Contract::movie_reference( $reviewed_film['movie_id'], $review_id );
			if ( ! empty( $hydrated_reviewed['movie_id'] ) ) {
				$reviewed_film = $hydrated_reviewed;
			}
		}
		$source_identities = Lunara_Debrief_Contract::film_identity_keys( $reviewed_film );
		if ( $imdb_result['valid'] && '' !== $imdb_result['normalized'] ) {
			$source_identities[] = 'imdb:' . $imdb_result['normalized'];
			$source_identities   = array_values( array_unique( $source_identities ) );
		}

		$pairings_by_role = array();
		foreach ( $record['pairings'] as $pairing ) {
			if ( is_array( $pairing ) && ! empty( $pairing['role'] ) ) {
				$pairings_by_role[ $pairing['role'] ] = $pairing;
			}
		}

		$seen_identities = array();
		$paired_count    = 0;
		$missing_roles   = array();
		$missing_labels  = array();
		$debrief_issues  = array();
		$role_details    = array();

		foreach ( Lunara_Debrief_Contract::roles() as $role => $definition ) {
			$label   = $definition['label'];
			$pairing = isset( $pairings_by_role[ $role ] ) ? $pairings_by_role[ $role ] : Lunara_Debrief_Contract::empty_pairing( $role );
			$film    = $pairing['film'];
			if ( ! empty( $film['movie_id'] ) && '' === $film['imdb_title_id'] ) {
				$hydrated_film = Lunara_Debrief_Contract::movie_reference( $film['movie_id'], $review_id );
				if ( ! empty( $hydrated_film['movie_id'] ) ) {
					$film = $hydrated_film;
				}
			}
			$reason      = self::trim_unicode_whitespace( Lunara_Debrief_Contract::reason_text( $pairing['editorial_reason'] ?? '' ) );
			$identities  = Lunara_Debrief_Contract::film_identity_keys( $film );
			$role_issues = array();

			if ( empty( $identities ) ) {
				/* translators: %s: Canonical Debrief role label. */
				$role_issues[] = sprintf( __( '%s needs a companion film.', 'lunara-core' ), $label );
			} else {
				if ( ! Lunara_Debrief_Contract::is_named_film( $film ) ) {
					/* translators: %s: Canonical Debrief role label. */
					$role_issues[] = sprintf( __( '%s needs the IMDb ID of its film, in the note or in a Film Dossier.', 'lunara-core' ), $label );
				}
				if ( '' !== Lunara_Debrief_Contract::other_film_in_note( array_merge( $pairing, array( 'film' => $film ) ) ) ) {
					/* translators: %s: Canonical Debrief role label. */
					$role_issues[] = sprintf( __( '%s has a chosen film that is not the film of its note.', 'lunara-core' ), $label );
				}
				if ( ! empty( array_intersect( $identities, $source_identities ) ) ) {
					/* translators: %s: Canonical Debrief role label. */
					$role_issues[] = sprintf( __( '%s cannot pair the reviewed film with itself.', 'lunara-core' ), $label );
				}
				if ( ! empty( array_intersect( $identities, array_keys( $seen_identities ) ) ) ) {
					/* translators: %s: Canonical Debrief role label. */
					$role_issues[] = sprintf( __( '%s repeats a film already used in another pairing.', 'lunara-core' ), $label );
				}
				foreach ( $identities as $identity_key ) {
					$seen_identities[ $identity_key ] = $role;
				}
			}

			if ( '' === $reason ) {
				/* translators: %s: Canonical Debrief role label. */
				$role_issues[] = sprintf( __( '%s needs an editorial reason.', 'lunara-core' ), $label );
			}

			if ( empty( $role_issues ) ) {
				++$paired_count;
			} else {
				$missing_roles[]  = $role;
				$missing_labels[] = $label;
				foreach ( $role_issues as $issue_message ) {
					$debrief_issues[] = $issue_message;
				}
			}

			$role_details[ $role ] = array(
				'role'     => $role,
				'label'    => $label,
				'complete' => empty( $role_issues ),
				'issues'   => $role_issues,
			);
		}

		$debrief_passed = ( 3 === $paired_count && empty( $debrief_issues ) );
		$debrief_summary = $debrief_passed
			? __( '3 of 3 pairings complete (Theme Echo, Counter Program, Career Context)', 'lunara-core' )
			: sprintf(
				/* translators: 1: paired count, 2: comma-separated role labels. */
				__( '%1$d of 3 pairings complete — needs %2$s', 'lunara-core' ),
				$paired_count,
				implode( ', ', $missing_labels )
			);

		$words_issues = array();
		if ( $words_passed ) {
			$words_summary = sprintf(
				/* translators: 1: word count, 2: minimum word count. */
				__( '%1$d words (meets %2$d-word press minimum)', 'lunara-core' ),
				$word_count,
				self::MIN_WORDS
			);
		} else {
			$shortfall     = self::MIN_WORDS - $word_count;
			$words_summary = sprintf(
				/* translators: 1: word count, 2: minimum word count, 3: words remaining. */
				__( '%1$d / %2$d words (%3$d more needed)', 'lunara-core' ),
				$word_count,
				self::MIN_WORDS,
				$shortfall
			);
			$words_issues[] = sprintf(
				/* translators: 1: word count, 2: minimum word count. */
				__( 'Review body has %1$d words; at least %2$d words are needed for press accreditation standards.', 'lunara-core' ),
				$word_count,
				self::MIN_WORDS
			);
		}

		$score_issues = $score_result['valid'] ? array() : array( $score_result['message'] );
		if ( $score_result['valid'] ) {
			$score_summary = sprintf(
				/* translators: %s: formatted score such as 4.5/5. */
				__( '%s (valid 0–5 half-star scale)', 'lunara-core' ),
				$score_result['display']
			);
		} elseif ( 'missing' === $score_result['code'] ) {
			$score_summary = __( 'Missing — enter 0 to 5 in 0.5 steps', 'lunara-core' );
		} elseif ( '' === $score_result['raw'] ) {
			$score_summary = __( 'Invalid — use 0 to 5 in 0.5 steps', 'lunara-core' );
		} else {
			$score_summary = sprintf(
				/* translators: %s: invalid score string. */
				__( 'Invalid ("%s") — use 0 to 5 in 0.5 steps', 'lunara-core' ),
				$score_result['raw']
			);
		}

		$imdb_issues = $imdb_result['valid'] ? array() : array( $imdb_result['message'] );
		if ( $imdb_result['valid'] ) {
			$imdb_summary = sprintf(
				/* translators: %s: normalized IMDb ID. */
				__( '%s verified', 'lunara-core' ),
				$imdb_result['normalized']
			);
		} elseif ( 'missing' === $imdb_result['code'] ) {
			$imdb_summary = __( 'Missing IMDb title ID', 'lunara-core' );
		} elseif ( '' === $imdb_result['raw'] ) {
			$imdb_summary = __( 'Invalid — use tt followed by 6–10 digits', 'lunara-core' );
		} else {
			$imdb_summary = sprintf(
				/* translators: %s: invalid IMDb ID input. */
				__( 'Invalid ("%s") — use tt followed by 6–10 digits', 'lunara-core' ),
				$imdb_result['raw']
			);
		}

		$screening_trimmed = self::trim_unicode_whitespace( $raw_screening );
		$has_screening     = '' !== $screening_trimmed;

		$checks = array(
			'debrief'        => array(
				'key'           => 'debrief',
				'label'         => __( '3-of-3 Debrief Pairings', 'lunara-core' ),
				'required'      => true,
				'passed'        => $debrief_passed,
				'status'        => $debrief_passed ? 'pass' : 'fail',
				'summary'       => $debrief_summary,
				'issues'        => $debrief_issues,
				'paired_count'  => $paired_count,
				'missing_roles' => $missing_roles,
				'roles'         => $role_details,
				'target_tab'    => 'debrief',
			),
			'word_count'     => array(
				'key'        => 'word_count',
				'label'      => __( 'Review Length (300+ Words)', 'lunara-core' ),
				'required'   => true,
				'passed'     => $words_passed,
				'status'     => $words_passed ? 'pass' : 'fail',
				'summary'    => $words_summary,
				'issues'     => $words_issues,
				'count'      => $word_count,
				'min'        => self::MIN_WORDS,
				'target_tab' => 'editor',
			),
			'score'          => array(
				'key'        => 'score',
				'label'      => __( '0–5 Half-Star Score', 'lunara-core' ),
				'required'   => true,
				'passed'     => $score_result['valid'],
				'status'     => $score_result['valid'] ? 'pass' : 'fail',
				'summary'    => $score_summary,
				'issues'     => $score_issues,
				'raw'        => $score_result['raw'],
				'value'      => $score_result['value'],
				'display'    => $score_result['display'],
				'target_tab' => 'details',
			),
			'imdb_id'        => array(
				'key'        => 'imdb_id',
				'label'      => __( 'IMDb Title ID', 'lunara-core' ),
				'required'   => true,
				'passed'     => $imdb_result['valid'],
				'status'     => $imdb_result['valid'] ? 'pass' : 'fail',
				'summary'    => $imdb_summary,
				'issues'     => $imdb_issues,
				'raw'        => $imdb_result['raw'],
				'normalized' => $imdb_result['normalized'],
				'target_tab' => 'details',
			),
			'screening_note' => array(
				'key'        => 'screening_note',
				'label'      => __( 'Screening / Embargo Disclosure', 'lunara-core' ),
				'required'   => false,
				'passed'     => $has_screening,
				'present'    => $has_screening,
				'status'     => $has_screening ? 'pass' : 'advisory',
				'summary'    => $has_screening
					? __( 'Disclosure recorded', 'lunara-core' )
					: __( 'Optional — none recorded', 'lunara-core' ),
				'issues'     => array(),
				'value'      => $screening_trimmed,
				'target_tab' => 'details',
			),
		);

		$passed_required = 0;
		$total_required  = 0;
		$missing         = array();

		foreach ( $checks as $check ) {
			if ( ! $check['required'] ) {
				continue;
			}
			++$total_required;
			if ( $check['passed'] ) {
				++$passed_required;
			} else {
				foreach ( $check['issues'] as $message ) {
					$missing[] = $message;
				}
			}
		}

		return array(
			'review_id'       => $review_id,
			'ready'           => $passed_required === $total_required,
			'passed_required' => $passed_required,
			'total_required'  => $total_required,
			'paired_count'    => $paired_count,
			'missing_roles'   => $missing_roles,
			'word_count'      => $word_count,
			'min_words'       => self::MIN_WORDS,
			'checks'          => $checks,
			'missing'         => $missing,
		);
	}

	/**
	 * Per-user transient key for one Review's publish readiness notice.
	 *
	 * @param int $review_id Review post ID.
	 * @return string
	 */
	public static function notice_key( $review_id ) {
		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		return 'lunara_review_readiness_' . absint( $review_id ) . '_' . $user_id;
	}

	/**
	 * Record a non-destructive warning notice when a Review is published or
	 * scheduled while Press & Debrief Readiness items remain open.
	 *
	 * Never changes post_status and never writes post meta.
	 *
	 * @param int          $post_id Review post ID.
	 * @param WP_Post|null $post    Saved post object.
	 * @param bool         $update  Whether this is an existing post update.
	 */
	public static function record_publish_notice( $post_id, $post = null, $update = false ) {
		unset( $update );

		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) )
			|| ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) )
		) {
			return;
		}
		if ( class_exists( 'Lunara_Review_Draft_Import_Admin', false ) && Lunara_Review_Draft_Import_Admin::is_harvesting() ) {
			return;
		}
		if ( isset( $_POST['post_ID'] ) && ! Lunara_Form_Copy::is_form_of( $post_id ) ) {
			return;
		}

		// Re-read the current post after priority-40 inline Debrief harvest.
		$fresh       = function_exists( 'get_post' ) ? get_post( $post_id ) : $post;
		$post_type   = is_object( $fresh ) && isset( $fresh->post_type )
			? (string) $fresh->post_type
			: ( function_exists( 'get_post_type' ) ? (string) get_post_type( $post_id ) : '' );
		$post_status = is_object( $fresh ) && isset( $fresh->post_status )
			? (string) $fresh->post_status
			: ( function_exists( 'get_post_status' ) ? (string) get_post_status( $post_id ) : '' );

		if ( 'review' !== $post_type ) {
			return;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$key = self::notice_key( $post_id );
		if ( ! in_array( $post_status, array( 'publish', 'future' ), true ) ) {
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( $key );
			}
			return;
		}

		$report = self::evaluate( $post_id );
		if ( $report['ready'] ) {
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( $key );
			}
			return;
		}

		if ( function_exists( 'set_transient' ) ) {
			set_transient(
				$key,
				array(
					'status'          => $post_status,
					'passed_required' => $report['passed_required'],
					'total_required'  => $report['total_required'],
					'paired_count'    => $report['paired_count'],
					'word_count'      => $report['word_count'],
					'messages'        => $report['missing'],
				),
				self::NOTICE_TTL
			);
		}
	}

	/**
	 * Print and clear the one-time non-destructive publish readiness notice.
	 */
	public static function render_publish_notice() {
		if ( ! function_exists( 'get_current_screen' ) || ! function_exists( 'get_transient' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'review' !== ( $screen->post_type ?? '' ) || 'post' !== ( $screen->base ?? '' ) ) {
			return;
		}

		$raw_post = isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ? $_GET['post'] : '';
		if ( function_exists( 'wp_unslash' ) ) {
			$raw_post = wp_unslash( $raw_post );
		}
		$review_id = absint( $raw_post );
		if ( ! $review_id ) {
			return;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $review_id ) ) {
			return;
		}

		$key    = self::notice_key( $review_id );
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || empty( $notice['messages'] ) || ! is_array( $notice['messages'] ) ) {
			return;
		}

		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $key );
		}

		$headline = 'future' === ( $notice['status'] ?? '' )
			? __( 'Lunara Film Press & Debrief Readiness: this Review was scheduled as requested, with press-readiness items still open.', 'lunara-core' )
			: __( 'Lunara Film Press & Debrief Readiness: this Review was published as requested, with press-readiness items still open.', 'lunara-core' );

		echo '<div class="notice notice-warning is-dismissible lunara-review-readiness-notice">';
		echo '<p><strong>' . esc_html( $headline ) . '</strong></p>';
		echo '<ul>';
		foreach ( $notice['messages'] as $message ) {
			echo '<li>' . esc_html( (string) $message ) . '</li>';
		}
		echo '</ul>';
		echo '</div>';
	}

	/**
	 * Match a strict IMDb title ID or canonical IMDb title URL against the
	 * entire trimmed value.
	 *
	 * @param string $trimmed Trimmed input string with no NUL bytes.
	 * @return string Normalized lowercase tt-ID, or empty string if invalid.
	 */
	private static function parse_strict_imdb_id( $trimmed ) {
		// A copied ID can end with the period of its sentence.
		if ( preg_match( '/^(tt\d{6,10})\.?$/i', $trimmed, $match ) ) {
			return strtolower( $match[1] );
		}

		if ( preg_match( '#^https?://(?:(?:www|m)\.)?imdb\.com/title/(tt\d{6,10})(?:/(?:[^\s]*)?|\?[^\s]*)?$#i', $trimmed, $match ) ) {
			return strtolower( $match[1] );
		}

		return '';
	}

	/**
	 * Repair or scrub invalid UTF-8 byte sequences in pure PHP so /u PCRE
	 * calls never fail with PREG_BAD_UTF8_ERROR, even when mbstring and iconv
	 * are disabled.
	 *
	 * @param string $text Raw string.
	 * @return string Valid UTF-8 string.
	 */
	private static function scrub_utf8( $text ) {
		if ( '' === $text || 1 === preg_match( '//u', $text ) ) {
			return $text;
		}

		$scrubbed = preg_replace_callback(
			'/[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}|([\x80-\xFF])/',
			static function ( $match ) {
				if ( ! isset( $match[1] ) ) {
					return $match[0];
				}
				static $cp1252_punct = array(
					0x91 => "\xE2\x80\x98",
					0x92 => "\xE2\x80\x99",
					0x93 => "\xE2\x80\x9C",
					0x94 => "\xE2\x80\x9D",
					0x96 => "\xE2\x80\x93",
					0x97 => "\xE2\x80\x94",
				);
				$byte = ord( $match[1] );
				return isset( $cp1252_punct[ $byte ] ) ? $cp1252_punct[ $byte ] : ' ';
			},
			$text
		);

		if ( is_string( $scrubbed ) && 1 === preg_match( '//u', $scrubbed ) ) {
			return $scrubbed;
		}

		return (string) preg_replace( '/[\x80-\xFF]+/', ' ', $text );
	}

	/**
	 * Trim ASCII whitespace, Unicode space separators (\p{Z}), and invisible
	 * format characters (\p{Cf}) from both ends of a text value.
	 *
	 * @param mixed $value Raw string value.
	 * @return string
	 */
	private static function trim_unicode_whitespace( $value ) {
		if ( ! is_scalar( $value ) || is_bool( $value ) ) {
			return '';
		}
		$text = self::scrub_utf8( (string) $value );
		return (string) preg_replace( '/^[\s\p{Z}\p{Cf}]+|[\s\p{Z}\p{Cf}]+$/u', '', $text );
	}

	/**
	 * Format a validated 0–5 half-star numeric score cleanly (e.g. 0/5, 3.5/5, 5/5).
	 *
	 * @param float $value Validated numeric score.
	 * @return string
	 */
	private static function format_score( $value ) {
		$is_whole = abs( $value - round( $value ) ) < 1e-9;
		return ( $is_whole ? (string) (int) round( $value ) : number_format( $value, 1, '.', '' ) ) . '/5';
	}
}
