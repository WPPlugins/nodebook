<?php
/**
 * Duplicates screen: review likely duplicate pairs, merge or dismiss.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Duplicates {

	public static function page() {
		if ( ! Nodebook_Team::can_delete() ) {
			Nodebook_Admin::header( __( 'Duplicates', 'nodebook' ) );
			echo '<div class="nb-card"><p class="nb-muted">' . esc_html__( 'Merging contacts is not switched on for you. Ask an administrator (Settings → Team).', 'nodebook' ) . '</p></div>';
			Nodebook_Admin::footer();
			return;
		}
		$pairs = Nodebook_Merge::find( 50 );
		if ( Nodebook_Team::restricted() ) {
			// Only pairs where both are theirs to see.
			$pairs = array_values(
				array_filter(
					$pairs,
					static function ( $p ) {
						return Nodebook_Team::can_see( $p['a'] ) && Nodebook_Team::can_see( $p['b'] );
					}
				)
			);
		} else {
			set_transient( 'nodebook_dupe_count', count( $pairs ), HOUR_IN_SECONDS );
		}
		Nodebook_Admin::header( __( 'Duplicates', 'nodebook' ) );
		echo '<p class="nb-intro">' . esc_html__( 'People often reach you twice: a work and a private email, a phone call logged by hand, a typo. Merging keeps one contact with the complete journey. The address of the merged contact is remembered, so future forms and orders from it land on the same contact.', 'nodebook' ) . '</p>';

		if ( ! $pairs ) {
			echo '<div class="nb-card"><p>' . esc_html__( 'No likely duplicates found. Nodebook checks for the same email (ignoring Gmail dots and +tags), phone number, WordPress user, and full name combined with the same company.', 'nodebook' ) . '</p></div>';
			Nodebook_Admin::footer();
			return;
		}

		foreach ( $pairs as $p ) {
			$a = $p['a'];
			$b = $p['b'];
			echo '<div class="nb-card nb-dupe"><div class="nb-dupe__why"><strong>' . esc_html( implode( ' · ', $p['reasons'] ) ) . '</strong></div><div class="nb-dupe__pair">';
			foreach ( array( array( $a, $b ), array( $b, $a ) ) as $side ) {
				list( $keep, $other ) = $side;
				echo '<div class="nb-dupe__side">';
				echo '<h3><a href="' . esc_url( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $keep['id'] ) ) ) . '">' . esc_html( Nodebook_Contacts::display_name( $keep ) ) . '</a></h3><dl class="nb-dl">';
				$rows = array(
					__( 'Email', 'nodebook' )        => $keep['email'],
					__( 'Phone', 'nodebook' )        => $keep['phone'],
					__( 'Status', 'nodebook' )       => Nodebook_Fields::statuses()[ $keep['status'] ] ?? $keep['status'],
					__( 'Captured via', 'nodebook' ) => $keep['source'],
					__( 'Visits', 'nodebook' )       => number_format_i18n( (int) $keep['visits_count'] ),
					__( 'Orders', 'nodebook' )       => number_format_i18n( (int) $keep['orders_count'] ),
				);
				foreach ( $rows as $k => $v ) {
					echo '<dt>' . esc_html( $k ) . '</dt><dd>' . ( '' !== (string) $v ? esc_html( $v ) : '<span class="nb-muted">—</span>' ) . '</dd>';
				}
				echo '<dt>' . esc_html__( 'Created', 'nodebook' ) . '</dt><dd>' . wp_kses( Nodebook_Admin::ago( $keep['created_at'] ), Nodebook_Admin::KSES ) . '</dd></dl>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_merge"><input type="hidden" name="keep" value="' . esc_attr( $keep['id'] ) . '"><input type="hidden" name="other" value="' . esc_attr( $other['id'] ) . '"><input type="hidden" name="back" value="duplicates">';
				wp_nonce_field( 'nodebook_merge' );
				echo '<button class="button button-primary nb-confirm">' . esc_html__( 'Keep this one, merge the other into it', 'nodebook' ) . '</button></form>';
				echo '</div>';
			}
			echo '</div><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-dupe__dismiss"><input type="hidden" name="action" value="nodebook_dismiss_dupe"><input type="hidden" name="a" value="' . esc_attr( $a['id'] ) . '"><input type="hidden" name="b" value="' . esc_attr( $b['id'] ) . '">';
			wp_nonce_field( 'nodebook_dismiss_dupe' );
			echo '<button class="button-link">' . esc_html__( 'Not the same person', 'nodebook' ) . '</button></form></div>';
		}
		Nodebook_Admin::footer();
	}

	public static function merge() {
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_merge' );
		$keep  = isset( $_POST['keep'] ) ? absint( $_POST['keep'] ) : 0;
		$other = isset( $_POST['other'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['other'] ) ) ) : '';
		$back  = isset( $_POST['back'] ) && 'duplicates' === $_POST['back'];

		$other_id = 0;
		if ( ctype_digit( $other ) ) {
			$other_id = (int) $other;
		} elseif ( is_email( $other ) ) {
			$found    = Nodebook_Contacts::find_by_email( $other );
			$other_id = $found ? (int) $found['id'] : 0;
		}
		$ok = $other_id && Nodebook_Merge::merge( $keep, $other_id );
		delete_transient( 'nodebook_dupe_count' );
		if ( $back && $ok ) {
			Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-duplicates' ), 'merged' );
		}
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $keep ) ), $ok ? 'merged' : 'mergefail' );
	}

	public static function dismiss() {
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_dismiss_dupe' );
		$a = isset( $_POST['a'] ) ? absint( $_POST['a'] ) : 0;
		$b = isset( $_POST['b'] ) ? absint( $_POST['b'] ) : 0;
		if ( $a && $b ) {
			Nodebook_Merge::dismiss( $a, $b );
		}
		delete_transient( 'nodebook_dupe_count' );
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-duplicates' ), 'saved' );
	}
}
