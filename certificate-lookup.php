<?php
/**
 * Plugin Name: Certificate Lookup & Download
 * Description: Lets visitors verify a certificate number and download a personalised certificate.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Your Name
 * License: GPL-2.0-or-later
 * Text Domain: certificate-lookup
 */

defined( 'ABSPATH' ) || exit;

define( 'CLD_VERSION', '1.0.0' );
define( 'CLD_URL', plugin_dir_url( __FILE__ ) );

if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
}

function cld_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'cld_certificates';
}

function cld_activate() {
	global $wpdb;

	$table_name      = cld_table_name();
	$charset_collate = $wpdb->get_charset_collate();
	$sql             = "CREATE TABLE {$table_name} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		certificate_number varchar(100) NOT NULL,
		recipient_name varchar(255) NOT NULL,
		course_name varchar(255) NOT NULL,
		issue_date date NOT NULL,
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY  (id),
		UNIQUE KEY certificate_number (certificate_number)
	) {$charset_collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}
register_activation_hook( __FILE__, 'cld_activate' );

function cld_enqueue_assets() {
	wp_enqueue_style( 'cld-certificate-lookup', CLD_URL . 'assets/css/certificate-lookup.css', array(), CLD_VERSION );
}
add_action( 'wp_enqueue_scripts', 'cld_enqueue_assets' );

function cld_add_admin_menu() {
	add_menu_page(
		__( 'Certificate Settings', 'certificate-lookup' ),
		__( 'Certificates', 'certificate-lookup' ),
		'manage_options',
		'cld-certificates',
		'cld_render_database_page',
		'dashicons-awards',
		26
	);
	add_submenu_page(
		'cld-certificates',
		__( 'Certificate Template', 'certificate-lookup' ),
		__( 'Certificate Template', 'certificate-lookup' ),
		'manage_options',
		'cld-certificate-template',
		'cld_render_template_page'
	);
}
add_action( 'admin_menu', 'cld_add_admin_menu' );

function cld_enqueue_template_media( $hook ) {
	if ( 'certificates_page_cld-certificate-template' !== $hook ) {
		return;
	}

	wp_enqueue_media();
	wp_enqueue_script( 'cld-template-media', CLD_URL . 'assets/js/template-media.js', array( 'jquery' ), CLD_VERSION, true );
}
add_action( 'admin_enqueue_scripts', 'cld_enqueue_template_media' );

function cld_default_pdf_positions() {
	return array(
		'recipient_name'     => array( 'x' => 40, 'y' => 90, 'size' => 26 ),
		'course_name'        => array( 'x' => 40, 'y' => 120, 'size' => 16 ),
		'issue_date'         => array( 'x' => 40, 'y' => 160, 'size' => 12 ),
		'certificate_number' => array( 'x' => 40, 'y' => 175, 'size' => 10 ),
	);
}

function cld_database_tables() {
	global $wpdb;
	return $wpdb->get_col( 'SHOW TABLES' );
}

function cld_database_columns( $table_name ) {
	if ( ! in_array( $table_name, cld_database_tables(), true ) ) {
		return array();
	}

	global $wpdb;
	return $wpdb->get_col( 'DESCRIBE `' . str_replace( '`', '', $table_name ) . '`', 0 );
}

