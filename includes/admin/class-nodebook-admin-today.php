<?php
/**
 * Today: who to contact, why, and what happens next. The screen to open every morning.
 *
 * Sections: inquiries nobody answered, tasks due (overdue and today), other follow-ups (buying signals,
 * people coming back, reminders, contacts gone quiet), deals near their close date and what is coming up this week.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Today {

	/** Whose work: the current user on a team (their own plus unassigned contacts), everyone otherwise. */
	private static function owner( $all = false ) {
		return ( ! $all || Nodebook_Team::restricted() ) && Nodebook_Team::is_team() ? get_current_user_id() : 0;
	}

	/** Count for the menu and tab badge: follow-ups plus tasks due today or earlier. */
	public static function badge() {
		$owner = self::owner();
		return Nodebook_Followup::badge( $owner ) + Nodebook_Tasks::count_due( $owner );
	}

	public static function page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view toggle only.
		$all   = isset( $_GET['who'] ) && 'all' === sanitize_key( wp_unslash( $_GET['who'] ) );
		$team  = Nodebook_Team::is_team() && ! Nodebook_Team::restricted();
		$owner = self::owner( $all );

		$follow = Nodebook_Followup::due( 60, $owner );
		$now    = Nodebook_Tasks::due( $owner, '', Nodebook_Tasks::end_of_today(), 60 );
		$soon   = Nodebook_Tasks::due( $owner, Nodebook_Tasks::end_of_today(), gmdate( 'Y-m-d H:i:s', strtotime( Nodebook_Tasks::end_of_today() . ' UTC' ) + 7 * DAY_IN_SECONDS ), 30 );

		$deals  = ! Nodebook_Deals::on() ? array() : Nodebook_Deals::query(
			array(
				'owner'          => $owner,
				'closing_before' => wp_date( 'Y-m-d', time() + 7 * DAY_IN_SECONDS ),
				'order'          => 'close',
				'limit'          => 30,
			)
		);
		// Open deals whose contact ordered or booked since: probably won.
		$ordered = array();
		$have    = array_map( 'intval', wp_list_pluck( $deals, 'id' ) );
		foreach ( Nodebook_Deals::on() ? Nodebook_Deals::ordered( $owner ) : array() as $od ) {
			$ordered[ (int) $od['id'] ] = true;
			if ( ! in_array( (int) $od['id'], $have, true ) ) {
				array_unshift( $deals, $od );
			}
		}
		$asked  = array();
		$others = array();
		$tasked = array_flip( array_map( 'intval', wp_list_pluck( $now, 'contact_id' ) ) );
		foreach ( $follow as $c ) {
			if ( Nodebook_Followup::unanswered( $c ) ) {
				$asked[] = $c;
			} elseif ( ! isset( $tasked[ (int) $c['id'] ] ) ) {
				// Someone with a task due today shows under Tasks: that is the next step.
				$others[] = $c;
			}
		}
		$ids  = array_merge( wp_list_pluck( $follow, 'id' ), wp_list_pluck( $now, 'contact_id' ), wp_list_pluck( $soon, 'contact_id' ) );
		$last = self::last_moments( $ids );
		$next = Nodebook_Tasks::next_for( $ids );

		Nodebook_Admin::header( __( 'Today', 'nodebook' ), array(), array( 'sub' => wp_date( 'l j F' ) ) );
		Nodebook_Mentions::card();
		self::widgets( $owner, $now );
		if ( ! Nodebook_Sample::present() && current_user_can( 'manage_options' ) && Nodebook_Contacts::count_all() < 3 ) {
			echo '<div class="nb-card nb-try"><div class="nb-try__text"><h2>' . esc_html__( 'See Nodebook with a business like yours', 'nodebook' ) . '</h2><p class="nb-muted">' . esc_html__( 'Fill it with two dozen sample people, deals, tasks and visits for your kind of business. Nothing is emailed, and one click removes it all again.', 'nodebook' ) . '</p></div>';
			Nodebook_Sample::button( 'button-primary' );
			echo '</div>';
		}
		if ( Nodebook_Node::on() ) {
			Nodebook_Admin_Node::card();
		} else {
			Nodebook_Admin_Contact::setup_card();
		}
		echo '<div class="nb-today">';
		if ( $team ) {
			echo '<nav class="nb-seg nb-today__who" aria-label="' . esc_attr__( 'Whose work', 'nodebook' ) . '"><a href="' . esc_url( Nodebook_Admin::url( 'nodebook-today' ) ) . '"' . ( $all ? '' : ' class="is-active" aria-current="page"' ) . '>' . esc_html__( 'Mine', 'nodebook' ) . '</a><a href="' . esc_url( Nodebook_Admin::url( 'nodebook-today', array( 'who' => 'all' ) ) ) . '"' . ( $all ? ' class="is-active" aria-current="page"' : '' ) . '>' . esc_html__( 'Everyone', 'nodebook' ) . '</a></nav>';
		}

		if ( ! $asked && ! $now && ! $others && ! $deals && ! Nodebook_Node::on() ) {
			echo '<div class="nb-card nb-today__clear"><h2>' . esc_html__( 'All clear', 'nodebook' ) . '</h2><p class="nb-muted">' . esc_html__( 'Nobody is waiting for an answer and no tasks are due. New inquiries, tasks and people showing interest appear here.', 'nodebook' ) . '</p></div>';
		}

		if ( $asked ) {
			self::section_start( 'asked', __( 'Waiting for an answer', 'nodebook' ), count( $asked ), __( 'They asked something. Reply, then log it or press Done.', 'nodebook' ) );
			foreach ( $asked as $c ) {
				Nodebook_Admin_Contact::followup_row(
					$c,
					true,
					array(
						'last' => $last[ (int) $c['id'] ] ?? null,
						'next' => $next[ (int) $c['id'] ] ?? null,
					)
				);
			}
			echo '</ul></section>';
		}

		if ( $now ) {
			self::section_start( 'tasks', __( 'Tasks for today', 'nodebook' ), count( $now ), __( 'Overdue first. Add how it went when you tick one off.', 'nodebook' ) );
			foreach ( $now as $t ) {
				self::task_row( $t, $last[ (int) $t['contact_id'] ] ?? null );
			}
			echo '</ul></section>';
		}

		if ( $others ) {
			self::section_start( 'follow', __( 'Follow up', 'nodebook' ), count( $others ), __( 'Buying signals, people coming back, snoozes that ended and good contacts gone quiet.', 'nodebook' ) );
			foreach ( $others as $c ) {
				Nodebook_Admin_Contact::followup_row(
					$c,
					true,
					array(
						'last' => $last[ (int) $c['id'] ] ?? null,
						'next' => $next[ (int) $c['id'] ] ?? null,
					)
				);
			}
			echo '</ul></section>';
		}

		$reorder = Nodebook_Insights::reorder_due( $owner, 10 );
		if ( $reorder ) {
			self::section_start( 'reorder', __( 'Due to reorder', 'nodebook' ), count( $reorder ), __( 'Customers who buy at a steady rhythm and are past their usual moment. A short hello often brings the next order.', 'nodebook' ) );
			foreach ( $reorder as $cid => $r ) {
				$c    = $r['contact'];
				$name = Nodebook_Contacts::display_name( $c );
				echo '<li class="nb-follow__row">' . Nodebook_Admin::avatar( $name, 'c' . (int) $cid ) . '<div class="nb-follow__who"><a class="nb-follow__name" href="' . esc_url( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => (int) $cid ) ) ) . '">' . esc_html( $name ) . '</a><span class="nb-follow__why">' . esc_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- avatar() escapes.
					sprintf(
						/* translators: 1: "every 6 weeks", 2: "9 weeks", 3: number of orders */
						__( 'Buys %1$s · last order %2$s ago · %3$s orders so far', 'nodebook' ),
						Nodebook_Insights::every( $r['every'] ),
						Nodebook_Insights::span( $r['since'] ),
						number_format_i18n( $r['count'] )
					)
				) . '</span></div><div class="nb-follow__do">';
				Nodebook_Admin_Contact::action_buttons( $c, 'button-small' );
				echo '</div></li>';
			}
			echo '</ul></section>';
		}

		if ( $deals ) {
			self::section_start( 'deals', __( 'Deals to close', 'nodebook' ), count( $deals ), __( 'Past or near their expected close date, or the contact already ordered. Push them forward, move the date, or close them as won or lost.', 'nodebook' ) );
			foreach ( $deals as $d ) {
				$late = Nodebook_Deals::is_late( $d );
				echo '<li class="nb-follow__row nb-today__deal' . ( $late ? ' is-overdue' : '' ) . '"><span class="nb-tile nb-tile--row" style="background:#34C759">' . wp_kses( Nodebook_Icons::svg( 'chart', 18 ), Nodebook_Icons::kses() ) . '</span><div class="nb-follow__who"><a class="nb-follow__name" href="' . esc_url(
					Nodebook_Admin::url(
						'nodebook-deals',
						array(
							'action' => 'view',
							'id'     => (int) $d['id'],
						)
					)
				) . '">' . esc_html( $d['title'] ) . '</a><span class="nb-follow__why">' . esc_html(
					implode(
						' · ',
						array_filter(
							array(
								Nodebook_Deals::stage_name( $d ),
								(float) $d['value'] ? Nodebook_Deals::money( $d ) : '',
								$d['contact_id'] && ( $d['first_name'] || $d['last_name'] || $d['email'] ) ? Nodebook_Contacts::display_name( $d ) : '',
							)
						)
					)
				) . '</span></div><div class="nb-follow__do">' . ( isset( $ordered[ (int) $d['id'] ] ) ? '<span class="nb-pill nb-pill--hot">' . esc_html__( 'Ordered: won?', 'nodebook' ) . '</span> ' : '' ) . ( $d['expected_close'] ? '<span class="nb-pill' . ( $late ? ' nb-pill--due' : '' ) . '">' . esc_html(
					$late
						/* translators: %s: date */
						? sprintf( __( 'was due %s', 'nodebook' ), wp_date( 'j M', strtotime( $d['expected_close'] . ' 12:00:00' ) ) )
						/* translators: %s: date */
						: sprintf( __( 'closes %s', 'nodebook' ), wp_date( 'j M', strtotime( $d['expected_close'] . ' 12:00:00' ) ) )
				) . '</span>' : '' ) . '</div></li>';
			}
			echo '</ul></section>';
		}

		if ( $soon ) {
			echo '<details class="nb-card nb-today__soon"><summary><h2>' . esc_html__( 'Coming up this week', 'nodebook' ) . ' <span class="nb-count">' . esc_html( number_format_i18n( count( $soon ) ) ) . '</span></h2></summary><ul class="nb-follow__list">';
			foreach ( $soon as $t ) {
				self::task_row( $t, $last[ (int) $t['contact_id'] ] ?? null );
			}
			echo '</ul></details>';
		}
		echo '</div>';
		Nodebook_Admin::footer();
	}

	/**
	 * The four tiles at the top: new contacts, pipeline (or returning visitors), tasks due and the next gathering
	 * (or returning visitors). Each opens the screen behind it.
	 *
	 * @param int   $owner Whose work (0 = everyone).
	 * @param array $now   Tasks due today or earlier.
	 */
	private static function widgets( $owner, array $now ) {
		global $wpdb;
		$ct    = Nodebook_Contacts::table();
		$week  = Nodebook_Report::since( 7 );
		$prev  = Nodebook_Report::since( 14 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
		if ( $owner ) {
			$new = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s AND owner_id = %d', $ct, $week, $owner ) );
			$old = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s AND owner_id = %d', $ct, $prev, $week, $owner ) );
		} else {
			$new = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s', $ct, $week ) );
			$old = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s', $ct, $prev, $week ) );
		}
		$tiles = array();
		$diff  = $new - $old;
		$tiles[] = array(
			'icon'  => 'user',
			'color' => '#0071E3',
			'label' => __( 'New contacts', 'nodebook' ),
			'num'   => number_format_i18n( $new ),
			/* translators: %s: signed number, e.g. +6 */
			'foot'  => 0 === $diff ? __( 'Same as last week', 'nodebook' ) : sprintf( __( '%s on last week', 'nodebook' ), ( $diff > 0 ? '+' : '−' ) . number_format_i18n( abs( $diff ) ) ),
			'tone'  => $diff > 0 ? 'up' : '',
			'url'   => Nodebook_Admin::url( 'nodebook', array( 'orderby' => 'created', 'order' => 'desc' ) ),
		);
		if ( Nodebook_Deals::on() ) {
			$row     = $owner
				? $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(value), 0) AS v FROM %i WHERE outcome = '' AND owner_id = %d", Nodebook_Deals::table(), $owner ), ARRAY_A )
				: $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(value), 0) AS v FROM %i WHERE outcome = ''", Nodebook_Deals::table() ), ARRAY_A );
			$tiles[] = array(
				'icon'  => 'chart',
				'color' => '#34C759',
				'label' => __( 'Open pipeline', 'nodebook' ),
				'num'   => preg_replace( '/[.,]00(?=\D*$)/', '', Nodebook_Admin::money( (float) $row['v'] ) ),
				/* translators: %s: number of deals */
				'foot'  => sprintf( _n( '%s open deal', '%s open deals', (int) $row['n'], 'nodebook' ), number_format_i18n( (int) $row['n'] ) ),
				'tone'  => '',
				'url'   => Nodebook_Admin::url( 'nodebook-deals' ),
			);
		}
		// phpcs:enable
		$late = 0;
		$gmt  = current_time( 'mysql', true );
		foreach ( $now as $t ) {
			$late += ! empty( $t['due_at'] ) && $t['due_at'] < $gmt ? 1 : 0;
		}
		$tiles[] = array(
			'icon'  => 'check-square',
			'color' => '#FF9500',
			'label' => __( 'Tasks due', 'nodebook' ),
			'num'   => number_format_i18n( count( $now ) ),
			/* translators: %s: number of overdue tasks */
			'foot'  => $late ? sprintf( __( '%s overdue', 'nodebook' ), number_format_i18n( $late ) ) : ( $now ? __( 'All on time', 'nodebook' ) : __( 'Nothing due', 'nodebook' ) ),
			'tone'  => $late ? 'bad' : '',
			'url'   => '#nb-today-tasks',
		);
		$next = array();
		if ( class_exists( 'Nodebook_Gatherings' ) && Nodebook_Gatherings::on() ) {
			$next = current( Nodebook_Gatherings::all( array( 'when' => 'upcoming' ) ) );
		}
		if ( $next ) {
			$s       = Nodebook_Gatherings::stats( $next );
			$cap     = (int) $next['capacity'];
			$tiles[] = array(
				'icon'  => 'calendar',
				'color' => '#FF2D55',
				'label' => $next['title'],
				'num'   => number_format_i18n( $s['taken'] ) . ( $cap ? '<small> / ' . number_format_i18n( $cap ) . '</small>' : '' ),
				'foot'  => $next['starts_on'] ? wp_date( 'j M', strtotime( $next['starts_on'] . ' 12:00:00' ) ) : '',
				'tone'  => '',
				'bar'   => $cap ? min( 100, (int) round( 100 * $s['taken'] / $cap ) ) : null,
				'url'   => Nodebook_Gatherings::url( (int) $next['id'] ),
			);
		} else {
			$tot     = Nodebook_Report::totals( $week );
			$tiles[] = array(
				'icon'  => 'eye',
				'color' => '#5856D6',
				'label' => __( 'Came back', 'nodebook' ),
				'num'   => number_format_i18n( $tot['returning'] ),
				'foot'  => __( 'Known people on your site this week', 'nodebook' ),
				'tone'  => '',
				'url'   => Nodebook_Admin::url( 'nodebook', array( 'orderby' => 'last_seen', 'order' => 'desc' ) ),
			);
		}
		echo '<div class="nb-widgets">';
		foreach ( $tiles as $t ) {
			echo '<a class="nb-widget" href="' . esc_url( $t['url'] ) . '"><span class="nb-widget__label"><span class="nb-tile nb-tile--sm" style="background:' . esc_attr( $t['color'] ) . '">' . wp_kses( Nodebook_Icons::svg( $t['icon'], 13 ), Nodebook_Icons::kses() ) . '</span><span>' . esc_html( $t['label'] ) . '</span></span><strong class="nb-widget__num">' . wp_kses( $t['num'], array( 'small' => array() ) ) . '</strong>';
			if ( isset( $t['bar'] ) && null !== $t['bar'] ) {
				echo '<span class="nb-widget__bar" role="img" aria-label="' . esc_attr( $t['bar'] . '%' ) . '"><i style="width:' . (int) $t['bar'] . '%"></i></span>';
			}
			echo '<span class="nb-widget__foot' . ( $t['tone'] ? ' is-' . esc_attr( $t['tone'] ) : '' ) . '">' . esc_html( $t['foot'] ) . '</span></a>';
		}
		echo '</div>';
	}

	private static function section_start( $id, $title, $count, $hint ) {
		echo '<section class="nb-card nb-follow nb-today__' . esc_attr( $id ) . '" id="nb-today-' . esc_attr( $id ) . '"><div class="nb-card__head"><h2>' . esc_html( $title ) . ' <span class="nb-count">' . esc_html( number_format_i18n( $count ) ) . '</span></h2></div><p class="nb-muted">' . esc_html( $hint ) . '</p><ul class="nb-follow__list">';
	}

	/** A task with its contact: who, what, when, last contact, and the actions. */
	private static function task_row( array $t, $last ) {
		$cid  = (int) $t['contact_id'];
		$name = $cid ? Nodebook_Contacts::display_name( $t ) : '';
		echo '<li class="nb-follow__row nb-today__task">' . ( $cid ? Nodebook_Admin::avatar( $name, 'c' . $cid ) : '<span class="nb-tile nb-tile--row" style="background:#FF9500">' . wp_kses( Nodebook_Icons::svg( 'check-square', 18 ), Nodebook_Icons::kses() ) . '</span>' ) . '<div class="nb-follow__who">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- avatar() escapes.
		if ( $cid ) {
			echo '<a class="nb-follow__name" href="' . esc_url( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $cid ) ) . '#nb-tasks' ) . '">' . esc_html( $name ) . '</a>';
		}
		echo '<ul class="nb-tasklist nb-tasklist--inline">';
		Nodebook_Admin_Contact::task_item( $t, true );
		echo '</ul>';
		Nodebook_Admin_Contact::context_lines( array( 'last' => $last ) );
		echo '</div><div class="nb-follow__do">';
		if ( $cid ) {
			$c = array_merge(
				array(
					'id'         => $cid,
					'first_name' => '',
					'email'      => '',
					'phone'      => '',
					'country'    => '',
				),
				array_intersect_key( $t, array_flip( array( 'first_name', 'last_name', 'email', 'phone', 'country' ) ) )
			);
			if ( Nodebook_Reviews::is_review_task( $t ) ) {
				Nodebook_Reviews::buttons( $c, 'button-small' );
			}
			Nodebook_Admin_Contact::action_buttons( $c, 'button-small' );
		}
		echo '</div></li>';
	}

	/** The latest logged contact moment (call, message, meeting, note, task) per contact: id => row. */
	private static function last_moments( array $ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$a   = Nodebook_Activities::table();
		$out = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own table; one %d placeholder per ID.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT x.contact_id, x.title, x.created_at, x.user_id FROM %i x INNER JOIN ( SELECT contact_id, MAX(id) AS id FROM %i WHERE contact_id IN (' . Nodebook_Sql::list_of( count( $ids ) ) . ") AND type IN ('touch','note') AND user_id > 0 GROUP BY contact_id ) m ON m.id = x.id", array_merge( array( $a, $a ), $ids ) ), ARRAY_A ) as $r ) {
			$out[ (int) $r['contact_id'] ] = $r;
		}
		return $out;
	}
}
