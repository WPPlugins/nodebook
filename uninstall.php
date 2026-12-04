<?php
/**
 * Uninstall: keeps CRM data unless the admin opted in to deleting it.
 *
 * @package Nodebook
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove data for the current site when requested.
 */
function nodebook_uninstall_site() {
	global $wpdb;
	$settings = get_option( 'nodebook_settings', array() );
	wp_clear_scheduled_hook( 'nodebook_daily' );
	wp_clear_scheduled_hook( 'nodebook_node_morning' );
	delete_option( 'nodebook_node_last_note' );
	delete_option( 'nodebook_growth_probe' );
	delete_option( 'nodebook_growth_marks' );
	delete_option( 'nodebook_app_rules' );
	delete_option( 'nodebook_app_slug' );
	delete_option( 'nodebook_sample' );
	delete_option( 'nodebook_recipes' );
	delete_option( 'nodebook_sync' );
	delete_option( 'nodebook_deal_stages' );
	delete_option( 'nodebook_pipelines' );
	delete_option( 'nodebook_outbox' );
	delete_option( 'nodebook_model' );
	delete_option( 'nodebook_reorder' );
	delete_option( 'nodebook_insights_cursor' );
	wp_clear_scheduled_hook( 'nodebook_insights_run' );
	delete_metadata( 'user', 0, 'nodebook_inbox', '', true );
	delete_metadata( 'user', 0, 'nodebook_inbox_read', '', true );
	wp_clear_scheduled_hook( 'nodebook_sync_push' );
	wp_clear_scheduled_hook( 'nodebook_sync_bulk' );
	wp_unschedule_hook( 'nodebook_build_report' );
	wp_unschedule_hook( 'nodebook_repair' );
	wp_unschedule_hook( 'nodebook_fields_migrate' );
	delete_option( 'nodebook_repair_cursor' );
	// Scheduled tasks of modules (they all start with nodebook_mod_).
	foreach ( (array) _get_cron_array() as $nodebook_events ) {
		foreach ( array_keys( (array) $nodebook_events ) as $nodebook_hook ) {
			if ( 0 === strpos( (string) $nodebook_hook, 'nodebook_mod_' ) ) {
				wp_unschedule_hook( $nodebook_hook );
			}
		}
	}
	if ( get_role( 'nodebook_user' ) ) {
		// People with only this role keep their account; they fall back to subscriber.
		foreach ( get_users( array( 'role' => 'nodebook_user', 'fields' => 'ID' ) ) as $nodebook_uid ) {
			$nodebook_user = get_userdata( (int) $nodebook_uid );
			if ( $nodebook_user ) {
				$nodebook_user->remove_role( 'nodebook_user' );
				if ( ! $nodebook_user->roles ) {
					$nodebook_user->add_role( 'subscriber' );
				}
			}
		}
		remove_role( 'nodebook_user' );
	}
	if ( empty( $settings['delete_on_uninstall'] ) ) {
		return;
	}
	foreach ( array( 'nodebook_contacts', 'nodebook_companies', 'nodebook_activities', 'nodebook_visitors', 'nodebook_segments', 'nodebook_segment_contacts', 'nodebook_aliases', 'nodebook_values', 'nodebook_tasks', 'nodebook_deals' ) as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables on uninstall.
	}
	// Tables that modules created.
	foreach ( (array) get_option( 'nodebook_module_tables', array() ) as $nodebook_tables ) {
		foreach ( (array) $nodebook_tables as $nodebook_table ) {
			if ( 0 === strpos( (string) $nodebook_table, $wpdb->prefix . 'nodebook_' ) ) {
				$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $nodebook_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing tables the plugin's modules created.
			}
		}
	}
	delete_option( 'nodebook_modules' );
	delete_option( 'nodebook_module_versions' );
	delete_option( 'nodebook_module_tables' );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'nodebook_mod_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall clean-up of module options.
	delete_option( 'nodebook_settings' );
	delete_option( 'nodebook_db_version' );
	delete_option( 'nodebook_version' );
	delete_option( 'nodebook_last_digest' );
	delete_option( 'nodebook_last_weekly' );
	delete_option( 'nodebook_fields' );
	delete_option( 'nodebook_migrations' );
	delete_option( 'nodebook_builtin_fields' );
	delete_option( 'nodebook_fields_jobs' );
	delete_option( 'nodebook_events' );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'nodebook_import_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall clean-up of import progress.
	delete_transient( 'nodebook_found_fields' );
	delete_option( 'nodebook_not_duplicates' );
	delete_option( 'nodebook_inbound_key' );
	delete_option( 'nodebook_mail_test' );
	delete_option( 'nodebook_woo_backfilled' );
	foreach ( array( 0, 7, 30, 90, 365 ) as $nodebook_days ) {
		delete_option( 'nodebook_report_' . $nodebook_days );
	}
	// Short-lived caches (counts, rate limits): remove them now rather than waiting for them to expire.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_nodebook_' ) . '%', $wpdb->esc_like( '_transient_timeout_nodebook_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall clean-up of the plugin's own caches.
	delete_metadata( 'user', 0, 'nodebook_hide_setup', '', true );
	delete_metadata( 'user', 0, 'nodebook_per_page', '', true );
	delete_metadata( 'user', 0, 'nodebook_layout_board', '', true );
	delete_metadata( 'user', 0, 'nodebook_layout_deals', '', true );
	delete_metadata( 'user', 0, 'nodebook_pinned_segments', '', true );
	delete_metadata( 'user', 0, 'nodebook_node_seen', '', true );
	delete_metadata( 'user', 0, 'nodebook_node_met', '', true );
	delete_metadata( 'user', 0, 'nodebook_app_devices', '', true );
	delete_metadata( 'user', 0, 'nodebook_app_code', '', true );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $nodebook_site_id ) {
		switch_to_blog( $nodebook_site_id );
		nodebook_uninstall_site();
		restore_current_blog();
	}
} else {
	nodebook_uninstall_site();
}