function cld_render_database_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$tables         = cld_database_tables();
	$selected_table = sanitize_text_field( wp_unslash( $_GET['source_table'] ?? get_option( 'cld_source_table', '' ) ) );
	if ( ! in_array( $selected_table, $tables, true ) ) {
		$selected_table = '';
	}
	$columns        = $selected_table ? cld_database_columns( $selected_table ) : array();
	$lookup_column  = get_option( 'cld_lookup_column', '' );
	$field_mappings = get_option( 'cld_pdf_field_mappings', array() );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Certificate Data Source', 'certificate-lookup' ); ?></h1>
		<p><?php esc_html_e( 'Choose the existing database table that contains your certificate data. No duplicate certificate records are needed.', 'certificate-lookup' ); ?></p>
		<form method="get"><input type="hidden" name="page" value="cld-certificates"><label for="cld-source-table"><?php esc_html_e( 'Database table', 'certificate-lookup' ); ?></label> <select id="cld-source-table" name="source_table" onchange="this.form.submit()"><option value=""><?php esc_html_e( 'Select a table', 'certificate-lookup' ); ?></option><?php foreach ( $tables as $table ) : ?><option value="<?php echo esc_attr( $table ); ?>" <?php selected( $selected_table, $table ); ?>><?php echo esc_html( $table ); ?></option><?php endforeach; ?></select></form>
		<?php if ( $columns ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cld_save_data_source"><input type="hidden" name="source_table" value="<?php echo esc_attr( $selected_table ); ?>"><?php wp_nonce_field( 'cld_save_data_source' ); ?>
				<table class="form-table" role="presentation"><tr><th><label for="cld-lookup-column"><?php esc_html_e( 'Unique number column', 'certificate-lookup' ); ?></label></th><td><select id="cld-lookup-column" name="lookup_column" required><?php foreach ( $columns as $column ) : ?><option value="<?php echo esc_attr( $column ); ?>" <?php selected( $lookup_column, $column ); ?>><?php echo esc_html( $column ); ?></option><?php endforeach; ?></select><p class="description"><?php esc_html_e( 'Visitors enter a value from this column to download their certificate.', 'certificate-lookup' ); ?></p></td></tr></table>
				<h2><?php esc_html_e( 'PDF Text Placements', 'certificate-lookup' ); ?></h2><p><?php esc_html_e( 'Use any database column inside braces. Available placeholders:', 'certificate-lookup' ); ?> <?php foreach ( $columns as $column ) : ?><code>{<?php echo esc_html( $column ); ?>}</code> <?php endforeach; ?></p><p><?php esc_html_e( 'Example: This certificate was awarded to {firstname} on {date_created}', 'certificate-lookup' ); ?></p>
				<table class="widefat"><thead><tr><th><?php esc_html_e( 'Text / placeholders', 'certificate-lookup' ); ?></th><th><?php esc_html_e( 'X (mm)', 'certificate-lookup' ); ?></th><th><?php esc_html_e( 'Y (mm)', 'certificate-lookup' ); ?></th><th><?php esc_html_e( 'Font size (pt)', 'certificate-lookup' ); ?></th></tr></thead><tbody><?php for ( $index = 0; $index < 6; $index++ ) : $mapping = $field_mappings[ $index ] ?? array( 'template' => '', 'x' => 40, 'y' => 50 + ( $index * 15 ), 'size' => 12 ); ?><tr><td><input class="large-text" name="field_mappings[<?php echo esc_attr( $index ); ?>][template]" value="<?php echo esc_attr( $mapping['template'] ?? '' ); ?>" placeholder="{firstname} {lastname}"></td><td><input class="small-text" type="number" min="0" step="0.1" name="field_mappings[<?php echo esc_attr( $index ); ?>][x]" value="<?php echo esc_attr( $mapping['x'] ); ?>"></td><td><input class="small-text" type="number" min="0" step="0.1" name="field_mappings[<?php echo esc_attr( $index ); ?>][y]" value="<?php echo esc_attr( $mapping['y'] ); ?>"></td><td><input class="small-text" type="number" min="1" step="0.5" name="field_mappings[<?php echo esc_attr( $index ); ?>][size]" value="<?php echo esc_attr( $mapping['size'] ); ?>"></td></tr><?php endfor; ?></tbody></table>
				<?php submit_button( __( 'Save Data Source', 'certificate-lookup' ) ); ?>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

function cld_save_data_source() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'certificate-lookup' ) );
	}
	check_admin_referer( 'cld_save_data_source' );
	$table_name = sanitize_text_field( wp_unslash( $_POST['source_table'] ?? '' ) );
	$columns    = cld_database_columns( $table_name );
	$lookup     = sanitize_text_field( wp_unslash( $_POST['lookup_column'] ?? '' ) );
	if ( ! $columns || ! in_array( $lookup, $columns, true ) ) {
		wp_die( esc_html__( 'Select a valid table and lookup column.', 'certificate-lookup' ) );
	}

	$mappings = array();
	foreach ( wp_unslash( $_POST['field_mappings'] ?? array() ) as $mapping ) {
		$template = sanitize_text_field( $mapping['template'] ?? '' );
		if ( $template ) {
			$mappings[] = array( 'template' => $template, 'x' => max( 0, (float) ( $mapping['x'] ?? 0 ) ), 'y' => max( 0, (float) ( $mapping['y'] ?? 0 ) ), 'size' => max( 1, (float) ( $mapping['size'] ?? 12 ) ) );
		}
	}
	update_option( 'cld_source_table', $table_name );
	update_option( 'cld_lookup_column', $lookup );
	update_option( 'cld_pdf_field_mappings', $mappings );
	wp_safe_redirect( add_query_arg( array( 'page' => 'cld-certificates', 'source_table' => rawurlencode( $table_name ) ), admin_url( 'admin.php' ) ) );
	exit;
}
add_action( 'admin_post_cld_save_data_source', 'cld_save_data_source' );

