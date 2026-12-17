<?php
/**
 * Visual Image Framing & Resize Studio.
 *
 * Gives Reviews, Journal dispatches, and Posts click-to-focus focal-point
 * coordinates (X/Y), zoom scale, and fit mode (Full Bleed vs Full Frame) with
 * a live 4-aspect preview (16:9 Hero, 4:3 Journal, 2:3 Archive, 3:4 Mobile)
 * so editorial photography is never off-center or awkwardly cropped.
 *
 * @package Lunara_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Lunara_Image_Framing {

	const NONCE_ACTION = 'lunara_image_framing_save';
	const NONCE_NAME   = 'lunara_image_framing_nonce';

	const META_FOCAL_X = '_lunara_focal_x';
	const META_FOCAL_Y = '_lunara_focal_y';
	const META_ZOOM    = '_lunara_image_zoom';
	const META_FIT     = '_lunara_image_fit';

	const DEFAULT_X    = 50;
	const DEFAULT_Y    = 30;
	const DEFAULT_ZOOM = 100;
	const DEFAULT_FIT  = 'cover';

	/**
	 * Post types that receive the visual framing studio.
	 *
	 * @return array<int,string>
	 */
	public static function supported_post_types() {
		return array( 'review', 'journal', 'post' );
	}

	/**
	 * Register WordPress hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta' ), 30 );
		foreach ( self::supported_post_types() as $post_type ) {
			add_action( 'save_post_' . $post_type, array( __CLASS__, 'save' ), 25, 3 );
		}

		if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
			return;
		}

		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Register framing meta keys for REST/editor portability.
	 */
	public static function register_meta() {
		if ( ! function_exists( 'register_post_meta' ) ) {
			return;
		}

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
		}
	}

	/**
	 * Meta edit capability check.
	 *
	 * @param bool   $allowed  Default allowed flag.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id  Post ID.
	 * @return bool
	 */
	public static function can_edit_meta( $allowed = false, $meta_key = '', $post_id = 0 ) {
		if ( ! function_exists( 'current_user_can' ) ) {
			return false;
		}
		return $post_id > 0 ? current_user_can( 'edit_post', $post_id ) : current_user_can( 'edit_posts' );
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
	 * Read validated framing settings for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{focal_x:int,focal_y:int,zoom:int,fit:string,object_position:string,has_custom:bool}
	 */
	public static function get_framing( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return array(
				'focal_x'         => self::DEFAULT_X,
				'focal_y'         => self::DEFAULT_Y,
				'zoom'            => self::DEFAULT_ZOOM,
				'fit'             => self::DEFAULT_FIT,
				'object_position' => self::DEFAULT_X . '% ' . self::DEFAULT_Y . '%',
				'has_custom'      => false,
			);
		}

		$raw_x    = get_post_meta( $post_id, self::META_FOCAL_X, true );
		$raw_y    = get_post_meta( $post_id, self::META_FOCAL_Y, true );
		$raw_zoom = get_post_meta( $post_id, self::META_ZOOM, true );
		$raw_fit  = get_post_meta( $post_id, self::META_FIT, true );

		$has_custom = ( '' !== $raw_x && null !== $raw_x )
			|| ( '' !== $raw_y && null !== $raw_y )
			|| ( '' !== $raw_zoom && null !== $raw_zoom )
			|| ( '' !== $raw_fit && null !== $raw_fit );

		$x    = self::sanitize_focal_x( $raw_x );
		$y    = self::sanitize_focal_y( $raw_y );
		$zoom = self::sanitize_zoom( $raw_zoom );
		$fit  = self::sanitize_fit( $raw_fit );

		return array(
			'focal_x'         => $x,
			'focal_y'         => $y,
			'zoom'            => $zoom,
			'fit'             => $fit,
			'object_position' => $x . '% ' . $y . '%',
			'has_custom'      => $has_custom,
		);
	}

	/**
	 * Build a safe inline CSS style string for an <img> carrying saved framing.
	 *
	 * @param int $post_id Post ID.
	 * @return string Empty string when defaults apply, or CSS declarations.
	 */
	public static function img_style_attr( $post_id ) {
		$f = self::get_framing( $post_id );
		if ( ! $f['has_custom'] ) {
			return '';
		}
		$parts = array(
			'object-position:' . $f['focal_x'] . '% ' . $f['focal_y'] . '%',
			'object-fit:' . ( 'contain' === $f['fit'] ? 'contain' : 'cover' ),
		);
		if ( 'cover' === $f['fit'] && $f['zoom'] > 100 ) {
			$scale   = number_format( $f['zoom'] / 100, 2, '.', '' );
			$parts[] = 'transform-origin:' . $f['focal_x'] . '% ' . $f['focal_y'] . '%';
			$parts[] = 'transform:scale(' . $scale . ')';
		}
		return implode( ';', $parts ) . ';';
	}

	/**
	 * Resolve the best preview image URL for the admin framing canvas.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function resolve_preview_url( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return '';
		}

		// For Reviews, prefer the Hero Banner slot when configured in Review Image Studio.
		if (
			function_exists( 'get_post_type' )
			&& 'review' === get_post_type( $post_id )
			&& class_exists( 'Lunara_Review_Image_Studio' )
			&& method_exists( 'Lunara_Review_Image_Studio', 'resolve_slot' )
		) {
			$hero = Lunara_Review_Image_Studio::resolve_slot( $post_id, 'hero_banner' );
			if ( is_array( $hero ) && ! empty( $hero['url'] ) ) {
				return (string) $hero['url'];
			}
		}

		if ( function_exists( 'get_the_post_thumbnail_url' ) ) {
			$thumb = get_the_post_thumbnail_url( $post_id, 'large' );
			if ( is_string( $thumb ) && '' !== $thumb ) {
				return $thumb;
			}
		}

		return '';
	}

	/**
	 * Register meta box on Reviews, Journal, and Posts.
	 */
	public static function add_meta_boxes() {
		if ( ! function_exists( 'add_meta_box' ) ) {
			return;
		}
		foreach ( self::supported_post_types() as $post_type ) {
			add_meta_box(
				'lunara-image-framing-studio',
				__( 'Image Framing & Focal Studio', 'lunara-core' ),
				array( __CLASS__, 'render_meta_box' ),
				$post_type,
				'normal',
				'high'
			);
		}
	}

	/**
	 * Enqueue Framing Studio assets on supported edit screens only.
	 *
	 * @param string $hook Current admin hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( (string) $screen->post_type, self::supported_post_types(), true ) ) {
			return;
		}

		$css_path = LUNARA_CORE_DIR . 'assets/css/lunara-image-framing.css';
		$js_path  = LUNARA_CORE_DIR . 'assets/js/lunara-image-framing.js';

		wp_enqueue_style(
			'lunara-image-framing-studio',
			LUNARA_CORE_URL . 'assets/css/lunara-image-framing.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : LUNARA_CORE_VERSION
		);
		wp_enqueue_script(
			'lunara-image-framing-studio',
			LUNARA_CORE_URL . 'assets/js/lunara-image-framing.js',
			array(),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : LUNARA_CORE_VERSION,
			true
		);
	}

	/**
	 * Render the interactive Visual Image Framing & Resize Studio meta box.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function render_meta_box( $post ) {
		$post_id     = isset( $post->ID ) ? (int) $post->ID : 0;
		$framing     = self::get_framing( $post_id );
		$preview_url = self::resolve_preview_url( $post_id );

		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		}
		?>
		<div class="lunara-framing-studio" data-lunara-framing-studio data-default-x="<?php echo (int) self::DEFAULT_X; ?>" data-default-y="<?php echo (int) self::DEFAULT_Y; ?>">
			<p class="lunara-framing-studio__intro">
				<?php esc_html_e( 'Click or drag directly on the subject (such as an actor’s eyes) to set the focal point. Every crop preview updates live so nothing renders off-center on desktop or mobile.', 'lunara-core' ); ?>
			</p>

			<div class="lunara-framing-studio__workspace">
				<div class="lunara-framing-studio__stage-wrap">
					<div class="lunara-framing-studio__stage<?php echo '' === $preview_url ? ' is-empty' : ''; ?>" data-framing-stage tabindex="0" role="application" aria-label="<?php esc_attr_e( 'Click or drag to position focal point', 'lunara-core' ); ?>">
						<?php if ( '' !== $preview_url ) : ?>
							<img class="lunara-framing-studio__source" data-framing-source src="<?php echo esc_url( $preview_url ); ?>" alt="" draggable="false" />
						<?php else : ?>
							<div class="lunara-framing-studio__empty" data-framing-empty>
								<?php esc_html_e( 'Set a Featured Image (or Hero Banner in Review Image Studio) to preview live framing.', 'lunara-core' ); ?>
							</div>
						<?php endif; ?>
						<span class="lunara-framing-studio__crosshair" data-framing-crosshair style="left:<?php echo (int) $framing['focal_x']; ?>%;top:<?php echo (int) $framing['focal_y']; ?>%;" aria-hidden="true"></span>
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
				</div>

				<div class="lunara-framing-studio__previews" aria-label="<?php esc_attr_e( 'Live crop previews', 'lunara-core' ); ?>">
					<?php
					$frames = array(
						'hero'    => array( 'label' => __( '16:9 Widescreen Hero', 'lunara-core' ), 'ratio' => '16-9' ),
						'journal' => array( 'label' => __( '4:3 Journal Card', 'lunara-core' ), 'ratio' => '4-3' ),
						'poster'  => array( 'label' => __( '2:3 Archive Card', 'lunara-core' ), 'ratio' => '2-3' ),
						'mobile'  => array( 'label' => __( '3:4 Mobile Portrait', 'lunara-core' ), 'ratio' => '3-4' ),
					);
					$img_style = 'object-position:' . (int) $framing['focal_x'] . '% ' . (int) $framing['focal_y'] . '%;object-fit:' . ( 'contain' === $framing['fit'] ? 'contain' : 'cover' ) . ';';
					if ( 'cover' === $framing['fit'] && (int) $framing['zoom'] > 100 ) {
						$img_style .= 'transform-origin:' . (int) $framing['focal_x'] . '% ' . (int) $framing['focal_y'] . '%;transform:scale(' . number_format( (int) $framing['zoom'] / 100, 2, '.', '' ) . ');';
					}
					foreach ( $frames as $key => $frame ) :
						?>
						<figure class="lunara-framing-preview">
							<div class="lunara-framing-preview__box is-ratio-<?php echo esc_attr( $frame['ratio'] ); ?>">
								<?php if ( '' !== $preview_url ) : ?>
									<img data-framing-preview-img src="<?php echo esc_url( $preview_url ); ?>" alt="" style="<?php echo esc_attr( $img_style ); ?>" />
								<?php else : ?>
									<span class="lunara-framing-preview__placeholder"><?php echo esc_html( $frame['ratio'] ); ?></span>
								<?php endif; ?>
							</div>
							<figcaption><?php echo esc_html( $frame['label'] ); ?></figcaption>
						</figure>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Save framing meta safely on post save.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether updating.
	 */
	public static function save( $post_id, $post = null, $update = false ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) )
			|| ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) ) {
			return;
		}
		$nonce = function_exists( 'wp_unslash' ) ? wp_unslash( $_POST[ self::NONCE_NAME ] ) : $_POST[ self::NONCE_NAME ];
		if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( (string) $nonce, self::NONCE_ACTION ) ) {
			return;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$raw_x    = isset( $_POST['lunara_focal_x'] ) ? ( function_exists( 'wp_unslash' ) ? wp_unslash( $_POST['lunara_focal_x'] ) : $_POST['lunara_focal_x'] ) : self::DEFAULT_X;
		$raw_y    = isset( $_POST['lunara_focal_y'] ) ? ( function_exists( 'wp_unslash' ) ? wp_unslash( $_POST['lunara_focal_y'] ) : $_POST['lunara_focal_y'] ) : self::DEFAULT_Y;
		$raw_zoom = isset( $_POST['lunara_image_zoom'] ) ? ( function_exists( 'wp_unslash' ) ? wp_unslash( $_POST['lunara_image_zoom'] ) : $_POST['lunara_image_zoom'] ) : self::DEFAULT_ZOOM;
		$raw_fit  = isset( $_POST['lunara_image_fit'] ) ? ( function_exists( 'wp_unslash' ) ? wp_unslash( $_POST['lunara_image_fit'] ) : $_POST['lunara_image_fit'] ) : self::DEFAULT_FIT;

		update_post_meta( $post_id, self::META_FOCAL_X, self::sanitize_focal_x( $raw_x ) );
		update_post_meta( $post_id, self::META_FOCAL_Y, self::sanitize_focal_y( $raw_y ) );
		update_post_meta( $post_id, self::META_ZOOM, self::sanitize_zoom( $raw_zoom ) );
		update_post_meta( $post_id, self::META_FIT, self::sanitize_fit( $raw_fit ) );
	}
}
