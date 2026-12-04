<?php
/**
 * Team basics: @mention a teammate in a note (or a logged call/message) and they get an email and a line under
 * "For you" on Today; give someone a next step and they hear about it the same way.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Mentions {

	const META = 'nodebook_inbox';
	const READ = 'nodebook_inbox_read';
	const KEEP = 40;

	public static function init() {
		add_action( 'nodebook_activity_added', array( __CLASS__, 'on_activity' ), 20, 2 );
		add_action( 'nodebook_task_added', array( __CLASS__, 'on_task' ), 20, 2 );
		add_action( 'admin_post_nodebook_inbox_read', array( __CLASS__, 'mark_read' ) );
	}

	/** Teammates who can be mentioned: user ID => [ handle, name ]. Handle is the user's nicename. */
	public static function people() {
		$out     = array();
		$handles = Nodebook_Team::handles();
		foreach ( Nodebook_Team::users() as $id => $name ) {
			$handle = isset( $handles[ $id ] ) ? (string) $handles[ $id ] : '';
			if ( '' === $handle ) {
				$u      = get_userdata( (int) $id );
				$handle = $u ? (string) $u->user_nicename : '';
			}
			if ( '' !== $handle ) {
				$out[ (int) $id ] = array( $handle, (string) $name );
			}
		}
		return $out;
	}

	/**
	 * Who a text mentions: user IDs. "@sam" matches the handle; a first name works too when only one teammate has it.
	 *
	 * @param string $text Note.
	 */
	public static function find( $text ) {
		if ( false === strpos( (string) $text, '@' ) || ! preg_match_all( '/(?:^|[\s(,;])@([\p{L}\p{N}][\p{L}\p{N}._\-]{0,59})/u', (string) $text, $m ) ) {
			return array();
		}
		$people = self::people();
		$first  = array();
		foreach ( $people as $id => $p ) {
			$fn = strtolower( remove_accents( (string) strtok( $p[1], ' ' ) ) );
			$first[ $fn ][] = $id;
		}
		$ids = array();
		foreach ( $m[1] as $word ) {
			$w = strtolower( remove_accents( rtrim( $word, '.-_' ) ) );
			foreach ( $people as $id => $p ) {
				if ( strtolower( $p[0] ) === $w ) {
					$ids[] = $id;
					continue 2;
				}
			}
			if ( isset( $first[ $w ] ) && 1 === count( $first[ $w ] ) ) {
				$ids[] = $first[ $w ][0];
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * A note or logged contact moment: tell the people it mentions.
	 *
	 * @param int   $id  Activity.
	 * @param array $row Activity row.
	 */
	public static function on_activity( $id, $row ) {
		if ( ! in_array( $row['type'], array( 'note', 'touch' ), true ) || ! (int) $row['contact_id'] || self::quiet() ) {
			return;
		}
		$data = json_decode( (string) $row['data'], true );
		$text = is_array( $data ) ? (string) ( $data['text'] ?? '' ) : '';
		$by   = (int) $row['user_id'];
		foreach ( self::find( $text ) as $uid ) {
			if ( $uid !== $by ) {
				self::notify( $uid, 'mention', (int) $row['contact_id'], $by, $text, (int) $id );
			}
		}
	}

	/**
	 * Someone gave a teammate a next step.
	 *
	 * @param int   $id  Task.
	 * @param array $row Task row.
	 */
	public static function on_task( $id, $row ) {
		$to = (int) $row['assignee_id'];
		$by = (int) $row['created_by'];
		if ( ! $to || ! $by || $to === $by || self::quiet() ) {
			return;
		}
		self::notify( $to, 'task', (int) $row['contact_id'], $by, (string) $row['title'], (int) $id, (string) ( $row['due_at'] ?? '' ) );
	}

	private static function quiet() {
		return class_exists( 'Nodebook_Sample' ) && Nodebook_Sample::$running;
	}

	/**
	 * Add to someone's "For you" and email them.
	 *
	 * @param int    $uid     Who to tell.
	 * @param string $kind    mention|task.
	 * @param int    $contact Contact.
	 * @param int    $by      Who did it.
	 * @param string $text    Note or task title.
	 * @param int    $ref     Activity or task ID.
	 * @param string $due     Task due (GMT).
	 */
	private static function notify( $uid, $kind, $contact, $by, $text, $ref, $due = '' ) {
		$user = get_userdata( (int) $uid );
		if ( ! $user || ! user_can( $user, Nodebook_Admin::cap() ) ) {
			return;
		}
		$items = get_user_meta( (int) $uid, self::META, true );
		$items = is_array( $items ) ? $items : array();
		array_unshift(
			$items,
			array(
				'kind'    => $kind,
				'contact' => (int) $contact,
				'by'      => (int) $by,
				'text'    => mb_substr( (string) $text, 0, 400 ),
				'ref'     => (int) $ref,
				'at'      => time(),
			)
		);
		update_user_meta( (int) $uid, self::META, array_slice( $items, 0, self::KEEP ) );

		/**
		 * Whether to email a teammate about a mention or a next step given to them.
		 *
		 * @param bool    $send Default true.
		 * @param string  $kind mention|task.
		 * @param WP_User $user Who would get it.
		 */
		if ( ! apply_filters( 'nodebook_team_email', true, $kind, $user ) ) {
			return;
		}
		$c    = $contact ? Nodebook_Contacts::get( (int) $contact ) : null;
		$name = $c ? Nodebook_Contacts::display_name( $c ) : '';
		$who  = Nodebook_Team::name( (int) $by );
		$who  = '' !== $who ? $who : __( 'Someone', 'nodebook' );
		$url  = $contact ? Nodebook_Admin::url(
			'nodebook',
			array(
				'action' => 'view',
				'id'     => (int) $contact,
			)
		) : Nodebook_Admin::url( 'nodebook-today' );
		if ( 'task' === $kind ) {
			/* translators: 1: teammate, 2: contact name */
			$subject = $name ? sprintf( __( '%1$s gave you a next step: %2$s', 'nodebook' ), $who, $name ) : sprintf( __( '%1$s gave you a next step', 'nodebook' ), $who );
			$line    = $text . ( '' !== $due ? ' · ' . Nodebook_Tasks::due_label( $due ) : '' );
		} else {
			/* translators: 1: teammate, 2: contact name */
			$subject = $name ? sprintf( __( '%1$s mentioned you on %2$s', 'nodebook' ), $who, $name ) : sprintf( __( '%1$s mentioned you', 'nodebook' ), $who );
			$line    = $text;
		}
		$html = '<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.55;color:#1c1c1e">'
			. '<p style="margin:0 0 6px;color:#6e6e73">' . esc_html( $subject ) . '</p>'
			. '<blockquote style="margin:0 0 18px;padding:10px 14px;border-left:3px solid #0071e3;background:#f5f5f7;border-radius:6px">' . nl2br( esc_html( $line ) ) . '</blockquote>'
			. '<p><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:9px 16px;border-radius:999px;background:#0071e3;color:#fff;text-decoration:none">' . esc_html( $name ? __( 'Open in Nodebook', 'nodebook' ) : __( 'Open Today', 'nodebook' ) ) . '</a></p></div>';
		wp_mail( $user->user_email, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/** Unread items for a user, newest first. */
	public static function unread( $uid = 0 ) {
		$uid   = $uid ? (int) $uid : get_current_user_id();
		$items = get_user_meta( $uid, self::META, true );
		$read  = (int) get_user_meta( $uid, self::READ, true );
		return array_values(
			array_filter(
				is_array( $items ) ? $items : array(),
				static function ( $i ) use ( $read ) {
					return (int) $i['at'] > $read;
				}
			)
		);
	}

	/** Today: "For you", when there is something unread. */
	public static function card() {
		$items = self::unread();
		if ( ! $items ) {
			return;
		}
		echo '<section class="nb-card nb-foryou" id="nb-foryou"><div class="nb-foryou__head"><h2>' . esc_html__( 'For you', 'nodebook' ) . ' <span class="nb-pill">' . esc_html( number_format_i18n( count( $items ) ) ) . '</span></h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_inbox_read">';
		wp_nonce_field( 'nodebook_inbox_read' );
		echo '<button class="button button-small">' . esc_html__( 'Mark as read', 'nodebook' ) . '</button></form></div><ul class="nb-foryou__list">';
		foreach ( array_slice( $items, 0, 10 ) as $i ) {
			$c    = $i['contact'] ? Nodebook_Contacts::get( (int) $i['contact'] ) : null;
			$name = $c ? Nodebook_Contacts::display_name( $c ) : '';
			$who  = Nodebook_Team::name( (int) $i['by'] );
			/* translators: 1: teammate, 2: contact */
			$head = 'task' === $i['kind'] ? sprintf( __( '%1$s gave you a next step on %2$s', 'nodebook' ), $who, $name ) : sprintf( __( '%1$s mentioned you on %2$s', 'nodebook' ), $who, $name );
			$url  = $c ? Nodebook_Admin::url(
				'nodebook',
				array(
					'action' => 'view',
					'id'     => (int) $c['id'],
				)
			) : '';
			echo '<li class="nb-foryou__item">' . Nodebook_Admin::avatar( $who, 'u' . (int) $i['by'], 'sm' ) . '<div><a href="' . esc_url( $url ) . '"><strong>' . esc_html( $head ) . '</strong></a><span class="nb-foryou__text">' . esc_html( wp_trim_words( (string) $i['text'], 30, '…' ) ) . '</span><span class="nb-muted nb-foryou__when">' . esc_html( human_time_diff( (int) $i['at'] ) ) . '</span></div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- avatar() escapes.
		}
		echo '</ul></section>';
	}

	public static function mark_read() {
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_inbox_read' );
		update_user_meta( get_current_user_id(), self::READ, time() );
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-today' ) );
	}
}