function cld_default_template_html() {
	return '<main class="certificate"><p class="label">Certificate of Achievement</p><p>This certificate is proudly presented to</p><h1 class="name">{{recipient_name}}</h1><p>for successfully completing</p><p class="award">{{course_name}}</p><p class="date">Issued on {{issue_date}}</p><p class="number">Certificate No: {{certificate_number}}</p></main>';
}

function cld_default_template_css() {
	return 'body { margin: 0; font-family: Georgia, serif; color: #1d2939; }\n.certificate { box-sizing: border-box; width: 100%; min-height: 100vh; padding: 90px 50px; text-align: center; border: 25px solid #b68b40; outline: 8px solid #f7efd8; outline-offset: -35px; }\n.label { text-transform: uppercase; letter-spacing: 5px; color: #8a672d; }\n.name { font-size: 48px; margin: 35px 0 15px; }\n.award { font-size: 26px; margin: 18px auto; max-width: 800px; }\n.date { margin-top: 55px; font-size: 18px; }\n.number { margin-top: 24px; font: 14px Arial, sans-serif; color: #667085; }\n@media print { .certificate { min-height: 100vh; } }';
}

function cld_render_template_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$template_html = get_option( 'cld_certificate_template_html', cld_default_template_html() );
	$template_css  = get_option( 'cld_certificate_template_css', cld_default_template_css() );
	$pdf_template_id = absint( get_option( 'cld_pdf_template_id', 0 ) );
	$pdf_page        = max( 1, absint( get_option( 'cld_pdf_template_page', 1 ) ) );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Certificate Template', 'certificate-lookup' ); ?></h1>
		<?php if ( isset( $_GET['cld_message'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['cld_message'] ) ) ); ?></p></div>
		<?php endif; ?>
		<p><?php esc_html_e( 'Select the finished PDF design that will be used as the certificate background. Set database fields and their positions in Certificates → Certificate Data Source.', 'certificate-lookup' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cld_save_template">
			<?php wp_nonce_field( 'cld_save_template' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="cld-pdf-template-id"><?php esc_html_e( 'PDF certificate design', 'certificate-lookup' ); ?></label></th><td><input type="hidden" id="cld-pdf-template-id" name="pdf_template_id" value="<?php echo esc_attr( $pdf_template_id ); ?>"><button type="button" class="button" id="cld-select-pdf-template"><?php esc_html_e( 'Choose PDF from Media Library', 'certificate-lookup' ); ?></button><span id="cld-pdf-template-name"><?php echo esc_html( $pdf_template_id ? get_the_title( $pdf_template_id ) : __( 'No PDF selected', 'certificate-lookup' ) ); ?></span><p class="description"><?php esc_html_e( 'Upload your finished certificate design as a PDF. The plugin writes database values over this page.', 'certificate-lookup' ); ?></p></td></tr>
				<tr><th scope="row"><label for="cld-pdf-template-page"><?php esc_html_e( 'PDF page', 'certificate-lookup' ); ?></label></th><td><input class="small-text" min="1" type="number" id="cld-pdf-template-page" name="pdf_template_page" value="<?php echo esc_attr( $pdf_page ); ?>"></td></tr>
			</table>
			<?php submit_button( __( 'Save Template', 'certificate-lookup' ) ); ?>
		</form>
	</div>
	<?php
}

function cld_save_template() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'certificate-lookup' ) );
	}
	check_admin_referer( 'cld_save_template' );

	$template_html = wp_unslash( $_POST['template_html'] ?? '' );
	$template_css  = wp_unslash( $_POST['template_css'] ?? '' );
	$pdf_template_id = absint( $_POST['pdf_template_id'] ?? 0 );
	$pdf_page        = max( 1, absint( $_POST['pdf_template_page'] ?? 1 ) );
	$pdf_positions   = array();
	$posted_positions = wp_unslash( $_POST['pdf_positions'] ?? array() );
	foreach ( cld_default_pdf_positions() as $field => $defaults ) {
		$position = $posted_positions[ $field ] ?? array();
		$pdf_positions[ $field ] = array(
			'x'    => max( 0, (float) ( $position['x'] ?? $defaults['x'] ) ),
			'y'    => max( 0, (float) ( $position['y'] ?? $defaults['y'] ) ),
			'size' => max( 1, (float) ( $position['size'] ?? $defaults['size'] ) ),
		);
	}
	if ( ! current_user_can( 'unfiltered_html' ) ) {
		$template_html = wp_kses_post( $template_html );
		$template_css  = '';
	}

	update_option( 'cld_certificate_template_html', $template_html );
	update_option( 'cld_certificate_template_css', $template_css );
	update_option( 'cld_pdf_template_id', $pdf_template_id );
	update_option( 'cld_pdf_template_page', $pdf_page );
	update_option( 'cld_pdf_positions', $pdf_positions );
	wp_safe_redirect( add_query_arg( array( 'page' => 'cld-certificate-template', 'cld_message' => rawurlencode( __( 'Template saved.', 'certificate-lookup' ) ) ), admin_url( 'admin.php' ) ) );
	exit;
}
add_action( 'admin_post_cld_save_template', 'cld_save_template' );

