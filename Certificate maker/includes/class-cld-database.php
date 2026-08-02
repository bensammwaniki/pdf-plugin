<?php
/**
 * Class CLD_Database
 * Handles database table initialization, schema discovery, and record lookup.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CLD_Database {

	/**
	 * Get internal certificate table name.
	 *
	 * @return string
	 */
	public static function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'cld_certificates';
	}

	/**
	 * Activation hook callback to create default table.
	 */
	public static function activate() {
		global $wpdb;

		$table_name      = self::get_table_name();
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

	/**
	 * Get list of available database tables.
	 *
	 * @return array
	 */
	public static function get_tables() {
		global $wpdb;
		return $wpdb->get_col( 'SHOW TABLES' );
	}

	/**
	 * Get columns for a specific table.
	 *
	 * @param string $table_name Table name.
	 * @return array
	 */
	public static function get_columns( $table_name ) {
		if ( empty( $table_name ) || ! in_array( $table_name, self::get_tables(), true ) ) {
			return array();
		}

		global $wpdb;
		$escaped_table = str_replace( '`', '', $table_name );
		return $wpdb->get_col( 'DESCRIBE `' . $escaped_table . '`', 0 );
	}

	/**
	 * Look up a certificate by number from the configured table.
	 *
	 * @param string $certificate_number Unique certificate/BIB number.
	 * @return object|null
	 */
	public static function get_certificate( $certificate_number ) {
		$table_name    = get_option( 'cld_source_table', '' );
		$lookup_column = get_option( 'cld_lookup_column', '' );

		if ( empty( $table_name ) || empty( $lookup_column ) ) {
			return null;
		}

		if ( ! in_array( $table_name, self::get_tables(), true ) ) {
			return null;
		}

		$columns = self::get_columns( $table_name );
		if ( ! in_array( $lookup_column, $columns, true ) ) {
			return null;
		}

		global $wpdb;
		$escaped_table  = str_replace( '`', '', $table_name );
		$escaped_column = str_replace( '`', '', $lookup_column );

		$query = $wpdb->prepare(
			'SELECT * FROM `' . $escaped_table . '` WHERE `' . $escaped_column . '` = %s LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$certificate_number
		);

		return $wpdb->get_row( $query );
	}
}
