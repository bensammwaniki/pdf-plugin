<?php
/**
 * Class CLD_PDF
 * Handles PDF generation, field mapping overlays, typography, and secure tokens.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CLD_PDF {

	/**
	 * Generate a secure, non-expiring HMAC download token for a certificate number.
	 *
	 * @param string $certificate_number Certificate number.
	 * @return string
	 */
	public static function generate_download_token( $certificate_number ) {
		$salt = wp_salt( 'nonce' );
		return substr( hash_hmac( 'sha256', 'cld_download_' . $certificate_number, $salt ), 0, 32 );
	}

	/**
	 * Verify download token or fallback to WordPress nonce.
	 *
	 * @param string $certificate_number Certificate number.
	 * @param string $token Token string.
	 * @return bool
	 */
	public static function verify_download_token( $certificate_number, $token ) {
		if ( empty( $token ) ) {
			return false;
		}

		$expected_token = self::generate_download_token( $certificate_number );
		if ( hash_equals( $expected_token, $token ) ) {
			return true;
		}

		// Fallback check for standard wp_nonce for backward compatibility
		return (bool) wp_verify_nonce( $token, 'cld_download_' . $certificate_number );
	}

	/**
	 * Output PDF certificate to browser for inline preview or attachment download.
	 *
	 * @param object|null $certificate Certificate data object or null for preview.
	 * @param string      $certificate_number Certificate identifier string.
	 * @param bool        $inline Whether to output inline (I) or download (D).
	 */
	public static function output_pdf_certificate( $certificate, $certificate_number, $inline = false ) {
		if ( ! class_exists( '\\setasign\\Fpdi\\Tcpdf\\Fpdi' ) ) {
			wp_die( esc_html__( 'The PDF library is unavailable. Reinstall the plugin dependencies before previewing or downloading certificates.', 'certificate-lookup' ) );
		}

		$template_image_id   = absint( get_option( 'cld_template_image_id', 0 ) );
		$template_image_path = $template_image_id ? get_attached_file( $template_image_id ) : '';
		$template_image_size = $template_image_path && file_exists( $template_image_path ) ? getimagesize( $template_image_path ) : false;

		if ( ! $template_image_size ) {
			wp_die( esc_html__( 'Select a valid certificate background image before previewing or downloading a certificate.', 'certificate-lookup' ) );
		}

		$pdf = new \setasign\Fpdi\Tcpdf\Fpdi( 'P', 'mm', 'A4', true, 'UTF-8', false );
		$pdf->SetAutoPageBreak( false, 0 );

		$page_width  = $template_image_size[0] >= $template_image_size[1] ? 297 : 210;
		$page_height = $page_width * ( $template_image_size[1] / $template_image_size[0] );

		$pdf->AddPage( $page_width >= $page_height ? 'L' : 'P', array( $page_width, $page_height ) );
		$pdf->Image( $template_image_path, 0, 0, $page_width, $page_height, '', '', '', false, 300 );

		self::write_certificate_fields( $pdf, $certificate );

		$filename = sanitize_file_name( 'certificate-' . $certificate_number . '.pdf' );
		$pdf->Output( $filename, $inline ? 'I' : 'D' );
		exit;
	}

	/**
	 * Write mapped text fields onto PDF.
	 *
	 * @param \setasign\Fpdi\Tcpdf\Fpdi $pdf PDF object instance.
	 * @param object|null               $certificate Certificate record or null.
	 */
	public static function write_certificate_fields( $pdf, $certificate ) {
		$field_mappings = get_option( 'cld_pdf_field_mappings', array() );
		if ( empty( $field_mappings ) ) {
			return;
		}

		$values = array();
		if ( $certificate ) {
			foreach ( get_object_vars( $certificate ) as $column => $val ) {
				$values[ '{' . $column . '}' ] = (string) $val;
			}
		} else {
			// Sample dummy values for preview
			$values = array(
				'{certificate_number}' => 'BIB-1024',
				'{recipient_name}'     => 'Jane Doe',
				'{course_name}'        => 'Marathon Finisher 2026',
				'{issue_date}'         => date( 'Y-m-d' ),
			);
		}

		foreach ( $field_mappings as $mapping ) {
			$text_template = $mapping['template'] ?? '';
			if ( '' === $text_template ) {
				continue;
			}

			$text = strtr( $text_template, $values );
			if ( '' === $text ) {
				continue;
			}

			$font_family = self::get_pdf_font_family( $mapping['font'] ?? '' );
			$font_size   = max( 1, (float) ( $mapping['size'] ?? 12 ) );
			$color_rgb   = self::hex_to_rgb( $mapping['color'] ?? '#1d2939' );
			$align       = strtoupper( $mapping['align'] ?? 'L' );

			if ( ! in_array( $align, array( 'L', 'C', 'R' ), true ) ) {
				$align = 'L';
			}

			$pdf->SetFont( $font_family, '', $font_size );
			$pdf->SetTextColor( $color_rgb[0], $color_rgb[1], $color_rgb[2] );

			$text_width = strlen( $text ) * $font_size * 0.45;
			$x          = (float) ( $mapping['x'] ?? 0 );
			$y          = (float) ( $mapping['y'] ?? 0 );

			// x = center of text
			if ( 'L' === $align ) {
				$start_x = $x - ( $text_width / 2 );
			} elseif ( 'C' === $align ) {
				$start_x = $x - ( $text_width / 2 );
			} else {
				$start_x = $x - $text_width;
			}

			$pdf->SetXY( $start_x, $y );
			$pdf->Cell( $text_width, $font_size * 0.4, $text, 0, 0, 'L', false, '', 0, false, 'T', 'M' );
		}
	}

	/**
	 * Map font names to supported TCPDF font families.
	 *
	 * @param string $font_setting Font name string.
	 * @return string
	 */
	public static function get_pdf_font_family( $font_setting ) {
		$font_name = strtolower( self::normalize_font_setting( $font_setting ) );
		if ( '' === $font_name ) {
			return 'dejavusans';
		}

		$font_map = array(
			'dejavusans'       => 'dejavusans',
			'dejavu sans'      => 'dejavusans',
			'helvetica'        => 'helvetica',
			'arial'            => 'helvetica',
			'times'            => 'times',
			'times new roman'  => 'times',
			'courier'          => 'courier',
			'roboto'           => 'helvetica',
			'open sans'        => 'helvetica',
			'lato'             => 'helvetica',
			'montserrat'       => 'helvetica',
			'poppins'          => 'helvetica',
			'playfair display' => 'times',
			'merriweather'     => 'times',
		);

		return $font_map[ $font_name ] ?? 'dejavusans';
	}

	/**
	 * Normalize Google Font or raw font setting input.
	 *
	 * @param string $font_setting Font input.
	 * @return string
	 */
	public static function normalize_font_setting( $font_setting ) {
		$font_setting = trim( (string) $font_setting );
		if ( '' === $font_setting ) {
			return '';
		}

		if ( preg_match( '/fonts\.googleapis\.com|fonts\.gstatic\.com/i', $font_setting ) ) {
			$query = array();
			parse_str( wp_parse_url( $font_setting, PHP_URL_QUERY ) ?? '', $query );
			$family = $query['family'] ?? '';
			if ( $family ) {
				$font_setting = str_replace( '+', ' ', $family );
			}
		}

		return trim( urldecode( $font_setting ) );
	}

	/**
	 * Build Google Fonts URL for web preview.
	 *
	 * @param string $font_setting Font setting string.
	 * @return string
	 */
	public static function get_google_font_import_url( $font_setting ) {
		$font_name = self::normalize_font_setting( $font_setting );
		if ( '' === $font_name ) {
			return '';
		}

		return 'https://fonts.googleapis.com/css2?family=' . rawurlencode( $font_name ) . ':wght@400;700&display=swap';
	}

	/**
	 * Build Google Fonts HTML link markup for web rendering.
	 *
	 * @param string $font_setting Font setting string.
	 * @return string
	 */
	public static function get_google_font_links_markup( $font_setting ) {
		$font_name = self::normalize_font_setting( $font_setting );
		if ( '' === $font_name ) {
			return '';
		}

		$stylesheet_url = self::get_google_font_import_url( $font_name );
		if ( '' === $stylesheet_url ) {
			return '';
		}

		return '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n" . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n" . '<link href="' . esc_url( $stylesheet_url ) . '" rel="stylesheet">';
	}

	/**
	 * Convert font setting to CSS font-family declaration.
	 *
	 * @param string $font_setting Font name string.
	 * @return string
	 */
	public static function get_css_font_family( $font_setting ) {
		$font_name = self::normalize_font_setting( $font_setting );
		if ( '' === $font_name ) {
			return 'inherit';
		}

		return "'" . str_replace( array( "'", '"' ), '', $font_name ) . "'";
	}

	/**
	 * Convert Hex color string to RGB array.
	 *
	 * @param string $hex_color Hex color value.
	 * @return array Array of R, G, B ints.
	 */
	public static function hex_to_rgb( $hex_color ) {
		$hex_color = ltrim( (string) $hex_color, '#' );
		if ( 3 === strlen( $hex_color ) ) {
			$hex_color = $hex_color[0] . $hex_color[0] . $hex_color[1] . $hex_color[1] . $hex_color[2] . $hex_color[2];
		}

		if ( 6 !== strlen( $hex_color ) ) {
			return array( 29, 41, 57 );
		}

		return array_map( 'hexdec', str_split( $hex_color, 2 ) );
	}
}