function cld_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	global $wpdb;
	$table_name   = cld_table_name();
	$certificates = $wpdb->get_results( "SELECT * FROM {$table_name} ORDER BY created_at DESC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Certificate Manager', 'certificate-lookup' ); ?></h1>
		<?php if ( isset( $_GET['cld_message'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['cld_message'] ) ) ); ?></p></div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Add Certificate', 'certificate-lookup' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cld_add_certificate">
			<?php wp_nonce_field( 'cld_add_certificate' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><label for="certificate_number"><?php esc_html_e( 'Unique number', 'certificate-lookup' ); ?></label></th><td><input class="regular-text" id="certificate_number" name="certificate_number" required></td></tr>
				<tr><th><label for="recipient_name"><?php esc_html_e( 'Recipient name', 'certificate-lookup' ); ?></label></th><td><input class="regular-text" id="recipient_name" name="recipient_name" required></td></tr>
				<tr><th><label for="course_name"><?php esc_html_e( 'Course / award', 'certificate-lookup' ); ?></label></th><td><input class="regular-text" id="course_name" name="course_name" required></td></tr>
				<tr><th><label for="issue_date"><?php esc_html_e( 'Issue date', 'certificate-lookup' ); ?></label></th><td><input type="date" id="issue_date" name="issue_date" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" required></td></tr>
			</table>
			<?php submit_button( __( 'Save Certificate', 'certificate-lookup' ) ); ?>
		</form>

		<h2><?php esc_html_e( 'Saved Certificates', 'certificate-lookup' ); ?></h2>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Number', 'certificate-lookup' ); ?></th><th><?php esc_html_e( 'Recipient', 'certificate-lookup' ); ?></th><th><?php esc_html_e( 'Award', 'certificate-lookup' ); ?></th><th><?php esc_html_e( 'Issue date', 'certificate-lookup' ); ?></th><th><?php esc_html_e( 'Action', 'certificate-lookup' ); ?></th></tr></thead>
		<tbody>
		<?php if ( $certificates ) : foreach ( $certificates as $certificate ) : ?>
			<tr>
				<td><?php echo esc_html( $certificate->certificate_number ); ?></td><td><?php echo esc_html( $certificate->recipient_name ); ?></td><td><?php echo esc_html( $certificate->course_name ); ?></td><td><?php echo esc_html( $certificate->issue_date ); ?></td>
				<td><a class="button-link-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cld_delete_certificate&id=' . absint( $certificate->id ) ), 'cld_delete_certificate_' . absint( $certificate->id ) ) ); ?>"><?php esc_html_e( 'Delete', 'certificate-lookup' ); ?></a></td>
			</tr>
		<?php endforeach; else : ?>
			<tr><td colspan="5"><?php esc_html_e( 'No certificates have been added yet.', 'certificate-lookup' ); ?></td></tr>
		<?php endif; ?>
		</tbody></table>
	</div>
	<?php
}

function cld_add_certificate() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'certificate-lookup' ) );
	}
	check_admin_referer( 'cld_add_certificate' );

	$certificate_number = sanitize_text_field( wp_unslash( $_POST['certificate_number'] ?? '' ) );
	$recipient_name     = sanitize_text_field( wp_unslash( $_POST['recipient_name'] ?? '' ) );
	$course_name        = sanitize_text_field( wp_unslash( $_POST['course_name'] ?? '' ) );
	$issue_date         = sanitize_text_field( wp_unslash( $_POST['issue_date'] ?? '' ) );

	if ( ! $certificate_number || ! $recipient_name || ! $course_name || ! preg_match( '/^\\d{4}-\\d{2}-\\d{2}$/', $issue_date ) ) {
		cld_redirect_admin( __( 'Please complete every field with a valid date.', 'certificate-lookup' ) );
	}

	global $wpdb;
	$inserted = $wpdb->insert( cld_table_name(), compact( 'certificate_number', 'recipient_name', 'course_name', 'issue_date' ), array( '%s', '%s', '%s', '%s' ) );
	cld_redirect_admin( $inserted ? __( 'Certificate saved.', 'certificate-lookup' ) : __( 'Could not save it. The unique number may already exist.', 'certificate-lookup' ) );
}
add_action( 'admin_post_cld_add_certificate', 'cld_add_certificate' );

