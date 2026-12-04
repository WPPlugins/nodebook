<?php
/**
 * Weekly "how are we doing" email: new contacts by source, enquiries, orders and revenue,
 * pipeline movement and what is waiting. Sent with wp_mail(), so it uses whatever mail
 * setup (SMTP plugin, host mailer) the site already has.
 *
 * @package Nodebook
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables owned by this plugin.

defined( 'ABSPATH' ) || exit;

final class Nodebook_Weekly {

	const LAST = 'nodebook_last_weekly';

	/** Called by the daily cron: sends on the chosen weekday, once per week. */
	public static function maybe_send() {
		if ( ! Nodebook_Settings::get( 'weekly' ) ) {
			return false;
		}
		$today = (int) wp_date( 'w' );
		if ( (int) Nodebook_Settings::get( 'weekly_day' ) !== $today ) {
			return false;
		}
		$last = (int) get_option( self::LAST, 0 );
		if ( $last && time() - $last < 6 * DAY_IN_SECONDS ) {
			return false;
		}
		update_option( self::LAST, time(), false );
		return self::send();
	}

	public static function recipients() {
		$to = trim( (string) Nodebook_Settings::get( 'weekly_email' ) );
		return '' !== $to ? $to : Nodebook_Alerts::recipients();
	}

	/** Send now (also the "Send a test" button). Quiet weeks send nothing unless forced. */
	public static function send( $force = false ) {
		$data = self::build( time() );
		if ( ! $data['any'] && ! $force ) {
			return false;
		}
		$mail = self::render( $data );
		return wp_mail( self::recipients(), $mail['subject'], $mail['html'], array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Numbers for the 7 days before $now, with the 7 days before that for comparison.
	 *
	 * @return array
	 */
	public static function build( $now ) {
		global $wpdb;
		$ct    = Nodebook_Contacts::table();
		$a     = Nodebook_Activities::table();
		$since = gmdate( 'Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS );
		$prev  = gmdate( 'Y-m-d H:i:s', $now - 14 * DAY_IN_SECONDS );
		$end   = gmdate( 'Y-m-d H:i:s', $now + 1 ); // Include this very second.

		$count_new  = static function ( $from, $to ) use ( $wpdb, $ct ) {
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s', $ct, $from, $to ) );
		};
		$count_type = static function ( $types, $from, $to ) use ( $wpdb, $a ) {
			$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is a list of %s placeholders.
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i USE INDEX (type_created) WHERE type IN ($in) AND created_at >= %s AND created_at < %s AND contact_id > 0", array_merge( array( $a ), $types, array( $from, $to ) ) ) );
		};
		$revenue    = static function ( $from, $to ) use ( $wpdb, $a ) {
			$rows = $wpdb->get_col( $wpdb->prepare( "SELECT data FROM %i USE INDEX (type_created) WHERE type IN ('order','booking') AND created_at >= %s AND created_at < %s LIMIT 5000", $a, $from, $to ) );
			$sum  = 0.0;
			$main = Nodebook_Conversions::currency();
			foreach ( (array) $rows as $json ) {
				$d   = json_decode( (string) $json, true );
				$cur = is_array( $d ) ? strtoupper( (string) ( $d['currency'] ?? '' ) ) : '';
				// Only amounts in the main currency are added up (no conversion is guessed).
				if ( '' !== $main && '' !== $cur && $cur !== $main ) {
					continue;
				}
				if ( is_array( $d ) && isset( $d['value'] ) && ! in_array( $d['status'] ?? '', array( 'cancelled', 'refunded', 'failed' ), true ) ) {
					$sum += (float) $d['value'];
				}
			}
			return $sum;
		};

		$sources = $wpdb->get_results( $wpdb->prepare( 'SELECT first_source, first_medium, COUNT(*) AS n FROM %i WHERE created_at >= %s AND created_at < %s GROUP BY first_source, first_medium ORDER BY n DESC LIMIT 6', $ct, $since, $end ), ARRAY_A );
		$pages   = $wpdb->get_results( $wpdb->prepare( "SELECT title, COUNT(*) AS n, COUNT(DISTINCT contact_id) AS people FROM %i USE INDEX (type_created) WHERE type = 'pageview' AND created_at >= %s AND created_at < %s AND contact_id > 0 GROUP BY title ORDER BY people DESC, n DESC LIMIT 5", $a, $since, $end ), ARRAY_A );
		$won     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status_at >= %s AND status_at < %s AND status = 'customer'", $ct, $since, $end ) );
		$pipe    = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', $ct ), ARRAY_A ) as $r ) {
			$pipe[ $r['status'] ] = (int) $r['n'];
		}

		$data = array(
			'since'    => $since,
			'new'      => array( $count_new( $since, $end ), $count_new( $prev, $since ) ),
			'forms'    => array( $count_type( array( 'form' ), $since, $end ), $count_type( array( 'form' ), $prev, $since ) ),
			'orders'   => array( $count_type( array( 'order', 'booking' ), $since, $end ), $count_type( array( 'order', 'booking' ), $prev, $since ) ),
			'revenue'  => array( $revenue( $since, $end ), $revenue( $prev, $since ) ),
			'moves'    => $count_type( array( 'status' ), $since, $end ),
			'touches'  => $count_type( array( 'touch', 'followup' ), $since, $end ),
			'won'      => $won,
			'sources'  => (array) $sources,
			'pages'    => (array) $pages,
			'pipeline' => $pipe,
			'due'      => Nodebook_Followup::count_due(),
			'deals'    => Nodebook_Deals::won_since( $since, $end ),
		);
		// Deals added this week and the value still open.
		$data['deals_new']  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s', Nodebook_Deals::table(), $since, $end ) );
		$open               = Nodebook_Deals::open_value();
		$data['deals_open'] = $open;
		if ( ! Nodebook_Deals::on() ) {
			$data['deals']      = array( 0, 0, 0 );
			$data['deals_new']  = 0;
			$data['deals_open'] = 0;
		}
		$data['any']        = $data['new'][0] || $data['forms'][0] || $data['orders'][0] || $data['moves'] || $data['touches'] || $data['pages'] || $data['deals'][0] || $data['deals_new'];
		/**
		 * The weekly summary's numbers. Modules can add their own keys and show them with nodebook_weekly_sections.
		 *
		 * @param array $data Numbers for the week.
		 * @param int   $now  Timestamp the week ends at.
		 */
		return (array) apply_filters( 'nodebook_weekly_data', $data, $now );
	}

	/** "+3 vs last week" / "same as last week". */
	private static function delta( $now, $before, $money = false ) {
		$diff = $now - $before;
		if ( abs( $diff ) < 0.005 ) {
			return __( 'same as last week', 'nodebook' );
		}
		$num = $money ? Nodebook_Report::money( abs( $diff ) ) : number_format_i18n( abs( $diff ) );
		/* translators: 1: + or −, 2: difference */
		return sprintf( __( '%1$s%2$s vs last week', 'nodebook' ), $diff > 0 ? '+' : '−', $num );
	}

	/**
	 * @return array{subject:string,html:string}
	 */
	public static function render( array $d ) {
		$site  = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		$range = wp_date( 'j M', strtotime( $d['since'] . ' UTC' ) ) . ' – ' . wp_date( 'j M' );
		$kpis  = array(
			array( __( 'New contacts', 'nodebook' ), number_format_i18n( $d['new'][0] ), self::delta( $d['new'][0], $d['new'][1] ) ),
			array( __( 'Form submissions', 'nodebook' ), number_format_i18n( $d['forms'][0] ), self::delta( $d['forms'][0], $d['forms'][1] ) ),
		);
		if ( $d['orders'][0] || $d['orders'][1] || Nodebook_Woocommerce::active() ) {
			$kpis[] = array( __( 'Orders and bookings', 'nodebook' ), number_format_i18n( $d['orders'][0] ), self::delta( $d['orders'][0], $d['orders'][1] ) );
			$kpis[] = array( __( 'Revenue', 'nodebook' ), Nodebook_Report::money( $d['revenue'][0] ), self::delta( $d['revenue'][0], $d['revenue'][1], true ) );
		}

		$html  = '<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;color:#17212b;max-width:600px">';
		$html .= '<h2 style="font-size:20px;margin:0 0 2px">' . esc_html__( 'Your week in Nodebook', 'nodebook' ) . '</h2><p style="color:#646970;margin:0 0 16px">' . esc_html( $site . ' · ' . $range ) . '</p>';
		$html .= '<table cellpadding="0" cellspacing="0" style="border-collapse:separate;border-spacing:0 8px;width:100%">';
		foreach ( $kpis as $k ) {
			$html .= '<tr><td style="padding:10px 14px;background:#f6f7f7;border-radius:12px 0 0 12px;color:#646970">' . esc_html( $k[0] ) . '</td><td style="padding:10px 14px;background:#f6f7f7;font-size:18px;font-weight:600">' . esc_html( $k[1] ) . '</td><td style="padding:10px 14px;background:#f6f7f7;border-radius:0 12px 12px 0;color:#646970;font-size:12px">' . esc_html( $k[2] ) . '</td></tr>';
		}
		$html .= '</table>';

		if ( $d['sources'] && $d['new'][0] ) {
			$html .= '<h3 style="font-size:14px;margin:20px 0 6px">' . esc_html__( 'Where new contacts came from', 'nodebook' ) . '</h3><ul style="margin:0;padding-left:18px">';
			foreach ( $d['sources'] as $s ) {
				$html .= '<li>' . esc_html( Nodebook_Attribution::label( $s['first_source'], $s['first_medium'] ) ) . ' — ' . esc_html( number_format_i18n( (int) $s['n'] ) ) . '</li>';
			}
			$html .= '</ul>';
		}

		$moves = array();
		if ( $d['won'] ) {
			/* translators: %d: number of contacts */
			$moves[] = sprintf( _n( '%d became a customer', '%d became customers', $d['won'], 'nodebook' ), $d['won'] );
		}
		if ( ! empty( $d['deals'][0] ) ) {
			$moves[] = sprintf(
				/* translators: 1: number of deals, 2: money */
				_n( '%1$d deal won (%2$s)', '%1$d deals won (%2$s)', $d['deals'][0], 'nodebook' ),
				$d['deals'][0],
				Nodebook_Report::money( $d['deals'][1] )
			) . ( ! empty( $d['deals'][2] ) ? ' · ' . sprintf(
				/* translators: %s: money */
				__( '%s of it paid through orders or bookings above', 'nodebook' ),
				Nodebook_Report::money( $d['deals'][2] )
			) : '' );
		}
		if ( ! empty( $d['deals_new'] ) ) {
			/* translators: %d: number of deals */
			$moves[] = sprintf( _n( '%d new deal', '%d new deals', $d['deals_new'], 'nodebook' ), $d['deals_new'] ) . ( ! empty( $d['deals_open'] ) ? ' · ' . sprintf(
				/* translators: %s: money */
				__( '%s open in the pipeline', 'nodebook' ),
				Nodebook_Report::money( $d['deals_open'] )
			) : '' );
		}
		if ( $d['moves'] ) {
			/* translators: %d: number of status changes */
			$moves[] = sprintf( _n( '%d status change on the Board', '%d status changes on the Board', $d['moves'], 'nodebook' ), $d['moves'] );
		}
		if ( $d['touches'] ) {
			/* translators: %d: number of follow-ups */
			$moves[] = sprintf( _n( '%d follow-up logged', '%d follow-ups logged', $d['touches'], 'nodebook' ), $d['touches'] );
		}
		if ( $moves ) {
			$html .= '<h3 style="font-size:14px;margin:20px 0 6px">' . esc_html__( 'Pipeline', 'nodebook' ) . '</h3><p style="margin:0">' . esc_html( implode( ' · ', $moves ) ) . '</p>';
		}
		$parts = array();
		foreach ( Nodebook_Fields::statuses() as $slug => $label ) {
			if ( ! empty( $d['pipeline'][ $slug ] ) ) {
				$parts[] = $label . ' ' . number_format_i18n( $d['pipeline'][ $slug ] );
			}
		}
		if ( $parts ) {
			$html .= '<p style="margin:6px 0 0;color:#646970">' . esc_html__( 'Now:', 'nodebook' ) . ' ' . esc_html( implode( ' · ', $parts ) ) . '</p>';
		}

		if ( $d['pages'] ) {
			$html .= '<h3 style="font-size:14px;margin:20px 0 6px">' . esc_html__( 'What known contacts looked at most', 'nodebook' ) . '</h3><ul style="margin:0;padding-left:18px">';
			foreach ( $d['pages'] as $p ) {
				$html .= '<li>' . esc_html( wp_strip_all_tags( (string) $p['title'] ) ) . ' — ' . esc_html(
					sprintf(
						/* translators: %d: number of people */
						_n( '%d person', '%d people', (int) $p['people'], 'nodebook' ),
						(int) $p['people']
					)
				) . '</li>';
			}
			$html .= '</ul>';
		}

		/**
		 * Extra HTML sections in the weekly summary email, above the buttons. Use inline styles (it is an email).
		 *
		 * @param string $html Extra HTML (empty by default).
		 * @param array  $d    The week's numbers (see nodebook_weekly_data).
		 */
		$html .= wp_kses_post( (string) apply_filters( 'nodebook_weekly_sections', '', $d ) );
		$html .= '<p style="margin:24px 0 0"><a href="' . esc_url( admin_url( 'admin.php?page=nodebook' ) ) . '" style="display:inline-block;padding:10px 16px;border-radius:10px;background:#0f7f81;color:#fff;text-decoration:none;font-weight:600">' . esc_html(
			$d['due']
				/* translators: %d: number of contacts to follow up */
				? sprintf( _n( 'Follow up with %d person', 'Follow up with %d people', $d['due'], 'nodebook' ), $d['due'] )
				: __( 'Open Nodebook', 'nodebook' )
		) . '</a> &nbsp; <a href="' . esc_url( admin_url( 'admin.php?page=nodebook-journeys' ) ) . '" style="color:#0f7f81">' . esc_html__( 'Full report', 'nodebook' ) . '</a></p>';
		$html .= '<p style="color:#8c8f94;font-size:12px;margin-top:24px">' . esc_html__( 'Sent by Nodebook every week. Change the day or recipients under Nodebook → Settings → Signals.', 'nodebook' ) . '</p></div>';

		$subject = sprintf(
			/* translators: 1: site name, 2: new contacts, 3: what changed vs last week */
			__( '[%1$s] Your week: %2$s new contacts (%3$s)', 'nodebook' ),
			$site,
			number_format_i18n( $d['new'][0] ),
			self::delta( $d['new'][0], $d['new'][1] )
		);
		return array(
			'subject' => $subject,
			'html'    => $html,
		);
	}
}
