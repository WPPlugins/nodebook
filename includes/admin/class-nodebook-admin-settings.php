<?php
/**
 * Settings screen.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Settings {

	public static function register() {
		register_setting(
			'nodebook',
			Nodebook_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Nodebook_Settings', 'sanitize' ),
				'default'           => Nodebook_Settings::defaults(),
			)
		);
	}

	public static function regenerate_key() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
		}
		check_admin_referer( 'nodebook_inbound_key' );
		Nodebook_Inbound::regenerate();
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-integrations' ) . '#nb-int-webhook', 'newkey' );
	}

	/** What works and what silently doesn't. */
	private static function status_card() {
		$labels = array(
			'ok'   => __( 'OK', 'nodebook' ),
			'warn' => __( 'Check', 'nodebook' ),
			'bad'  => __( 'Problem', 'nodebook' ),
		);
		echo '<div class="nb-card nb-status" id="nb-status"><h2>' . esc_html__( 'Status', 'nodebook' ) . '</h2><ul class="nb-checks">';
		echo '<li class="nb-check" data-nb-ping><span class="nb-check__state nb-check__state--warn" data-state>' . esc_html__( 'Testing…', 'nodebook' ) . '</span><div><strong>' . esc_html__( 'Tracking endpoint', 'nodebook' ) . '</strong><p class="nb-muted" data-msg data-ok="' . esc_attr__( 'Reachable. Visits and clicks can be recorded.', 'nodebook' ) . '" data-bad="' . esc_attr__( 'Blocked. A security plugin, firewall (e.g. Cloudflare rule) or “disable REST API” setting stops the tracker. Allow POST requests to /wp-json/nodebook/v1/hit.', 'nodebook' ) . '">' . esc_html__( 'Checking that browsers can reach /wp-json/nodebook/v1/hit…', 'nodebook' ) . '</p></div></li>';
		foreach ( Nodebook_Setup::checks() as $key => $c ) {
			echo '<li class="nb-check"><span class="nb-check__state nb-check__state--' . esc_attr( $c[1] ) . '">' . esc_html( $labels[ $c[1] ] ?? $c[1] ) . '</span><div><strong>' . esc_html( $c[0] ) . '</strong><p class="nb-muted">' . esc_html( $c[2] ) . '</p>';
			if ( 'mail' === $key ) {
				echo '<a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nodebook_test_alert' ), 'nodebook_test_alert' ) ) . '">' . esc_html__( 'Send a test alert', 'nodebook' ) . '</a>';
			}
			echo '</div></li>';
		}
		echo '</ul></div>';
	}

	public static function test_alert() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
		}
		check_admin_referer( 'nodebook_test_alert' );
		$ok = Nodebook_Setup::send_test();
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-settings' ) . '#nb-status', $ok ? 'mailok' : 'mailfail' );
	}

	public static function test_weekly() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
		}
		check_admin_referer( 'nodebook_test_weekly' );
		$ok = Nodebook_Weekly::send( true );
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-settings' ) . '#nb-signals', $ok ? 'weeklyok' : 'mailfail' );
	}

		private static function name( $key, $multi = false ) {
		return Nodebook_Settings::OPTION . '[' . $key . ']' . ( $multi ? '[]' : '' );
	}

	/** "Node on your phone": the app's address, connect a phone (code + QR), connected phones. */
	private static function phone_row() {
		$owner = Nodebook_Node::owner();
		$me    = get_current_user_id() === $owner;
		echo '<p>' . esc_html__( 'Today, people waiting, tasks and contacts in your pocket, with one-tap call and WhatsApp. Press “Connect a phone” and scan the code with your phone’s camera. The app has a private address that is not linked anywhere: anyone else who finds it sees “page not found”.', 'nodebook' ) . '</p>';
		if ( $me ) {
			echo '<div class="nb-phone" data-nb-phone><button type="button" class="button" data-nb-phone-connect>' . esc_html__( 'Connect a phone', 'nodebook' ) . '</button><div class="nb-phone__code" hidden><div class="nb-phone__qr" data-nb-phone-qr></div><div><p class="nb-muted">' . esc_html__( 'Scan with your phone’s camera, then add it to your home screen. Asked for a code in the app? Type:', 'nodebook' ) . '</p><p class="nb-phone__digits" data-nb-phone-digits></p><p class="nb-muted">' . esc_html__( 'The code works once, for 10 minutes.', 'nodebook' ) . '</p><p class="nb-muted nb-phone__cant">' . esc_html__( 'Can’t scan? Send this link to your phone and open it there:', 'nodebook' ) . ' <code data-nb-phone-link></code></p></div></div></div>';
		} else {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: name */
					__( 'Only %s, who Node works for, can connect a phone.', 'nodebook' ),
					Nodebook_Node::user_first( $owner )
				)
			) . '</p>';
		}
		$devices = Nodebook_App::devices( $owner );
		if ( $devices ) {
			echo '<ul class="nb-phones">';
			foreach ( $devices as $sel => $d ) {
				echo '<li><strong>' . esc_html( $d['name'] ) . '</strong> <span class="nb-muted">' . esc_html(
					sprintf(
						/* translators: 1: date connected, 2: time ago */
						__( 'connected %1$s · last used %2$s ago', 'nodebook' ),
						wp_date( get_option( 'date_format' ), (int) $d['created'] ),
						human_time_diff( (int) $d['seen'], time() )
					)
				) . '</span> <button type="submit" form="nb-app-forget-' . esc_attr( $sel ) . '" class="button-link nb-danger">' . esc_html__( 'Disconnect', 'nodebook' ) . '</button></li>';
			}
			echo '</ul>';
		}
	}

	/** Forms that sit outside the settings form (nested forms are not allowed). */
	private static function phone_forms() {
		foreach ( array_keys( Nodebook_App::devices() ) as $sel ) {
			echo '<form id="nb-app-forget-' . esc_attr( $sel ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" hidden><input type="hidden" name="action" value="nodebook_app_forget"><input type="hidden" name="selector" value="' . esc_attr( $sel ) . '">';
			wp_nonce_field( 'nodebook_app_forget' );
			echo '</form>';
		}
	}

	/** AJAX: a fresh code (and link) to connect a phone. */
	public static function app_code() {
		check_ajax_referer( 'nodebook_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$r = Nodebook_App::create_code( get_current_user_id() );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ) );
		}
		wp_send_json_success( $r );
	}

	public static function app_forget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'nodebook' ), 403 );
		}
		check_admin_referer( 'nodebook_app_forget' );
		Nodebook_App::forget( isset( $_POST['selector'] ) ? sanitize_key( wp_unslash( $_POST['selector'] ) ) : '' );
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-settings' ) . '#nb-phone', 'saved' );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = Nodebook_Settings::all();
		Nodebook_Admin::header( __( 'Settings', 'nodebook' ) );
		settings_errors();
		echo '<div class="nb-settings-layout"><nav class="nb-sections nb-sections--side" aria-label="' . esc_attr__( 'Settings sections', 'nodebook' ) . '" data-nb-spy>';
		foreach ( array(
			'status'      => array( __( 'Status', 'nodebook' ), 'check' ),
			'business'    => array( __( 'Your business', 'nodebook' ), 'briefcase' ),
			'deal-stages' => array( __( 'Deal stages', 'nodebook' ), 'target' ),
			'node'        => array( __( 'Node', 'nodebook' ), 'smile' ),
			'team'        => array( __( 'Team and permissions', 'nodebook' ), 'users' ),
			'capture'     => array( __( 'Capture', 'nodebook' ), 'inbox' ),
			'signals'     => array( __( 'Signals and emails', 'nodebook' ), 'bell' ),
			'visits'      => array( __( 'Visits', 'nodebook' ), 'eye' ),
			'data'        => array( __( 'Data and privacy', 'nodebook' ), 'shield' ),
		) as $id => $item ) {
			if ( 'deal-stages' === $id && ! Nodebook_Deals::on() ) {
				continue;
			}
			$tone = array(
				'status'      => '#34C759',
				'business'    => '#0071E3',
				'deal-stages' => '#00A9A0',
				'node'        => '#FF9500',
				'team'        => '#5856D6',
				'capture'     => '#AF52DE',
				'signals'     => '#FF3B30',
				'visits'      => '#30B0C7',
				'data'        => '#8E8E93',
			)[ $id ] ?? '#8E8E93';
			echo '<a href="#nb-' . esc_attr( $id ) . '"><span class="nb-tile" style="background:' . esc_attr( $tone ) . '">' . wp_kses( Nodebook_Icons::svg( $item[1], 15 ), Nodebook_Icons::kses() ) . '</span>' . esc_html( $item[0] ) . '</a>';
		}
		echo '</nav><div class="nb-settings-main">';
		self::status_card();
		?>
		<form method="post" action="options.php" class="nb-settings">
			<?php settings_fields( 'nodebook' ); ?>

			<?php
			$niches   = Nodebook_Niche::all();
			$detected = Nodebook_Niche::detect();
			?>
			<div class="nb-card nb-section" id="nb-business">
				<h2><?php esc_html_e( 'Your business', 'nodebook' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="nb-niche"><?php esc_html_e( 'What you sell', 'nodebook' ); ?></label></th>
						<td><select id="nb-niche" name="<?php echo esc_attr( self::name( 'niche' ) ); ?>">
							<option value="" <?php selected( $s['niche'], '' ); ?>><?php echo esc_html( sprintf( /* translators: %s: detected business type */ __( 'Detect automatically (now: %s)', 'nodebook' ), $niches[ $detected ]['label'] ) ); ?></option>
							<?php foreach ( $niches as $k => $n ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['niche'], $k ); ?>><?php echo esc_html( $n['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
							<p class="description"><?php esc_html_e( 'Sets the words Nodebook uses (properties, listings, treatments, products), the default high-intent pages and how alerts are written. Your data is the same either way.', 'nodebook' ); ?>
							<a href="<?php echo esc_url( Nodebook_Admin::url( 'nodebook-welcome' ) ); ?>"><?php esc_html_e( 'Run the setup again', 'nodebook' ); ?></a></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Deals', 'nodebook' ); ?></th>
						<td><label><input type="hidden" name="<?php echo esc_attr( self::name( 'deals' ) ); ?>" value="0"><input type="checkbox" name="<?php echo esc_attr( self::name( 'deals' ) ); ?>" value="1" <?php checked( Nodebook_Deals::on() ); ?>> <?php esc_html_e( 'Track deals in a pipeline', 'nodebook' ); ?></label>
							<p class="description"><?php esc_html_e( 'Off for businesses that only need customers, orders and bookings: Deals and the deal cards leave the screens. Deals you made are kept.', 'nodebook' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Full screen', 'nodebook' ); ?></th>
						<td><label><input type="hidden" name="<?php echo esc_attr( self::name( 'full_screen' ) ); ?>" value="0"><input type="checkbox" name="<?php echo esc_attr( self::name( 'full_screen' ) ); ?>" value="1" <?php checked( Nodebook_Admin::app_mode() ); ?>> <?php esc_html_e( 'Open Nodebook as an app of its own', 'nodebook' ); ?></label>
							<p class="description"><?php esc_html_e( 'Hides the WordPress menu and toolbar on Nodebook’s screens. “Back to WordPress” at the bottom of the sidebar takes you back.', 'nodebook' ); ?></p></td>
					</tr>
					<tr id="nb-crm-only">
						<th scope="row"><?php esc_html_e( 'CRM only', 'nodebook' ); ?></th>
						<td><label><input type="hidden" name="<?php echo esc_attr( self::name( 'crm_only' ) ); ?>" value="0"><input type="checkbox" name="<?php echo esc_attr( self::name( 'crm_only' ) ); ?>" value="1" <?php checked( ! empty( $s['crm_only'] ) ); ?>> <?php esc_html_e( 'This site is just for Nodebook', 'nodebook' ); ?></label>
							<p class="description"><?php esc_html_e( 'For a site like crm.yourbusiness.com. Visitors see a sign-in page and nothing else, search engines are kept out, and signing in opens Today. Forms, the webhook and the phone app keep working.', 'nodebook' ); ?></p>
							<?php
							$public = (int) wp_count_posts( 'post' )->publish + (int) wp_count_posts( 'page' )->publish + ( post_type_exists( 'product' ) ? (int) wp_count_posts( 'product' )->publish : 0 );
							if ( $public > 3 ) {
								echo '<p class="nb-warn-line">' . esc_html(
									sprintf(
										/* translators: %s: number of published pages, posts and products */
										_n( 'This site has %s published page, post or product. With CRM only on, visitors no longer see it.', 'This site has %s published pages, posts and products. With CRM only on, visitors no longer see them.', $public, 'nodebook' ),
										number_format_i18n( $public )
									)
								) . '</p>';
							}
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nb-currency"><?php esc_html_e( 'Currency', 'nodebook' ); ?></label></th>
						<td>
						<?php if ( function_exists( 'get_woocommerce_currency' ) ) : ?>
							<p><?php echo esc_html( sprintf( /* translators: %s: currency code */ __( '%s, from WooCommerce.', 'nodebook' ), get_woocommerce_currency() ) ); ?></p>
						<?php else : ?>
							<input type="text" id="nb-currency" class="small-text" maxlength="3" name="<?php echo esc_attr( self::name( 'currency' ) ); ?>" value="<?php echo esc_attr( $s['currency'] ); ?>" placeholder="USD">
						<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Totals and revenue are counted in this currency. Bookings or orders in another currency are shown separately and never converted or added up.', 'nodebook' ); ?></p></td>
					</tr>
					<tr hidden><td colspan="2"><input type="hidden" name="<?php echo esc_attr( self::name( 'bookings' ) ); ?>" value="<?php echo $s['bookings'] ? '1' : '0'; ?>"></td></tr>
				</table>
			</div>

			<?php
			if ( Nodebook_Deals::on() ) {
				Nodebook_Admin_Deals::stages_form();
			}
			?>

			<div class="nb-card nb-section" id="nb-node">
				<h2><?php esc_html_e( 'Node', 'nodebook' ); ?></h2>
				<p class="nb-muted"><?php esc_html_e( 'Node is your assistant: he walks you through setup and, on Today and in the corner of every screen, points out the few things that deserve your attention. No AI and nothing leaves your site: Node reads what Nodebook already knows.', 'nodebook' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Personality', 'nodebook' ); ?></th>
						<td><fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Personality', 'nodebook' ); ?></legend>
							<?php
							foreach ( array(
								'playful' => __( 'Playful: a bit of fun and the odd emoji', 'nodebook' ),
								'calm'    => __( 'Calm: short and to the point', 'nodebook' ),
								'off'     => __( 'Off: no Node, just the lists', 'nodebook' ),
							) as $nodebook_k => $nodebook_label ) :
								?>
								<label><input type="radio" name="<?php echo esc_attr( self::name( 'node_personality' ) ); ?>" value="<?php echo esc_attr( $nodebook_k ); ?>" <?php checked( $nodebook_k, $s['node_personality'] ); ?>> <?php echo esc_html( $nodebook_label ); ?></label><br>
							<?php endforeach; ?>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Morning note', 'nodebook' ); ?></th>
						<td><label><input type="hidden" name="<?php echo esc_attr( self::name( 'node_email' ) ); ?>" value="0"><input type="checkbox" name="<?php echo esc_attr( self::name( 'node_email' ) ); ?>" value="1" <?php checked( ! empty( $s['node_email'] ) ); ?> data-nb-toggles="#nb-note-when"> <?php esc_html_e( 'Email me what to focus on', 'nodebook' ); ?></label>
							<div class="nb-when" id="nb-note-when">
								<label for="nb-note-time"><?php esc_html_e( 'At', 'nodebook' ); ?></label> <input type="time" id="nb-note-time" name="<?php echo esc_attr( self::name( 'node_email_time' ) ); ?>" value="<?php echo esc_attr( Nodebook_Node::send_time() ); ?>" step="300" required>
								<span class="nb-when__on"><?php esc_html_e( 'on', 'nodebook' ); ?></span>
								<span class="nb-days" role="group" aria-label="<?php esc_attr_e( 'Days', 'nodebook' ); ?>">
								<?php
								$nodebook_days  = Nodebook_Node::send_days();
								$nodebook_start = (int) get_option( 'start_of_week', 1 );
								global $wp_locale;
								for ( $nodebook_i = 0; $nodebook_i < 7; $nodebook_i++ ) {
									$nodebook_d = ( $nodebook_start + $nodebook_i ) % 7;
									echo '<label class="nb-day"><input type="checkbox" name="' . esc_attr( self::name( 'node_email_days', true ) ) . '" value="' . esc_attr( (string) $nodebook_d ) . '" ' . checked( in_array( $nodebook_d, $nodebook_days, true ), true, false ) . '><span title="' . esc_attr( $wp_locale->get_weekday( $nodebook_d ) ) . '">' . esc_html( $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $nodebook_d ) ) ) . '</span></label>';
								}
								?>
								</span>
								<span class="nb-when__quick"><button type="button" class="button-link" data-nb-days="0,1,2,3,4,5,6"><?php esc_html_e( 'Every day', 'nodebook' ); ?></button> · <button type="button" class="button-link" data-nb-days="1,2,3,4,5"><?php esc_html_e( 'Workdays', 'nodebook' ); ?></button></span>
							</div>
							<p class="description"><?php
							$nodebook_next = Nodebook_Node::next_send();
							esc_html_e( 'Only on days when something needs you. Sent to Node’s owner below, in your site’s time zone.', 'nodebook' );
							if ( ! empty( $s['node_email'] ) && $nodebook_next ) {
								echo ' ' . esc_html(
									sprintf(
										/* translators: %s: date and time */
										__( 'Next one: %s.', 'nodebook' ),
										wp_date( 'l ' . get_option( 'time_format' ), $nodebook_next )
									)
								);
							}
							?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Growth tips', 'nodebook' ); ?></th>
						<td><label><input type="hidden" name="<?php echo esc_attr( self::name( 'node_growth' ) ); ?>" value="0"><input type="checkbox" name="<?php echo esc_attr( self::name( 'node_growth' ) ); ?>" value="1" <?php checked( ! empty( $s['node_growth'] ) ); ?>> <?php esc_html_e( 'Let Node point out what helps you get found: Google, AI answers, content and reviews', 'nodebook' ); ?></label>
							<p class="description"><?php esc_html_e( 'Node looks at your own pages once a day (nothing is sent anywhere) and counts visits from AI crawlers and pages people could not find. Administrators see the tips under Journeys → Growth.', 'nodebook' ); ?></p></td>
					</tr>
					<tr id="nb-phone">
						<th scope="row"><?php esc_html_e( 'Node on your phone', 'nodebook' ); ?></th>
						<td><?php self::phone_row(); ?></td>
					</tr>
					<tr id="nb-desktop">
						<th scope="row"><?php esc_html_e( 'Nodebook on your computer', 'nodebook' ); ?></th>
						<td><?php Nodebook_Desktop::row(); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="nb-node-owner"><?php esc_html_e( 'Node works for', 'nodebook' ); ?></label></th>
						<td><select id="nb-node-owner" name="<?php echo esc_attr( self::name( 'node_owner' ) ); ?>">
							<?php
							$nodebook_owner = Nodebook_Node::owner();
							foreach ( get_users(
								array(
									'role'    => 'administrator',
									'orderby' => 'display_name',
									'fields'  => array( 'ID', 'display_name' ),
									'number'  => 50,
								)
							) as $nodebook_u ) :
								?>
								<option value="<?php echo esc_attr( $nodebook_u->ID ); ?>" <?php selected( $nodebook_owner, (int) $nodebook_u->ID ); ?>><?php echo esc_html( $nodebook_u->display_name ); ?></option>
							<?php endforeach; ?>
						</select>
							<p class="description"><?php esc_html_e( 'The owner: gets the morning note and is the only one who can connect a phone. Everyone on the team still sees their own focus on Today.', 'nodebook' ); ?></p></td>
					</tr>
				</table>
			</div>

			<div class="nb-card nb-section" id="nb-team">
				<h2><?php esc_html_e( 'Team', 'nodebook' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Who uses Nodebook', 'nodebook' ); ?></th>
						<td><fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Who uses Nodebook', 'nodebook' ); ?></legend>
							<?php $nodebook_size = '' !== (string) $s['team_size'] ? $s['team_size'] : ( Nodebook_Team::is_team() ? 'team' : 'solo' ); ?>
							<label><input type="radio" data-nb-team-size name="<?php echo esc_attr( self::name( 'team_size' ) ); ?>" value="solo" <?php checked( 'solo', $nodebook_size ); ?>> <?php esc_html_e( 'Just me: keep it simple, no owners, assignees or “Mine / Everyone” switches', 'nodebook' ); ?></label><br>
							<label><input type="radio" data-nb-team-size name="<?php echo esc_attr( self::name( 'team_size' ) ); ?>" value="team" <?php checked( 'team', $nodebook_size ); ?>> <?php esc_html_e( 'Me and my team: contacts, deals and tasks have an owner, and everyone gets their own list', 'nodebook' ); ?></label>
						</fieldset></td>
					</tr>
					<tr class="nb-team-only"<?php echo 'solo' === $nodebook_size ? ' hidden' : ''; ?>>
						<th scope="row"><?php esc_html_e( 'Who can use Nodebook', 'nodebook' ); ?></th>
						<td>
							<div class="nb-checkrow">
							<?php foreach ( Nodebook_Team::eligible_roles() as $role => $label ) : ?>
								<label class="nb-int"><input type="checkbox" name="<?php echo esc_attr( self::name( 'team_roles', true ) ); ?>" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, (array) $s['team_roles'], true ) ); ?>> <?php echo esc_html( translate_user_role( $label ) ); ?></label>
							<?php endforeach; ?>
							</div>
							<p class="description"><?php esc_html_e( 'Administrators always can. People with these roles can be owners and get alerts about their own contacts; what else they see and may do is set below. Only administrators see Settings. Customer and subscriber roles are never offered: they would see your whole CRM.', 'nodebook' ); ?></p>
							<p class="description"><?php
							echo wp_kses(
								sprintf(
									/* translators: %s: link to add a user */
									__( 'For someone who should only use the CRM (a salesperson, an assistant), <a href="%s">add a user</a> with the role <strong>Nodebook user</strong>: they see Nodebook and their own profile, nothing else in WordPress.', 'nodebook' ),
									esc_url( admin_url( 'user-new.php' ) )
								),
								array(
									'a'      => array( 'href' => array() ),
									'strong' => array(),
								)
							);
							?></p>
						</td>
					</tr>
					<tr class="nb-team-only"<?php echo 'solo' === $nodebook_size ? ' hidden' : ''; ?>>
						<th scope="row"><label for="nb-default-owner"><?php esc_html_e( 'New contacts go to', 'nodebook' ); ?></label></th>
						<td><select id="nb-default-owner" name="<?php echo esc_attr( self::name( 'default_owner' ) ); ?>">
							<option value="0"><?php esc_html_e( 'Nobody (unassigned)', 'nodebook' ); ?></option>
							<?php foreach ( Nodebook_Team::users() as $uid => $uname ) : ?>
								<option value="<?php echo esc_attr( $uid ); ?>" <?php selected( (int) $s['default_owner'], $uid ); ?>><?php echo esc_html( $uname ); ?></option>
							<?php endforeach; ?>
						</select>
							<p class="description"><?php esc_html_e( 'Alerts about a contact go to its owner. Unassigned contacts show up in everyone’s follow-up list, and their alerts go to the addresses under Signals.', 'nodebook' ); ?></p></td>
					</tr>
					<tr class="nb-team-only"<?php echo 'solo' === $nodebook_size ? ' hidden' : ''; ?> id="nb-permissions">
						<th scope="row"><?php esc_html_e( 'Who sees which contacts', 'nodebook' ); ?></th>
						<td><fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Who sees which contacts', 'nodebook' ); ?></legend>
							<?php
							foreach ( array(
								'all'            => __( 'Everyone sees all contacts', 'nodebook' ),
								'own_unassigned' => __( 'Each person sees their own contacts plus unassigned ones (new leads nobody picked up yet)', 'nodebook' ),
								'own'            => __( 'Each person sees only their own contacts', 'nodebook' ),
							) as $nodebook_k => $nodebook_label ) :
								?>
								<label><input type="radio" name="<?php echo esc_attr( self::name( 'visibility' ) ); ?>" value="<?php echo esc_attr( $nodebook_k ); ?>" <?php checked( $nodebook_k, $s['visibility'] ); ?>> <?php echo esc_html( $nodebook_label ); ?></label><br>
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Administrators always see everything. With "own contacts", lists, Today, the Board, Deals, search, segments, exports and the AI assistants module only show a person’s own contacts, and contacts they add are assigned to them. Their deals and tasks stay visible to them. Importing then needs an administrator, because an import updates contacts by email address.', 'nodebook' ); ?></p></td>
					</tr>
					<tr class="nb-team-only"<?php echo 'solo' === $nodebook_size ? ' hidden' : ''; ?>>
						<th scope="row"><?php esc_html_e( 'Exporting and deleting', 'nodebook' ); ?></th>
						<td>
							<div class="nb-pair">
							<p class="nb-pair__item"><label for="nb-can-export"><?php esc_html_e( 'Export to CSV', 'nodebook' ); ?></label>
							<select id="nb-can-export" name="<?php echo esc_attr( self::name( 'can_export' ) ); ?>">
								<option value="all" <?php selected( 'all', $s['can_export'] ); ?>><?php esc_html_e( 'Everyone who uses Nodebook', 'nodebook' ); ?></option>
								<option value="admins" <?php selected( 'admins', $s['can_export'] ); ?>><?php esc_html_e( 'Administrators only', 'nodebook' ); ?></option>
							</select></p>
							<p class="nb-pair__item"><label for="nb-can-delete"><?php esc_html_e( 'Delete and merge', 'nodebook' ); ?></label>
							<select id="nb-can-delete" name="<?php echo esc_attr( self::name( 'can_delete' ) ); ?>">
								<option value="all" <?php selected( 'all', $s['can_delete'] ); ?>><?php esc_html_e( 'Everyone who uses Nodebook', 'nodebook' ); ?></option>
								<option value="admins" <?php selected( 'admins', $s['can_delete'] ); ?>><?php esc_html_e( 'Administrators only', 'nodebook' ); ?></option>
							</select></p>
							</div>
							<p class="description"><?php
							echo wp_kses(
								sprintf(
									/* translators: 1: capability, 2: capability, 3: capability */
									__( 'Deleting covers contacts, companies and deals, and merging duplicates. To give one person or role more than this, add the capability %1$s, %2$s or %3$s with a role editor plugin.', 'nodebook' ),
									'<code>' . Nodebook_Team::SEE_ALL . '</code>',
									'<code>' . Nodebook_Team::EXPORT . '</code>',
									'<code>' . Nodebook_Team::DELETE . '</code>'
								),
								array( 'code' => array() )
							);
							?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="nb-card nb-section" id="nb-capture">
				<h2><?php esc_html_e( 'Capture', 'nodebook' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Sources', 'nodebook' ); ?></th>
						<td>
							<?php
							$nodebook_on = array();
							foreach ( Nodebook_Forms::integrations() as $nodebook_key => $nodebook_int ) {
								if ( in_array( $nodebook_key, (array) $s['forms'], true ) ) {
									echo '<input type="hidden" name="' . esc_attr( self::name( 'forms', true ) ) . '" value="' . esc_attr( $nodebook_key ) . '">';
									if ( call_user_func( $nodebook_int[1] ) ) {
										$nodebook_on[] = $nodebook_int[0];
									}
								}
							}
							if ( $s['any_form'] ) {
								$nodebook_on[] = __( 'any other form', 'nodebook' );
							}
							if ( $s['capture_registrations'] ) {
								$nodebook_on[] = __( 'WordPress sign-ups', 'nodebook' );
							}
							if ( $s['bookings'] ) {
								foreach ( Nodebook_Bookings::integrations() as $nodebook_int ) {
									if ( call_user_func( $nodebook_int[1] ) ) {
										$nodebook_on[] = $nodebook_int[0];
									}
								}
							}
							?>
							<input type="hidden" name="<?php echo esc_attr( self::name( 'any_form' ) ); ?>" value="<?php echo $s['any_form'] ? '1' : '0'; ?>">
							<input type="hidden" name="<?php echo esc_attr( self::name( 'capture_registrations' ) ); ?>" value="<?php echo $s['capture_registrations'] ? '1' : '0'; ?>">
							<p class="nb-sources">
							<?php
							echo esc_html(
								$nodebook_on
									/* translators: %s: list of form plugins and other sources */
									? sprintf( __( 'Capturing from %s.', 'nodebook' ), implode( ', ', $nodebook_on ) )
									: __( 'Nothing is being captured yet.', 'nodebook' )
							);
							?>
							<a class="button button-small" href="<?php echo esc_url( Nodebook_Admin::url( 'nodebook-integrations' ) ); ?>"><?php esc_html_e( 'Manage in Integrations', 'nodebook' ); ?></a></p>
							<p class="description"><?php esc_html_e( 'Every submission with an email address (or phone number) becomes a contact. Name, phone, company, job title, website and address fields are recognised automatically, in several languages. Everything else is kept as custom fields.', 'nodebook' ); ?></p>
						</td>
					</tr>
					<?php if ( Nodebook_Woocommerce::active() ) : ?>
					<tr id="nb-woo">
						<th scope="row"><?php esc_html_e( 'Shop customers', 'nodebook' ); ?></th>
						<td><fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Shop customers', 'nodebook' ); ?></legend>
							<?php
							$nodebook_mode = Nodebook_Woocommerce::mode();
							foreach ( array(
								'orders'   => __( 'Every buyer becomes a contact at checkout', 'nodebook' ),
								'paid'     => __( 'Only once an order is paid (skips failed and abandoned checkouts)', 'nodebook' ),
								'existing' => __( 'Only add orders to people already in Nodebook', 'nodebook' ),
								'off'      => __( 'Nothing from WooCommerce', 'nodebook' ),
							) as $nodebook_k => $nodebook_label ) :
								?>
								<label><input type="radio" name="<?php echo esc_attr( self::name( 'woo_capture' ) ); ?>" value="<?php echo esc_attr( $nodebook_k ); ?>" <?php checked( $nodebook_k, $nodebook_mode ); ?>> <?php echo esc_html( $nodebook_label ); ?></label><br>
							<?php endforeach; ?>
						</fieldset>
						<p><label><input type="checkbox" name="<?php echo esc_attr( self::name( 'woo_history' ) ); ?>" value="1" <?php checked( ! empty( $s['woo_history'] ) ); ?>> <?php esc_html_e( 'When a buyer becomes a contact, also bring in their earlier orders', 'nodebook' ); ?></label></p>
						<p class="description"><?php
						echo wp_kses(
							sprintf(
								/* translators: %s: link to Import & Export */
								__( 'Customers from before Nodebook never come in by themselves: %s when you are ready.', 'nodebook' ),
								'<a href="' . esc_url( Nodebook_Admin::url( 'nodebook-tools' ) . '#nb-woo-import' ) . '">' . esc_html__( 'import past orders', 'nodebook' ) . '</a>'
							),
							array( 'a' => array( 'href' => array() ) )
						);
						?></p></td>
					</tr>
					<?php else : ?>
						<tr hidden><td colspan="2"><input type="hidden" name="<?php echo esc_attr( self::name( 'woo_capture' ) ); ?>" value="<?php echo esc_attr( (string) $s['woo_capture'] ); ?>">
						<input type="hidden" name="<?php echo esc_attr( self::name( 'woo_sync' ) ); ?>" value="<?php echo $s['woo_sync'] ? '1' : '0'; ?>">
						<input type="hidden" name="<?php echo esc_attr( self::name( 'woo_history' ) ); ?>" value="<?php echo ! empty( $s['woo_history'] ) ? '1' : '0'; ?>"></td></tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><label for="nb-policy"><?php esc_html_e( 'When a contact already exists', 'nodebook' ); ?></label></th>
						<td><select id="nb-policy" name="<?php echo esc_attr( self::name( 'update_policy' ) ); ?>">
							<option value="fill" <?php selected( $s['update_policy'], 'fill' ); ?>><?php esc_html_e( 'Only fill in empty fields (recommended)', 'nodebook' ); ?></option>
							<option value="overwrite" <?php selected( $s['update_policy'], 'overwrite' ); ?>><?php esc_html_e( 'Overwrite with the newest submission', 'nodebook' ); ?></option>
						</select></td>
					</tr>
					<tr>
						<th scope="row"><label for="nb-status"><?php esc_html_e( 'Status for new contacts', 'nodebook' ); ?></label></th>
						<td><select id="nb-status" name="<?php echo esc_attr( self::name( 'default_status' ) ); ?>">
							<?php foreach ( Nodebook_Fields::statuses() as $k => $l ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['default_status'], $k ); ?>><?php echo esc_html( $l ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Companies', 'nodebook' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::name( 'auto_company' ) ); ?>" value="1" <?php checked( $s['auto_company'] ); ?>> <?php esc_html_e( 'Create a company from business email domains (never from Gmail, Outlook and other free mail)', 'nodebook' ); ?></label></td>
					</tr>
				</table>
			</div>

			<div class="nb-card nb-section" id="nb-signals">
				<h2><?php esc_html_e( 'Signals', 'nodebook' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'First touch', 'nodebook' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::name( 'attribution' ) ); ?>" value="1" <?php checked( $s['attribution'] ); ?>> <?php esc_html_e( 'Remember where each visitor first came from (campaign tags, ad clicks, search, social, AI assistants, referrals)', 'nodebook' ); ?></label>
							<p class="description"><?php esc_html_e( 'Stored in a first-party cookie (nodebook_src) without any identifier and saved on the contact once they submit a form or order. Respects the consent setting below.', 'nodebook' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="nb-intent"><?php esc_html_e( 'High-intent pages', 'nodebook' ); ?></label></th>
						<td><textarea id="nb-intent" rows="6" class="large-text code" name="<?php echo esc_attr( self::name( 'intent_pages' ) ); ?>" placeholder="<?php echo esc_attr( implode( "\n", (array) Nodebook_Niche::get( 'intent' ) ) ); ?>"><?php echo esc_textarea( $s['intent_pages'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One path per line; * matches anything (e.g. /pricing*, /services/*/quote). A known contact viewing one of these is marked “hot” for 7 days. Leave empty to use the defaults for your business type (shown greyed out).', 'nodebook' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Clicks', 'nodebook' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::name( 'clicks' ) ); ?>" value="1" <?php checked( $s['clicks'] ); ?>> <?php esc_html_e( 'Record clicks on phone, WhatsApp, email, booking-engine, directions and download links', 'nodebook' ); ?></label>
							<p class="description"><?php esc_html_e( 'Known contacts only (unless you track all visitors). A call or WhatsApp click is often the conversion itself, so it counts as high intent and alerts you.', 'nodebook' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Instant email alerts', 'nodebook' ); ?></th>
						<td>
							<label><input type="radio" name="<?php echo esc_attr( self::name( 'alert_mode' ) ); ?>" value="intent" <?php checked( $s['alert_mode'], 'intent' ); ?>> <?php esc_html_e( 'When a known contact views a high-intent page (recommended)', 'nodebook' ); ?></label><br>
							<label><input type="radio" name="<?php echo esc_attr( self::name( 'alert_mode' ) ); ?>" value="any" <?php checked( $s['alert_mode'], 'any' ); ?>> <?php esc_html_e( 'Whenever a known contact comes back', 'nodebook' ); ?></label><br>
							<label><input type="radio" name="<?php echo esc_attr( self::name( 'alert_mode' ) ); ?>" value="off" <?php checked( $s['alert_mode'], 'off' ); ?>> <?php esc_html_e( 'Only for contacts I watch', 'nodebook' ); ?></label>
							<p class="description"><?php esc_html_e( 'Contacts you watch (★ on their profile) always alert when they come back. At most one alert per contact every 6 hours.', 'nodebook' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nb-alert-email"><?php esc_html_e( 'Send alerts to', 'nodebook' ); ?></label></th>
						<td><input type="text" id="nb-alert-email" class="regular-text" name="<?php echo esc_attr( self::name( 'alert_email' ) ); ?>" value="<?php echo esc_attr( $s['alert_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
							<p class="description"><?php esc_html_e( 'Comma-separated. Empty = the site admin email.', 'nodebook' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Daily digest', 'nodebook' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::name( 'digest' ) ); ?>" value="1" <?php checked( $s['digest'] ); ?>> <?php esc_html_e( 'One email a day with known contacts who visited, new contacts and orders (only when something happened)', 'nodebook' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Weekly summary', 'nodebook' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::name( 'weekly' ) ); ?>" value="1" <?php checked( $s['weekly'] ); ?>> <?php esc_html_e( 'How the week went: new contacts by source, form submissions, orders and revenue compared with last week, pipeline movement and the pages people looked at most', 'nodebook' ); ?></label>
							<p class="nb-inline-fields">
								<label for="nb-weekly-day"><?php esc_html_e( 'Every', 'nodebook' ); ?></label>
								<select id="nb-weekly-day" name="<?php echo esc_attr( self::name( 'weekly_day' ) ); ?>">
									<?php
									global $wp_locale;
									for ( $nodebook_d = 1; $nodebook_d <= 7; $nodebook_d++ ) {
										$nodebook_w = $nodebook_d % 7;
										echo '<option value="' . esc_attr( $nodebook_w ) . '"' . selected( (int) $s['weekly_day'], $nodebook_w, false ) . '>' . esc_html( $wp_locale ? $wp_locale->get_weekday( $nodebook_w ) : (string) $nodebook_w ) . '</option>';
									}
									?>
								</select>
								<label for="nb-weekly-email"><?php esc_html_e( 'to', 'nodebook' ); ?></label>
								<input type="text" id="nb-weekly-email" class="regular-text" name="<?php echo esc_attr( self::name( 'weekly_email' ) ); ?>" value="<?php echo esc_attr( $s['weekly_email'] ); ?>" placeholder="<?php echo esc_attr( Nodebook_Alerts::recipients() ); ?>">
							</p>
							<p class="description"><?php esc_html_e( 'Comma-separated, e.g. the owner and the accountant. Empty = the alert addresses above. Sent with your site’s normal WordPress email (and your SMTP plugin, if you use one), in the morning. Skipped in a week with no activity.', 'nodebook' ); ?>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nodebook_test_weekly' ), 'nodebook_test_weekly' ) ); ?>"><?php esc_html_e( 'Send one now', 'nodebook' ); ?></a></p></td>
					</tr>
					<tr id="nb-templates">
						<th scope="row"><?php esc_html_e( 'Reply templates', 'nodebook' ); ?></th>
						<td>
							<?php
							$nodebook_tpl = array_values( (array) $s['templates'] );
							$nodebook_n   = min( 10, count( $nodebook_tpl ) + 2 );
							for ( $nodebook_i = 0; $nodebook_i < $nodebook_n; $nodebook_i++ ) :
								$nodebook_row = $nodebook_tpl[ $nodebook_i ] ?? array( 'name' => '', 'text' => '' );
								?>
								<div class="nb-tpl-row">
									<label class="screen-reader-text" for="nb-tpl-name-<?php echo esc_attr( $nodebook_i ); ?>"><?php esc_html_e( 'Template name', 'nodebook' ); ?></label>
									<input type="text" id="nb-tpl-name-<?php echo esc_attr( $nodebook_i ); ?>" name="<?php echo esc_attr( self::name( 'templates' ) . '[' . $nodebook_i . '][name]' ); ?>" value="<?php echo esc_attr( $nodebook_row['name'] ); ?>" placeholder="<?php esc_attr_e( 'Name, e.g. First reply', 'nodebook' ); ?>" maxlength="60">
									<label class="screen-reader-text" for="nb-tpl-text-<?php echo esc_attr( $nodebook_i ); ?>"><?php esc_html_e( 'Template text', 'nodebook' ); ?></label>
									<textarea id="nb-tpl-text-<?php echo esc_attr( $nodebook_i ); ?>" name="<?php echo esc_attr( self::name( 'templates' ) . '[' . $nodebook_i . '][text]' ); ?>" rows="2" maxlength="1000" placeholder="<?php esc_attr_e( 'Hi {first_name}, thanks for asking about {item}…', 'nodebook' ); ?>"><?php echo esc_textarea( $nodebook_row['text'] ); ?></textarea>
								</div>
							<?php endfor; ?>
							<p class="description"><?php esc_html_e( 'Texts you send often, picked next to the WhatsApp and Email buttons. {first_name}, {item} (what they looked at most), {site} and {my_name} are filled in. Leave the text empty to remove one. Up to 10.', 'nodebook' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Snoozed contacts', 'nodebook' ); ?></th>
						<td><fieldset>
							<label><input type="radio" name="<?php echo esc_attr( self::name( 'snooze' ) ); ?>" value="early" <?php checked( 'early', $s['snooze'] ); ?>> <?php esc_html_e( 'Bring them back early when they show new interest (a return visit, a high-intent page)', 'nodebook' ); ?></label><br>
							<label><input type="radio" name="<?php echo esc_attr( self::name( 'snooze' ) ); ?>" value="strict" <?php checked( 'strict', $s['snooze'] ); ?>> <?php esc_html_e( 'Keep them snoozed until the date', 'nodebook' ); ?></label>
						</fieldset>
						<p class="description"><?php esc_html_e( 'A new inquiry (a form or message they send) always puts them back on the list right away.', 'nodebook' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Gone quiet', 'nodebook' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::name( 'quiet' ) ); ?>" value="1" <?php checked( $s['quiet'] ); ?>> <?php esc_html_e( 'Also put good contacts on the follow-up list when they go quiet', 'nodebook' ); ?></label>
							<?php $nodebook_q = Nodebook_Followup::quiet_days(); ?>
							<p class="description"><?php echo esc_html( sprintf( /* translators: 1, 2, 3: days */ __( 'A lead or prospect with no status change, contact or visit in %1$d days; someone who came back three or more times and then stopped for %3$d days; a customer not back on the site in %2$d days. Each person shows up once, for a week; Done or Snooze takes them off.', 'nodebook' ), $nodebook_q['stalled'], $nodebook_q['customer'], $nodebook_q['cooling'] ) ); ?></p></td>
					</tr>
				</table>
			</div>

			<div class="nb-card nb-section" id="nb-visits">
				<h2><?php esc_html_e( 'Visits', 'nodebook' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Track visits', 'nodebook' ); ?></th>
						<td>
							<label><input type="radio" name="<?php echo esc_attr( self::name( 'tracking_mode' ) ); ?>" value="known" <?php checked( $s['tracking_mode'], 'known' ); ?>> <strong><?php esc_html_e( 'Known contacts only (recommended)', 'nodebook' ); ?></strong> — <?php esc_html_e( 'after someone submits a form, orders or logs in, their return visits and pages appear on their timeline.', 'nodebook' ); ?></label><br>
							<label><input type="radio" name="<?php echo esc_attr( self::name( 'tracking_mode' ) ); ?>" value="all" <?php checked( $s['tracking_mode'], 'all' ); ?>> <strong><?php esc_html_e( 'Everyone', 'nodebook' ); ?></strong> — <?php esc_html_e( 'also keeps anonymous browsing, attached to the contact once they identify. Usually needs cookie consent.', 'nodebook' ); ?></label><br>
							<label><input type="radio" name="<?php echo esc_attr( self::name( 'tracking_mode' ) ); ?>" value="off" <?php checked( $s['tracking_mode'], 'off' ); ?>> <strong><?php esc_html_e( 'Off', 'nodebook' ); ?></strong></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Consent', 'nodebook' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::name( 'require_consent' ) ); ?>" value="1" <?php checked( $s['require_consent'] ); ?>> <?php esc_html_e( 'Only track after the visitor accepts “statistics” cookies', 'nodebook' ); ?></label>
							<?php $nodebook_cmp = Nodebook_Consent::detected(); ?>
							<p class="description">
								<?php
								echo esc_html(
									$nodebook_cmp
										/* translators: %s: consent plugins */
										? sprintf( __( 'Detected: %s. Nodebook waits for statistics/analytics consent from it, and shows no banner of its own.', 'nodebook' ), implode( ', ', $nodebook_cmp ) )
										: __( 'Nodebook shows no banner of its own: it follows the consent banner you already use. Supported: Complianz, CookieYes, Cookiebot, Borlabs, Real Cookie Banner, GDPR Cookie Compliance, Google Consent Mode and any plugin using the WP Consent API. Other banners can call window.nodebookConsent(true).', 'nodebook' )
								);
								?>
							</p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Never track these roles', 'nodebook' ); ?></th>
						<td>
							<?php foreach ( wp_roles()->get_names() as $role => $label ) : ?>
								<label class="nb-int"><input type="checkbox" name="<?php echo esc_attr( self::name( 'exclude_roles', true ) ); ?>" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, (array) $s['exclude_roles'], true ) ); ?>> <?php echo esc_html( translate_user_role( $label ) ); ?></label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nb-anon"><?php esc_html_e( 'Delete anonymous history after', 'nodebook' ); ?></label></th>
						<td><input type="number" class="small-text" id="nb-anon" min="1" max="365" name="<?php echo esc_attr( self::name( 'anon_retention' ) ); ?>" value="<?php echo esc_attr( $s['anon_retention'] ); ?>"> <?php esc_html_e( 'days', 'nodebook' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="nb-pv"><?php esc_html_e( 'Delete page views of contacts after', 'nodebook' ); ?></label></th>
						<td><input type="number" class="small-text" id="nb-pv" min="0" max="3650" name="<?php echo esc_attr( self::name( 'pageview_retention' ) ); ?>" value="<?php echo esc_attr( $s['pageview_retention'] ); ?>"> <?php esc_html_e( 'days (0 = keep). Visit counts and other activity are always kept.', 'nodebook' ); ?></td>
					</tr>
				</table>
			</div>

			<div class="nb-card nb-section" id="nb-data">
				<h2><?php esc_html_e( 'Data', 'nodebook' ); ?></h2>
				<p><label><input type="checkbox" name="<?php echo esc_attr( self::name( 'delete_on_uninstall' ) ); ?>" value="1" <?php checked( $s['delete_on_uninstall'] ); ?>> <?php esc_html_e( 'Delete all CRM data when the plugin is deleted', 'nodebook' ); ?></label></p>
				<p class="description"><?php esc_html_e( 'Contacts can be exported and erased per person from Tools → Export / Erase Personal Data.', 'nodebook' ); ?></p>
			</div>

			<?php do_action( 'nodebook_settings_sections', $s ); ?>
			<div class="nb-savebar"><span class="nb-savebar__hint" aria-hidden="true"><kbd>⌘S</kbd> / <kbd>Ctrl S</kbd></span><?php submit_button( __( 'Save settings', 'nodebook' ), 'primary', 'submit', false ); ?></div>
		</form>
		<?php
		self::phone_forms();
		echo '</div></div>';
		Nodebook_Admin::footer();
	}
}
