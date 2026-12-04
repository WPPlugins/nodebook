<?php
/**
 * The setup: a few questions, one at a time, and Nodebook switches on what fits the business.
 * Shown once after activation, and any time from Settings → Your business or the checklist on Today.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Welcome {

	const PAGE = 'nodebook-welcome';

	public static function init() {
		add_action( 'admin_init', array( 'Nodebook_Presets', 'maybe_redirect' ), 5 );
		add_action( 'admin_post_nodebook_welcome', array( __CLASS__, 'save' ) );
		add_filter( 'nodebook_notices', array( __CLASS__, 'notices' ) );
	}

	public static function notices( $map ) {
		return $map + array(
			'welcome' => array( 'success', __( 'All set. Nodebook is ready for your business; you can change any of this under Settings and Modules.', 'nodebook' ) ),
		);
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
		}
		check_admin_referer( 'nodebook_welcome' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified just above.
		$key = static function ( $k ) {
			return isset( $_POST[ $k ] ) ? sanitize_key( wp_unslash( $_POST[ $k ] ) ) : '';
		};
		$features = array();
		foreach ( array( 'deals', 'gatherings', 'growth', 'abilities' ) as $f ) {
			if ( isset( $_POST['f_seen'][ $f ] ) ) {
				$features[ $f ] = ! empty( $_POST['f'][ $f ] );
			}
		}
		$in = array(
			'niche'       => $key( 'niche' ),
			'team_size'   => $key( 'team_size' ),
			'woo_capture' => $key( 'woo_capture' ),
			'personality' => $key( 'personality' ),
			'morning'     => ! empty( $_POST['morning'] ),
			'fields'      => ! empty( $_POST['fields'] ),
			'features'    => $features,
		);
		// phpcs:enable
		Nodebook_Presets::apply( $in );
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-today' ), 'welcome' );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$presets  = Nodebook_Presets::all();
		$niche    = Nodebook_Niche::current();
		$detected = Nodebook_Niche::detect();
		$again    = Nodebook_Presets::done();
		$features = Nodebook_Presets::current_features();
		$s        = Nodebook_Settings::all();
		$woo      = Nodebook_Woocommerce::active();
		$ai       = Nodebook_Modules::get( 'abilities' ) && '' === Nodebook_Modules::problem( 'abilities' );
		$name     = Nodebook_Node::user_first( get_current_user_id() );
		$defaults = array();
		foreach ( $presets as $k => $p ) {
			$defaults[ $k ] = $p['features'];
		}

		echo '<div class="wrap nb-wrap nb-welcome"><h1 class="screen-reader-text">' . esc_html__( 'Set up Nodebook', 'nodebook' ) . '</h1>';
		echo '<div class="nb-welcome__top"><span class="nb-brand"><span class="nb-brand__mark" aria-hidden="true">N</span><span class="nb-brand__name">' . esc_html( Nodebook_Admin::brand_name() ) . '</span></span>';
		echo '<a class="nb-welcome__skip" href="' . esc_url( Nodebook_Admin::url( 'nodebook-today' ) ) . '">' . esc_html( $again ? __( 'Cancel', 'nodebook' ) : __( 'Skip for now', 'nodebook' ) ) . '</a></div>';
		echo '<div class="nb-welcome__progress" aria-hidden="true"><span data-nb-wprogress></span></div>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-wform" data-nb-welcome data-defaults="' . esc_attr( (string) wp_json_encode( $defaults ) ) . '"><input type="hidden" name="action" value="nodebook_welcome">';
		wp_nonce_field( 'nodebook_welcome' );

		// 1. Business.
		self::step_open(
			'business',
			Nodebook_Node::say(
				/* translators: %s: first name */
				$name ? sprintf( __( 'Hi %s! I’m Node 👋 What kind of business is this?', 'nodebook' ), $name ) : __( 'Hi! I’m Node 👋 What kind of business is this?', 'nodebook' ),
				__( 'What kind of business is this?', 'nodebook' )
			),
			__( 'It sets the words Nodebook uses, which screens you see and what is switched on. You can change it later.', 'nodebook' )
		);
		echo '<div class="nb-wcards nb-wcards--biz" role="radiogroup" aria-label="' . esc_attr__( 'Kind of business', 'nodebook' ) . '">';
		foreach ( $presets as $k => $p ) {
			$why = $k === $detected ? Nodebook_Presets::reason( $k ) : '';
			echo '<label class="nb-wcard"><input type="radio" name="niche" value="' . esc_attr( $k ) . '" ' . checked( $niche, $k, false ) . ' data-nb-niche><span class="nb-wcard__box"><span class="nb-wcard__icon">' . wp_kses( Nodebook_Icons::svg( $p['icon'], 22 ), Nodebook_Icons::kses() ) . '</span><strong>' . esc_html( $p['label'] ) . '</strong><span class="nb-wcard__text">' . esc_html( $p['pitch'] ) . '</span>' . ( '' !== $why ? '<span class="nb-wcard__tag">' . esc_html(
				/* translators: %s: reason, e.g. "WooCommerce is installed" */
				sprintf( __( 'Suggested: %s', 'nodebook' ), $why )
			) . '</span>' : '' ) . '</span></label>';
		}
		echo '</div>';
		self::step_close();

		// 2. Team.
		self::step_open( 'team', __( 'Who will use Nodebook?', 'nodebook' ), __( 'Just you: no owners or “Mine / Everyone” switches. A team: everyone gets their own list of people to follow up.', 'nodebook' ) );
		$team = '' !== (string) $s['team_size'] ? $s['team_size'] : ( count( Nodebook_Team::users() ) > 1 ? 'team' : 'solo' );
		echo '<div class="nb-wcards nb-wcards--two" role="radiogroup" aria-label="' . esc_attr__( 'Who will use Nodebook', 'nodebook' ) . '">';
		foreach ( array(
			'solo' => array( 'smile', __( 'Just me', 'nodebook' ), __( 'Simple and personal.', 'nodebook' ) ),
			'team' => array( 'users', __( 'Me and my team', 'nodebook' ), __( 'Owners, assignments and a list for each of you.', 'nodebook' ) ),
		) as $k => $o ) {
			echo '<label class="nb-wcard"><input type="radio" name="team_size" value="' . esc_attr( $k ) . '" ' . checked( $team, $k, false ) . '><span class="nb-wcard__box"><span class="nb-wcard__icon">' . wp_kses( Nodebook_Icons::svg( $o[0], 22 ), Nodebook_Icons::kses() ) . '</span><strong>' . esc_html( $o[1] ) . '</strong><span class="nb-wcard__text">' . esc_html( $o[2] ) . '</span></span></label>';
		}
		echo '</div>';
		self::step_close();

		// 3. Shop customers (only with WooCommerce).
		if ( $woo ) {
			self::step_open( 'shop', __( 'When should shop customers become contacts?', 'nodebook' ), __( 'You can import past orders whenever you like, under Import & Export.', 'nodebook' ) );
			$cap = in_array( $s['woo_capture'], array( 'orders', 'paid', 'off' ), true ) ? $s['woo_capture'] : 'paid';
			echo '<div class="nb-wcards nb-wcards--three" role="radiogroup" aria-label="' . esc_attr__( 'Shop customers', 'nodebook' ) . '">';
			foreach ( array(
				'orders' => array( __( 'Every buyer', 'nodebook' ), __( 'As soon as they check out, paid or not.', 'nodebook' ) ),
				'paid'   => array( __( 'Only paid orders', 'nodebook' ), __( 'Once the payment is in.', 'nodebook' ) ),
				'off'    => array( __( 'Not automatically', 'nodebook' ), __( 'Only people from forms, bookings and imports.', 'nodebook' ) ),
			) as $k => $o ) {
				echo '<label class="nb-wcard nb-wcard--plain"><input type="radio" name="woo_capture" value="' . esc_attr( $k ) . '" ' . checked( $cap, $k, false ) . '><span class="nb-wcard__box"><strong>' . esc_html( $o[0] ) . '</strong><span class="nb-wcard__text">' . esc_html( $o[1] ) . '</span></span></label>';
			}
			echo '</div>';
			self::step_close();
		}

		// 4. What to switch on.
		self::step_open( 'features', __( 'Here’s what I’d switch on for you', 'nodebook' ), __( 'Based on your kind of business. Flip anything you like: it can all be changed later under Settings and Modules, and switching something off keeps its data.', 'nodebook' ) );
		$rows = array(
			'deals'      => array( 'target', __( 'Deals and a pipeline', 'nodebook' ), __( 'Track sales from first contact to won, in a pipeline.', 'nodebook' ) ),
			'gatherings' => array( 'calendar', __( 'Gatherings', 'nodebook' ), __( 'Retreats, workshops, trips and events with a roster, deposits and balances.', 'nodebook' ) ),
			'growth'     => array( 'activity', __( 'Growth tips', 'nodebook' ), __( 'What helps you get found on Google and in AI answers, checked once a day.', 'nodebook' ) ),
		);
		if ( $ai ) {
			$rows['abilities'] = array( 'sparkles', __( 'AI assistants', 'nodebook' ), __( 'Let AI assistants connected to WordPress look up contacts and add notes, as you.', 'nodebook' ) );
		}
		echo '<ul class="nb-wtoggles">';
		foreach ( $rows as $k => $r ) {
			echo '<li><label class="nb-wtoggle"><span class="nb-wtoggle__icon">' . wp_kses( Nodebook_Icons::svg( $r[0], 18 ), Nodebook_Icons::kses() ) . '</span><span class="nb-wtoggle__text"><strong>' . esc_html( $r[1] ) . '</strong><span>' . esc_html( $r[2] ) . '</span></span><input type="hidden" name="f_seen[' . esc_attr( $k ) . ']" value="1"><input type="checkbox" class="nb-switch" name="f[' . esc_attr( $k ) . ']" value="1" ' . checked( ! empty( $features[ $k ] ), true, false ) . ' data-nb-feature="' . esc_attr( $k ) . '"></label></li>';
		}
		echo '</ul>';
		// Suggested fields, per kind of business.
		echo '<div class="nb-wfields">';
		foreach ( array_keys( $presets ) as $k ) {
			$fields = array_keys( Nodebook_Props::presets( $k ) );
			$have   = array_map( 'strtolower', wp_list_pluck( Nodebook_Props::defs( 'contact' ), 'label' ) );
			$fields = array_values(
				array_filter(
					$fields,
					static function ( $l ) use ( $have ) {
						return ! in_array( strtolower( $l ), $have, true );
					}
				)
			);
			echo '<div class="nb-wfields__set" data-nb-fields-for="' . esc_attr( $k ) . '"' . ( $k === $niche ? '' : ' hidden' ) . '>';
			if ( $fields ) {
				echo '<label class="nb-wtoggle nb-wtoggle--fields"><span class="nb-wtoggle__icon">' . wp_kses( Nodebook_Icons::svg( 'list', 18 ), Nodebook_Icons::kses() ) . '</span><span class="nb-wtoggle__text"><strong>' . esc_html__( 'Suggested fields', 'nodebook' ) . '</strong><span class="nb-chips">';
				foreach ( $fields as $l ) {
					echo '<span class="nb-chip-static">' . esc_html( $l ) . '</span>';
				}
				echo '</span><span>' . esc_html__( 'Form fields with these names fill them in, in several languages.', 'nodebook' ) . '</span></span><input type="checkbox" class="nb-switch" name="fields" value="1" ' . checked( $k === $niche && ! $again, true, false ) . ' data-nb-fields-check' . ( $k === $niche ? '' : ' disabled' ) . '></label>';
			}
			echo '</div>';
		}
		echo '</div>';
		self::step_close();

		// 5. Node.
		self::step_open( 'node', __( 'Last one: how should I talk to you?', 'nodebook' ), __( 'I sit on Today and in the corner of every screen, pointing out the few things that deserve your attention.', 'nodebook' ) );
		$pers = in_array( $s['node_personality'], array( 'playful', 'calm', 'off' ), true ) ? $s['node_personality'] : 'playful';
		echo '<div class="nb-wcards nb-wcards--three" role="radiogroup" aria-label="' . esc_attr__( 'Node’s personality', 'nodebook' ) . '">';
		foreach ( array(
			'playful' => array( 'happy', __( 'Playful', 'nodebook' ), __( 'A bit of fun and the odd emoji 🎉', 'nodebook' ) ),
			'calm'    => array( 'calm', __( 'Calm', 'nodebook' ), __( 'Short and to the point.', 'nodebook' ) ),
			'off'     => array( 'sleep', __( 'No Node', 'nodebook' ), __( 'Just the lists, thanks.', 'nodebook' ) ),
		) as $k => $o ) {
			echo '<label class="nb-wcard"><input type="radio" name="personality" value="' . esc_attr( $k ) . '" ' . checked( $pers, $k, false ) . '><span class="nb-wcard__box nb-wcard__box--node">' . Nodebook_Node::blob( $o[0], 40 ) . '<strong>' . esc_html( $o[1] ) . '</strong><span class="nb-wcard__text">' . esc_html( $o[2] ) . '</span></span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- blob() escapes its own attributes.
		}
		echo '</div>';
		echo '<label class="nb-wtoggle nb-wtoggle--morning"><span class="nb-wtoggle__icon">' . wp_kses( Nodebook_Icons::svg( 'mail', 18 ), Nodebook_Icons::kses() ) . '</span><span class="nb-wtoggle__text"><strong>' . esc_html__( 'Morning note', 'nodebook' ) . '</strong><span>' . esc_html(
			/* translators: %s: time, e.g. 07:30 */
			sprintf( __( 'An email at %s with what to focus on, only on days when something needs you. Pick the days and time later under Settings → Node.', 'nodebook' ), Nodebook_Node::send_time() )
		) . '</span></span><input type="checkbox" class="nb-switch" name="morning" value="1" ' . checked( ! empty( $s['node_email'] ), true, false ) . '></label>';
		self::step_close( true );

		echo '<noscript><p><button class="button button-primary button-hero">' . esc_html__( 'Finish setup', 'nodebook' ) . '</button></p></noscript>';
		echo '</form></div>';
	}

	private static function step_open( $key, $title, $lead ) {
		echo '<section class="nb-wstep" data-nb-wstep="' . esc_attr( $key ) . '"><div class="nb-wstep__head">' . ( Nodebook_Node::on() || ! Nodebook_Presets::done() ? Nodebook_Node::blob( 'hello', 52 ) : '' ) . '<div><h2>' . esc_html( $title ) . '</h2><p>' . esc_html( $lead ) . '</p></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- blob() escapes its own attributes.
	}

	private static function step_close( $last = false ) {
		echo '<div class="nb-wstep__nav"><button type="button" class="button nb-wback" data-nb-wback>' . esc_html__( 'Back', 'nodebook' ) . '</button>';
		echo $last
			? '<button class="button button-primary nb-wnext">' . esc_html__( 'Finish setup', 'nodebook' ) . '</button>'
			: '<button type="button" class="button button-primary nb-wnext" data-nb-wnext>' . esc_html__( 'Continue', 'nodebook' ) . '</button>';
		echo '</div></section>';
	}
}