function cld_delete_certificate() {
	$id = absint( $_GET['id'] ?? 0 );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'certificate-lookup' ) );
	}
	check_admin_referer( 'cld_delete_certificate_' . $id );
	global $wpdb;
	$wpdb->delete( cld_table_name(), array( 'id' => $id ), array( '%d' ) );
	cld_redirect_admin( __( 'Certificate deleted.', 'certificate-lookup' ) );
}
add_action( 'admin_post_cld_delete_certificate', 'cld_delete_certificate' );

function cld_redirect_admin( $message ) {
	wp_safe_redirect( add_query_arg( array( 'page' => 'cld-certificates', 'cld_message' => rawurlencode( $message ) ), admin_url( 'admin.php' ) ) );
	exit;
}

function cld_get_certificate( $certificate_number ) {
	$table_name    = get_option( 'cld_source_table', '' );
	$lookup_column = get_option( 'cld_lookup_column', '' );
	if ( ! in_array( $table_name, cld_database_tables(), true ) || ! in_array( $lookup_column, cld_database_columns( $table_name ), true ) ) {
		return null;
	}

	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . str_replace( '`', '', $table_name ) . '` WHERE `' . str_replace( '`', '', $lookup_column ) . '` = %s LIMIT 1', $certificate_number ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

function cld_lookup_shortcode() {
	$certificate_number = '';
	$certificate        = null;
	$searched           = false;

	if ( isset( $_POST['cld_lookup_submit'] ) && isset( $_POST['cld_lookup_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cld_lookup_nonce'] ) ), 'cld_lookup' ) ) {
		$searched           = true;
		$certificate_number = sanitize_text_field( wp_unslash( $_POST['certificate_number'] ?? '' ) );
		$certificate        = cld_get_certificate( $certificate_number );
	}
	$preview_url  = wp_nonce_url( admin_url( 'admin-post.php?action=cld_preview_certificate_template' ), 'cld_preview_template' );
	$download_url = '';
	if ( $certificate ) {
		$download_url = wp_nonce_url( admin_url( 'admin-post.php?action=cld_download_certificate&number=' . rawurlencode( $certificate_number ) ), 'cld_download_' . $certificate_number );
		$preview_url  = wp_nonce_url( admin_url( 'admin-post.php?action=cld_download_certificate&inline=1&number=' . rawurlencode( $certificate_number ) ), 'cld_download_' . $certificate_number );
	}

	ob_start();
	?>
	<div class="cld-lookup cld-lookup--found">
		<div class="cld-lookup__panel"><form method="post" class="cld-lookup__form">
			<?php wp_nonce_field( 'cld_lookup', 'cld_lookup_nonce' ); ?>
			<label for="cld-certificate-number"><?php esc_html_e( 'Certificate number', 'certificate-lookup' ); ?></label>
			<input id="cld-certificate-number" name="certificate_number" value="<?php echo esc_attr( $certificate_number ); ?>" required>
			<button type="submit" name="cld_lookup_submit"><?php esc_html_e( 'Find Certificate', 'certificate-lookup' ); ?></button>
		</form>
		<?php if ( $searched && $certificate ) : ?>
			<div class="cld-lookup__result cld-lookup__result--success"><strong><?php esc_html_e( 'Certificate found', 'certificate-lookup' ); ?></strong><a class="cld-download" href="<?php echo esc_url( $download_url ); ?>"><?php esc_html_e( 'Download Certificate', 'certificate-lookup' ); ?></a></div>
		<?php elseif ( $searched ) : ?>
			<p class="cld-lookup__result cld-lookup__result--error"><?php esc_html_e( 'No certificate matches that number. Check it and try again.', 'certificate-lookup' ); ?></p>
		<?php endif; ?>
		</div><div class="cld-lookup__preview"><iframe title="<?php esc_attr_e( 'Certificate preview', 'certificate-lookup' ); ?>" src="<?php echo esc_url( $preview_url ); ?>"></iframe></div>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'certificate_lookup', 'cld_lookup_shortcode' );

