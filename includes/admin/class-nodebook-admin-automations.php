<?php
/**
 * Settings → Automations: the ready-made recipes, one row each with a switch. Tasks recipes can be tuned in
 * days; email recipes show their wording, which can be changed and previewed before switching them on.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Automations {

	const PAGE = 'nodebook-automations';

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only administrators can change automations.', 'nodebook' ), 403 );
		}
		$catalog = Nodebook_Recipes::catalog();
		$all     = Nodebook_Recipes::all();
		$counts  = Nodebook_Recipes::counts();
		$on      = count( array_filter( wp_list_pluck( $all, 'on' ) ) );

		Nodebook_Admin::header( __( 'Automations', 'nodebook' ), array(), array( 'sub' => __( 'Ready-made, one switch each. They add next steps to Today and send the few emails you always mean to send. Everything they do shows on the contact\'s timeline.', 'nodebook' ) ) );

		echo '<div class="nb-widgets nb-ints__sum">';
		echo '<div class="nb-widget"><span class="nb-widget__label"><span class="nb-tile nb-tile--sm" style="background:#FF9500">' . wp_kses( Nodebook_Icons::svg( 'zap', 13 ), Nodebook_Icons::kses() ) . '</span><span>' . esc_html__( 'Switched on', 'nodebook' ) . '</span></span><strong class="nb-widget__num">' . esc_html( number_format_i18n( $on ) . ' / ' . number_format_i18n( count( $catalog ) ) ) . '</strong><span class="nb-widget__foot">' . esc_html__( 'Automations working for you', 'nodebook' ) . '</span></div>';
		echo '<div class="nb-widget"><span class="nb-widget__label"><span class="nb-tile nb-tile--sm" style="background:#34C759">' . wp_kses( Nodebook_Icons::svg( 'check', 13 ), Nodebook_Icons::kses() ) . '</span><span>' . esc_html__( 'Done for you', 'nodebook' ) . '</span></span><strong class="nb-widget__num">' . esc_html( number_format_i18n( array_sum( $counts ) ) ) . '</strong><span class="nb-widget__foot">' . esc_html__( 'Next steps and emails in 30 days', 'nodebook' ) . '</span></div>';
		echo '</div>';

		$groups = array(
			'task'   => __( 'Next steps', 'nodebook' ),
			'review' => __( 'Reviews', 'nodebook' ),
			'email'  => __( 'Emails', 'nodebook' ),
		);
		foreach ( $groups as $kind => $title ) {
			echo '<section class="nb-igroup" id="nb-auto-' . esc_attr( $kind ) . '"><h2 class="nb-igroup__title">' . esc_html( $title ) . '</h2><ul class="nb-card nb-ilist">';
			foreach ( $catalog as $key => $r ) {
				if ( $kind === $r['kind'] ) {
					self::row( $key, $r, $all[ $key ], (int) ( $counts[ $key ] ?? 0 ) );
				}
			}
			echo '</ul>';
			if ( 'email' === $kind ) {
				echo '<p class="nb-igroup__more nb-muted">' . esc_html__( 'Emails go out through your site\'s own mail. They are never sent to anyone whose email bounced or who marked it as spam.', 'nodebook' ) . '</p>';
			}
			echo '</section>';
		}
		Nodebook_Admin::footer();
	}

	/**
	 * One recipe: tile, name, what it does, a switch; and its settings in a fold-out.
	 *
	 * @param string $key   Recipe.
	 * @param array  $r     Catalog entry.
	 * @param array  $s     Its settings.
	 * @param int    $count Times it ran in 30 days.
	 */
	private static function row( $key, array $r, array $s, $count ) {
		$is   = ! empty( $s['on'] );
		$uid  = 'nb-auto-sw-' . $key;
		$line = $is ? ( $count
			/* translators: %s: number of times */
			? sprintf( _n( 'On · ran %s time in 30 days', 'On · ran %s times in 30 days', $count, 'nodebook' ), number_format_i18n( $count ) )
			: __( 'On · nothing to do yet', 'nodebook' ) ) : __( 'Off', 'nodebook' );
		$before       = ! empty( $r['defaults']['before'] );
		$has_days     = isset( $s['days'] ) && ( (int) $r['defaults']['days'] > 0 || $before );
		$has_settings = $has_days || isset( $s['subject'] ) || isset( $s['fields'] );
		if ( 'review_ask' === $key && '' === (string) $s['url'] ) {
			$line = $is ? __( 'On · add your review link below to start', 'nodebook' ) : $line;
		}

		echo '<li class="nb-irow nb-arow' . ( $is ? '' : ' is-off' ) . '" id="nb-auto-' . esc_attr( $key ) . '"><form class="nb-arow__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="nodebook_recipe"><input type="hidden" name="key" value="' . esc_attr( $key ) . '">';
		wp_nonce_field( 'nodebook_recipe_' . $key );
		echo '<div class="nb-arow__top"><span class="nb-itile" style="background:' . esc_attr( $r['tone'] ?? '#8E8E93' ) . '" aria-hidden="true">' . wp_kses( Nodebook_Icons::svg( $r['icon'] ?? 'zap', 18 ), Nodebook_Icons::kses() ) . '</span>';
		echo '<div class="nb-irow__main"><strong>' . esc_html( $r['label'] ) . '</strong><span class="nb-arow__does">' . esc_html( $r['does'] ) . '</span><span class="nb-irow__line">' . ( $is ? '<i class="nb-dot" aria-hidden="true"></i>' : '' ) . esc_html( $line ) . '</span></div>';
		echo '<div class="nb-irow__do"><input type="hidden" name="on" value="0"><label class="screen-reader-text" for="' . esc_attr( $uid ) . '">' . esc_html( $r['label'] ) . '</label><input type="checkbox" class="nb-switch" id="' . esc_attr( $uid ) . '" name="on" value="1" ' . checked( $is, true, false ) . ' data-nb-autosubmit></div></div>';

		if ( $has_settings ) {
			if ( isset( $s['url'] ) ) {
				$host = (string) wp_parse_url( (string) $s['url'], PHP_URL_HOST );
				/* translators: %s: website name of the review link */
				$sum = '' !== $host ? sprintf( __( 'Review link: %s', 'nodebook' ), preg_replace( '/^www\./', '', $host ) ) : __( 'Add your review link', 'nodebook' );
			} elseif ( isset( $s['fields'] ) ) {
				$watch = Nodebook_Recipes::watched_dates();
				$when  = (int) $s['days'] ? sprintf(
					/* translators: %s: number of days */
					_n( '%s day before', '%s days before', (int) $s['days'], 'nodebook' ),
					number_format_i18n( (int) $s['days'] )
				) : __( 'on the day', 'nodebook' );
				/* translators: 1: date names (Birthday, Anniversary), 2: when */
				$sum = $watch ? sprintf( __( '%1$s, %2$s', 'nodebook' ), implode( ', ', $watch ), $when ) : __( 'Add a date field first', 'nodebook' );
			} elseif ( isset( $s['subject'] ) ) {
				/* translators: %s: email subject */
				$sum = sprintf( __( 'Email: “%s”', 'nodebook' ), $s['subject'] );
			} else {
				/* translators: %s: number of days */
				$sum = sprintf( _n( 'After %s day', 'After %s days', (int) $s['days'], 'nodebook' ), number_format_i18n( (int) $s['days'] ) );
			}
			echo '<details class="nb-arow__more"><summary><span>' . esc_html( $sum ) . '</span></summary><div class="nb-arow__fields">';
			if ( isset( $s['url'] ) ) {
				echo '<label><span>' . esc_html__( 'Your review link', 'nodebook' ) . '</span><input type="url" class="regular-text" name="url" value="' . esc_attr( (string) $s['url'] ) . '" placeholder="https://g.page/r/…/review"></label>';
				echo '<p class="nb-muted nb-arow__tags">' . esc_html__( 'Google: open your Business Profile, choose "Ask for reviews" and copy the link. Tripadvisor, Trustpilot and Facebook links work too.', 'nodebook' ) . '</p>';
			}
			if ( isset( $s['fields'] ) ) {
				$dates = Nodebook_Recipes::date_fields();
				if ( $dates ) {
					echo '<fieldset class="nb-arow__checks"><legend>' . esc_html__( 'Which dates', 'nodebook' ) . '</legend>';
					foreach ( $dates as $fk => $fl ) {
						echo '<label><input type="checkbox" name="fields[]" value="' . esc_attr( $fk ) . '" ' . checked( ! $s['fields'] || in_array( $fk, (array) $s['fields'], true ), true, false ) . '> ' . esc_html( $fl ) . '</label>';
					}
					echo '</fieldset>';
				}
				echo '<p class="nb-muted nb-arow__tags">' . esc_html__( 'Any date field on contacts can be remembered every year.', 'nodebook' ) . ' <a href="' . esc_url( Nodebook_Admin::url( 'nodebook-fields' ) ) . '">' . esc_html__( 'Add a date field', 'nodebook' ) . '</a></p>';
			}
			if ( $has_days ) {
				echo '<label class="nb-arow__days"><span>' . esc_html( $r['days'] ?? __( 'Days', 'nodebook' ) ) . '</span><input type="number" min="' . ( $before ? '0' : '1' ) . '" max="' . ( $before ? '30' : '730' ) . '" name="days" value="' . esc_attr( (string) (int) $s['days'] ) . '" class="small-text"></label>';
			}
			if ( isset( $s['subject'] ) ) {
				echo '<label><span>' . esc_html__( 'Subject', 'nodebook' ) . '</span><input type="text" class="regular-text" name="subject" value="' . esc_attr( (string) $s['subject'] ) . '"></label>';
				echo '<label><span>' . esc_html__( 'Message', 'nodebook' ) . '</span><textarea name="body" rows="7" class="large-text">' . esc_textarea( (string) $s['body'] ) . '</textarea></label>';
				$extra = array(
					'won_thanks' => __( ', and {deal} for the deal.', 'nodebook' ),
					'review_ask' => __( ', and {review_link} for your review link.', 'nodebook' ),
				);
				echo '<p class="nb-muted nb-arow__tags">' . esc_html__( 'You can use {first_name}, {name}, {site} and {my_name}', 'nodebook' ) . esc_html( $extra[ $key ] ?? '.' ) . '</p>';
			}
			echo '<p><button class="button">' . esc_html__( 'Save', 'nodebook' ) . '</button></p></div></details>';
		}
		echo '<noscript><button class="button button-small">' . esc_html__( 'Save', 'nodebook' ) . '</button></noscript></form></li>';
	}

	/** Save one recipe and come back to it. */
	public static function save() {
		Nodebook_Admin::require_cap();
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only administrators can change automations.', 'nodebook' ), 403 );
		}
		$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		check_admin_referer( 'nodebook_recipe_' . $key );
		$in = array(
			'on' => ! empty( $_POST['on'] ),
		);
		$cur = Nodebook_Recipes::get( $key );
		// Fields not on the form keep their value.
		foreach ( array( 'days', 'subject', 'body', 'url' ) as $f ) {
			if ( isset( $_POST[ $f ] ) ) {
				$in[ $f ] = 'body' === $f ? sanitize_textarea_field( wp_unslash( $_POST[ $f ] ) ) : ( 'url' === $f ? esc_url_raw( wp_unslash( $_POST[ $f ] ) ) : sanitize_text_field( wp_unslash( $_POST[ $f ] ) ) );
			} elseif ( isset( $cur[ $f ] ) ) {
				$in[ $f ] = $cur[ $f ];
			}
		}
		if ( isset( $cur['fields'] ) ) {
			// The fold-out was submitted when "days" came with it; otherwise keep the picked dates.
			$in['fields'] = isset( $_POST['days'] ) ? ( isset( $_POST['fields'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['fields'] ) ) : array() ) : $cur['fields'];
		}
		Nodebook_Recipes::save( $key, $in );
		Nodebook_Admin::redirect( Nodebook_Admin::url( self::PAGE ) . '#nb-auto-' . $key, 'saved' );
	}
}
