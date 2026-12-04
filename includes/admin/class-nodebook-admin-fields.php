<?php
/**
 * Fields screen: your own fields on contacts and companies, renaming and hiding built-in fields,
 * ready-made fields for the business type, and turning captured form fields into real fields.
 *
 * @package Nodebook
 */

// phpcs:disable WordPress.Security.NonceVerification.Missing -- every handler calls guard(), which checks the capability and the nonce first.

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Fields {

	private static function guard( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'nodebook' ), 403 );
		}
		check_admin_referer( $nonce );
	}

	private static function object_from_post() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by guard() in every caller.
		$o = isset( $_POST['object'] ) ? sanitize_key( wp_unslash( $_POST['object'] ) ) : 'contact';
		return in_array( $o, Nodebook_Props::objects(), true ) ? $o : 'contact';
	}

	private static function back( $object, $notice ) {
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-fields' ) . '#nb-' . $object, $notice );
	}

	/* ------------------------------------------------------------------ *
	 * Handlers
	 * ------------------------------------------------------------------ */

	/** Save renames, hidden flags, labels, choices and order; delete ticked fields. */
	public static function save() {
		self::guard( 'nodebook_fields_save' );
		$object  = self::object_from_post();
		$builtin = isset( $_POST['builtin'] ) && is_array( $_POST['builtin'] ) ? map_deep( wp_unslash( $_POST['builtin'] ), 'sanitize_text_field' ) : array();
		$custom  = isset( $_POST['custom'] ) && is_array( $_POST['custom'] ) ? map_deep( wp_unslash( $_POST['custom'] ), 'sanitize_textarea_field' ) : array();
		$delete  = isset( $_POST['delete'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['delete'] ) ) : array();

		$defaults = self::defaults( $object );
		Nodebook_Props::save_builtin( $object, $builtin, $defaults );
		foreach ( Nodebook_Props::defs( $object ) as $key => $def ) {
			if ( in_array( $key, $delete, true ) ) {
				Nodebook_Props::delete_def( $object, $key );
				continue;
			}
			if ( isset( $custom[ $key ] ) ) {
				Nodebook_Props::save_def( $object, (array) $custom[ $key ], $key );
			}
		}
		self::back( $object, 'saved' );
	}

	public static function add() {
		self::guard( 'nodebook_field_add' );
		$object = self::object_from_post();
		$key    = Nodebook_Props::save_def(
			$object,
			array(
				'label'   => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
				'type'    => isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'text',
				'options' => isset( $_POST['options'] ) ? sanitize_textarea_field( wp_unslash( $_POST['options'] ) ) : '',
			)
		);
		if ( $key && 'contact' === $object ) {
			// Data already captured under this name moves into the new field.
			Nodebook_Props::queue( 'contact', $key, array( Nodebook_Props::get( 'contact', $key )['label'] ) );
		}
		self::back( $object, $key ? 'fieldadded' : 'fieldfail' );
	}

	public static function presets() {
		self::guard( 'nodebook_field_presets' );
		$keys = Nodebook_Props::add_presets();
		self::back( 'contact', $keys ? 'fieldadded' : 'fieldfail' );
	}

	/** Turn one or more captured custom-field names into a field (new or existing). */
	public static function promote() {
		self::guard( 'nodebook_field_promote' );
		$groups = isset( $_POST['found'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['found'] ) ) : array();
		$target = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( $_POST['target'] ) ) : '';
		$names  = array();
		foreach ( Nodebook_Props::discovered() as $g ) {
			if ( in_array( $g['key'], $groups, true ) ) {
				$names = array_merge( $names, $g['names'] );
			}
		}
		if ( ! $names ) {
			Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-fields' ) . '#nb-found', 'fieldfail' );
		}
		if ( '__new' === $target || '' === $target ) {
			$label = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
			$key   = Nodebook_Props::save_def(
				'contact',
				array(
					'label'   => '' !== trim( $label ) ? $label : $names[0],
					'type'    => isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'text',
					'options' => isset( $_POST['options'] ) ? sanitize_textarea_field( wp_unslash( $_POST['options'] ) ) : '',
					'aliases' => $names,
				)
			);
		} else {
			$def = Nodebook_Props::get( 'contact', $target );
			$key = $def ? Nodebook_Props::save_def( 'contact', array_merge( $def, array( 'aliases' => $names ) ), $target ) : '';
		}
		if ( ! $key ) {
			Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-fields' ) . '#nb-found', 'fieldfail' );
		}
		Nodebook_Props::queue( 'contact', $key, $names );
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-fields' ) . '#nb-found', Nodebook_Props::pending() ? 'fieldmoving' : 'fieldmoved' );
	}

	/* ------------------------------------------------------------------ *
	 * Screen
	 * ------------------------------------------------------------------ */

	/** Built-in fields (renamed ones carry their original name in default_label). */
	private static function defaults( $object ) {
		if ( 'deal' === $object ) {
			return array(); // Deals have no built-in fields to rename here.
		}
		return 'company' === $object ? Nodebook_Fields::company() : Nodebook_Fields::contact();
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		Nodebook_Admin::header( __( 'Fields', 'nodebook' ) );
		echo '<p class="nb-intro">' . esc_html__( 'Add the fields your business needs, like a budget, travel dates or the number of bedrooms. They can be filled in from your forms and imports, shown as columns and used in segments. Built-in fields can be renamed or hidden.', 'nodebook' ) . '</p>';

		if ( Nodebook_Props::pending() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Moving data from your forms into fields in the background. This page shows the result once it is done.', 'nodebook' ) . '</p></div>';
		}

		$found   = count( self::found() );
		$objects = array(
			'contact' => __( 'Contacts', 'nodebook' ),
			'company' => __( 'Companies', 'nodebook' ),
			'deal'    => __( 'Deals', 'nodebook' ),
		);
		echo '<nav class="nb-seg nb-ftabs" aria-label="' . esc_attr__( 'Fields for', 'nodebook' ) . '" data-nb-ftabs>';
		foreach ( $objects as $object => $label ) {
			$n = count( Nodebook_Props::defs( $object ) );
			echo '<a href="#nb-' . esc_attr( $object ) . '" class="nb-seg__item" data-nb-ftab="' . esc_attr( $object ) . '">' . esc_html( $label ) . ' <span class="nb-seg__n">' . esc_html( number_format_i18n( $n ) ) . '</span>';
			if ( 'contact' === $object && $found ) {
				echo ' <span class="nb-seg__dot" title="' . esc_attr__( 'Found in your forms', 'nodebook' ) . '">' . esc_html( number_format_i18n( $found ) ) . '</span>';
			}
			echo '</a>';
		}
		echo '</nav>';

		echo '<div class="nb-fpanels">';
		self::panel( 'contact', __( 'Contact fields', 'nodebook' ), __( 'Shown on every contact, filled in from forms and imports.', 'nodebook' ) );
		self::panel( 'company', __( 'Company fields', 'nodebook' ), __( 'Shown on every company.', 'nodebook' ) );
		self::panel( 'deal', __( 'Deal fields', 'nodebook' ), __( 'What you need to know about each deal, like an event date, the number of guests or the venue. Tick “On cards” to see a field on the deals board.', 'nodebook' ) );
		echo '</div>';
		Nodebook_Admin::footer();
	}

	/** One object: add bar, your fields, built-in fields; contacts get the form fields and suggestions beside it. */
	private static function panel( $object, $title, $lead ) {
		echo '<section class="nb-fpanel" id="nb-' . esc_attr( $object ) . '" data-nb-fpanel="' . esc_attr( $object ) . '" aria-label="' . esc_attr( $title ) . '">';
		echo '<div class="nb-fpanel__grid"><div class="nb-fpanel__main">';
		self::object_card( $object, $title, $lead );
		echo '</div>';
		echo '<aside class="nb-fpanel__side">';
		if ( 'contact' === $object ) {
			self::presets_card();
			self::found_card();
		} else {
			self::side_note( $object );
		}
		echo '</aside></div></section>';
	}

	private static function side_note( $object ) {
		echo '<div class="nb-card nb-fnote"><h3>' . esc_html__( 'Good to know', 'nodebook' ) . '</h3><ul>';
		if ( 'deal' === $object ) {
			echo '<li>' . esc_html__( 'Deal fields appear on the deal form and the deal page.', 'nodebook' ) . '</li>';
			echo '<li>' . esc_html__( 'Tick “On cards” for the one or two fields you want to see at a glance on the board.', 'nodebook' ) . '</li>';
		} else {
			echo '<li>' . esc_html__( 'Company fields appear on the company page and in its edit form.', 'nodebook' ) . '</li>';
			echo '<li>' . esc_html__( 'Use a choice field for things like an account tier, so everyone picks the same words.', 'nodebook' ) . '</li>';
		}
		echo '<li>' . esc_html__( 'Use the arrows to set the order fields are shown in.', 'nodebook' ) . '</li></ul></div>';
	}

	private static function presets_card() {
		$missing = Nodebook_Props::missing_presets();
		if ( ! $missing || count( Nodebook_Props::defs( 'contact' ) ) >= 3 ) {
			return;
		}
		$niche = Nodebook_Niche::all()[ Nodebook_Niche::current() ]['label'] ?? '';
		echo '<div class="nb-card nb-presets"><h3>' . esc_html(
			$niche
				/* translators: %s: business type, e.g. "Vacation rentals" */
				? sprintf( __( 'Suggested for %s', 'nodebook' ), $niche )
				: __( 'Suggested fields', 'nodebook' )
		) . '</h3><p class="nb-chips">';
		foreach ( $missing as $label => $p ) {
			echo '<span class="nb-chip nb-chip--static">' . esc_html( $label ) . ' <span class="nb-muted">' . esc_html( Nodebook_Props::types()[ $p[0] ] ?? $p[0] ) . '</span></span>';
		}
		echo '</p><p class="nb-muted">' . esc_html__( 'Form fields with these names (in several languages) fill them in automatically, including data you already have.', 'nodebook' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_field_presets">';
		wp_nonce_field( 'nodebook_field_presets' );
		echo '<button class="button button-primary">' . esc_html__( 'Add these fields', 'nodebook' ) . '</button></form></div>';
	}

	/** The add bar: name, type, choices. A form of its own, above the list. */
	private static function add_bar( $object, $full ) {
		$types = Nodebook_Props::types();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-addfield"><input type="hidden" name="action" value="nodebook_field_add"><input type="hidden" name="object" value="' . esc_attr( $object ) . '">';
		wp_nonce_field( 'nodebook_field_add' );
		echo '<span class="nb-addfield__plus" aria-hidden="true">+</span>';
		echo '<label class="screen-reader-text" for="nb-new-' . esc_attr( $object ) . '">' . esc_html__( 'Name of the new field', 'nodebook' ) . '</label><input type="text" id="nb-new-' . esc_attr( $object ) . '" class="nb-addfield__name" name="label" required maxlength="80" placeholder="' . esc_attr( 'company' === $object ? __( 'Add a field, e.g. Account tier', 'nodebook' ) : ( 'deal' === $object ? __( 'Add a field, e.g. Event date', 'nodebook' ) : __( 'Add a field, e.g. Budget', 'nodebook' ) ) ) . '"' . disabled( $full, true, false ) . '>';
		echo '<label class="screen-reader-text" for="nb-newt-' . esc_attr( $object ) . '">' . esc_html__( 'Type', 'nodebook' ) . '</label><select id="nb-newt-' . esc_attr( $object ) . '" name="type" data-nb-type>';
		foreach ( $types as $t => $l ) {
			echo '<option value="' . esc_attr( $t ) . '">' . esc_html( $l ) . '</option>';
		}
		echo '</select><label class="screen-reader-text" for="nb-newo-' . esc_attr( $object ) . '">' . esc_html__( 'Choices', 'nodebook' ) . '</label><input type="text" class="nb-addfield__opts" id="nb-newo-' . esc_attr( $object ) . '" name="options" placeholder="' . esc_attr__( 'Choices, separated by commas', 'nodebook' ) . '" data-nb-options hidden>';
		echo '<button class="button button-primary"' . disabled( $full, true, false ) . '>' . esc_html__( 'Add field', 'nodebook' ) . '</button>';
		if ( $full ) {
			echo '<p class="nb-muted nb-addfield__full">' . esc_html( sprintf( /* translators: %d: maximum */ __( 'You have %d fields, the most Nodebook keeps per record. Delete one to add another.', 'nodebook' ), Nodebook_Props::MAX ) ) . '</p>';
		}
		echo '</form>';
	}

	private static function object_card( $object, $title, $lead ) {
		$builtin = self::defaults( $object );
		$custom  = Nodebook_Props::defs( $object );
		$deal    = 'deal' === $object;
		$types   = Nodebook_Props::types();
		$counts  = self::counts( $object );

		echo '<div class="nb-card nb-fcard"><div class="nb-fcard__head"><h2>' . esc_html( $title ) . '</h2><p class="nb-muted">' . esc_html( $lead ) . '</p></div>';
		self::add_bar( $object, count( $custom ) >= Nodebook_Props::MAX );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nb-fform"><input type="hidden" name="action" value="nodebook_fields_save"><input type="hidden" name="object" value="' . esc_attr( $object ) . '">';
		wp_nonce_field( 'nodebook_fields_save' );
		if ( ! $custom ) {
			echo '<div class="nb-fempty"><p><strong>' . esc_html__( 'No fields of your own yet.', 'nodebook' ) . '</strong> ' . esc_html__( 'Type a name above and pick a type: text, number, money, date, yes/no or a list of choices.', 'nodebook' ) . '</p></div>';
		} else {
			echo '<ol class="nb-flist" aria-label="' . esc_attr__( 'Your fields', 'nodebook' ) . '">';
			foreach ( $custom as $key => $def ) {
				$n = (int) ( $counts[ $key ] ?? 0 );
				echo '<li class="nb-frow nb-fields-table__own" data-nb-row>';
				echo '<span class="nb-frow__type nb-frow__type--' . esc_attr( $def['type'] ) . '" aria-hidden="true">' . esc_html( self::glyph( $def['type'] ) ) . '</span>';
				echo '<div class="nb-frow__body"><div class="nb-frow__line"><label class="screen-reader-text" for="nb-f-' . esc_attr( $key ) . '">' . esc_html__( 'Name', 'nodebook' ) . '</label><input type="text" class="nb-frow__name" id="nb-f-' . esc_attr( $key ) . '" name="custom[' . esc_attr( $key ) . '][label]" value="' . esc_attr( $def['label'] ) . '" maxlength="80">';
				echo '<input type="hidden" name="custom[' . esc_attr( $key ) . '][order]" value="' . esc_attr( (int) ( $def['order'] ?? 0 ) ) . '" data-nb-order></div>';
				echo '<div class="nb-frow__meta"><span class="nb-badge nb-badge--static">' . esc_html( $types[ $def['type'] ] ?? $def['type'] ) . '</span>';
				echo '<span class="nb-muted">' . esc_html(
					$n
						/* translators: %s: number of records */
						? sprintf( _n( '%s filled in', '%s filled in', $n, 'nodebook' ), number_format_i18n( $n ) )
						: __( 'Not filled in yet', 'nodebook' )
				) . '</span>';
				if ( $deal ) {
					echo '<input type="hidden" name="custom[' . esc_attr( $key ) . '][card]" value="0"><label class="nb-frow__card" title="' . esc_attr(
						/* translators: %s: field name */
						sprintf( __( 'Show %s on deal cards', 'nodebook' ), $def['label'] )
					) . '"><input type="checkbox" name="custom[' . esc_attr( $key ) . '][card]" value="1" ' . checked( ! empty( $def['card'] ), true, false ) . '> ' . esc_html__( 'On cards', 'nodebook' ) . '</label>';
				}
				echo '</div>';
				if ( 'select' === $def['type'] ) {
					echo '<label class="nb-frow__opts"><span>' . esc_html__( 'Choices', 'nodebook' ) . '</span><input type="text" id="nb-fo-' . esc_attr( $key ) . '" name="custom[' . esc_attr( $key ) . '][options]" value="' . esc_attr( implode( ', ', (array) $def['options'] ) ) . '"></label>';
				}
				echo '</div><div class="nb-frow__tools">';
				echo '<button type="button" class="nb-icon-btn" data-nb-reorder="-1" title="' . esc_attr__( 'Move up', 'nodebook' ) . '"><span aria-hidden="true">↑</span><span class="screen-reader-text">' . esc_html__( 'Move up', 'nodebook' ) . '</span></button>';
				echo '<button type="button" class="nb-icon-btn" data-nb-reorder="1" title="' . esc_attr__( 'Move down', 'nodebook' ) . '"><span aria-hidden="true">↓</span><span class="screen-reader-text">' . esc_html__( 'Move down', 'nodebook' ) . '</span></button>';
				echo '<label class="nb-frow__del" title="' . esc_attr__( 'Delete when saved', 'nodebook' ) . '"><input type="checkbox" name="delete[]" value="' . esc_attr( $key ) . '" data-nb-delete-field> <span>' . esc_html__( 'Delete', 'nodebook' ) . '</span></label>';
				echo '</div></li>';
			}
			echo '</ol>';
		}

		$changed = count( Nodebook_Props::builtin( $object ) );
		if ( $builtin ) {
			echo '<details class="nb-builtin nb-disclosure"' . ( $custom ? '' : ' open' ) . '><summary><span>' . esc_html__( 'Built-in fields', 'nodebook' ) . '</span> <span class="nb-muted">' . esc_html__( 'rename or hide', 'nodebook' ) . ( $changed ? ' · ' . esc_html( sprintf( /* translators: %d: number of changed fields */ _n( '%d changed', '%d changed', $changed, 'nodebook' ), $changed ) ) : '' ) . '</span></summary>';
			echo '<div class="nb-bgrid">';
			foreach ( $builtin as $key => $def ) {
				if ( ! empty( $def['readonly'] ) || ( isset( $def['group'] ) && 'journey' === $def['group'] ) ) {
					continue;
				}
				$locked = in_array( $key, Nodebook_Props::LOCKED[ $object ], true );
				$orig   = $def['default_label'] ?? $def['label'];
				echo '<div class="nb-bfield' . ( empty( $def['hidden'] ) ? '' : ' is-hidden' ) . '"><label class="screen-reader-text" for="nb-b-' . esc_attr( $object . $key ) . '">' . esc_html( $orig ) . '</label><input type="text" id="nb-b-' . esc_attr( $object . $key ) . '" name="builtin[' . esc_attr( $key ) . '][label]" value="' . esc_attr( $def['label'] ) . '" placeholder="' . esc_attr( $orig ) . '" maxlength="80">';
				if ( $locked ) {
					echo '<span class="nb-bfield__lock" title="' . esc_attr__( 'Needed to recognise people', 'nodebook' ) . '">' . esc_html__( 'Always shown', 'nodebook' ) . '</span>';
				} else {
					echo '<input type="hidden" name="builtin[' . esc_attr( $key ) . '][hidden]" value="1"><label class="nb-bfield__show"><input type="checkbox" name="builtin[' . esc_attr( $key ) . '][hidden]" value="0" ' . checked( empty( $def['hidden'] ), true, false ) . ' data-nb-show> ' . esc_html__( 'Show', 'nodebook' ) . '</label>';
				}
				echo '</div>';
			}
			echo '</div><p class="nb-muted">' . esc_html__( 'Hidden fields keep their data: they are only left out of forms and profiles.', 'nodebook' ) . '</p></details>';
		}
		if ( $custom || $builtin ) {
			echo '<div class="nb-fform__bar">';
			submit_button( __( 'Save fields', 'nodebook' ), 'primary', 'submit', false, array( 'data-nb-confirm-delete' => __( 'Delete the ticked fields and all of their values? This cannot be undone.', 'nodebook' ) ) );
			if ( $custom ) {
				echo '<span class="nb-muted">' . esc_html__( 'Deleting one of your own fields removes its values from every record.', 'nodebook' ) . '</span>';
			}
			echo '</div>';
		}
		echo '</form></div>';
	}

	/** A small mark per field type. */
	private static function glyph( $type ) {
		$map = array(
			'text'     => 'Aa',
			'textarea' => '¶',
			'number'   => '#',
			'money'    => '¤',
			'date'     => '◷',
			'select'   => '≡',
			'checkbox' => '✓',
			'url'      => '↗',
		);
		return $map[ $type ] ?? 'Aa';
	}

	/** Captured custom-field names that are not a field yet. */
	private static function found() {
		return array_values(
			array_filter(
				Nodebook_Props::discovered(),
				static function ( $g ) {
					return ! Nodebook_Props::match( 'contact', $g['names'][0] ?? '' );
				}
			)
		);
	}

	/** Captured custom-field names that are not a field yet. */
	private static function found_card() {
		$found = self::found();
		echo '<div class="nb-card nb-section nb-foundcard" id="nb-found"><h3>' . esc_html__( 'Found in your forms', 'nodebook' ) . ( $found ? ' <span class="nb-seg__dot">' . esc_html( number_format_i18n( count( $found ) ) ) . '</span>' : '' ) . '</h3>';
		if ( ! $found ) {
			echo '<p class="nb-muted">' . esc_html__( 'Nothing waiting. Form fields that Nodebook does not recognise are listed here, so you can turn them into fields.', 'nodebook' ) . '</p></div>';
			return;
		}
		echo '<p class="nb-muted">' . esc_html__( 'Your forms sent these extra fields. Tick the ones that mean the same thing (e.g. “Budget” and “Presupuesto”) and turn them into one field: the data you already have moves over, and future submissions fill it in.', 'nodebook' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nodebook_field_promote">';
		wp_nonce_field( 'nodebook_field_promote' );
		echo '<ul class="nb-found">';
		foreach ( array_slice( $found, 0, 40 ) as $i => $g ) {
			echo '<li><input type="checkbox" id="nb-found-' . esc_attr( $i ) . '" name="found[]" value="' . esc_attr( $g['key'] ) . '" data-nb-found data-label="' . esc_attr( $g['names'][0] ) . '"><label for="nb-found-' . esc_attr( $i ) . '"><strong>' . esc_html( $g['names'][0] ) . '</strong>' . ( count( $g['names'] ) > 1 ? ' <span class="nb-muted">' . esc_html( implode( ', ', array_slice( $g['names'], 1, 3 ) ) ) . '</span>' : '' ) . '<span class="nb-found__meta">' . esc_html(
				sprintf(
					/* translators: 1: number of contacts, 2: example value */
					_n( '%1$s contact · e.g. “%2$s”', '%1$s contacts · e.g. “%2$s”', $g['count'], 'nodebook' ),
					number_format_i18n( $g['count'] ),
					$g['example']
				)
			) . '</span></label></li>';
		}
		echo '</ul>';
		echo '<div class="nb-inline-fields nb-promote"><label for="nb-promote-target">' . esc_html__( 'Turn the ticked ones into', 'nodebook' ) . '</label><select id="nb-promote-target" name="target" data-nb-target><option value="__new">' . esc_html__( 'a new field…', 'nodebook' ) . '</option>';
		foreach ( Nodebook_Props::defs( 'contact' ) as $key => $def ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $def['label'] ) . '</option>';
		}
		echo '</select><span data-nb-newfield><label class="screen-reader-text" for="nb-promote-label">' . esc_html__( 'Field name', 'nodebook' ) . '</label><input type="text" id="nb-promote-label" name="label" maxlength="80" placeholder="' . esc_attr__( 'Field name', 'nodebook' ) . '"> <label class="screen-reader-text" for="nb-promote-type">' . esc_html__( 'Type', 'nodebook' ) . '</label><select id="nb-promote-type" name="type" data-nb-type>';
		foreach ( Nodebook_Props::types() as $t => $l ) {
			echo '<option value="' . esc_attr( $t ) . '">' . esc_html( $l ) . '</option>';
		}
		echo '</select> <input type="text" class="regular-text" name="options" placeholder="' . esc_attr__( 'Choices, separated by commas', 'nodebook' ) . '" data-nb-options hidden aria-label="' . esc_attr__( 'Choices', 'nodebook' ) . '"></span>';
		echo '<button class="button button-primary">' . esc_html__( 'Make field', 'nodebook' ) . '</button></div>';
		echo '<p class="nb-muted">' . esc_html__( 'Values that do not fit the type (e.g. “next summer” for a date) stay where they are.', 'nodebook' ) . '</p></form></div>';
	}

	/** How many records have each field filled in. */
	private static function counts( $object ) {
		global $wpdb;
		$out = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table, admin screen.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT field_key, COUNT(*) AS n FROM %i WHERE object_type = %s GROUP BY field_key', Nodebook_Props::table(), $object ), ARRAY_A ) as $r ) {
			$out[ $r['field_key'] ] = (int) $r['n'];
		}
		return $out;
	}
}
