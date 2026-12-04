<?php
/**
 * Segments screen and rule builder.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Segments {

	public static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- routing only.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'edit' === $action ) {
			self::edit( $id );
			return;
		}
		Nodebook_Admin::header( __( 'Segments', 'nodebook' ), array( __( 'New segment', 'nodebook' ) => Nodebook_Admin::url( 'nodebook-segments', array( 'action' => 'edit' ) ) ) );
		$all = Nodebook_Segments::all();
		echo '<p class="nb-intro">' . esc_html__( 'Smart segments update themselves from rules (for example “customers who spent more than 100 and visited in the last 30 days”). Static segments are lists you fill by hand, by bulk action or on import.', 'nodebook' ) . '</p>';
		echo '<table class="widefat striped nb-table"><thead><tr><th>' . esc_html__( 'Name', 'nodebook' ) . '</th><th>' . esc_html__( 'Type', 'nodebook' ) . '</th><th>' . esc_html__( 'Contacts', 'nodebook' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $all ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No segments yet.', 'nodebook' ) . '</td></tr>';
		}
		foreach ( $all as $s ) {
			$sid    = (int) $s['id'];
			$view   = Nodebook_Admin::url( 'nodebook', array( 'segment' => $sid ) );
			$export = wp_nonce_url( admin_url( 'admin-post.php?action=nodebook_export&entity=contacts&segment=' . $sid ), 'nodebook_export' );
			$delete = wp_nonce_url( admin_url( 'admin-post.php?action=nodebook_delete_segment&id=' . $sid ), 'nodebook_delete_segment_' . $sid );
			$pinned = in_array( $sid, self::pinned(), true );
			$pin    = wp_nonce_url( admin_url( 'admin-post.php?action=nodebook_pin_segment&id=' . $sid ), 'nodebook_pin_segment_' . $sid );
			echo '<tr><td><a class="nb-seg-pin' . ( $pinned ? ' is-pinned' : '' ) . '" href="' . esc_url( $pin ) . '" title="' . esc_attr( $pinned ? __( 'Unpin from Contacts', 'nodebook' ) : __( 'Pin to Contacts', 'nodebook' ) ) . '" aria-label="' . esc_attr( $pinned ? __( 'Unpin from Contacts', 'nodebook' ) : __( 'Pin to Contacts', 'nodebook' ) ) . '">' . ( $pinned ? '★' : '☆' ) . '</a> <strong><a href="' . esc_url( $view ) . '">' . esc_html( $s['name'] ) . '</a></strong></td>';
			echo '<td><span class="nb-badge nb-badge--' . esc_attr( $s['type'] ) . '">' . esc_html( 'smart' === $s['type'] ? __( 'Smart', 'nodebook' ) : __( 'Static', 'nodebook' ) ) . '</span></td>';
			echo '<td>' . esc_html( number_format_i18n( self::count( $sid ) ) ) . '</td>';
			echo '<td class="nb-row-actions"><span class="nb-row-actions__in"><a class="button button-small" href="' . esc_url( $view ) . '">' . esc_html__( 'View contacts', 'nodebook' ) . '</a><a class="button button-small" href="' . esc_url( Nodebook_Admin::url( 'nodebook-segments', array( 'action' => 'edit', 'id' => $sid ) ) ) . '">' . esc_html__( 'Edit', 'nodebook' ) . '</a>' . ( Nodebook_Team::can_export() ? '<a class="nb-icon-btn" href="' . esc_url( $export ) . '" title="' . esc_attr__( 'Export CSV', 'nodebook' ) . '" aria-label="' . esc_attr__( 'Export CSV', 'nodebook' ) . '">' . wp_kses( Nodebook_Icons::svg( 'download', 15 ), Nodebook_Icons::kses() ) . '</a>' : '' ) . '<a class="nb-icon-btn nb-icon-btn--danger nb-confirm" href="' . esc_url( $delete ) . '" title="' . esc_attr__( 'Delete', 'nodebook' ) . '" aria-label="' . esc_attr__( 'Delete', 'nodebook' ) . '">' . wp_kses( Nodebook_Icons::svg( 'trash', 15 ), Nodebook_Icons::kses() ) . '</a></span></td></tr>';
		}
		echo '</tbody></table>';

		$names = array_map( 'strtolower', wp_list_pluck( $all, 'name' ) );
		$tpls  = array_filter(
			Nodebook_Segments::templates(),
			static function ( $t ) use ( $names ) {
				return ! in_array( strtolower( $t[0] ), $names, true );
			}
		);
		if ( $tpls ) {
			echo '<h2 class="nb-subhead">' . esc_html__( 'Start from a template', 'nodebook' ) . '</h2><div class="nb-templates">';
			foreach ( $tpls as $key => $t ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-template"><input type="hidden" name="action" value="nodebook_segment_template"><input type="hidden" name="template" value="' . esc_attr( $key ) . '">';
				wp_nonce_field( 'nodebook_segment_template' );
				echo '<strong>' . esc_html( $t[0] ) . '</strong><p class="nb-muted">' . esc_html( $t[1] ) . '</p><button class="button button-small">' . esc_html__( 'Add', 'nodebook' ) . '</button></form>';
			}
			echo '</div>';
		}
		Nodebook_Admin::footer();
	}

	const PINS = 'nodebook_pinned_segments';

	/** Segments the current user pinned above the contacts list (at most 8, deleted ones dropped). */
	/** Contacts in a segment, as far as this user can see them. */
	private static function count( $sid ) {
		return Nodebook_Team::restricted() ? (int) Nodebook_Contacts::query( array( 'segment' => (int) $sid, 'per_page' => 1 ) )['total'] : Nodebook_Segments::cached_count( $sid );
	}

	public static function pinned() {
		$ids = get_user_meta( get_current_user_id(), self::PINS, true );
		$ids = is_array( $ids ) ? array_map( 'intval', $ids ) : array();
		$all = array_map( 'intval', wp_list_pluck( Nodebook_Segments::all(), 'id' ) );
		return array_values( array_intersect( $ids, $all ) );
	}

	public static function pin() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_pin_segment_' . $id );
		$ids = self::pinned();
		if ( in_array( $id, $ids, true ) ) {
			$ids = array_values( array_diff( $ids, array( $id ) ) );
		} elseif ( Nodebook_Segments::get( $id ) && count( $ids ) < 8 ) {
			$ids[] = $id;
		}
		update_user_meta( get_current_user_id(), self::PINS, $ids );
		$back = wp_get_referer() ? wp_get_referer() : Nodebook_Admin::url( 'nodebook-segments' );
		Nodebook_Admin::redirect( $back );
	}

	/** Pinned segments as quick filters above the contacts list. */
	public static function pinned_bar( $current = 0 ) {
		$ids = self::pinned();
		if ( ! $ids ) {
			return;
		}
		echo '<nav class="nb-pinned" aria-label="' . esc_attr__( 'Pinned segments', 'nodebook' ) . '">';
		foreach ( $ids as $sid ) {
			$seg = Nodebook_Segments::get( $sid );
			if ( ! $seg ) {
				continue;
			}
			$on = (int) $current === $sid;
			echo '<a class="nb-pinned__item' . ( $on ? ' is-active' : '' ) . '" href="' . esc_url( $on ? Nodebook_Admin::url( 'nodebook' ) : Nodebook_Admin::url( 'nodebook', array( 'segment' => $sid ) ) ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '>' . esc_html( $seg['name'] ) . ' <span class="nb-count">' . esc_html( number_format_i18n( self::count( $sid ) ) ) . '</span></a>';
		}
		echo '<a class="nb-pinned__manage" href="' . esc_url( Nodebook_Admin::url( 'nodebook-segments' ) ) . '">' . esc_html__( 'Pin segments…', 'nodebook' ) . '</a></nav>';
	}

	public static function from_template() {
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_segment_template' );
		$key  = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : '';
		$tpls = Nodebook_Segments::templates();
		if ( ! isset( $tpls[ $key ] ) ) {
			Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-segments' ) );
		}
		$t  = $tpls[ $key ];
		$id = Nodebook_Segments::save(
			array(
				'name'  => $t[0],
				'type'  => 'smart',
				'rules' => array(
					'match'      => isset( $t[3] ) ? $t[3] : 'all',
					'conditions' => $t[2],
				),
			)
		);
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook', array( 'segment' => $id ) ), 'template' );
	}

	private static function edit( $id ) {
		$seg = $id ? Nodebook_Segments::get( $id ) : null;
		if ( ! $seg ) {
			$seg = array(
				'id'    => 0,
				'name'  => '',
				'type'  => 'smart',
				'rules' => array(
					'match'      => 'all',
					'conditions' => array(),
				),
			);
		}
		Nodebook_Admin::header( $seg['id'] ? __( 'Edit segment', 'nodebook' ) : __( 'New segment', 'nodebook' ), array( __( '← All segments', 'nodebook' ) => Nodebook_Admin::url( 'nodebook-segments' ) ) );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nb-card nb-form" data-nb-segment>
			<input type="hidden" name="action" value="nodebook_save_segment">
			<input type="hidden" name="id" value="<?php echo esc_attr( $seg['id'] ); ?>">
			<?php wp_nonce_field( 'nodebook_save_segment' ); ?>
			<div class="nb-grid">
				<div class="nb-field"><label for="nb-seg-name"><?php esc_html_e( 'Name', 'nodebook' ); ?></label><input type="text" id="nb-seg-name" name="name" value="<?php echo esc_attr( $seg['name'] ); ?>" required></div>
				<div class="nb-field"><label><?php esc_html_e( 'Type', 'nodebook' ); ?></label>
					<div class="nb-seg-type">
						<label><input type="radio" name="type" value="smart" <?php checked( $seg['type'], 'smart' ); ?>> <?php esc_html_e( 'Smart (rules)', 'nodebook' ); ?></label>
						<label><input type="radio" name="type" value="static" <?php checked( $seg['type'], 'static' ); ?>> <?php esc_html_e( 'Static (hand-picked)', 'nodebook' ); ?></label>
					</div>
				</div>
			</div>

			<div class="nb-rules" data-nb-rules <?php echo 'static' === $seg['type'] ? 'hidden' : ''; ?>>
				<p>
					<?php
					$select = '<select name="rules[match]" aria-label="' . esc_attr__( 'Match', 'nodebook' ) . '"><option value="all"' . selected( $seg['rules']['match'], 'all', false ) . '>' . esc_html__( 'all', 'nodebook' ) . '</option><option value="any"' . selected( $seg['rules']['match'], 'any', false ) . '>' . esc_html__( 'any', 'nodebook' ) . '</option></select>';
					/* translators: %s: "all" or "any" dropdown */
					$sentence = sprintf( esc_html__( 'Contacts that match %s of these conditions:', 'nodebook' ), $select );
					echo wp_kses(
						$sentence,
						array(
							'select' => array(
								'name'       => true,
								'aria-label' => true,
							),
							'option' => array(
								'value'    => true,
								'selected' => true,
							),
						)
					);
					?>
				</p>
				<div class="nb-conditions" data-nb-conditions data-initial="<?php echo esc_attr( wp_json_encode( $seg['rules']['conditions'] ) ); ?>"></div>
				<p><button type="button" class="button" data-nb-add-condition><?php esc_html_e( 'Add condition', 'nodebook' ); ?></button></p>
			</div>
			<p class="nb-muted" data-nb-static-help <?php echo 'smart' === $seg['type'] ? 'hidden' : ''; ?>><?php esc_html_e( 'Add contacts with the bulk actions on the Contacts screen, from a contact’s profile, or while importing a CSV.', 'nodebook' ); ?></p>
			<?php submit_button( __( 'Save segment', 'nodebook' ) ); ?>
		</form>
		<?php
		if ( $seg['id'] ) {
			echo '<p><a class="button" href="' . esc_url( Nodebook_Admin::url( 'nodebook', array( 'segment' => $seg['id'] ) ) ) . '">' . esc_html(
				sprintf(
					/* translators: %s: number of contacts */
					__( 'View %s matching contacts', 'nodebook' ),
					number_format_i18n( Nodebook_Segments::count( $seg['id'] ) )
				)
			) . '</a></p>';
		}
		Nodebook_Admin::footer();
	}

	public static function save() {
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_save_segment' );
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$rules = isset( $_POST['rules'] ) && is_array( $_POST['rules'] ) ? map_deep( wp_unslash( $_POST['rules'] ), 'sanitize_text_field' ) : array();
		if ( isset( $rules['conditions'] ) && is_array( $rules['conditions'] ) ) {
			$rules['conditions'] = array_values( $rules['conditions'] );
		}
		$id = Nodebook_Segments::save(
			array(
				'name'  => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'type'  => isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'static',
				'rules' => $rules,
			),
			$id
		);
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-segments', array( 'action' => 'edit', 'id' => $id ) ), 'saved' );
	}

	public static function delete() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_delete_segment_' . $id );
		Nodebook_Segments::delete( $id );
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-segments' ), 'deleted' );
	}
}
