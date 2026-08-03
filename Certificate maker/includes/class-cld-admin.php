<?php
/**
 * Class CLD_Admin
 * Handles admin navigation, UI screens, visual template editor, and options saving.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CLD_Admin {

	/**
	 * Register actions and hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_scripts' ) );

		add_action( 'admin_post_cld_save_data_source', array( __CLASS__, 'save_data_source' ) );
		add_action( 'admin_post_cld_save_template', array( __CLASS__, 'save_template' ) );
		add_action( 'admin_post_cld_add_certificate', array( __CLASS__, 'add_certificate' ) );
		add_action( 'admin_post_cld_delete_certificate', array( __CLASS__, 'delete_certificate' ) );
	}

	/**
	 * Add plugin admin menu items.
	 */
	public static function add_admin_menu() {
		add_menu_page(
			__( 'Certificate Settings', 'certificate-lookup' ),
			__( 'Certificates', 'certificate-lookup' ),
			'manage_options',
			'cld-certificates',
			array( __CLASS__, 'render_database_page' ),
			'dashicons-awards',
			26
		);
	}

	/**
	 * Enqueue admin CSS and JS.
	 *
	 * @param string $hook Page hook suffix.
	 */
	public static function enqueue_admin_scripts( $hook ) {
		if ( 'toplevel_page_cld-certificates' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'cld-admin', CLD_URL . 'assets/css/admin.css', array(), CLD_VERSION );
		wp_enqueue_media();
		wp_enqueue_script( 'cld-template-media', CLD_URL . 'assets/js/template-media.js', array( 'jquery' ), CLD_VERSION, true );
		wp_enqueue_script( 'cld-admin-positioner', CLD_URL . 'assets/js/admin-positioner.js', array( 'jquery' ), CLD_VERSION, true );
	}

	/**
	 * Admin header block.
	 *
	 * @param string $eyebrow Small kicker text.
	 * @param string $title Page heading.
	 * @param string $description Subtitle explanation.
	 */
	public static function render_header( $eyebrow, $title, $description ) {
		?>
		<div class="cld-admin-shell wrap">
			<div class="cld-brandbar">
				<div>
					<strong>Certificate Lookup &amp; Download</strong>
					<span><?php esc_html_e( 'Built by Memories Creative', 'certificate-lookup' ); ?></span>
				</div>
				<a href="https://memoriescreative.com/" target="_blank" rel="noopener noreferrer">memoriescreative.com &rarr;</a>
			</div>
			<div class="cld-admin-hero">
				<span class="cld-admin-eyebrow"><?php echo esc_html( $eyebrow ); ?></span>
				<h1><?php echo esc_html( $title ); ?></h1>
				<p><?php echo esc_html( $description ); ?></p>
			</div>
		<?php
	}

	/**
	 * Admin footer block.
	 */
	public static function render_footer() {
		?>
			<p class="cld-admin-footer">
				<?php esc_html_e( 'Built and maintained by', 'certificate-lookup' ); ?>
				<a href="https://memoriescreative.com/" target="_blank" rel="noopener noreferrer">Memories Creative</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Render main admin settings & database mapping screen.
	 */
	public static function render_database_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tables         = CLD_Database::get_tables();
		$selected_table = sanitize_text_field( wp_unslash( $_GET['source_table'] ?? get_option( 'cld_source_table', '' ) ) );
		if ( ! in_array( $selected_table, $tables, true ) ) {
			$selected_table = '';
		}

		$columns        = $selected_table ? CLD_Database::get_columns( $selected_table ) : array();
		$lookup_column  = get_option( 'cld_lookup_column', '' );
		$field_mappings = get_option( 'cld_pdf_field_mappings', array() );

		$image_id     = absint( get_option( 'cld_template_image_id', 0 ) );
		$image_url    = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';
		$metadata     = $image_id ? wp_get_attachment_metadata( $image_id ) : array();
		$image_width  = absint( $metadata['width'] ?? 0 );
		$image_height = absint( $metadata['height'] ?? 0 );

		$page_width  = ( $image_width > 0 && $image_width >= $image_height ) ? 297 : 210;
		$page_height = ( $image_width > 0 ) ? ( $page_width * ( $image_height / $image_width ) ) : 210;

		self::render_header(
			__( 'Configuration', 'certificate-lookup' ),
			__( 'Certificate Data & Template Configuration', 'certificate-lookup' ),
			__( 'Select the background image, connect your database table, and drag or position certificate text elements.', 'certificate-lookup' )
		);

		if ( isset( $_GET['cld_message'] ) ) :
			?>
			<div class="cld-notice"><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['cld_message'] ) ) ); ?></div>
		<?php endif; ?>

		<!-- Step 1: Background Image Selection -->
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cld-panel">
			<input type="hidden" name="action" value="cld_save_template">
			<?php wp_nonce_field( 'cld_save_template' ); ?>
			<div class="cld-panel__heading">
				<span class="cld-panel-kicker"><?php esc_html_e( 'Step 1', 'certificate-lookup' ); ?></span>
				<h2><?php esc_html_e( 'Certificate Background Image', 'certificate-lookup' ); ?></h2>
				<p><?php esc_html_e( 'Upload or choose a high-resolution PNG or JPG certificate template.', 'certificate-lookup' ); ?></p>
			</div>
			<div class="cld-template-picker">
				<input type="hidden" id="cld-template-image-id" name="template_image_id" value="<?php echo esc_attr( $image_id ); ?>">
				<button type="button" class="cld-button" id="cld-select-template-image"><?php esc_html_e( 'Choose Image from Media Library', 'certificate-lookup' ); ?></button>
				<span class="cld-template-picker__name" id="cld-template-image-name"><?php echo esc_html( $image_id ? get_the_title( $image_id ) : __( 'No image selected', 'certificate-lookup' ) ); ?></span>
			</div>
			<p><button type="submit" class="cld-button"><?php esc_html_e( 'Save Background Image', 'certificate-lookup' ); ?></button></p>
		</form>

		<!-- Step 2: Database Table Selection -->
		<div class="cld-panel">
			<div class="cld-panel__heading">
				<span class="cld-panel-kicker"><?php esc_html_e( 'Step 2', 'certificate-lookup' ); ?></span>
				<h2><?php esc_html_e( 'Database Table', 'certificate-lookup' ); ?></h2>
			</div>
			<form method="get" class="cld-field">
				<input type="hidden" name="page" value="cld-certificates">
				<label for="cld-source-table"><?php esc_html_e( 'Select Database Table', 'certificate-lookup' ); ?></label>
				<select id="cld-source-table" name="source_table" onchange="this.form.submit()">
					<option value=""><?php esc_html_e( '-- Choose a Table --', 'certificate-lookup' ); ?></option>
					<?php foreach ( $tables as $table ) : ?>
						<option value="<?php echo esc_attr( $table ); ?>" <?php selected( $selected_table, $table ); ?>><?php echo esc_html( $table ); ?></option>
					<?php endforeach; ?>
				</select>
			</form>
		</div>

		<?php if ( $columns ) : ?>
			<!-- Step 3: Column Mapping & Positioner -->
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cld_save_data_source">
				<input type="hidden" name="source_table" value="<?php echo esc_attr( $selected_table ); ?>">
				<?php wp_nonce_field( 'cld_save_data_source' ); ?>

				<div class="cld-panel">
					<div class="cld-panel__heading">
						<span class="cld-panel-kicker"><?php esc_html_e( 'Step 3', 'certificate-lookup' ); ?></span>
						<h2><?php esc_html_e( 'Unique Number Column', 'certificate-lookup' ); ?></h2>
						<p><?php esc_html_e( 'Visitors enter a number matching this database column to lookup their certificate.', 'certificate-lookup' ); ?></p>
					</div>
					<div class="cld-field">
						<label for="cld-lookup-column"><?php esc_html_e( 'Lookup Column', 'certificate-lookup' ); ?></label>
						<select id="cld-lookup-column" name="lookup_column" required>
							<?php foreach ( $columns as $column ) : ?>
								<option value="<?php echo esc_attr( $column ); ?>" <?php selected( $lookup_column, $column ); ?>><?php echo esc_html( $column ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>

				<div class="cld-panel">
					<div class="cld-panel__heading">
						<span class="cld-panel-kicker"><?php esc_html_e( 'Step 4', 'certificate-lookup' ); ?></span>
						<h2><?php esc_html_e( 'Visual Positioner & Field Mappings', 'certificate-lookup' ); ?></h2>
						<p><?php esc_html_e( 'Drag elements on the preview image below, or refine coordinates, font sizes, alignments, and colors in the table.', 'certificate-lookup' ); ?></p>
					</div>

					<div class="cld-placeholder-list">
						<strong><?php esc_html_e( 'Available column placeholders:', 'certificate-lookup' ); ?></strong>
						<?php foreach ( $columns as $column ) : ?>
							<code>{<?php echo esc_html( $column ); ?>}</code>
						<?php endforeach; ?>
					</div>

					<!-- Visual Drag & Drop Canvas -->
					<div class="cld-admin-preview-container" style="margin: 20px 0; background: #fbf8f6; padding: 15px; border: 1px solid rgba(36,24,25,0.14); border-radius: 8px;">
						<h3><?php esc_html_e( 'Live Certificate Visual Editor (Drag to Reposition)', 'certificate-lookup' ); ?></h3>
						<?php if ( $image_url ) : ?>
							<div id="cld-admin-preview-canvas" class="cld-preview-canvas" data-page-width="<?php echo esc_attr( $page_width ); ?>" data-page-height="<?php echo esc_attr( $page_height ); ?>" data-img-width="<?php echo esc_attr( $image_width ); ?>" data-img-height="<?php echo esc_attr( $image_height ); ?>" style="position: relative; display: inline-block; width: 100%; max-width: 100%; box-shadow: 0 4px 12px rgba(0,0,0,0.15); container-type: inline-size;">
								<img src="<?php echo esc_url( $image_url ); ?>" alt="<?php esc_attr_e( 'Certificate template preview', 'certificate-lookup' ); ?>" style="width: 100%; height: auto; display: block; border-radius: 4px;">
							</div>
						<?php else : ?>
							<div class="cld-notice" style="background:#fff3cd; color:#856404; border-color:#ffeeba;">
								<?php esc_html_e( 'Please select a background image in Step 1 to use the interactive visual drag-and-drop positioner.', 'certificate-lookup' ); ?>
							</div>
						<?php endif; ?>
					</div>

					<!-- Field Placements Form Table -->
					<table class="cld-placement-table widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Text Template', 'certificate-lookup' ); ?></th>
								<th><?php esc_html_e( 'X (mm)', 'certificate-lookup' ); ?></th>
								<th><?php esc_html_e( 'Y (mm)', 'certificate-lookup' ); ?></th>
								<th><?php esc_html_e( 'Size (pt)', 'certificate-lookup' ); ?></th>
								<th><?php esc_html_e( 'Align', 'certificate-lookup' ); ?></th>
								<th><?php esc_html_e( 'Font Family', 'certificate-lookup' ); ?></th>
								<th><?php esc_html_e( 'Color', 'certificate-lookup' ); ?></th>
								<th><?php esc_html_e( 'Remove', 'certificate-lookup' ); ?></th>
							</tr>
						</thead>
						<tbody id="cld-mappings-table-body">
							<?php
							if ( ! empty( $field_mappings ) ) :
								foreach ( $field_mappings as $idx => $mapping ) :
									$template = esc_attr( $mapping['template'] ?? '' );
									$x        = esc_attr( $mapping['x'] ?? 40 );
									$y        = esc_attr( $mapping['y'] ?? 100 );
									$size     = esc_attr( $mapping['size'] ?? 16 );
									$align    = strtoupper( $mapping['align'] ?? 'C' );
									$font     = esc_attr( $mapping['font'] ?? '' );
									$color    = esc_attr( $mapping['color'] ?? '#1d2939' );
									?>
									<tr class="cld-mapping-row">
										<td><input type="text" name="field_mappings[<?php echo $idx; ?>][template]" class="cld-input-template" value="<?php echo $template; ?>" required></td>
										<td><input type="number" step="0.1" name="field_mappings[<?php echo $idx; ?>][x]" class="cld-input-x" value="<?php echo $x; ?>" required></td>
										<td><input type="number" step="0.1" name="field_mappings[<?php echo $idx; ?>][y]" class="cld-input-y" value="<?php echo $y; ?>" required></td>
										<td><input type="number" step="0.5" name="field_mappings[<?php echo $idx; ?>][size]" class="cld-input-size" value="<?php echo $size; ?>" required></td>
										<td>
											<select name="field_mappings[<?php echo $idx; ?>][align]" class="cld-input-align">
												<option value="L" <?php selected( $align, 'L' ); ?>><?php esc_html_e( 'Left', 'certificate-lookup' ); ?></option>
												<option value="C" <?php selected( $align, 'C' ); ?>><?php esc_html_e( 'Center', 'certificate-lookup' ); ?></option>
												<option value="R" <?php selected( $align, 'R' ); ?>><?php esc_html_e( 'Right', 'certificate-lookup' ); ?></option>
											</select>
										</td>
										<td><input type="text" name="field_mappings[<?php echo $idx; ?>][font]" class="cld-input-font" value="<?php echo $font; ?>" placeholder="dejavusans or Google Font"></td>
										<td><input type="color" name="field_mappings[<?php echo $idx; ?>][color]" class="cld-input-color" value="<?php echo $color; ?>"></td>
										<td><button type="button" class="button cld-remove-mapping-row">&times;</button></td>
									</tr>
									<?php
								endforeach;
							endif;
							?>
						</tbody>
					</table>

					<p style="margin-top: 15px;">
						<button type="button" id="cld-add-mapping-row" class="button button-secondary"><?php esc_html_e( '+ Add Field Placement', 'certificate-lookup' ); ?></button>
					</p>

					<p style="margin-top: 20px;">
						<button type="submit" class="cld-button"><?php esc_html_e( 'Save Mapping & Placement Configurations', 'certificate-lookup' ); ?></button>
					</p>
				</div>
			</form>

			<?php
			// If using default plugin table, show built-in certificate manager
			if ( CLD_Database::get_table_name() === $selected_table ) {
				self::render_internal_certificate_manager();
			}
		endif;

		self::render_footer();
	}

	/**
	 * Render internal database certificate CRUD interface.
	 */
	public static function render_internal_certificate_manager() {
		global $wpdb;
		$certificates = $wpdb->get_results( "SELECT * FROM `" . CLD_Database::get_table_name() . "` ORDER BY id DESC" );
		?>
		<div class="cld-panel">
			<div class="cld-panel__heading">
				<span class="cld-panel-kicker"><?php esc_html_e( 'Default Records', 'certificate-lookup' ); ?></span>
				<h2><?php esc_html_e( 'Add & Manage Certificate Records', 'certificate-lookup' ); ?></h2>
				<p><?php esc_html_e( 'Manage records in the built-in plugin database table.', 'certificate-lookup' ); ?></p>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cld_add_certificate">
				<?php wp_nonce_field( 'cld_add_certificate' ); ?>
				<table class="form-table">
					<tr>
						<th><label for="certificate_number"><?php esc_html_e( 'Certificate Number / BIB', 'certificate-lookup' ); ?></label></th>
						<td><input type="text" id="certificate_number" name="certificate_number" class="regular-text" required></td>
					</tr>
					<tr>
						<th><label for="recipient_name"><?php esc_html_e( 'Recipient Name', 'certificate-lookup' ); ?></label></th>
						<td><input type="text" id="recipient_name" name="recipient_name" class="regular-text" required></td>
					</tr>
					<tr>
						<th><label for="course_name"><?php esc_html_e( 'Course / Award Name', 'certificate-lookup' ); ?></label></th>
						<td><input type="text" id="course_name" name="course_name" class="regular-text" required></td>
					</tr>
					<tr>
						<th><label for="issue_date"><?php esc_html_e( 'Issue Date', 'certificate-lookup' ); ?></label></th>
						<td><input type="date" id="issue_date" name="issue_date" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" required></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save Certificate Record', 'certificate-lookup' ) ); ?>
			</form>

			<h3><?php esc_html_e( 'Existing Certificates', 'certificate-lookup' ); ?></h3>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Number', 'certificate-lookup' ); ?></th>
						<th><?php esc_html_e( 'Recipient', 'certificate-lookup' ); ?></th>
						<th><?php esc_html_e( 'Award', 'certificate-lookup' ); ?></th>
						<th><?php esc_html_e( 'Issue Date', 'certificate-lookup' ); ?></th>
						<th><?php esc_html_e( 'Action', 'certificate-lookup' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( $certificates ) : foreach ( $certificates as $certificate ) : ?>
					<tr>
						<td><?php echo esc_html( $certificate->certificate_number ); ?></td>
						<td><?php echo esc_html( $certificate->recipient_name ); ?></td>
						<td><?php echo esc_html( $certificate->course_name ); ?></td>
						<td><?php echo esc_html( $certificate->issue_date ); ?></td>
						<td>
							<a class="button-link-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cld_delete_certificate&id=' . absint( $certificate->id ) ), 'cld_delete_certificate_' . absint( $certificate->id ) ) ); ?>">
								<?php esc_html_e( 'Delete', 'certificate-lookup' ); ?>
							</a>
						</td>
					</tr>
				<?php endforeach; else : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No certificates have been added yet.', 'certificate-lookup' ); ?></td></tr>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Save background image settings.
	 */
	public static function save_template() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'certificate-lookup' ) );
		}
		check_admin_referer( 'cld_save_template' );

		$template_image_id = absint( $_POST['template_image_id'] ?? 0 );
		update_option( 'cld_template_image_id', $template_image_id );

		wp_safe_redirect( add_query_arg( array( 'page' => 'cld-certificates', 'cld_message' => rawurlencode( __( 'Certificate background image saved successfully.', 'certificate-lookup' ) ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Save data source table, lookup column, and placement mappings.
	 */
	public static function save_data_source() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'certificate-lookup' ) );
		}
		check_admin_referer( 'cld_save_data_source' );

		$table_name = sanitize_text_field( wp_unslash( $_POST['source_table'] ?? '' ) );
		$columns    = CLD_Database::get_columns( $table_name );
		$lookup     = sanitize_text_field( wp_unslash( $_POST['lookup_column'] ?? '' ) );

		if ( empty( $columns ) || ! in_array( $lookup, $columns, true ) ) {
			wp_die( esc_html__( 'Select a valid database table and lookup column.', 'certificate-lookup' ) );
		}

		$mappings = array();
		if ( isset( $_POST['field_mappings'] ) && is_array( $_POST['field_mappings'] ) ) {
			foreach ( wp_unslash( $_POST['field_mappings'] ) as $mapping ) {
				$template = sanitize_text_field( $mapping['template'] ?? '' );
				if ( '' !== $template ) {
					$align = strtoupper( sanitize_text_field( $mapping['align'] ?? 'C' ) );
					if ( ! in_array( $align, array( 'L', 'C', 'R' ), true ) ) {
						$align = 'C';
					}

					$mappings[] = array(
						'template' => $template,
						'x'        => max( 0, (float) ( $mapping['x'] ?? 0 ) ),
						'y'        => max( 0, (float) ( $mapping['y'] ?? 0 ) ),
						'size'     => max( 1, (float) ( $mapping['size'] ?? 12 ) ),
						'align'    => $align,
						'font'     => sanitize_text_field( $mapping['font'] ?? '' ),
						'color'    => sanitize_hex_color( $mapping['color'] ?? '#1d2939' ) ?: '#1d2939',
					);
				}
			}
		}

		update_option( 'cld_source_table', $table_name );
		update_option( 'cld_lookup_column', $lookup );
		update_option( 'cld_pdf_field_mappings', $mappings );

		wp_safe_redirect( add_query_arg( array( 'page' => 'cld-certificates', 'source_table' => rawurlencode( $table_name ), 'cld_message' => rawurlencode( __( 'Data source and field mappings saved successfully.', 'certificate-lookup' ) ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Add record to default internal certificate table.
	 */
	public static function add_certificate() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'certificate-lookup' ) );
		}
		check_admin_referer( 'cld_add_certificate' );

		$certificate_number = sanitize_text_field( wp_unslash( $_POST['certificate_number'] ?? '' ) );
		$recipient_name     = sanitize_text_field( wp_unslash( $_POST['recipient_name'] ?? '' ) );
		$course_name        = sanitize_text_field( wp_unslash( $_POST['course_name'] ?? '' ) );
		$issue_date         = sanitize_text_field( wp_unslash( $_POST['issue_date'] ?? '' ) );

		if ( ! $certificate_number || ! $recipient_name || ! $course_name || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $issue_date ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'cld-certificates', 'cld_message' => rawurlencode( __( 'Please complete every field with a valid date.', 'certificate-lookup' ) ) ), admin_url( 'admin.php' ) ) );
			exit;
		}

		global $wpdb;
		$inserted = $wpdb->insert(
			CLD_Database::get_table_name(),
			compact( 'certificate_number', 'recipient_name', 'course_name', 'issue_date' ),
			array( '%s', '%s', '%s', '%s' )
		);

		$msg = $inserted ? __( 'Certificate record saved.', 'certificate-lookup' ) : __( 'Could not save record. The certificate number may already exist.', 'certificate-lookup' );
		wp_safe_redirect( add_query_arg( array( 'page' => 'cld-certificates', 'cld_message' => rawurlencode( $msg ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Delete record from default internal certificate table.
	 */
	public static function delete_certificate() {
		$id = absint( $_GET['id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'certificate-lookup' ) );
		}
		check_admin_referer( 'cld_delete_certificate_' . $id );

		global $wpdb;
		$wpdb->delete( CLD_Database::get_table_name(), array( 'id' => $id ), array( '%d' ) );

		wp_safe_redirect( add_query_arg( array( 'page' => 'cld-certificates', 'cld_message' => rawurlencode( __( 'Certificate record deleted.', 'certificate-lookup' ) ) ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
