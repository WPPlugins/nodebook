<?php
/**
 * Board: contacts as cards in columns by status. Drag a card (or use its "Move to" menu) to change status.
 * Server-rendered; one small request per move.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Board {

	const PER_COLUMN = 30;

	public static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- view filters only.
		$team    = Nodebook_Team::is_team() && ! Nodebook_Team::restricted();
		$all     = isset( $_GET['who'] ) && 'all' === sanitize_key( wp_unslash( $_GET['who'] ) );
		$segment = isset( $_GET['segment'] ) ? absint( $_GET['segment'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$owner = $team && ! $all ? get_current_user_id() : 0;

		Nodebook_Admin::header( __( 'Board', 'nodebook' ), array( __( 'Add contact', 'nodebook' ) => Nodebook_Admin::url( 'nodebook', array( 'action' => 'new' ) ) ) );
		$layout = Nodebook_Admin::layout( 'board' );
		echo '<div class="nb-board-bar">';
		Nodebook_Admin::layout_switch( 'nodebook-board', $layout, array_filter( array( 'who' => $all ? 'all' : '', 'segment' => $segment ) ) );
		if ( $team ) {
			echo '<nav class="nb-seg" aria-label="' . esc_attr__( 'Whose contacts', 'nodebook' ) . '"><a href="' . esc_url( Nodebook_Admin::url( 'nodebook-board', array_filter( array( 'segment' => $segment ) ) ) ) . '"' . ( $all ? '' : ' class="is-active" aria-current="page"' ) . '>' . esc_html__( 'Mine', 'nodebook' ) . '</a><a href="' . esc_url( Nodebook_Admin::url( 'nodebook-board', array_filter( array( 'who' => 'all', 'segment' => $segment ) ) ) ) . '"' . ( $all ? ' class="is-active" aria-current="page"' : '' ) . '>' . esc_html__( 'Everyone', 'nodebook' ) . '</a></nav>';
		}
		$segments = Nodebook_Segments::all();
		if ( $segments ) {
			echo '<form method="get" class="nb-board-filter"><input type="hidden" name="page" value="nodebook-board">' . ( $all ? '<input type="hidden" name="who" value="all">' : '' ) . '<label class="screen-reader-text" for="nb-board-seg">' . esc_html__( 'Segment', 'nodebook' ) . '</label><select id="nb-board-seg" name="segment" data-nb-autosubmit><option value="0">' . esc_html__( 'All contacts', 'nodebook' ) . '</option>';
			foreach ( $segments as $s ) {
				echo '<option value="' . esc_attr( $s['id'] ) . '"' . selected( $segment, (int) $s['id'], false ) . '>' . esc_html( $s['name'] ) . '</option>';
			}
			echo '</select><noscript><button class="button">' . esc_html__( 'Filter', 'nodebook' ) . '</button></noscript></form>';
		}
		echo '<p class="nb-muted">' . esc_html( 'list' === $layout ? __( 'Drag a row to another group to change its status, or use the menu on the row.', 'nodebook' ) : __( 'Drag a card to another column to change its status, or use the menu on the card.', 'nodebook' ) ) . '</p></div>';

		$statuses = Nodebook_Fields::statuses();
		echo '<div class="nb-board' . ( 'list' === $layout ? ' nb-board--list' : '' ) . '" data-nb-board="nodebook_set_status">';
		foreach ( $statuses as $slug => $label ) {
			$r = Nodebook_Contacts::query(
				array(
					'status'   => $slug,
					'mine'     => $owner,
					'segment'  => $segment,
					'orderby'  => 'last_seen',
					'order'    => 'DESC',
					'per_page' => self::PER_COLUMN,
				)
			);
			echo '<section class="nb-col-board nb-col-board--' . esc_attr( $slug ) . '" data-status="' . esc_attr( $slug ) . '" aria-label="' . esc_attr( $label ) . '"><header><h2>' . esc_html( $label ) . '</h2><span class="nb-col-board__count" data-count>' . esc_html( number_format_i18n( $r['total'] ) ) . '</span></header><ul class="nb-cards" data-drop>';
			foreach ( $r['rows'] as $c ) {
				self::card( $c, $statuses, $team );
			}
			echo '<li class="nb-cards__empty" aria-hidden="true">' . esc_html__( 'Drop here', 'nodebook' ) . '</li></ul>';
			if ( $r['total'] > count( $r['rows'] ) ) {
				echo '<a class="nb-col-board__more" href="' . esc_url( Nodebook_Admin::url( 'nodebook', array_filter( array( 'status' => $slug, 'segment' => $segment ) ) ) ) . '">' . esc_html(
					/* translators: %s: number of more contacts */
					sprintf( __( '%s more in the list', 'nodebook' ), number_format_i18n( $r['total'] - count( $r['rows'] ) ) )
				) . '</a>';
			}
			echo '</section>';
		}
		echo '</div><div class="nb-toast" role="status" aria-live="polite" hidden></div>';
		Nodebook_Admin::footer();
	}

	private static function card( array $c, array $statuses, $team ) {
		$id   = (int) $c['id'];
		$name = Nodebook_Contacts::display_name( $c );
		$view = Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) );
		echo '<li class="nb-card-mini" draggable="true" data-id="' . esc_attr( $id ) . '">';
		echo '<div class="nb-card-mini__top">' . Nodebook_Admin::avatar( $name, 'c' . $id ) . '<div class="nb-card-mini__id"><a href="' . esc_url( $view ) . '" class="nb-card-mini__name">' . esc_html( $name ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- avatar() escapes.
		if ( ! empty( $c['company'] ) ) {
			echo '<span class="nb-muted">' . esc_html( Nodebook_Fields::name_case( $c['company'] ) ) . '</span>';
		}
		echo '</div></div><div class="nb-card-mini__meta">';
		if ( Nodebook_Alerts::is_hot( $c ) ) {
			echo '<span class="nb-pill nb-pill--hot">' . esc_html__( 'hot', 'nodebook' ) . '</span>';
		}
		if ( ! empty( $c['remind_at'] ) ) {
			$due = strtotime( $c['remind_at'] . ' UTC' ) <= time();
			echo '<span class="nb-pill' . ( $due ? ' nb-pill--due' : '' ) . '" title="' . esc_attr__( 'Reminder', 'nodebook' ) . '"><span class="dashicons dashicons-clock" aria-hidden="true"></span>' . esc_html( wp_date( 'j M', strtotime( $c['remind_at'] . ' UTC' ) ) ) . '</span>';
		}
		if ( (float) $c['total_spent'] > 0 ) {
			echo '<span class="nb-pill nb-pill--ok">' . esc_html( Nodebook_Admin::money( $c['total_spent'] ) ) . '</span>';
		}
		if ( $team && $c['owner_id'] ) {
			echo '<span class="nb-owner">' . esc_html( Nodebook_Team::name( $c['owner_id'] ) ) . '</span>';
		}
		echo '<span class="nb-muted nb-card-mini__seen">' . ( $c['last_seen'] ? wp_kses( Nodebook_Admin::ago( $c['last_seen'] ), Nodebook_Admin::KSES ) : esc_html__( 'not seen yet', 'nodebook' ) ) . '</span></div>';
		// Keyboard / no-drag alternative: a plain form that also works without JavaScript.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-card-mini__move"><input type="hidden" name="action" value="nodebook_status"><input type="hidden" name="id" value="' . esc_attr( $id ) . '"><input type="hidden" name="back" value="board">';
		wp_nonce_field( 'nodebook_status_' . $id );
		echo '<label class="screen-reader-text" for="nb-move-' . esc_attr( $id ) . '">' . esc_html(
			/* translators: %s: contact name */
			sprintf( __( 'Move %s to', 'nodebook' ), $name )
		) . '</label><select id="nb-move-' . esc_attr( $id ) . '" name="status" data-nb-move>';
		foreach ( $statuses as $slug => $label ) {
			echo '<option value="' . esc_attr( $slug ) . '"' . selected( $c['status'], $slug, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><noscript><button class="button button-small">' . esc_html__( 'Move', 'nodebook' ) . '</button></noscript></form></li>';
	}

	/** Change status and log it on the timeline. */
	public static function set_status( $id, $status ) {
		$id       = absint( $id );
		$statuses = Nodebook_Fields::statuses();
		$c        = Nodebook_Contacts::get( $id );
		if ( ! $c || ! isset( $statuses[ $status ] ) ) {
			return false;
		}
		if ( $c['status'] !== $status ) {
			Nodebook_Contacts::update( $id, array( 'status' => $status ) );
			Nodebook_Activities::add(
				$id,
				'status',
				sprintf(
					/* translators: 1: old status, 2: new status */
					__( 'Status: %1$s → %2$s', 'nodebook' ),
					$statuses[ $c['status'] ] ?? $c['status'],
					$statuses[ $status ]
				),
				array( 'user_id' => get_current_user_id() )
			);
		}
		return true;
	}

	public static function set_status_ajax() {
		check_ajax_referer( 'nodebook_ajax', 'nonce' );
		if ( ! current_user_can( Nodebook_Admin::cap() ) ) {
			wp_send_json_error( null, 403 );
		}
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		if ( ! self::set_status( $id, $status ) ) {
			wp_send_json_error( null, 400 );
		}
		wp_send_json_success( array( 'label' => Nodebook_Fields::statuses()[ $status ] ) );
	}

	public static function set_status_post() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_status_' . $id );
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		self::set_status( $id, $status );
		$back = isset( $_POST['back'] ) && 'board' === sanitize_key( wp_unslash( $_POST['back'] ) ) ? Nodebook_Admin::url( 'nodebook-board' ) : Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $id ) );
		Nodebook_Admin::redirect( $back, 'saved' );
	}
}
