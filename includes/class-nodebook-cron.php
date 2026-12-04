<?php
/**
 * Daily clean-up: anonymous visitor history and (optionally) old page views.
 *
 * @package Nodebook
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables owned by this plugin.

defined( 'ABSPATH' ) || exit;

final class Nodebook_Cron {

	const HOOK = 'nodebook_daily';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( Nodebook_Report::REBUILD_HOOK, array( 'Nodebook_Report', 'build' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	public static function run() {
		global $wpdb;
		// While sample data is in, nothing is emailed (the strip at the top promises that).
		if ( ! Nodebook_Sample::present() ) {
			Nodebook_Alerts::send_digest();
			Nodebook_Weekly::maybe_send();
		}
		$a = Nodebook_Install::table( 'activities' );
		$v = Nodebook_Install::table( 'visitors' );

		$anon = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * max( 1, (int) Nodebook_Settings::get( 'anon_retention' ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE contact_id = 0 AND created_at < %s LIMIT 20000', $a, $anon ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE contact_id = 0 AND last_seen < %s LIMIT 20000', $v, $anon ) );

		$days = (int) Nodebook_Settings::get( 'pageview_retention' );
		if ( $days > 0 ) {
			$cut = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * $days );
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE type = 'pageview' AND created_at < %s LIMIT 20000", $a, $cut ) );
		}
	}
}
