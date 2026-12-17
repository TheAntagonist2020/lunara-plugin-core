<?php
/**
 * Review Studio workspace for the Classic Editor.
 *
 * @package Lunara_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-lunara-review-readiness.php';

/**
 * Consolidate Review-owned tools without changing their storage or save hooks.
 */
final class Lunara_Review_Workspace {

	/** Register the private editor-only surface. */
	public static function init() {
		add_action( 'edit_form_after_editor', array( __CLASS__, 'render_workspace' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 100 );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Render a progressively enhanced shell after the Review body editor.
	 *
	 * The existing meta boxes remain untouched when JavaScript is unavailable.
	 * The editor script moves only known Lunara Film boxes into the shell.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function render_workspace( $post ) {
		if ( ! ( $post instanceof WP_Post ) || 'review' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		$debrief_record      = Lunara_Debrief_Contract::record_from_review( $post->ID );
		$readiness_overrides = array(
			'debrief_record' => $debrief_record,
		);
		if ( isset( $post->post_content ) ) {
			$readiness_overrides['post_content'] = (string) $post->post_content;
		}
		$readiness         = Lunara_Review_Readiness::evaluate( $post->ID, $readiness_overrides );
		$reviewed_movie_id = absint( $debrief_record['reviewed_film']['movie_id'] ?? 0 );
		$reviewed_imdb_id  = (string) ( $debrief_record['reviewed_film']['imdb_title_id'] ?? '' );
		$readiness_state   = $readiness['ready'] ? 'ready' : 'attention';
		$readiness_badge   = $readiness['ready']
			? sprintf(
				/* translators: 1: passed checks, 2: total required checks. */
				__( '%1$d / %2$d Ready', 'lunara-core' ),
				$readiness['passed_required'],
				$readiness['total_required']
			)
			: sprintf(
				/* translators: 1: passed checks, 2: total required checks. */
				__( '%1$d / %2$d Complete', 'lunara-core' ),
				$readiness['passed_required'],
				$readiness['total_required']
			);
		$readiness_headline = $readiness['ready']
			? __( 'Ready for Lunara Film press publication.', 'lunara-core' )
			: __( 'Complete all four press-readiness checks before publishing.', 'lunara-core' );

		$jump_labels = array(
			'debrief' => __( 'Open Debrief', 'lunara-core' ),
			'editor'  => __( 'Edit copy', 'lunara-core' ),
			'details' => __( 'Open Details', 'lunara-core' ),
		);

		$tabs = array(
			'intake'  => array(
				'label'       => __( 'Review Intake', 'lunara-core' ),
				'description' => __( 'Paste, upload, and confirm automatic draft parsing.', 'lunara-core' ),
			),
			'details' => array(
				'label'       => __( 'Film Details', 'lunara-core' ),
				'description' => __( 'Score, identity, availability, and publication details.', 'lunara-core' ),
			),
			'debrief' => array(
				'label'       => __( 'Debrief', 'lunara-core' ),
				'description' => __( 'Curate the Theme Echo, Counter Program, and Career Context.', 'lunara-core' ),
			),
			'images'   => array(
				'label'       => __( 'Images', 'lunara-core' ),
				'description' => __( 'Choose slot artwork, set focal points, and apply non-upscaling crops.', 'lunara-core' ),
			),
		);
		?>
		<section id="lunara-review-workspace" class="lunara-review-workspace" data-lunara-review-workspace hidden>
			<header class="lunara-review-workspace__masthead">
				<div class="lunara-review-workspace__identity">
					<span class="lunara-review-workspace__eyebrow"><?php esc_html_e( 'Lunara Film', 'lunara-core' ); ?></span>
					<h2><?php esc_html_e( 'Review Studio', 'lunara-core' ); ?></h2>
					<p><?php esc_html_e( 'Write or paste the review above, then finish the complete editorial package here without leaving this screen.', 'lunara-core' ); ?></p>
				</div>
				<a class="lunara-review-workspace__copy-link" href="#post-body-content"><?php esc_html_e( 'Back to review copy', 'lunara-core' ); ?></a>
			</header>

			<div class="lunara-review-workspace__assurances" aria-label="<?php esc_attr_e( 'Review workflow safeguards', 'lunara-core' ); ?>">
				<span><?php esc_html_e( 'Classic Editor preserved', 'lunara-core' ); ?></span>
				<span><?php esc_html_e( 'Automatic parsing active', 'lunara-core' ); ?></span>
				<span><?php esc_html_e( 'No content migration', 'lunara-core' ); ?></span>
			</div>

			<div
				class="lunara-review-readiness is-<?php echo esc_attr( $readiness_state ); ?>"
				data-lunara-review-readiness
				data-state="<?php echo esc_attr( $readiness_state ); ?>"
				data-min-words="<?php echo esc_attr( (string) Lunara_Review_Readiness::MIN_WORDS ); ?>"
				data-reviewed-movie-id="<?php echo esc_attr( (string) $reviewed_movie_id ); ?>"
				data-reviewed-imdb-id="<?php echo esc_attr( $reviewed_imdb_id ); ?>"
				role="region"
				aria-label="<?php esc_attr_e( 'Press and Debrief Readiness', 'lunara-core' ); ?>"
			>
				<div class="lunara-review-readiness__head">
					<div>
						<span class="lunara-review-readiness__eyebrow"><?php esc_html_e( 'Press & Debrief Readiness', 'lunara-core' ); ?></span>
						<strong class="lunara-review-readiness__headline" data-lunara-readiness-headline><?php echo esc_html( $readiness_headline ); ?></strong>
					</div>
					<span class="lunara-review-readiness__badge is-<?php echo esc_attr( $readiness_state ); ?>" data-lunara-readiness-badge aria-live="polite"><?php echo esc_html( $readiness_badge ); ?></span>
				</div>
				<ul class="lunara-review-readiness__list">
					<?php foreach ( $readiness['checks'] as $check ) : ?>
						<?php
						$target_tab = (string) ( $check['target_tab'] ?? '' );
						$jump_label = isset( $jump_labels[ $target_tab ] ) ? $jump_labels[ $target_tab ] : '';
						?>
						<li
							class="lunara-review-readiness__item is-<?php echo esc_attr( $check['status'] ); ?>"
							data-lunara-readiness-item="<?php echo esc_attr( $check['key'] ); ?>"
							data-status="<?php echo esc_attr( $check['status'] ); ?>"
							data-required="<?php echo $check['required'] ? '1' : '0'; ?>"
						>
							<span class="lunara-review-readiness__indicator" aria-hidden="true"></span>
							<div class="lunara-review-readiness__body">
								<strong><?php echo esc_html( $check['label'] ); ?></strong>
								<span class="lunara-review-readiness__summary" data-lunara-readiness-summary><?php echo esc_html( $check['summary'] ); ?></span>
							</div>
							<?php if ( '' !== $jump_label ) : ?>
								<button type="button" class="lunara-review-readiness__jump" data-lunara-readiness-jump="<?php echo esc_attr( $target_tab ); ?>">
									<?php echo esc_html( $jump_label ); ?>
								</button>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>

			<div class="lunara-review-workspace__tabs" role="tablist" aria-label="<?php esc_attr_e( 'Review Studio sections', 'lunara-core' ); ?>">
				<?php foreach ( $tabs as $slug => $tab ) : ?>
					<button
						type="button"
						class="lunara-review-workspace__tab"
						id="lunara-review-workspace-tab-<?php echo esc_attr( $slug ); ?>"
						role="tab"
						aria-controls="lunara-review-workspace-panel-<?php echo esc_attr( $slug ); ?>"
						aria-selected="false"
						tabindex="-1"
						data-lunara-review-tab="<?php echo esc_attr( $slug ); ?>"
					>
						<strong><?php echo esc_html( $tab['label'] ); ?></strong>
						<span><?php echo esc_html( $tab['description'] ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>

			<div class="lunara-review-workspace__stage" data-lunara-review-stage></div>
			<p class="lunara-review-workspace__empty" data-lunara-review-empty hidden>
				<?php esc_html_e( 'The Review tools are still loading. Your article and saved fields are unaffected.', 'lunara-core' ); ?>
			</p>
		</section>
		<?php
	}

	/** Enqueue the workspace only on new and existing Review editor screens. */
	public static function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'review' !== $screen->post_type ) {
			return;
		}

		$css_path = LUNARA_CORE_DIR . 'assets/css/lunara-review-workspace.css';
		$js_path  = LUNARA_CORE_DIR . 'assets/js/lunara-review-workspace.js';

		wp_enqueue_style(
			'lunara-core-review-workspace',
			LUNARA_CORE_URL . 'assets/css/lunara-review-workspace.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : LUNARA_CORE_VERSION
		);

		wp_enqueue_script(
			'lunara-core-review-workspace',
			LUNARA_CORE_URL . 'assets/js/lunara-review-workspace.js',
			array(),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : LUNARA_CORE_VERSION,
			true
		);
	}

	/**
	 * Add a narrow styling hook to Review editors only.
	 *
	 * @param string $classes Existing admin body classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'review' === $screen->post_type && in_array( $screen->base, array( 'post', 'post-new' ), true ) ) {
			$classes .= ' lunara-review-editor';
		}

		return $classes;
	}
}
