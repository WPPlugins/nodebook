<?php
/**
 * Modules screen: switch optional parts of Nodebook on and off.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Modules {

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
		}
		Nodebook_Admin::header( __( 'Modules', 'nodebook' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$error = isset( $_GET['nb_module_error'] ) ? sanitize_text_field( wp_unslash( $_GET['nb_module_error'] ) ) : '';
		if ( '' !== $error ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $error ) . '</p></div>';
		}
		echo '<p class="nb-intro">' . esc_html__( 'Extra parts of Nodebook you can switch on when you need them. A module that is off is not loaded at all: it adds nothing to your database, your admin or your site\'s pages. Switching one off keeps its data, so switching it back on brings everything back.', 'nodebook' ) . '</p>';

		$all = Nodebook_Modules::all();
		if ( ! $all ) {
			echo '<div class="nb-card"><p class="nb-muted">' . esc_html__( 'No modules are installed.', 'nodebook' ) . '</p></div>';
			Nodebook_Admin::footer();
			return;
		}
		echo '<div class="nb-modules">';
		foreach ( $all as $id => $m ) {
			self::card( $id, $m );
		}
		echo '</div>';
		Nodebook_Admin::footer();
	}

	private static function card( $id, array $m ) {
		$on      = Nodebook_Modules::is_enabled( $id );
		$problem = Nodebook_Modules::problem( $id );
		$deps    = $on ? Nodebook_Modules::dependents( $id ) : array();
		echo '<section class="nb-card nb-module' . ( $on ? ' is-on' : '' ) . '" id="module-' . esc_attr( $id ) . '">';
		echo '<header class="nb-module__head"><h2>' . esc_html( $m['name'] ) . '</h2>';
		if ( $m['provider'] ) {
			echo '<span class="nb-pill nb-pill--provider">' . esc_html( $m['provider'] ) . '</span>';
		}
		echo '<span class="nb-pill ' . ( $on ? 'nb-pill--on' : 'nb-pill--off' ) . '">' . esc_html( $on ? __( 'On', 'nodebook' ) : __( 'Off', 'nodebook' ) ) . '</span>';
		$preset = Nodebook_Presets::all()[ Nodebook_Niche::current() ] ?? null;
		if ( ! $on && $preset && ! empty( $preset['features'][ $id ] ) ) {
			/* translators: %s: kind of business */
			echo '<span class="nb-pill nb-pill--rec">' . esc_html( sprintf( __( 'Recommended for %s', 'nodebook' ), $preset['label'] ) ) . '</span>';
		}
		echo '</header>';
		if ( $m['description'] ) {
			echo '<p>' . esc_html( $m['description'] ) . '</p>';
		}
		echo '<ul class="nb-module__footprint">';
		foreach ( Nodebook_Modules::footprint_labels( $m ) as $label ) {
			echo '<li>' . esc_html( $label ) . '</li>';
		}
		echo '</ul>';
		if ( $m['requires'] ) {
			$names = array();
			foreach ( $m['requires'] as $req ) {
				$r       = Nodebook_Modules::get( $req );
				$names[] = $r ? $r['name'] : $req;
			}
			/* translators: %s: module names */
			echo '<p class="nb-muted">' . esc_html( sprintf( __( 'Also switches on: %s', 'nodebook' ), implode( ', ', $names ) ) ) . '</p>';
		}
		if ( '' !== $problem ) {
			echo '<p class="nb-module__problem">' . esc_html( $problem ) . '</p>';
		}
		echo '<footer class="nb-module__actions">';
		if ( $on ) {
			if ( $deps ) {
				$names = array();
				foreach ( $deps as $d ) {
					$names[] = Nodebook_Modules::get( $d )['name'];
				}
				/* translators: %s: module names */
				echo '<span class="nb-muted">' . esc_html( sprintf( __( 'Used by %s', 'nodebook' ), implode( ', ', $names ) ) ) . '</span>';
			} else {
				self::button( $id, 'off', __( 'Switch off', 'nodebook' ), 'button' );
			}
			if ( $m['settings'] ) {
				echo ' <a class="button button-link" href="' . esc_url( $m['settings'] ) . '">' . esc_html__( 'Settings', 'nodebook' ) . '</a>';
			}
		} elseif ( '' === $problem ) {
			self::button( $id, 'on', __( 'Switch on', 'nodebook' ), 'button button-primary' );
		}
		if ( Nodebook_Modules::has_data( $id ) ) {
			self::button( $id, 'delete', __( 'Delete its data', 'nodebook' ), 'button nb-btn-danger nb-confirm' );
		}
		echo '</footer></section>';
	}

	private static function button( $id, $op, $label, $class ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-inline">';
		wp_nonce_field( 'nodebook_module_' . $id );
		echo '<input type="hidden" name="action" value="nodebook_module"><input type="hidden" name="module" value="' . esc_attr( $id ) . '"><input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/** Handler for the on / off / delete buttons. */
	public static function toggle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
		}
		$id = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the ID is part of the nonce action verified next.
		check_admin_referer( 'nodebook_module_' . $id );
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'on' === $op ) {
			$r      = Nodebook_Modules::enable( $id );
			$notice = 'moduleon';
		} elseif ( 'off' === $op ) {
			$r      = Nodebook_Modules::disable( $id );
			$notice = 'moduleoff';
		} elseif ( 'delete' === $op ) {
			$r      = Nodebook_Modules::delete_data( $id );
			$notice = 'moduledata';
		} else {
			$r      = new WP_Error( 'nodebook_module', __( 'Unknown action.', 'nodebook' ) );
			$notice = '';
		}
		$url = Nodebook_Admin::url( 'nodebook-modules' );
		if ( is_wp_error( $r ) ) {
			wp_safe_redirect( add_query_arg( 'nb_module_error', rawurlencode( $r->get_error_message() ), $url ) );
			exit;
		}
		Nodebook_Admin::redirect( $url . '#module-' . $id, $notice );
	}
}
