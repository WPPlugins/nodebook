<?php
/**
 * Growth screen (Journeys → Growth): what helps people find you and come back, checked every day.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Growth {

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only administrators can see growth checks.', 'nodebook' ), 403 );
		}
		$checks = Nodebook_Growth::checks();
		list( $done, $total ) = Nodebook_Growth::score( $checks );
		$probe  = Nodebook_Growth::last_probe();
		$todo   = array_values(
			array_filter(
				$checks,
				static function ( $x ) {
					return 'todo' === $x['state'] && 'skip' !== $x['mark'];
				}
			)
		);

		Nodebook_Admin::header( __( 'Growth', 'nodebook' ), array(), array( 'sub' => __( 'What helps people find you on Google and in AI answers, and what keeps them coming back. Node looks at your site every day, the way a visitor would.', 'nodebook' ) ) );

		$pct = $total ? (int) round( $done / $total * 100 ) : 0;
		echo '<section class="nb-ghead" data-nb-growth data-stale="' . ( Nodebook_Growth::stale() ? '1' : '0' ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'nodebook_growth' ) ) . '">';
		$calm = 'calm' === Nodebook_Node::personality();
		if ( $todo ) {
			$line = sprintf(
				/* translators: 1: checks done, 2: total, 3: next thing to do */
				$calm ? __( '%1$s of %2$s done. Next: %3$s.', 'nodebook' ) : __( '%1$s of %2$s done! Next up: %3$s 💪', 'nodebook' ),
				number_format_i18n( $done ),
				number_format_i18n( $total ),
				lcfirst( $todo[0]['title'] )
			);
		} else {
			$line = $calm ? __( 'Everything checked is in order.', 'nodebook' ) : __( 'All done. Your site is in great shape 🎉', 'nodebook' );
		}
		if ( ! Nodebook_Admin_Node::says( $line, $todo ? 'calm' : 'happy' ) ) {
			echo '<p class="nb-ghead__line">' . esc_html( $line ) . '</p>';
		}
		$tones = array(
			'found'   => '#0071E3',
			'ai'      => '#AF52DE',
			'content' => '#FF9500',
			'sell'    => '#34C759',
			'reach'   => '#FF2D55',
			'site'    => '#30B0C7',
		);
		echo '<div class="nb-ghead__score"><span class="nb-ring nb-ring--xl" style="--p:' . (int) $pct . '" role="img" aria-label="' . esc_attr( $pct . '%' ) . '"><b>' . esc_html( $pct . '%' ) . '</b><small>' . esc_html(
			/* translators: 1: done, 2: total */
			sprintf( __( '%1$s of %2$s', 'nodebook' ), number_format_i18n( $done ), number_format_i18n( $total ) )
		) . '</small></span><ul class="nb-ghead__areas">';
		foreach ( Nodebook_Growth::groups() as $g => $label ) {
			$in = array_filter(
				$checks,
				static function ( $x ) use ( $g ) {
					return $x['group'] === $g;
				}
			);
			if ( ! $in ) {
				continue;
			}
			$ok = count(
				array_filter(
					$in,
					static function ( $x ) {
						return 'ok' === $x['state'] || 'skip' === $x['mark'];
					}
				)
			);
			$p  = (int) round( 100 * $ok / count( $in ) );
			echo '<li><a href="#nb-g-' . esc_attr( $g ) . '"><span class="nb-ring nb-ring--sm" style="--p:' . (int) $p . ';--c:' . esc_attr( $tones[ $g ] ?? '#0071E3' ) . '" aria-hidden="true">' . wp_kses( Nodebook_Icons::svg( $label[1], 14 ), Nodebook_Icons::kses() ) . '</span><span class="nb-ghead__area">' . esc_html( $label[0] ) . '</span><b>' . esc_html( $ok . '/' . count( $in ) ) . '</b></a></li>';
		}
		echo '</ul></div>';
		echo '<p class="nb-muted nb-ghead__meta"><span data-nb-growth-status>';
		if ( empty( $probe['time'] ) ) {
			esc_html_e( 'Not looked at your site yet.', 'nodebook' );
		} elseif ( empty( $probe['ok'] ) ) {
			esc_html_e( 'Could not open your own site from here (your host may block it). Checks that need it show a question mark.', 'nodebook' );
		} else {
			echo esc_html(
				/* translators: %s: time ago */
				sprintf( __( 'Looked at your site %s ago.', 'nodebook' ), human_time_diff( (int) $probe['time'], time() ) )
			);
		}
		echo '</span> <button type="button" class="button-link" data-nb-growth-recheck>' . esc_html__( 'Check again', 'nodebook' ) . '</button></p></section>';

		echo '<div class="nb-growth">';
		echo '<div class="nb-growth__main">';
		$marks_url = admin_url( 'admin-post.php' );
		foreach ( Nodebook_Growth::groups() as $g => $label ) {
			$rows = array_values(
				array_filter(
					$checks,
					static function ( $x ) use ( $g ) {
						return $x['group'] === $g;
					}
				)
			);
			if ( ! $rows ) {
				continue;
			}
			$open = array_filter(
				$rows,
				static function ( $x ) {
					return 'ok' !== $x['state'] && 'skip' !== $x['mark'];
				}
			);
			$rest = array_filter(
				$rows,
				static function ( $x ) {
					return 'ok' === $x['state'] || 'skip' === $x['mark'];
				}
			);
			echo '<section class="nb-card nb-gcard" id="nb-g-' . esc_attr( $g ) . '"><div class="nb-card__head"><h2>' . wp_kses( Nodebook_Icons::svg( $label[1], 18 ), Nodebook_Icons::kses() ) . esc_html( $label[0] ) . '</h2><span class="nb-muted">' . esc_html(
				/* translators: 1: done, 2: total */
				sprintf( __( '%1$s of %2$s', 'nodebook' ), number_format_i18n( count( $rows ) - count( $open ) ), number_format_i18n( count( $rows ) ) )
			) . '</span></div><ul class="nb-glist">';
			foreach ( $open as $x ) {
				self::row( $x, $marks_url );
			}
			echo '</ul>';
			if ( $rest ) {
				echo '<details class="nb-gdone"><summary>' . esc_html(
					/* translators: %s: number */
					sprintf( _n( '%s done or not for you', '%s done or not for you', count( $rest ), 'nodebook' ), number_format_i18n( count( $rest ) ) )
				) . '</summary><ul class="nb-glist">';
				foreach ( $rest as $x ) {
					self::row( $x, $marks_url );
				}
				echo '</ul></details>';
			}
			echo '</section>';
		}
		echo '</div><aside class="nb-growth__side">';
		self::ai_card();
		self::missing_card();
		echo '</aside></div>';
		Nodebook_Admin::footer();
	}

	private static function row( array $x, $post_url ) {
		$state = 'skip' === $x['mark'] ? 'skip' : $x['state'];
		$icon  = array(
			'ok'      => 'check',
			'todo'    => 'target',
			'unknown' => 'clock',
			'skip'    => 'eye',
		);
		echo '<li class="nb-grow is-' . esc_attr( $state ) . '" id="g-' . esc_attr( $x['key'] ) . '"><span class="nb-grow__icon" aria-hidden="true">' . wp_kses( Nodebook_Icons::svg( $icon[ $state ], 14 ), Nodebook_Icons::kses() ) . '</span><div class="nb-grow__body"><strong>' . esc_html( $x['title'] ) . '</strong>';
		if ( 'ok' !== $state ) {
			echo '<p>' . esc_html( $x['why'] ) . '</p>';
		}
		if ( '' !== (string) $x['detail'] ) {
			echo '<p class="nb-grow__detail">' . esc_html( $x['detail'] ) . '</p>';
		}
		echo '</div><div class="nb-grow__do">';
		if ( 'todo' === $state && $x['fix'] ) {
			$ext = 0 !== strpos( $x['fix'][1], admin_url() );
			echo '<a class="nb-btn' . ( $x['weight'] >= 7 ? ' nb-btn--primary' : '' ) . '" href="' . esc_url( $x['fix'][1] ) . '"' . ( $ext ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . esc_html( $x['fix'][0] ) . ( $ext ? ' ↗' : '' ) . '</a>';
		}
		$form = static function ( $how, $label, $cls = 'button-link' ) use ( $x, $post_url ) {
			echo '<form method="post" action="' . esc_url( $post_url ) . '"><input type="hidden" name="action" value="nodebook_growth_mark"><input type="hidden" name="key" value="' . esc_attr( $x['key'] ) . '"><input type="hidden" name="how" value="' . esc_attr( $how ) . '">';
			wp_nonce_field( 'nodebook_growth' );
			echo '<button class="' . esc_attr( $cls ) . '">' . esc_html( $label ) . '</button></form>';
		};
		if ( 'todo' === $state || 'unknown' === $state ) {
			if ( $x['manual'] ) {
				$form( 'done', __( 'Done', 'nodebook' ), 'nb-btn' );
			}
			$form( 'skip', __( 'Not for me', 'nodebook' ), 'button-link nb-grow__skip' );
		} elseif ( $x['mark'] ) {
			$form( 'undo', __( 'Undo', 'nodebook' ), 'button-link nb-grow__skip' );
		}
		echo '</div></li>';
	}

	private static function ai_card() {
		$ai = Nodebook_Growth::ai_visits( 30 );
		echo '<section class="nb-card nb-gside"><div class="nb-card__head"><h2>' . esc_html__( 'AI visitors', 'nodebook' ) . '</h2><span class="nb-muted">' . esc_html__( '30 days', 'nodebook' ) . '</span></div>';
		if ( ! $ai['total'] ) {
			echo '<p class="nb-muted">' . esc_html__( 'No visits from ChatGPT, Claude, Perplexity or other AI crawlers seen yet. They show up here as soon as they read your pages.', 'nodebook' ) . '</p></section>';
			return;
		}
		echo '<p class="nb-gside__big"><strong>' . esc_html( number_format_i18n( $ai['total'] ) ) . '</strong> ' . esc_html( _n( 'page read', 'pages read', $ai['total'], 'nodebook' ) ) . '</p><ul class="nb-gbots">';
		$max = max( $ai['bots'] );
		foreach ( $ai['bots'] as $name => $n ) {
			echo '<li><span>' . esc_html( $name ) . '</span><span class="nb-jbar-track"><span style="width:' . esc_attr( (string) max( 4, (int) round( $n / $max * 100 ) ) ) . '%"></span></span><strong>' . esc_html( number_format_i18n( $n ) ) . '</strong></li>';
		}
		echo '</ul><h3>' . esc_html__( 'What they read most', 'nodebook' ) . '</h3><ol class="nb-gpages">';
		foreach ( $ai['pages'] as $path => $n ) {
			echo '<li><a href="' . esc_url( home_url( $path ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( '/' === $path ? __( 'Home page', 'nodebook' ) : $path ) . '</a><span class="nb-muted">' . esc_html( number_format_i18n( $n ) ) . '</span></li>';
		}
		echo '</ol></section>';
	}

	private static function missing_card() {
		$m = Nodebook_Growth::missing( 30 );
		if ( ! $m ) {
			return;
		}
		echo '<section class="nb-card nb-gside"><div class="nb-card__head"><h2>' . esc_html__( 'Pages people could not find', 'nodebook' ) . '</h2><span class="nb-muted">' . esc_html__( '30 days', 'nodebook' ) . '</span></div><ol class="nb-gpages">';
		foreach ( $m as $path => $n ) {
			echo '<li><code>' . esc_html( $path ) . '</code><span class="nb-muted">' . esc_html( number_format_i18n( $n ) ) . '×</span></li>';
		}
		echo '</ol></section>';
	}

	/** Done, not for me, or undo. */
	public static function mark_post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'nodebook' ), 403 );
		}
		check_admin_referer( 'nodebook_growth' );
		$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		$how = isset( $_POST['how'] ) ? sanitize_key( wp_unslash( $_POST['how'] ) ) : '';
		if ( '' !== $key ) {
			Nodebook_Growth::mark( $key, $how );
		}
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-growth' ) . '#g-' . $key );
	}

	/** AJAX: look at the site again. */
	public static function probe_ajax() {
		check_ajax_referer( 'nodebook_growth', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$p = Nodebook_Growth::probe();
		wp_send_json_success( array( 'ok' => ! empty( $p['ok'] ) ) );
	}
}
