<?php
/**
 * Contacts screen: list, profile with timeline, add/edit.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Contact {

	public static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- routing only.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( $id && in_array( $action, array( 'view', 'edit' ), true ) ) {
			Nodebook_Admin::require_contact( $id );
		}
		if ( 'view' === $action && $id ) {
			self::view( $id );
		} elseif ( 'edit' === $action || 'new' === $action ) {
			self::edit( 'new' === $action ? 0 : $id );
		} else {
			self::index();
		}
	}

	private static function index() {
		$table = new Nodebook_List_Contacts();
		$table->prepare_items();
		$f = Nodebook_List_Contacts::filters();
		Nodebook_Admin::header(
			__( 'Contacts', 'nodebook' ),
			array(
				__( 'Add contact', 'nodebook' ) => Nodebook_Admin::url( 'nodebook', array( 'action' => 'new' ) ),
				__( 'Import', 'nodebook' )      => Nodebook_Admin::url( 'nodebook-tools' ),
			),
			array( 'count' => (int) $table->get_pagination_arg( 'total_items' ) )
		);
		if ( $f['segment'] ) {
			$seg = Nodebook_Segments::get( $f['segment'] );
			if ( $seg ) {
				echo '<p class="nb-segment-note">' . esc_html(
					sprintf(
						/* translators: 1: segment name, 2: smart or static */
						__( 'Showing segment “%1$s” (%2$s).', 'nodebook' ),
						$seg['name'],
						'smart' === $seg['type'] ? __( 'smart', 'nodebook' ) : __( 'static', 'nodebook' )
					)
				) . ' <a href="' . esc_url( Nodebook_Admin::url( 'nodebook-segments', array( 'action' => 'edit', 'id' => $seg['id'] ) ) ) . '">' . esc_html__( 'Edit segment', 'nodebook' ) . '</a></p>';
			}
		}
		if ( $f['journey'] ) {
			$periods = array( 7 => __( 'last 7 days', 'nodebook' ), 30 => __( 'last 30 days', 'nodebook' ), 90 => __( 'last 90 days', 'nodebook' ), 365 => __( 'last 12 months', 'nodebook' ), 0 => __( 'all time', 'nodebook' ) );
			echo '<p class="nb-filter-chip"><a href="' . esc_url( Nodebook_Admin::url( 'nodebook-journeys', array( 'days' => $f['journey']['days'] ) ) ) . '">' . wp_kses( Nodebook_Icons::svg( 'chevron-l', 14 ), Nodebook_Icons::kses() ) . esc_html__( 'Journeys', 'nodebook' ) . '</a><span>' . esc_html( $f['journey']['label'] . ' · ' . $periods[ $f['journey']['days'] ] ) . '</span><a class="nb-filter-chip__x" href="' . esc_url( Nodebook_Admin::url( 'nodebook' ) ) . '" title="' . esc_attr__( 'Clear filter', 'nodebook' ) . '">×<span class="screen-reader-text">' . esc_html__( 'Clear filter', 'nodebook' ) . '</span></a></p>';
		}
		if ( ! $f['segment'] && ! $f['status'] && '' === $f['search'] && ! $f['owner'] && '' === $f['email_status'] && ! $f['journey'] && ! Nodebook_Node::on() ) {
			$waiting = Nodebook_Admin_Today::badge();
			if ( $waiting ) {
				echo '<p class="nb-today-pointer"><a href="' . esc_url( Nodebook_Admin::url( 'nodebook-today' ) ) . '"><span class="dashicons dashicons-flag" aria-hidden="true"></span> ' . esc_html(
					/* translators: %s: number */
					sprintf( _n( '%s thing to do today', '%s things to do today', $waiting, 'nodebook' ), number_format_i18n( $waiting ) )
				) . ' →</a></p>';
			}
		}
		$unfiltered = ! $f['segment'] && ! $f['status'] && '' === $f['search'] && ! $f['owner'] && '' === $f['email_status'] && ! $f['journey'];
		if ( $unfiltered && ! $table->get_pagination_arg( 'total_items' ) ) {
			self::empty_state();
			Nodebook_Admin::footer();
			return;
		}
		Nodebook_Admin_Segments::pinned_bar( $f['segment'] );
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="nodebook">';
		if ( $f['journey'] ) {
			echo '<input type="hidden" name="from" value="' . esc_attr( $f['journey']['raw'] ) . '">';
		}
		if ( $f['status'] ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( $f['status'] ) . '">';
		}
		$table->search_box( __( 'Search contacts', 'nodebook' ), 'nb-contact' );
		$table->display();
		echo '</form>';
		Nodebook_Admin::footer();
	}

	/** No contacts at all yet: three ways to get them. */
	private static function empty_state() {
		$cards = array();
		if ( ! Nodebook_Team::restricted() ) {
			$cards[] = array( 'upload', __( 'Import a CSV', 'nodebook' ), __( 'Upload a spreadsheet of contacts. Columns are matched for you.', 'nodebook' ), Nodebook_Admin::url( 'nodebook-tools' ) . '#nb-import' );
		}
		$cards[] = array( 'user-plus', __( 'Add a contact', 'nodebook' ), __( 'Create one contact by hand.', 'nodebook' ), Nodebook_Admin::url( 'nodebook', array( 'action' => 'new' ) ) );
		$cards[] = array( 'file-text', __( 'Use your forms', 'nodebook' ), __( 'Forms on your site already send people here. Submit one to try it.', 'nodebook' ), current_user_can( 'manage_options' ) ? Nodebook_Admin::url( 'nodebook-settings' ) . '#nb-capture' : home_url( '/' ) );
		echo '<div class="nb-card nb-empty">';
		$said = Nodebook_Admin_Node::says( Nodebook_Node::on() && 'calm' === Nodebook_Node::personality() ? __( 'No contacts yet. Import the people you already know, or let your forms and shop fill this list.', 'nodebook' ) : __( 'It’s a bit empty in here 👀 Bring in the people you already know, or let your forms and shop fill this list on their own.', 'nodebook' ), 'hello' );
		if ( ! $said ) {
			echo '<h2>' . esc_html__( 'Add your first contacts', 'nodebook' ) . '</h2><p>' . esc_html__( 'Import the people you already know, or let your forms and shop fill this list on their own.', 'nodebook' ) . '</p>';
		}
		echo '<div class="nb-empty__cards">';
		foreach ( $cards as $c ) {
			echo '<a class="nb-empty__card" href="' . esc_url( $c[3] ) . '"><span class="nb-empty__icon">' . wp_kses( Nodebook_Icons::svg( $c[0], 18 ), Nodebook_Icons::kses() ) . '</span><strong>' . esc_html( $c[1] ) . '</strong><span>' . esc_html( $c[2] ) . '</span></a>';
		}
		echo '</div>';
		if ( ! Nodebook_Team::restricted() && Nodebook_Import::available() ) {
			echo '<p class="nb-empty__more">' . esc_html__( 'Moving from another CRM?', 'nodebook' ) . ' <a href="' . esc_url( Nodebook_Admin::url( 'nodebook-tools' ) ) . '">' . esc_html__( 'Import from FluentCRM, Groundhogg or Jetpack CRM', 'nodebook' ) . '</a></p>';
		}
		echo '</div>';
	}

	/** Getting started: four auto-detected steps, hidden once done or dismissed. */
	public static function setup_card() {
		if ( ! Nodebook_Setup::visible() ) {
			return;
		}
		$steps = Nodebook_Setup::steps();
		$done  = count( array_filter( wp_list_pluck( $steps, 'done' ) ) );
		echo '<div class="nb-card nb-setup"><div class="nb-setup__head"><h2>' . esc_html__( 'Get Nodebook working for you', 'nodebook' ) . '</h2>';
		echo '<span class="nb-muted">' . esc_html(
			/* translators: 1: steps done, 2: total steps */
			sprintf( __( '%1$d of %2$d done', 'nodebook' ), $done, count( $steps ) )
		) . '</span><span class="nb-progress" aria-hidden="true"><span style="width:' . esc_attr( (string) round( $done / max( 1, count( $steps ) ) * 100 ) ) . '%"></span></span></div><ol class="nb-steps-list">';
		$next = true;
		foreach ( $steps as $key => $s ) {
			$open = ! $s['done'] && $next;
			if ( $open ) {
				$next = false;
			}
			echo '<li class="nb-step' . ( $s['done'] ? ' is-done' : '' ) . ( $open ? ' is-next' : '' ) . '"><span class="nb-step__check" aria-hidden="true">' . ( $s['done'] ? '✓' : '' ) . '</span><div><strong>' . esc_html( $s['label'] ) . '</strong>';
			if ( $s['done'] ) {
				echo ' <span class="screen-reader-text">' . esc_html__( '(done)', 'nodebook' ) . '</span>';
			} else {
				echo '<p class="nb-muted">' . esc_html( $s['help'] ) . '</p>';
				if ( ! empty( $s['choices'] ) ) {
					echo '<div class="nb-choices">' . Nodebook_Setup::choices( $s, $open ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- choices() escapes its own output.
				} else {
					echo '<a class="button' . ( $open ? ' button-primary' : '' ) . '" href="' . esc_url( $s['url'] ) . '"' . ( 'capture' === $key ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . esc_html( $s['cta'] ) . '</a>';
				}
			}
			echo '</div></li>';
		}
		echo '</ol><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-setup__hide"><input type="hidden" name="action" value="nodebook_hide_setup">';
		wp_nonce_field( 'nodebook_hide_setup' );
		echo '<button class="button-link">' . esc_html__( 'Hide this', 'nodebook' ) . '</button></form></div>';
	}

	/** Follow up today: who is showing buying intent right now, with one-tap actions. */
	private static function followup_card() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view toggle only.
		$all   = isset( $_GET['fu'] ) && 'all' === sanitize_key( wp_unslash( $_GET['fu'] ) );
		$team  = Nodebook_Team::is_team();
		$owner = $team && ! $all ? get_current_user_id() : 0;
		$due   = Nodebook_Followup::due( 8, $owner );
		if ( ! $due && ! ( $team && ! $all && Nodebook_Followup::count_due() ) ) {
			return;
		}
		$total = Nodebook_Followup::count_due( $owner );
		echo '<div class="nb-card nb-follow"><div class="nb-card__head"><h2>' . esc_html__( 'Follow up today', 'nodebook' ) . ' <span class="nb-count">' . esc_html( number_format_i18n( $total ) ) . '</span></h2>';
		if ( $team ) {
			echo '<nav class="nb-seg" aria-label="' . esc_attr__( 'Whose follow-ups', 'nodebook' ) . '"><a href="' . esc_url( Nodebook_Admin::url( 'nodebook' ) ) . '"' . ( $all ? '' : ' class="is-active" aria-current="page"' ) . '>' . esc_html__( 'Mine', 'nodebook' ) . '</a><a href="' . esc_url( Nodebook_Admin::url( 'nodebook', array( 'fu' => 'all' ) ) ) . '"' . ( $all ? ' class="is-active" aria-current="page"' : '' ) . '>' . esc_html__( 'Everyone', 'nodebook' ) . '</a></nav>';
		}
		echo '</div>';
		if ( ! $due ) {
			echo '<p class="nb-muted">' . esc_html__( 'Nothing for you right now. Your teammates have follow-ups waiting under “Everyone”.', 'nodebook' ) . '</p></div>';
			return;
		}
		echo '<p class="nb-muted">' . esc_html__( 'Inquiries nobody answered yet (last 30 days); reminders that came due; known contacts who viewed a high-intent page, tapped call or WhatsApp, or (if you watch them) came back in the last 7 days; and good contacts who have gone quiet. Log what you did, snooze, or mark them done.', 'nodebook' ) . '</p><ul class="nb-follow__list">';
		foreach ( $due as $c ) {
			self::followup_row( $c, true );
		}
		echo '</ul>';
		if ( $total > count( $due ) ) {
			echo '<p><a href="' . esc_url( Nodebook_Admin::url( 'nodebook', array( 'orderby' => 'last_intent_at', 'order' => 'desc' ) ) ) . '">' . esc_html(
				/* translators: %s: number of more contacts */
				sprintf( __( 'and %s more, sorted by latest intent', 'nodebook' ), number_format_i18n( $total - count( $due ) ) )
			) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * One follow-up row (list) or bar (profile).
	 *
	 * @param array $c         Contact.
	 * @param bool  $with_name Row in a list (true) or bar on the profile (false).
	 * @param array $extra     last (latest logged contact moment row), next (next open task row).
	 */
	public static function followup_row( array $c, $with_name, array $extra = array() ) {
		$reason = Nodebook_Followup::reason( $c['id'] );
		$topic  = Nodebook_Followup::topic( $c['id'] );
		$view   = Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $c['id'] ) );
		echo $with_name ? '<li class="nb-follow__row">' . Nodebook_Admin::avatar( Nodebook_Contacts::display_name( $c ), 'c' . $c['id'] ) : '<div class="nb-follow__row nb-follow__row--bar">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- avatar() escapes.
		echo '<div class="nb-follow__who">';
		if ( $with_name ) {
			$company = $c['company_id'] ? Nodebook_Companies::get( $c['company_id'] ) : null;
			echo '<span class="nb-follow__head"><a class="nb-follow__name" href="' . esc_url( $view ) . '">' . esc_html( Nodebook_Contacts::display_name( $c ) ) . '</a>' . ( isset( $c['score'] ) && null !== $c['score'] ? Nodebook_Insights::pill( $c['score'] ) : '' ) . '</span>' . ( $company ? ' <span class="nb-muted">' . esc_html( $company['name'] ) . '</span>' : '' );  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pill() escapes.
			if ( $c['watched'] ) {
				echo ' <span class="nb-pill" title="' . esc_attr__( 'Watching', 'nodebook' ) . '">★</span>';
			}
			if ( $c['owner_id'] && Nodebook_Team::is_team() ) {
				echo ' <span class="nb-owner">' . esc_html( Nodebook_Team::name( $c['owner_id'] ) ) . '</span>';
			}
		} else {
			echo '<strong>' . esc_html__( 'Follow up', 'nodebook' ) . '</strong>';
		}
		if ( $reason ) {
			$quiet = 'quiet' === $reason['type'];
			echo '<span class="nb-follow__why' . ( $quiet ? ' nb-follow__why--quiet' : '' ) . '">' . esc_html( $reason['title'] ) . ( $reason['created_at'] ? ' · ' . ( $quiet ? esc_html__( 'last activity', 'nodebook' ) . ' ' : '' ) . wp_kses( Nodebook_Admin::ago( $reason['created_at'] ), Nodebook_Admin::KSES ) : '' ) . '</span>';
		}
		self::context_lines( $extra );
		if ( $with_name ) {
			$best = Nodebook_Insights::best_time( (int) $c['id'] );
			if ( $best ) {
				echo '<span class="nb-follow__why nb-follow__best">' . wp_kses( Nodebook_Icons::svg( 'clock', 12 ), Nodebook_Icons::kses() ) . ' ' . esc_html( $best['text'] ) . ( $best['now'] ? ' · <strong>' . esc_html__( 'good moment now', 'nodebook' ) . '</strong>' : '' ) . '</span>';
			}
		}
		if ( $with_name && '' !== trim( (string) ( $c['pinned'] ?? '' ) ) ) {
			echo '<span class="nb-follow__why nb-follow__pin">' . esc_html( wp_trim_words( (string) $c['pinned'], 18, '…' ) ) . '</span>';
		}
		if ( $topic && ( ! $reason || false === strpos( (string) $reason['title'], $topic['title'] ) ) ) {
			echo '<span class="nb-follow__why nb-muted">' . esc_html(
				/* translators: 1: item title, 2: number of views */
				sprintf( _n( 'Most interested in %1$s (%2$s view)', 'Most interested in %1$s (%2$s views)', $topic['views'], 'nodebook' ), $topic['title'], number_format_i18n( $topic['views'] ) )
			) . '</span>';
		}
		echo '</div><div class="nb-follow__do">';
		self::action_buttons( $c, 'button-small' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_followed_up"><input type="hidden" name="id" value="' . esc_attr( $c['id'] ) . '"><input type="hidden" name="back" value="' . ( $with_name ? 'list' : 'view' ) . '">';
		wp_nonce_field( 'nodebook_followed_up_' . $c['id'] );
		echo '<button class="button button-small" title="' . esc_attr__( 'Remove from the list until they show interest again or send a new inquiry', 'nodebook' ) . '">' . esc_html__( 'Done', 'nodebook' ) . '</button></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-snooze"><input type="hidden" name="action" value="nodebook_snooze"><input type="hidden" name="id" value="' . esc_attr( $c['id'] ) . '"><input type="hidden" name="back" value="' . ( $with_name ? 'list' : 'view' ) . '">';
		wp_nonce_field( 'nodebook_snooze_' . $c['id'] );
		echo '<label class="screen-reader-text" for="nb-snooze-' . esc_attr( $c['id'] . ( $with_name ? 'l' : 'v' ) ) . '">' . esc_html__( 'Snooze', 'nodebook' ) . '</label><select id="nb-snooze-' . esc_attr( $c['id'] . ( $with_name ? 'l' : 'v' ) ) . '" name="days" data-nb-autosubmit title="' . esc_attr( Nodebook_Followup::snooze_strict() ? __( 'Take them off the list until the date. A new inquiry brings them back earlier.', 'nodebook' ) : __( 'Take them off the list until the date. New interest or a new inquiry brings them back earlier.', 'nodebook' ) ) . '"><option value="">' . esc_html__( 'Snooze…', 'nodebook' ) . '</option>';
		foreach ( Nodebook_Followup::snoozes() as $days => $label ) {
			echo '<option value="' . esc_attr( $days ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select><noscript><button class="button button-small">' . esc_html__( 'Snooze', 'nodebook' ) . '</button></noscript></form></div>';
		echo $with_name ? '</li>' : '</div>';
	}

	/** "Last contact: Called · No answer, 3 days ago" and "Next: Send the quote · Tomorrow". */
	public static function context_lines( array $extra ) {
		if ( ! empty( $extra['last'] ) ) {
			$who = ! empty( $extra['last']['user_id'] ) && Nodebook_Team::is_team() ? Nodebook_Team::name( (int) $extra['last']['user_id'] ) : '';
			echo '<span class="nb-follow__why nb-follow__last">' . esc_html__( 'Last contact:', 'nodebook' ) . ' ' . esc_html( $extra['last']['title'] ) . ( '' !== $who ? ' · ' . esc_html( $who ) : '' ) . ' · ' . wp_kses( Nodebook_Admin::ago( $extra['last']['created_at'] ), Nodebook_Admin::KSES ) . '</span>';
		}
		if ( ! empty( $extra['next'] ) ) {
			$t = $extra['next'];
			echo '<span class="nb-follow__why nb-follow__next' . ( Nodebook_Tasks::is_overdue( $t ) ? ' is-overdue' : '' ) . '">' . esc_html__( 'Next:', 'nodebook' ) . ' ' . esc_html( $t['title'] ) . ' · ' . esc_html( Nodebook_Tasks::due_label( $t['due_at'] ) ) . ( Nodebook_Team::is_team() && $t['assignee_id'] ? ' · ' . esc_html( Nodebook_Team::name( (int) $t['assignee_id'] ) ) : '' ) . '</span>';
		}
	}

	/**
	 * Call / WhatsApp / Email buttons, plus a reply-template picker that rewrites the WhatsApp and email text.
	 *
	 * @param array  $c     Contact.
	 * @param string $size  Extra button class.
	 * @param bool   $log   Add data-nb-log (profile: tapping a button readies the log form).
	 */
	public static function action_buttons( array $c, $size = '', $log = false ) {
		$actions = Nodebook_Followup::actions( $c );
		foreach ( $actions as $a ) {
			$external = 0 === strpos( $a['url'], 'http' );
			$compose  = array();
			if ( 'email' === $a['kind'] ) {
				// With JavaScript the email button opens Nodebook's own compose sheet; without, the mail app.
				$topic   = Nodebook_Followup::topic( (int) $c['id'] );
				$compose = array(
					'data-nb-compose' => (string) (int) $c['id'],
					'data-to'         => (string) $c['email'],
					'data-name'       => Nodebook_Contacts::display_name( $c ),
					'data-first-name' => trim( (string) $c['first_name'] ),
					'data-item'       => $topic ? $topic['title'] : '',
					'data-subject'    => $topic ? $topic['title'] : get_bloginfo( 'name' ),
					'data-body'       => Nodebook_Followup::message( $c ),
					'data-warn'       => Nodebook_Email::warning( $c ),
				);
				$log     = false;
			}
			$attrs = '';
			foreach ( array_filter( $compose, 'strlen' ) as $k => $v ) {
				$attrs .= ' ' . sanitize_key( $k ) . '="' . esc_attr( $v ) . '"';
			}
			$icon     = array(
				'call'     => 'phone',
				'whatsapp' => 'message',
				'email'    => 'mail',
			)[ $a['kind'] ] ?? '';
			if ( 'tile' === $size ) {
				echo '<a class="nb-tilebtn nb-act nb-act--' . esc_attr( $a['kind'] ) . '"' . ( $log ? ' data-nb-log="' . esc_attr( $a['kind'] ) . '"' : '' ) . wp_kses_post( $attrs ) . ' href="' . esc_url( $a['url'], array( 'tel', 'mailto', 'https' ) ) . '"' . ( $external ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . wp_kses( Nodebook_Icons::svg( $icon ? $icon : 'external', 22 ), Nodebook_Icons::kses() ) . '<span>' . esc_html( $a['label'] ) . '</span></a>';
				continue;
			}
			$round    = 'button-small' === $size && $icon;
			echo '<a class="button ' . esc_attr( $size ) . ' nb-act nb-act--' . esc_attr( $a['kind'] ) . ( $round ? ' nb-act--round' : '' ) . '"' . ( $log ? ' data-nb-log="' . esc_attr( $a['kind'] ) . '"' : '' ) . wp_kses_post( $attrs ) . ' href="' . esc_url( $a['url'], array( 'tel', 'mailto', 'https' ) ) . '"' . ( $external ? ' target="_blank" rel="noopener noreferrer"' : '' ) . ( $round ? ' title="' . esc_attr( $a['label'] ) . '"' : '' ) . '>' . ( $round ? wp_kses( Nodebook_Icons::svg( $icon, 17 ), Nodebook_Icons::kses() ) . '<span class="screen-reader-text">' . esc_html( $a['label'] ) . '</span>' : esc_html( $a['label'] ) ) . '</a>';
		}
		$templates = Nodebook_Followup::templates();
		$kinds     = wp_list_pluck( $actions, 'kind' );
		if ( $templates && ( in_array( 'whatsapp', $kinds, true ) || in_array( 'email', $kinds, true ) ) ) {
			$topic = Nodebook_Followup::topic( (int) $c['id'] );
			$uid   = 'nb-tpl-' . (int) $c['id'] . '-' . wp_rand( 100, 999 );
			echo '<label class="screen-reader-text" for="' . esc_attr( $uid ) . '">' . esc_html__( 'Reply template', 'nodebook' ) . '</label><select id="' . esc_attr( $uid ) . '" class="nb-template-pick" data-nb-template data-first-name="' . esc_attr( trim( (string) $c['first_name'] ) ) . '" data-item="' . esc_attr( $topic ? $topic['title'] : '' ) . '"><option value="">' . esc_html__( 'Template…', 'nodebook' ) . '</option>';
			foreach ( $templates as $i => $tpl ) {
				echo '<option value="' . esc_attr( $i ) . '">' . esc_html( $tpl['name'] ) . '</option>';
			}
			echo '</select>';
		}
	}

	public static function followed_up() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_followed_up_' . $id );
		Nodebook_Followup::mark_done( $id, get_current_user_id() );
		$back = isset( $_POST['back'] ) && 'view' === sanitize_key( wp_unslash( $_POST['back'] ) ) ? Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) ) : Nodebook_Admin::url( 'nodebook-today' );
		Nodebook_Admin::redirect( $back, 'followed' );
	}

	public static function snooze() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_snooze_' . $id );
		$days = isset( $_POST['days'] ) ? absint( $_POST['days'] ) : 0;
		$ok   = Nodebook_Followup::snooze( $id, $days, get_current_user_id() );
		$back = isset( $_POST['back'] ) && 'view' === sanitize_key( wp_unslash( $_POST['back'] ) ) ? Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) ) : Nodebook_Admin::url( 'nodebook-today' );
		Nodebook_Admin::redirect( $back, $ok ? 'snoozed' : '' );
	}

	/** Pinned facts: what you should know before you call (kept apart from the timeline). */
	public static function pin() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_pin_' . $id );
		if ( Nodebook_Contacts::get( $id ) ) {
			$text = isset( $_POST['pinned'] ) ? sanitize_textarea_field( wp_unslash( $_POST['pinned'] ) ) : '';
			Nodebook_Contacts::update( $id, array( 'pinned' => $text ) );
		}
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) ), 'saved' );
	}

	private static function pin_box( array $c ) {
		$id   = (int) $c['id'];
		$text = trim( (string) ( $c['pinned'] ?? '' ) );
		echo '<details class="nb-pin' . ( '' === $text ? ' nb-pin--empty' : '' ) . '"><summary>';
		if ( '' === $text ) {
			echo '<span class="nb-pin__add">' . esc_html__( '+ Pin a fact', 'nodebook' ) . '</span>';
		} else {
			echo '<span class="nb-pin__text">' . nl2br( esc_html( $text ) ) . '</span> <span class="nb-pin__edit">' . esc_html__( 'Edit', 'nodebook' ) . '</span>';
		}
		echo '</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_pin"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'nodebook_pin_' . $id );
		echo '<label class="screen-reader-text" for="nb-pin-' . esc_attr( $id ) . '">' . esc_html__( 'Pinned fact', 'nodebook' ) . '</label><textarea id="nb-pin-' . esc_attr( $id ) . '" name="pinned" rows="2" maxlength="500" placeholder="' . esc_attr__( 'What to know before you call: “Travels with two kids”, “Decides with her partner”, “Budget around 400k”…', 'nodebook' ) . '">' . esc_textarea( $text ) . '</textarea><p><button class="button button-small button-primary">' . esc_html__( 'Save', 'nodebook' ) . '</button></p></form></details>';
	}

	public static function owner() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_owner_' . $id );
		$owner = isset( $_POST['owner'] ) ? absint( $_POST['owner'] ) : 0;
		if ( 0 === $owner || isset( Nodebook_Team::users()[ $owner ] ) ) {
			Nodebook_Contacts::update( $id, array( 'owner_id' => $owner ) );
		}
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) ), 'saved' );
	}

	public static function clear_reminder() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_clear_reminder_' . $id );
		Nodebook_Followup::remind( $id, '' );
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) ), 'saved' );
	}

	/** Log what happened (note, call, WhatsApp, email, meeting) and when to follow up next. */
	/** Log what happened (with how it went) and plan the next step in one go. */
	private static function log_card( array $c ) {
		$id      = (int) $c['id'];
		$options = array( 'note' => __( 'Note', 'nodebook' ) ) + Nodebook_Followup::channels();
		$team    = Nodebook_Team::users();
		echo '<div class="nb-card nb-log" id="nb-log"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-nb-logform><input type="hidden" name="action" value="nodebook_add_note"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'nodebook_add_note_' . $id );
		echo '<fieldset class="nb-log__kinds"><legend class="screen-reader-text">' . esc_html__( 'What happened', 'nodebook' ) . '</legend>';
		foreach ( $options as $k => $label ) {
			echo '<label class="nb-chip"><input type="radio" name="channel" value="' . esc_attr( $k ) . '"' . checked( 'note', $k, false ) . '><span>' . esc_html( $label ) . '</span></label>';
		}
		echo '</fieldset><div class="nb-log__outcome" data-nb-outcome hidden><label for="nb-outcome">' . esc_html__( 'How did it go?', 'nodebook' ) . '</label> <select id="nb-outcome" name="outcome"><option value="">—</option>';
		foreach ( Nodebook_Followup::outcomes() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></div>';
		echo '<label class="screen-reader-text" for="nb-note">' . esc_html__( 'Details', 'nodebook' ) . '</label><textarea id="nb-note" name="note" rows="2" placeholder="' . esc_attr( Nodebook_Team::is_team() ? __( 'What was said or agreed? Type @ to mention a teammate.', 'nodebook' ) : __( 'What was said or agreed? (optional for calls, WhatsApp, email and meetings)', 'nodebook' ) ) . '" data-nb-mention></textarea>';
		echo '<div class="nb-log__next"><label for="nb-next">' . esc_html__( 'Next step', 'nodebook' ) . '</label> <input type="text" id="nb-next" name="task_title" maxlength="190" placeholder="' . esc_attr__( 'e.g. Send the quote (optional)', 'nodebook' ) . '"> ';
		echo '<label class="screen-reader-text" for="nb-remind">' . esc_html__( 'When', 'nodebook' ) . '</label><select id="nb-remind" name="remind" data-nb-remind><option value="">' . esc_html__( 'No date', 'nodebook' ) . '</option>';
		foreach ( Nodebook_Tasks::presets() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input type="date" name="remind_date" class="nb-remind-date" min="' . esc_attr( wp_date( 'Y-m-d' ) ) . '" aria-label="' . esc_attr__( 'Date', 'nodebook' ) . '">';
		if ( Nodebook_Team::is_team() ) {
			echo ' <label class="screen-reader-text" for="nb-assignee">' . esc_html__( 'For', 'nodebook' ) . '</label><select id="nb-assignee" name="assignee">';
			foreach ( $team as $uid => $uname ) {
				echo '<option value="' . esc_attr( $uid ) . '"' . selected( get_current_user_id(), $uid, false ) . '>' . esc_html( $uname ) . '</option>';
			}
			echo '</select>';
		}
		echo ' <button class="button button-primary">' . esc_html__( 'Save', 'nodebook' ) . '</button></div></form>';
		if ( ! empty( $c['remind_at'] ) ) {
			$ts  = strtotime( $c['remind_at'] . ' UTC' );
			$due = $ts <= time();
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-reminder' . ( $due ? ' is-due' : '' ) . '"><input type="hidden" name="action" value="nodebook_clear_reminder"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
			wp_nonce_field( 'nodebook_clear_reminder_' . $id );
			echo '<span class="dashicons dashicons-clock" aria-hidden="true"></span> ' . esc_html(
				$due
					/* translators: %s: date */
					? sprintf( __( 'Back on the list since %s', 'nodebook' ), wp_date( get_option( 'date_format' ), $ts ) )
					/* translators: %s: date */
					: sprintf( __( 'Snoozed until %s', 'nodebook' ), wp_date( get_option( 'date_format' ), $ts ) )
			) . ' <button class="button-link">' . esc_html__( 'Remove', 'nodebook' ) . '</button></form>';
		}
		echo '</div>';
	}

	/** Open tasks (with Done and an outcome), a quick "add task", and what was done. */
	private static function tasks_card( array $c ) {
		$id    = (int) $c['id'];
		$tasks = Nodebook_Tasks::for_contact( $id );
		$team  = Nodebook_Team::users();
		echo '<div class="nb-card nb-tasks" id="nb-tasks"><div class="nb-card__head"><h3>' . esc_html__( 'Tasks', 'nodebook' ) . ( $tasks['open'] ? ' <span class="nb-count">' . esc_html( number_format_i18n( count( $tasks['open'] ) ) ) . '</span>' : '' ) . '</h3></div>';
		if ( $tasks['open'] ) {
			echo '<ul class="nb-tasklist">';
			foreach ( $tasks['open'] as $t ) {
				self::task_item( $t, false );
			}
			echo '</ul>';
		} else {
			echo '<p class="nb-muted">' . esc_html__( 'No open tasks. Plan the next step below or when you log a call.', 'nodebook' ) . '</p>';
		}
		echo '<details class="nb-task-add"><summary>' . esc_html__( 'Add a task', 'nodebook' ) . '</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_task"><input type="hidden" name="op" value="add"><input type="hidden" name="contact" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'nodebook_task' );
		echo '<label class="screen-reader-text" for="nb-task-title">' . esc_html__( 'Task', 'nodebook' ) . '</label><input type="text" id="nb-task-title" name="title" maxlength="190" required placeholder="' . esc_attr__( 'What needs to happen?', 'nodebook' ) . '"> ';
		echo '<label class="screen-reader-text" for="nb-task-due">' . esc_html__( 'When', 'nodebook' ) . '</label><select id="nb-task-due" name="due" data-nb-remind>';
		foreach ( array( '' => __( 'No date', 'nodebook' ) ) + Nodebook_Tasks::presets() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( 'tomorrow', $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input type="date" name="date" class="nb-remind-date" min="' . esc_attr( wp_date( 'Y-m-d' ) ) . '" aria-label="' . esc_attr__( 'Date', 'nodebook' ) . '">';
		if ( Nodebook_Team::is_team() ) {
			echo ' <label class="screen-reader-text" for="nb-task-who">' . esc_html__( 'For', 'nodebook' ) . '</label><select id="nb-task-who" name="assignee">';
			foreach ( $team as $uid => $uname ) {
				echo '<option value="' . esc_attr( $uid ) . '"' . selected( (int) ( $c['owner_id'] ? $c['owner_id'] : get_current_user_id() ), $uid, false ) . '>' . esc_html( $uname ) . '</option>';
			}
			echo '</select>';
		}
		echo ' <button class="button button-primary">' . esc_html__( 'Add', 'nodebook' ) . '</button></form></details>';
		if ( $tasks['done'] ) {
			echo '<details class="nb-task-done"><summary>' . esc_html(
				/* translators: %s: number */
				sprintf( _n( '%s done', '%s done', count( $tasks['done'] ), 'nodebook' ), number_format_i18n( count( $tasks['done'] ) ) )
			) . '</summary><ul class="nb-tasklist">';
			foreach ( $tasks['done'] as $t ) {
				self::task_item( $t, false );
			}
			echo '</ul></details>';
		}
		echo '</div>';
	}

	/**
	 * One task: title, due, assignee; Done (with outcome), reschedule, delete. On Today the contact name leads.
	 *
	 * @param array $t        Task row (with first_name/last_name/email when $with_who).
	 * @param bool  $with_who Show whose task it is (Today).
	 */
	public static function task_item( array $t, $with_who ) {
		$id   = (int) $t['id'];
		$done = ! empty( $t['done_at'] );
		$team = Nodebook_Team::is_team();
		echo '<li class="nb-task' . ( $done ? ' is-done' : '' ) . ( Nodebook_Tasks::is_overdue( $t ) ? ' is-overdue' : '' ) . '"><div class="nb-task__what"><strong>' . esc_html( $t['title'] ) . '</strong>';
		$meta = array();
		if ( $done ) {
			/* translators: %s: date */
			$meta[] = sprintf( __( 'Done %s', 'nodebook' ), wp_date( 'j M', strtotime( $t['done_at'] . ' UTC' ) ) ) . ( '' !== (string) $t['outcome'] ? ' · ' . $t['outcome'] : '' );
		} else {
			$meta[] = Nodebook_Tasks::due_label( $t['due_at'] );
		}
		if ( $team && $t['assignee_id'] ) {
			$meta[] = Nodebook_Team::name( (int) $t['assignee_id'] );
		}
		echo '<span class="nb-task__meta">' . esc_html( implode( ' · ', $meta ) ) . '</span></div><div class="nb-task__do">';
		$form = static function ( $op, $inner, $class = '' ) use ( $id ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $class ) . '"><input type="hidden" name="action" value="nodebook_task"><input type="hidden" name="op" value="' . esc_attr( $op ) . '"><input type="hidden" name="task" value="' . esc_attr( $id ) . '">';
			wp_nonce_field( 'nodebook_task' );
			echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts by the callers below.
			echo '</form>';
		};
		if ( $done ) {
			$form( 'reopen', '<button class="button-link">' . esc_html__( 'Reopen', 'nodebook' ) . '</button>' );
		} else {
			$form( 'done', '<label class="screen-reader-text" for="nb-out-' . esc_attr( $id ) . '">' . esc_html__( 'Outcome', 'nodebook' ) . '</label><input type="text" id="nb-out-' . esc_attr( $id ) . '" name="outcome" class="nb-task__outcome" maxlength="190" placeholder="' . esc_attr__( 'Outcome (optional)', 'nodebook' ) . '"> <button class="button button-small button-primary">' . esc_html__( 'Done', 'nodebook' ) . '</button>', 'nb-task__done' );
			$opts = '<option value="">' . esc_html__( 'Move to…', 'nodebook' ) . '</option>';
			foreach ( array( 'tomorrow', '3days', 'week', '2weeks' ) as $k ) {
				$opts .= '<option value="' . esc_attr( $k ) . '">' . esc_html( Nodebook_Tasks::presets()[ $k ] ) . '</option>';
			}
			$form( 'move', '<label class="screen-reader-text" for="nb-move-' . esc_attr( $id ) . '">' . esc_html__( 'Reschedule', 'nodebook' ) . '</label><select id="nb-move-' . esc_attr( $id ) . '" name="due" data-nb-autosubmit class="nb-task__move">' . $opts . '</select>' );
		}
		$form( 'delete', '<button class="nb-icon-btn nb-icon-btn--danger nb-confirm" title="' . esc_attr__( 'Delete task', 'nodebook' ) . '" aria-label="' . esc_attr__( 'Delete task', 'nodebook' ) . '">' . wp_kses( Nodebook_Icons::svg( 'trash', 15 ), Nodebook_Icons::kses() ) . '</button>' );
		echo '</div></li>';
	}

	/** Task actions: add, done, reopen, move, delete. */
	public static function task_action() {
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_task' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified just above.
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id   = isset( $_POST['task'] ) ? absint( $_POST['task'] ) : 0;
		$back = wp_get_referer() ? wp_get_referer() : Nodebook_Admin::url( 'nodebook-today' );
		// Only tasks and contacts this person may see (people limited to their own contacts).
		if ( 'add' !== $op && ! self::can_touch_task( $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
		}
		switch ( $op ) {
			case 'add':
				$cid  = isset( $_POST['contact'] ) ? absint( $_POST['contact'] ) : 0;
				$deal = isset( $_POST['deal'] ) ? Nodebook_Deals::get( absint( $_POST['deal'] ) ) : null;
				if ( ( $cid && ! Nodebook_Team::can_see( $cid ) ) || ( $deal && ! Nodebook_Deals::can_see( $deal ) ) ) {
					wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
				}
				$team = Nodebook_Team::users();
				$who  = isset( $_POST['assignee'] ) ? absint( $_POST['assignee'] ) : get_current_user_id();
				Nodebook_Tasks::add(
					$cid,
					isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
					array(
						'due_at'      => Nodebook_Tasks::due_from( isset( $_POST['due'] ) ? sanitize_key( wp_unslash( $_POST['due'] ) ) : '', isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '' ),
						'assignee_id' => isset( $team[ $who ] ) ? $who : get_current_user_id(),
						'deal_id'     => isset( $_POST['deal'] ) ? absint( $_POST['deal'] ) : 0,
					)
				);
				break;
			case 'done':
				Nodebook_Tasks::complete( $id, isset( $_POST['outcome'] ) ? sanitize_text_field( wp_unslash( $_POST['outcome'] ) ) : '' );
				break;
			case 'reopen':
				Nodebook_Tasks::reopen( $id );
				break;
			case 'move':
				$due = Nodebook_Tasks::due_from( isset( $_POST['due'] ) ? sanitize_key( wp_unslash( $_POST['due'] ) ) : '' );
				if ( $due ) {
					Nodebook_Tasks::update( $id, array( 'due_at' => $due ) );
				}
				break;
			case 'delete':
				Nodebook_Tasks::delete( $id );
				break;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		Nodebook_Admin::redirect( remove_query_arg( 'nb_notice', $back ), 'saved' );
	}

	/** May the current person change this task? */
	private static function can_touch_task( $id ) {
		$task = Nodebook_Tasks::get( (int) $id );
		if ( ! $task ) {
			return false;
		}
		if ( ! Nodebook_Team::restricted() ) {
			return true;
		}
		return $task['contact_id'] ? Nodebook_Team::can_see( (int) $task['contact_id'] ) : (int) $task['assignee_id'] === get_current_user_id();
	}

	public static function hide_setup() {
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_hide_setup' );
		update_user_meta( get_current_user_id(), Nodebook_Setup::HIDE, 1 );
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-today' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Profile
	 * ------------------------------------------------------------------ */

	private static function view( $id ) {
		$c = Nodebook_Contacts::get( $id );
		if ( ! $c ) {
			wp_die( esc_html__( 'Contact not found.', 'nodebook' ) );
		}
		// Orders counted but missing from the timeline (customer existed before Nodebook)? Import them once a day.
		if ( (int) $c['orders_count'] && $c['email'] && Nodebook_Woocommerce::active() && ! get_transient( 'nodebook_hist_' . $id ) ) {
			set_transient( 'nodebook_hist_' . $id, 1, DAY_IN_SECONDS );
			if ( Nodebook_Activities::count_type( $id, 'order' ) < (int) $c['orders_count'] && Nodebook_Woocommerce::history( $id, $c['email'] ) ) {
				$c = Nodebook_Contacts::get( $id );
			}
		}
		$company = $c['company_id'] ? Nodebook_Companies::get( $c['company_id'] ) : null;
		$name    = Nodebook_Contacts::display_name( $c );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$limit = isset( $_GET['tl'] ) ? min( 5000, absint( $_GET['tl'] ) ) : 150;
		$rows  = Nodebook_Activities::for_contact( $id, $limit );
		$total = Nodebook_Activities::count_for_contact( $id );
		$items = Nodebook_Activities::group( $rows );

		Nodebook_Admin::header(
			Nodebook_Contacts::display_name( $c ),
			array(
				__( '← All contacts', 'nodebook' ) => Nodebook_Admin::url( 'nodebook' ),
				__( 'Edit', 'nodebook' )         => Nodebook_Admin::url( 'nodebook', array( 'action' => 'edit', 'id' => $id ) ),
			),
			array( 'hide_title' => true )
		);
		$journey = Nodebook_Report::journey( $c );
		$status = Nodebook_Fields::statuses()[ $c['status'] ] ?? $c['status'];
		?>
		<?php
		self::hero( $c, $company, $name, $status );
		Nodebook_Admin_Node::tip( Nodebook_Node::on() ? Nodebook_Node::contact_tip( $c ) : null );
		?>
		<div class="nb-profile nb-profile--side-right">
			<aside class="nb-col nb-col--side">
				<?php self::details_card( $c ); ?>
				<?php self::consent_card( $c ); ?>

				<?php if ( $c['meta'] ) : ?>
					<div class="nb-card">
						<div class="nb-card__head"><h3><?php esc_html_e( 'Other form fields', 'nodebook' ); ?></h3>
						<?php if ( current_user_can( 'manage_options' ) ) : ?>
							<a href="<?php echo esc_url( Nodebook_Admin::url( 'nodebook-fields' ) . '#nb-found' ); ?>" title="<?php esc_attr_e( 'Turn these into fields you can filter and segment on', 'nodebook' ); ?>"><?php esc_html_e( 'Make fields', 'nodebook' ); ?></a>
						<?php endif; ?></div>
						<dl class="nb-dl">
							<?php foreach ( $c['meta'] as $k => $v ) : ?>
								<dt><?php echo esc_html( $k ); ?></dt><dd><?php echo nl2br( esc_html( $v ) ); ?></dd>
							<?php endforeach; ?>
						</dl>
					</div>
				<?php endif; ?>

				<?php
				$member = array_map( 'intval', wp_list_pluck( Nodebook_Segments::for_contact( $id ), 'id' ) );
				$all    = Nodebook_Segments::all( 'static' );
				?>
				<div class="nb-card nb-lists" id="nb-lists">
					<h3><?php esc_html_e( 'Lists', 'nodebook' ); ?></h3>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nb-lists__form" data-nb-lists data-id="<?php echo esc_attr( $id ); ?>">
						<input type="hidden" name="action" value="nodebook_contact_segs">
						<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
						<?php wp_nonce_field( 'nodebook_contact_segs_' . $id ); ?>
						<?php if ( $all ) : ?>
						<div class="nb-chips">
							<?php foreach ( $all as $s ) : ?>
								<label class="nb-chip"><input type="checkbox" name="segments[]" value="<?php echo esc_attr( $s['id'] ); ?>" <?php checked( in_array( (int) $s['id'], $member, true ) ); ?>><span><?php echo esc_html( $s['name'] ); ?></span></label>
							<?php endforeach; ?>
						</div>
						<noscript><p><button class="button button-small"><?php esc_html_e( 'Save lists', 'nodebook' ); ?></button></p></noscript>
						<?php else : ?>
						<p class="nb-muted nb-lists__empty"><?php esc_html_e( 'Group people by hand, for example “VIP” or “Newsletter”. Tap a list to add or remove them.', 'nodebook' ); ?></p>
						<?php endif; ?>
						<div class="nb-lists__new">
							<label class="screen-reader-text" for="nb-new-list"><?php esc_html_e( 'New list', 'nodebook' ); ?></label>
							<input type="text" id="nb-new-list" name="new_list" maxlength="190" placeholder="<?php esc_attr_e( 'New list…', 'nodebook' ); ?>" autocomplete="off">
							<button class="button button-small" name="add_new" value="1"><?php esc_html_e( 'Add', 'nodebook' ); ?></button>
						</div>
						<p class="nb-lists__status nb-muted" role="status" aria-live="polite"></p>
					</form>
				</div>

				<?php
				$others = Nodebook_Contacts::emails( $id );
				if ( count( $others ) > 1 ) :
					?>
					<div class="nb-card">
						<h3><?php esc_html_e( 'Also known as', 'nodebook' ); ?></h3>
						<ul class="nb-people"><?php foreach ( array_slice( $others, 1 ) as $e ) : ?><li><?php echo esc_html( $e ); ?></li><?php endforeach; ?></ul>
					</div>
				<?php endif; ?>

				<?php if ( Nodebook_Team::can_delete() ) : ?>
				<details class="nb-card nb-more">
					<summary><?php esc_html_e( 'More actions', 'nodebook' ); ?></summary>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nb-more__block">
						<input type="hidden" name="action" value="nodebook_merge">
						<input type="hidden" name="keep" value="<?php echo esc_attr( $id ); ?>">
						<?php wp_nonce_field( 'nodebook_merge' ); ?>
						<label class="nb-more__label" for="nb-merge-other"><?php esc_html_e( 'Merge a duplicate into this contact', 'nodebook' ); ?></label>
						<input type="text" id="nb-merge-other" name="other" required autocomplete="off" data-1p-ignore data-lpignore="true" data-nb-pick="contact" data-nb-no-new data-nb-exclude="<?php echo esc_attr( $id ); ?>" placeholder="<?php esc_attr_e( 'Name, email or ID', 'nodebook' ); ?>" aria-describedby="nb-merge-help nb-merge-note">
						<span class="nb-muted nb-pick__help" id="nb-merge-help" data-nb-pick-help></span>
						<p class="nb-muted" id="nb-merge-note"><?php esc_html_e( 'Its timeline, segments, fields and email move here. This cannot be undone.', 'nodebook' ); ?></p>
						<button class="button nb-side-btn nb-confirm"><?php esc_html_e( 'Merge', 'nodebook' ); ?></button>
					</form>
					<div class="nb-more__block nb-more__danger">
						<span class="nb-more__label"><?php esc_html_e( 'Delete this contact', 'nodebook' ); ?></span>
						<p class="nb-muted"><?php esc_html_e( 'Removes them and their whole timeline for good.', 'nodebook' ); ?></p>
						<a class="button nb-side-btn nb-btn-danger nb-confirm" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nodebook_delete_contact&id=' . $id ), 'nodebook_delete_contact_' . $id ) ); ?>"><?php esc_html_e( 'Delete contact', 'nodebook' ); ?></a>
					</div>
				</details>
				<?php endif; ?>
				<?php do_action( 'nodebook_contact_sidebar', $c ); ?>
			</aside>

			<section class="nb-col nb-col--main">
				<?php
				if ( Nodebook_Followup::is_due( $c ) ) {
					self::followup_row( $c, false );
				}
				?>
				<?php self::journey_card( $journey, $c ); ?>
				<?php self::interests_card( $id ); ?>
				<?php self::tasks_card( $c ); ?>
				<?php Nodebook_Admin_Deals::contact_card( $c ); ?>
				<?php do_action( 'nodebook_contact_cards', $c ); ?>
				<?php self::log_card( $c ); ?>

				<div class="nb-card">
					<h3><?php esc_html_e( 'Timeline', 'nodebook' ); ?></h3>
					<?php if ( ! $items ) : ?>
						<p class="nb-muted"><?php esc_html_e( 'Nothing yet.', 'nodebook' ); ?></p>
					<?php endif; ?>
					<ol class="nb-timeline">
						<?php
						$day = '';
						foreach ( $items as $item ) {
							$label = self::day_label( $item['row']['created_at'] );
							if ( $label !== $day ) {
								$day = $label;
								echo '<li class="nb-tl-day">' . esc_html( $label ) . '</li>';
							}
							self::timeline_item( $item, $id );
						}
						?>
					</ol>
					<?php if ( $total > count( $rows ) ) : ?>
						<p><a class="button" href="<?php echo esc_url( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id, 'tl' => $limit + 300 ) ) ); ?>"><?php esc_html_e( 'Show older activity', 'nodebook' ); ?></a></p>
					<?php endif; ?>
				</div>
				<?php do_action( 'nodebook_contact_main', $c ); ?>
			</section>
		</div>
		<?php
		Nodebook_Admin::footer();
	}

	private static function journey_card( array $j, array $c ) {
		$fmt   = static function ( $gmt ) {
			return $gmt ? wp_date( get_option( 'date_format' ), strtotime( $gmt . ' UTC' ) ) : '';
		};
		$label = array(
			'form'        => __( 'First inquiry', 'nodebook' ),
			'order'       => __( 'First order', 'nodebook' ),
			'booking'     => __( 'First booking', 'nodebook' ),
			'appointment' => __( 'First appointment', 'nodebook' ),
		);
		$steps = array();
		if ( $j['has_source'] ) {
			$meta    = array_filter(
				array(
					$j['campaign'] ? sprintf( /* translators: %s: campaign */ __( 'Campaign: %s', 'nodebook' ), $j['campaign'] ) : '',
					$j['landing'] ? sprintf( /* translators: %s: landing page */ __( 'Landed on %s', 'nodebook' ), $j['landing'] ) : '',
					$fmt( $j['start'] ),
				)
			);
			$steps[] = array( __( 'Came from', 'nodebook' ), $j['source'], implode( ' · ', $meta ) );
		}
		if ( $j['conversion'] ) {
			$steps[] = array( $label[ $j['conversion']['type'] ] ?? __( 'Converted', 'nodebook' ), $j['conversion']['title'], $fmt( $j['conversion']['created_at'] ) );
			if ( $j['has_source'] ) {
				$days    = (float) $j['days'];
				$steps[] = array(
					__( 'Took', 'nodebook' ),
					$days < 1
						? __( 'Same day', 'nodebook' )
						/* translators: %s: number of days */
						: sprintf( _n( '%s day', '%s days', (int) ceil( $days ), 'nodebook' ), number_format_i18n( $days, $days < 10 && floor( $days ) !== $days ? 1 : 0 ) ),
					/* translators: %s: number of visits */
					sprintf( _n( '%s visit before converting', '%s visits before converting', (int) $j['visits_before'], 'nodebook' ), number_format_i18n( (int) $j['visits_before'] ) ),
				);
			}
		}
		if ( $j['first_order'] && ( ! $j['conversion'] || 'order' !== $j['conversion']['type'] ) ) {
			$steps[] = array( __( 'First order', 'nodebook' ), $j['first_order']['title'], $fmt( $j['first_order']['created_at'] ) );
		}
		$now = array();
		if ( (int) $c['orders_count'] ) {
			/* translators: 1: number of orders, 2: amount */
			$now[] = sprintf( _n( '%1$s order · %2$s', '%1$s orders · %2$s', (int) $c['orders_count'], 'nodebook' ), number_format_i18n( (int) $c['orders_count'] ), Nodebook_Report::money( $c['total_spent'] ) );
		}
		if ( (int) $c['visits_count'] ) {
			/* translators: %s: number of visits */
			$now[] = sprintf( _n( '%s visit', '%s visits', (int) $c['visits_count'], 'nodebook' ), number_format_i18n( (int) $c['visits_count'] ) );
		}
		if ( $now && count( $steps ) ) {
			$steps[] = array( __( 'So far', 'nodebook' ), implode( ' · ', $now ), '' );
		}
		echo '<div class="nb-card nb-journey"><h3>' . esc_html__( 'Journey', 'nodebook' ) . '</h3>';
		if ( ! $steps ) {
			echo '<p class="nb-muted">' . esc_html__( 'The journey fills in as they visit, inquire, book or buy.', 'nodebook' ) . '</p></div>';
			return;
		}
		echo '<ol class="nb-flow">';
		foreach ( $steps as $st ) {
			echo '<li><span class="nb-flow__k">' . esc_html( $st[0] ) . '</span><strong>' . esc_html( $st[1] ) . '</strong>' . ( '' !== $st[2] ? '<span class="nb-muted">' . esc_html( $st[2] ) . '</span>' : '' ) . '</li>';
		}
		echo '</ol>';
		if ( ! $j['has_source'] ) {
			echo '<p class="nb-muted nb-journey__note">' . esc_html__( 'Where they first came from is unknown: they arrived before Nodebook was installed or with cookies blocked.', 'nodebook' ) . '</p>';
		} elseif ( $j['referrer'] ) {
			echo '<p class="nb-muted nb-journey__note">' . esc_html__( 'Referring page:', 'nodebook' ) . ' ' . esc_html( $j['referrer'] ) . '</p>';
		}
		echo '</div>';
	}

	/** Who this is, how they are doing, and how to reach them — in one glance. */
	private static function hero( array $c, $company, $name, $status ) {
		$id   = (int) $c['id'];
		$sub  = array( Nodebook_Props::hidden( 'contact', 'job_title' ) ? '' : $c['job_title'] );
		if ( '' !== (string) $c['first_source'] ) {
			/* translators: %s: where they first came from, e.g. "Google · paid" */
			$sub[] = sprintf( __( 'First came via %s', 'nodebook' ), Nodebook_Attribution::label( $c['first_source'], $c['first_medium'] ) );
		}
		$sub = array_filter( $sub );
		echo '<div class="nb-card nb-hero"><div class="nb-hero__top">';
		echo Nodebook_Admin::avatar( $name, 'c' . $id, 'xl' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- avatar() escapes.
		echo '<div class="nb-hero__id"><h2>' . esc_html( $name ) . ( Nodebook_Alerts::is_hot( $c ) ? ' <span class="nb-pill nb-pill--hot" title="' . esc_attr__( 'Viewed a high-intent page in the last 7 days', 'nodebook' ) . '">' . esc_html__( 'hot', 'nodebook' ) . '</span>' : '' ) . '</h2><p class="nb-hero__sub">';
		if ( $company ) {
			echo '<a href="' . esc_url( Nodebook_Admin::url( 'nodebook-companies', array( 'action' => 'edit', 'id' => $company['id'] ) ) ) . '"><span class="dashicons dashicons-building" aria-hidden="true"></span>' . esc_html( $company['name'] ) . '</a>';
		}
		foreach ( $sub as $bit ) {
			echo '<span>' . esc_html( $bit ) . '</span>';
		}
		echo '</p>';
		self::pin_box( $c );
		echo '<div class="nb-hero__pickers"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-owner-form"><input type="hidden" name="action" value="nodebook_status"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'nodebook_status_' . $id );
		echo '<label for="nb-status-pick">' . esc_html__( 'Status', 'nodebook' ) . '</label> <select id="nb-status-pick" name="status" data-nb-autosubmit>';
		foreach ( Nodebook_Fields::statuses() as $slug => $label ) {
			echo '<option value="' . esc_attr( $slug ) . '"' . selected( $c['status'], $slug, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><noscript><button class="button button-small">' . esc_html__( 'Save', 'nodebook' ) . '</button></noscript></form>';
		$team = Nodebook_Team::users();
		if ( Nodebook_Team::is_team() ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-owner-form"><input type="hidden" name="action" value="nodebook_owner"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
			wp_nonce_field( 'nodebook_owner_' . $id );
			echo '<label for="nb-owner">' . esc_html__( 'Owner', 'nodebook' ) . '</label> <select id="nb-owner" name="owner" data-nb-autosubmit><option value="0">' . esc_html__( 'Unassigned', 'nodebook' ) . '</option>';
			foreach ( $team as $uid => $uname ) {
				echo '<option value="' . esc_attr( $uid ) . '"' . selected( (int) $c['owner_id'], $uid, false ) . '>' . esc_html( $uname ) . '</option>';
			}
			echo '</select><noscript><button class="button button-small">' . esc_html__( 'Save', 'nodebook' ) . '</button></noscript></form>';
		}
		echo '</div></div><div class="nb-hero__actions">';
		self::action_buttons( $c, 'tile', true );
		Nodebook_Reviews::buttons( $c, 'tile' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-watch"><input type="hidden" name="action" value="nodebook_watch"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'nodebook_watch_' . $id );
		echo '<button class="nb-tilebtn' . ( $c['watched'] ? ' is-watching' : '' ) . '" aria-pressed="' . ( $c['watched'] ? 'true' : 'false' ) . '" title="' . esc_attr__( 'Get an email when they come back', 'nodebook' ) . '">' . wp_kses( Nodebook_Icons::svg( 'bell', 22 ), Nodebook_Icons::kses() ) . '<span>' . ( $c['watched'] ? esc_html__( 'Watching', 'nodebook' ) : esc_html__( 'Watch', 'nodebook' ) ) . '</span></button></form>';
		echo '</div></div>';

		$stats = array(
			__( 'Visits', 'nodebook' )    => number_format_i18n( (int) $c['visits_count'] ),
			__( 'Last seen', 'nodebook' ) => $c['last_seen'] ? wp_kses( Nodebook_Admin::ago( $c['last_seen'] ), Nodebook_Admin::KSES ) : '<span class="nb-muted">' . esc_html__( 'not yet', 'nodebook' ) . '</span>',
		);
		if ( Nodebook_Woocommerce::active() || (int) $c['orders_count'] ) {
			$stats[ __( 'Orders', 'nodebook' ) ] = number_format_i18n( (int) $c['orders_count'] );
			$other = Nodebook_Conversions::others_label( $c['other_spent'] ?? '' );
			$stats[ __( 'Spent', 'nodebook' ) ]  = esc_html( Nodebook_Admin::money( $c['total_spent'] ) ) . ( '' !== $other ? '<span class="nb-muted nb-spent-other"> + ' . esc_html( $other ) . '</span>' : '' );
		}
		$stats[ __( 'Contact since', 'nodebook' ) ] = esc_html( wp_date( get_option( 'date_format' ), strtotime( $c['created_at'] . ' UTC' ) ) );
		echo '<dl class="nb-hero__stats">';
		foreach ( $stats as $label => $value ) {
			echo '<div><dt>' . esc_html( $label ) . '</dt><dd>' . wp_kses( $value, Nodebook_Admin::KSES ) . '</dd></div>';
		}
		echo '</dl>';
		self::insight_strip( $c );
		echo '</div>';
	}

	/** Node's read on this person: how likely they are to buy (and why), when to reach them, their buying rhythm. */
	private static function insight_strip( array $c ) {
		$cells = array();
		$x     = Nodebook_Insights::explain( $c );
		if ( null !== $x['score'] ) {
			$why  = $x['reasons'] ? '<ul>' . implode( '', array_map( static function ( $r ) { return '<li>' . esc_html( $r ) . '</li>'; }, $x['reasons'] ) ) . '</ul>' : '';
			$note = $x['learned'] ? __( 'Compared with the people who bought from you before.', 'nodebook' ) : __( 'Based on how small businesses usually sell. It learns from your own customers as sales come in.', 'nodebook' );
			$cells[] = '<details class="nb-insight nb-insight--score"><summary><span class="nb-insight__label">' . esc_html__( 'Likely to buy', 'nodebook' ) . '</span><span class="nb-insight__value">' . Nodebook_Insights::pill( $x['score'] ) . ' ' . esc_html( $x['label'] ) . '</span></summary><div class="nb-insight__why"><strong>' . esc_html__( 'Why', 'nodebook' ) . '</strong>' . $why . '<p class="nb-muted">' . esc_html( $note ) . '</p></div></details>';
		}
		$best = Nodebook_Insights::best_time( (int) $c['id'] );
		if ( $best ) {
			$cells[] = '<div class="nb-insight"><span class="nb-insight__label">' . esc_html__( 'Best time to reach', 'nodebook' ) . '</span><span class="nb-insight__value">' . esc_html( $best['text'] ) . ( $best['now'] ? ' <em class="nb-pill is-good">' . esc_html__( 'now', 'nodebook' ) . '</em>' : '' ) . '</span></div>';
		}
		$rhythm = Nodebook_Insights::reorder_of( (int) $c['id'] );
		if ( $rhythm ) {
			$cells[] = '<div class="nb-insight nb-insight--due"><span class="nb-insight__label">' . esc_html__( 'Due to reorder', 'nodebook' ) . '</span><span class="nb-insight__value">' . esc_html(
				sprintf(
					/* translators: 1: "every 6 weeks", 2: "9 weeks" */
					__( 'Buys %1$s · last %2$s ago', 'nodebook' ),
					Nodebook_Insights::every( $rhythm['every'] ),
					Nodebook_Insights::span( (int) floor( ( time() - strtotime( $rhythm['last'] . ' UTC' ) ) / DAY_IN_SECONDS ) )
				)
			) . '</span></div>';
		}
		if ( $cells ) {
			echo '<div class="nb-insights">' . implode( '', $cells ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		}
	}

	/** Contact details: only what is filled in, address as one line, codes as names. */
	private static function details_card( array $c ) {
		$rows = array();
		if ( $c['email'] ) {
			$rows[ __( 'Email', 'nodebook' ) ] = '<a href="mailto:' . esc_attr( $c['email'] ) . '">' . esc_html( $c['email'] ) . '</a>';
		}
		if ( $c['phone'] ) {
			$intl = Nodebook_Phone::international( $c['phone'], $c['country'] );
			$rows[ __( 'Phone', 'nodebook' ) ] = '<a href="tel:' . esc_attr( $intl ? '+' . $intl : preg_replace( '/[^0-9+]/', '', $c['phone'] ) ) . '">' . esc_html( Nodebook_Phone::display( $c['phone'], $c['country'] ) ) . '</a>';
		}
		$f = Nodebook_Fields::contact();
		if ( $c['website'] && empty( $f['website']['hidden'] ) ) {
			$rows[ $f['website']['label'] ] = '<a href="' . esc_url( $c['website'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $c['website'] ) ) ) . '</a>';
		}
		$addr = Nodebook_Admin::address_line( $c );
		if ( '' !== $addr && empty( $f['address']['hidden'] ) ) {
			$rows[ $f['address']['label'] ] = esc_html( $addr );
		}
		$vals = Nodebook_Props::values( 'contact', (int) $c['id'] );
		foreach ( Nodebook_Props::defs( 'contact' ) as $key => $def ) {
			if ( isset( $vals[ $key ] ) && '' !== $vals[ $key ] ) {
				$shown              = Nodebook_Props::display( $def, $vals[ $key ] );
				$rows[ $def['label'] ] = 'url' === $def['type'] ? '<a href="' . esc_url( $vals[ $key ] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( preg_replace( '#^https?://(www\.)?#', '', $shown ) ) . '</a>' : nl2br( esc_html( $shown ) );
			}
		}
		if ( $c['description'] && empty( $f['description']['hidden'] ) ) {
			$rows[ ! empty( $f['description']['default_label'] ) ? $f['description']['label'] : __( 'Notes', 'nodebook' ) ] = nl2br( esc_html( $c['description'] ) );
		}
		if ( $c['source'] && empty( $f['source']['hidden'] ) ) {
			$rows[ $f['source']['label'] ] = esc_html( $c['source'] );
		}
		if ( $c['wp_user_id'] && get_userdata( $c['wp_user_id'] ) ) {
			$rows[ __( 'WordPress user', 'nodebook' ) ] = '<a href="' . esc_url( get_edit_user_link( $c['wp_user_id'] ) ) . '">' . esc_html( get_userdata( $c['wp_user_id'] )->user_login ) . '</a>';
		}
		echo '<div class="nb-card"><div class="nb-card__head"><h3>' . esc_html__( 'Details', 'nodebook' ) . '</h3><a href="' . esc_url( Nodebook_Admin::url( 'nodebook', array( 'action' => 'edit', 'id' => $c['id'] ) ) ) . '">' . esc_html__( 'Edit', 'nodebook' ) . '</a></div><dl class="nb-dl nb-dl--stack">';
		foreach ( $rows as $label => $html ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>' . wp_kses_post( $html ) . '</dd>';
		}
		echo '</dl></div>';
	}

	/** Email consent: status, proof, and a manual change for when the person asks. */
	private static function consent_card( array $c ) {
		if ( empty( $c['email'] ) ) {
			return;
		}
		$id       = (int) $c['id'];
		$statuses = Nodebook_Subscription::statuses();
		$st       = (string) ( $c['email_status'] ?? '' );
		$pill     = '<span class="nb-pill nb-pill--email-' . esc_attr( '' === $st ? 'none' : $st ) . '">' . esc_html( $statuses[ $st ] ?? $st ) . '</span>';
		echo '<div class="nb-card nb-consent"><div class="nb-consent__head"><h3>' . esc_html__( 'Email consent', 'nodebook' ) . '</h3>' . $pill . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		$meta = array();
		if ( ! empty( $c['email_status_at'] ) ) {
			$meta[] = wp_kses( Nodebook_Admin::ago( $c['email_status_at'] ), Nodebook_Admin::KSES );
		}
		if ( ! empty( $c['consent_source'] ) ) {
			$meta[] = esc_html( $c['consent_source'] );
		}
		if ( $meta ) {
			echo '<p class="nb-consent__meta">' . implode( ' · ', $meta ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part escaped above.
		}
		$choices = array(
			'subscribed'   => __( 'They asked for your emails.', 'nodebook' ),
			''             => __( 'No answer either way yet.', 'nodebook' ),
			'unsubscribed' => __( 'Never email them marketing.', 'nodebook' ),
		);
		if ( ! isset( $choices[ $st ] ) ) {
			$choices[ $st ] = __( 'Set by your email service.', 'nodebook' );
		}
		echo '<details class="nb-consent__change"><summary>' . esc_html__( 'Change', 'nodebook' ) . '</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-consent__form">';
		echo '<input type="hidden" name="action" value="nodebook_email_status"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'nodebook_email_status_' . $id );
		echo '<fieldset class="nb-choice"><legend class="screen-reader-text">' . esc_html__( 'Email consent', 'nodebook' ) . '</legend>';
		foreach ( $choices as $k => $help ) {
			echo '<label class="nb-choice__row"><input type="radio" name="email_status" value="' . esc_attr( '' === $k ? 'none' : $k ) . '"' . checked( $st, $k, false ) . '><span><strong>' . esc_html( $statuses[ $k ] ?? $k ) . '</strong><span>' . esc_html( $help ) . '</span></span></label>';
		}
		echo '</fieldset>';
		echo '<label class="nb-consent__why" for="nb-email-why">' . esc_html__( 'Reason', 'nodebook' ) . '</label><input type="text" id="nb-email-why" name="why" autocomplete="off" data-1p-ignore data-lpignore="true" placeholder="' . esc_attr__( 'e.g. asked by phone', 'nodebook' ) . '">';
		echo '<p class="nb-muted nb-consent__note">' . esc_html__( 'Kept on the timeline with your name. Only subscribe someone who told you they want your emails.', 'nodebook' ) . '</p>';
		echo '<button class="button nb-side-btn">' . esc_html__( 'Save', 'nodebook' ) . '</button></form></details></div>';
	}

	public static function email_status() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_email_status_' . $id );
		$st  = isset( $_POST['email_status'] ) ? sanitize_key( wp_unslash( $_POST['email_status'] ) ) : '';
		$st  = 'none' === $st ? '' : $st;
		$why = isset( $_POST['why'] ) ? sanitize_text_field( wp_unslash( $_POST['why'] ) ) : '';
		Nodebook_Subscription::set(
			$id,
			$st,
			array(
				'source' => '' !== $why ? $why : __( 'Changed by hand', 'nodebook' ),
				'force'  => true,
			)
		);
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) ), 'saved' );
	}

	/** What they keep looking at: properties, listings, treatments, products. */
	private static function interests_card( $id ) {
		$items = Nodebook_Interests::for_contact( $id, 8 );
		$dates = Nodebook_Interests::dates_for_contact( $id );
		if ( ! $items && ! $dates ) {
			return;
		}
		echo '<div class="nb-card nb-interests"><h3>' . esc_html( Nodebook_Niche::get( 'interests' ) ) . '</h3>';
		if ( $items ) {
			echo '<ul class="nb-ints">';
			foreach ( $items as $it ) {
				echo '<li><div class="nb-ints__main"><a href="' . esc_url( $it['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $it['title'] ) . '</a>';
				if ( $it['converted'] ) {
					echo ' <span class="nb-pill nb-pill--ok">' . esc_html__( 'converted', 'nodebook' ) . '</span>';
				}
				if ( $it['attrs'] ) {
					$bits = array();
					foreach ( $it['attrs'] as $label => $value ) {
						$bits[] = $label . ': ' . $value;
					}
					echo '<span class="nb-muted nb-ints__attrs">' . esc_html( implode( ' · ', $bits ) ) . '</span>';
				}
				echo '</div><div class="nb-ints__meta"><strong>' . esc_html(
					/* translators: %s: number of views */
					sprintf( _n( '%s view', '%s views', $it['views'], 'nodebook' ), number_format_i18n( $it['views'] ) )
				) . '</strong> <span class="nb-muted">' . wp_kses( Nodebook_Admin::ago( $it['last'] ), Nodebook_Admin::KSES ) . '</span></div></li>';
			}
			echo '</ul>';
		}
		if ( $dates ) {
			echo '<p class="nb-dates"><span class="nb-muted">' . esc_html__( 'Dates searched:', 'nodebook' ) . '</span> ';
			$bits = array();
			foreach ( $dates as $d ) {
				$bits[] = '<span class="nb-chip-static">' . esc_html( Nodebook_Conversions::range_label( $d['in'], $d['out'] ) ) . ( $d['times'] > 1 ? ' <small>×' . esc_html( number_format_i18n( $d['times'] ) ) . '</small>' : '' ) . '</span>';
			}
			echo wp_kses_post( implode( ' ', $bits ) ) . '</p>';
		}
		echo '</div>';
	}

	/** "Today", "Yesterday", "Monday", or a date. */
	private static function day_label( $gmt ) {
		$ts    = strtotime( $gmt . ' UTC' );
		$day   = wp_date( 'Y-m-d', $ts );
		$today = wp_date( 'Y-m-d' );
		if ( $day === $today ) {
			return __( 'Today', 'nodebook' );
		}
		if ( wp_date( 'Y-m-d', strtotime( '-1 day' ) ) === $day ) {
			return __( 'Yesterday', 'nodebook' );
		}
		if ( time() - $ts < 6 * DAY_IN_SECONDS ) {
			return wp_date( 'l', $ts );
		}
		return wp_date( get_option( 'date_format' ), $ts );
	}

	private static function timeline_item( array $item, $contact_id ) {
		$r     = $item['row'];
		$types = Nodebook_Activities::types();
		$d     = isset( $r['data'] ) && is_array( $r['data'] ) ? $r['data'] : array();
		$time  = wp_date( get_option( 'time_format' ), strtotime( $r['created_at'] . ' UTC' ) );
		echo '<li class="nb-tl nb-tl--' . esc_attr( $r['type'] ) . '"><span class="nb-tl__dot">' . Nodebook_Admin::icon( 'touch' === $r['type'] && ! empty( $d['channel'] ) ? 'touch-' . $d['channel'] : $r['type'] ) . '</span><div class="nb-tl__body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon() escapes its class.
		echo '<div class="nb-tl__head"><strong>' . esc_html( $r['title'] ) . '</strong><span class="nb-tl__meta">' . esc_html( ( $types[ $r['type'] ] ?? $r['type'] ) . ' · ' . $time ) . '</span></div>';

		switch ( $r['type'] ) {
			case 'visit':
				if ( ! empty( $d['referrer'] ) ) {
					echo '<p class="nb-muted">' . esc_html__( 'Referrer:', 'nodebook' ) . ' ' . esc_html( $d['referrer'] ) . '</p>';
				}
				if ( $item['pages'] ) {
					echo '<ul class="nb-pages">';
					foreach ( $item['pages'] as $p ) {
						$path = isset( $p['data']['path'] ) ? (string) $p['data']['path'] : (string) wp_parse_url( (string) $p['url'], PHP_URL_PATH );
						echo '<li><span class="nb-pages__time">' . esc_html( wp_date( get_option( 'time_format' ), strtotime( $p['created_at'] . ' UTC' ) ) ) . '</span><a href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $p['title'] ) . '</a>' . ( '' !== $path && '/' !== $path ? ' <span class="nb-pages__path">' . esc_html( $path ) . '</span>' : '' ) . ( ! empty( $p['data']['intent'] ) ? ' <span class="nb-pill nb-pill--hot">' . esc_html__( 'intent', 'nodebook' ) . '</span>' : '' ) . '</li>';
					}
					echo '</ul>';
				}
				break;
			case 'form':
				if ( ! empty( $d['message'] ) ) {
					echo '<blockquote class="nb-quote">' . nl2br( esc_html( $d['message'] ) ) . '</blockquote>';
				}
				if ( ! empty( $d['fields'] ) ) {
					echo '<details><summary>' . esc_html__( 'All submitted fields', 'nodebook' ) . '</summary><dl class="nb-dl">';
					foreach ( (array) $d['fields'] as $k => $v ) {
						echo '<dt>' . esc_html( $k ) . '</dt><dd>' . nl2br( esc_html( (string) $v ) ) . '</dd>';
					}
					echo '</dl></details>';
				}
				if ( $r['url'] ) {
					echo '<p class="nb-muted">' . esc_html__( 'Sent from', 'nodebook' ) . ' <a href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( '' !== (string) wp_parse_url( $r['url'], PHP_URL_PATH ) ? (string) wp_parse_url( $r['url'], PHP_URL_PATH ) : $r['url'] ) . '</a></p>';
				}
				break;
			case 'order':
				if ( ! empty( $d['items'] ) ) {
					echo '<ul class="nb-items">';
					foreach ( (array) $d['items'] as $it ) {
						echo '<li>' . esc_html( ( (float) ( $it['qty'] ?? 1 ) ) . ' × ' . ( $it['name'] ?? '' ) ) . '</li>';
					}
					echo '</ul>';
				}
				if ( function_exists( 'wc_get_order' ) && $r['object_id'] ) {
					$order = wc_get_order( $r['object_id'] );
					if ( $order ) {
						echo '<p><a href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html__( 'Open order', 'nodebook' ) . '</a></p>';
					}
				}
				break;
			case 'booking':
			case 'appointment':
				$bits = array();
				if ( ! empty( $d['source'] ) ) {
					$bits[] = esc_html( $d['source'] );
				}
				if ( isset( $d['value'] ) ) {
					$bits[] = esc_html( Nodebook_Admin::money( $d['value'], $d['currency'] ?? '' ) );
				}
				if ( ! empty( $d['status'] ) ) {
					$bits[] = esc_html( $d['status'] );
				}
				if ( $bits ) {
					echo '<p class="nb-muted">' . implode( ' · ', $bits ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part escaped above.
				}
				if ( ! empty( $d['item'] ) && get_post( (int) $d['item'] ) ) {
					echo '<p><a href="' . esc_url( get_permalink( (int) $d['item'] ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( get_the_title( (int) $d['item'] ) ) . '</a></p>';
				}
				break;
			case 'click':
				if ( ! empty( $d['target'] ) ) {
					echo '<p class="nb-muted"><code>' . esc_html( $d['target'] ) . '</code>' . ( $r['url'] ? ' ' . esc_html__( 'on', 'nodebook' ) . ' <a href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) wp_parse_url( $r['url'], PHP_URL_PATH ) ) . '</a>' : '' ) . '</p>';
				}
				break;
			case 'touch':
				if ( ! empty( $d['text'] ) && wp_trim_words( $d['text'], 10, '…' ) !== $d['text'] ) {
					echo '<p>' . nl2br( esc_html( $d['text'] ) ) . '</p>';
				}
				$author = $r['user_id'] ? get_userdata( $r['user_id'] ) : null;
				if ( $author ) {
					echo '<p class="nb-muted">' . esc_html( $author->display_name ) . '</p>';
				}
				break;
			case 'auto':
				if ( ! empty( $d['subject'] ) ) {
					echo '<p><strong>' . esc_html( $d['subject'] ) . '</strong></p>';
				}
				if ( ! empty( $d['text'] ) ) {
					echo '<p class="nb-muted">' . nl2br( esc_html( wp_trim_words( $d['text'], 60, '…' ) ) ) . '</p>';
				}
				break;
			case 'email_out':
				if ( ! empty( $d['source'] ) ) {
					/* translators: %s: plugin name (WooCommerce, Amelia…) */
					echo '<p class="nb-muted">' . esc_html( sprintf( __( 'Sent by %s', 'nodebook' ), $d['source'] ) ) . '</p>';
				}
				break;
			case 'subscription':
				if ( ! empty( $d['text'] ) ) {
					/* translators: %s: the wording the person agreed to */
					echo '<blockquote class="nb-quote">' . esc_html( sprintf( __( 'Agreed to: “%s”', 'nodebook' ), $d['text'] ) ) . '</blockquote>';
				}
				$author = $r['user_id'] ? get_userdata( $r['user_id'] ) : null;
				if ( $author ) {
					/* translators: %s: user name */
					echo '<p class="nb-muted">' . esc_html( sprintf( __( 'Changed by %s', 'nodebook' ), $author->display_name ) ) . '</p>';
				}
				if ( $r['url'] ) {
					echo '<p class="nb-muted">' . esc_html__( 'Sent from', 'nodebook' ) . ' <a href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( '' !== (string) wp_parse_url( $r['url'], PHP_URL_PATH ) ? (string) wp_parse_url( $r['url'], PHP_URL_PATH ) : $r['url'] ) . '</a></p>';
				}
				break;
			case 'event':
				if ( ! empty( $d['details'] ) && is_array( $d['details'] ) ) {
					echo '<dl class="nb-dl">';
					foreach ( $d['details'] as $k => $v ) {
						echo '<dt>' . esc_html( (string) $k ) . '</dt><dd>' . esc_html( (string) $v ) . '</dd>';
					}
					echo '</dl>';
				}
				break;
			case 'note':
				echo '<p>' . nl2br( esc_html( $d['text'] ?? '' ) ) . '</p>';
				$author = $r['user_id'] ? get_userdata( $r['user_id'] ) : null;
				$del    = wp_nonce_url( admin_url( 'admin-post.php?action=nodebook_delete_note&note=' . $r['id'] . '&id=' . $contact_id ), 'nodebook_delete_note_' . $r['id'] );
				echo '<p class="nb-muted">' . ( $author ? esc_html( $author->display_name ) . ' · ' : '' ) . '<a href="' . esc_url( $del ) . '" class="nb-confirm">' . esc_html__( 'Delete note', 'nodebook' ) . '</a></p>';
				break;
		}
		do_action( 'nodebook_timeline_item', $r, $item );
		echo '</div></li>';
	}

	/* ------------------------------------------------------------------ *
	 * Add / edit
	 * ------------------------------------------------------------------ */

	private static function edit( $id ) {
		$c = $id ? Nodebook_Contacts::get( $id ) : null;
		if ( $id && ! $c ) {
			wp_die( esc_html__( 'Contact not found.', 'nodebook' ) );
		}
		$company = ( $c && $c['company_id'] ) ? Nodebook_Companies::get( $c['company_id'] ) : null;
		Nodebook_Admin::header(
			$c ? __( 'Edit contact', 'nodebook' ) : __( 'Add contact', 'nodebook' ),
			$c ? array( __( '← Back to profile', 'nodebook' ) => Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) ) ) : array()
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-card nb-form">';
		echo '<input type="hidden" name="action" value="nodebook_save_contact"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'nodebook_save_contact' );
		echo '<div class="nb-grid">';
		$journey_fields = array();
		foreach ( Nodebook_Fields::contact() as $key => $def ) {
			if ( ! empty( $def['readonly'] ) || ! empty( $def['hidden'] ) ) {
				continue;
			}
			if ( isset( $def['group'] ) && 'journey' === $def['group'] ) {
				$journey_fields[ $key ] = $def;
				continue;
			}
			if ( 'company' === $key ) {
				$value = $company ? $company['name'] : '';
			} elseif ( 'status' === $key && ! $c ) {
				$value = Nodebook_Settings::get( 'default_status' );
			} elseif ( 'source' === $key && ! $c ) {
				$value = __( 'Manual', 'nodebook' );
			} else {
				$value = $c ? $c[ $key ] : '';
			}
			Nodebook_Admin::field( 'contact[' . $key . ']', $key, $def, $value );
		}
		$vals = $c ? Nodebook_Props::values( 'contact', $id ) : array();
		foreach ( Nodebook_Props::defs( 'contact' ) as $key => $def ) {
			Nodebook_Admin::field( 'prop[' . $key . ']', $key, array_merge( $def, array( 'custom' => true ) ), $vals[ $key ] ?? '' );
		}
		echo '</div>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<p class="nb-muted nb-fields-link"><a href="' . esc_url( Nodebook_Admin::url( 'nodebook-fields' ) ) . '">' . esc_html__( 'Add, rename or hide fields', 'nodebook' ) . '</a></p>';
		}
		if ( $journey_fields ) {
			echo '<h3>' . esc_html__( 'First touch', 'nodebook' ) . '</h3><p class="nb-muted">' . esc_html__( 'Filled in automatically. Edit only to correct or for contacts you add by hand.', 'nodebook' ) . '</p><div class="nb-grid">';
			foreach ( $journey_fields as $key => $def ) {
				Nodebook_Admin::field( 'contact[' . $key . ']', $key, $def, $c ? $c[ $key ] : '' );
			}
			echo '</div>';
		}
		echo '<datalist id="nb-companies">';
		foreach ( Nodebook_Companies::all_names() as $co ) {
			echo '<option value="' . esc_attr( $co['name'] ) . '">';
		}
		echo '</datalist>';

		echo '<h3>' . esc_html__( 'Other form fields', 'nodebook' ) . '</h3><p class="nb-muted">' . esc_html__( 'Anything a form sent that is not one of your fields. Free-form name and value.', 'nodebook' ) . '</p><div class="nb-meta" data-nb-meta>';
		$meta = $c ? $c['meta'] : array();
		$meta = array_merge( $meta, array( '' => '' ) );
		$i    = 0;
		foreach ( $meta as $k => $v ) {
			echo '<div class="nb-meta__row"><input type="text" name="meta_key[' . esc_attr( $i ) . ']" value="' . esc_attr( $k ) . '" placeholder="' . esc_attr__( 'Field name', 'nodebook' ) . '" aria-label="' . esc_attr__( 'Field name', 'nodebook' ) . '"><input type="text" name="meta_value[' . esc_attr( $i ) . ']" value="' . esc_attr( $v ) . '" placeholder="' . esc_attr__( 'Value', 'nodebook' ) . '" aria-label="' . esc_attr__( 'Value', 'nodebook' ) . '"></div>';
			++$i;
		}
		echo '</div><p><button type="button" class="button" data-nb-add-meta>' . esc_html__( 'Add field', 'nodebook' ) . '</button></p>';
		do_action( 'nodebook_contact_form', $c );
		submit_button( $c ? __( 'Save contact', 'nodebook' ) : __( 'Create contact', 'nodebook' ) );
		echo '</form>';
		Nodebook_Admin::footer();
	}

	/* ------------------------------------------------------------------ *
	 * Handlers
	 * ------------------------------------------------------------------ */

	public static function save() {
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_save_contact' );
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$in   = isset( $_POST['contact'] ) && is_array( $_POST['contact'] ) ? map_deep( wp_unslash( $_POST['contact'] ), 'sanitize_textarea_field' ) : array();
		$keys = isset( $_POST['meta_key'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['meta_key'] ) ) : array();
		$vals = isset( $_POST['meta_value'] ) ? array_map( 'sanitize_textarea_field', (array) wp_unslash( $_POST['meta_value'] ) ) : array();

		$meta = array();
		foreach ( $keys as $i => $k ) {
			if ( '' !== trim( $k ) && isset( $vals[ $i ] ) && '' !== trim( $vals[ $i ] ) ) {
				$meta[ trim( $k ) ] = $vals[ $i ];
			}
		}

		$data = array();
		foreach ( Nodebook_Fields::contact() as $key => $def ) {
			if ( empty( $def['readonly'] ) && 'company' !== $key && array_key_exists( $key, $in ) ) {
				$data[ $key ] = $in[ $key ];
			}
		}
		$data['meta'] = $meta;
		$props        = isset( $_POST['prop'] ) && is_array( $_POST['prop'] ) ? map_deep( wp_unslash( $_POST['prop'] ), 'sanitize_textarea_field' ) : array();
		$email        = isset( $data['email'] ) ? strtolower( sanitize_email( $data['email'] ) ) : '';
		if ( '' !== $email && ! is_email( $email ) ) {
			Nodebook_Admin::redirect( wp_get_referer(), 'invalid' );
		}
		if ( '' === $email && empty( $data['phone'] ) ) {
			Nodebook_Admin::redirect( wp_get_referer(), 'invalid' );
		}
		if ( $email ) {
			$other = Nodebook_Contacts::find_by_email( $email );
			if ( $other && (int) $other['id'] !== $id ) {
				Nodebook_Admin::redirect( wp_get_referer(), 'duplicate' );
			}
		}
		$company            = isset( $in['company'] ) ? trim( $in['company'] ) : '';
		$data['company_id'] = '' === $company ? 0 : Nodebook_Companies::resolve( $company, '' );

		if ( $id ) {
			$old = Nodebook_Contacts::get( $id );
			Nodebook_Contacts::update( $id, $data );
			if ( $old && isset( $data['status'] ) && $old['status'] !== $data['status'] ) {
				$labels = Nodebook_Fields::statuses();
				/* translators: 1: old status, 2: new status */
				Nodebook_Activities::add( $id, 'status', sprintf( __( 'Status changed from %1$s to %2$s', 'nodebook' ), $labels[ $old['status'] ] ?? $old['status'], $labels[ $data['status'] ] ?? $data['status'] ) );
			}
		} else {
			$id = Nodebook_Contacts::insert( $data );
			if ( $id ) {
				Nodebook_Activities::add( $id, 'created', __( 'Contact added manually', 'nodebook' ) );
			}
		}
		if ( $id ) {
			Nodebook_Props::set( 'contact', $id, array_intersect_key( $props, Nodebook_Props::defs( 'contact' ) ), 'overwrite' );
		}
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) ), 'saved' );
	}

	public static function delete() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_delete_contact_' . $id );
		Nodebook_Contacts::delete( array( $id ) );
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook' ), 'deleted' );
	}

	public static function add_note() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_add_note_' . $id );
		$note    = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$channel = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : 'note';
		$remind  = isset( $_POST['remind'] ) ? sanitize_key( wp_unslash( $_POST['remind'] ) ) : '';
		$date    = isset( $_POST['remind_date'] ) ? sanitize_text_field( wp_unslash( $_POST['remind_date'] ) ) : '';
		$user    = get_current_user_id();
		$done    = false;
		if ( Nodebook_Contacts::get( $id ) ) {
			if ( isset( Nodebook_Followup::channels()[ $channel ] ) ) {
				$outcome = isset( $_POST['outcome'] ) ? sanitize_key( wp_unslash( $_POST['outcome'] ) ) : '';
				$done    = Nodebook_Followup::log_touch( $id, $channel, $note, $user, $outcome );
			} elseif ( '' !== trim( $note ) ) {
				$done = (bool) Nodebook_Activities::add(
					$id,
					'note',
					wp_trim_words( $note, 12, '…' ),
					array(
						'user_id' => $user,
						'data'    => array( 'text' => $note ),
					)
				);
			}
			// The next step becomes a task (a date alone means "follow up").
			$title = isset( $_POST['task_title'] ) ? sanitize_text_field( wp_unslash( $_POST['task_title'] ) ) : '';
			$due   = Nodebook_Tasks::due_from( $remind, $date );
			if ( '' !== trim( $title ) || $due ) {
				$team = Nodebook_Team::users();
				$who  = isset( $_POST['assignee'] ) ? absint( $_POST['assignee'] ) : $user;
				$done = (bool) Nodebook_Tasks::add(
					$id,
					'' !== trim( $title ) ? $title : __( 'Follow up', 'nodebook' ),
					array(
						'due_at'      => $due,
						'assignee_id' => isset( $team[ $who ] ) ? $who : $user,
					)
				) || $done;
			}
		}
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) ), $done ? 'note' : '' );
	}

	public static function delete_note() {
		$note = isset( $_GET['note'] ) ? absint( $_GET['note'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_delete_note_' . $note );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table; only notes can be deleted here.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id = %d AND contact_id = %d AND type = 'note'", Nodebook_Activities::table(), $note, $id ) );
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) ), 'deleted' );
	}

	public static function watch() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_watch_' . $id );
		$c = Nodebook_Contacts::get( $id );
		if ( $c ) {
			Nodebook_Contacts::update( $id, array( 'watched' => $c['watched'] ? 0 : 1 ) );
		}
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) ), 'saved' );
	}

	public static function segments() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_contact_segs_' . $id );
		$want    = isset( $_POST['segments'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['segments'] ) ) : array();
		$current = array_map( 'intval', wp_list_pluck( Nodebook_Segments::for_contact( $id ), 'id' ) );
		foreach ( Nodebook_Segments::all( 'static' ) as $s ) {
			$sid = (int) $s['id'];
			if ( in_array( $sid, $want, true ) && ! in_array( $sid, $current, true ) ) {
				Nodebook_Segments::add_contacts( $sid, array( $id ) );
			} elseif ( ! in_array( $sid, $want, true ) && in_array( $sid, $current, true ) ) {
				Nodebook_Segments::remove_contacts( $sid, array( $id ) );
			}
		}
		$name = isset( $_POST['new_list'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['new_list'] ) ) ) : '';
		if ( '' !== $name ) {
			Nodebook_Segments::add_contacts( self::static_list( $name ), array( $id ) );
		}
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) ) . '#nb-lists', 'saved' );
	}

	/** A static list by name: the existing one with that name, or a new one. */
	private static function static_list( $name ) {
		foreach ( Nodebook_Segments::all( 'static' ) as $s ) {
			if ( 0 === strcasecmp( trim( $s['name'] ), $name ) ) {
				return (int) $s['id'];
			}
		}
		return Nodebook_Segments::save(
			array(
				'name' => $name,
				'type' => 'static',
			)
		);
	}

	/**
	 * Lists on the contact page, without a page load: tick a list to add the contact, untick to remove,
	 * or type a new name to make a list and add them to it.
	 */
	public static function list_ajax() {
		check_ajax_referer( 'nodebook_ajax', 'nonce' );
		Nodebook_Admin::require_cap();
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || ! Nodebook_Contacts::get( $id ) || ! Nodebook_Team::can_see( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Contact not found.', 'nodebook' ) ), 404 );
		}
		$name = isset( $_POST['name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['name'] ) ) ) : '';
		$sid  = isset( $_POST['segment'] ) ? absint( $_POST['segment'] ) : 0;
		if ( '' !== $name ) {
			$sid = self::static_list( $name );
			Nodebook_Segments::add_contacts( $sid, array( $id ) );
			$seg = Nodebook_Segments::get( $sid );
			wp_send_json_success(
				array(
					'id'   => $sid,
					'name' => $seg ? $seg['name'] : $name,
					'on'   => true,
				)
			);
		}
		$seg = $sid ? Nodebook_Segments::get( $sid ) : null;
		if ( ! $seg || 'static' !== $seg['type'] ) {
			wp_send_json_error( array( 'message' => __( 'List not found.', 'nodebook' ) ), 404 );
		}
		$on = ! empty( $_POST['on'] );
		if ( $on ) {
			Nodebook_Segments::add_contacts( $sid, array( $id ) );
		} else {
			Nodebook_Segments::remove_contacts( $sid, array( $id ) );
		}
		wp_send_json_success(
			array(
				'id'   => $sid,
				'name' => $seg['name'],
				'on'   => $on,
			)
		);
	}
}
