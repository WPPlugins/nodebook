<?php
/**
 * Gatherings screen: the list, one gathering with its roster, the form to plan one,
 * and the card on a contact's page.
 *
 * @package Nodebook
 */

// phpcs:disable WordPress.Security.NonceVerification.Missing -- every handler checks the capability and the nonce first (guard()).

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Gatherings {

	const PAGE = 'nodebook-gatherings';

	public static function boot() {
		add_action( 'nodebook_admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'nodebook_tabs', array( __CLASS__, 'tab' ) );
		add_filter( 'nodebook_notices', array( __CLASS__, 'notices' ) );
		add_action( 'nodebook_contact_cards', array( __CLASS__, 'contact_card' ) );
		foreach ( array( 'save', 'delete', 'add', 'person', 'pay', 'invite', 'deals', 'csv' ) as $a ) {
			add_action( 'admin_post_nodebook_gathering_' . $a, array( __CLASS__, 'do_' . $a ) );
		}
	}

	public static function menu( $cap ) {
		add_submenu_page( 'nodebook', __( 'Gatherings', 'nodebook' ), __( 'Gatherings', 'nodebook' ), $cap, self::PAGE, array( __CLASS__, 'page' ) );
	}

	/** "Gatherings" in the app header, after Board. */
	public static function tab( $tabs ) {
		$out   = array();
		$after = isset( $tabs['nodebook-board'] ) ? 'nodebook-board' : 'nodebook';
		foreach ( $tabs as $slug => $t ) {
			$out[ $slug ] = $t;
			if ( $after === $slug ) {
				$out[ self::PAGE ] = array( __( 'Gatherings', 'nodebook' ), 0 );
			}
		}
		if ( ! isset( $out[ self::PAGE ] ) ) {
			$out[ self::PAGE ] = array( __( 'Gatherings', 'nodebook' ), 0 );
		}
		return $out;
	}

	public static function notices( $map ) {
		return $map + array(
			'gsaved'    => array( 'success', __( 'Gathering saved.', 'nodebook' ) ),
			'gdeleted'  => array( 'success', __( 'Gathering deleted. The deals of its guests are kept.', 'nodebook' ) ),
			'gadded'    => array( 'success', __( 'Added to the roster.', 'nodebook' ) ),
			'gwait'     => array( 'warning', __( 'It is full, so they are on the waitlist. Record a payment to give them a spot anyway.', 'nodebook' ) ),
			'gpaid'     => array( 'success', __( 'Payment recorded.', 'nodebook' ) ),
			'gupdated'  => array( 'success', __( 'Roster updated.', 'nodebook' ) ),
			'ginvited'  => array( 'success', __( 'Past guests added as interested. Time to send them a note!', 'nodebook' ) ),
			'gfail'     => array( 'error', __( 'That did not work. Give the gathering a name, and pick a contact or type an email address.', 'nodebook' ) ),
		);
	}

	private static function guard( $nonce, $cap = '' ) {
		if ( ! current_user_can( $cap ? $cap : Nodebook_Admin::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
		}
		check_admin_referer( $nonce );
	}

	private static function id_from_post( $key = 'id' ) {
		return isset( $_POST[ $key ] ) ? absint( $_POST[ $key ] ) : 0;
	}

	/* ------------------------------------------------------------------ *
	 * Handlers
	 * ------------------------------------------------------------------ */

	public static function do_save() {
		$id = self::id_from_post();
		self::guard( 'nodebook_gathering_save_' . $id, 'manage_options' );
		$in = array();
		foreach ( array( 'title', 'starts_on', 'ends_on', 'location', 'capacity', 'price', 'deposit', 'currency', 'balance_days', 'page_id', 'product_id', 'match_text', 'status', 'notes' ) as $k ) {
			if ( isset( $_POST[ $k ] ) ) {
				$in[ $k ] = 'notes' === $k ? sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ) : sanitize_text_field( wp_unslash( $_POST[ $k ] ) );
			}
		}
		$new = Nodebook_Gatherings::save( $in, $id );
		if ( ! $new ) {
			Nodebook_Admin::redirect( Nodebook_Gatherings::url( $id, $id ? array( 'edit' => 1 ) : array( 'new' => 1 ) ), 'gfail' );
		}
		Nodebook_Node::flush();
		Nodebook_Admin::redirect( Nodebook_Gatherings::url( $new ), 'gsaved' );
	}

	public static function do_delete() {
		$id = self::id_from_post();
		self::guard( 'nodebook_gathering_delete_' . $id, 'manage_options' );
		Nodebook_Gatherings::delete( $id );
		Nodebook_Node::flush();
		Nodebook_Admin::redirect( Nodebook_Gatherings::url(), 'gdeleted' );
	}

	public static function do_add() {
		$id = self::id_from_post();
		self::guard( 'nodebook_gathering_add_' . $id );
		$back = isset( $_POST['back'] ) && 'contact' === sanitize_key( wp_unslash( $_POST['back'] ) );
		$cid  = isset( $_POST['contact_id'] ) ? absint( $_POST['contact_id'] ) : 0;
		if ( $cid ) {
			$cid = Nodebook_Contacts::get( $cid ) && Nodebook_Team::can_see( $cid ) ? $cid : -1;
		} else {
			$cid = Nodebook_Admin_Deals::resolve_contact( isset( $_POST['contact'] ) ? sanitize_text_field( wp_unslash( $_POST['contact'] ) ) : '' );
		}
		$g = Nodebook_Gatherings::get( $id );
		if ( ! $g || $cid <= 0 ) {
			Nodebook_Admin::redirect( $back && $cid > 0 ? Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $cid ) ) : Nodebook_Gatherings::url( $id ) . '#nb-roster', 'gfail' );
		}
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'interested';
		$pid    = Nodebook_Gatherings::add(
			$id,
			$cid,
			array(
				'status' => in_array( $status, array( 'interested', 'reserved', 'waitlist' ), true ) ? $status : 'interested',
				'seats'  => isset( $_POST['seats'] ) ? absint( $_POST['seats'] ) : 1,
				'source' => __( 'Added by hand', 'nodebook' ),
			)
		);
		$p      = $pid ? Nodebook_Gatherings::person( $pid ) : null;
		$notice = $p && 'reserved' === $status && 'waitlist' === $p['status'] ? 'gwait' : ( $pid ? 'gadded' : 'gfail' );
		Nodebook_Admin::redirect( $back ? Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $cid ) ) . '#nb-gatherings' : Nodebook_Gatherings::url( $id ) . '#nb-roster', $notice );
	}

	/** Roster row changes: status, seats, amount owed, attended, remove. */
	public static function do_person() {
		$pid = self::id_from_post( 'pid' );
		self::guard( 'nodebook_gathering_person_' . $pid );
		$p = Nodebook_Gatherings::person( $pid );
		if ( ! $p || ! Nodebook_Team::can_see( (int) $p['contact_id'] ) ) {
			Nodebook_Admin::redirect( Nodebook_Gatherings::url(), 'gfail' );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'remove' === $op ) {
			Nodebook_Gatherings::remove( $pid );
		} else {
			$in = array();
			if ( isset( $_POST['status'] ) ) {
				$in['status'] = sanitize_key( wp_unslash( $_POST['status'] ) );
			}
			if ( isset( $_POST['seats'] ) ) {
				$in['seats'] = absint( $_POST['seats'] );
			}
			if ( isset( $_POST['amount'] ) ) {
				$v = Nodebook_Props::to_number( sanitize_text_field( wp_unslash( $_POST['amount'] ) ) );
				if ( null !== $v ) {
					$in['amount'] = $v;
				}
			}
			if ( 'attended' === $op ) {
				$in['attended'] = ! empty( $_POST['attended'] );
			}
			Nodebook_Gatherings::update( $pid, $in );
		}
		Nodebook_Admin::redirect( Nodebook_Gatherings::url( (int) $p['event_id'] ) . '#nb-p-' . $pid, 'gupdated' );
	}

	public static function do_pay() {
		$pid = self::id_from_post( 'pid' );
		self::guard( 'nodebook_gathering_pay_' . $pid );
		$p      = Nodebook_Gatherings::person( $pid );
		$amount = Nodebook_Props::to_number( isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : '' );
		if ( ! $p || ! Nodebook_Team::can_see( (int) $p['contact_id'] ) || null === $amount || 0.0 === (float) $amount ) {
			Nodebook_Admin::redirect( $p ? Nodebook_Gatherings::url( (int) $p['event_id'] ) . '#nb-roster' : Nodebook_Gatherings::url(), 'gfail' );
		}
		$refund = ! empty( $_POST['refund'] );
		Nodebook_Gatherings::pay( $pid, $refund ? -abs( (float) $amount ) : (float) $amount, isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '' );
		Nodebook_Admin::redirect( Nodebook_Gatherings::url( (int) $p['event_id'] ) . '#nb-p-' . $pid, 'gpaid' );
	}

	public static function do_invite() {
		$id = self::id_from_post();
		self::guard( 'nodebook_gathering_invite_' . $id );
		$g = Nodebook_Gatherings::get( $id );
		if ( ! $g ) {
			Nodebook_Admin::redirect( Nodebook_Gatherings::url(), 'gfail' );
		}
		$ids    = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$alumni = Nodebook_Gatherings::alumni( $g );
		foreach ( $ids as $cid ) {
			if ( isset( $alumni[ $cid ] ) ) {
				Nodebook_Gatherings::add(
					$id,
					$cid,
					array(
						'status' => 'interested',
						'source' => __( 'Invited back', 'nodebook' ),
					)
				);
			}
		}
		Nodebook_Admin::redirect( Nodebook_Gatherings::url( $id ) . '#nb-roster', 'ginvited' );
	}

	public static function do_deals() {
		self::guard( 'nodebook_gathering_deals', 'manage_options' );
		update_option( 'nodebook_mod_gatherings_deals', empty( $_POST['on'] ) ? '0' : '1', false );
		Nodebook_Admin::redirect( Nodebook_Gatherings::url(), 'saved' );
	}

	/** The roster as a CSV file (for the venue, the caterer, name badges). */
	public static function do_csv() {
		$id = self::id_from_post();
		self::guard( 'nodebook_gathering_csv_' . $id );
		$g = Nodebook_Gatherings::get( $id );
		if ( ! $g ) {
			wp_die( esc_html__( 'That gathering does not exist.', 'nodebook' ), 404 );
		}
		$labels = Nodebook_Gatherings::status_labels();
		$rows   = array( array( __( 'First name', 'nodebook' ), __( 'Last name', 'nodebook' ), __( 'Email', 'nodebook' ), __( 'Phone', 'nodebook' ), __( 'Status', 'nodebook' ), __( 'Seats', 'nodebook' ), __( 'Owes', 'nodebook' ), __( 'Paid', 'nodebook' ), __( 'Came', 'nodebook' ) ) );
		foreach ( Nodebook_Gatherings::people( $id ) as $p ) {
			if ( ! Nodebook_Team::can_see( (int) $p['contact_id'] ) ) {
				continue;
			}
			$rows[] = array( $p['first_name'], $p['last_name'], $p['email'], $p['phone'], $labels[ $p['status'] ] ?? $p['status'], (int) $p['seats'], $p['amount'], $p['paid'], (int) $p['attended'] ? __( 'Yes', 'nodebook' ) : '' );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( sanitize_title( $g['title'] ) . '-roster.csv' ) . '"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 mark so spreadsheets read accents.
		foreach ( $rows as $r ) {
			fputcsv( $out, array_map( array( 'Nodebook_CSV', 'cell' ), $r ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming the download.
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Screens
	 * ------------------------------------------------------------------ */

	public static function page() {
		Nodebook_Admin::require_cap();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- navigation only.
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$edit = ! empty( $_GET['edit'] );
		$new  = ! empty( $_GET['new'] );
		// phpcs:enable
		if ( $new || ( $id && $edit ) ) {
			self::form( $id ? Nodebook_Gatherings::get( $id ) : null );
			return;
		}
		if ( $id ) {
			$g = Nodebook_Gatherings::get( $id );
			if ( $g ) {
				self::view( $g );
				return;
			}
		}
		self::index();
	}

	private static function index() {
		$can = current_user_can( 'manage_options' );
		Nodebook_Admin::header( __( 'Gatherings', 'nodebook' ), $can ? array( __( 'New gathering', 'nodebook' ) => Nodebook_Gatherings::url( 0, array( 'new' => 1 ) ) ) : array() );
		$upcoming = Nodebook_Gatherings::all( array( 'when' => 'upcoming' ) );
		$past     = Nodebook_Gatherings::all( array( 'when' => 'past' ) );
		if ( ! $upcoming && ! $past ) {
			echo '<div class="nb-card nb-empty">';
			$said = Nodebook_Admin_Node::says( Nodebook_Node::say( __( 'Planning a retreat, a workshop or a trip? Add it here and I’ll keep an eye on spots, deposits and balances for you 🌿', 'nodebook' ), __( 'Add a retreat, workshop or trip to track its spots, deposits and balances.', 'nodebook' ) ), 'hello' );
			if ( ! $said ) {
				echo '<h2>' . esc_html__( 'Plan your first gathering', 'nodebook' ) . '</h2>';
			}
			echo '<div class="nb-empty__cards">';
			$cards = array(
				array( 'calendar', __( 'Dates, spots and price', 'nodebook' ), __( 'Set how many people fit, the price and the deposit.', 'nodebook' ) ),
				array( 'users', __( 'A roster', 'nodebook' ), __( 'Who is interested, who has a spot, who is waiting.', 'nodebook' ) ),
				array( 'check', __( 'Deposits and balances', 'nodebook' ), __( 'See who paid what, and who still owes before the balance date.', 'nodebook' ) ),
			);
			foreach ( $cards as $c ) {
				echo '<a class="nb-empty__card" href="' . esc_url( $can ? Nodebook_Gatherings::url( 0, array( 'new' => 1 ) ) : '#' ) . '"><span class="nb-empty__icon">' . wp_kses( Nodebook_Icons::svg( $c[0], 18 ), Nodebook_Icons::kses() ) . '</span><strong>' . esc_html( $c[1] ) . '</strong><span>' . esc_html( $c[2] ) . '</span></a>';
			}
			echo '</div></div>';
			self::deals_toggle();
			Nodebook_Admin::footer();
			return;
		}
		if ( $upcoming ) {
			echo '<div class="nb-gcards">';
			foreach ( $upcoming as $g ) {
				self::gcard( $g );
			}
			if ( $can ) {
				echo '<a class="nb-gnew" href="' . esc_url( Nodebook_Gatherings::url( 0, array( 'new' => 1 ) ) ) . '"><span class="nb-tile nb-tile--plus">' . wp_kses( Nodebook_Icons::svg( 'plus', 24 ), Nodebook_Icons::kses() ) . '</span><strong>' . esc_html__( 'Plan the next one', 'nodebook' ) . '</strong><span>' . esc_html__( 'A retreat, workshop or dinner. Guests, payments and reminders in one place.', 'nodebook' ) . '</span></a>';
			}
			echo '</div>';
		} else {
			echo '<div class="nb-card"><p class="nb-muted">' . esc_html__( 'Nothing coming up. Plan the next one!', 'nodebook' ) . '</p></div>';
		}
		if ( $past ) {
			echo '<h2 class="nb-gpast__title">' . esc_html__( 'Past gatherings', 'nodebook' ) . '</h2><div class="nb-card nb-gpast"><ul>';
			foreach ( $past as $g ) {
				$s = Nodebook_Gatherings::stats( $g );
				echo '<li><a href="' . esc_url( Nodebook_Gatherings::url( (int) $g['id'] ) ) . '"><strong>' . esc_html( $g['title'] ) . '</strong></a> <span class="nb-muted">' . esc_html( Nodebook_Gatherings::dates_label( $g ) ) . '</span><span class="nb-gpast__n">' . esc_html(
					sprintf(
						/* translators: 1: guests, 2: came */
						__( '%1$d guests · %2$d came', 'nodebook' ),
						$s['taken'],
						$s['attended']
					)
				) . '</span></li>';
			}
			echo '</ul></div>';
		}
		self::deals_toggle();
		Nodebook_Admin::footer();
	}

	/**
	 * A cover for a gathering card: a simple landscape in one of six palettes, picked from the id so every
	 * gathering keeps its own look. Decorative only.
	 */
	private static function cover( $id ) {
		$pals  = array(
			array( '#1F5E4B', '#2E7D63', '#3B9A78', '#F6D27A' ),
			array( '#3A3F8F', '#5257B5', '#6B71D1', '#F2E9D8' ),
			array( '#0E5A7A', '#1B7FA6', '#4FB3D9', '#FFE8A3' ),
			array( '#8A3B2E', '#B5543F', '#E08A5A', '#FFD9A8' ),
			array( '#4B2E63', '#6E4594', '#9B6CC4', '#F7D6E8' ),
			array( '#6B5B3E', '#8F7A52', '#C2A878', '#FFF3D6' ),
		);
		$k     = absint( $id ) % 6;
		$c     = $pals[ $k ];
		$sun   = 0 === $k % 2 ? '320' : '90';
		$back  = 0 === $k % 3 ? 'M0 110 L60 64 L110 96 L170 40 L230 90 L290 52 L350 86 L400 60 L400 150 L0 150Z' : ( 1 === $k % 3 ? 'M0 112 Q100 82 200 106 T400 94 L400 150 L0 150Z' : 'M0 104 L80 78 L140 98 L210 58 L280 92 L340 70 L400 88 L400 150 L0 150Z' );
		$front = 1 === $k % 3 ? 'M0 132 Q120 112 240 128 T400 120 L400 150 L0 150Z' : 'M0 130 L80 100 L150 124 L220 96 L300 122 L400 98 L400 150 L0 150Z';
		return '<svg class="nb-gcard__art" viewBox="0 0 400 150" preserveAspectRatio="none" aria-hidden="true" focusable="false" style="background:' . esc_attr( $c[0] ) . '"><circle cx="' . esc_attr( $sun ) . '" cy="42" r="16" fill="' . esc_attr( $c[3] ) . '"/><path d="' . esc_attr( $back ) . '" fill="' . esc_attr( $c[1] ) . '"/><path d="' . esc_attr( $front ) . '" fill="' . esc_attr( $c[2] ) . '"/></svg>';
	}

	/** One gathering as a card in the list: cover with the date, title, seats ring, money and who to chase. */
	private static function gcard( array $g ) {
		$s     = Nodebook_Gatherings::stats( $g );
		$phase = Nodebook_Gatherings::phase( $g );
		$start = $g['starts_on'] ? strtotime( $g['starts_on'] . ' 12:00:00' ) : 0;
		$cap   = (int) $g['capacity'];
		$days  = $start ? (int) floor( ( $start - strtotime( wp_date( 'Y-m-d' ) . ' 12:00:00' ) ) / DAY_IN_SECONDS ) : null;
		if ( 'running' === $phase ) {
			$tag = __( 'Happening now', 'nodebook' );
		} elseif ( 'closed' === $g['status'] ) {
			$tag = __( 'Closed', 'nodebook' );
		} elseif ( null !== $days && $days > 0 ) {
			/* translators: %s: number of days */
			$tag = sprintf( _n( 'In %s day', 'In %s days', $days, 'nodebook' ), number_format_i18n( $days ) );
		} else {
			$tag = __( 'Open', 'nodebook' );
		}
		$allowed = array_merge(
			Nodebook_Icons::kses(),
			array(
				'svg'  => array(
					'class'               => true,
					'viewbox'             => true,
					'preserveaspectratio' => true,
					'aria-hidden'         => true,
					'focusable'           => true,
					'style'               => true,
				),
				'path' => array(
					'd'    => true,
					'fill' => true,
				),
				'circle' => array(
					'cx'   => true,
					'cy'   => true,
					'r'    => true,
					'fill' => true,
				),
			)
		);
		echo '<a class="nb-gcard" href="' . esc_url( Nodebook_Gatherings::url( (int) $g['id'] ) ) . '"><span class="nb-gcard__cover">' . wp_kses( self::cover( (int) $g['id'] ), $allowed );
		echo '<span class="nb-gcard__date" aria-hidden="true">' . ( $start ? '<i>' . esc_html( wp_date( 'M', $start ) ) . '</i><b>' . esc_html( wp_date( 'j', $start ) ) . '</b>' : '<i>' . esc_html__( 'TBD', 'nodebook' ) . '</i>' ) . '</span>';
		echo '<span class="nb-gcard__tag' . ( 'running' === $phase ? ' is-live' : '' ) . '">' . esc_html( $tag ) . '</span></span>';
		echo '<span class="nb-gcard__body"><strong class="nb-gcard__title">' . esc_html( $g['title'] ) . '</strong>';
		echo '<span class="nb-gcard__meta">' . esc_html( implode( ' · ', array_filter( array( Nodebook_Gatherings::dates_label( $g ), $g['location'] ) ) ) ) . '</span>';
		echo '<span class="nb-gcard__nums">';
		if ( $cap ) {
			$pct = min( 100, (int) round( 100 * $s['taken'] / $cap ) );
			echo '<span class="nb-ring" style="--p:' . (int) $pct . '" role="img" aria-label="' . esc_attr(
				/* translators: 1: seats taken, 2: capacity */
				sprintf( __( '%1$d of %2$d spots taken', 'nodebook' ), $s['taken'], $cap )
			) . '"><b>' . esc_html( $s['taken'] . '/' . $cap ) . '</b></span>';
		}
		echo '<span class="nb-gcard__pay">';
		self::spots( $g, $s );
		$pay = $s['expected'] > 0 ? min( 100, (int) round( 100 * $s['paid'] / $s['expected'] ) ) : 0;
		echo '<span class="nb-gcard__money">' . esc_html(
			$s['expected'] > 0
				/* translators: 1: paid, 2: expected */
				? sprintf( __( '%1$s paid of %2$s', 'nodebook' ), Nodebook_Admin::money( $s['paid'], $g['currency'] ), Nodebook_Admin::money( $s['expected'], $g['currency'] ) )
				: ( $s['paid'] > 0 ? sprintf( /* translators: %s: money */ __( '%s paid', 'nodebook' ), Nodebook_Admin::money( $s['paid'], $g['currency'] ) ) : __( 'No payments yet', 'nodebook' ) )
		) . '</span>';
		if ( $s['expected'] > 0 ) {
			echo '<span class="nb-gcard__bar"><i style="width:' . (int) $pay . '%"></i></span>';
		}
		echo '</span></span>';
		echo '<span class="nb-gcard__chips">';
		if ( $s['interested'] ) {
			/* translators: %d: people */
			echo '<span class="nb-chip-static">' . esc_html( sprintf( _n( '%d interested', '%d interested', $s['interested'], 'nodebook' ), $s['interested'] ) ) . '</span>';
		}
		if ( $s['waitlist'] ) {
			/* translators: %d: people */
			echo '<span class="nb-chip-static">' . esc_html( sprintf( _n( '%d waiting', '%d waiting', $s['waitlist'], 'nodebook' ), $s['waitlist'] ) ) . '</span>';
		}
		if ( $s['owing'] ) {
			/* translators: %d: people */
			echo '<span class="nb-chip-static nb-chip-static--due">' . esc_html( sprintf( _n( '%d owes', '%d owe', $s['owing'], 'nodebook' ), $s['owing'] ) ) . '</span>';
		}
		echo '</span></span></a>';
	}

	/** Spots bar: "8 of 12 spots taken · 4 left". */
	private static function spots( array $g, array $s ) {
		$cap = (int) $g['capacity'];
		if ( $cap > 0 ) {
			$pct = min( 100, (int) round( $s['taken'] / $cap * 100 ) );
			echo '<span class="nb-spots' . ( 0 === $s['left'] ? ' is-full' : ( $s['left'] <= 2 ? ' is-low' : '' ) ) . '"><span class="nb-spots__bar"><span style="width:' . esc_attr( (string) $pct ) . '%"></span></span><span class="nb-spots__text">' . esc_html(
				0 === $s['left']
					/* translators: %d: capacity */
					? sprintf( __( 'Full · %d spots', 'nodebook' ), $cap )
					/* translators: 1: taken, 2: capacity, 3: left */
					: sprintf( _n( '%1$d of %2$d taken · %3$d spot left', '%1$d of %2$d taken · %3$d spots left', (int) $s['left'], 'nodebook' ), $s['taken'], $cap, (int) $s['left'] )
			) . '</span></span>';
		} else {
			/* translators: %d: people */
			echo '<span class="nb-spots"><span class="nb-spots__text">' . esc_html( sprintf( _n( '%d spot taken', '%d spots taken', $s['taken'], 'nodebook' ), $s['taken'] ) ) . '</span></span>';
		}
	}

	private static function deals_toggle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-card nb-gdeals"><input type="hidden" name="action" value="nodebook_gathering_deals">';
		wp_nonce_field( 'nodebook_gathering_deals' );
		echo '<label class="nb-gdeals__row"><span><strong>' . esc_html__( 'A deal for everyone who joins', 'nodebook' ) . '</strong><span class="nb-muted">' . esc_html__( 'So your pipeline shows them too. A payment moves it to “Deposit paid”, paying in full wins it, cancelling loses it.', 'nodebook' ) . '</span></span><input type="checkbox" class="nb-switch" name="on" value="1" ' . checked( Nodebook_Gatherings::deals_on(), true, false ) . ' onchange="this.form.submit()"></label><noscript><button class="button">' . esc_html__( 'Save', 'nodebook' ) . '</button></noscript></form>';
	}

	/** One gathering: numbers, roster, invite past guests, details. */
	private static function view( array $g ) {
		$id     = (int) $g['id'];
		$people = array_values(
			array_filter(
				Nodebook_Gatherings::people( $id ),
				static function ( $p ) {
					return Nodebook_Team::can_see( (int) $p['contact_id'] );
				}
			)
		);
		$s      = Nodebook_Gatherings::stats( $g, $people );
		$phase  = Nodebook_Gatherings::phase( $g );
		$due    = Nodebook_Gatherings::balance_due( $g );
		$can    = current_user_can( 'manage_options' );
		$sub    = implode( ' · ', array_filter( array( Nodebook_Gatherings::dates_label( $g ), $g['location'] ) ) );
		Nodebook_Admin::header(
			$g['title'],
			array_filter(
				array(
					'← ' . __( 'Gatherings', 'nodebook' ) => Nodebook_Gatherings::url(),
					__( 'Edit', 'nodebook' )            => $can ? Nodebook_Gatherings::url( $id, array( 'edit' => 1 ) ) : '',
				)
			),
			array( 'sub' => $sub )
		);

		echo '<div class="nb-kpis nb-kpis--j nb-gkpis">';
		echo '<div class="nb-kpi"><span>' . esc_html__( 'Spots', 'nodebook' ) . '</span><strong>' . esc_html( (int) $g['capacity'] ? $s['taken'] . ' / ' . (int) $g['capacity'] : (string) $s['taken'] ) . '</strong>';
		self::spots( $g, $s );
		echo '</div>';
		$pct = $s['expected'] > 0 ? min( 100, (int) round( $s['paid'] / $s['expected'] * 100 ) ) : 0;
		echo '<div class="nb-kpi"><span>' . esc_html__( 'Paid', 'nodebook' ) . '</span><strong>' . esc_html( Nodebook_Admin::money( $s['paid'], $g['currency'] ) ) . '</strong><span class="nb-spots"><span class="nb-spots__bar nb-spots__bar--money"><span style="width:' . esc_attr( (string) $pct ) . '%"></span></span><span class="nb-spots__text">' . esc_html(
			$s['expected'] > 0
				/* translators: %s: money */
				? sprintf( __( 'of %s expected', 'nodebook' ), Nodebook_Admin::money( $s['expected'], $g['currency'] ) )
				: __( 'Nothing expected yet', 'nodebook' )
		) . '</span></span></div>';
		echo '<div class="nb-kpi' . ( $s['owing'] && $due && $due < wp_date( 'Y-m-d', time() + 14 * DAY_IN_SECONDS ) ? ' nb-kpi--warn' : '' ) . '"><span>' . esc_html__( 'Balance due', 'nodebook' ) . '</span><strong>' . esc_html( $due ? wp_date( 'j M', strtotime( $due . ' 12:00:00' ) ) : '—' ) . '</strong><span class="nb-muted">' . esc_html(
			$s['owing']
				/* translators: 1: people, 2: money */
				? sprintf( _n( '%1$d person owes %2$s', '%1$d people owe %2$s', $s['owing'], 'nodebook' ), $s['owing'], Nodebook_Admin::money( $s['owed'], $g['currency'] ) )
				: ( $s['taken'] ? __( 'Everyone is paid up', 'nodebook' ) : __( 'No one to collect from yet', 'nodebook' ) )
		) . '</span></div>';
		echo '<div class="nb-kpi"><span>' . esc_html__( 'Interested', 'nodebook' ) . '</span><strong>' . esc_html( (string) $s['interested'] ) . '</strong><span class="nb-muted">' . esc_html(
			/* translators: %d: people */
			sprintf( _n( '%d on the waitlist', '%d on the waitlist', $s['waitlist'], 'nodebook' ), $s['waitlist'] )
		) . '</span></div>';
		echo '</div>';

		echo '<div class="nb-gview"><div class="nb-gview__main">';
		self::roster( $g, $people, $s, $phase );
		if ( 'past' !== $phase ) {
			self::invite_card( $g );
		}
		echo '</div><aside class="nb-gview__side">';
		self::details_card( $g, $due );
		echo '</aside></div>';
		Nodebook_Admin::footer();
	}

	private static function roster( array $g, array $people, array $s, $phase ) {
		$id      = (int) $g['id'];
		$labels  = Nodebook_Gatherings::status_labels();
		$came    = in_array( $phase, array( 'running', 'past' ), true );
		$counts  = array_count_values( wp_list_pluck( $people, 'status' ) );
		$emails  = array();
		foreach ( $people as $p ) {
			if ( 'cancelled' !== $p['status'] && '' !== (string) $p['email'] ) {
				$emails[] = $p['email'];
			}
		}
		echo '<div class="nb-card nb-roster" id="nb-roster"><div class="nb-card__head"><h2>' . esc_html__( 'Roster', 'nodebook' ) . ' <span class="nb-count nb-count--soft">' . esc_html( number_format_i18n( $s['people'] ) ) . '</span></h2><div class="nb-roster__tools">';
		if ( $emails ) {
			echo '<input type="hidden" id="nb-roster-emails" value="' . esc_attr( implode( ', ', $emails ) ) . '"><button type="button" class="button" data-nb-copy="#nb-roster-emails" data-done="' . esc_attr__( 'Copied', 'nodebook' ) . '">' . esc_html__( 'Copy emails', 'nodebook' ) . '</button>';
		}
		if ( $people ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_gathering_csv"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
			wp_nonce_field( 'nodebook_gathering_csv_' . $id );
			echo '<button class="button">' . esc_html__( 'Download CSV', 'nodebook' ) . '</button></form>';
		}
		echo '</div></div>';

		// Add someone.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-roster__add"><input type="hidden" name="action" value="nodebook_gathering_add"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
		wp_nonce_field( 'nodebook_gathering_add_' . $id );
		Nodebook_Admin_Deals::contact_picker( 'contact', 'nb-g-contact', __( 'Add someone', 'nodebook' ), null );
		echo '<div class="nb-roster__addopts"><label for="nb-g-status" class="screen-reader-text">' . esc_html__( 'Status', 'nodebook' ) . '</label><select id="nb-g-status" name="status">';
		foreach ( array( 'interested', 'reserved', 'waitlist' ) as $k ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $labels[ $k ] ) . '</option>';
		}
		echo '</select><label for="nb-g-seats" class="screen-reader-text">' . esc_html__( 'Seats', 'nodebook' ) . '</label><input type="number" id="nb-g-seats" name="seats" value="1" min="1" max="99" class="small-text" title="' . esc_attr__( 'Seats', 'nodebook' ) . '"><button class="button button-primary">' . esc_html__( 'Add', 'nodebook' ) . '</button></div></form>';

		if ( ! $people ) {
			echo '<p class="nb-muted nb-roster__empty">' . esc_html__( 'No one yet. Add people above, or link the gathering’s page or product (Edit) so they arrive on their own.', 'nodebook' ) . '</p></div>';
			return;
		}

		// Filters.
		$owing = 0;
		foreach ( $people as $p ) {
			$owing += 'reserved' === $p['status'] && 'deposit' === Nodebook_Gatherings::payment( $p ) || ( 'reserved' === $p['status'] && 'none' === Nodebook_Gatherings::payment( $p ) ) ? 1 : 0;
		}
		echo '<div class="nb-chips nb-roster__filter" role="group" aria-label="' . esc_attr__( 'Show', 'nodebook' ) . '" data-nb-rfilter>';
		echo '<button type="button" class="nb-fchip is-active" data-f="">' . esc_html__( 'Everyone', 'nodebook' ) . ' <span>' . esc_html( (string) count( $people ) ) . '</span></button>';
		foreach ( $labels as $k => $l ) {
			if ( ! empty( $counts[ $k ] ) ) {
				echo '<button type="button" class="nb-fchip" data-f="' . esc_attr( $k ) . '">' . esc_html( $l ) . ' <span>' . esc_html( (string) $counts[ $k ] ) . '</span></button>';
			}
		}
		if ( $owing ) {
			echo '<button type="button" class="nb-fchip" data-f="owes">' . esc_html__( 'Still owes', 'nodebook' ) . ' <span>' . esc_html( (string) $owing ) . '</span></button>';
		}
		echo '</div>';

		echo '<ul class="nb-rlist">';
		foreach ( $people as $p ) {
			$pid  = (int) $p['id'];
			$pay  = Nodebook_Gatherings::payment( $p );
			$owe  = max( 0, (float) $p['amount'] - (float) $p['paid'] );
			$name = Nodebook_Contacts::display_name( $p );
			$tags = $p['status'] . ( 'reserved' === $p['status'] && in_array( $pay, array( 'none', 'deposit' ), true ) ? ' owes' : '' );
			echo '<li class="nb-rrow is-' . esc_attr( $p['status'] ) . '" id="nb-p-' . esc_attr( (string) $pid ) . '" data-tags="' . esc_attr( $tags ) . '">';
			echo Nodebook_Admin::avatar( $name, 'c' . $p['contact_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- avatar() escapes.
			echo '<div class="nb-rrow__who"><a href="' . esc_url( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => (int) $p['contact_id'] ) ) ) . '"><strong>' . esc_html( $name ) . '</strong></a>';
			echo '<span class="nb-muted">' . esc_html( implode( ' · ', array_filter( array( $p['email'], (int) $p['seats'] > 1 ? sprintf( /* translators: %d: seats */ __( '%d seats', 'nodebook' ), (int) $p['seats'] ) : '', $p['source'] ) ) ) ) . '</span></div>';

			// Status.
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-rrow__status"><input type="hidden" name="action" value="nodebook_gathering_person"><input type="hidden" name="pid" value="' . esc_attr( (string) $pid ) . '"><input type="hidden" name="op" value="status">';
			wp_nonce_field( 'nodebook_gathering_person_' . $pid );
			echo '<label class="screen-reader-text" for="nb-ps-' . esc_attr( (string) $pid ) . '">' . esc_html__( 'Status', 'nodebook' ) . '</label><select id="nb-ps-' . esc_attr( (string) $pid ) . '" name="status" class="nb-status-select is-' . esc_attr( $p['status'] ) . '" data-nb-autosubmit>';
			foreach ( $labels as $k => $l ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $p['status'], $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select><noscript><button class="button">' . esc_html__( 'Save', 'nodebook' ) . '</button></noscript></form>';

			// Money.
			echo '<div class="nb-rrow__money">';
			if ( (float) $p['amount'] > 0 || (float) $p['paid'] > 0 ) {
				$pct = (float) $p['amount'] > 0 ? min( 100, (int) round( (float) $p['paid'] / (float) $p['amount'] * 100 ) ) : 100;
				$pill = array(
					'paid'    => array( 'ok', __( 'Paid', 'nodebook' ) ),
					'deposit' => array( 'due', __( 'Deposit', 'nodebook' ) ),
					'none'    => array( '', __( 'Not paid', 'nodebook' ) ),
					'free'    => array( '', __( 'Free', 'nodebook' ) ),
				)[ $pay ];
				echo '<span class="nb-rrow__paid"><span class="nb-pill' . ( $pill[0] ? ' nb-pill--' . esc_attr( $pill[0] ) : '' ) . '">' . esc_html( $pill[1] ) . '</span> ' . esc_html(
					/* translators: 1: paid, 2: amount */
					sprintf( __( '%1$s of %2$s', 'nodebook' ), Nodebook_Admin::money( (float) $p['paid'], $g['currency'] ), Nodebook_Admin::money( (float) $p['amount'], $g['currency'] ) )
				) . '</span><span class="nb-spots__bar nb-spots__bar--money"><span style="width:' . esc_attr( (string) $pct ) . '%"></span></span>';
			} else {
				echo '<span class="nb-muted">' . esc_html__( 'No price', 'nodebook' ) . '</span>';
			}
			echo '</div>';

			// Actions.
			echo '<div class="nb-rrow__act">';
			if ( 'cancelled' !== $p['status'] && ( $owe > 0.009 || (float) $p['amount'] <= 0 ) ) {
				$suggest = (float) $p['paid'] <= 0 && (float) $g['deposit'] > 0 ? min( $owe, (float) $g['deposit'] * max( 1, (int) $p['seats'] ) ) : $owe;
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-rrow__pay"><input type="hidden" name="action" value="nodebook_gathering_pay"><input type="hidden" name="pid" value="' . esc_attr( (string) $pid ) . '">';
				wp_nonce_field( 'nodebook_gathering_pay_' . $pid );
				echo '<label class="screen-reader-text" for="nb-pa-' . esc_attr( (string) $pid ) . '">' . esc_html__( 'Amount received', 'nodebook' ) . '</label><input type="text" inputmode="decimal" id="nb-pa-' . esc_attr( (string) $pid ) . '" name="amount" value="' . esc_attr( $suggest > 0 ? (string) round( $suggest, 2 ) : '' ) . '" placeholder="' . esc_attr__( 'Amount', 'nodebook' ) . '" size="7"><button class="button">' . esc_html__( 'Record payment', 'nodebook' ) . '</button></form>';
			}
			if ( $came && 'reserved' === $p['status'] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-rrow__came"><input type="hidden" name="action" value="nodebook_gathering_person"><input type="hidden" name="pid" value="' . esc_attr( (string) $pid ) . '"><input type="hidden" name="op" value="attended">';
				wp_nonce_field( 'nodebook_gathering_person_' . $pid );
				echo '<label><input type="checkbox" name="attended" value="1" ' . checked( (int) $p['attended'], 1, false ) . ' data-nb-autosubmit> ' . esc_html__( 'Came', 'nodebook' ) . '</label><noscript><button class="button">' . esc_html__( 'Save', 'nodebook' ) . '</button></noscript></form>';
			}
			echo '<details class="nb-rrow__more"><summary class="nb-icon-btn" title="' . esc_attr__( 'More', 'nodebook' ) . '"><span aria-hidden="true">⋯</span><span class="screen-reader-text">' . esc_html__( 'More', 'nodebook' ) . '</span></summary><div class="nb-rrow__menu">';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_gathering_person"><input type="hidden" name="pid" value="' . esc_attr( (string) $pid ) . '"><input type="hidden" name="op" value="money">';
			wp_nonce_field( 'nodebook_gathering_person_' . $pid );
			echo '<label>' . esc_html__( 'Seats', 'nodebook' ) . ' <input type="number" name="seats" min="1" max="99" value="' . esc_attr( (string) (int) $p['seats'] ) . '" class="small-text"></label><label>' . esc_html__( 'Owes in total', 'nodebook' ) . ' <input type="text" inputmode="decimal" name="amount" value="' . esc_attr( (string) (float) $p['amount'] ) . '" size="8"></label><button class="button">' . esc_html__( 'Save', 'nodebook' ) . '</button></form>';
			if ( (float) $p['paid'] > 0 ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_gathering_pay"><input type="hidden" name="pid" value="' . esc_attr( (string) $pid ) . '"><input type="hidden" name="refund" value="1">';
				wp_nonce_field( 'nodebook_gathering_pay_' . $pid );
				echo '<label>' . esc_html__( 'Refund', 'nodebook' ) . ' <input type="text" inputmode="decimal" name="amount" value="" size="8" placeholder="' . esc_attr( (string) (float) $p['paid'] ) . '"></label><button class="button">' . esc_html__( 'Record refund', 'nodebook' ) . '</button></form>';
			}
			if ( (int) $p['deal_id'] && Nodebook_Deals::get( (int) $p['deal_id'] ) ) {
				echo '<a href="' . esc_url( Nodebook_Admin::url( 'nodebook-deals', array( 'action' => 'view', 'id' => (int) $p['deal_id'] ) ) ) . '">' . esc_html__( 'Open deal', 'nodebook' ) . '</a>';
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_gathering_person"><input type="hidden" name="pid" value="' . esc_attr( (string) $pid ) . '"><input type="hidden" name="op" value="remove">';
			wp_nonce_field( 'nodebook_gathering_person_' . $pid );
			echo '<button class="button-link nb-danger nb-confirm">' . esc_html__( 'Take off the roster', 'nodebook' ) . '</button></form>';
			echo '</div></details></div></li>';
		}
		echo '</ul></div>';
	}

	/** Past guests who are not on this gathering yet. */
	private static function invite_card( array $g ) {
		$alumni = Nodebook_Gatherings::alumni( $g );
		if ( ! $alumni ) {
			return;
		}
		$id = (int) $g['id'];
		echo '<div class="nb-card nb-invite" id="nb-invite"><div class="nb-card__head"><h2>' . esc_html__( 'Invite past guests', 'nodebook' ) . ' <span class="nb-count nb-count--soft">' . esc_html( number_format_i18n( count( $alumni ) ) ) . '</span></h2></div>';
		echo '<p class="nb-muted">' . esc_html__( 'They came to (or booked) an earlier gathering and are not on this one yet. Add them as interested, then send them a note: people who came before are the easiest to welcome back.', 'nodebook' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_gathering_invite"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
		wp_nonce_field( 'nodebook_gathering_invite_' . $id );
		echo '<ul class="nb-invite__list">';
		foreach ( $alumni as $cid => $name ) {
			echo '<li><label><input type="checkbox" name="ids[]" value="' . esc_attr( (string) $cid ) . '" checked> ' . esc_html( $name ) . '</label></li>';
		}
		echo '</ul><button class="button button-primary">' . esc_html__( 'Add as interested', 'nodebook' ) . '</button></form></div>';
	}

	private static function details_card( array $g, $due ) {
		$rows = array(
			__( 'Dates', 'nodebook' )       => Nodebook_Gatherings::dates_label( $g ),
			__( 'Where', 'nodebook' )       => $g['location'],
			__( 'Spots', 'nodebook' )       => (int) $g['capacity'] ? number_format_i18n( (int) $g['capacity'] ) : __( 'No limit', 'nodebook' ),
			__( 'Price', 'nodebook' )       => (float) $g['price'] > 0 ? Nodebook_Admin::money( (float) $g['price'], $g['currency'] ) . ' ' . __( 'per person', 'nodebook' ) : '',
			__( 'Deposit', 'nodebook' )     => (float) $g['deposit'] > 0 ? Nodebook_Admin::money( (float) $g['deposit'], $g['currency'] ) : '',
			__( 'Balance due', 'nodebook' ) => $due ? wp_date( 'j M Y', strtotime( $due . ' 12:00:00' ) ) : '',
			__( 'Sign-ups', 'nodebook' )    => 'closed' === $g['status'] ? __( 'Closed', 'nodebook' ) : __( 'Open', 'nodebook' ),
		);
		echo '<div class="nb-card"><div class="nb-card__head"><h3>' . esc_html__( 'Details', 'nodebook' ) . '</h3>' . ( current_user_can( 'manage_options' ) ? '<a href="' . esc_url( Nodebook_Gatherings::url( (int) $g['id'], array( 'edit' => 1 ) ) ) . '">' . esc_html__( 'Edit', 'nodebook' ) . '</a>' : '' ) . '</div><dl class="nb-dl nb-dl--stack">';
		foreach ( $rows as $k => $v ) {
			if ( '' !== (string) $v ) {
				echo '<dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( (string) $v ) . '</dd>';
			}
		}
		echo '</dl>';
		$links = array();
		if ( (int) $g['page_id'] && get_post( (int) $g['page_id'] ) ) {
			$links[] = '<li>' . esc_html__( 'Forms on', 'nodebook' ) . ' <a href="' . esc_url( (string) get_permalink( (int) $g['page_id'] ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( (int) $g['page_id'] ) ) . '</a> ' . esc_html__( 'add people as interested', 'nodebook' ) . '</li>';
		}
		if ( (int) $g['product_id'] && get_post( (int) $g['product_id'] ) ) {
			$links[] = '<li>' . esc_html__( 'Orders of', 'nodebook' ) . ' <a href="' . esc_url( (string) get_edit_post_link( (int) $g['product_id'] ) ) . '">' . esc_html( get_the_title( (int) $g['product_id'] ) ) . '</a> ' . esc_html__( 'reserve a spot and record the payment', 'nodebook' ) . '</li>';
		}
		if ( '' !== (string) $g['match_text'] ) {
			/* translators: %s: booking name */
			$links[] = '<li>' . esc_html( sprintf( __( 'Bookings named “%s” reserve a spot', 'nodebook' ), $g['match_text'] ) ) . '</li>';
		}
		if ( $links ) {
			echo '<h4>' . esc_html__( 'People arrive from', 'nodebook' ) . '</h4><ul class="nb-glinks">' . wp_kses_post( implode( '', $links ) ) . '</ul>';
		} elseif ( current_user_can( 'manage_options' ) ) {
			echo '<p class="nb-muted">' . esc_html__( 'Tip: link the gathering’s page, product or booking (Edit) and people are added to the roster on their own.', 'nodebook' ) . '</p>';
		}
		if ( '' !== (string) $g['notes'] ) {
			echo '<h4>' . esc_html__( 'Notes', 'nodebook' ) . '</h4><p>' . nl2br( esc_html( $g['notes'] ) ) . '</p>';
		}
		echo '</div>';
	}

	/** Plan or edit a gathering. */
	private static function form( $g ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
		}
		$id = $g ? (int) $g['id'] : 0;
		$g  = $g ? $g : array(
			'title'        => '',
			'starts_on'    => '',
			'ends_on'      => '',
			'location'     => '',
			'capacity'     => '',
			'price'        => '',
			'deposit'      => '',
			'currency'     => Nodebook_Conversions::currency(),
			'balance_days' => 30,
			'page_id'      => 0,
			'product_id'   => 0,
			'match_text'   => '',
			'status'       => 'open',
			'notes'        => '',
		);
		$num = static function ( $v ) {
			return (float) $v > 0 ? (string) ( 0.0 === fmod( (float) $v, 1.0 ) ? (int) $v : (float) $v ) : '';
		};
		Nodebook_Admin::header( $id ? __( 'Edit gathering', 'nodebook' ) : __( 'New gathering', 'nodebook' ), array( '← ' . ( $id ? $g['title'] : __( 'Gatherings', 'nodebook' ) ) => Nodebook_Gatherings::url( $id ) ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-gform"><input type="hidden" name="action" value="nodebook_gathering_save"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
		wp_nonce_field( 'nodebook_gathering_save_' . $id );

		echo '<div class="nb-card"><h2>' . esc_html__( 'What and when', 'nodebook' ) . '</h2><div class="nb-grid">';
		echo '<div class="nb-field nb-field--wide"><label for="nb-g-title">' . esc_html__( 'Name', 'nodebook' ) . '</label><input type="text" id="nb-g-title" name="title" value="' . esc_attr( $g['title'] ) . '" required maxlength="190" placeholder="' . esc_attr__( 'e.g. Spring retreat in Boquete', 'nodebook' ) . '"></div>';
		echo '<div class="nb-field"><label for="nb-g-start">' . esc_html__( 'Starts', 'nodebook' ) . '</label><input type="date" id="nb-g-start" name="starts_on" value="' . esc_attr( (string) $g['starts_on'] ) . '"></div>';
		echo '<div class="nb-field"><label for="nb-g-end">' . esc_html__( 'Ends', 'nodebook' ) . '</label><input type="date" id="nb-g-end" name="ends_on" value="' . esc_attr( (string) $g['ends_on'] ) . '"></div>';
		echo '<div class="nb-field nb-field--wide"><label for="nb-g-loc">' . esc_html__( 'Where', 'nodebook' ) . '</label><input type="text" id="nb-g-loc" name="location" value="' . esc_attr( $g['location'] ) . '" maxlength="190"></div>';
		echo '</div></div>';

		echo '<div class="nb-card"><h2>' . esc_html__( 'Spots and money', 'nodebook' ) . '</h2><div class="nb-grid">';
		echo '<div class="nb-field"><label for="nb-g-cap">' . esc_html__( 'Spots', 'nodebook' ) . '</label><input type="number" id="nb-g-cap" name="capacity" min="0" value="' . esc_attr( (string) ( (int) $g['capacity'] ? (int) $g['capacity'] : '' ) ) . '" placeholder="' . esc_attr__( 'No limit', 'nodebook' ) . '"></div>';
		echo '<div class="nb-field"><label for="nb-g-price">' . esc_html__( 'Price per person', 'nodebook' ) . '</label><input type="text" inputmode="decimal" id="nb-g-price" name="price" value="' . esc_attr( $num( $g['price'] ) ) . '"></div>';
		echo '<div class="nb-field"><label for="nb-g-dep">' . esc_html__( 'Deposit per person', 'nodebook' ) . '</label><input type="text" inputmode="decimal" id="nb-g-dep" name="deposit" value="' . esc_attr( $num( $g['deposit'] ) ) . '"></div>';
		echo '<div class="nb-field"><label for="nb-g-cur">' . esc_html__( 'Currency', 'nodebook' ) . '</label><input type="text" id="nb-g-cur" name="currency" value="' . esc_attr( (string) $g['currency'] ) . '" maxlength="3" size="4" placeholder="USD"></div>';
		echo '<div class="nb-field"><label for="nb-g-bal">' . esc_html__( 'Balance due, days before it starts', 'nodebook' ) . '</label><input type="number" id="nb-g-bal" name="balance_days" min="0" max="365" value="' . esc_attr( (string) (int) $g['balance_days'] ) . '"></div>';
		echo '<div class="nb-field"><label for="nb-g-status">' . esc_html__( 'Sign-ups', 'nodebook' ) . '</label><select id="nb-g-status" name="status"><option value="open"' . selected( $g['status'], 'open', false ) . '>' . esc_html__( 'Open', 'nodebook' ) . '</option><option value="closed"' . selected( $g['status'], 'closed', false ) . '>' . esc_html__( 'Closed', 'nodebook' ) . '</option></select></div>';
		echo '</div></div>';

		echo '<div class="nb-card"><h2>' . esc_html__( 'Where people sign up', 'nodebook' ) . '</h2><p class="nb-muted">' . esc_html__( 'All optional. Link what you use, and people land on the roster by themselves.', 'nodebook' ) . '</p><div class="nb-grid">';
		echo '<div class="nb-field"><label for="nb-g-page">' . esc_html__( 'Its page on your site', 'nodebook' ) . '</label>';
		wp_dropdown_pages(
			array(
				'name'              => 'page_id',
				'id'                => 'nb-g-page',
				'selected'          => (int) $g['page_id'],
				'show_option_none'  => esc_html__( '— None —', 'nodebook' ),
				'option_none_value' => '0',
			)
		);
		echo '<span class="nb-muted">' . esc_html__( 'Someone sends a form from this page: they are added as interested.', 'nodebook' ) . '</span></div>';
		if ( function_exists( 'wc_get_products' ) ) {
			$products = wc_get_products(
				array(
					'limit'   => 300,
					'status'  => array( 'publish', 'private', 'draft' ),
					'orderby' => 'title',
					'order'   => 'ASC',
				)
			);
			echo '<div class="nb-field"><label for="nb-g-product">' . esc_html__( 'WooCommerce product', 'nodebook' ) . '</label><select id="nb-g-product" name="product_id"><option value="0">' . esc_html__( '— None —', 'nodebook' ) . '</option>';
			foreach ( $products as $p ) {
				echo '<option value="' . esc_attr( (string) $p->get_id() ) . '"' . selected( (int) $g['product_id'], $p->get_id(), false ) . '>' . esc_html( $p->get_name() ) . '</option>';
			}
			echo '</select><span class="nb-muted">' . esc_html__( 'A paid order reserves their spot (one per ticket) and records what they paid.', 'nodebook' ) . '</span></div>';
		}
		echo '<div class="nb-field"><label for="nb-g-match">' . esc_html__( 'Name in your booking plugin', 'nodebook' ) . '</label><input type="text" id="nb-g-match" name="match_text" value="' . esc_attr( (string) $g['match_text'] ) . '" maxlength="190"><span class="nb-muted">' . esc_html__( 'Bookings (Amelia events, LatePoint, MotoPress and others) whose name contains this reserve a spot.', 'nodebook' ) . '</span></div>';
		echo '</div></div>';

		echo '<div class="nb-card"><div class="nb-field nb-field--wide"><label for="nb-g-notes">' . esc_html__( 'Notes', 'nodebook' ) . '</label><textarea id="nb-g-notes" name="notes" rows="3">' . esc_textarea( (string) $g['notes'] ) . '</textarea></div></div>';
		echo '<p class="nb-gform__bar"><button class="button button-primary">' . esc_html( $id ? __( 'Save gathering', 'nodebook' ) : __( 'Create gathering', 'nodebook' ) ) . '</button></p></form>';
		if ( $id ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-gform__delete"><input type="hidden" name="action" value="nodebook_gathering_delete"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
			wp_nonce_field( 'nodebook_gathering_delete_' . $id );
			echo '<button class="button-link nb-danger nb-confirm">' . esc_html__( 'Delete this gathering and its roster', 'nodebook' ) . '</button></form>';
		}
		Nodebook_Admin::footer();
	}

	/* ------------------------------------------------------------------ *
	 * Contact page
	 * ------------------------------------------------------------------ */

	/** "Gatherings" on a contact: where they are on, and add them to an upcoming one. */
	public static function contact_card( $c ) {
		$mine     = Nodebook_Gatherings::for_contact( (int) $c['id'] );
		$upcoming = Nodebook_Gatherings::all( array( 'when' => 'upcoming' ) );
		$on       = array_map( 'intval', wp_list_pluck( $mine, 'event_id' ) );
		$open     = array_filter(
			$upcoming,
			static function ( $g ) use ( $on ) {
				return ! in_array( (int) $g['id'], $on, true );
			}
		);
		if ( ! $mine && ! $open ) {
			return;
		}
		$labels = Nodebook_Gatherings::status_labels();
		echo '<div class="nb-card nb-cgather" id="nb-gatherings"><div class="nb-card__head"><h3>' . esc_html__( 'Gatherings', 'nodebook' ) . '</h3></div>';
		if ( $mine ) {
			echo '<ul class="nb-cgather__list">';
			foreach ( $mine as $p ) {
				$pay = Nodebook_Gatherings::payment( $p );
				echo '<li><a href="' . esc_url( Nodebook_Gatherings::url( (int) $p['event_id'] ) . '#nb-p-' . (int) $p['id'] ) . '"><strong>' . esc_html( $p['title'] ) . '</strong></a> <span class="nb-muted">' . esc_html( Nodebook_Gatherings::dates_label( $p ) ) . '</span><span class="nb-cgather__state"><span class="nb-pill' . ( 'reserved' === $p['status'] ? ' nb-pill--ok' : '' ) . '">' . esc_html( $labels[ $p['status'] ] ?? $p['status'] ) . '</span>';
				if ( (float) $p['amount'] > 0 && 'cancelled' !== $p['status'] ) {
					echo ' <span class="nb-muted">' . esc_html(
						'paid' === $pay
							? __( 'paid in full', 'nodebook' )
							/* translators: 1: paid, 2: amount */
							: sprintf( __( '%1$s of %2$s paid', 'nodebook' ), Nodebook_Admin::money( (float) $p['paid'], $p['currency'] ), Nodebook_Admin::money( (float) $p['amount'], $p['currency'] ) )
					) . '</span>';
				}
				if ( (int) $p['attended'] ) {
					echo ' <span class="nb-pill nb-pill--live">' . esc_html__( 'Came', 'nodebook' ) . '</span>';
				}
				echo '</span></li>';
			}
			echo '</ul>';
		}
		if ( $open ) {
			$first = reset( $open );
			$back  = isset( $_SERVER['REQUEST_URI'] ) ? remove_query_arg( 'nb_notice', sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) : '';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-inline-fields nb-cgather__add"><input type="hidden" name="action" value="nodebook_gathering_add"><input type="hidden" name="back" value="contact"><input type="hidden" name="contact_id" value="' . esc_attr( (string) (int) $c['id'] ) . '">';
			// The nonce is per gathering: JS swaps it when another one is picked; without JS the first one is used.
			echo '<label for="nb-cg-pick" class="screen-reader-text">' . esc_html__( 'Gathering', 'nodebook' ) . '</label><select id="nb-cg-pick" name="id" data-nb-gpick>';
			foreach ( $open as $g ) {
				echo '<option value="' . esc_attr( (string) (int) $g['id'] ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'nodebook_gathering_add_' . (int) $g['id'] ) ) . '">' . esc_html( $g['title'] . ( $g['starts_on'] ? ' · ' . Nodebook_Gatherings::dates_label( $g ) : '' ) ) . '</option>';
			}
			echo '</select><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'nodebook_gathering_add_' . (int) $first['id'] ) ) . '" data-nb-gnonce><input type="hidden" name="_wp_http_referer" value="' . esc_attr( $back ) . '">';
			echo '<select name="status" aria-label="' . esc_attr__( 'Status', 'nodebook' ) . '"><option value="interested">' . esc_html( $labels['interested'] ) . '</option><option value="reserved">' . esc_html( $labels['reserved'] ) . '</option></select><button class="button">' . esc_html__( 'Add', 'nodebook' ) . '</button></form>';
		}
		echo '</div>';
	}
}
