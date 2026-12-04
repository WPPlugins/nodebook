<?php
/**
 * Integrations → Email tools: connect MailPoet, Mailchimp or Brevo in two steps (key, then list), see what was
 * synced, sync existing subscribers, disconnect.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Sync {

	private static $tones = array(
		'mailpoet'  => '#FE5301',
		'mailchimp' => '#FFE01B',
		'brevo'     => '#0B996E',
	);

	public static function init() {
		add_action( 'nodebook_integrations_screen', array( __CLASS__, 'section' ), 5 );
	}

	private static function tile( $key, $name ) {
		$ink = 'mailchimp' === $key ? '#1c1c1e' : '#fff';
		return '<span class="nb-itile" style="background:' . esc_attr( self::$tones[ $key ] ?? '#8E8E93' ) . ';color:' . esc_attr( $ink ) . '" aria-hidden="true">' . esc_html( mb_substr( $name, 0, 2 ) ) . '</span>';
	}

	public static function section() {
		$s         = Nodebook_Sync::settings();
		$connected = Nodebook_Sync::provider();
		$names     = Nodebook_Sync::providers();
		$subs      = (int) ( Nodebook_Subscription::counts()['subscribed'] ?? 0 );

		echo '<section class="nb-igroup" id="nb-int-email-tools"><h2 class="nb-igroup__title">' . esc_html__( 'Email tools', 'nodebook' ) . '</h2><ul class="nb-card nb-ilist">';
		$err = get_transient( 'nodebook_sync_error_' . get_current_user_id() );
		if ( $err ) {
			delete_transient( 'nodebook_sync_error_' . get_current_user_id() );
			echo '<li class="nb-irow nb-irow--note nb-sync__error" role="alert">' . esc_html( $err ) . '</li>';
		}
		// Emails the site sends (order and booking confirmations) on the timeline.
		$out = Nodebook_Outbox::on();
		echo '<li class="nb-irow' . ( $out ? '' : ' is-off' ) . '" id="nb-int-outbox"><span class="nb-itile" style="background:#5AC8FA" aria-hidden="true">' . wp_kses( Nodebook_Icons::svg( 'mail', 18 ), Nodebook_Icons::kses() ) . '</span><div class="nb-irow__main"><strong>' . esc_html__( 'Emails your site sends', 'nodebook' ) . '</strong><span class="nb-irow__line">' . ( $out ? '<i class="nb-dot" aria-hidden="true"></i>' : '' ) . esc_html( $out ? __( 'On: order and booking confirmations and other emails to a contact show on their timeline (subject only)', 'nodebook' ) : __( 'Off: emails your site sends are not shown on timelines', 'nodebook' ) ) . '</span></div><div class="nb-irow__do">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_integration"><input type="hidden" name="key" value="outbox"><input type="hidden" name="back" value="outbox">';
		wp_nonce_field( 'nodebook_integration' );
		echo '<input type="hidden" name="on" value="0"><label class="screen-reader-text" for="nb-sw-outbox">' . esc_html__( 'Emails your site sends', 'nodebook' ) . '</label><input type="checkbox" class="nb-switch" id="nb-sw-outbox" name="on" value="1" ' . checked( $out, true, false ) . ' data-nb-autosubmit></form></div></li>';

		if ( $connected ) {
			$list = '' !== (string) $s['listname'] ? (string) $s['listname'] : (string) $s['list'];
			/* translators: 1: list name, 2: number of updates */
			$line = sprintf( __( 'Syncing with the list "%1$s" · %2$s updates sent', 'nodebook' ), $list, number_format_i18n( (int) $s['synced'] ) );
			echo '<li class="nb-irow" id="nb-int-sync">' . self::tile( $connected, $names[ $connected ] ) . '<div class="nb-irow__main"><strong>' . esc_html( $names[ $connected ] ) . '</strong>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tile() escapes.
			echo '<span class="nb-irow__line"><i class="nb-dot" aria-hidden="true"></i>' . esc_html( $line ) . '</span>';
			if ( '' !== (string) $s['error'] ) {
				echo '<span class="nb-irow__line nb-sync__error">' . esc_html( $s['error'] ) . '</span>';
			}
			if ( $s['bulk'] ) {
				echo '<span class="nb-irow__line">' . esc_html__( 'Sending your existing subscribers in the background…', 'nodebook' ) . '</span>';
			}
			echo '</div><div class="nb-irow__do">';
			if ( ! $s['bulk'] && $subs ) {
				self::button(
					'bulk',
					/* translators: %s: number of subscribers */
					sprintf( _n( 'Send %s subscriber', 'Send all %s subscribers', $subs, 'nodebook' ), number_format_i18n( $subs ) ),
					'button-small'
				);
			}
			self::button( 'disconnect', __( 'Disconnect', 'nodebook' ), 'button-small' );
			echo '</div></li>';
			echo '<li class="nb-irow nb-irow--note"><span class="nb-muted">' . esc_html__( 'New subscribers go to the list, and unsubscribes, bounces and spam complaints are unsubscribed there too. Unsubscribes in the tool come back to Nodebook once a day.', 'nodebook' ) . '</span></li>';
		} else {
			foreach ( $names as $key => $name ) {
				if ( 'mailpoet' === $key && ! Nodebook_Sync::mailpoet_active() ) {
					continue;
				}
				$pending = $key === $s['provider'] && '' === (string) $s['list'] && ( 'mailpoet' === $key || '' !== (string) $s['key'] );
				$what    = array(
					'mailpoet'  => __( 'Found on this site. Keep your MailPoet list in step with Nodebook.', 'nodebook' ),
					'mailchimp' => __( 'Keep a Mailchimp audience in step with Nodebook. Needs an API key.', 'nodebook' ),
					'brevo'     => __( 'Keep a Brevo list in step with Nodebook. Needs an API key.', 'nodebook' ),
				);
				echo '<li class="nb-irow nb-arow is-off" id="nb-int-sync-' . esc_attr( $key ) . '"><form class="nb-arow__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_sync"><input type="hidden" name="do" value="connect"><input type="hidden" name="provider" value="' . esc_attr( $key ) . '">';
				wp_nonce_field( 'nodebook_sync' );
				echo '<div class="nb-arow__top">' . self::tile( $key, $name ) . '<div class="nb-irow__main"><strong>' . esc_html( $name ) . '</strong><span class="nb-irow__line">' . esc_html( $what[ $key ] ) . '</span></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tile() escapes.
				echo '<details class="nb-arow__more"' . ( $pending ? ' open' : '' ) . '><summary><span>' . esc_html( $pending ? __( 'Pick a list', 'nodebook' ) : __( 'Connect', 'nodebook' ) ) . '</span></summary><div class="nb-arow__fields">';
				if ( $pending ) {
					$lists = Nodebook_Sync::lists( $key, (string) $s['key'] );
					if ( is_wp_error( $lists ) ) {
						echo '<p class="nb-sync__error">' . esc_html( $lists->get_error_message() ) . '</p>';
					} elseif ( ! $lists ) {
						echo '<p class="nb-muted">' . esc_html__( 'No lists found. Make one in your email tool first.', 'nodebook' ) . '</p>';
					} else {
						echo '<label><span>' . esc_html__( 'List', 'nodebook' ) . '</span><select name="list">';
						foreach ( $lists as $id => $label ) {
							echo '<option value="' . esc_attr( (string) $id ) . '">' . esc_html( $label ) . '</option>';
						}
						echo '</select></label><input type="hidden" name="key" value="' . esc_attr( (string) $s['key'] ) . '">';
					}
				} elseif ( 'mailpoet' !== $key ) {
					$help = 'mailchimp' === $key ? __( 'Mailchimp: Profile → Extras → API keys → Create a key.', 'nodebook' ) : __( 'Brevo: your name (top right) → SMTP & API → API keys → Generate a new API key.', 'nodebook' );
					echo '<label><span>' . esc_html__( 'API key', 'nodebook' ) . '</span><input type="password" class="regular-text" name="key" autocomplete="off" spellcheck="false"></label><p class="nb-muted nb-arow__tags">' . esc_html( $help ) . '</p>';
				}
				echo '<p><button class="button button-primary">' . esc_html( $pending ? __( 'Start syncing', 'nodebook' ) : __( 'Connect', 'nodebook' ) ) . '</button></p></div></details></form></li>';
			}
			echo '<li class="nb-irow nb-irow--note"><span class="nb-muted">' . esc_html__( 'One tool at a time. Nothing is sent anywhere until you connect one.', 'nodebook' ) . '</span></li>';
		}
		echo '</ul></section>';
	}

	private static function button( $do, $label, $class ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_sync"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		wp_nonce_field( 'nodebook_sync' );
		echo '<button class="button ' . esc_attr( $class ) . ( 'disconnect' === $do ? ' nb-btn-danger' : '' ) . '">' . esc_html( $label ) . '</button></form>';
	}

	public static function save() {
		Nodebook_Admin::require_cap();
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only administrators can change integrations.', 'nodebook' ), 403 );
		}
		check_admin_referer( 'nodebook_sync' );
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$back   = Nodebook_Admin::url( 'nodebook-integrations' ) . '#nb-int-email-tools';
		$notice = 'saved';
		if ( 'disconnect' === $do ) {
			Nodebook_Sync::connect( '', '', '' );
		} elseif ( 'bulk' === $do ) {
			Nodebook_Sync::start_bulk();
			$notice = 'syncstart';
		} elseif ( 'connect' === $do ) {
			$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
			$key      = isset( $_POST['key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['key'] ) ) ) : '';
			$list     = isset( $_POST['list'] ) ? sanitize_text_field( wp_unslash( $_POST['list'] ) ) : '';
			if ( isset( Nodebook_Sync::providers()[ $provider ] ) ) {
				if ( '' === $list ) {
					// Step 1: check the key and remember it; the screen then shows the lists.
					$lists = Nodebook_Sync::lists( $provider, $key );
					if ( is_wp_error( $lists ) ) {
						set_transient( 'nodebook_sync_error_' . get_current_user_id(), $lists->get_error_message(), 60 );
						$notice = 'syncfail';
					} else {
						update_option(
							Nodebook_Sync::OPTION,
							array_merge(
								Nodebook_Sync::settings(),
								array(
									'provider' => $provider,
									'key'      => 'mailpoet' === $provider ? '' : $key,
									'list'     => '',
									'error'    => '',
								)
							),
							false
						);
					}
				} else {
					$ok = Nodebook_Sync::connect( $provider, $key, $list );
					if ( is_wp_error( $ok ) ) {
						set_transient( 'nodebook_sync_error_' . get_current_user_id(), $ok->get_error_message(), 60 );
						$notice = 'syncfail';
					} else {
						$notice = 'syncon';
					}
				}
			}
		}
		Nodebook_Admin::redirect( $back, $notice );
	}
}