function cld_download_certificate() {
	$certificate_number = sanitize_text_field( wp_unslash( $_GET['number'] ?? '' ) );
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'cld_download_' . $certificate_number ) ) {
		wp_die( esc_html__( 'This download link is invalid or has expired.', 'certificate-lookup' ) );
	}

	$certificate = cld_get_certificate( $certificate_number );
	if ( ! $certificate ) {
		wp_die( esc_html__( 'Certificate not found.', 'certificate-lookup' ) );
	}

	cld_output_pdf_certificate( $certificate, $certificate_number, isset( $_GET['inline'] ) );
}
add_action( 'admin_post_cld_download_certificate', 'cld_download_certificate' );
add_action( 'admin_post_nopriv_cld_download_certificate', 'cld_download_certificate' );

function cld_preview_certificate_template() {
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'cld_preview_template' ) ) {
		wp_die( esc_html__( 'This preview link is invalid or has expired.', 'certificate-lookup' ) );
	}
	cld_output_pdf_certificate( null, 'preview', true );
}
add_action( 'admin_post_cld_preview_certificate_template', 'cld_preview_certificate_template' );
add_action( 'admin_post_nopriv_cld_preview_certificate_template', 'cld_preview_certificate_template' );

function cld_output_pdf_certificate( $certificate, $certificate_number, $inline = false ) {
	$pdf_template_id = absint( get_option( 'cld_pdf_template_id', 0 ) );
	if ( ! $pdf_template_id ) {
		wp_die( esc_html__( 'No PDF template has been selected yet.', 'certificate-lookup' ) );
	}

	if ( ! class_exists( '\\setasign\\Fpdi\\Tcpdf\\Fpdi' ) ) {
		wp_die( esc_html__( 'The PDF library is unavailable. Reinstall the plugin dependencies before downloading certificates.', 'certificate-lookup' ) );
	}

	$pdf_template_path = get_attached_file( $pdf_template_id );
	if ( ! $pdf_template_path || 'application/pdf' !== get_post_mime_type( $pdf_template_id ) || ! file_exists( $pdf_template_path ) ) {
		wp_die( esc_html__( 'The selected PDF template is unavailable. Select a valid PDF in Certificate Template settings.', 'certificate-lookup' ) );
	}

	$pdf_page      = max( 1, absint( get_option( 'cld_pdf_template_page', 1 ) ) );
	$field_mappings = get_option( 'cld_pdf_field_mappings', array() );
	$pdf            = new \setasign\Fpdi\Tcpdf\Fpdi( 'P', 'mm', 'A4', true, 'UTF-8', false );
	$pdf->SetAutoPageBreak( false, 0 );
	$page_count     = $pdf->setSourceFile( $pdf_template_path );
	if ( $pdf_page > $page_count ) {
		wp_die( esc_html__( 'The selected PDF page does not exist in this template.', 'certificate-lookup' ) );
	}

	$template_id   = $pdf->importPage( $pdf_page );
	$template_size = $pdf->getTemplateSize( $template_id );
	$pdf->AddPage( $template_size['orientation'], array( $template_size['width'], $template_size['height'] ) );
	$pdf->useTemplate( $template_id );
	$pdf->SetTextColor( 29, 41, 57 );
	$pdf->SetFont( 'dejavusans', '', 12 );

	foreach ( $field_mappings as $mapping ) {
		if ( ! $certificate ) {
			break;
		}
		$text_template = $mapping['template'] ?? '';
		if ( ! $text_template ) {
			continue;
		}
		$values = array();
		foreach ( get_object_vars( $certificate ) as $column => $value ) {
			$values[ '{' . $column . '}' ] = (string) $value;
		}
		$text = strtr( $text_template, $values );
		$pdf->SetFontSize( (float) $mapping['size'] );
		$pdf->SetXY( (float) $mapping['x'], (float) $mapping['y'] );
		$pdf->Cell( 0, 8, $text, 0, 0, 'L', false, '', 0, false, 'T', 'M' );
	}

	$pdf->Output( sanitize_file_name( 'certificate-' . $certificate_number . '.pdf' ), $inline ? 'I' : 'D' );
	exit;
}
