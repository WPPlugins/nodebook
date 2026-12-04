<?php
/**
 * One-off data repairs after an update, run in the background in small batches:
 * - unlink staff accounts that WooCommerce recorded as "customer" (admin/POS orders);
 * - bring in earlier WooCommerce orders that are counted on a contact but missing from its timeline.
 *
 * @package Nodebook
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables owned by this plugin.

defined( 'ABSPATH' ) || exit;

final class Nodebook_Repair {

	const HOOK   = 'nodebook_repair';
	const CURSOR = 'nodebook_repair_cursor';
	const BATCH  = 25;

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/** Called on install/upgrade. */
	public static function schedule() {
		update_option( self::CURSOR, 0, false );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 30, self::HOOK );
		}
	}

	/** Is this WordPress user shop staff rather than a customer? */
	public static function is_staff( $user_id ) {
		return $user_id && ( user_can( $user_id, 'edit_shop_orders' ) || user_can( $user_id, 'manage_woocommerce' ) || user_can( $user_id, 'manage_options' ) || user_can( $user_id, Nodebook_Team::CAP ) );
	}

	public static function run() {
		Nodebook_Install::migrate();
		global $wpdb;
		$t      = Nodebook_Contacts::table();
		$cursor = (int) get_option( self::CURSOR, 0 );

		if ( 0 === $cursor ) {
			self::unlink_staff();
		}
		if ( ! Nodebook_Woocommerce::active() ) {
			delete_option( self::CURSOR );
			return;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, email FROM %i WHERE id > %d AND orders_count > 0 AND email IS NOT NULL ORDER BY id ASC LIMIT %d', $t, $cursor, self::BATCH ), ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$cursor = (int) $r['id'];
			if ( Nodebook_Activities::count_type( $cursor, 'order' ) < (int) Nodebook_Contacts::get( $cursor )['orders_count'] ) {
				Nodebook_Woocommerce::history( $cursor, $r['email'] );
			}
		}
		if ( count( (array) $rows ) === self::BATCH ) {
			update_option( self::CURSOR, $cursor, false );
			wp_schedule_single_event( time() + 10, self::HOOK );
		} else {
			delete_option( self::CURSOR );
		}
	}

	/** Remove links to staff accounts whose email isn't the contact's own. */
	public static function unlink_staff() {
		global $wpdb;
		$t     = Nodebook_Contacts::table();
		$users = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT wp_user_id FROM %i WHERE wp_user_id > 0', $t ) );
		$fixed = 0;
		foreach ( (array) $users as $uid ) {
			$uid = (int) $uid;
			$u   = get_userdata( $uid );
			if ( $u && ! self::is_staff( $uid ) ) {
				continue;
			}
			$email  = $u ? strtolower( (string) $u->user_email ) : '';
			$fixed += (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET wp_user_id = 0 WHERE wp_user_id = %d AND ( email IS NULL OR LOWER(email) <> %s )', $t, $uid, $email ) );
		}
		if ( $fixed ) {
			delete_transient( 'nodebook_dupe_count' );
		}
		return $fixed;
	}
}
