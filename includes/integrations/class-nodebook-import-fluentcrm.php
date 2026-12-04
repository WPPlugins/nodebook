<?php
/**
 * Import from FluentCRM (reads its tables directly; works with FluentCRM active or deactivated).
 *
 * Copies: contacts (name, email, phone, address, WordPress user, created date), lead/customer type,
 * email consent (subscribed, pending, unsubscribed, bounced, complained), companies, tags and lists
 * (as static segments "Tag: …" / "List: …"), custom fields (as your fields), notes and custom events.
 *
 * @package Nodebook
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reading another plugin's tables during a one-off import.

defined( 'ABSPATH' ) || exit;

final class Nodebook_Import_Fluentcrm {

	const BATCH = 100;
	const NAME  = 'FluentCRM';

	public static function label() {
		return self::NAME;
	}

	private static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'fc_' . $name;
	}

	private static function exists( $name ) {
		global $wpdb;
		$t = self::t( $name );
		return $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) );
	}

	public static function available() {
		return self::exists( 'subscribers' );
	}

	/** What there is to import. */
	public static function counts() {
		global $wpdb;
		$out = array(
			'contacts' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::t( 'subscribers' ) ) ),
			'tags'     => self::exists( 'tags' ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::t( 'tags' ) ) ) : 0,
			'lists'    => self::exists( 'lists' ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::t( 'lists' ) ) ) : 0,
			'notes'    => self::exists( 'subscriber_notes' ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::t( 'subscriber_notes' ) ) ) : 0,
			'events'   => self::exists( 'event_tracking' ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::t( 'event_tracking' ) ) ) : 0,
			'fields'   => count( self::field_defs() ),
		);
		return $out;
	}

	/** FluentCRM's custom contact fields (stored as a serialized option in its meta table). */
	private static function field_defs() {
		global $wpdb;
		if ( ! self::exists( 'meta' ) ) {
			return array();
		}
		$raw  = $wpdb->get_var( $wpdb->prepare( "SELECT value FROM %i WHERE object_type = 'option' AND `key` = 'contact_custom_fields' LIMIT 1", self::t( 'meta' ) ) );
		$defs = is_string( $raw ) ? maybe_unserialize( $raw ) : array();
		return is_array( $defs ) ? array_values( array_filter( $defs, 'is_array' ) ) : array();
	}

	/** FluentCRM's status → Nodebook email consent. "Transactional" means no marketing consent. */
	private static function email_status( $status ) {
		$map = array(
			'subscribed'   => 'subscribed',
			'pending'      => 'pending',
			'unsubscribed' => 'unsubscribed',
			'bounced'      => 'bounced',
			'complained'   => 'complained',
			'spammed'      => 'complained',
		);
		return $map[ strtolower( (string) $status ) ] ?? '';
	}

	/**
	 * One step of the import.
	 *
	 * @param array $s State: step, cursor, maps, stats, marks.
	 * @return array
	 */
	public static function step( array $s ) {
		switch ( $s['step'] ) {
			case 'setup':
				return self::setup( $s );
			case 'contacts':
				return self::contacts( $s );
			case 'notes':
				return self::notes( $s );
			case 'events':
				return self::events( $s );
		}
		$s['step'] = 'done';
		return $s;
	}

	/** Tags and lists → static segments, custom fields → your fields, companies. */
	private static function setup( array $s ) {
		global $wpdb;
		$s['segments'] = array();
		foreach ( array( 'tags' => 'FluentCrm\\App\\Models\\Tag', 'lists' => 'FluentCrm\\App\\Models\\Lists' ) as $table => $class ) {
			if ( ! self::exists( $table ) ) {
				continue;
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, title FROM %i', self::t( $table ) ), ARRAY_A ) as $r ) {
				$name = 'tags' === $table
					/* translators: %s: FluentCRM tag name */
					? sprintf( __( 'Tag: %s', 'nodebook' ), $r['title'] )
					/* translators: %s: FluentCRM list name */
					: sprintf( __( 'List: %s', 'nodebook' ), $r['title'] );
				$s['segments'][ $class . '#' . $r['id'] ] = Nodebook_Import::segment( $name );
				++$s['stats']['segments'];
			}
		}
		$types       = array(
			'number'      => 'number',
			'date'        => 'date',
			'date_time'   => 'date',
			'textarea'    => 'textarea',
			'select-one'  => 'select',
			'radio'       => 'select',
			'url'         => 'url',
		);
		$s['fields'] = array();
		foreach ( self::field_defs() as $d ) {
			if ( empty( $d['slug'] ) || empty( $d['label'] ) ) {
				continue;
			}
			$type    = $types[ $d['type'] ?? '' ] ?? 'text';
			$options = array_map( 'strval', (array) ( $d['options'] ?? array() ) );
			// A checkbox with a single option ("Yes") is a yes/no field; with several it is a list of choices (text).
			if ( 'checkbox' === ( $d['type'] ?? '' ) && count( $options ) <= 1 ) {
				$type = 'checkbox';
			}
			$key = Nodebook_Import::field( (string) $d['label'], $type, 'select' === $type ? $options : array() );
			if ( $key ) {
				$s['fields'][ (string) $d['slug'] ] = $key;
				++$s['stats']['fields'];
			}
		}
		$s['companies'] = array();
		if ( self::exists( 'companies' ) ) {
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i LIMIT 5000', self::t( 'companies' ) ), ARRAY_A ) as $co ) {
				if ( '' === trim( (string) $co['name'] ) ) {
					continue;
				}
				$r = Nodebook_Companies::upsert(
					array_filter(
						array(
							'name'     => (string) $co['name'],
							'website'  => (string) $co['website'],
							'domain'   => $co['website'] ? Nodebook_Companies::normalize_domain( (string) $co['website'] ) : '',
							'phone'    => (string) $co['phone'],
							'industry' => (string) $co['industry'],
							'address'  => trim( $co['address_line_1'] . ' ' . $co['address_line_2'] ),
							'city'     => (string) $co['city'],
							'state'    => (string) $co['state'],
							'postcode' => (string) $co['postal_code'],
							'country'  => (string) $co['country'],
						),
						'strlen'
					),
					'fill'
				);
				$s['companies'][ (int) $co['id'] ] = (int) $r['id'];
			}
		}
		$s['step']   = 'contacts';
		$s['cursor'] = 0;
		return $s;
	}

	private static function contacts( array $s ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d', self::t( 'subscribers' ), (int) $s['cursor'], self::BATCH ), ARRAY_A );
		if ( ! $rows ) {
			$s['step']   = 'notes';
			$s['cursor'] = (int) ( $s['marks']['notes'] ?? 0 );
			return $s;
		}
		$ids     = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$in_ids = array_values( $ids );
		$pivots  = array();
		$values  = array();
		if ( self::exists( 'subscriber_pivot' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %d placeholder per ID.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT subscriber_id, object_id, object_type FROM %i WHERE subscriber_id IN (" . Nodebook_Sql::list_of( count( $in_ids ) ) . ")", array_merge( array( self::t( 'subscriber_pivot' ) ), $in_ids ) ), ARRAY_A ) as $p ) {
				$pivots[ (int) $p['subscriber_id'] ][] = $p['object_type'] . '#' . $p['object_id'];
			}
		}
		if ( $s['fields'] && self::exists( 'subscriber_meta' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %d placeholder per ID.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT subscriber_id, `key`, value FROM %i WHERE object_type = 'custom_field' AND subscriber_id IN (" . Nodebook_Sql::list_of( count( $in_ids ) ) . ")", array_merge( array( self::t( 'subscriber_meta' ) ), $in_ids ) ), ARRAY_A ) as $m ) {
				$values[ (int) $m['subscriber_id'] ][ (string) $m['key'] ] = $m['value'];
			}
		}
		foreach ( $rows as $r ) {
			$s['cursor'] = (int) $r['id'];
			++$s['seen'];
			$email = strtolower( (string) $r['email'] );
			if ( ! is_email( $email ) ) {
				++$s['stats']['skipped'];
				continue;
			}
			$data = array(
				'email'      => $email,
				'first_name' => (string) $r['first_name'],
				'last_name'  => (string) $r['last_name'],
				'phone'      => (string) $r['phone'],
				'address'    => trim( $r['address_line_1'] . ' ' . $r['address_line_2'] ),
				'city'       => (string) $r['city'],
				'state'      => (string) $r['state'],
				'postcode'   => (string) $r['postal_code'],
				'country'    => (string) $r['country'],
				'wp_user_id' => (int) $r['user_id'],
				'status'     => 'customer' === $r['contact_type'] ? 'customer' : '',
				'source'     => '' !== (string) $r['source'] ? self::NAME . ' (' . $r['source'] . ')' : self::NAME,
			);
			if ( ! empty( $r['company_id'] ) && ! empty( $s['companies'][ (int) $r['company_id'] ] ) ) {
				$data['company_id'] = $s['companies'][ (int) $r['company_id'] ];
			}
			$data = array_filter(
				$data,
				static function ( $v ) {
					return '' !== $v && 0 !== $v;
				}
			);
			$res = Nodebook_Import::contact( $data, self::NAME, (string) $r['created_at'] );
			if ( ! $res['id'] ) {
				++$s['stats']['skipped'];
				continue;
			}
			++$s['stats'][ $res['created'] ? 'created' : 'updated' ];
			$cid = (int) $res['id'];

			$st = self::email_status( $r['status'] );
			if ( '' !== $st ) {
				Nodebook_Subscription::set(
					$cid,
					$st,
					array(
						/* translators: %s: FluentCRM */
						'source'  => sprintf( __( 'Imported from %s', 'nodebook' ), self::NAME ),
						'at'      => (string) $r['updated_at'],
						'user_id' => get_current_user_id(),
					)
				);
			}
			foreach ( $pivots[ (int) $r['id'] ] ?? array() as $ref ) {
				if ( isset( $s['segments'][ $ref ] ) ) {
					Nodebook_Segments::add_contacts( (int) $s['segments'][ $ref ], array( $cid ) );
				}
			}
			$props = array();
			foreach ( $values[ (int) $r['id'] ] ?? array() as $slug => $v ) {
				if ( ! isset( $s['fields'][ $slug ] ) ) {
					continue;
				}
				$v = maybe_unserialize( $v );
				if ( is_array( $v ) ) {
					$v = implode( ', ', array_map( 'strval', array_filter( $v, 'is_scalar' ) ) );
				}
				if ( '' !== trim( (string) $v ) ) {
					$props[ $s['fields'][ $slug ] ] = (string) $v;
				}
			}
			if ( $props ) {
				Nodebook_Props::set( 'contact', $cid, $props, 'fill' );
			}
		}
		return $s;
	}

	/** FluentCRM subscriber IDs → Nodebook contact IDs, by email. */
	private static function contact_ids( array $subscriber_ids ) {
		global $wpdb;
		$subscriber_ids = array_values( array_unique( array_map( 'intval', $subscriber_ids ) ) );
		if ( ! $subscriber_ids ) {
			return array();
		}
		$in_ids = array_values( $subscriber_ids );
		$out = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %d placeholder per ID.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT s.id, c.id AS cid FROM %i s INNER JOIN %i c ON c.email = s.email WHERE s.id IN (" . Nodebook_Sql::list_of( count( $in_ids ) ) . ")", array_merge( array( self::t( 'subscribers' ), Nodebook_Contacts::table() ), $in_ids ) ), ARRAY_A ) as $r ) {
			$out[ (int) $r['id'] ] = (int) $r['cid'];
		}
		return $out;
	}

	/** Notes, calls and meetings → notes on the timeline (once: later runs continue after the last one). */
	private static function notes( array $s ) {
		global $wpdb;
		if ( ! self::exists( 'subscriber_notes' ) ) {
			$s['step']   = 'events';
			$s['cursor'] = (int) ( $s['marks']['events'] ?? 0 );
			return $s;
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d', self::t( 'subscriber_notes' ), (int) $s['cursor'], self::BATCH ), ARRAY_A );
		if ( ! $rows ) {
			$s['step']   = 'events';
			$s['cursor'] = (int) ( $s['marks']['events'] ?? 0 );
			return $s;
		}
		$map   = self::contact_ids( wp_list_pluck( $rows, 'subscriber_id' ) );
		$kinds = array(
			'call'    => __( 'Call', 'nodebook' ),
			'email'   => __( 'Email', 'nodebook' ),
			'meeting' => __( 'Meeting', 'nodebook' ),
		);
		foreach ( $rows as $r ) {
			$s['cursor']          = (int) $r['id'];
			$s['marks']['notes'] = (int) $r['id'];
			$cid                  = $map[ (int) $r['subscriber_id'] ] ?? 0;
			if ( ! $cid ) {
				continue;
			}
			$body  = trim( wp_strip_all_tags( str_replace( array( '</p>', '<br>', '<br />' ), "\n", (string) $r['description'] ) ) );
			$title = trim( (string) $r['title'] );
			$kind  = $kinds[ strtolower( (string) $r['type'] ) ] ?? '';
			$text  = trim( ( '' !== $title ? $title . "\n" : '' ) . $body );
			if ( '' === $text ) {
				continue;
			}
			Nodebook_Activities::add(
				$cid,
				'note',
				( $kind ? $kind . ': ' : '' ) . wp_trim_words( '' !== $title ? $title : $body, 12, '…' ),
				array(
					'user_id'    => (int) $r['created_by'],
					'created_at' => $r['created_at'] ? gmdate( 'Y-m-d H:i:s', strtotime( (string) $r['created_at'] ) ) : current_time( 'mysql', true ),
					'data'       => array(
						'text'   => $text,
						'import' => 'fluentcrm',
					),
				)
			);
			++$s['stats']['notes'];
		}
		return $s;
	}

	/** Custom events (FluentCRM event tracking) → Nodebook events. */
	private static function events( array $s ) {
		global $wpdb;
		if ( ! self::exists( 'event_tracking' ) ) {
			$s['step'] = 'done';
			return $s;
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d', self::t( 'event_tracking' ), (int) $s['cursor'], self::BATCH ), ARRAY_A );
		if ( ! $rows ) {
			$s['step'] = 'done';
			return $s;
		}
		$map = self::contact_ids( wp_list_pluck( $rows, 'subscriber_id' ) );
		foreach ( $rows as $r ) {
			$s['cursor']           = (int) $r['id'];
			$s['marks']['events'] = (int) $r['id'];
			$cid                   = $map[ (int) $r['subscriber_id'] ] ?? 0;
			if ( ! $cid ) {
				continue;
			}
			$details = (int) $r['counter'] > 1 ? array( __( 'Times', 'nodebook' ) => (string) (int) $r['counter'] ) : array();
			if ( Nodebook_Events::track(
				$cid,
				(string) $r['event_key'],
				array(
					'label' => (string) $r['title'],
					'value' => is_scalar( $r['value'] ) ? (string) $r['value'] : '',
					'at'    => (string) ( $r['updated_at'] ? $r['updated_at'] : $r['created_at'] ),
					'data'  => $details,
				)
			) ) {
				++$s['stats']['events'];
			}
		}
		return $s;
	}
}
