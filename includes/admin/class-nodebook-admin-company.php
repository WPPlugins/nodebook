<?php
/**
 * Companies screen.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Company {

	public static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- routing only.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( in_array( $action, array( 'edit', 'new' ), true ) ) {
			self::edit( 'new' === $action ? 0 : $id );
			return;
		}
		$table = new Nodebook_List_Companies();
		$table->prepare_items();
		Nodebook_Admin::header( __( 'Companies', 'nodebook' ), array( __( 'Add company', 'nodebook' ) => Nodebook_Admin::url( 'nodebook-companies', array( 'action' => 'new' ) ) ) );
		echo '<form method="get"><input type="hidden" name="page" value="nodebook-companies">';
		$table->search_box( __( 'Search companies', 'nodebook' ), 'nb-company' );
		$table->display();
		echo '</form>';
		Nodebook_Admin::footer();
	}

	private static function edit( $id ) {
		$co = $id ? Nodebook_Companies::get( $id ) : null;
		if ( $id && ! $co ) {
			wp_die( esc_html__( 'Company not found.', 'nodebook' ) );
		}
		Nodebook_Admin::header(
			$co ? Nodebook_Fields::name_case( $co['name'] ) : __( 'Add company', 'nodebook' ),
			array( __( '← All companies', 'nodebook' ) => Nodebook_Admin::url( 'nodebook-companies' ) ),
			array( 'hide_title' => (bool) $co )
		);
		if ( ! $co ) {
			echo '<div class="nb-profile"><section class="nb-col nb-col--main">';
			self::form( null, 0 );
			echo '</section></div>';
			Nodebook_Admin::footer();
			return;
		}

		$people = Nodebook_Contacts::query(
			array(
				'company_id' => $id,
				'per_page'   => 200,
				'orderby'    => 'last_seen',
			)
		);
		$rows      = $people['rows'];
		$customers = count(
			array_filter(
				$rows,
				static function ( $p ) {
					return 'customer' === $p['status'];
				}
			)
		);
		$orders    = array_sum( array_map( 'intval', wp_list_pluck( $rows, 'orders_count' ) ) );
		$spent     = array_sum( array_map( 'floatval', wp_list_pluck( $rows, 'total_spent' ) ) );
		$last      = max( array_merge( array( '' ), array_filter( wp_list_pluck( $rows, 'last_seen' ) ) ) );
		$hot       = count( array_filter( $rows, array( 'Nodebook_Alerts', 'is_hot' ) ) );

		echo '<div class="nb-card nb-hero"><div class="nb-hero__top">' . str_replace( 'nb-avatar ', 'nb-avatar nb-avatar--co ', Nodebook_Admin::avatar( $co['name'], 'co' . $co['id'], 'xl' ) ) . '<div class="nb-hero__id"><h2>' . esc_html( Nodebook_Fields::name_case( $co['name'] ) ) . '</h2><p class="nb-hero__sub">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- avatar() escapes.
		if ( $co['website'] || $co['domain'] ) {
			$url = $co['website'] ? $co['website'] : 'https://' . $co['domain'];
			echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>' . esc_html( $co['domain'] ? $co['domain'] : preg_replace( '#^https?://#', '', $url ) ) . '</a>';
		}
		foreach ( array_filter( array( $co['industry'], $co['size'] ? sprintf( /* translators: %s: company size */ __( '%s employees', 'nodebook' ), $co['size'] ) : '', $co['city'] ) ) as $bit ) {
			echo '<span>' . esc_html( $bit ) . '</span>';
		}
		echo '</p>';
		if ( $hot ) {
			echo '<p class="nb-hero__badges"><span class="nb-pill nb-pill--hot">' . esc_html(
				/* translators: %s: number of people */
				sprintf( _n( '%s person showing intent', '%s people showing intent', $hot, 'nodebook' ), number_format_i18n( $hot ) )
			) . '</span></p>';
		}
		echo '</div></div><dl class="nb-hero__stats">';
		$stats = array(
			__( 'People', 'nodebook' )    => number_format_i18n( (int) $people['total'] ),
			__( 'Customers', 'nodebook' ) => number_format_i18n( $customers ),
			__( 'Last seen', 'nodebook' ) => $last ? Nodebook_Admin::ago( $last ) : '<span class="nb-muted">' . esc_html__( 'not yet', 'nodebook' ) . '</span>',
		);
		if ( Nodebook_Woocommerce::active() || $orders ) {
			$stats[ __( 'Orders', 'nodebook' ) ] = number_format_i18n( $orders );
			$stats[ __( 'Revenue', 'nodebook' ) ] = esc_html( Nodebook_Admin::money( $spent ) );
		}
		foreach ( $stats as $label => $value ) {
			echo '<div><dt>' . esc_html( $label ) . '</dt><dd>' . wp_kses( $value, Nodebook_Admin::KSES ) . '</dd></div>';
		}
		echo '</dl></div>';

		echo '<div class="nb-profile nb-profile--side-right"><aside class="nb-col nb-col--side">';
		echo '<div class="nb-card"><h3>' . esc_html__( 'People', 'nodebook' ) . '</h3><ul class="nb-people nb-people--rich">';
		foreach ( $rows as $p ) {
			$pn = Nodebook_Contacts::display_name( $p );
			echo '<li>' . Nodebook_Admin::avatar( $pn, 'c' . $p['id'] ) . '<div><span><a href="' . esc_url( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $p['id'] ) ) ) . '">' . esc_html( $pn ) . '</a>' . ( Nodebook_Alerts::is_hot( $p ) ? ' <span class="nb-pill nb-pill--hot">' . esc_html__( 'hot', 'nodebook' ) . '</span>' : '' ) . '</span><span class="nb-muted">' . esc_html( implode( ' · ', array_filter( array( $p['job_title'], Nodebook_Fields::statuses()[ $p['status'] ] ?? '' ) ) ) ) . '</span></div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- avatar() escapes.
		}
		if ( ! $rows ) {
			echo '<li class="nb-muted">' . esc_html__( 'No contacts linked yet.', 'nodebook' ) . '</li>';
		}
		echo '</ul></div>';
		echo '<details class="nb-card nb-more"><summary>' . esc_html__( 'Company details', 'nodebook' ) . '</summary>';
		self::form( $co, $id, true );
		if ( Nodebook_Team::can_delete() ) {
			echo '<p class="nb-more__danger"><a class="nb-danger nb-confirm" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nodebook_delete_company&id=' . $id ), 'nodebook_delete_company_' . $id ) ) . '">' . esc_html__( 'Delete company (contacts are kept)', 'nodebook' ) . '</a></p>';
		}
		echo '</details>';
		/**
		 * Extra cards in the company sidebar.
		 *
		 * @param array $co   Company.
		 * @param array $rows Contacts at this company.
		 */
		do_action( 'nodebook_company_sidebar', $co, $rows );
		echo '</aside><section class="nb-col nb-col--main">';
		/**
		 * Extra cards at the top of the company's main column (above the account activity).
		 *
		 * @param array $co   Company.
		 * @param array $rows Contacts at this company.
		 */
		do_action( 'nodebook_company_main', $co, $rows );
		self::account_activity( $id );
		echo '</section></div>';
		Nodebook_Admin::footer();
	}

	/** Company fields. Compact = single column inside the sidebar. */
	private static function form( $co, $id, $compact = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . ( $compact ? 'nb-form nb-form--compact' : 'nb-card nb-form' ) . '" autocomplete="off">';
		echo '<input type="hidden" name="action" value="nodebook_save_company"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'nodebook_save_company' );
		echo '<div class="nb-grid">';
		foreach ( Nodebook_Fields::company() as $key => $def ) {
			if ( empty( $def['readonly'] ) && empty( $def['hidden'] ) ) {
				Nodebook_Admin::field( 'company[' . $key . ']', 'co-' . $key, $def, $co ? (string) $co[ $key ] : '' );
			}
		}
		$vals = $co ? Nodebook_Props::values( 'company', (int) $co['id'] ) : array();
		foreach ( Nodebook_Props::defs( 'company' ) as $key => $def ) {
			Nodebook_Admin::field( 'prop[' . $key . ']', 'co-' . $key, array_merge( $def, array( 'custom' => true ) ), $vals[ $key ] ?? '' );
		}
		echo '</div>';
		do_action( 'nodebook_company_form', $co );
		submit_button( $co ? __( 'Save company', 'nodebook' ) : __( 'Create company', 'nodebook' ), $compact ? 'secondary' : 'primary' );
		echo '</form>';
	}

	/** Everyone at this company, as one account: what they looked at and what they did. */
	private static function account_activity( $id ) {
		$interests = Nodebook_Interests::company_interests( $id, 8 );
		if ( $interests ) {
			echo '<div class="nb-card nb-interests"><h3>' . esc_html( Nodebook_Niche::get( 'interests' ) ) . ' <span class="nb-muted">' . esc_html__( '(everyone at this company)', 'nodebook' ) . '</span></h3><ul class="nb-ints">';
			foreach ( $interests as $it ) {
				echo '<li><div class="nb-ints__main"><a href="' . esc_url( $it['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $it['title'] ) . '</a></div><div class="nb-ints__meta"><strong>' . esc_html(
					/* translators: %s: number of views */
					sprintf( _n( '%s view', '%s views', $it['views'], 'nodebook' ), number_format_i18n( $it['views'] ) )
				) . '</strong> <span class="nb-muted">' . esc_html(
					/* translators: %s: number of people */
					sprintf( _n( 'by %s person', 'by %s people', $it['people'], 'nodebook' ), number_format_i18n( $it['people'] ) )
				) . '</span></div></li>';
			}
			echo '</ul></div>';
		}
		$rows = Nodebook_Interests::company_activity( $id, 30 );
		if ( ! $rows && ! $interests ) {
			echo '<div class="nb-card"><h3>' . esc_html__( 'Account activity', 'nodebook' ) . '</h3><p class="nb-muted">' . esc_html__( 'Visits, inquiries and orders from everyone at this company appear here.', 'nodebook' ) . '</p></div>';
		}
		if ( $rows ) {
			$types = Nodebook_Activities::types();
			echo '<div class="nb-card"><h3>' . esc_html__( 'Account activity', 'nodebook' ) . '</h3><ol class="nb-timeline nb-timeline--compact">';
			foreach ( $rows as $r ) {
				$who = Nodebook_Contacts::display_name(
					array(
						'first_name' => $r['first_name'],
						'last_name'  => $r['last_name'],
						'email'      => $r['email'],
						'phone'      => $r['phone'],
						'id'         => $r['cid'],
					)
				);
				echo '<li class="nb-tl nb-tl--' . esc_attr( $r['type'] ) . '"><span class="nb-tl__dot">' . Nodebook_Admin::icon( $r['type'] ) . '</span><div class="nb-tl__body"><div class="nb-tl__head"><span class="nb-tl__what"><strong>' . esc_html( $r['title'] ) . '</strong><span class="nb-muted"><a href="' . esc_url( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => $r['cid'] ) ) ) . '">' . esc_html( $who ) . '</a> · ' . esc_html( $types[ $r['type'] ] ?? $r['type'] ) . '</span></span><span class="nb-tl__when nb-muted">' . wp_kses( Nodebook_Admin::ago( $r['created_at'] ), Nodebook_Admin::KSES ) . '</span></div></div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon() escapes its class.
			}
			echo '</ol></div>';
		}
	}

	public static function save() {
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_save_company' );
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$in   = isset( $_POST['company'] ) && is_array( $_POST['company'] ) ? map_deep( wp_unslash( $_POST['company'] ), 'sanitize_textarea_field' ) : array();
		$data = array_intersect_key( $in, array_flip( Nodebook_Companies::COLUMNS ) );
		if ( empty( $data['name'] ) ) {
			Nodebook_Admin::redirect( wp_get_referer(), 'invalid' );
		}
		if ( ! empty( $data['domain'] ) ) {
			$other = Nodebook_Companies::find_by_domain( $data['domain'] );
			if ( $other && (int) $other['id'] !== $id ) {
				$data['domain'] = '';
			}
		}
		if ( $id ) {
			Nodebook_Companies::update( $id, $data );
		} else {
			$id = Nodebook_Companies::insert( $data );
		}
		$props = isset( $_POST['prop'] ) && is_array( $_POST['prop'] ) ? map_deep( wp_unslash( $_POST['prop'] ), 'sanitize_textarea_field' ) : array();
		if ( $id && $props ) {
			Nodebook_Props::set( 'company', $id, array_intersect_key( $props, Nodebook_Props::defs( 'company' ) ), 'overwrite' );
		}
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-companies', array( 'action' => 'edit', 'id' => $id ) ), 'saved' );
	}

	public static function delete() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- ID is part of the nonce action verified below.
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_delete_company_' . $id );
		Nodebook_Companies::delete( array( $id ) );
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-companies' ), 'deleted' );
	}
}
