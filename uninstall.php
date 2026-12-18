<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'abandonpulse_run' );

// Customer data is only removed when the store owner opted in on the settings page.
if ( 'yes' === get_option( 'abandonpulse_delete_data', 'no' ) ) {
	global $wpdb;
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( array( 'carts', 'log', 'suppressed' ) as $abandonpulse_table ) {
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'abandonpulse_' . $abandonpulse_table );
	}
    // phpcs:enable
	$abandonpulse_options = array(
		'abandonpulse_enabled',
		'abandonpulse_abandon_minutes',
		'abandonpulse_steps',
		'abandonpulse_from_name',
		'abandonpulse_from_email',
		'abandonpulse_footer_text',
		'abandonpulse_button_color',
		'abandonpulse_button_text',
		'abandonpulse_logo_url',
		'abandonpulse_consent_mode',
		'abandonpulse_notice_text',
		'abandonpulse_retention_days',
		'abandonpulse_delete_data',
		'abandonpulse_db_version',
		'abandonpulse_last_error',
		'abandonpulse_last_purge',
		'abandonpulse_last_run',
		'abandonpulse_last_result',
	);
	foreach ( $abandonpulse_options as $abandonpulse_option ) {
		delete_option( $abandonpulse_option );
	}
	delete_transient( 'abandonpulse_run_lock' );
}
