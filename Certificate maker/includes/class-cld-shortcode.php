<?php
/**
 * Class CLD_Shortcode
 * Handles frontend shortcode rendering, AJAX lookup queries, preview generator, and PDF downloads.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CLD_Shortcode {

	/**
	 * Register shortcode, actions, and script enqueues.
	 */
	public static function init() {
		add_shortcode( 'certificate_lookup', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		add_action( 'wp_ajax_cld_lookup', array( __CLASS__, 'ajax_lookup' ) );
		add_action( 'wp_ajax_nopriv_cld_lookup', array( __CLASS__, 'ajax_lookup' ) );

		add_action( 'admin_post_cld_download_certificate', array( __CLASS__, 'download_certificate' ) );
		add_action( 'admin_post_nopriv_cld_download_certificate', array( __CLASS__, 'download_certificate' ) );

		add_action( 'admin_post_cld_preview_certificate_template', array( __CLASS__, 'preview_certificate_template' ) );
		add_action( 'admin_post_nopriv_cld_preview_certificate_template', array( __CLASS__, 'preview_certificate_template' ) );
	}

	/**
	 * Enqueue frontend CSS and JavaScript.
	 */
	public static function enqueue_assets() {
		wp_enqueue_style( 'cld-certificate-lookup', CLD_URL . 'assets/css/certificate-lookup.css', array(), CLD_VERSION );
		wp_enqueue_script( 'cld-certificate-lookup', CLD_URL . 'assets/js/certificate-lookup.js', array( 'jquery' ), CLD_VERSION, true );

		wp_localize_script(
			'cld-certificate-lookup',
			'cldVars',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cld_lookup_nonce' ),
				'i18n'    => array(
					'foundTitle'    => __( 'Certificate found', 'certificate-lookup' ),
					'foundText'     => __( 'Your certificate is ready to download.', 'certificate-lookup' ),
					'downloadBtn'   => __( 'Download certificate', 'certificate-lookup' ),
					'notFoundText'  => __( 'No certificate matches this certificate number. Please check and try again.', 'certificate-lookup' ),
					'verifiedBadge' => __( 'Verified', 'certificate-lookup' ),
				),
			)
		);
	}

	/**
	 * Shortcode callback to render search form and certificate preview.
	 *
	 * @return string HTML output.
	 */
	public static function render_shortcode() {
		$certificate_number = '';
		$certificate        = null;
		$searched           = false;

		if ( isset( $_POST['cld_lookup_submit'] ) && isset( $_POST['cld_lookup_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cld_lookup_nonce'] ) ), 'cld_lookup' ) ) {
			$searched           = true;
			$certificate_number = sanitize_text_field( wp_unslash( $_POST['certificate_number'] ?? '' ) );
			$certificate        = CLD_Database::get_certificate( $certificate_number );
		}

		$download_url = '';
		if ( $certificate ) {
			$token        = CLD_PDF::generate_download_token( $certificate_number );
			$download_url = admin_url( 'admin-post.php?action=cld_download_certificate&number=' . rawurlencode( $certificate_number ) . '&token=' . $token );
		}

		ob_start();
		?>
		<section class="cld-lookup-shell">
			<header class="cld-lookup-hero">
				<span><?php esc_html_e( 'Certificate Portal', 'certificate-lookup' ); ?></span>
				<h2><?php esc_html_e( 'Find your certificate', 'certificate-lookup' ); ?></h2>
				<p><?php esc_html_e( 'Enter your unique certificate or BIB number below to verify and download your official certificate.', 'certificate-lookup' ); ?></p>
			</header>
			<div class="cld-lookup <?php echo $certificate ? 'cld-lookup--found' : ''; ?>">
				<div class="cld-lookup__panel">
					<form method="post" class="cld-lookup__form">
						<?php wp_nonce_field( 'cld_lookup', 'cld_lookup_nonce' ); ?>
						<label for="cld-certificate-number"><?php esc_html_e( 'Certificate number', 'certificate-lookup' ); ?></label>
						<input id="cld-certificate-number" name="certificate_number" value="<?php echo esc_attr( $certificate_number ); ?>" placeholder="<?php esc_attr_e( 'Enter your certificate / BIB number', 'certificate-lookup' ); ?>" required>
						<button type="submit" name="cld_lookup_submit"><?php esc_html_e( 'Find certificate', 'certificate-lookup' ); ?></button>
					</form>

					<?php if ( $searched && $certificate ) : ?>
						<div class="cld-lookup__result cld-lookup__result--success">
							<strong><?php esc_html_e( 'Certificate found', 'certificate-lookup' ); ?></strong>
							<span><?php esc_html_e( 'Your certificate is ready to download.', 'certificate-lookup' ); ?></span>
							<a class="cld-download" href="<?php echo esc_url( $download_url ); ?>"><?php esc_html_e( 'Download certificate', 'certificate-lookup' ); ?></a>
						</div>
					<?php elseif ( $searched ) : ?>
						<p class="cld-lookup__result cld-lookup__result--error"><?php esc_html_e( 'No certificate matches this certificate number. Please check and try again.', 'certificate-lookup' ); ?></p>
					<?php endif; ?>
				</div>

				<div class="cld-lookup__preview">
					<?php echo self::render_image_preview( $certificate ); ?>
					<?php if ( $certificate ) : ?>
						<span class="cld-lookup__preview-badge"><?php esc_html_e( 'Verified', 'certificate-lookup' ); ?></span>
					<?php endif; ?>
				</div>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * AJAX handler for instant certificate search and preview.
	 */
	public static function ajax_lookup() {
		check_ajax_referer( 'cld_lookup_nonce', 'nonce' );

		$certificate_number = sanitize_text_field( wp_unslash( $_POST['certificate_number'] ?? '' ) );
		if ( empty( $certificate_number ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid certificate number.', 'certificate-lookup' ) ) );
		}

		$certificate = CLD_Database::get_certificate( $certificate_number );
		if ( ! $certificate ) {
			wp_send_json_error(
				array(
					'message'      => __( 'No certificate matches this certificate number. Please check and try again.', 'certificate-lookup' ),
					'preview_html' => self::render_image_preview( null ),
				)
			);
		}

		$token        = CLD_PDF::generate_download_token( $certificate_number );
		$download_url = admin_url( 'admin-post.php?action=cld_download_certificate&number=' . rawurlencode( $certificate_number ) . '&token=' . $token );

		wp_send_json_success(
			array(
				'download_url' => $download_url,
				'preview_html' => self::render_image_preview( $certificate ),
			)
		);
	}

	/**
	 * Generate live HTML/CSS canvas preview of certificate (ORIGINAL rendering logic restored for frontend).
	 *
	 * @param object|null $certificate Certificate record or null.
	 * @return string HTML output.
	 */
	public static function render_image_preview( $certificate = null ) {
		$image_id     = absint( get_option( 'cld_template_image_id', 0 ) );
		$image_url    = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';
		$metadata     = $image_id ? wp_get_attachment_metadata( $image_id ) : array();
		$image_width  = absint( $metadata['width'] ?? 0 );
		$image_height = absint( $metadata['height'] ?? 0 );

		if ( ! $image_url || ! $image_width || ! $image_height ) {
			return '<div class="cld-lookup__preview-empty"><strong>' . esc_html__( 'No template image selected', 'certificate-lookup' ) . '</strong><span>' . esc_html__( 'An administrator must select a certificate background image first.', 'certificate-lookup' ) . '</span></div>';
		}

		$page_width  = $image_width >= $image_height ? 297 : 210;
		$page_height = $page_width * ( $image_height / $image_width );
		$output      = '<div class="cld-preview-canvas"><img src="' . esc_url( $image_url ) . '" alt="' . esc_attr__( 'Certificate template', 'certificate-lookup' ) . '">';

		if ( $certificate ) {
			$values     = array();
			$font_links = array();

			foreach ( get_object_vars( $certificate ) as $column => $value ) {
				$values[ '{' . $column . '}' ] = (string) $value;
			}

			foreach ( get_option( 'cld_pdf_field_mappings', array() ) as $mapping ) {
				$text_template = $mapping['template'] ?? '';
				if ( '' === $text_template ) {
					continue;
				}

				$font_setting = $mapping['font'] ?? '';
				$font_markup  = CLD_PDF::get_google_font_links_markup( $font_setting );
				if ( $font_markup && ! in_array( $font_markup, $font_links, true ) ) {
					$font_links[] = $font_markup;
				}

				$x           = max( 0, (float) ( $mapping['x'] ?? 0 ) );
				$y           = max( 0, (float) ( $mapping['y'] ?? 0 ) );
				$size        = max( 1, (float) ( $mapping['size'] ?? 12 ) );
				$font_size   = ( $size * 0.352778 / $page_width ) * 100;
				$font_family = CLD_PDF::get_css_font_family( $font_setting );

				$align = strtoupper( $mapping['align'] ?? 'L' );
				if ( ! in_array( $align, array( 'L', 'C', 'R' ), true ) ) {
					$align = 'L';
				}

				$rendered_text = strtr( $text_template, $values );
				$text_width_mm = mb_strlen( $rendered_text ) * $size * 0.5;

				// x = center of text, y = vertical center
				if ( 'L' === $align ) {
					$css_x = $x - ( $text_width_mm / 2 );
				} elseif ( 'C' === $align ) {
					$css_x = $x - ( $text_width_mm / 2 );
				} else {
					$css_x = $x - $text_width_mm;
				}

				$font_style = 'left:' . ( ( $css_x / $page_width ) * 100 ) . '%;top:' . ( ( $y / $page_height ) * 100 ) . '%;font-size:' . $font_size . 'cqw;transform:translateY(-50%)';

				if ( 'inherit' !== $font_family ) {
					$font_style .= ';font-family:' . $font_family . ', Georgia, serif';
				}

				$color_value = sanitize_hex_color( $mapping['color'] ?? '#1d2939' ) ?: '#1d2939';
				$font_style .= ';color:' . $color_value;

				$output       .= '<span class="cld-preview-text" style="' . esc_attr( $font_style ) . '">' . esc_html( $rendered_text ) . '</span>';
			}

			if ( $font_links ) {
				$output = str_replace( '<div class="cld-preview-canvas"><img src="', '<div class="cld-preview-canvas">' . implode( "\n", $font_links ) . '<img src="', $output );
			}
		}

		return $output . '</div>';
	}

	/**
	 * Action callback to download certificate PDF.
	 */
	public static function download_certificate() {
		$certificate_number = sanitize_text_field( wp_unslash( $_GET['number'] ?? '' ) );
		$token              = sanitize_text_field( wp_unslash( $_GET['token'] ?? ( $_GET['_wpnonce'] ?? '' ) ) );

		if ( ! CLD_PDF::verify_download_token( $certificate_number, $token ) ) {
			wp_die( esc_html__( 'This download link is invalid or has expired.', 'certificate-lookup' ) );
		}

		$certificate = CLD_Database::get_certificate( $certificate_number );
		if ( ! $certificate ) {
			wp_die( esc_html__( 'Certificate record not found.', 'certificate-lookup' ) );
		}

		CLD_PDF::output_pdf_certificate( $certificate, $certificate_number, isset( $_GET['inline'] ) );
	}

	/**
	 * Admin action callback to preview certificate template.
	 */
	public static function preview_certificate_template() {
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'cld_preview_template' ) ) {
			wp_die( esc_html__( 'This preview link is invalid or has expired.', 'certificate-lookup' ) );
		}
		CLD_PDF::output_pdf_certificate( null, 'preview', true );
	}
}
