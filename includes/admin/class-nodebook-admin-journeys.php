<?php
/**
 * Journeys: where contacts come from, what they read before they buy, what is in demand.
 * Every number leads somewhere: tiles and sources open the contacts behind them, pages and products
 * unfold to show who read or looked at them.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Journeys {

	public static function page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- report filter only.
		$days  = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 90;
		$days  = in_array( $days, array( 7, 30, 90, 365, 0 ), true ) ? $days : 90;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- refresh is idempotent; the nonce is checked below.
		$fresh = isset( $_GET['refresh'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'nodebook_refresh_report' );
		$data  = Nodebook_Report::cached( $days, $fresh );
		$t     = $data['totals'];
		$src   = $data['sources'];
		$camp  = $data['campaign'];
		$pages = $data['pages'];
		$ttc   = $data['ttc'];
		$woo   = Nodebook_Woocommerce::active();
		$names = self::names( $pages['rows'], (array) $data['demand'] );

		Nodebook_Admin::header( __( 'Journeys', 'nodebook' ), array(), array( 'sub' => __( 'Where your contacts come from, what they read before they buy, and what they are looking at. Click anything to see the people behind it.', 'nodebook' ) ) );

		echo '<div class="nb-jbar"><nav class="nb-range nb-seg" aria-label="' . esc_attr__( 'Period', 'nodebook' ) . '">';
		foreach ( array( 7 => __( '7 days', 'nodebook' ), 30 => __( '30 days', 'nodebook' ), 90 => __( '90 days', 'nodebook' ), 365 => __( '12 months', 'nodebook' ), 0 => __( 'All time', 'nodebook' ) ) as $d => $label ) {
			echo '<a href="' . esc_url( Nodebook_Admin::url( 'nodebook-journeys', array( 'days' => $d ) ) ) . '"' . ( $d === $days ? ' class="is-active" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav><p class="nb-muted nb-report-meta">' . esc_html(
			/* translators: %s: time ago */
			sprintf( __( 'Updated %s ago', 'nodebook' ), human_time_diff( $data['built'], time() ) )
		) . ' · <a href="' . esc_url( wp_nonce_url( Nodebook_Admin::url( 'nodebook-journeys', array( 'days' => $days, 'refresh' => 1 ) ), 'nodebook_refresh_report' ) ) . '">' . esc_html__( 'Refresh', 'nodebook' ) . '</a>';
		if ( ! empty( $data['capped'] ) ) {
			echo ' · ' . esc_html__( 'Pages and interests cover the last 12 months.', 'nodebook' );
		}
		if ( ! empty( $pages['sampled'] ) ) {
			echo ' · ' . esc_html__( 'Busy site: based on your most recent 30,000 page views.', 'nodebook' );
		}
		echo '</p></div>';

		self::insight( $src, $pages['rows'], (array) $data['demand'] );

		// Headline tiles: the first four open the contacts behind them.
		$link = static function ( $kind ) use ( $days ) {
			return Nodebook_Admin::url( 'nodebook', array( 'from' => $kind . ':' . $days ) );
		};
		$kpis = array(
			array( number_format_i18n( $t['leads'] ), __( 'New contacts', 'nodebook' ), $link( 'new' ), 'user-plus' ),
			array( number_format_i18n( $t['customers'] ), __( 'Became customers', 'nodebook' ), $link( 'buyers' ), 'check' ),
			array( number_format_i18n( $t['returning'] ), __( 'Came back to your site', 'nodebook' ), $link( 'back' ), 'eye' ),
		);
		if ( $woo ) {
			$kpis[] = array( Nodebook_Report::money( $t['revenue'] ), __( 'Revenue from new contacts', 'nodebook' ), add_query_arg( array( 'orderby' => 'total_spent', 'order' => 'desc' ), $link( 'buyers' ) ), 'activity' );
		}
		$measured = (int) ( $ttc['measured'] ?? 0 );
		$kpis[]   = array(
			null === $ttc['days'] ? '—' : self::days( (float) $ttc['days'] ),
			__( 'From first visit to converting', 'nodebook' ),
			'',
			'clock',
			$measured
				/* translators: %s: number of contacts */
				? sprintf( _n( 'Median of %s contact', 'Median of %s contacts', $measured, 'nodebook' ), number_format_i18n( $measured ) )
				: __( 'Appears once tracked visitors convert', 'nodebook' ),
		);
		echo '<div class="nb-kpis nb-kpis--j">';
		foreach ( $kpis as $k ) {
			$inner = '<span class="nb-kpi__icon" aria-hidden="true">' . wp_kses( Nodebook_Icons::svg( $k[3], 16 ), Nodebook_Icons::kses() ) . '</span><strong>' . esc_html( $k[0] ) . '</strong><span>' . esc_html( $k[1] ) . '</span>' . ( ! empty( $k[4] ) ? '<small>' . esc_html( $k[4] ) . '</small>' : '' );
			if ( $k[2] ) {
				echo '<a class="nb-kpi nb-kpi--link" href="' . esc_url( $k[2] ) . '">' . $inner . '<span class="nb-kpi__go" aria-hidden="true">→</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			} else {
				echo '<div class="nb-kpi">' . $inner . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			}
		}
		echo '</div>';

		self::chart( $days );

		echo '<div class="nb-columns nb-columns--wide nb-journeys">';

		// Sources: each row opens those contacts.
		$cols = $woo ? array( __( 'Contacts', 'nodebook' ), __( 'Bought', 'nodebook' ), __( 'Revenue', 'nodebook' ) ) : array( __( 'Contacts', 'nodebook' ), __( 'Bought', 'nodebook' ) );
		echo '<section class="nb-card nb-jcard nb-jcard--' . ( $woo ? 'src3' : 'src2' ) . '"><div class="nb-card__head"><h2>' . esc_html__( 'Where contacts came from', 'nodebook' ) . '</h2><span class="nb-muted">' . esc_html__( 'First touch', 'nodebook' ) . '</span></div>';
		if ( ! $src ) {
			echo '<p class="nb-muted">' . esc_html__( 'No contacts in this period yet.', 'nodebook' ) . '</p>';
		} else {
			$max = max( 1, max( wp_list_pluck( $src, 'leads' ) ) );
			self::head( $cols );
			echo '<ul class="nb-jlist">';
			foreach ( $src as $r ) {
				$url = Nodebook_Admin::url( 'nodebook', array( 'from' => 'source:' . $days . ':' . $r['source'] . '|' . $r['medium'] ) );
				echo '<li><a class="nb-jrow" href="' . esc_url( $url ) . '"><span class="nb-jrow__main"><span class="nb-jrow__name">' . esc_html( Nodebook_Attribution::label( $r['source'], $r['medium'] ) ) . '</span>' . self::bar( $r['leads'], $max ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bar() escapes.
				echo '<span class="nb-jrow__stats"><span class="nb-jc"><strong>' . esc_html( number_format_i18n( $r['leads'] ) ) . '</strong></span><span class="nb-jc"><strong>' . esc_html( number_format_i18n( $r['customers'] ) ) . '</strong> <em class="nb-pill' . ( $r['rate'] >= 20 ? ' is-good' : '' ) . '">' . esc_html( number_format_i18n( $r['rate'], $r['rate'] < 10 && $r['rate'] > 0 ? 1 : 0 ) . '%' ) . '</em></span>' . ( $woo ? '<span class="nb-jc nb-jrow__money">' . esc_html( Nodebook_Report::money( $r['revenue'] ) ) . '</span>' : '' ) . '</span><span class="nb-jrow__go" aria-hidden="true">→</span></a></li>';
			}
			echo '</ul>';
		}
		echo '</section>';

		// Pages read before converting: unfold to see who.
		echo '<section class="nb-card nb-jcard nb-jcard--pages"><div class="nb-card__head"><h2>' . esc_html__( 'Read before they converted', 'nodebook' ) . '</h2><span class="nb-muted">' . esc_html(
			/* translators: %s: number of contacts */
			sprintf( _n( '%s conversion', '%s conversions', $pages['conversions'], 'nodebook' ), number_format_i18n( $pages['conversions'] ) )
		) . '</span></div>';
		if ( ! $pages['rows'] ) {
			echo '<p class="nb-muted">' . esc_html__( 'Nothing yet. This fills up when known contacts read pages on your site and then send a form, order or book. Cart, checkout and thank-you pages are left out.', 'nodebook' ) . '</p>';
		} else {
			$max = max( 1, max( wp_list_pluck( $pages['rows'], 'converted' ) ) );
			self::head( array( __( 'Converted', 'nodebook' ), __( 'Of readers', 'nodebook' ) ) );
			echo '<ul class="nb-jlist">';
			foreach ( $pages['rows'] as $r ) {
				echo '<li><details class="nb-jrow nb-jrow--more"><summary><span class="nb-jrow__main"><span class="nb-jrow__name nb-jrow__path" title="' . esc_attr( $r['path'] ) . '">' . esc_html( self::page_name( $r['path'] ) ) . '</span>' . self::bar( $r['converted'], $max ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bar() escapes.
				echo '<span class="nb-jrow__stats"><span class="nb-jc"><strong>' . esc_html( number_format_i18n( $r['converted'] ) ) . '</strong></span><span class="nb-jc">' . esc_html(
					/* translators: 1: percentage, 2: number of readers */
					sprintf( __( '%1$s%% of %2$s', 'nodebook' ), number_format_i18n( $r['rate'], 0 ), number_format_i18n( $r['readers'] ) )
				) . '</span></span><span class="nb-jrow__go" aria-hidden="true">' . wp_kses( Nodebook_Icons::svg( 'chevron-d', 14 ), Nodebook_Icons::kses() ) . '</span></summary>';
				self::people( (array) ( $r['who'] ?? array() ), $names, home_url( $r['path'] ), __( 'Open page', 'nodebook' ) );
				echo '</details></li>';
			}
			echo '</ul>';
		}
		echo '</section>';

		// What known contacts are looking at.
		$demand = (array) $data['demand'];
		if ( $demand ) {
			echo '<section class="nb-card nb-jcard nb-jcard--demand"><div class="nb-card__head"><h2>' . esc_html( Nodebook_Niche::get( 'demand' ) ) . '</h2><span class="nb-muted">' . esc_html__( 'Known contacts', 'nodebook' ) . '</span></div>';
			self::head( array( __( 'People', 'nodebook' ), array( __( 'Hot', 'nodebook' ), __( 'Viewed a high-intent page in the last 7 days', 'nodebook' ) ), __( 'Converted', 'nodebook' ) ) );
			echo '<ul class="nb-jlist">';
			$max = max( 1, max( wp_list_pluck( $demand, 'viewers' ) ) );
			foreach ( $demand as $r ) {
				$bits = array();
				foreach ( $r['attrs'] as $label => $value ) {
					$bits[] = $label . ': ' . $value;
				}
				echo '<li><details class="nb-jrow nb-jrow--more"><summary><span class="nb-jrow__main"><span class="nb-jrow__name" title="' . esc_attr( $r['title'] ) . '">' . esc_html( $r['title'] ) . '</span>' . ( $bits ? '<span class="nb-jrow__sub">' . esc_html( implode( ' · ', $bits ) ) . '</span>' : '' ) . self::bar( $r['viewers'], $max ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bar() escapes.
				echo '<span class="nb-jrow__stats"><span class="nb-jc"><strong>' . esc_html( number_format_i18n( $r['viewers'] ) ) . '</strong></span><span class="nb-jc">';
				if ( $r['hot'] ) {
					echo '<em class="nb-pill is-hot">' . wp_kses( Nodebook_Icons::svg( 'flame', 12 ), Nodebook_Icons::kses() ) . esc_html( number_format_i18n( $r['hot'] ) ) . '</em>';
				}
				echo '</span><span class="nb-jc">';
				if ( $r['converted'] ) {
					echo '<em class="nb-pill is-good">' . esc_html( number_format_i18n( $r['converted'] ) ) . '</em>';
				}
				echo '</span></span><span class="nb-jrow__go" aria-hidden="true">' . wp_kses( Nodebook_Icons::svg( 'chevron-d', 14 ), Nodebook_Icons::kses() ) . '</span></summary>';
				self::people( (array) ( $r['who'] ?? array() ), $names, (string) $r['url'], __( 'Open on your site', 'nodebook' ) );
				echo '</details></li>';
			}
			echo '</ul></section>';
		}

		// B2B: accounts, not just people.
		$accounts = $data['accounts'];
		if ( $accounts && ( 'b2b' === Nodebook_Niche::current() || count( $accounts ) >= 3 ) ) {
			echo '<section class="nb-card nb-jcard nb-jcard--accounts"><div class="nb-card__head"><h2>' . esc_html__( 'Companies on your site', 'nodebook' ) . '</h2><span class="nb-muted">' . esc_html__( 'Three people from one company is a buying committee', 'nodebook' ) . '</span></div>';
			self::head( array( __( 'People', 'nodebook' ), __( 'Views', 'nodebook' ), __( 'Hot', 'nodebook' ), __( 'Last seen', 'nodebook' ) ) );
			echo '<ul class="nb-jlist">';
			$max = max( 1, max( wp_list_pluck( $accounts, 'pageviews' ) ) );
			foreach ( $accounts as $r ) {
				echo '<li><a class="nb-jrow" href="' . esc_url( Nodebook_Admin::url( 'nodebook-companies', array( 'action' => 'edit', 'id' => (int) $r['id'] ) ) ) . '"><span class="nb-jrow__main"><span class="nb-jrow__name">' . esc_html( $r['name'] ) . '</span>' . self::bar( $r['pageviews'], $max ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bar() escapes.
				echo '<span class="nb-jrow__stats"><span class="nb-jc"><strong>' . esc_html( number_format_i18n( $r['people'] ) ) . '</strong></span><span class="nb-jc">' . esc_html( number_format_i18n( $r['pageviews'] ) ) . '</span><span class="nb-jc">' . ( $r['hot'] ? '<em class="nb-pill is-hot">' . wp_kses( Nodebook_Icons::svg( 'flame', 12 ), Nodebook_Icons::kses() ) . esc_html( number_format_i18n( $r['hot'] ) ) . '</em>' : '' ) . '</span><span class="nb-jc nb-muted">' . esc_html( wp_strip_all_tags( Nodebook_Admin::ago( $r['last'] ) ) ) . '</span></span><span class="nb-jrow__go" aria-hidden="true">→</span></a></li>';
			}
			echo '</ul></section>';
		}

		// Campaigns.
		if ( $camp ) {
			echo '<section class="nb-card nb-jcard nb-jcard--' . ( $woo ? 'src3' : 'src2' ) . '"><div class="nb-card__head"><h2>' . esc_html__( 'Campaigns', 'nodebook' ) . '</h2><span class="nb-muted">UTM</span></div>';
			self::head( $woo ? array( __( 'Contacts', 'nodebook' ), __( 'Bought', 'nodebook' ), __( 'Revenue', 'nodebook' ) ) : array( __( 'Contacts', 'nodebook' ), __( 'Bought', 'nodebook' ) ) );
			echo '<ul class="nb-jlist">';
			$max = max( 1, max( wp_list_pluck( $camp, 'leads' ) ) );
			foreach ( $camp as $r ) {
				$url = Nodebook_Admin::url( 'nodebook', array( 'from' => 'source:' . $days . ':' . $r['source'] . '|' . $r['medium'] ) );
				echo '<li><a class="nb-jrow" href="' . esc_url( $url ) . '"><span class="nb-jrow__main"><span class="nb-jrow__name">' . esc_html( $r['campaign'] ) . '</span><span class="nb-jrow__sub">' . esc_html( Nodebook_Attribution::label( $r['source'], $r['medium'] ) ) . '</span>' . self::bar( $r['leads'], $max ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bar() escapes.
				echo '<span class="nb-jrow__stats"><span class="nb-jc"><strong>' . esc_html( number_format_i18n( $r['leads'] ) ) . '</strong></span><span class="nb-jc"><strong>' . esc_html( number_format_i18n( $r['customers'] ) ) . '</strong></span>' . ( $woo ? '<span class="nb-jc nb-jrow__money">' . esc_html( Nodebook_Report::money( $r['revenue'] ) ) . '</span>' : '' ) . '</span><span class="nb-jrow__go" aria-hidden="true">→</span></a></li>';
			}
			echo '</ul></section>';
		}
		echo '</div>';
		/**
		 * Extra report sections at the bottom of Journeys.
		 *
		 * @param int $days Selected period in days (0 = all time).
		 */
		do_action( 'nodebook_journeys_sections', $days );
		echo '<p class="nb-muted nb-jtip">' . esc_html__( 'Tip: add UTM tags to your ads and newsletter links (utm_source, utm_medium, utm_campaign). Google, Microsoft, Meta, TikTok and LinkedIn ad clicks are recognised automatically.', 'nodebook' ) . '</p>';
		Nodebook_Admin::footer();
	}

	/** Node's take on the period, in one or two lines. */
	private static function insight( array $src, array $pages, array $demand ) {
		if ( ! Nodebook_Node::on() ) {
			return;
		}
		$calm  = 'calm' === Nodebook_Node::personality();
		$lines = array();
		$best  = null;
		foreach ( $src as $r ) {
			if ( $r['customers'] && '' !== (string) $r['source'] && ( ! $best || $r['customers'] > $best['customers'] ) ) {
				$best = $r;
			}
		}
		if ( $best ) {
			$lines[] = sprintf(
				/* translators: 1: source, 2: number of customers */
				$calm ? __( 'Most customers came from %1$s (%2$s).', 'nodebook' ) : __( 'Your best source: %1$s, good for %2$s customers.', 'nodebook' ),
				Nodebook_Attribution::label( $best['source'], $best['medium'] ),
				number_format_i18n( $best['customers'] )
			);
		}
		if ( $pages ) {
			$lines[] = sprintf(
				/* translators: %s: page */
				$calm ? __( 'Read most before converting: %s.', 'nodebook' ) : __( 'People who buy often read %s first. Make it shine ✨', 'nodebook' ),
				self::page_name( $pages[0]['path'] )
			);
		}
		foreach ( $demand as $r ) {
			if ( $r['hot'] ) {
				$lines[] = sprintf(
					$calm
						/* translators: 1: product or item, 2: number of people */
						? _n( '%1$s has %2$s hot visitor right now.', '%1$s has %2$s hot visitors right now.', $r['hot'], 'nodebook' )
						/* translators: 1: product or item, 2: number of people */
						: _n( '%1$s is hot right now: %2$s person looking 🔥', '%1$s is hot right now: %2$s people looking 🔥', $r['hot'], 'nodebook' ),
					$r['title'],
					number_format_i18n( $r['hot'] )
				);
				break;
			}
		}
		if ( ! $lines ) {
			$lines[] = $calm ? __( 'Not enough data in this period yet. Try a longer period.', 'nodebook' ) : __( 'Not much to go on in this period yet. Try a longer one 👀', 'nodebook' );
		}
		echo '<div class="nb-jinsight">';
		Nodebook_Admin_Node::says( implode( ' ', $lines ), $best ? 'happy' : 'calm' );
		echo '</div>';
	}

	/**
	 * New contacts over the period as a bar chart: days for 7 and 30 days, weeks for 90 days, months beyond.
	 *
	 * @param int $days Period in days (0 = all time).
	 */
	private static function chart( $days ) {
		global $wpdb;
		$step  = 7 === $days || 30 === $days ? 'day' : ( 90 === $days ? 'week' : 'month' );
		$count = 'day' === $step ? $days : ( 'week' === $step ? 13 : ( 365 === $days ? 12 : 24 ) );
		$now   = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local calendar buckets.
		$keys  = array();
		for ( $i = $count - 1; $i >= 0; $i-- ) {
			if ( 'day' === $step ) {
				$ts = strtotime( "-{$i} days", $now );
				$k  = gmdate( 'Y-m-d', $ts );
				$l  = wp_date( 'j M', $ts, new DateTimeZone( 'UTC' ) );
			} elseif ( 'week' === $step ) {
				$ts = strtotime( 'monday this week', $now ) - $i * WEEK_IN_SECONDS;
				$k  = gmdate( 'o-W', $ts );
				$l  = wp_date( 'j M', $ts, new DateTimeZone( 'UTC' ) );
			} else {
				$ts = strtotime( gmdate( 'Y-m-01', $now ) . " -{$i} months" );
				$k  = gmdate( 'Y-m', $ts );
				$l  = wp_date( 'M', $ts, new DateTimeZone( 'UTC' ) );
			}
			$keys[ $k ] = array( $l, 0 );
		}
		$first = 'day' === $step ? gmdate( 'Y-m-d', strtotime( '-' . ( $count - 1 ) . ' days', $now ) ) : ( 'week' === $step ? gmdate( 'Y-m-d', strtotime( 'monday this week', $now ) - ( $count - 1 ) * WEEK_IN_SECONDS ) : gmdate( 'Y-m-01', strtotime( gmdate( 'Y-m-01', $now ) . ' -' . ( $count - 1 ) . ' months' ) ) );
		$off   = (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; a small grouped read.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT DATE(created_at) AS d, COUNT(*) AS n FROM %i WHERE created_at >= %s GROUP BY DATE(created_at)', Nodebook_Contacts::table(), gmdate( 'Y-m-d H:i:s', strtotime( $first . ' 00:00:00' ) - $off ) ), ARRAY_A );
		$total = 0;
		foreach ( $rows as $r ) {
			$ts = strtotime( $r['d'] . ' 12:00:00' );
			$k  = 'day' === $step ? gmdate( 'Y-m-d', $ts ) : ( 'week' === $step ? gmdate( 'o-W', $ts ) : gmdate( 'Y-m', $ts ) );
			if ( isset( $keys[ $k ] ) ) {
				$keys[ $k ][1] += (int) $r['n'];
				$total         += (int) $r['n'];
			}
		}
		$max  = max( 1, max( wp_list_pluck( $keys, 1 ) ) );
		$last = count( $keys ) - 1;
		$by   = array(
			'day'   => __( 'per day', 'nodebook' ),
			'week'  => __( 'per week', 'nodebook' ),
			'month' => __( 'per month', 'nodebook' ),
		);
		echo '<section class="nb-card nb-chart"><div class="nb-card__head"><div><h2>' . esc_html__( 'New contacts', 'nodebook' ) . ' <span class="nb-muted">' . esc_html( $by[ $step ] ) . '</span></h2></div><strong class="nb-chart__total">' . esc_html( number_format_i18n( $total ) ) . '</strong></div>';
		echo '<div class="nb-chart__bars" role="img" aria-label="' . esc_attr(
			/* translators: 1: number of new contacts, 2: per day/week/month */
			sprintf( __( '%1$s new contacts, shown %2$s', 'nodebook' ), number_format_i18n( $total ), $by[ $step ] )
		) . '">';
		$i = 0;
		foreach ( $keys as $b ) {
			$h = $b[1] ? max( 4, (int) round( 100 * $b[1] / $max ) ) : 0;
			echo '<span class="nb-chart__col' . ( $i === $last ? ' is-now' : '' ) . ( $b[1] ? '' : ' is-zero' ) . '" title="' . esc_attr( $b[0] . ': ' . number_format_i18n( $b[1] ) ) . '"><i style="height:' . (int) $h . '%"></i></span>';
			++$i;
		}
		echo '</div><div class="nb-chart__axis">';
		$labels = array_values( $keys );
		foreach ( array( 0, (int) floor( $last / 2 ), $last ) as $n ) {
			echo '<span>' . esc_html( $labels[ $n ][0] ) . '</span>';
		}
		echo '</div></section>';
	}


	/** "/producto/caminador-de-batman/" → "producto › caminador de batman" ("/" → "Home page"). */
	private static function page_name( $path ) {
		$path = trim( (string) $path, '/' );
		if ( '' === $path ) {
			return __( 'Home page', 'nodebook' );
		}
		$parts = explode( '/', $path );
		$last  = str_replace( array( '-', '_' ), ' ', urldecode( (string) array_pop( $parts ) ) );
		return ( $parts ? implode( ' › ', array_map( 'urldecode', $parts ) ) . ' › ' : '' ) . $last;
	}

	private static function days( $d ) {
		if ( $d < 1 ) {
			return __( 'Same day', 'nodebook' );
		}
		$n = (int) round( $d );
		/* translators: %s: number of days */
		return sprintf( _n( '%s day', '%s days', $n, 'nodebook' ), number_format_i18n( $n ) );
	}

	/**
	 * Column labels above a list, aligned with the numbers in each row.
	 *
	 * @param array $cols Labels; a label can be [ label, explanation ].
	 */
	private static function head( array $cols ) {
		echo '<div class="nb-jhead" aria-hidden="true"><span></span><span class="nb-jrow__stats">';
		foreach ( $cols as $c ) {
			$label = is_array( $c ) ? $c[0] : $c;
			$tip   = is_array( $c ) ? $c[1] : '';
			echo '<span class="nb-jc"' . ( '' !== $tip ? ' title="' . esc_attr( $tip ) . '"' : '' ) . '>' . esc_html( $label ) . '</span>';
		}
		echo '</span><span class="nb-jrow__go"></span></div>';
	}

	private static function bar( $value, $max ) {
		$w = max( 3, (int) round( (float) $value / max( 1, (float) $max ) * 100 ) );
		return '<span class="nb-jbar-track" aria-hidden="true"><span style="width:' . esc_attr( (string) $w ) . '%"></span></span>';
	}

	/** Names of the people listed under pages and products (one query; only contacts this user may see). */
	private static function names( array $pages, array $demand ) {
		$ids = array();
		foreach ( array_merge( $pages, $demand ) as $r ) {
			foreach ( (array) ( $r['who'] ?? array() ) as $id ) {
				$ids[ (int) $id ] = true;
			}
		}
		if ( ! $ids ) {
			return array();
		}
		$out = array();
		$res = Nodebook_Contacts::query(
			array(
				'ids'      => array_keys( $ids ),
				'per_page' => count( $ids ),
			)
		);
		foreach ( $res['rows'] as $c ) {
			$out[ (int) $c['id'] ] = Nodebook_Contacts::display_name( $c );
		}
		return $out;
	}

	/** The unfolded part of a row: who, as links to their profiles, plus a link to the page itself. */
	private static function people( array $ids, array $names, $url, $open_label ) {
		echo '<div class="nb-jpeople">';
		$shown = 0;
		foreach ( $ids as $id ) {
			if ( ! isset( $names[ (int) $id ] ) ) {
				continue;
			}
			$name = $names[ (int) $id ];
			echo '<a class="nb-person" href="' . esc_url( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => (int) $id ) ) ) . '"><span class="nb-person__av" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) . '</span>' . esc_html( $name ) . '</a>';
			++$shown;
		}
		if ( ! $shown ) {
			echo '<span class="nb-muted">' . esc_html__( 'Nobody you can see.', 'nodebook' ) . '</span>';
		}
		if ( $url ) {
			echo '<a class="nb-jpeople__open" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $open_label ) . ' ↗</a>';
		}
		echo '</div>';
	}
}
