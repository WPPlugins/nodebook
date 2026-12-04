<?php
/**
 * Settings → Pipelines: add, rename, order and delete pipelines, and edit each one's stages.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Pipelines {

	const PAGE = 'nodebook-pipelines';

	public static function url( $pipeline = 0 ) {
		return Nodebook_Admin::url( self::PAGE ) . ( $pipeline ? '#nb-pipe-' . (int) $pipeline : '' );
	}

	/* ------------------------------------------------------------------ *
	 * Page
	 * ------------------------------------------------------------------ */

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
		}
		$all    = Nodebook_Deals::pipelines();
		$counts = Nodebook_Pipelines::counts();
		$ids    = array_keys( $all );
		Nodebook_Admin::header( __( 'Pipelines', 'nodebook' ) );
		echo '<p class="description nb-pipes-intro">' . esc_html__( 'A pipeline is a set of stages for one kind of deal, like sales, rentals or partnerships. Each has its own board under Deals.', 'nodebook' ) . '</p>';
		if ( ! Nodebook_Deals::on() ) {
			echo '<div class="nb-card"><p>' . esc_html__( 'Deals are switched off. Switch them on under Settings to use pipelines.', 'nodebook' ) . '</p></div>';
			Nodebook_Admin::footer();
			return;
		}
		echo '<div class="nb-pipelines">';
		foreach ( $ids as $n => $id ) {
			self::card( (int) $id, $all[ $id ], $counts[ $id ] ?? 0, $all, 0 === $n, count( $ids ) - 1 === $n );
		}
		if ( count( $ids ) < Nodebook_Pipelines::MAX ) {
			self::add_card( $all );
		}
		echo '</div>';
		Nodebook_Admin::footer();
	}

	private static function action( $op, $id ) {
		echo '<input type="hidden" name="action" value="nodebook_pipeline"><input type="hidden" name="op" value="' . esc_attr( $op ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
		wp_nonce_field( 'nodebook_pipeline' );
	}

	private static function card( $id, array $p, $open, array $all, $top, $bottom ) {
		$post = esc_url( admin_url( 'admin-post.php' ) );
		echo '<section class="nb-card nb-section nb-pipe nb-stage-editor" id="nb-pipe-' . esc_attr( (string) $id ) . '">';
		echo '<div class="nb-pipe__head"><h2>' . esc_html( $p['name'] ) . '</h2><span class="nb-muted">' . esc_html(
			sprintf(
				/* translators: %s: number of open deals */
				_n( '%s open deal', '%s open deals', $open, 'nodebook' ),
				number_format_i18n( $open )
			)
		) . '</span> <a href="' . esc_url( Nodebook_Admin::url( 'nodebook-deals', array( 'pipeline' => $id ) ) ) . '">' . esc_html__( 'Open board', 'nodebook' ) . '</a>';
		echo '<span class="nb-pipe__order">';
		foreach ( array(
			'up'   => array( '↑', __( 'Move up', 'nodebook' ), $top ),
			'down' => array( '↓', __( 'Move down', 'nodebook' ), $bottom ),
		) as $op => $b ) {
			echo '<form method="post" action="' . $post . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			self::action( $op, $id );
			echo '<button class="nb-icon-btn" title="' . esc_attr( $b[1] ) . '"' . disabled( $b[2], true, false ) . '><span aria-hidden="true">' . esc_html( $b[0] ) . '</span><span class="screen-reader-text">' . esc_html( $b[1] ) . '</span></button></form>';
		}
		echo '</span></div>';

		echo '<form method="post" action="' . $post . '" class="nb-form">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		self::action( 'save', $id );
		echo '<p><label for="nb-pipe-name-' . esc_attr( (string) $id ) . '">' . esc_html__( 'Name', 'nodebook' ) . '</label><input type="text" id="nb-pipe-name-' . esc_attr( (string) $id ) . '" name="name" maxlength="60" value="' . esc_attr( $p['name'] ) . '" required></p>';
		echo '<p class="nb-muted">' . esc_html__( 'Stages, in order. Won and lost are not stages. Deals in a stage you remove move to the first stage.', 'nodebook' ) . '</p>';
		echo '<input type="hidden" name="stages[_]" value=""><ol class="nb-stages" data-nb-stages data-max="' . esc_attr( (string) Nodebook_Deals::MAX ) . '">';
		$i = 0;
		foreach ( (array) $p['stages'] as $key => $label ) {
			self::stage_row( $id . '_' . $i++, $key, $label );
		}
		echo '</ol><template data-nb-stage-tpl>';
		self::stage_row( '__i__', '', '' );
		echo '</template><p class="nb-pipe__foot"><button type="button" class="nb-btn" data-nb-stage-add>' . wp_kses( Nodebook_Icons::svg( 'plus', 16 ), Nodebook_Icons::kses() ) . esc_html__( 'Add stage', 'nodebook' ) . '</button> <button class="button button-primary">' . esc_html__( 'Save', 'nodebook' ) . '</button></p></form>';

		if ( 1 !== $id ) {
			echo '<details class="nb-more"><summary>' . esc_html__( 'Delete pipeline', 'nodebook' ) . '</summary><form method="post" action="' . $post . '" class="nb-form">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			self::action( 'delete', $id );
			echo '<p><label for="nb-pipe-to-' . esc_attr( (string) $id ) . '">' . esc_html__( 'Move its deals to', 'nodebook' ) . '</label><select id="nb-pipe-to-' . esc_attr( (string) $id ) . '" name="to">';
			foreach ( $all as $other => $o ) {
				if ( (int) $other !== $id ) {
					echo '<option value="' . esc_attr( (string) $other ) . '">' . esc_html( $o['name'] ) . '</option>';
				}
			}
			echo '</select></p><p><button class="button nb-btn--danger">' . esc_html__( 'Delete pipeline', 'nodebook' ) . '</button></p></form></details>';
		}
		echo '</section>';
	}

	private static function stage_row( $i, $key, $label ) {
		$name = 'stages[' . $i . ']';
		echo '<li class="nb-stage"><span class="nb-stage__n" aria-hidden="true"></span><input type="hidden" name="' . esc_attr( $name . '[key]' ) . '" value="' . esc_attr( (string) $key ) . '"><label class="screen-reader-text" for="nb-stage-' . esc_attr( $i ) . '">' . esc_html__( 'Stage name', 'nodebook' ) . '</label><input type="text" id="nb-stage-' . esc_attr( $i ) . '" name="' . esc_attr( $name . '[label]' ) . '" value="' . esc_attr( $label ) . '" maxlength="60" placeholder="' . esc_attr__( 'Stage name', 'nodebook' ) . '">';
		echo '<span class="nb-stage__tools"><button type="button" class="nb-icon-btn" data-nb-stage-move="-1" title="' . esc_attr__( 'Move up', 'nodebook' ) . '"><span aria-hidden="true">↑</span><span class="screen-reader-text">' . esc_html__( 'Move up', 'nodebook' ) . '</span></button><button type="button" class="nb-icon-btn" data-nb-stage-move="1" title="' . esc_attr__( 'Move down', 'nodebook' ) . '"><span aria-hidden="true">↓</span><span class="screen-reader-text">' . esc_html__( 'Move down', 'nodebook' ) . '</span></button><button type="button" class="nb-icon-btn nb-icon-btn--danger" data-nb-stage-remove title="' . esc_attr__( 'Remove', 'nodebook' ) . '">' . wp_kses( Nodebook_Icons::svg( 'trash', 15 ), Nodebook_Icons::kses() ) . '<span class="screen-reader-text">' . esc_html__( 'Remove', 'nodebook' ) . '</span></button></span></li>';
	}

	private static function add_card( array $all ) {
		echo '<section class="nb-card nb-section nb-pipe nb-pipe--new"><h2>' . esc_html__( 'New pipeline', 'nodebook' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-form">';
		self::action( 'add', 0 );
		echo '<div class="nb-form__row"><p><label for="nb-pipe-new">' . esc_html__( 'Name', 'nodebook' ) . '</label><input type="text" id="nb-pipe-new" name="name" maxlength="60" required placeholder="' . esc_attr__( 'e.g. Rentals', 'nodebook' ) . '"></p>';
		echo '<p><label for="nb-pipe-from">' . esc_html__( 'Start with the stages of', 'nodebook' ) . '</label><select id="nb-pipe-from" name="from"><option value="0">' . esc_html__( 'The usual stages', 'nodebook' ) . '</option>';
		foreach ( $all as $id => $p ) {
			echo '<option value="' . esc_attr( (string) $id ) . '">' . esc_html( $p['name'] ) . '</option>';
		}
		echo '</select></p></div><p><button class="button button-primary">' . esc_html__( 'Add pipeline', 'nodebook' ) . '</button></p></form></section>';
	}

	/* ------------------------------------------------------------------ *
	 * Saving
	 * ------------------------------------------------------------------ */

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
		}
		check_admin_referer( 'nodebook_pipeline' );
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$back = self::url();
		if ( 'add' === $op ) {
			$from   = isset( $_POST['from'] ) ? absint( $_POST['from'] ) : 0;
			$all    = Nodebook_Deals::pipelines();
			$labels = $from && isset( $all[ $from ] ) ? (array) $all[ $from ]['stages'] : array();
			$new    = Nodebook_Pipelines::add( $name, $labels );
			Nodebook_Admin::redirect( $new ? $back . '#nb-pipe-' . $new : $back, $new ? 'saved' : 'pipefail' );
		}
		if ( 'save' === $op ) {
			Nodebook_Pipelines::update( $id, $name, self::labels_from_post() );
		} elseif ( 'up' === $op || 'down' === $op ) {
			Nodebook_Pipelines::move( $id, 'up' === $op ? -1 : 1 );
		} elseif ( 'delete' === $op ) {
			$to = isset( $_POST['to'] ) ? absint( $_POST['to'] ) : 0;
			Nodebook_Admin::redirect( $back, Nodebook_Pipelines::delete( $id, $to ) ? 'deleted' : 'pipefail' );
		}
		Nodebook_Admin::redirect( $back . '#nb-pipe-' . $id, 'saved' );
	}

	/** Stage rows from the form, in screen order: [ key-or-new => label ]. */
	private static function labels_from_post() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce and capability checked in save(); each value is sanitized below.
		$rows = isset( $_POST['stages'] ) && is_array( $_POST['stages'] ) ? wp_unslash( $_POST['stages'] ) : array();
		$out  = array();
		$n    = 0;
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$key   = sanitize_key( (string) ( $r['key'] ?? '' ) );
			$label = sanitize_text_field( (string) ( $r['label'] ?? '' ) );
			$out[ '' !== $key ? $key : 'new_' . $n ] = $label;
			++$n;
		}
		return array_filter( $out, 'strlen' ) ? $out : null;
	}
}
