<?php
/**
 * Node on screen: the card at the top of Today (onboarding, then today's focus) and the little
 * blob in the corner of every other Nodebook screen.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Node {

	/** Top of Today. While setup is unfinished Node walks you through it; after that, what to focus on. */
	public static function card() {
		$name = Nodebook_Node::user_first( get_current_user_id() );
		if ( current_user_can( 'manage_options' ) && Nodebook_Setup::visible() ) {
			self::onboarding( $name );
			return;
		}
		$items = Nodebook_Node::focus();
		$mood  = Nodebook_Node::mood( $items );
		echo '<section class="nb-card nb-nodecard is-' . esc_attr( $mood ) . '" id="nb-node" aria-label="' . esc_attr__( 'Node', 'nodebook' ) . '"><div class="nb-nodecard__top">' . Nodebook_Node::blob( $mood, 56 ) . '<div class="nb-nodecard__say"><p class="nb-nodecard__line">' . esc_html( Nodebook_Node::headline( $items, $name ) ) . '</p></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- blob() escapes its own attributes.
		if ( $items ) {
			echo '<ol class="nb-nodecard__list">';
			foreach ( $items as $i => $item ) {
				echo '<li class="nb-nodecard__item is-' . esc_attr( $item['kind'] ) . '"><span class="nb-nodecard__n" aria-hidden="true">' . esc_html( (string) ( $i + 1 ) ) . '</span><span class="nb-nodecard__text">' . esc_html( $item['text'] ) . '</span><span class="nb-nodecard__do"><a class="nb-btn' . ( 0 === $i ? ' nb-btn--primary' : '' ) . '" href="' . esc_url( $item['action'][1] ) . '">' . esc_html( $item['action'][0] ) . '</a>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_node_dismiss"><input type="hidden" name="key" value="' . esc_attr( $item['key'] ) . '">';
				wp_nonce_field( 'nodebook_node' );
				echo '<button class="button-link nb-nodecard__later" title="' . esc_attr__( 'Hide this for 3 days', 'nodebook' ) . '">' . esc_html__( 'Not now', 'nodebook' ) . '</button></form></span></li>';
			}
			echo '</ol>';
		}
		echo '</section>';
	}

	/** Setup as a conversation: one step at a time, with the rest as dots. */
	private static function onboarding( $name ) {
		$steps = Nodebook_Setup::steps();
		$done  = count( array_filter( wp_list_pluck( $steps, 'done' ) ) );
		$next  = '';
		foreach ( $steps as $key => $s ) {
			if ( ! $s['done'] ) {
				$next = $key;
				break;
			}
		}
		$step  = $steps[ $next ];
		$intro = Nodebook_Node::introducing();
		echo '<section class="nb-card nb-nodecard nb-nodecard--hello" id="nb-node" aria-label="' . esc_attr__( 'Get Nodebook working for you', 'nodebook' ) . '"><div class="nb-nodecard__top">' . Nodebook_Node::blob( 'hello', 64 ) . '<div class="nb-nodecard__say">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- blob() escapes its own attributes.
		echo '<p class="nb-nodecard__line">' . esc_html( Nodebook_Node::setup_line( $next, $done, count( $steps ), $intro, $name ) ) . '</p>';
		echo '<div class="nb-nodecard__step"><strong>' . esc_html( $step['label'] ) . '</strong><p class="nb-muted">' . esc_html( $step['help'] ) . '</p>' . ( ! empty( $step['choices'] ) ? '<div class="nb-choices">' . Nodebook_Setup::choices( $step ) . '</div>' : '<a class="nb-btn nb-btn--primary" href="' . esc_url( $step['url'] ) . '"' . ( 'capture' === $next ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . esc_html( $step['cta'] ) . '</a>' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- choices() escapes its own output.
		echo '<div class="nb-nodecard__foot"><ol class="nb-nodecard__dots" aria-label="' . esc_attr(
			/* translators: 1: steps done, 2: total steps */
			sprintf( __( '%1$d of %2$d done', 'nodebook' ), $done, count( $steps ) )
		) . '">';
		foreach ( $steps as $key => $s ) {
			echo '<li class="' . ( $s['done'] ? 'is-done' : ( $key === $next ? 'is-next' : '' ) ) . '" title="' . esc_attr( $s['label'] ) . '"><span class="screen-reader-text">' . esc_html( $s['label'] . ( $s['done'] ? ' ' . __( '(done)', 'nodebook' ) : '' ) ) . '</span></li>';
		}
		echo '</ol><span class="nb-muted">' . esc_html(
			/* translators: 1: steps done, 2: total steps */
			sprintf( __( '%1$d of %2$d done', 'nodebook' ), $done, count( $steps ) )
		) . '</span><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-setup__hide"><input type="hidden" name="action" value="nodebook_hide_setup">';
		wp_nonce_field( 'nodebook_hide_setup' );
		echo '<button class="button-link">' . esc_html__( 'Skip setup', 'nodebook' ) . '</button></form></div></div></div></section>';
	}

	/** A one-line Node tip on a record's page (contact, deal). */
	public static function tip( $tip ) {
		if ( ! $tip || ! Nodebook_Node::on() ) {
			return;
		}
		echo '<div class="nb-nodetip is-' . esc_attr( $tip['mood'] ) . '" role="note">' . Nodebook_Node::blob( $tip['mood'], 32 ) . '<p>' . esc_html( $tip['text'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- blob() escapes its own attributes.
		if ( ! empty( $tip['action'] ) ) {
			echo '<a class="nb-btn" href="' . esc_url( $tip['action'][1] ) . '">' . esc_html( $tip['action'][0] ) . '</a>';
		}
		echo '</div>';
	}

	/** Node speaking in an empty state: blob, a line, and what to do next (buttons). Returns false when Node is off. */
	public static function says( $text, $mood = 'hello', array $actions = array() ) {
		if ( ! Nodebook_Node::on() ) {
			return false;
		}
		echo '<div class="nb-nodesays">' . Nodebook_Node::blob( $mood, 56 ) . '<div><p class="nb-nodecard__line">' . esc_html( $text ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- blob() escapes its own attributes.
		if ( $actions ) {
			echo '<p class="nb-nodesays__do">';
			$first = true;
			foreach ( $actions as $label => $url ) {
				echo '<a class="nb-btn' . ( $first ? ' nb-btn--primary' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
				$first = false;
			}
			echo '</p>';
		}
		echo '</div></div>';
		return true;
	}

	/**
	 * Node in the corner of the other Nodebook screens. Clicking opens a small panel right there: what
	 * Node thinks about the record on screen, today's focus with "Not now", and a way to Today.
	 */
	public static function bubble() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- screen detection only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! Nodebook_Node::on() || in_array( $page, array( 'nodebook-today', '' ), true ) ) {
			return;
		}
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		// phpcs:enable
		$ctx = '';
		if ( 'view' === $action && $id && 'nodebook' === $page ) {
			$ctx = 'contact';
		} elseif ( 'view' === $action && $id && 'nodebook-deals' === $page ) {
			$ctx = 'deal';
		}
		$n     = Nodebook_Node::count();
		$label = $n
			/* translators: %d: number of things */
			? sprintf( _n( 'Node: %d thing deserves your attention', 'Node: %d things deserve your attention', $n, 'nodebook' ), $n )
			: __( 'Node: all caught up', 'nodebook' );
		echo '<div class="nb-node-fab" data-nb-node data-ctx="' . esc_attr( $ctx ) . '" data-id="' . esc_attr( (string) $id ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'nodebook_node' ) ) . '">';
		echo '<div class="nb-node-panel" id="nb-node-panel" role="dialog" aria-label="' . esc_attr__( 'Node', 'nodebook' ) . '" hidden><div class="nb-node-panel__body" data-nb-node-body><p class="nb-muted">' . esc_html__( 'One moment…', 'nodebook' ) . '</p></div></div>';
		echo '<button type="button" class="nb-node-fab__btn" aria-expanded="false" aria-controls="nb-node-panel" title="' . esc_attr( $label ) . '">' . Nodebook_Node::blob( $n ? 'calm' : 'happy', 44 ) . ( $n ? '<span class="nb-node-fab__n" aria-hidden="true">' . esc_html( number_format_i18n( $n ) ) . '</span>' : '' ) . '<span class="screen-reader-text">' . esc_html( $label ) . '</span></button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- blob() escapes its own attributes.
		echo '<noscript><a href="' . esc_url( Nodebook_Admin::url( 'nodebook-today' ) . '#nb-node' ) . '">' . esc_html__( 'Open Today', 'nodebook' ) . '</a></noscript></div>';
	}

	/** AJAX: the panel's contents for the screen it was opened on. */
	public static function panel_ajax() {
		check_ajax_referer( 'nodebook_node', 'nonce' );
		Nodebook_Admin::require_cap();
		$ctx = isset( $_POST['ctx'] ) ? sanitize_key( wp_unslash( $_POST['ctx'] ) ) : '';
		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$tip = null;
		if ( 'contact' === $ctx && $id && Nodebook_Team::can_see( $id ) ) {
			$c   = Nodebook_Contacts::get( $id );
			$tip = $c ? Nodebook_Node::contact_tip( $c ) : null;
			$who = $c ? Nodebook_Contacts::display_name( $c ) : '';
		} elseif ( 'deal' === $ctx && $id ) {
			$d   = Nodebook_Deals::get( $id );
			$tip = $d && Nodebook_Deals::can_see( $d ) ? Nodebook_Node::deal_tip( $d ) : null;
			$who = $d ? (string) $d['title'] : '';
		}
		$items = Nodebook_Node::focus();
		$name  = Nodebook_Node::user_first( get_current_user_id() );
		ob_start();
		echo '<div class="nb-node-panel__head">' . Nodebook_Node::blob( $tip ? $tip['mood'] : Nodebook_Node::mood( $items ), 36 ) . '<p>' . esc_html( Nodebook_Node::headline( $items, $name ) ) . '</p><button type="button" class="nb-icon-btn" data-nb-node-close title="' . esc_attr__( 'Close', 'nodebook' ) . '"><span aria-hidden="true">×</span><span class="screen-reader-text">' . esc_html__( 'Close', 'nodebook' ) . '</span></button></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- blob() escapes its own attributes.
		if ( $tip ) {
			echo '<div class="nb-node-panel__here"><span class="nb-node-panel__label">' . esc_html(
				/* translators: %s: contact or deal name */
				sprintf( __( 'About %s', 'nodebook' ), $who )
			) . '</span><p>' . esc_html( $tip['text'] ) . '</p><a class="nb-btn nb-btn--primary" href="' . esc_url( $tip['action'][1] ) . '" data-nb-node-go>' . esc_html( $tip['action'][0] ) . '</a></div>';
		}
		if ( $items ) {
			echo '<ol class="nb-node-panel__list">';
			foreach ( $items as $item ) {
				echo '<li><p>' . esc_html( $item['text'] ) . '</p><span><a class="nb-btn" href="' . esc_url( $item['action'][1] ) . '">' . esc_html( $item['action'][0] ) . '</a> <button type="button" class="button-link nb-nodecard__later" data-nb-node-later="' . esc_attr( $item['key'] ) . '">' . esc_html__( 'Not now', 'nodebook' ) . '</button></span></li>';
			}
			echo '</ol>';
		}
		echo '<p class="nb-node-panel__foot"><a href="' . esc_url( Nodebook_Admin::url( 'nodebook-today' ) ) . '">' . esc_html__( 'Open Today', 'nodebook' ) . ' →</a>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<a href="' . esc_url( Nodebook_Admin::url( 'nodebook-settings' ) . '#nb-node' ) . '">' . esc_html__( 'Node settings', 'nodebook' ) . '</a>';
		}
		echo '</p>';
		wp_send_json_success(
			array(
				'html'  => ob_get_clean(),
				'count' => count( $items ),
			)
		);
	}

	/** AJAX: "Not now" in the panel. */
	public static function dismiss_ajax() {
		check_ajax_referer( 'nodebook_node', 'nonce' );
		Nodebook_Admin::require_cap();
		$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		if ( '' !== $key ) {
			Nodebook_Node::dismiss( $key );
		}
		self::panel_ajax();
	}
}
