<?php
/**
 * WordPress user registrations become contacts.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Registrations {

	public static function init() {
		if ( Nodebook_Settings::get( 'capture_registrations' ) ) {
			add_action( 'user_register', array( __CLASS__, 'registered' ), 20 );
		}
		add_action( 'profile_update', array( __CLASS__, 'profile_updated' ), 20, 2 );
	}

	public static function registered( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! $user->user_email ) {
			return;
		}
		// Staff (shop managers, editors, Nodebook users) are colleagues, not contacts.
		if ( array_intersect( (array) $user->roles, array_merge( (array) Nodebook_Settings::get( 'exclude_roles' ), array( Nodebook_Team::ROLE ) ) ) || Nodebook_Repair::is_staff( $user_id ) ) {
			return;
		}
		$id = Nodebook_Capture::capture(
			array(
				'email'      => $user->user_email,
				'first_name' => $user->first_name,
				'last_name'  => $user->last_name,
				'website'    => $user->user_url,
				'wp_user_id' => $user_id,
			),
			__( 'Registration', 'nodebook' ),
			array( 'activity' => false )
		);
		if ( $id ) {
			Nodebook_Activities::add( $id, 'signup', __( 'Created an account', 'nodebook' ), array( 'object_id' => $user_id, 'user_id' => 0 ) );
		}
	}

	/** Roles whose users can be brought in: role => [ label, number of users ]. Never staff. */
	public static function importable_roles() {
		$skip   = array_merge( array( 'administrator', Nodebook_Team::ROLE ), (array) Nodebook_Settings::get( 'exclude_roles' ), array_keys( Nodebook_Team::eligible_roles() ) );
		$counts = count_users();
		$out    = array();
		foreach ( wp_roles()->get_names() as $role => $label ) {
			$n = (int) ( $counts['avail_roles'][ $role ] ?? 0 );
			if ( $n && ! in_array( $role, $skip, true ) ) {
				$out[ $role ] = array( translate_user_role( $label ), $n );
			}
		}
		return $out;
	}

	/**
	 * One batch of "Import existing users": users with these roles become contacts (existing contacts are
	 * linked and filled in, never duplicated).
	 *
	 * @param string[] $roles Roles from importable_roles().
	 * @param int      $page  1-based.
	 * @param int      $per   Users per batch.
	 * @return array done, total, page, added
	 */
	public static function import_batch( array $roles, $page, $per = 50 ) {
		$roles = array_values( array_intersect( $roles, array_keys( self::importable_roles() ) ) );
		if ( ! $roles ) {
			return array( 'done' => true, 'total' => 0, 'page' => 1, 'added' => 0 );
		}
		$q     = new WP_User_Query(
			array(
				'role__in'    => $roles,
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'number'      => $per,
				'paged'       => max( 1, (int) $page ),
				'count_total' => true,
			)
		);
		$added = 0;
		foreach ( (array) $q->get_results() as $user ) {
			if ( ! $user->user_email || Nodebook_Repair::is_staff( $user->ID ) ) {
				continue;
			}
			$r = Nodebook_Contacts::upsert(
				array(
					'email'      => $user->user_email,
					'first_name' => $user->first_name,
					'last_name'  => $user->last_name,
					'website'    => $user->user_url,
					'wp_user_id' => $user->ID,
					'source'     => 'WordPress',
				),
				'fill'
			);
			if ( ! empty( $r['created'] ) ) {
				++$added;
				Nodebook_Activities::add( $r['id'], 'import', __( 'Imported from WordPress users', 'nodebook' ), array( 'object_id' => $user->ID, 'user_id' => get_current_user_id() ) );
			}
		}
		$total = (int) $q->get_total();
		return array(
			'done'  => (int) $page * $per >= $total,
			'total' => $total,
			'page'  => (int) $page,
			'added' => $added,
		);
	}

	/** Keep the link between a contact and its WP user when an email changes. */
	public static function profile_updated( $user_id, $old ) {
		$c = Nodebook_Contacts::find_by_user( $user_id );
		if ( ! $c ) {
			return;
		}
		$user = get_userdata( $user_id );
		if ( $user && $user->user_email && $user->user_email !== $c['email'] && ! Nodebook_Contacts::find_by_email( $user->user_email ) ) {
			Nodebook_Contacts::update( $c['id'], array( 'email' => $user->user_email ) );
		}
	}
}
