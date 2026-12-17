<?php
/**
 * Visual Image Framing, Per-Slot Focal Studio & Non-Destructive Crop Engine.
 *
 * Gives Reviews, Journal dispatches, Posts, Film Dossiers, Talent Profiles, and
 * Media Library attachments click-to-focus focal-point coordinates (X/Y), zoom
 * scale, fit mode (Full Bleed vs Full Frame), per-slot framing overrides, and
 * non-destructive server-side cropping/resizing via wp_get_image_editor()
 * obeying Unison #1 (zero upscaling past measured source dimensions).
 *
 * @package Lunara_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Lunara_Image_Framing {

	const NONCE_ACTION      = 'lunara_image_framing_save';
	const NONCE_NAME        = 'lunara_image_framing_nonce';
	const CROP_NONCE_ACTION = 'lunara_image_framing_crop';
	const AJAX_CROP_ACTION  = 'lunara_crop_image';
	const REST_NAMESPACE    = 'lunara/v1';
	const REST_CROP_ROUTE   = '/image-framing/crop';

	const META_FOCAL_X = '_lunara_focal_x';
	const META_FOCAL_Y = '_lunara_focal_y';
	const META_ZOOM    = '_lunara_image_zoom';
	const META_FIT     = '_lunara_image_fit';
	const META_SLOTS   = '_lunara_image_framing_slots';
	const META_CROPS   = '_lunara_image_crops';

	const DEFAULT_X    = 50;
	const DEFAULT_Y    = 30;
	const DEFAULT_ZOOM = 100;
	const DEFAULT_FIT  = 'cover';

	/**
	 * Post types that receive the visual framing studio and REST meta.
	 *
	 * @return array<int,string>
	 */
	public static function supported_post_types() {
		return array( 'review', 'journal', 'post', 'movie', 'person', 'attachment' );
	}

	/**
	 * Canonical public/editorial framing slot slugs.
	 *
	 * @return array<int,string>
	 */
	public static function canonical_slots() {
		return array(
			'hero_banner',
			'card',
			'journal_hero',
			'context_shot',
			'visual_evidence',
			'thematic_echo',
			'featured',
		);
	}

	/**
	 * Supported crop aspect ratio keys mapped to [width, height] ratios.
	 *
	 * @return array<string,array{0:int,1:int}|null>
	 */
	public static function aspect_ratios() {
		return array(
			'16:9'  => array( 16, 9 ),
			'4:3'   => array( 4, 3 ),
			'2:3'   => array( 2, 3 ),
			'3:4'   => array( 3, 4 ),
			'1:1'   => array( 1, 1 ),
			'16:10' => array( 16, 10 ),
			'custom' => null,
		);
	}

	/**
	 * Internal sanitize_key wrapper safe inside minimal test harnesses.
	 *
	 * @param mixed $value Raw input.
	 * @return string
	 */
	private static function clean_key( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$str = (string) $value;
		if ( function_exists( 'sanitize_key' ) ) {
			return sanitize_key( $str );
		}
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $str ) );
	}

	/**
	 * Internal absint wrapper safe inside minimal test harnesses.
	 *
	 * @param mixed $value Raw input.
	 * @return int
	 */
	private static function to_absint( $value ) {
		if ( function_exists( 'absint' ) ) {
			return absint( $value );
		}
		return is_scalar( $value ) ? abs( (int) $value ) : 0;
	}

	/**
	 * Internal wp_unslash wrapper safe inside minimal test harnesses.
	 *
	 * @param mixed $value Raw input.
	 * @return mixed
	 */
	private static function unslash( $value ) {
		return function_exists( 'wp_unslash' ) ? wp_unslash( $value ) : $value;
	}

	/**
	 * Internal esc_url_raw wrapper safe inside minimal test harnesses.
	 *
	 * @param mixed $value Raw URL.
	 * @return string
	 */
	private static function clean_url( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$url = trim( (string) $value );
		if ( '' === $url ) {
			return '';
		}
		if ( function_exists( 'esc_url_raw' ) ) {
			$url = (string) esc_url_raw( $url );
		}
		if ( '' === $url || preg_match( '#^(javascript|data|vbscript):#i', $url ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Internal JSON encoder wrapper safe inside minimal test harnesses.
	 *
	 * @param mixed $data Value to encode.
	 * @return string
	 */
	private static function encode_json( $data ) {
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $data ) : json_encode( $data );
		return is_string( $json ) ? $json : '{}';
	}

	/**
	 * Construct a WP_Error or structured fallback error when WP_Error is absent.
	 *
	 * @param string               $code    Error code.
	 * @param string               $message Human message.
	 * @param array<string,mixed>  $data    Optional error data.
	 * @return WP_Error|array<string,mixed>
	 */
	private static function make_error( $code, $message, $data = array() ) {
		if ( class_exists( 'WP_Error' ) ) {
			return new WP_Error( $code, $message, $data );
		}
		return array(
			'error'   => true,
			'code'    => $code,
			'message' => $message,
			'data'    => $data,
		);
	}

	/**
	 * Check whether a value is an error object or fallback error array.
	 *
	 * @param mixed $value Candidate return value.
	 * @return bool
	 */
	private static function is_error_value( $value ) {
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $value ) ) {
			return true;
		}
		return is_array( $value ) && ! empty( $value['error'] ) && isset( $value['code'] );
	}

	/**
	 * Register WordPress hooks.
	 */
	public static function init() {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}

		add_action( 'init', array( __CLASS__, 'register_post_type_support' ), 25 );
		add_action( 'init', array( __CLASS__, 'register_meta' ), 30 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );

		foreach ( self::supported_post_types() as $post_type ) {
			if ( 'attachment' === $post_type ) {
				add_action( 'edit_attachment', array( __CLASS__, 'save_attachment' ), 25, 1 );
			} else {
				add_action( 'save_post_' . $post_type, array( __CLASS__, 'save' ), 25, 3 );
			}
		}

		add_action( 'delete_attachment', array( __CLASS__, 'cleanup_attachment_crops' ), 10, 1 );

		if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
			return;
		}

		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_enqueue_media', array( __CLASS__, 'enqueue_media_assets' ) );
		add_action( 'wp_ajax_' . self::AJAX_CROP_ACTION, array( __CLASS__, 'ajax_crop_image' ) );

		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'attachment_fields_to_edit' ), 20, 2 );
			add_filter( 'attachment_fields_to_save', array( __CLASS__, 'attachment_fields_to_save' ), 20, 2 );
		}
	}

	/**
	 * Ensure all supported post types expose custom-fields REST support for meta persistence.
	 */
	public static function register_post_type_support() {
		if ( ! function_exists( 'post_type_exists' ) || ! function_exists( 'add_post_type_support' ) ) {
			return;
		}

		foreach ( self::supported_post_types() as $post_type ) {
			if ( post_type_exists( $post_type ) ) {
				add_post_type_support( $post_type, 'custom-fields' );
			}
		}
	}

	/**
	 * Register framing meta keys for REST/editor portability across all 6 post types.
	 */
	public static function register_meta() {
		if ( ! function_exists( 'register_post_meta' ) ) {
			return;
		}

		$rect_schema = array(
			'type'       => 'object',
			'properties' => array(
				'x' => array( 'type' => 'integer', 'minimum' => 0 ),
				'y' => array( 'type' => 'integer', 'minimum' => 0 ),
				'w' => array( 'type' => 'integer', 'minimum' => 0 ),
				'h' => array( 'type' => 'integer', 'minimum' => 0 ),
			),
		);

		$slots_schema = array(
			'type'                 => 'object',
			'additionalProperties' => array(
				'type'       => 'object',
				'properties' => array(
					'focal_x'       => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 100 ),
					'focal_y'       => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 100 ),
					'zoom'          => array( 'type' => 'integer', 'minimum' => 100, 'maximum' => 160 ),
					'fit'           => array( 'type' => 'string', 'enum' => array( 'cover', 'contain' ) ),
					'aspect'        => array( 'type' => 'string' ),
					'attachment_id' => array( 'type' => 'integer', 'minimum' => 0 ),
					'crop_rect'     => $rect_schema,
					'crop_url'      => array( 'type' => 'string' ),
					'crop_width'    => array( 'type' => 'integer', 'minimum' => 0 ),
					'crop_height'   => array( 'type' => 'integer', 'minimum' => 0 ),
					'crop_file'     => array( 'type' => 'string' ),
				),
			),
		);

		$crops_schema = array(
			'type'                 => 'object',
			'additionalProperties' => array(
				'type'       => 'object',
				'properties' => array(
					'file'          => array( 'type' => 'string' ),
					'url'           => array( 'type' => 'string' ),
					'width'         => array( 'type' => 'integer', 'minimum' => 0 ),
					'height'        => array( 'type' => 'integer', 'minimum' => 0 ),
					'source_width'  => array( 'type' => 'integer', 'minimum' => 0 ),
					'source_height' => array( 'type' => 'integer', 'minimum' => 0 ),
					'crop_rect'     => $rect_schema,
					'focal_x'       => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 100 ),
					'focal_y'       => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 100 ),
					'zoom'          => array( 'type' => 'integer', 'minimum' => 100, 'maximum' => 160 ),
					'fit'           => array( 'type' => 'string', 'enum' => array( 'cover', 'contain' ) ),
					'aspect'        => array( 'type' => 'string' ),
					'updated_at'    => array( 'type' => 'string' ),
				),
			),
		);

		foreach ( self::supported_post_types() as $post_type ) {
			register_post_meta(
				$post_type,
				self::META_FOCAL_X,
				array(
					'type'              => 'integer',
					'single'            => true,
					'default'           => self::DEFAULT_X,
					'show_in_rest'      => true,
					'sanitize_callback' => array( __CLASS__, 'sanitize_focal_x' ),
					'auth_callback'     => array( __CLASS__, 'can_edit_meta' ),
				)
			);
			register_post_meta(
				$post_type,
				self::META_FOCAL_Y,
				array(
					'type'              => 'integer',
					'single'            => true,
					'default'           => self::DEFAULT_Y,
					'show_in_rest'      => true,
					'sanitize_callback' => array( __CLASS__, 'sanitize_focal_y' ),
					'auth_callback'     => array( __CLASS__, 'can_edit_meta' ),
				)
			);
			register_post_meta(
				$post_type,
				self::META_ZOOM,
				array(
					'type'              => 'integer',
					'single'            => true,
					'default'           => self::DEFAULT_ZOOM,
					'show_in_rest'      => true,
					'sanitize_callback' => array( __CLASS__, 'sanitize_zoom' ),
					'auth_callback'     => array( __CLASS__, 'can_edit_meta' ),
				)
			);
			register_post_meta(
				$post_type,
				self::META_FIT,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => self::DEFAULT_FIT,
					'show_in_rest'      => true,
					'sanitize_callback' => array( __CLASS__, 'sanitize_fit' ),
					'auth_callback'     => array( __CLASS__, 'can_edit_meta' ),
				)
			);
			register_post_meta(
				$post_type,
				self::META_SLOTS,
				array(
					'type'              => 'object',
					'single'            => true,
					'default'           => array(),
					'show_in_rest'      => array( 'schema' => $slots_schema ),
					'sanitize_callback' => array( __CLASS__, 'sanitize_framing_slots' ),
					'auth_callback'     => array( __CLASS__, 'can_edit_meta' ),
				)
			);

			if ( 'attachment' === $post_type ) {
				register_post_meta(
					'attachment',
					self::META_CROPS,
					array(
						'type'              => 'object',
						'single'            => true,
						'default'           => array(),
						'show_in_rest'      => array( 'schema' => $crops_schema ),
						'sanitize_callback' => array( __CLASS__, 'sanitize_image_crops' ),
						'auth_callback'     => array( __CLASS__, 'can_edit_meta' ),
					)
				);
			}
		}
	}

	/**
	 * Meta edit capability check supporting WordPress auth_callback signature.
	 *
	 * @param bool   $allowed  Default allowed flag.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id  Post ID.
	 * @param int    $user_id  User ID (optional).
	 * @return bool
	 */
	public static function can_edit_meta( $allowed = false, $meta_key = '', $post_id = 0, $user_id = 0 ) {
		unset( $allowed, $meta_key );
		$post_id = (int) $post_id;
		$user_id = (int) $user_id;

		if ( $user_id > 0 && function_exists( 'user_can' ) ) {
			return $post_id > 0 ? user_can( $user_id, 'edit_post', $post_id ) : user_can( $user_id, 'edit_posts' );
		}
		if ( ! function_exists( 'current_user_can' ) ) {
			return false;
		}
		return $post_id > 0 ? current_user_can( 'edit_post', $post_id ) : current_user_can( 'edit_posts' );
	}

	/**
	 * Normalize a framing slot slug and legacy aliases.
	 *
	 * @param mixed $slot Raw slot name.
	 * @return string Canonical slot slug or '' if invalid.
	 */
	public static function sanitize_slot( $slot ) {
		$key = str_replace( '-', '_', self::clean_key( $slot ) );
		if ( '' === $key ) {
			return '';
		}
		$aliases = array(
			'hero'       => 'hero_banner',
			'backdrop'   => 'hero_banner',
			'poster'     => 'card',
			'archive'    => 'card',
			'journal'    => 'journal_hero',
			'broadsheet' => 'journal_hero',
			'mobile'     => 'featured',
			'portrait'   => 'featured',
		);
		if ( isset( $aliases[ $key ] ) ) {
			$key = $aliases[ $key ];
		}
		return in_array( $key, self::canonical_slots(), true ) ? $key : '';
	}

	/**
	 * Normalize an aspect ratio key.
	 *
	 * @param mixed $aspect Raw aspect input.
	 * @return string Canonical aspect key (`16:9`, `4:3`, `2:3`, `3:4`, `1:1`, `16:10`, `custom`).
	 */
	public static function sanitize_aspect( $aspect ) {
		if ( ! is_scalar( $aspect ) ) {
			return 'custom';
		}
		$raw = strtolower( trim( (string) $aspect ) );
		$raw = str_replace( array( 'x', '-' ), ':', $raw );
		if ( 'freeform' === $raw || '' === $raw ) {
			return 'custom';
		}
		$ratios = self::aspect_ratios();
		return array_key_exists( $raw, $ratios ) ? $raw : 'custom';
	}

	/**
	 * Clamp focal X percentage (0..100).
	 *
	 * @param mixed $value Raw input.
	 * @return int
	 */
	public static function sanitize_focal_x( $value ) {
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) || ! is_numeric( $value ) ) {
			return self::DEFAULT_X;
		}
		return max( 0, min( 100, (int) round( (float) $value ) ) );
	}

	/**
	 * Clamp focal Y percentage (0..100).
	 *
	 * @param mixed $value Raw input.
	 * @return int
	 */
	public static function sanitize_focal_y( $value ) {
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) || ! is_numeric( $value ) ) {
			return self::DEFAULT_Y;
		}
		return max( 0, min( 100, (int) round( (float) $value ) ) );
	}

	/**
	 * Clamp zoom percentage (100..160).
	 *
	 * @param mixed $value Raw input.
	 * @return int
	 */
	public static function sanitize_zoom( $value ) {
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) || ! is_numeric( $value ) ) {
			return self::DEFAULT_ZOOM;
		}
		return max( 100, min( 160, (int) round( (float) $value ) ) );
	}

	/**
	 * Allowlist fit mode: cover (full bleed) or contain (full frame, no crop).
	 *
	 * @param mixed $value Raw input.
	 * @return string
	 */
	public static function sanitize_fit( $value ) {
		$v = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( in_array( $v, array( 'contain', 'full' ), true ) ) {
			return 'contain';
		}
		return 'cover';
	}

	/**
	 * Sanitize a relative uploads path, rejecting path traversal.
	 *
	 * @param mixed $path Relative file path.
	 * @return string
	 */
	private static function sanitize_relative_crop_file( $path ) {
		if ( ! is_scalar( $path ) ) {
			return '';
		}
		$clean = ltrim( str_replace( '\\', '/', trim( (string) $path ) ), '/' );
		if ( '' === $clean || false !== strpos( $clean, '..' ) || false !== strpos( $clean, "\0" ) ) {
			return '';
		}
		return $clean;
	}

	/**
	 * Sanitize a crop_rect {x, y, w, h} structure.
	 *
	 * @param mixed $rect Raw rectangle input.
	 * @return array{x:int,y:int,w:int,h:int}|array{}
	 */
	private static function sanitize_crop_rect( $rect ) {
		if ( is_object( $rect ) ) {
			$rect = (array) $rect;
		}
		if ( ! is_array( $rect ) ) {
			return array();
		}
		$w = isset( $rect['w'] ) && is_numeric( $rect['w'] ) ? max( 0, (int) round( (float) $rect['w'] ) ) : 0;
		$h = isset( $rect['h'] ) && is_numeric( $rect['h'] ) ? max( 0, (int) round( (float) $rect['h'] ) ) : 0;
		if ( $w <= 0 || $h <= 0 ) {
			return array();
		}
		$x = isset( $rect['x'] ) && is_numeric( $rect['x'] ) ? max( 0, (int) round( (float) $rect['x'] ) ) : 0;
		$y = isset( $rect['y'] ) && is_numeric( $rect['y'] ) ? max( 0, (int) round( (float) $rect['y'] ) ) : 0;

		return array(
			'x' => $x,
			'y' => $y,
			'w' => $w,
			'h' => $h,
		);
	}

	/**
	 * Sanitize per-slot framing overrides map (_lunara_image_framing_slots).
	 *
	 * @param mixed $value Raw slots object, associative array, or JSON string.
	 * @return array<string,array<string,mixed>>
	 */
	public static function sanitize_framing_slots( $value ) {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : array();
		} elseif ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( ! is_array( $value ) ) {
			return array();
		}

		$clean = array();
		foreach ( $value as $raw_slot => $raw_entry ) {
			$slot = self::sanitize_slot( $raw_slot );
			if ( '' === $slot ) {
				continue;
			}
			if ( is_object( $raw_entry ) ) {
				$raw_entry = (array) $raw_entry;
			}
			if ( ! is_array( $raw_entry ) ) {
				continue;
			}

			$entry = array();
			if ( isset( $raw_entry['focal_x'] ) && is_scalar( $raw_entry['focal_x'] ) && '' !== trim( (string) $raw_entry['focal_x'] ) && is_numeric( $raw_entry['focal_x'] ) ) {
				$entry['focal_x'] = self::sanitize_focal_x( $raw_entry['focal_x'] );
			}
			if ( isset( $raw_entry['focal_y'] ) && is_scalar( $raw_entry['focal_y'] ) && '' !== trim( (string) $raw_entry['focal_y'] ) && is_numeric( $raw_entry['focal_y'] ) ) {
				$entry['focal_y'] = self::sanitize_focal_y( $raw_entry['focal_y'] );
			}
			if ( isset( $raw_entry['zoom'] ) && is_scalar( $raw_entry['zoom'] ) && '' !== trim( (string) $raw_entry['zoom'] ) && is_numeric( $raw_entry['zoom'] ) ) {
				$entry['zoom'] = self::sanitize_zoom( $raw_entry['zoom'] );
			}
			if ( isset( $raw_entry['fit'] ) && is_scalar( $raw_entry['fit'] ) && '' !== trim( (string) $raw_entry['fit'] ) ) {
				$entry['fit'] = self::sanitize_fit( $raw_entry['fit'] );
			}
			if ( isset( $raw_entry['aspect'] ) && is_scalar( $raw_entry['aspect'] ) && '' !== trim( (string) $raw_entry['aspect'] ) ) {
				$entry['aspect'] = self::sanitize_aspect( $raw_entry['aspect'] );
			}
			if ( isset( $raw_entry['attachment_id'] ) ) {
				$att_id = self::to_absint( $raw_entry['attachment_id'] );
				if ( $att_id > 0 ) {
					$entry['attachment_id'] = $att_id;
				}
			}
			if ( isset( $raw_entry['crop_rect'] ) ) {
				$rect = self::sanitize_crop_rect( $raw_entry['crop_rect'] );
				if ( ! empty( $rect ) ) {
					$entry['crop_rect'] = $rect;
				}
			}
			if ( ! empty( $raw_entry['crop_url'] ) ) {
				$url = self::clean_url( $raw_entry['crop_url'] );
				if ( '' !== $url ) {
					$entry['crop_url'] = $url;
				}
			}
			if ( isset( $raw_entry['crop_width'] ) ) {
				$cw = self::to_absint( $raw_entry['crop_width'] );
				if ( $cw > 0 ) {
					$entry['crop_width'] = $cw;
				}
			}
			if ( isset( $raw_entry['crop_height'] ) ) {
				$ch = self::to_absint( $raw_entry['crop_height'] );
				if ( $ch > 0 ) {
					$entry['crop_height'] = $ch;
				}
			}
			if ( ! empty( $raw_entry['crop_file'] ) ) {
				$cf = self::sanitize_relative_crop_file( $raw_entry['crop_file'] );
				if ( '' !== $cf ) {
					$entry['crop_file'] = $cf;
				}
			}

			if ( ! empty( $entry ) ) {
				$clean[ $slot ] = $entry;
			}
		}

		return $clean;
	}

	/**
	 * Sanitize attachment crop derivatives map (_lunara_image_crops).
	 *
	 * @param mixed $value Raw crops object or associative array.
	 * @return array<string,array<string,mixed>>
	 */
	public static function sanitize_image_crops( $value ) {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : array();
		} elseif ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( ! is_array( $value ) ) {
			return array();
		}

		$clean = array();
		foreach ( $value as $raw_key => $raw_record ) {
			if ( is_object( $raw_record ) ) {
				$raw_record = (array) $raw_record;
			}
			if ( ! is_array( $raw_record ) || ! is_scalar( $raw_key ) ) {
				continue;
			}

			$key_str = trim( (string) $raw_key );
			$aspect_candidate = self::sanitize_aspect( $key_str );
			if ( 'custom' !== $aspect_candidate || 'custom' === strtolower( $key_str ) ) {
				$crop_key = $aspect_candidate;
			} else {
				$slot_candidate = self::sanitize_slot( $key_str );
				$crop_key       = '' !== $slot_candidate ? $slot_candidate : self::clean_key( $key_str );
			}
			if ( '' === $crop_key ) {
				continue;
			}

			$url  = self::clean_url( $raw_record['url'] ?? '' );
			$file = self::sanitize_relative_crop_file( $raw_record['file'] ?? '' );
			$src_w = self::to_absint( $raw_record['source_width'] ?? 0 );
			$src_h = self::to_absint( $raw_record['source_height'] ?? 0 );
			$w     = self::to_absint( $raw_record['width'] ?? 0 );
			$h     = self::to_absint( $raw_record['height'] ?? 0 );

			if ( $src_w > 0 && $w > $src_w ) {
				$w = $src_w;
			}
			if ( $src_h > 0 && $h > $src_h ) {
				$h = $src_h;
			}
			if ( '' === $url && '' === $file ) {
				continue;
			}

			$record = array(
				'file'          => $file,
				'url'           => $url,
				'width'         => $w,
				'height'        => $h,
				'source_width'  => $src_w,
				'source_height' => $src_h,
				'crop_rect'     => self::sanitize_crop_rect( $raw_record['crop_rect'] ?? array() ),
				'focal_x'       => self::sanitize_focal_x( $raw_record['focal_x'] ?? self::DEFAULT_X ),
				'focal_y'       => self::sanitize_focal_y( $raw_record['focal_y'] ?? self::DEFAULT_Y ),
				'zoom'          => self::sanitize_zoom( $raw_record['zoom'] ?? self::DEFAULT_ZOOM ),
				'fit'           => self::sanitize_fit( $raw_record['fit'] ?? self::DEFAULT_FIT ),
				'aspect'        => self::sanitize_aspect( $raw_record['aspect'] ?? $crop_key ),
				'updated_at'    => isset( $raw_record['updated_at'] ) && is_scalar( $raw_record['updated_at'] ) ? trim( (string) $raw_record['updated_at'] ) : '',
			);

			$clean[ $crop_key ] = $record;
		}

		return $clean;
	}

	/**
	 * Determine whether a post meta key actually exists on the object, avoiding
	 * WordPress register_post_meta() default-value false positives.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @return bool
	 */
	private static function has_stored_meta( $post_id, $key ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return false;
		}
		if ( function_exists( 'metadata_exists' ) ) {
			return (bool) metadata_exists( 'post', $post_id, $key );
		}
		$raw = get_post_meta( $post_id, $key, true );
		return '' !== $raw && null !== $raw && array() !== $raw;
	}

	/**
	 * Read post-global framing axes (only keys genuinely stored on $post_id).
	 *
	 * @param int $post_id Post or attachment ID.
	 * @return array<string,mixed>
	 */
	private static function read_global_axes( $post_id ) {
		$axes = array();
		if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return $axes;
		}
		if ( self::has_stored_meta( $post_id, self::META_FOCAL_X ) ) {
			$raw = get_post_meta( $post_id, self::META_FOCAL_X, true );
			if ( '' !== $raw && null !== $raw ) {
				$axes['focal_x'] = self::sanitize_focal_x( $raw );
			}
		}
		if ( self::has_stored_meta( $post_id, self::META_FOCAL_Y ) ) {
			$raw = get_post_meta( $post_id, self::META_FOCAL_Y, true );
			if ( '' !== $raw && null !== $raw ) {
				$axes['focal_y'] = self::sanitize_focal_y( $raw );
			}
		}
		if ( self::has_stored_meta( $post_id, self::META_ZOOM ) ) {
			$raw = get_post_meta( $post_id, self::META_ZOOM, true );
			if ( '' !== $raw && null !== $raw ) {
				$axes['zoom'] = self::sanitize_zoom( $raw );
			}
		}
		if ( self::has_stored_meta( $post_id, self::META_FIT ) ) {
			$raw = get_post_meta( $post_id, self::META_FIT, true );
			if ( '' !== $raw && null !== $raw ) {
				$axes['fit'] = self::sanitize_fit( $raw );
			}
		}
		return $axes;
	}

	/**
	 * Default aspect ratio for a given slot and post type.
	 *
	 * @param string $slot      Canonical slot slug.
	 * @param string $post_type Post type.
	 * @return string
	 */
	public static function default_aspect_for_slot( $slot, $post_type = '' ) {
		$slot = self::sanitize_slot( $slot );
		if ( 'hero_banner' === $slot || 'context_shot' === $slot || 'visual_evidence' === $slot || 'thematic_echo' === $slot ) {
			return '16:9';
		}
		if ( 'journal_hero' === $slot ) {
			return in_array( $post_type, array( 'journal', 'post' ), true ) ? '16:9' : '4:3';
		}
		if ( 'card' === $slot ) {
			return in_array( $post_type, array( 'journal', 'post' ), true ) ? '4:3' : '2:3';
		}
		if ( 'featured' === $slot ) {
			return '3:4';
		}
		return 'custom';
	}

	/**
	 * Check whether a relative crop file exists inside the uploads directory.
	 *
	 * @param string $relative_file Relative upload path.
	 * @return bool
	 */
	private static function crop_file_exists( $relative_file ) {
		$relative_file = self::sanitize_relative_crop_file( $relative_file );
		if ( '' === $relative_file ) {
			return false;
		}
		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return true;
		}
		$uploads = wp_upload_dir();
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return false;
		}
		$full = rtrim( (string) $uploads['basedir'], '/\\' ) . '/' . $relative_file;
		return file_exists( $full ) && is_readable( $full );
	}

	/**
	 * Find a valid crop derivative on an attachment matching target aspect or slot.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $target_aspect Aspect key (optional).
	 * @param string $slot          Canonical slot slug (optional).
	 * @param string $post_type     Post type context (optional).
	 * @return array<string,mixed>
	 */
	private static function find_attachment_crop( $attachment_id, $target_aspect = '', $slot = '', $post_type = '' ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return array();
		}
		$raw_crops = get_post_meta( $attachment_id, self::META_CROPS, true );
		$crops     = self::sanitize_image_crops( $raw_crops );
		if ( empty( $crops ) ) {
			return array();
		}

		$candidates = array();
		if ( '' !== $target_aspect ) {
			$candidates[] = self::sanitize_aspect( $target_aspect );
		}
		if ( '' !== $slot ) {
			$candidates[] = $slot;
			$slot_aspect  = self::default_aspect_for_slot( $slot, $post_type );
			if ( 'custom' !== $slot_aspect ) {
				$candidates[] = $slot_aspect;
			}
		}

		foreach ( array_unique( $candidates ) as $key ) {
			if ( ! isset( $crops[ $key ] ) ) {
				continue;
			}
			$crop = $crops[ $key ];
			if ( empty( $crop['url'] ) || (int) $crop['width'] <= 0 || (int) $crop['height'] <= 0 ) {
				continue;
			}
			if ( ! empty( $crop['source_width'] ) && (int) $crop['width'] > (int) $crop['source_width'] ) {
				continue;
			}
			if ( ! empty( $crop['source_height'] ) && (int) $crop['height'] > (int) $crop['source_height'] ) {
				continue;
			}
			if ( '' !== $crop['file'] && ! self::crop_file_exists( $crop['file'] ) ) {
				continue;
			}
			return $crop;
		}

		return array();
	}

	/**
	 * Read the raw photography source (attachment ID, URL, mode, source label) for a post and slot.
	 *
	 * @param int    $post_id       Post ID.
	 * @param string $slot          Canonical slot slug.
	 * @param int    $attachment_id Explicit attachment override.
	 * @return array{attachment_id:int,url:string,mode:string,source:string}
	 */
	private static function resolve_base_slot_source( $post_id, $slot = '', $attachment_id = 0 ) {
		$post_id       = (int) $post_id;
		$slot          = self::sanitize_slot( $slot );
		$attachment_id = max( 0, (int) $attachment_id );
		$post_type     = $post_id > 0 && function_exists( 'get_post_type' ) ? (string) get_post_type( $post_id ) : '';

		// Check slot override attachment ID first (unless Review Image Studio mode is explicitly 'off').
		$slot_attachment_id = 0;
		if ( $post_id > 0 && '' !== $slot && function_exists( 'get_post_meta' ) ) {
			$slots_meta = self::sanitize_framing_slots( get_post_meta( $post_id, self::META_SLOTS, true ) );
			if ( isset( $slots_meta[ $slot ]['attachment_id'] ) ) {
				$slot_attachment_id = (int) $slots_meta[ $slot ]['attachment_id'];
			}
		}

		if ( 'attachment' === $post_type && $post_id > 0 ) {
			$target_id = $attachment_id > 0 ? $attachment_id : $post_id;
			return array(
				'attachment_id' => $target_id,
				'url'           => self::attachment_url( $target_id ),
				'mode'          => 'custom',
				'source'        => 'attachment',
			);
		}

		if ( 'review' === $post_type && class_exists( 'Lunara_Review_Image_Studio' ) && method_exists( 'Lunara_Review_Image_Studio', 'resolve_slot' ) ) {
			$studio_slot = '' !== $slot ? $slot : 'hero_banner';
			if ( 'journal_hero' === $studio_slot ) {
				$studio_slot = 'hero_banner';
			} elseif ( 'featured' === $studio_slot ) {
				$studio_slot = 'card';
			}

			$resolved = Lunara_Review_Image_Studio::resolve_slot( $post_id, $studio_slot );
			if ( is_array( $resolved ) && isset( $resolved['mode'] ) && 'off' === $resolved['mode'] ) {
				return array(
					'attachment_id' => 0,
					'url'           => '',
					'mode'          => 'off',
					'source'        => 'none',
				);
			}

			if ( $attachment_id > 0 ) {
				$url = self::attachment_url( $attachment_id );
				if ( '' !== $url ) {
					return array(
						'attachment_id' => $attachment_id,
						'url'           => $url,
						'mode'          => 'custom',
						'source'        => 'explicit_attachment',
					);
				}
			}
			if ( $slot_attachment_id > 0 ) {
				$url = self::attachment_url( $slot_attachment_id );
				if ( '' !== $url ) {
					return array(
						'attachment_id' => $slot_attachment_id,
						'url'           => $url,
						'mode'          => 'custom',
						'source'        => 'slot_attachment',
					);
				}
			}

			if ( is_array( $resolved ) && ! empty( $resolved['url'] ) ) {
				return array(
					'attachment_id' => ! empty( $resolved['attachment_id'] ) ? (int) $resolved['attachment_id'] : 0,
					'url'           => (string) $resolved['url'],
					'mode'          => (string) ( $resolved['mode'] ?? 'auto' ),
					'source'        => (string) ( $resolved['source'] ?? 'review_studio' ),
				);
			}

			// Fallback for journal_hero if hero_banner was unset (not off) -> card; or provider URLs.
			if ( 'journal_hero' === $slot ) {
				$card_res = Lunara_Review_Image_Studio::resolve_slot( $post_id, 'card' );
				if ( is_array( $card_res ) && ! empty( $card_res['url'] ) && 'off' !== ( $card_res['mode'] ?? '' ) ) {
					return array(
						'attachment_id' => ! empty( $card_res['attachment_id'] ) ? (int) $card_res['attachment_id'] : 0,
						'url'           => (string) $card_res['url'],
						'mode'          => (string) ( $card_res['mode'] ?? 'auto' ),
						'source'        => (string) ( $card_res['source'] ?? 'review_studio' ),
					);
				}
			}
		}

		if ( $attachment_id > 0 ) {
			$url = self::attachment_url( $attachment_id );
			if ( '' !== $url ) {
				return array(
					'attachment_id' => $attachment_id,
					'url'           => $url,
					'mode'          => 'custom',
					'source'        => 'explicit_attachment',
				);
			}
		}
		if ( $slot_attachment_id > 0 ) {
			$url = self::attachment_url( $slot_attachment_id );
			if ( '' !== $url ) {
				return array(
					'attachment_id' => $slot_attachment_id,
					'url'           => $url,
					'mode'          => 'custom',
					'source'        => 'slot_attachment',
				);
			}
		}

		if ( 'movie' === $post_type && $post_id > 0 ) {
			if ( in_array( $slot, array( '', 'hero_banner', 'journal_hero' ), true ) ) {
				$backdrop_id = class_exists( 'Lunara_Entity_Meta' ) && method_exists( 'Lunara_Entity_Meta', 'get' )
					? self::to_absint( Lunara_Entity_Meta::get( $post_id, 'backdrop_image' ) )
					: self::to_absint( function_exists( 'get_post_meta' ) ? get_post_meta( $post_id, 'backdrop_image', true ) : 0 );
				if ( $backdrop_id > 0 ) {
					$url = self::attachment_url( $backdrop_id );
					if ( '' !== $url ) {
						return array(
							'attachment_id' => $backdrop_id,
							'url'           => $url,
							'mode'          => 'auto',
							'source'        => 'dossier_backdrop',
						);
					}
				}
				foreach ( array( 'tmdb_backdrop_url', '_lunara_tmdb_backdrop_url' ) as $meta_key ) {
					$url = self::clean_url( function_exists( 'get_post_meta' ) ? get_post_meta( $post_id, $meta_key, true ) : '' );
					if ( '' !== $url ) {
						return array(
							'attachment_id' => 0,
							'url'           => $url,
							'mode'          => 'auto',
							'source'        => 'dossier_provider',
						);
					}
				}
			}
			if ( in_array( $slot, array( 'card', 'featured', '' ), true ) ) {
				$thumb_id = function_exists( 'get_post_thumbnail_id' ) ? (int) get_post_thumbnail_id( $post_id ) : 0;
				if ( $thumb_id > 0 ) {
					$url = self::attachment_url( $thumb_id );
					if ( '' !== $url ) {
						return array(
							'attachment_id' => $thumb_id,
							'url'           => $url,
							'mode'          => 'auto',
							'source'        => 'dossier_poster',
						);
					}
				}
				foreach ( array( 'tmdb_poster_url', '_lunara_tmdb_poster_url' ) as $meta_key ) {
					$url = self::clean_url( function_exists( 'get_post_meta' ) ? get_post_meta( $post_id, $meta_key, true ) : '' );
					if ( '' !== $url ) {
						return array(
							'attachment_id' => 0,
							'url'           => $url,
							'mode'          => 'auto',
							'source'        => 'dossier_provider',
						);
					}
				}
			}
		}

		if ( in_array( $post_type, array( 'journal', 'post' ), true ) && $post_id > 0 && function_exists( 'get_post_meta' ) ) {
			if ( in_array( $slot, array( 'card', 'featured' ), true ) ) {
				$section_images = get_post_meta( $post_id, '_lunara_journal_section_images', true );
				if ( is_array( $section_images ) && ! empty( $section_images['__card'] ) ) {
					$card_id = self::to_absint( $section_images['__card'] );
					if ( $card_id > 0 ) {
						$url = self::attachment_url( $card_id );
						if ( '' !== $url ) {
							return array(
								'attachment_id' => $card_id,
								'url'           => $url,
								'mode'          => 'custom',
								'source'        => 'journal_card_attachment',
							);
						}
					}
				}
				$section_urls = get_post_meta( $post_id, '_lunara_journal_section_image_urls', true );
				if ( is_array( $section_urls ) && ! empty( $section_urls['__card'] ) ) {
					$url = self::clean_url( $section_urls['__card'] );
					if ( '' !== $url ) {
						return array(
							'attachment_id' => 0,
							'url'           => $url,
							'mode'          => 'custom',
							'source'        => 'journal_card_url',
						);
					}
				}
			}

			if ( in_array( $slot, array( '', 'hero_banner', 'journal_hero' ), true ) ) {
				$hero_url = self::clean_url( get_post_meta( $post_id, '_lunara_post_hero_image_url', true ) );
				if ( '' !== $hero_url ) {
					return array(
						'attachment_id' => 0,
						'url'           => $hero_url,
						'mode'          => 'custom',
						'source'        => 'post_hero_url',
					);
				}
			}
		}

		if ( $post_id > 0 ) {
			$thumb_id = function_exists( 'get_post_thumbnail_id' ) ? (int) get_post_thumbnail_id( $post_id ) : 0;
			if ( $thumb_id > 0 ) {
				$url = self::attachment_url( $thumb_id );
				if ( '' !== $url ) {
					return array(
						'attachment_id' => $thumb_id,
						'url'           => $url,
						'mode'          => 'auto',
						'source'        => 'featured_image',
					);
				}
			}
			if ( function_exists( 'get_the_post_thumbnail_url' ) ) {
				$thumb_url = self::clean_url( get_the_post_thumbnail_url( $post_id, 'large' ) );
				if ( '' !== $thumb_url ) {
					return array(
						'attachment_id' => $thumb_id,
						'url'           => $thumb_url,
						'mode'          => 'auto',
						'source'        => 'featured_image',
					);
				}
			}
		}

		return array(
			'attachment_id' => 0,
			'url'           => '',
			'mode'          => 'auto',
			'source'        => 'none',
		);
	}

	/**
	 * Resolve a full-size attachment URL cleanly across live WordPress and test stubs.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	private static function attachment_url( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 ) {
			return '';
		}
		if ( function_exists( 'wp_get_attachment_image_url' ) ) {
			$url = self::clean_url( wp_get_attachment_image_url( $attachment_id, 'full' ) );
			if ( '' !== $url ) {
				return $url;
			}
		}
		if ( function_exists( 'wp_get_attachment_url' ) ) {
			$url = self::clean_url( wp_get_attachment_url( $attachment_id ) );
			if ( '' !== $url ) {
				return $url;
			}
		}
		return '';
	}

	/**
	 * Measure attachment pixel dimensions from WordPress attachment metadata (Unison #1).
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array{width:int,height:int}
	 */
	private static function attachment_dimensions( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 ) {
			return array( 'width' => 0, 'height' => 0 );
		}
		if ( function_exists( 'wp_get_attachment_metadata' ) ) {
			$meta = wp_get_attachment_metadata( $attachment_id );
			if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				return array(
					'width'  => (int) $meta['width'],
					'height' => (int) $meta['height'],
				);
			}
		}
		if ( function_exists( 'wp_get_attachment_image_src' ) ) {
			$src = wp_get_attachment_image_src( $attachment_id, 'full' );
			if ( is_array( $src ) && ! empty( $src[1] ) && ! empty( $src[2] ) ) {
				return array(
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
				);
			}
		}
		if ( function_exists( 'get_attached_file' ) ) {
			$file = get_attached_file( $attachment_id );
			if ( is_string( $file ) && '' !== $file && file_exists( $file ) && is_readable( $file ) ) {
				$info = @getimagesize( $file );
				if ( is_array( $info ) && ! empty( $info[0] ) && ! empty( $info[1] ) ) {
					return array(
						'width'  => (int) $info[0],
						'height' => (int) $info[1],
					);
				}
			}
		}
		return array( 'width' => 0, 'height' => 0 );
	}

	/**
	 * Read validated framing settings for a post, slot, or attachment.
	 *
	 * Precedence when $slot !== '' or $attachment_id > 0:
	 *   slot override -> attachment framing -> post global framing -> defaults.
	 * Precedence for 1-arg calls ($slot === '' && $attachment_id === 0):
	 *   post global framing -> primary attachment framing -> defaults.
	 *
	 * @param int    $post_id       Post or attachment ID.
	 * @param string $slot          Optional slot slug.
	 * @param int    $attachment_id Optional explicit attachment ID.
	 * @return array<string,mixed>
	 */
	public static function get_framing( $post_id, $slot = '', $attachment_id = 0 ) {
		$post_id       = (int) $post_id;
		$slot          = self::sanitize_slot( $slot );
		$explicit_att  = max( 0, (int) $attachment_id );
		$post_type     = $post_id > 0 && function_exists( 'get_post_type' ) ? (string) get_post_type( $post_id ) : '';

		if ( $post_id <= 0 && $explicit_att <= 0 ) {
			return array(
				'focal_x'         => self::DEFAULT_X,
				'focal_y'         => self::DEFAULT_Y,
				'zoom'            => self::DEFAULT_ZOOM,
				'fit'             => self::DEFAULT_FIT,
				'object_position' => self::DEFAULT_X . '% ' . self::DEFAULT_Y . '%',
				'has_custom'      => false,
				'source'          => 'default',
				'slot'            => $slot,
				'attachment_id'   => 0,
				'crop_url'        => '',
				'crop_width'      => 0,
				'crop_height'     => 0,
				'has_crop'        => false,
			);
		}

		$slot_entry = array();
		if ( $post_id > 0 && '' !== $slot && function_exists( 'get_post_meta' ) && self::has_stored_meta( $post_id, self::META_SLOTS ) ) {
			$all_slots = self::sanitize_framing_slots( get_post_meta( $post_id, self::META_SLOTS, true ) );
			if ( isset( $all_slots[ $slot ] ) ) {
				$slot_entry = $all_slots[ $slot ];
			}
		}

		$resolved_att_id = $explicit_att;
		if ( $resolved_att_id <= 0 ) {
			if ( ! empty( $slot_entry['attachment_id'] ) ) {
				$resolved_att_id = (int) $slot_entry['attachment_id'];
			} elseif ( 'attachment' === $post_type ) {
				$resolved_att_id = $post_id;
			} elseif ( $post_id > 0 ) {
				$base_source     = self::resolve_base_slot_source( $post_id, $slot, 0 );
				$resolved_att_id = (int) $base_source['attachment_id'];
			}
		}

		$post_axes = ( $post_id > 0 && 'attachment' !== $post_type ) ? self::read_global_axes( $post_id ) : array();
		$att_axes  = ( $resolved_att_id > 0 ) ? self::read_global_axes( $resolved_att_id ) : array();
		if ( 'attachment' === $post_type && empty( $att_axes ) && $post_id > 0 ) {
			$att_axes = self::read_global_axes( $post_id );
		}

		$x      = self::DEFAULT_X;
		$y      = self::DEFAULT_Y;
		$zoom   = self::DEFAULT_ZOOM;
		$fit    = self::DEFAULT_FIT;
		$source = 'default';
		$has_custom = false;

		$apply_axes = static function ( $axes, $layer_name ) use ( &$x, &$y, &$zoom, &$fit, &$source, &$has_custom ) {
			if ( empty( $axes ) ) {
				return;
			}
			$changed = false;
			foreach ( array( 'focal_x' => &$x, 'focal_y' => &$y, 'zoom' => &$zoom, 'fit' => &$fit ) as $key => &$ref ) {
				if ( array_key_exists( $key, $axes ) ) {
					$ref     = $axes[ $key ];
					$changed = true;
				}
			}
			unset( $ref );
			if ( $changed ) {
				$source     = $layer_name;
				$has_custom = true;
			}
		};

		if ( '' === $slot && 0 === $explicit_att ) {
			// Backward-compatible 1-arg path: attachment fallback -> post global override.
			$apply_axes( $att_axes, 'attachment' );
			$apply_axes( $post_axes, 'post' );
		} else {
			// Per-slot / explicit-attachment path: post global -> attachment -> slot override.
			$apply_axes( $post_axes, 'post' );
			$apply_axes( $att_axes, 'attachment' );
			$slot_axes = array();
			foreach ( array( 'focal_x', 'focal_y', 'zoom', 'fit' ) as $axis_key ) {
				if ( array_key_exists( $axis_key, $slot_entry ) ) {
					$slot_axes[ $axis_key ] = $slot_entry[ $axis_key ];
				}
			}
			$apply_axes( $slot_axes, 'slot' );
		}

		// Resolve baked crop derivative metadata if present and valid on disk.
		$crop_url    = '';
		$crop_width  = 0;
		$crop_height = 0;
		$has_crop    = false;

		if ( ! empty( $slot_entry['crop_url'] ) && ! empty( $slot_entry['crop_width'] ) && ! empty( $slot_entry['crop_height'] ) ) {
			$crop_file = isset( $slot_entry['crop_file'] ) ? (string) $slot_entry['crop_file'] : '';
			if ( '' === $crop_file || self::crop_file_exists( $crop_file ) ) {
				$crop_url    = (string) $slot_entry['crop_url'];
				$crop_width  = (int) $slot_entry['crop_width'];
				$crop_height = (int) $slot_entry['crop_height'];
				$has_crop    = true;
				$has_custom  = true;
				if ( 'default' === $source ) {
					$source = 'slot';
				}
			}
		}

		if ( ! $has_crop && $resolved_att_id > 0 ) {
			$slot_aspect = isset( $slot_entry['aspect'] ) ? (string) $slot_entry['aspect'] : '';
			$att_crop    = self::find_attachment_crop( $resolved_att_id, $slot_aspect, $slot, $post_type );
			if ( ! empty( $att_crop ) ) {
				$crop_url    = (string) $att_crop['url'];
				$crop_width  = (int) $att_crop['width'];
				$crop_height = (int) $att_crop['height'];
				$has_crop    = true;
				$has_custom  = true;
				if ( 'default' === $source ) {
					$source = 'attachment';
				}
			}
		}

		return array(
			'focal_x'         => $x,
			'focal_y'         => $y,
			'zoom'            => $zoom,
			'fit'             => $fit,
			'object_position' => $x . '% ' . $y . '%',
			'has_custom'      => $has_custom,
			'source'          => $source,
			'slot'            => $slot,
			'attachment_id'   => $resolved_att_id,
			'crop_url'        => $crop_url,
			'crop_width'      => $crop_width,
			'crop_height'     => $crop_height,
			'has_crop'        => $has_crop,
		);
	}

	/**
	 * Build CSS custom properties for saved framing (--lunara-focal-x, --lunara-focal-y,
	 * --lunara-image-zoom, --lunara-image-fit).
	 *
	 * @param int    $post_id       Post ID.
	 * @param string $slot          Optional slot slug.
	 * @param int    $attachment_id Optional attachment ID.
	 * @return string Empty string when defaults apply and uncropped.
	 */
	public static function css_vars( $post_id, $slot = '', $attachment_id = 0 ) {
		$f = self::get_framing( $post_id, $slot, $attachment_id );
		if ( ! $f['has_custom'] && ! $f['has_crop'] ) {
			return '';
		}
		$fit   = 'contain' === $f['fit'] ? 'contain' : 'cover';
		$scale = ( ! $f['has_crop'] && 'cover' === $fit && $f['zoom'] > 100 )
			? number_format( $f['zoom'] / 100, 2, '.', '' )
			: '1';

		return '--lunara-focal-x:' . $f['focal_x'] . '%;'
			. '--lunara-focal-y:' . $f['focal_y'] . '%;'
			. '--lunara-image-zoom:' . $scale . ';'
			. '--lunara-image-fit:' . $fit . ';';
	}

	/**
	 * Build a safe inline CSS style string for an <img> carrying saved framing.
	 *
	 * Emits CSS custom properties + object-position/object-fit, and emits
	 * transform-origin/transform scale ONLY when uncropped, cover mode, and zoom > 100.
	 *
	 * @param int    $post_id       Post ID.
	 * @param string $slot          Optional slot slug.
	 * @param int    $attachment_id Optional attachment ID.
	 * @return string Empty string when defaults apply and uncropped.
	 */
	public static function img_style_attr( $post_id, $slot = '', $attachment_id = 0 ) {
		$f = self::get_framing( $post_id, $slot, $attachment_id );
		if ( ! $f['has_custom'] && ! $f['has_crop'] ) {
			return '';
		}
		$fit   = 'contain' === $f['fit'] ? 'contain' : 'cover';
		$parts = array(
			'--lunara-focal-x:' . $f['focal_x'] . '%',
			'--lunara-focal-y:' . $f['focal_y'] . '%',
			'--lunara-image-zoom:' . ( ( ! $f['has_crop'] && 'cover' === $fit && $f['zoom'] > 100 ) ? number_format( $f['zoom'] / 100, 2, '.', '' ) : '1' ),
			'--lunara-image-fit:' . $fit,
			'object-position:' . $f['focal_x'] . '% ' . $f['focal_y'] . '%',
			'object-fit:' . $fit,
		);
		if ( ! $f['has_crop'] && 'cover' === $fit && $f['zoom'] > 100 ) {
			$scale   = number_format( $f['zoom'] / 100, 2, '.', '' );
			$parts[] = 'transform-origin:' . $f['focal_x'] . '% ' . $f['focal_y'] . '%';
			$parts[] = 'transform:scale(' . $scale . ')';
		}
		return implode( ';', $parts ) . ';';
	}

	/**
	 * Unified Core-to-Theme image + framing + crop derivative resolver (Interface Contract §1).
	 *
	 * @param int    $post_id       Post ID.
	 * @param string $slot          Slot slug (`hero_banner`, `card`, `journal_hero`, etc.).
	 * @param int    $attachment_id Optional attachment ID override.
	 * @param string $target_aspect Optional target aspect key (`16:9`, `4:3`, `2:3`, `3:4`).
	 * @return array<string,mixed>
	 */
	public static function resolve_slot_image_data( $post_id, $slot = '', $attachment_id = 0, $target_aspect = '' ) {
		$post_id       = (int) $post_id;
		$slot          = self::sanitize_slot( $slot );
		$attachment_id = max( 0, (int) $attachment_id );
		$target_aspect = '' !== trim( (string) $target_aspect ) ? self::sanitize_aspect( $target_aspect ) : '';
		$post_type     = $post_id > 0 && function_exists( 'get_post_type' ) ? (string) get_post_type( $post_id ) : '';

		$base                 = self::resolve_base_slot_source( $post_id, $slot, $attachment_id );
		$source_attachment_id = (int) $base['attachment_id'];
		$url                  = (string) $base['url'];
		$mode                 = (string) $base['mode'];
		$source               = (string) $base['source'];

		if ( 'off' === $mode ) {
			return array(
				'post_id'              => $post_id,
				'slot'                 => $slot,
				'mode'                 => 'off',
				'source'               => 'none',
				'attachment_id'        => 0,
				'source_attachment_id' => 0,
				'is_cropped'           => false,
				'url'                  => '',
				'width'                => 0,
				'height'               => 0,
				'framing'              => self::get_framing( $post_id, $slot, 0 ),
				'css_vars'             => '',
				'style'                => '',
			);
		}

		$framing     = self::get_framing( $post_id, $slot, $source_attachment_id );
		$is_cropped  = false;
		$width       = 0;
		$height      = 0;

		if ( $source_attachment_id > 0 ) {
			$dims   = self::attachment_dimensions( $source_attachment_id );
			$width  = $dims['width'];
			$height = $dims['height'];
		}

		// Prefer matching baked crop derivative when valid and not violating Unison #1.
		$slot_entry = array();
		if ( $post_id > 0 && '' !== $slot && function_exists( 'get_post_meta' ) && self::has_stored_meta( $post_id, self::META_SLOTS ) ) {
			$all_slots  = self::sanitize_framing_slots( get_post_meta( $post_id, self::META_SLOTS, true ) );
			$slot_entry = isset( $all_slots[ $slot ] ) ? $all_slots[ $slot ] : array();
		}

		if ( ! empty( $slot_entry['crop_url'] ) && ! empty( $slot_entry['crop_width'] ) && ! empty( $slot_entry['crop_height'] ) ) {
			$slot_aspect = isset( $slot_entry['aspect'] ) ? (string) $slot_entry['aspect'] : '';
			$aspect_ok   = '' === $target_aspect || 'custom' === $target_aspect || $slot_aspect === $target_aspect;
			$crop_file   = isset( $slot_entry['crop_file'] ) ? (string) $slot_entry['crop_file'] : '';
			$dims_ok     = ( $width <= 0 || (int) $slot_entry['crop_width'] <= $width )
				&& ( $height <= 0 || (int) $slot_entry['crop_height'] <= $height );
			if ( $aspect_ok && $dims_ok && ( '' === $crop_file || self::crop_file_exists( $crop_file ) ) ) {
				$url        = (string) $slot_entry['crop_url'];
				$width      = (int) $slot_entry['crop_width'];
				$height     = (int) $slot_entry['crop_height'];
				$is_cropped = true;
			}
		}

		if ( ! $is_cropped && $source_attachment_id > 0 ) {
			$att_crop = self::find_attachment_crop( $source_attachment_id, $target_aspect, $slot, $post_type );
			if ( ! empty( $att_crop ) ) {
				$url        = (string) $att_crop['url'];
				$width      = (int) $att_crop['width'];
				$height     = (int) $att_crop['height'];
				$is_cropped = true;
			}
		}

		if ( $is_cropped ) {
			$framing['has_crop']    = true;
			$framing['has_custom']  = true;
			$framing['crop_url']    = $url;
			$framing['crop_width']  = $width;
			$framing['crop_height'] = $height;
		}

		$fit       = 'contain' === $framing['fit'] ? 'contain' : 'cover';
		$has_style = $framing['has_custom'] || $is_cropped;
		$scale     = ( ! $is_cropped && 'cover' === $fit && $framing['zoom'] > 100 )
			? number_format( $framing['zoom'] / 100, 2, '.', '' )
			: '1';
		$css_vars  = $has_style
			? ( '--lunara-focal-x:' . $framing['focal_x'] . '%;--lunara-focal-y:' . $framing['focal_y'] . '%;--lunara-image-zoom:' . $scale . ';--lunara-image-fit:' . $fit . ';' )
			: '';
		if ( $has_style ) {
			$style_parts = array(
				'--lunara-focal-x:' . $framing['focal_x'] . '%',
				'--lunara-focal-y:' . $framing['focal_y'] . '%',
				'--lunara-image-zoom:' . $scale,
				'--lunara-image-fit:' . $fit,
				'object-position:' . $framing['focal_x'] . '% ' . $framing['focal_y'] . '%',
				'object-fit:' . $fit,
			);
			if ( ! $is_cropped && 'cover' === $fit && $framing['zoom'] > 100 ) {
				$style_parts[] = 'transform-origin:' . $framing['focal_x'] . '% ' . $framing['focal_y'] . '%';
				$style_parts[] = 'transform:scale(' . $scale . ')';
			}
			$style = implode( ';', $style_parts ) . ';';
		} else {
			$style = '';
		}

		return array(
			'post_id'              => $post_id,
			'slot'                 => $slot,
			'mode'                 => $mode,
			'source'               => $source,
			'attachment_id'        => $source_attachment_id,
			'source_attachment_id' => $source_attachment_id,
			'is_cropped'           => $is_cropped,
			'url'                  => $url,
			'width'                => $width,
			'height'               => $height,
			'framing'              => $framing,
			'css_vars'             => $css_vars,
			'style'                => $style,
		);
	}

	/**
	 * Resolve the best preview image URL for the admin framing canvas.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $slot    Optional slot slug (`card`, `hero_banner`, etc.).
	 * @return string
	 */
	public static function resolve_preview_url( $post_id, $slot = '' ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return '';
		}
		$slot      = self::sanitize_slot( $slot );
		$post_type = function_exists( 'get_post_type' ) ? (string) get_post_type( $post_id ) : '';

		if ( '' === $slot && 'review' === $post_type ) {
			$slot = 'hero_banner';
		}

		$data = self::resolve_slot_image_data( $post_id, $slot );
		return ! empty( $data['url'] ) ? (string) $data['url'] : '';
	}

	/**
	 * Slot tabs available for a given post type.
	 *
	 * @param string $post_type Post type slug.
	 * @return array<string,array{label:string,aspect:string}>
	 */
	public static function slots_for_post_type( $post_type ) {
		if ( 'review' === $post_type ) {
			return array(
				'hero_banner'     => array( 'label' => __( 'Hero Banner (16:9)', 'lunara-core' ), 'aspect' => '16:9' ),
				'card'            => array( 'label' => __( 'Card / Poster (2:3)', 'lunara-core' ), 'aspect' => '2:3' ),
				'journal_hero'    => array( 'label' => __( 'Broadsheet (4:3)', 'lunara-core' ), 'aspect' => '4:3' ),
				'featured'        => array( 'label' => __( 'Mobile Portrait (3:4)', 'lunara-core' ), 'aspect' => '3:4' ),
				'context_shot'    => array( 'label' => __( 'Context Shot', 'lunara-core' ), 'aspect' => '16:9' ),
				'visual_evidence' => array( 'label' => __( 'Visual Evidence', 'lunara-core' ), 'aspect' => '16:9' ),
				'thematic_echo'   => array( 'label' => __( 'Thematic Echo', 'lunara-core' ), 'aspect' => '16:9' ),
			);
		}
		if ( 'movie' === $post_type ) {
			return array(
				'hero_banner'  => array( 'label' => __( 'Backdrop (16:9)', 'lunara-core' ), 'aspect' => '16:9' ),
				'card'         => array( 'label' => __( 'Poster (2:3)', 'lunara-core' ), 'aspect' => '2:3' ),
				'journal_hero' => array( 'label' => __( 'Feature Card (4:3)', 'lunara-core' ), 'aspect' => '4:3' ),
				'featured'     => array( 'label' => __( 'Mobile Portrait (3:4)', 'lunara-core' ), 'aspect' => '3:4' ),
			);
		}
		if ( 'person' === $post_type ) {
			return array(
				'card'        => array( 'label' => __( 'Portrait (2:3)', 'lunara-core' ), 'aspect' => '2:3' ),
				'featured'    => array( 'label' => __( 'Mobile Portrait (3:4)', 'lunara-core' ), 'aspect' => '3:4' ),
				'hero_banner' => array( 'label' => __( 'Banner (16:9)', 'lunara-core' ), 'aspect' => '16:9' ),
			);
		}
		if ( in_array( $post_type, array( 'journal', 'post' ), true ) ) {
			return array(
				'journal_hero' => array( 'label' => __( 'Story Hero (16:9)', 'lunara-core' ), 'aspect' => '16:9' ),
				'card'         => array( 'label' => __( 'Broadsheet Card (4:3)', 'lunara-core' ), 'aspect' => '4:3' ),
				'featured'     => array( 'label' => __( 'Mobile Portrait (3:4)', 'lunara-core' ), 'aspect' => '3:4' ),
				'hero_banner'  => array( 'label' => __( 'Cover Opener (16:9)', 'lunara-core' ), 'aspect' => '16:9' ),
			);
		}

		return array(
			'hero_banner'  => array( 'label' => __( '16:9 Hero', 'lunara-core' ), 'aspect' => '16:9' ),
			'journal_hero' => array( 'label' => __( '4:3 Card', 'lunara-core' ), 'aspect' => '4:3' ),
			'card'         => array( 'label' => __( '2:3 Poster', 'lunara-core' ), 'aspect' => '2:3' ),
			'featured'     => array( 'label' => __( '3:4 Mobile', 'lunara-core' ), 'aspect' => '3:4' ),
		);
	}

	/**
	 * Resolve full per-slot state map for the interactive Studio JS.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,array<string,mixed>>
	 */
	public static function resolve_slot_sources( $post_id ) {
		$post_id   = (int) $post_id;
		$post_type = $post_id > 0 && function_exists( 'get_post_type' ) ? (string) get_post_type( $post_id ) : '';
		$slots     = self::slots_for_post_type( $post_type );
		$sources   = array();

		$stored_slots = ( $post_id > 0 && function_exists( 'get_post_meta' ) && self::has_stored_meta( $post_id, self::META_SLOTS ) )
			? self::sanitize_framing_slots( get_post_meta( $post_id, self::META_SLOTS, true ) )
			: array();

		foreach ( $slots as $slot => $cfg ) {
			$data = self::resolve_slot_image_data( $post_id, $slot, 0, $cfg['aspect'] );
			$base = self::resolve_base_slot_source( $post_id, $slot, 0 );
			$dims = ! empty( $base['attachment_id'] ) ? self::attachment_dimensions( (int) $base['attachment_id'] ) : array( 'width' => 0, 'height' => 0 );

			$sources[ $slot ] = array(
				'slot'          => $slot,
				'label'         => $cfg['label'],
				'aspect'        => isset( $stored_slots[ $slot ]['aspect'] ) ? $stored_slots[ $slot ]['aspect'] : $cfg['aspect'],
				'mode'          => $data['mode'],
				'source_url'    => $base['url'],
				'url'           => $data['url'],
				'attachment_id' => $data['source_attachment_id'],
				'source_width'  => $dims['width'],
				'source_height' => $dims['height'],
				'width'         => $data['width'],
				'height'        => $data['height'],
				'is_cropped'    => $data['is_cropped'],
				'framing'       => $data['framing'],
				'has_override'  => isset( $stored_slots[ $slot ] ),
				'slot_meta'     => isset( $stored_slots[ $slot ] ) ? $stored_slots[ $slot ] : null,
			);
		}

		return $sources;
	}

	/**
	 * Pure math helper: compute a clamped crop rectangle inside source pixel dimensions.
	 *
	 * @param int                 $source_width  Original width in px.
	 * @param int                 $source_height Original height in px.
	 * @param string              $aspect        Aspect key (`16:9`, `4:3`, `2:3`, `3:4`, `1:1`, `16:10`, `custom`).
	 * @param int                 $focal_x       Focal X percentage (0..100).
	 * @param int                 $focal_y       Focal Y percentage (0..100).
	 * @param int                 $zoom          Zoom percentage (100..160).
	 * @param string              $fit           Fit mode (`cover` or `contain`).
	 * @param array<string,mixed> $explicit_rect Optional explicit crop rectangle `{x,y,w,h}`.
	 * @return array{x:int,y:int,w:int,h:int}
	 */
	public static function compute_crop_rect( $source_width, $source_height, $aspect = 'custom', $focal_x = 50, $focal_y = 30, $zoom = 100, $fit = 'cover', $explicit_rect = array() ) {
		$source_width  = max( 1, (int) $source_width );
		$source_height = max( 1, (int) $source_height );
		$aspect        = self::sanitize_aspect( $aspect );
		$focal_x       = self::sanitize_focal_x( $focal_x );
		$focal_y       = self::sanitize_focal_y( $focal_y );
		$zoom          = self::sanitize_zoom( $zoom );
		$fit           = self::sanitize_fit( $fit );

		$rect = self::sanitize_crop_rect( $explicit_rect );
		if ( ! empty( $rect ) ) {
			$w = max( 1, min( $source_width, (int) $rect['w'] ) );
			$h = max( 1, min( $source_height, (int) $rect['h'] ) );
			$x = max( 0, min( $source_width - $w, (int) $rect['x'] ) );
			$y = max( 0, min( $source_height - $h, (int) $rect['y'] ) );
			return array( 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h );
		}

		$ratios = self::aspect_ratios();
		$ratio  = isset( $ratios[ $aspect ] ) ? $ratios[ $aspect ] : null;

		if ( 'contain' === $fit && null === $ratio ) {
			return array( 'x' => 0, 'y' => 0, 'w' => $source_width, 'h' => $source_height );
		}

		if ( is_array( $ratio ) && $ratio[0] > 0 && $ratio[1] > 0 ) {
			$target_ratio = $ratio[0] / $ratio[1];
			$source_ratio = $source_width / $source_height;
			if ( $source_ratio >= $target_ratio ) {
				$base_h = $source_height;
				$base_w = max( 1, min( $source_width, (int) round( $source_height * $target_ratio ) ) );
			} else {
				$base_w = $source_width;
				$base_h = max( 1, min( $source_height, (int) round( $source_width / $target_ratio ) ) );
			}
		} else {
			$base_w = $source_width;
			$base_h = $source_height;
		}

		$scale = ( 'cover' === $fit || null !== $ratio ) ? max( 1.0, min( 1.6, $zoom / 100.0 ) ) : 1.0;
		$w     = max( 1, min( $source_width, (int) round( $base_w / $scale ) ) );
		$h     = max( 1, min( $source_height, (int) round( $base_h / $scale ) ) );
		$x     = max( 0, min( $source_width - $w, (int) round( ( $source_width - $w ) * ( $focal_x / 100.0 ) ) ) );
		$y     = max( 0, min( $source_height - $h, (int) round( ( $source_height - $h ) * ( $focal_y / 100.0 ) ) ) );

		return array( 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h );
	}

	/**
	 * Non-destructively crop and resize an image attachment using wp_get_image_editor().
	 *
	 * Strictly obeys Unison #1 (zero upscaling): destination width/height never
	 * exceed crop box or original attachment source dimensions.
	 *
	 * @param int                 $attachment_id Attachment ID (0 if resolving/localizing a post slot).
	 * @param array<string,mixed> $args          Crop arguments: post_id, slot, aspect, focal_x, focal_y, zoom, fit, crop_rect, target_width, target_height.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function crop_attachment( $attachment_id, $args = array() ) {
		$attachment_id = self::to_absint( $attachment_id );
		$post_id       = isset( $args['post_id'] ) ? self::to_absint( $args['post_id'] ) : 0;
		$slot          = isset( $args['slot'] ) ? self::sanitize_slot( $args['slot'] ) : '';

		if ( $attachment_id <= 0 && $post_id > 0 && '' !== $slot && class_exists( 'Lunara_Review_Image_Studio' ) && method_exists( 'Lunara_Review_Image_Studio', 'localize_slot' ) ) {
			$localized = Lunara_Review_Image_Studio::localize_slot( $post_id, $slot );
			if ( self::is_error_value( $localized ) ) {
				return $localized;
			}
			$attachment_id = self::to_absint( $localized );
		}

		if ( $attachment_id <= 0 ) {
			return self::make_error(
				'lunara_crop_missing_attachment',
				__( 'Please choose or import a local Media Library image before cropping in Lunara Film.', 'lunara-core' ),
				array( 'status' => 422 )
			);
		}

		if ( ! function_exists( 'get_attached_file' ) ) {
			return self::make_error( 'lunara_crop_unavailable', __( 'WordPress attachment storage is unavailable.', 'lunara-core' ), array( 'status' => 500 ) );
		}

		$source_file = get_attached_file( $attachment_id );
		if ( ! is_string( $source_file ) || '' === trim( $source_file ) || false !== strpos( $source_file, "\0" ) || preg_match( '#(^|[\\\\/])\.\.([\\\\/]|$)#', $source_file ) ) {
			return self::make_error( 'lunara_crop_invalid_path', __( 'Invalid image file path.', 'lunara-core' ), array( 'status' => 400 ) );
		}
		if ( ! file_exists( $source_file ) || ! is_readable( $source_file ) || ! is_file( $source_file ) ) {
			return self::make_error( 'lunara_crop_missing_file', __( 'Source image file could not be read from disk.', 'lunara-core' ), array( 'status' => 404 ) );
		}

		$allowed_mimes = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' );
		$mime          = '';
		if ( function_exists( 'get_post_mime_type' ) ) {
			$mime = (string) get_post_mime_type( $attachment_id );
		}
		if ( '' === $mime && function_exists( 'wp_check_filetype' ) ) {
			$ft = wp_check_filetype( $source_file );
			if ( is_array( $ft ) && ! empty( $ft['type'] ) ) {
				$mime = (string) $ft['type'];
			}
		}
		$img_info = @getimagesize( $source_file );
		if ( '' === $mime && is_array( $img_info ) && ! empty( $img_info['mime'] ) ) {
			$mime = (string) $img_info['mime'];
		}
		if ( ! in_array( strtolower( $mime ), $allowed_mimes, true ) || ( is_array( $img_info ) && ! empty( $img_info['mime'] ) && ! in_array( strtolower( (string) $img_info['mime'] ), $allowed_mimes, true ) ) ) {
			return self::make_error( 'lunara_crop_unsupported_type', __( 'Unsupported image format for cropping.', 'lunara-core' ), array( 'status' => 400 ) );
		}

		if ( ! function_exists( 'wp_get_image_editor' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-includes/media.php' ) ) {
			require_once ABSPATH . 'wp-includes/media.php';
		}
		if ( ! function_exists( 'wp_get_image_editor' ) ) {
			return self::make_error( 'lunara_crop_editor_unavailable', __( 'WordPress image editor is unavailable.', 'lunara-core' ), array( 'status' => 500 ) );
		}

		$editor = wp_get_image_editor( $source_file );
		if ( self::is_error_value( $editor ) || ! is_object( $editor ) ) {
			return self::is_error_value( $editor )
				? $editor
				: self::make_error( 'lunara_crop_editor_failed', __( 'Unable to initialize WordPress image editor.', 'lunara-core' ), array( 'status' => 500 ) );
		}

		$source_width  = 0;
		$source_height = 0;
		if ( function_exists( 'wp_get_attachment_metadata' ) ) {
			$meta = wp_get_attachment_metadata( $attachment_id );
			if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				$source_width  = (int) $meta['width'];
				$source_height = (int) $meta['height'];
			}
		}
		if ( ( $source_width <= 0 || $source_height <= 0 ) && method_exists( $editor, 'get_size' ) ) {
			$ed_size = $editor->get_size();
			if ( is_array( $ed_size ) && ! empty( $ed_size['width'] ) && ! empty( $ed_size['height'] ) ) {
				$source_width  = (int) $ed_size['width'];
				$source_height = (int) $ed_size['height'];
			}
		}
		if ( ( $source_width <= 0 || $source_height <= 0 ) && is_array( $img_info ) && ! empty( $img_info[0] ) && ! empty( $img_info[1] ) ) {
			$source_width  = (int) $img_info[0];
			$source_height = (int) $img_info[1];
		}
		if ( $source_width <= 0 || $source_height <= 0 ) {
			return self::make_error( 'lunara_crop_invalid_dimensions', __( 'Could not read image dimensions.', 'lunara-core' ), array( 'status' => 422 ) );
		}

		$post_type  = $post_id > 0 && function_exists( 'get_post_type' ) ? (string) get_post_type( $post_id ) : '';
		$aspect_key = isset( $args['aspect'] ) && '' !== trim( (string) $args['aspect'] )
			? self::sanitize_aspect( $args['aspect'] )
			: ( '' !== $slot ? self::default_aspect_for_slot( $slot, $post_type ) : 'custom' );
		$focal_x    = self::sanitize_focal_x( $args['focal_x'] ?? self::DEFAULT_X );
		$focal_y    = self::sanitize_focal_y( $args['focal_y'] ?? self::DEFAULT_Y );
		$zoom       = self::sanitize_zoom( $args['zoom'] ?? self::DEFAULT_ZOOM );
		$fit        = self::sanitize_fit( $args['fit'] ?? self::DEFAULT_FIT );
		$raw_rect   = isset( $args['crop_rect'] ) ? $args['crop_rect'] : array();

		$rect   = self::compute_crop_rect( $source_width, $source_height, $aspect_key, $focal_x, $focal_y, $zoom, $fit, is_array( $raw_rect ) || is_object( $raw_rect ) ? (array) $raw_rect : array() );
		$crop_x = $rect['x'];
		$crop_y = $rect['y'];
		$crop_w = $rect['w'];
		$crop_h = $rect['h'];

		// Unison #1 zero upscaling: destination width & height can never exceed crop box or source metadata.
		$req_w             = isset( $args['target_width'] ) ? self::to_absint( $args['target_width'] ) : 0;
		$req_h             = isset( $args['target_height'] ) ? self::to_absint( $args['target_height'] ) : 0;
		$scale_factors     = array( 1.0 );
		$upscale_prevented = false;

		if ( $req_w > 0 ) {
			if ( $req_w > $crop_w ) {
				$upscale_prevented = true;
			}
			$scale_factors[] = $req_w / $crop_w;
		}
		if ( $req_h > 0 ) {
			if ( $req_h > $crop_h ) {
				$upscale_prevented = true;
			}
			$scale_factors[] = $req_h / $crop_h;
		}

		$scale_down = min( $scale_factors );
		$dst_w      = max( 1, min( $crop_w, $source_width, (int) round( $crop_w * $scale_down ) ) );
		$dst_h      = max( 1, min( $crop_h, $source_height, (int) round( $crop_h * $scale_down ) ) );

		$uploads = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array();
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
			return self::make_error( 'lunara_crop_uploads_error', __( 'Uploads directory is unavailable.', 'lunara-core' ), array( 'status' => 500 ) );
		}

		$basedir   = rtrim( (string) $uploads['basedir'], '/\\' );
		$baseurl   = rtrim( (string) $uploads['baseurl'], '/' );
		$crops_dir = $basedir . '/lunara-crops';

		if ( function_exists( 'wp_mkdir_p' ) ) {
			if ( ! wp_mkdir_p( $crops_dir ) ) {
				return self::make_error( 'lunara_crop_mkdir_failed', __( 'Could not create crop output directory.', 'lunara-core' ), array( 'status' => 500 ) );
			}
		} elseif ( ! is_dir( $crops_dir ) && ! @mkdir( $crops_dir, 0755, true ) ) {
			return self::make_error( 'lunara_crop_mkdir_failed', __( 'Could not create crop output directory.', 'lunara-core' ), array( 'status' => 500 ) );
		}

		$raw_base = (string) pathinfo( $source_file, PATHINFO_FILENAME );
		$base     = function_exists( 'sanitize_file_name' ) ? sanitize_file_name( $raw_base ) : preg_replace( '/[^A-Za-z0-9._-]/', '-', $raw_base );
		$base     = '' !== $base ? $base : 'image-' . $attachment_id;

		$ext_map = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
			'image/gif'  => 'gif',
			'image/avif' => 'avif',
		);
		$ext     = strtolower( (string) pathinfo( $source_file, PATHINFO_EXTENSION ) );
		if ( '' === $ext && isset( $ext_map[ strtolower( $mime ) ] ) ) {
			$ext = $ext_map[ strtolower( $mime ) ];
		}
		if ( '' === $ext ) {
			$ext = 'jpg';
		}

		$aspect_slug = str_replace( ':', 'x', $aspect_key );
		$hash        = substr( md5( $attachment_id . '|' . $crop_x . '|' . $crop_y . '|' . $crop_w . '|' . $crop_h . '|' . $dst_w . '|' . $dst_h ), 0, 8 );
		$filename    = "{$base}-lunara-{$aspect_slug}-{$dst_w}x{$dst_h}-{$hash}.{$ext}";
		$dest_file   = $crops_dir . '/' . $filename;

		if ( realpath( $dest_file ) === realpath( $source_file ) ) {
			$filename  = "{$base}-lunara-crop-{$aspect_slug}-{$dst_w}x{$dst_h}-{$hash}.{$ext}";
			$dest_file = $crops_dir . '/' . $filename;
		}

		$cropped = $editor->crop( $crop_x, $crop_y, $crop_w, $crop_h, $dst_w, $dst_h, false );
		if ( self::is_error_value( $cropped ) ) {
			return $cropped;
		}

		$saved = $editor->save( $dest_file );
		if ( self::is_error_value( $saved ) ) {
			return $saved;
		}

		$actual_path = ( is_array( $saved ) && ! empty( $saved['path'] ) ) ? (string) $saved['path'] : $dest_file;
		if ( ! file_exists( $actual_path ) ) {
			return self::make_error( 'lunara_crop_save_missing', __( 'Cropped derivative file was not written.', 'lunara-core' ), array( 'status' => 500 ) );
		}

		$saved_w = is_array( $saved ) && ! empty( $saved['width'] ) ? (int) $saved['width'] : $dst_w;
		$saved_h = is_array( $saved ) && ! empty( $saved['height'] ) ? (int) $saved['height'] : $dst_h;
		$disk_sz = @getimagesize( $actual_path );
		if ( is_array( $disk_sz ) && ! empty( $disk_sz[0] ) && ! empty( $disk_sz[1] ) ) {
			$saved_w = (int) $disk_sz[0];
			$saved_h = (int) $disk_sz[1];
		}
		$actual_w = max( 1, min( $crop_w, $source_width, $saved_w ) );
		$actual_h = max( 1, min( $crop_h, $source_height, $saved_h ) );

		$actual_filename = basename( $actual_path );
		$relative_file   = 'lunara-crops/' . $actual_filename;
		$crop_url        = $baseurl . '/' . $relative_file;
		$crop_key        = ( '' !== $slot && 'custom' === $aspect_key ) ? $slot : $aspect_key;

		$crops = function_exists( 'get_post_meta' )
			? self::sanitize_image_crops( get_post_meta( $attachment_id, self::META_CROPS, true ) )
			: array();

		$old_relative = isset( $crops[ $crop_key ]['file'] ) ? (string) $crops[ $crop_key ]['file'] : '';

		$record = array(
			'file'          => $relative_file,
			'url'           => $crop_url,
			'width'         => $actual_w,
			'height'        => $actual_h,
			'source_width'  => $source_width,
			'source_height' => $source_height,
			'crop_rect'     => $rect,
			'focal_x'       => $focal_x,
			'focal_y'       => $focal_y,
			'zoom'          => $zoom,
			'fit'           => $fit,
			'aspect'        => $aspect_key,
			'updated_at'    => gmdate( 'c' ),
		);

		$crops[ $crop_key ] = $record;
		if ( function_exists( 'update_post_meta' ) ) {
			update_post_meta( $attachment_id, self::META_CROPS, $crops );
		}

		// Clean up obsolete replaced derivative strictly inside lunara-crops/.
		if ( '' !== $old_relative && $old_relative !== $relative_file ) {
			$still_used = false;
			foreach ( $crops as $existing_key => $existing_rec ) {
				if ( $existing_key !== $crop_key && isset( $existing_rec['file'] ) && $existing_rec['file'] === $old_relative ) {
					$still_used = true;
					break;
				}
			}
			if ( ! $still_used ) {
				self::delete_crop_file( $old_relative, $crops_dir, $source_file );
			}
		}

		if ( $post_id > 0 && '' !== $slot && function_exists( 'get_post_meta' ) && function_exists( 'update_post_meta' ) ) {
			$slots          = self::sanitize_framing_slots( get_post_meta( $post_id, self::META_SLOTS, true ) );
			$slots[ $slot ] = array(
				'focal_x'       => $focal_x,
				'focal_y'       => $focal_y,
				'zoom'          => $zoom,
				'fit'           => $fit,
				'aspect'        => $aspect_key,
				'attachment_id' => $attachment_id,
				'crop_rect'     => $rect,
				'crop_url'      => $crop_url,
				'crop_width'    => $actual_w,
				'crop_height'   => $actual_h,
				'crop_file'     => $relative_file,
			);
			update_post_meta( $post_id, self::META_SLOTS, $slots );
		}

		if ( ( 0 === $post_id || $post_id === $attachment_id ) && function_exists( 'update_post_meta' ) ) {
			update_post_meta( $attachment_id, self::META_FOCAL_X, $focal_x );
			update_post_meta( $attachment_id, self::META_FOCAL_Y, $focal_y );
			update_post_meta( $attachment_id, self::META_ZOOM, $zoom );
			update_post_meta( $attachment_id, self::META_FIT, $fit );
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'lunara_image_framing_updated', $post_id, $attachment_id, $slot );
		}

		return array(
			'attachment_id'     => $attachment_id,
			'post_id'           => $post_id,
			'slot'              => $slot,
			'aspect'            => $aspect_key,
			'crop_key'          => $crop_key,
			'file'              => $relative_file,
			'url'               => $crop_url,
			'width'             => $actual_w,
			'height'            => $actual_h,
			'source_width'      => $source_width,
			'source_height'     => $source_height,
			'crop_rect'         => $rect,
			'focal_x'           => $focal_x,
			'focal_y'           => $focal_y,
			'zoom'              => $zoom,
			'fit'               => $fit,
			'upscale_prevented' => $upscale_prevented,
		);
	}

	/**
	 * Safely delete a derivative crop file strictly within the lunara-crops/ directory.
	 *
	 * @param string $relative_file Relative upload path.
	 * @param string $crops_dir     Absolute path to lunara-crops/.
	 * @param string $source_file   Original attachment source path to guard against accidental deletion.
	 */
	private static function delete_crop_file( $relative_file, $crops_dir, $source_file = '' ) {
		$relative_file = self::sanitize_relative_crop_file( $relative_file );
		if ( '' === $relative_file || 0 !== strpos( $relative_file, 'lunara-crops/' ) ) {
			return;
		}
		$basedir   = dirname( rtrim( $crops_dir, '/\\' ) );
		$full_path = $basedir . '/' . $relative_file;
		if ( ! file_exists( $full_path ) || ! is_file( $full_path ) ) {
			return;
		}
		$real_crops = realpath( $crops_dir );
		$real_full  = realpath( $full_path );
		if ( ! $real_crops || ! $real_full || 0 !== strpos( $real_full, rtrim( $real_crops, '/\\' ) . DIRECTORY_SEPARATOR ) ) {
			return;
		}
		if ( '' !== $source_file && realpath( $source_file ) === $real_full ) {
			return;
		}
		if ( function_exists( 'wp_delete_file' ) ) {
			wp_delete_file( $real_full );
		} else {
			@unlink( $real_full );
		}
	}

	/**
	 * Clean up non-destructive crop derivatives when an attachment is permanently deleted.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function cleanup_attachment_crops( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 || ! function_exists( 'get_post_meta' ) || ! function_exists( 'wp_upload_dir' ) ) {
			return;
		}
		$crops = self::sanitize_image_crops( get_post_meta( $attachment_id, self::META_CROPS, true ) );
		if ( empty( $crops ) ) {
			return;
		}
		$uploads = wp_upload_dir();
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return;
		}
		$crops_dir   = rtrim( (string) $uploads['basedir'], '/\\' ) . '/lunara-crops';
		$source_file = function_exists( 'get_attached_file' ) ? (string) get_attached_file( $attachment_id ) : '';
		foreach ( $crops as $record ) {
			if ( ! empty( $record['file'] ) ) {
				self::delete_crop_file( (string) $record['file'], $crops_dir, $source_file );
			}
		}
	}

	/**
	 * Register REST route POST /wp-json/lunara/v1/image-framing/crop.
	 */
	public static function register_rest_routes() {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}

		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_CROP_ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_crop_image' ),
				'permission_callback' => array( __CLASS__, 'rest_crop_permissions' ),
				'args'                => array(
					'attachment_id' => array( 'type' => 'integer', 'default' => 0 ),
					'post_id'       => array( 'type' => 'integer', 'default' => 0 ),
					'slot'          => array( 'type' => 'string', 'default' => '' ),
					'aspect'        => array( 'type' => 'string', 'default' => '' ),
					'crop_rect'     => array( 'type' => 'object' ),
					'focal_x'       => array( 'type' => 'integer', 'default' => self::DEFAULT_X ),
					'focal_y'       => array( 'type' => 'integer', 'default' => self::DEFAULT_Y ),
					'zoom'          => array( 'type' => 'integer', 'default' => self::DEFAULT_ZOOM ),
					'fit'           => array( 'type' => 'string', 'default' => self::DEFAULT_FIT ),
					'target_width'  => array( 'type' => 'integer', 'default' => 0 ),
					'target_height' => array( 'type' => 'integer', 'default' => 0 ),
				),
			)
		);
	}

	/**
	 * Strict capability guard for the REST crop endpoint.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return bool|WP_Error
	 */
	public static function rest_crop_permissions( $request ) {
		if ( function_exists( 'is_user_logged_in' ) && ! is_user_logged_in() ) {
			return self::make_error( 'rest_forbidden', __( 'Authentication is required to crop Lunara Film imagery.', 'lunara-core' ), array( 'status' => 403 ) );
		}
		if ( ! function_exists( 'current_user_can' ) || ( ! current_user_can( 'upload_files' ) && ! current_user_can( 'edit_posts' ) ) ) {
			return self::make_error( 'rest_forbidden', __( 'You do not have permission to crop Lunara Film imagery.', 'lunara-core' ), array( 'status' => 403 ) );
		}

		$attachment_id = is_object( $request ) && method_exists( $request, 'get_param' ) ? self::to_absint( $request->get_param( 'attachment_id' ) ) : 0;
		$post_id       = is_object( $request ) && method_exists( $request, 'get_param' ) ? self::to_absint( $request->get_param( 'post_id' ) ) : 0;

		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			return self::make_error( 'rest_forbidden', __( 'You cannot edit this Lunara Film entry.', 'lunara-core' ), array( 'status' => 403 ) );
		}
		if ( $attachment_id > 0 && ! current_user_can( 'edit_post', $attachment_id ) ) {
			return self::make_error( 'rest_forbidden', __( 'You cannot edit this Media Library attachment.', 'lunara-core' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * REST endpoint callback: execute non-destructive crop & resize.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error|array<string,mixed>
	 */
	public static function rest_crop_image( $request ) {
		$get = static function ( $key, $default = null ) use ( $request ) {
			if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
				$v = $request->get_param( $key );
				return null !== $v ? $v : $default;
			}
			return $default;
		};

		$attachment_id = self::to_absint( $get( 'attachment_id', 0 ) );
		$args          = array(
			'post_id'       => self::to_absint( $get( 'post_id', 0 ) ),
			'slot'          => (string) $get( 'slot', '' ),
			'aspect'        => (string) $get( 'aspect', '' ),
			'crop_rect'     => $get( 'crop_rect', array() ),
			'focal_x'       => $get( 'focal_x', self::DEFAULT_X ),
			'focal_y'       => $get( 'focal_y', self::DEFAULT_Y ),
			'zoom'          => $get( 'zoom', self::DEFAULT_ZOOM ),
			'fit'           => $get( 'fit', self::DEFAULT_FIT ),
			'target_width'  => self::to_absint( $get( 'target_width', 0 ) ),
			'target_height' => self::to_absint( $get( 'target_height', 0 ) ),
		);

		$result = self::crop_attachment( $attachment_id, $args );
		if ( self::is_error_value( $result ) ) {
			return $result;
		}
		if ( function_exists( 'rest_ensure_response' ) ) {
			return rest_ensure_response( $result );
		}
		if ( class_exists( 'WP_REST_Response' ) ) {
			return new WP_REST_Response( $result, 200 );
		}
		return $result;
	}

	/**
	 * AJAX handler: wp_ajax_lunara_crop_image.
	 */
	public static function ajax_crop_image() {
		if ( function_exists( 'is_user_logged_in' ) && ! is_user_logged_in() ) {
			if ( function_exists( 'wp_send_json_error' ) ) {
				wp_send_json_error( array( 'code' => 'forbidden', 'message' => __( 'Sign in to crop Lunara Film imagery.', 'lunara-core' ) ), 403 );
			}
			return;
		}

		$nonce = isset( $_POST['nonce'] ) && is_scalar( $_POST['nonce'] ) ? (string) self::unslash( $_POST['nonce'] ) : '';
		if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, self::CROP_NONCE_ACTION ) ) {
			if ( function_exists( 'wp_send_json_error' ) ) {
				wp_send_json_error( array( 'code' => 'invalid_nonce', 'message' => __( 'Your session expired. Refresh the editor and try again.', 'lunara-core' ) ), 403 );
			}
			return;
		}

		if ( ! function_exists( 'current_user_can' ) || ( ! current_user_can( 'upload_files' ) && ! current_user_can( 'edit_posts' ) ) ) {
			if ( function_exists( 'wp_send_json_error' ) ) {
				wp_send_json_error( array( 'code' => 'forbidden', 'message' => __( 'You do not have permission to crop Lunara Film imagery.', 'lunara-core' ) ), 403 );
			}
			return;
		}

		$attachment_id = isset( $_POST['attachment_id'] ) ? self::to_absint( self::unslash( $_POST['attachment_id'] ) ) : 0;
		$post_id       = isset( $_POST['post_id'] ) ? self::to_absint( self::unslash( $_POST['post_id'] ) ) : 0;

		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			if ( function_exists( 'wp_send_json_error' ) ) {
				wp_send_json_error( array( 'code' => 'forbidden', 'message' => __( 'You cannot edit this Lunara Film entry.', 'lunara-core' ) ), 403 );
			}
			return;
		}
		if ( $attachment_id > 0 && ! current_user_can( 'edit_post', $attachment_id ) ) {
			if ( function_exists( 'wp_send_json_error' ) ) {
				wp_send_json_error( array( 'code' => 'forbidden', 'message' => __( 'You cannot edit this Media Library attachment.', 'lunara-core' ) ), 403 );
			}
			return;
		}
		if ( $attachment_id <= 0 && $post_id <= 0 ) {
			if ( function_exists( 'wp_send_json_error' ) ) {
				wp_send_json_error( array( 'code' => 'missing_target', 'message' => __( 'No target post or attachment specified.', 'lunara-core' ) ), 400 );
			}
			return;
		}

		$raw_rect = array();
		if ( isset( $_POST['crop_rect'] ) ) {
			$posted_rect = self::unslash( $_POST['crop_rect'] );
			if ( is_string( $posted_rect ) ) {
				$decoded  = json_decode( $posted_rect, true );
				$raw_rect = is_array( $decoded ) ? $decoded : array();
			} elseif ( is_array( $posted_rect ) ) {
				$raw_rect = $posted_rect;
			}
		}

		$args = array(
			'post_id'       => $post_id,
			'slot'          => isset( $_POST['slot'] ) ? (string) self::unslash( $_POST['slot'] ) : '',
			'aspect'        => isset( $_POST['aspect'] ) ? (string) self::unslash( $_POST['aspect'] ) : '',
			'crop_rect'     => $raw_rect,
			'focal_x'       => isset( $_POST['focal_x'] ) ? self::unslash( $_POST['focal_x'] ) : self::DEFAULT_X,
			'focal_y'       => isset( $_POST['focal_y'] ) ? self::unslash( $_POST['focal_y'] ) : self::DEFAULT_Y,
			'zoom'          => isset( $_POST['zoom'] ) ? self::unslash( $_POST['zoom'] ) : self::DEFAULT_ZOOM,
			'fit'           => isset( $_POST['fit'] ) ? self::unslash( $_POST['fit'] ) : self::DEFAULT_FIT,
			'target_width'  => isset( $_POST['target_width'] ) ? self::to_absint( self::unslash( $_POST['target_width'] ) ) : 0,
			'target_height' => isset( $_POST['target_height'] ) ? self::to_absint( self::unslash( $_POST['target_height'] ) ) : 0,
		);

		$result = self::crop_attachment( $attachment_id, $args );
		if ( self::is_error_value( $result ) ) {
			if ( is_object( $result ) && method_exists( $result, 'get_error_code' ) ) {
				$data   = $result->get_error_data();
				$status = is_array( $data ) && ! empty( $data['status'] ) ? (int) $data['status'] : 400;
				$code   = (string) $result->get_error_code();
				$msg    = (string) $result->get_error_message();
			} else {
				$status = isset( $result['data']['status'] ) ? (int) $result['data']['status'] : 400;
				$code   = (string) ( $result['code'] ?? 'crop_error' );
				$msg    = (string) ( $result['message'] ?? __( 'Image crop failed.', 'lunara-core' ) );
			}
			if ( function_exists( 'wp_send_json_error' ) ) {
				wp_send_json_error( array( 'code' => $code, 'message' => $msg ), $status );
			}
			return;
		}

		if ( function_exists( 'wp_send_json_success' ) ) {
			wp_send_json_success( $result );
		}
	}

	/**
	 * Register meta box on Reviews, Journal, Posts, Film Dossiers, Talent Profiles, and Attachments.
	 */
	public static function add_meta_boxes() {
		if ( ! function_exists( 'add_meta_box' ) ) {
			return;
		}
		foreach ( self::supported_post_types() as $post_type ) {
			add_meta_box(
				'lunara-image-framing-studio',
				__( 'Lunara Film Image Framing & Crop Studio', 'lunara-core' ),
				array( __CLASS__, 'render_meta_box' ),
				$post_type,
				'normal',
				'high'
			);
			if ( 'post' !== $post_type && function_exists( 'remove_meta_box' ) ) {
				remove_meta_box( 'postcustom', $post_type, 'normal' );
			}
		}
	}

	/**
	 * Enqueue Framing Studio CSS + JS + AJAX/REST configuration.
	 */
	private static function enqueue_studio_bundle() {
		$css_path = LUNARA_CORE_DIR . 'assets/css/lunara-image-framing.css';
		$js_path  = LUNARA_CORE_DIR . 'assets/js/lunara-image-framing.js';

		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style(
				'lunara-image-framing-studio',
				LUNARA_CORE_URL . 'assets/css/lunara-image-framing.css',
				array(),
				file_exists( $css_path ) ? (string) filemtime( $css_path ) : LUNARA_CORE_VERSION
			);
		}
		if ( function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script(
				'lunara-image-framing-studio',
				LUNARA_CORE_URL . 'assets/js/lunara-image-framing.js',
				array(),
				file_exists( $js_path ) ? (string) filemtime( $js_path ) : LUNARA_CORE_VERSION,
				true
			);
		}
		if ( function_exists( 'wp_localize_script' ) ) {
			wp_localize_script(
				'lunara-image-framing-studio',
				'LunaraImageFraming',
				array(
					'ajaxUrl'    => function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : '/wp-admin/admin-ajax.php',
					'cropAction' => self::AJAX_CROP_ACTION,
					'cropNonce'  => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( self::CROP_NONCE_ACTION ) : '',
					'restUrl'    => function_exists( 'rest_url' ) ? self::clean_url( rest_url( self::REST_NAMESPACE . self::REST_CROP_ROUTE ) ) : '',
					'restNonce'  => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '',
					'strings'    => array(
						'cropping'      => __( 'Cropping & saving Lunara Film derivative…', 'lunara-core' ),
						'cropped'       => __( 'Saved non-destructive crop derivative:', 'lunara-core' ),
						'cropFailed'    => __( 'Could not crop this image.', 'lunara-core' ),
						'upscaleClamp'  => __( 'Clamped to source dimensions (zero upscaling).', 'lunara-core' ),
						'slotActive'    => __( 'Editing slot framing:', 'lunara-core' ),
						'slotOff'       => __( 'This slot is currently set to Off in Lunara Film Review Image Studio.', 'lunara-core' ),
						'missingImage'  => __( 'Select or import an image first to preview and crop.', 'lunara-core' ),
						'remotePending' => __( 'Remote URL — saving a crop will import it into the Media Library first.', 'lunara-core' ),
					),
				)
			);
		}
	}

	/**
	 * Enqueue Framing Studio assets on supported edit screens and Media Library.
	 *
	 * @param string $hook Current admin hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'upload.php' === $hook ) {
			self::enqueue_studio_bundle();
			return;
		}
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( (string) $screen->post_type, self::supported_post_types(), true ) ) {
			return;
		}
		self::enqueue_studio_bundle();
	}

	/**
	 * Enqueue Framing Studio assets whenever wp_enqueue_media() runs in wp-admin.
	 */
	public static function enqueue_media_assets() {
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			self::enqueue_studio_bundle();
		}
	}

	/**
	 * Render the interactive Visual Image Framing & Crop Studio meta box.
	 *
	 * @param WP_Post|object $post Current post.
	 */
	public static function render_meta_box( $post ) {
		$post_id   = isset( $post->ID ) ? (int) $post->ID : 0;
		$post_type = isset( $post->post_type ) ? (string) $post->post_type : ( $post_id > 0 && function_exists( 'get_post_type' ) ? (string) get_post_type( $post_id ) : 'post' );

		if ( 'attachment' === $post_type && function_exists( 'wp_attachment_is_image' ) && ! wp_attachment_is_image( $post_id ) ) {
			echo '<p class="lunara-framing-studio__intro">' . esc_html__( 'Lunara Film Image Framing & Crop Studio applies to image attachments.', 'lunara-core' ) . '</p>';
			return;
		}

		$framing      = self::get_framing( $post_id );
		$slot_sources = self::resolve_slot_sources( $post_id );
		$slot_keys    = array_keys( $slot_sources );
		$initial_slot = isset( $slot_sources['hero_banner'] ) ? 'hero_banner' : ( $slot_keys[0] ?? 'hero_banner' );
		$initial_data = $slot_sources[ $initial_slot ] ?? array(
			'slot'          => $initial_slot,
			'aspect'        => '16:9',
			'url'           => self::resolve_preview_url( $post_id ),
			'source_url'    => self::resolve_preview_url( $post_id ),
			'attachment_id' => 0,
			'source_width'  => 0,
			'source_height' => 0,
			'framing'       => $framing,
		);

		$preview_url     = (string) ( $initial_data['source_url'] ?: $initial_data['url'] );
		$initial_framing = is_array( $initial_data['framing'] ?? null ) ? $initial_data['framing'] : $framing;
		$stored_slots    = ( $post_id > 0 && function_exists( 'get_post_meta' ) && self::has_stored_meta( $post_id, self::META_SLOTS ) )
			? self::sanitize_framing_slots( get_post_meta( $post_id, self::META_SLOTS, true ) )
			: array();
		$slots_json      = empty( $stored_slots ) ? '{}' : self::encode_json( $stored_slots );
		$sources_json    = self::encode_json( $slot_sources );

		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		}
		?>
		<div
			class="lunara-framing-studio"
			data-lunara-framing-studio
			data-post-id="<?php echo (int) $post_id; ?>"
			data-post-type="<?php echo esc_attr( $post_type ); ?>"
			data-active-slot="<?php echo esc_attr( $initial_slot ); ?>"
			data-default-x="<?php echo (int) self::DEFAULT_X; ?>"
			data-default-y="<?php echo (int) self::DEFAULT_Y; ?>"
			data-slot-sources="<?php echo esc_attr( $sources_json ); ?>"
			data-crop-nonce="<?php echo esc_attr( function_exists( 'wp_create_nonce' ) ? wp_create_nonce( self::CROP_NONCE_ACTION ) : '' ); ?>"
			data-ajax-url="<?php echo esc_attr( function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : '' ); ?>"
			data-rest-url="<?php echo esc_attr( function_exists( 'rest_url' ) ? self::clean_url( rest_url( self::REST_NAMESPACE . self::REST_CROP_ROUTE ) ) : '' ); ?>"
			data-rest-nonce="<?php echo esc_attr( function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '' ); ?>"
		>
			<input type="hidden" name="lunara_image_framing_slots" data-framing-slots-input value="<?php echo esc_attr( $slots_json ); ?>" />

			<p class="lunara-framing-studio__intro">
				<?php esc_html_e( 'Lunara Film Image Framing Studio: click the subject (such as an actor’s eyes) to set the focal point, or drag the crop frame and apply a non-upscaling crop for each placement.', 'lunara-core' ); ?>
			</p>

			<div class="lunara-framing-studio__slots" role="tablist" aria-label="<?php esc_attr_e( 'Lunara Film image placement slots', 'lunara-core' ); ?>">
				<?php foreach ( $slot_sources as $slot_key => $slot_info ) : ?>
					<?php $is_active = ( $slot_key === $initial_slot ); ?>
					<button
						type="button"
						role="tab"
						class="lunara-framing-studio__slot-tab<?php echo $is_active ? ' is-active' : ''; ?>"
						data-framing-slot-tab="<?php echo esc_attr( $slot_key ); ?>"
						aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>"
					>
						<?php echo esc_html( $slot_info['label'] ); ?>
					</button>
				<?php endforeach; ?>
			</div>

			<div class="lunara-framing-studio__workspace">
				<div class="lunara-framing-studio__stage-wrap">
					<div
						class="lunara-framing-studio__stage<?php echo '' === $preview_url ? ' is-empty' : ''; ?>"
						data-framing-stage
						tabindex="0"
						role="application"
						aria-label="<?php esc_attr_e( 'Click to position focal point or drag crop box handles', 'lunara-core' ); ?>"
					>
						<div class="lunara-framing-studio__canvas" data-framing-canvas<?php echo '' === $preview_url ? ' hidden' : ''; ?>>
							<?php if ( '' !== $preview_url ) : ?>
								<img class="lunara-framing-studio__source" data-framing-source src="<?php echo esc_url( $preview_url ); ?>" alt="" draggable="false" />
							<?php endif; ?>
							<div class="lunara-framing-studio__crop-box" data-framing-crop-box>
								<span class="lunara-framing-studio__thirds" aria-hidden="true"></span>
								<button type="button" class="lunara-framing-studio__handle is-nw" data-crop-handle="nw" aria-label="<?php esc_attr_e( 'Resize crop top-left', 'lunara-core' ); ?>"></button>
								<button type="button" class="lunara-framing-studio__handle is-ne" data-crop-handle="ne" aria-label="<?php esc_attr_e( 'Resize crop top-right', 'lunara-core' ); ?>"></button>
								<button type="button" class="lunara-framing-studio__handle is-sw" data-crop-handle="sw" aria-label="<?php esc_attr_e( 'Resize crop bottom-left', 'lunara-core' ); ?>"></button>
								<button type="button" class="lunara-framing-studio__handle is-se" data-crop-handle="se" aria-label="<?php esc_attr_e( 'Resize crop bottom-right', 'lunara-core' ); ?>"></button>
							</div>
							<span class="lunara-framing-studio__crosshair" data-framing-crosshair style="left:<?php echo (int) $initial_framing['focal_x']; ?>%;top:<?php echo (int) $initial_framing['focal_y']; ?>%;" aria-hidden="true"></span>
						</div>
						<div class="lunara-framing-studio__empty" data-framing-empty<?php echo '' !== $preview_url ? ' hidden' : ''; ?>>
							<?php esc_html_e( 'Set a Featured Image (or slot artwork in Lunara Film Review Image Studio) to preview and crop.', 'lunara-core' ); ?>
						</div>
					</div>

					<div class="lunara-framing-studio__controls">
						<label class="lunara-framing-studio__field">
							<span><?php esc_html_e( 'Focal X (%)', 'lunara-core' ); ?></span>
							<input type="number" name="lunara_focal_x" data-framing-x min="0" max="100" step="1" value="<?php echo (int) $framing['focal_x']; ?>" />
						</label>
						<label class="lunara-framing-studio__field">
							<span><?php esc_html_e( 'Focal Y (%)', 'lunara-core' ); ?></span>
							<input type="number" name="lunara_focal_y" data-framing-y min="0" max="100" step="1" value="<?php echo (int) $framing['focal_y']; ?>" />
						</label>
						<label class="lunara-framing-studio__field lunara-framing-studio__field--zoom">
							<span><?php esc_html_e( 'Zoom', 'lunara-core' ); ?> (<strong data-framing-zoom-label><?php echo (int) $framing['zoom']; ?>%</strong>)</span>
							<input type="range" name="lunara_image_zoom" data-framing-zoom min="100" max="160" step="1" value="<?php echo (int) $framing['zoom']; ?>" />
						</label>
						<label class="lunara-framing-studio__field">
							<span><?php esc_html_e( 'Framing Mode', 'lunara-core' ); ?></span>
							<select name="lunara_image_fit" data-framing-fit>
								<option value="cover" <?php echo 'cover' === $framing['fit'] ? 'selected="selected"' : ''; ?>><?php esc_html_e( 'Full Bleed Crop', 'lunara-core' ); ?></option>
								<option value="contain" <?php echo 'contain' === $framing['fit'] ? 'selected="selected"' : ''; ?>><?php esc_html_e( 'Full Frame (No Crop)', 'lunara-core' ); ?></option>
							</select>
						</label>
						<button type="button" class="button lunara-framing-studio__reset" data-framing-reset><?php esc_html_e( 'Reset (50% / 30%)', 'lunara-core' ); ?></button>
					</div>

					<div class="lunara-framing-studio__crop-bar">
						<div class="lunara-framing-studio__aspect-group" role="group" aria-label="<?php esc_attr_e( 'Crop aspect ratio', 'lunara-core' ); ?>">
							<?php foreach ( array( '16:9', '4:3', '2:3', '3:4', 'custom' ) as $aspect_opt ) : ?>
								<?php $is_aspect = ( ( $initial_data['aspect'] ?? '16:9' ) === $aspect_opt ); ?>
								<button
									type="button"
									class="button lunara-framing-studio__aspect-btn<?php echo $is_aspect ? ' is-active' : ''; ?>"
									data-framing-aspect-btn="<?php echo esc_attr( $aspect_opt ); ?>"
									aria-pressed="<?php echo $is_aspect ? 'true' : 'false'; ?>"
								>
									<?php echo esc_html( 'custom' === $aspect_opt ? __( 'Custom', 'lunara-core' ) : $aspect_opt ); ?>
								</button>
							<?php endforeach; ?>
						</div>

						<div class="lunara-framing-studio__resize-fields">
							<span class="lunara-framing-studio__dims" data-framing-source-dims>
								<?php
								if ( ! empty( $initial_data['source_width'] ) && ! empty( $initial_data['source_height'] ) ) {
									echo esc_html( sprintf( __( 'Source: %1$d × %2$d px', 'lunara-core' ), (int) $initial_data['source_width'], (int) $initial_data['source_height'] ) );
								} else {
									esc_html_e( 'Source dimensions load from media', 'lunara-core' );
								}
								?>
							</span>
							<label class="lunara-framing-studio__field">
								<span><?php esc_html_e( 'Target Width (px)', 'lunara-core' ); ?></span>
								<input type="number" form="" data-framing-target-w min="1" step="1" value="<?php echo ! empty( $initial_data['source_width'] ) ? (int) $initial_data['source_width'] : ''; ?>" />
							</label>
							<label class="lunara-framing-studio__field">
								<span><?php esc_html_e( 'Target Height (px)', 'lunara-core' ); ?></span>
								<input type="number" form="" data-framing-target-h min="1" step="1" value="<?php echo ! empty( $initial_data['source_height'] ) ? (int) $initial_data['source_height'] : ''; ?>" />
							</label>
							<button type="button" class="button button-primary lunara-framing-studio__apply" data-framing-apply-crop>
								<?php esc_html_e( 'Apply Crop & Resize', 'lunara-core' ); ?>
							</button>
						</div>

						<p class="lunara-framing-studio__status" data-framing-crop-status role="status" aria-live="polite">
							<?php
							if ( ! empty( $initial_data['is_cropped'] ) && ! empty( $initial_data['width'] ) && ! empty( $initial_data['height'] ) ) {
								echo esc_html( sprintf( __( 'Active crop derivative: %1$d × %2$d px', 'lunara-core' ), (int) $initial_data['width'], (int) $initial_data['height'] ) );
							}
							?>
						</p>
					</div>
				</div>

				<div class="lunara-framing-studio__previews" aria-label="<?php esc_attr_e( 'Live crop previews', 'lunara-core' ); ?>">
					<?php
					$frames = array(
						'hero_banner'  => array( 'label' => __( '16:9 Widescreen Hero', 'lunara-core' ), 'ratio' => '16-9', 'aspect' => '16:9' ),
						'journal_hero' => array( 'label' => __( '4:3 Journal Card', 'lunara-core' ), 'ratio' => '4-3', 'aspect' => '4:3' ),
						'card'         => array( 'label' => __( '2:3 Archive Card', 'lunara-core' ), 'ratio' => '2-3', 'aspect' => '2:3' ),
						'featured'     => array( 'label' => __( '3:4 Mobile Portrait', 'lunara-core' ), 'ratio' => '3-4', 'aspect' => '3:4' ),
					);
					foreach ( $frames as $frame_slot => $frame ) :
						$slot_data    = $slot_sources[ $frame_slot ] ?? self::resolve_slot_image_data( $post_id, $frame_slot, 0, $frame['aspect'] );
						$slot_url     = (string) ( $slot_data['url'] ?? '' );
						if ( '' === $slot_url && '' !== $preview_url ) {
							$slot_url = $preview_url;
						}
						$slot_framing = is_array( $slot_data['framing'] ?? null ) ? $slot_data['framing'] : $framing;
						$slot_fit     = 'contain' === ( $slot_framing['fit'] ?? 'cover' ) ? 'contain' : 'cover';
						$slot_fx      = (int) ( $slot_framing['focal_x'] ?? self::DEFAULT_X );
						$slot_fy      = (int) ( $slot_framing['focal_y'] ?? self::DEFAULT_Y );
						$slot_zoom    = (int) ( $slot_framing['zoom'] ?? self::DEFAULT_ZOOM );
						$slot_cropped = ! empty( $slot_data['is_cropped'] );

						$img_style = 'object-position:' . $slot_fx . '% ' . $slot_fy . '%;object-fit:' . $slot_fit . ';';
						if ( ! $slot_cropped && 'cover' === $slot_fit && $slot_zoom > 100 ) {
							$img_style .= 'transform-origin:' . $slot_fx . '% ' . $slot_fy . '%;transform:scale(' . number_format( $slot_zoom / 100, 2, '.', '' ) . ');';
						}
						?>
						<figure class="lunara-framing-preview" data-framing-preview-card="<?php echo esc_attr( $frame_slot ); ?>">
							<div class="lunara-framing-preview__box is-ratio-<?php echo esc_attr( $frame['ratio'] ); ?>">
								<?php if ( '' !== $slot_url ) : ?>
									<img data-framing-preview-img data-preview-slot="<?php echo esc_attr( $frame_slot ); ?>" src="<?php echo esc_url( $slot_url ); ?>" alt="" style="<?php echo esc_attr( $img_style ); ?>" />
								<?php else : ?>
									<span class="lunara-framing-preview__placeholder"><?php echo esc_html( $frame['ratio'] ); ?></span>
								<?php endif; ?>
							</div>
							<figcaption>
								<?php echo esc_html( $frame['label'] ); ?>
								<?php if ( $slot_cropped && ! empty( $slot_data['width'] ) && ! empty( $slot_data['height'] ) ) : ?>
									<span class="lunara-framing-preview__badge" data-preview-crop-badge><?php echo esc_html( (int) $slot_data['width'] . '×' . (int) $slot_data['height'] ); ?></span>
								<?php endif; ?>
							</figcaption>
						</figure>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Add compact focal-point & non-destructive crop controls to the Media Library detail modal.
	 *
	 * @param array<string,mixed> $form_fields Existing attachment fields.
	 * @param WP_Post             $post        Attachment post object.
	 * @return array<string,mixed>
	 */
	public static function attachment_fields_to_edit( $form_fields, $post ) {
		if ( ! is_object( $post ) || empty( $post->ID ) ) {
			return $form_fields;
		}
		$attachment_id = (int) $post->ID;
		if ( function_exists( 'wp_attachment_is_image' ) && ! wp_attachment_is_image( $attachment_id ) ) {
			return $form_fields;
		}

		$framing = self::get_framing( $attachment_id, '', $attachment_id );
		$url     = self::attachment_url( $attachment_id );
		$dims    = self::attachment_dimensions( $attachment_id );
		$crops   = function_exists( 'get_post_meta' )
			? self::sanitize_image_crops( get_post_meta( $attachment_id, self::META_CROPS, true ) )
			: array();

		$nonce      = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( self::CROP_NONCE_ACTION ) : '';
		$ajax_url   = function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : '';
		$rest_url   = function_exists( 'rest_url' ) ? self::clean_url( rest_url( self::REST_NAMESPACE . self::REST_CROP_ROUTE ) ) : '';
		$rest_nonce = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '';

		ob_start();
		?>
		<div
			class="lunara-attachment-framing"
			data-lunara-attachment-framing
			data-attachment-id="<?php echo (int) $attachment_id; ?>"
			data-source-width="<?php echo (int) $dims['width']; ?>"
			data-source-height="<?php echo (int) $dims['height']; ?>"
			data-crop-nonce="<?php echo esc_attr( $nonce ); ?>"
			data-ajax-url="<?php echo esc_attr( $ajax_url ); ?>"
			data-rest-url="<?php echo esc_attr( $rest_url ); ?>"
			data-rest-nonce="<?php echo esc_attr( $rest_nonce ); ?>"
		>
			<?php if ( '' !== $url ) : ?>
				<div class="lunara-attachment-framing__stage" data-attachment-framing-stage>
					<img src="<?php echo esc_url( $url ); ?>" alt="" draggable="false" />
					<span class="lunara-framing-studio__crosshair" data-attachment-framing-crosshair style="left:<?php echo (int) $framing['focal_x']; ?>%;top:<?php echo (int) $framing['focal_y']; ?>%;" aria-hidden="true"></span>
				</div>
			<?php endif; ?>
			<div class="lunara-attachment-framing__inputs">
				<label>
					<span><?php esc_html_e( 'Focal X (%)', 'lunara-core' ); ?></span>
					<input type="number" min="0" max="100" step="1" name="attachments[<?php echo (int) $attachment_id; ?>][lunara_focal_x]" data-attachment-x value="<?php echo (int) $framing['focal_x']; ?>" />
				</label>
				<label>
					<span><?php esc_html_e( 'Focal Y (%)', 'lunara-core' ); ?></span>
					<input type="number" min="0" max="100" step="1" name="attachments[<?php echo (int) $attachment_id; ?>][lunara_focal_y]" data-attachment-y value="<?php echo (int) $framing['focal_y']; ?>" />
				</label>
				<label>
					<span><?php esc_html_e( 'Zoom (%)', 'lunara-core' ); ?></span>
					<input type="number" min="100" max="160" step="1" name="attachments[<?php echo (int) $attachment_id; ?>][lunara_image_zoom]" data-attachment-zoom value="<?php echo (int) $framing['zoom']; ?>" />
				</label>
				<label>
					<span><?php esc_html_e( 'Fit', 'lunara-core' ); ?></span>
					<select name="attachments[<?php echo (int) $attachment_id; ?>][lunara_image_fit]" data-attachment-fit>
						<option value="cover" <?php echo 'cover' === $framing['fit'] ? 'selected="selected"' : ''; ?>><?php esc_html_e( 'Full Bleed Crop', 'lunara-core' ); ?></option>
						<option value="contain" <?php echo 'contain' === $framing['fit'] ? 'selected="selected"' : ''; ?>><?php esc_html_e( 'Full Frame (No Crop)', 'lunara-core' ); ?></option>
					</select>
				</label>
			</div>
			<div class="lunara-attachment-framing__crop-row">
				<select data-attachment-aspect aria-label="<?php esc_attr_e( 'Crop aspect ratio', 'lunara-core' ); ?>">
					<option value="16:9">16:9</option>
					<option value="4:3">4:3</option>
					<option value="2:3">2:3</option>
					<option value="3:4">3:4</option>
				</select>
				<button type="button" class="button lunara-attachment-framing__btn" data-attachment-crop-btn>
					<?php esc_html_e( 'Apply Crop & Resize', 'lunara-core' ); ?>
				</button>
			</div>
			<p class="lunara-attachment-framing__status" data-attachment-crop-status role="status" aria-live="polite"></p>
			<?php if ( ! empty( $crops ) ) : ?>
				<ul class="lunara-attachment-framing__crops" data-attachment-crops-list>
					<?php foreach ( $crops as $crop_key => $crop_item ) : ?>
						<li><?php echo esc_html( $crop_key . ' (' . (int) $crop_item['width'] . '×' . (int) $crop_item['height'] . ' px)' ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
		$html = (string) ob_get_clean();

		$form_fields['lunara_attachment_framing'] = array(
			'label' => __( 'Lunara Film Image Framing', 'lunara-core' ),
			'input' => 'html',
			'html'  => $html,
			'helps' => __( 'Set default focal point and generate non-upscaling Lunara Film crops (16:9, 4:3, 2:3, 3:4).', 'lunara-core' ),
		);

		return $form_fields;
	}

	/**
	 * Persist attachment framing fields submitted from the Media Library modal or details pane.
	 *
	 * @param array<string,mixed> $post       Attachment post array.
	 * @param array<string,mixed> $attachment Submitted attachment fields.
	 * @return array<string,mixed>
	 */
	public static function attachment_fields_to_save( $post, $attachment ) {
		$attachment_id = isset( $post['ID'] ) ? (int) $post['ID'] : 0;
		if ( $attachment_id <= 0 || ! is_array( $attachment ) ) {
			return $post;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $attachment_id ) ) {
			return $post;
		}

		$updated = false;
		if ( isset( $attachment['lunara_focal_x'] ) && function_exists( 'update_post_meta' ) ) {
			update_post_meta( $attachment_id, self::META_FOCAL_X, self::sanitize_focal_x( $attachment['lunara_focal_x'] ) );
			$updated = true;
		}
		if ( isset( $attachment['lunara_focal_y'] ) && function_exists( 'update_post_meta' ) ) {
			update_post_meta( $attachment_id, self::META_FOCAL_Y, self::sanitize_focal_y( $attachment['lunara_focal_y'] ) );
			$updated = true;
		}
		if ( isset( $attachment['lunara_image_zoom'] ) && function_exists( 'update_post_meta' ) ) {
			update_post_meta( $attachment_id, self::META_ZOOM, self::sanitize_zoom( $attachment['lunara_image_zoom'] ) );
			$updated = true;
		}
		if ( isset( $attachment['lunara_image_fit'] ) && function_exists( 'update_post_meta' ) ) {
			update_post_meta( $attachment_id, self::META_FIT, self::sanitize_fit( $attachment['lunara_image_fit'] ) );
			$updated = true;
		}

		if ( $updated && function_exists( 'do_action' ) ) {
			do_action( 'lunara_image_framing_updated', 0, $attachment_id, '' );
		}

		return $post;
	}

	/**
	 * Handle attachment edit screen save (`edit_attachment`).
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function save_attachment( $attachment_id ) {
		self::save( (int) $attachment_id, null, true );
	}

	/**
	 * Save framing meta safely on post/attachment save.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post object.
	 * @param bool         $update  Whether updating.
	 */
	public static function save( $post_id, $post = null, $update = false ) {
		unset( $post, $update );
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) )
			|| ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) ) ) {
			return;
		}
		if ( class_exists( 'Lunara_Review_Draft_Import_Admin', false ) && method_exists( 'Lunara_Review_Draft_Import_Admin', 'is_harvesting' ) && Lunara_Review_Draft_Import_Admin::is_harvesting() ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) ) {
			return;
		}
		$nonce = self::unslash( $_POST[ self::NONCE_NAME ] );
		if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( (string) $nonce, self::NONCE_ACTION ) ) {
			return;
		}
		if ( ! isset( $_POST['post_ID'] ) || ! is_scalar( $_POST['post_ID'] ) || self::to_absint( self::unslash( $_POST['post_ID'] ) ) !== $post_id ) {
			return;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$raw_x    = isset( $_POST['lunara_focal_x'] ) ? self::unslash( $_POST['lunara_focal_x'] ) : self::DEFAULT_X;
		$raw_y    = isset( $_POST['lunara_focal_y'] ) ? self::unslash( $_POST['lunara_focal_y'] ) : self::DEFAULT_Y;
		$raw_zoom = isset( $_POST['lunara_image_zoom'] ) ? self::unslash( $_POST['lunara_image_zoom'] ) : self::DEFAULT_ZOOM;
		$raw_fit  = isset( $_POST['lunara_image_fit'] ) ? self::unslash( $_POST['lunara_image_fit'] ) : self::DEFAULT_FIT;

		update_post_meta( $post_id, self::META_FOCAL_X, self::sanitize_focal_x( $raw_x ) );
		update_post_meta( $post_id, self::META_FOCAL_Y, self::sanitize_focal_y( $raw_y ) );
		update_post_meta( $post_id, self::META_ZOOM, self::sanitize_zoom( $raw_zoom ) );
		update_post_meta( $post_id, self::META_FIT, self::sanitize_fit( $raw_fit ) );

		if ( isset( $_POST['lunara_image_framing_slots'] ) ) {
			$raw_slots = self::unslash( $_POST['lunara_image_framing_slots'] );
			$slots     = self::sanitize_framing_slots( $raw_slots );
			if ( empty( $slots ) ) {
				if ( function_exists( 'delete_post_meta' ) ) {
					delete_post_meta( $post_id, self::META_SLOTS );
				} else {
					update_post_meta( $post_id, self::META_SLOTS, array() );
				}
			} else {
				update_post_meta( $post_id, self::META_SLOTS, $slots );
			}
		}

		if ( function_exists( 'do_action' ) ) {
			$is_att = function_exists( 'get_post_type' ) && 'attachment' === get_post_type( $post_id );
			do_action( 'lunara_image_framing_updated', $post_id, $is_att ? $post_id : 0, '' );
		}
	}
}
