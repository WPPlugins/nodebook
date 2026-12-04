<?php
/**
 * Import & Export screen.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Admin_Tools {

	public static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- routing only.
		$token = isset( $_GET['import'] ) ? sanitize_key( wp_unslash( $_GET['import'] ) ) : '';
		$run   = ! empty( $_GET['run'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		Nodebook_Admin::header( __( 'Import & Export', 'nodebook' ) );

		if ( $token ) {
			$job = Nodebook_Csv::get_job( $token );
			if ( ! $job && ! $run ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'This import has expired. Please upload the file again.', 'nodebook' ) . '</p></div>';
			} elseif ( $run ) {
				self::progress( $token );
				Nodebook_Admin::footer();
				return;
			} else {
				self::mapping( $token, $job );
				Nodebook_Admin::footer();
				return;
			}
		}

		$import = ! Nodebook_Team::restricted();
		echo '<div class="nb-columns">';
		if ( Nodebook_Team::can_export() ) {
			self::export_card();
		}
		if ( $import ) {
			self::import_card();
		}
		if ( $import && Nodebook_Woocommerce::active() ) {
			self::woo_card();
		}
		if ( $import && current_user_can( 'manage_options' ) ) {
			self::users_card();
		}
		if ( ! $import && ! Nodebook_Team::can_export() ) {
			echo '<div class="nb-card"><p class="nb-muted">' . esc_html__( 'Importing and exporting is not switched on for you. Ask an administrator (Settings → Team).', 'nodebook' ) . '</p></div>';
		}
		foreach ( $import ? Nodebook_Import::available() : array() as $nodebook_src => $nodebook_class ) {
			self::crm_card( $nodebook_src, $nodebook_class );
		}
		if ( current_user_can( 'manage_options' ) ) {
			echo '<div class="nb-card" id="nb-sample"><h2>' . esc_html__( 'Sample data', 'nodebook' ) . '</h2><p class="nb-muted">' . esc_html(
				Nodebook_Sample::present()
					? __( 'Sample people, deals and tasks are in Nodebook now. Removing them leaves your own data untouched.', 'nodebook' )
					: __( 'Try every screen with two dozen sample people, deals, tasks and visits for your kind of business. Nothing is emailed; remove it with one click.', 'nodebook' )
			) . '</p>';
			Nodebook_Sample::button();
			echo '</div>';
		}
		echo '</div>';
		Nodebook_Admin::footer();
	}

	private static function export_card() {
		?>
		<form class="nb-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h2><?php esc_html_e( 'Export to CSV', 'nodebook' ); ?></h2>
			<input type="hidden" name="action" value="nodebook_export">
			<?php wp_nonce_field( 'nodebook_export' ); ?>
			<div class="nb-field"><label for="nb-ex-entity"><?php esc_html_e( 'What', 'nodebook' ); ?></label>
				<select id="nb-ex-entity" name="entity" data-nb-export-entity>
					<option value="contacts"><?php esc_html_e( 'Contacts', 'nodebook' ); ?></option>
					<option value="companies"><?php esc_html_e( 'Companies', 'nodebook' ); ?></option>
					<option value="deals"><?php esc_html_e( 'Deals', 'nodebook' ); ?></option>
					<option value="activities"><?php esc_html_e( 'Timeline activity (all contacts)', 'nodebook' ); ?></option>
				</select>
			</div>
			<div class="nb-field" data-nb-contacts-only><label for="nb-ex-segment"><?php esc_html_e( 'Segment', 'nodebook' ); ?></label>
				<select id="nb-ex-segment" name="segment">
					<option value="0"><?php esc_html_e( 'All contacts', 'nodebook' ); ?></option>
					<?php foreach ( Nodebook_Segments::all() as $s ) : ?>
						<option value="<?php echo esc_attr( $s['id'] ); ?>"><?php echo esc_html( $s['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="nb-field" data-nb-contacts-only><label for="nb-ex-status"><?php esc_html_e( 'Status', 'nodebook' ); ?></label>
				<select id="nb-ex-status" name="status">
					<option value=""><?php esc_html_e( 'Any status', 'nodebook' ); ?></option>
					<?php foreach ( Nodebook_Fields::statuses() as $k => $l ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<p class="nb-muted"><?php esc_html_e( 'UTF-8 CSV that opens in Excel, Numbers and Google Sheets. Exported files can be imported again.', 'nodebook' ); ?></p>
			<?php submit_button( __( 'Download CSV', 'nodebook' ), 'primary', 'submit', false ); ?>
		</form>
		<?php
	}

	private static function import_card() {
		?>
		<form class="nb-card" id="nb-import" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h2><?php esc_html_e( 'Import from CSV', 'nodebook' ); ?></h2>
			<input type="hidden" name="action" value="nodebook_import_upload">
			<?php wp_nonce_field( 'nodebook_import_upload' ); ?>
			<div class="nb-field"><label for="nb-im-entity"><?php esc_html_e( 'Import as', 'nodebook' ); ?></label>
				<select id="nb-im-entity" name="entity">
					<option value="contacts"><?php esc_html_e( 'Contacts', 'nodebook' ); ?></option>
					<option value="companies"><?php esc_html_e( 'Companies', 'nodebook' ); ?></option>
				</select>
			</div>
			<div class="nb-field"><label for="nb-im-file"><?php esc_html_e( 'CSV file', 'nodebook' ); ?></label>
				<input type="file" id="nb-im-file" name="file" accept=".csv,text/csv" required>
			</div>
			<p class="nb-muted"><?php esc_html_e( 'First row must contain column names. Comma, semicolon and tab separated files work. You map the columns in the next step; contacts are matched on email.', 'nodebook' ); ?></p>
			<?php submit_button( __( 'Upload and map columns', 'nodebook' ), 'primary', 'submit', false ); ?>
		</form>
		<?php
	}

	private static function woo_card() {
		?>
		<div class="nb-card" id="nb-woo-import" data-nb-backfill data-action="nodebook_woo_backfill" data-per="25">
			<h2><?php esc_html_e( 'Import past WooCommerce orders', 'nodebook' ); ?></h2>
			<p><?php esc_html_e( 'Brings in customers and orders from before Nodebook was installed, only when you press the button. Safe to run again: orders are never duplicated. New orders follow Settings → Capture → Shop customers.', 'nodebook' ); ?></p>
			<p><button type="button" class="button button-primary" data-nb-backfill-start><?php esc_html_e( 'Import past orders', 'nodebook' ); ?></button></p>
			<div class="nb-progress" hidden><div class="nb-progress__bar"><span></span></div><p class="nb-progress__text" role="status"></p></div>
		</div>
		<?php
	}

	/** WordPress users who already have an account: brought in only when you ask, by role. */
	private static function users_card() {
		$roles = Nodebook_Registrations::importable_roles();
		?>
		<div class="nb-card" id="nb-users" data-nb-backfill data-action="nodebook_users_import" data-per="50">
			<h2><?php esc_html_e( 'Import existing WordPress users', 'nodebook' ); ?></h2>
			<?php if ( ! $roles ) : ?>
				<p class="nb-muted"><?php esc_html_e( 'No users to import: administrators, team members and staff roles are never added as contacts.', 'nodebook' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Pick which kinds of users become contacts. People already in Nodebook are linked to their account, not duplicated. Administrators, your team and staff roles are never added.', 'nodebook' ); ?></p>
				<p class="nb-checkrow">
				<?php foreach ( $roles as $role => $r ) : ?>
					<label class="nb-int"><input type="checkbox" data-nb-role value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, array( 'customer', 'subscriber' ), true ) ); ?>> <?php echo esc_html( $r[0] ); ?> <span class="nb-muted">(<?php echo esc_html( number_format_i18n( $r[1] ) ); ?>)</span></label>
				<?php endforeach; ?>
				</p>
				<p><button type="button" class="button button-primary" data-nb-backfill-start><?php esc_html_e( 'Import users', 'nodebook' ); ?></button></p>
				<div class="nb-progress" hidden><div class="nb-progress__bar"><span></span></div><p class="nb-progress__text" role="status"></p></div>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function ajax_users() {
		check_ajax_referer( 'nodebook_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$page  = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
		$roles = isset( $_POST['roles'] ) ? array_filter( array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['roles'] ) ) ) ) ) : array();
		wp_send_json_success( Nodebook_Registrations::import_batch( $roles, $page ) );
	}

	/** Move in from another CRM found in this database. */
	private static function crm_card( $id, $class ) {
		$n     = call_user_func( array( $class, 'counts' ) );
		$label = call_user_func( array( $class, 'label' ) );
		$state = Nodebook_Import::state( $id );
		$parts = array();
		/* translators: %s: number */
		$parts[] = sprintf( _n( '%s contact', '%s contacts', $n['contacts'], 'nodebook' ), number_format_i18n( $n['contacts'] ) );
		if ( $n['tags'] + $n['lists'] ) {
			/* translators: %s: number */
			$parts[] = sprintf( _n( '%s tag or list', '%s tags and lists', $n['tags'] + $n['lists'], 'nodebook' ), number_format_i18n( $n['tags'] + $n['lists'] ) );
		}
		if ( $n['fields'] ) {
			/* translators: %s: number */
			$parts[] = sprintf( _n( '%s custom field', '%s custom fields', $n['fields'], 'nodebook' ), number_format_i18n( $n['fields'] ) );
		}
		if ( $n['notes'] ) {
			/* translators: %s: number */
			$parts[] = sprintf( _n( '%s note', '%s notes', $n['notes'], 'nodebook' ), number_format_i18n( $n['notes'] ) );
		}
		if ( $n['events'] ) {
			/* translators: %s: number */
			$parts[] = sprintf( _n( '%s event', '%s events', $n['events'], 'nodebook' ), number_format_i18n( $n['events'] ) );
		}
		?>
		<div class="nb-card" id="nb-move-<?php echo esc_attr( $id ); ?>" data-nb-crm-import="<?php echo esc_attr( $id ); ?>">
			<h2>
			<?php
			/* translators: %s: CRM name, e.g. FluentCRM */
			echo esc_html( sprintf( __( 'Move in from %s', 'nodebook' ), $label ) );
			?>
			</h2>
			<p>
			<?php
			/* translators: 1: CRM name, 2: what was found, e.g. "120 contacts, 4 tags and lists" */
			echo esc_html( sprintf( __( 'Found in this site: %2$s. Contacts are matched by email: new ones are added, existing ones only get their empty fields filled in. Email consent comes along (an unsubscribe in either place wins), tags and lists become static segments, custom fields become your fields. %1$s itself is not changed.', 'nodebook' ), $label, implode( ', ', $parts ) ) );
			?>
			</p>
			<?php if ( ! empty( $state['finished_at'] ) ) : ?>
				<p class="nb-muted">
				<?php
				/* translators: 1: date, 2: created, 3: updated */
				echo esc_html( sprintf( __( 'Last run %1$s: %2$s added, %3$s updated. Running it again only adds what is new.', 'nodebook' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $state['finished_at'] . ' UTC' ) ), number_format_i18n( (int) $state['stats']['created'] ), number_format_i18n( (int) $state['stats']['updated'] ) ) );
				?>
				</p>
			<?php endif; ?>
			<p><button type="button" class="button button-primary" data-nb-crm-start><?php echo esc_html( sprintf( /* translators: %s: CRM name */ __( 'Import from %s', 'nodebook' ), $label ) ); ?></button></p>
			<div class="nb-progress" hidden><div class="nb-progress__bar"><span></span></div><p class="nb-progress__text" role="status"></p></div>
		</div>
		<?php
	}

	public static function ajax_crm_import() {
		check_ajax_referer( 'nodebook_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$id    = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$fresh = ! empty( $_POST['fresh'] );
		$r     = Nodebook_Import::run( $id, $fresh );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'done'     => $r['done'],
				'progress' => $r['progress'],
				'stats'    => $r['stats'],
				'seen'     => (int) $r['seen'],
				'total'    => (int) $r['total'],
			)
		);
	}

	private static function mapping( $token, array $job ) {
		$entity  = $job['entity'];
		$targets = 'companies' === $entity ? Nodebook_Fields::company() : Nodebook_Fields::contact();
		$guess   = Nodebook_Csv::guess_map( $job['headers'], $entity );
		$sample  = self::sample( $job );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nb-card nb-form">
			<h2>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: file name, 2: contacts or companies */
						__( 'Map columns: %1$s → %2$s', 'nodebook' ),
						$job['name'],
						'companies' === $entity ? __( 'Companies', 'nodebook' ) : __( 'Contacts', 'nodebook' )
					)
				);
				?>
			</h2>
			<input type="hidden" name="action" value="nodebook_import_map">
			<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
			<?php wp_nonce_field( 'nodebook_import_map' ); ?>
			<table class="widefat striped nb-map">
				<thead><tr><th><?php esc_html_e( 'CSV column', 'nodebook' ); ?></th><th><?php esc_html_e( 'Example', 'nodebook' ); ?></th><th><?php esc_html_e( 'Import into', 'nodebook' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $job['headers'] as $i => $h ) : ?>
					<tr>
						<td><strong><?php echo esc_html( '' !== $h ? $h : sprintf( /* translators: %d: column number */ __( 'Column %d', 'nodebook' ), $i + 1 ) ); ?></strong></td>
						<td class="nb-muted"><?php echo esc_html( mb_substr( (string) ( $sample[ $i ] ?? '' ), 0, 60 ) ); ?></td>
						<td><select name="map[<?php echo esc_attr( $i ); ?>]" aria-label="<?php echo esc_attr( $h ); ?>">
							<option value="__skip" <?php selected( $guess[ $i ], '__skip' ); ?>><?php esc_html_e( '— Skip —', 'nodebook' ); ?></option>
							<option value="__meta" <?php selected( $guess[ $i ], '__meta' ); ?>><?php esc_html_e( 'Custom field (keep column name)', 'nodebook' ); ?></option>
							<?php if ( 'contacts' === $entity ) : ?>
								<option value="full_name" <?php selected( $guess[ $i ], 'full_name' ); ?>><?php esc_html_e( 'Full name (split into first/last)', 'nodebook' ); ?></option>
								<option value="segments" <?php selected( $guess[ $i ], 'segments' ); ?>><?php esc_html_e( 'Static segments (separated by ;)', 'nodebook' ); ?></option>
								<option value="custom_fields" <?php selected( $guess[ $i ], 'custom_fields' ); ?>><?php esc_html_e( 'Custom fields (JSON from a Nodebook export)', 'nodebook' ); ?></option>
								<option value="email_status" <?php selected( $guess[ $i ], 'email_status' ); ?>><?php esc_html_e( 'Email consent (subscribed, unsubscribed…)', 'nodebook' ); ?></option>
							<?php endif; ?>
							<?php foreach ( $targets as $key => $def ) : ?>
								<?php
								if ( ! empty( $def['readonly'] ) ) {
									continue;
								}
								?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $guess[ $i ], $key ); ?>><?php echo esc_html( $def['label'] ); ?></option>
							<?php endforeach; ?>
							<?php $nodebook_props = Nodebook_Props::defs( 'companies' === $entity ? 'company' : 'contact' ); ?>
							<?php if ( $nodebook_props ) : ?>
								<optgroup label="<?php esc_attr_e( 'Your fields', 'nodebook' ); ?>">
								<?php foreach ( $nodebook_props as $key => $def ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $guess[ $i ], $key ); ?>><?php echo esc_html( $def['label'] ); ?></option>
								<?php endforeach; ?>
								</optgroup>
							<?php endif; ?>
						</select></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h3><?php esc_html_e( 'Options', 'nodebook' ); ?></h3>
			<p><label><input type="checkbox" name="update" value="1" checked> <?php echo esc_html( 'companies' === $entity ? __( 'Update companies that already exist (matched on domain, then name)', 'nodebook' ) : __( 'Update contacts that already exist (matched on email)', 'nodebook' ) ); ?></label></p>
			<?php if ( 'contacts' === $entity ) : ?>
				<div class="nb-grid">
					<div class="nb-field"><label for="nb-im-status"><?php esc_html_e( 'Status for new contacts without one', 'nodebook' ); ?></label>
						<select id="nb-im-status" name="status">
							<?php foreach ( Nodebook_Fields::statuses() as $k => $l ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( Nodebook_Settings::get( 'default_status' ), $k ); ?>><?php echo esc_html( $l ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="nb-field"><label for="nb-im-seg"><?php esc_html_e( 'Add every imported contact to', 'nodebook' ); ?></label>
						<select id="nb-im-seg" name="segment">
							<option value="0"><?php esc_html_e( '— No segment —', 'nodebook' ); ?></option>
							<?php foreach ( Nodebook_Segments::all( 'static' ) as $s ) : ?>
								<option value="<?php echo esc_attr( $s['id'] ); ?>"><?php echo esc_html( $s['name'] ); ?></option>
							<?php endforeach; ?>
							<option value="new"><?php esc_html_e( 'A new static segment named after the file', 'nodebook' ); ?></option>
						</select>
					</div>
				</div>
			<?php endif; ?>
			<?php submit_button( __( 'Start import', 'nodebook' ) ); ?>
		</form>
		<?php
	}

	private static function sample( array $job ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- reading the private staging file.
		$fh = fopen( $job['file'], 'r' );
		if ( ! $fh ) {
			return array();
		}
		fseek( $fh, (int) $job['offset'] );
		$row = fgetcsv( $fh, 0, $job['delim'] );
		fclose( $fh );
		// phpcs:enable WordPress.WP.AlternativeFunctions
		return is_array( $row ) ? $row : array();
	}

	private static function progress( $token ) {
		?>
		<div class="nb-card" data-nb-import="<?php echo esc_attr( $token ); ?>">
			<h2><?php esc_html_e( 'Importing…', 'nodebook' ); ?></h2>
			<div class="nb-progress"><div class="nb-progress__bar"><span></span></div><p class="nb-progress__text" role="status"><?php esc_html_e( 'Starting…', 'nodebook' ); ?></p></div>
			<p class="nb-import-done" hidden><a class="button button-primary" href="<?php echo esc_url( Nodebook_Admin::url( 'nodebook' ) ); ?>"><?php esc_html_e( 'View contacts', 'nodebook' ); ?></a> <a class="button" href="<?php echo esc_url( Nodebook_Admin::url( 'nodebook-tools' ) ); ?>"><?php esc_html_e( 'Import another file', 'nodebook' ); ?></a></p>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ *
	 * Handlers
	 * ------------------------------------------------------------------ */

	public static function export() {
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_export' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified by check() above; GET is used by the segment list links.
		$entity = isset( $_REQUEST['entity'] ) ? sanitize_key( wp_unslash( $_REQUEST['entity'] ) ) : 'contacts';
		$args   = array(
			'segment' => isset( $_REQUEST['segment'] ) ? absint( $_REQUEST['segment'] ) : 0,
			'status'  => isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'companies' === $entity ) {
			Nodebook_Csv::export_companies( array() );
		} elseif ( 'activities' === $entity ) {
			Nodebook_Csv::export_activities( array() );
		} elseif ( 'deals' === $entity ) {
			Nodebook_Csv::export_deals( array() );
		}
		Nodebook_Csv::export_contacts( $args );
	}

	public static function upload() {
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_import_upload' );
		$entity = isset( $_POST['entity'] ) ? sanitize_key( wp_unslash( $_POST['entity'] ) ) : 'contacts';
		$file = array();
		if ( isset( $_FILES['file'] ) && is_array( $_FILES['file'] ) ) {
			// tmp_name and size come from PHP itself; the file is checked and stored by wp_handle_upload().
			$file = array(
				'name'     => isset( $_FILES['file']['name'] ) ? sanitize_file_name( wp_unslash( (string) $_FILES['file']['name'] ) ) : '',
				'type'     => isset( $_FILES['file']['type'] ) ? sanitize_mime_type( wp_unslash( (string) $_FILES['file']['type'] ) ) : '',
				'tmp_name' => isset( $_FILES['file']['tmp_name'] ) ? (string) $_FILES['file']['tmp_name'] : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- server path set by PHP, checked with is_uploaded_file() by wp_handle_upload().
				'error'    => isset( $_FILES['file']['error'] ) ? absint( $_FILES['file']['error'] ) : UPLOAD_ERR_NO_FILE,
				'size'     => isset( $_FILES['file']['size'] ) ? absint( $_FILES['file']['size'] ) : 0,
			);
		}
		$token = Nodebook_Csv::receive( $file, $entity );
		if ( is_wp_error( $token ) ) {
			Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-tools' ), 'upload' );
		}
		Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-tools', array( 'import' => $token ) ) );
	}

	public static function map() {
		Nodebook_Admin::require_cap();
		check_admin_referer( 'nodebook_import_map' );
		$token = isset( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '';
		$job   = Nodebook_Csv::get_job( $token );
		if ( ! $job ) {
			Nodebook_Admin::redirect( Nodebook_Admin::url( 'nodebook-tools' ), 'expired' );
		}
		$allowed = array_merge( array( '__skip', '__meta', 'full_name', 'segments', 'custom_fields', 'email_status' ), array_keys( 'companies' === $job['entity'] ? Nodebook_Fields::company() : Nodebook_Fields::contact() ), array_keys( Nodebook_Props::defs( 'companies' === $job['entity'] ? 'company' : 'contact' ) ) );
		$map     = array();
		$raw     = isset( $_POST['map'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['map'] ) ) : array();
		foreach ( $job['headers'] as $i => $h ) {
			$v         = isset( $raw[ $i ] ) ? $raw[ $i ] : '__skip';
			$v         = in_array( $v, array( '__skip', '__meta' ), true ) ? $v : sanitize_key( $v );
			$map[ $i ] = in_array( $v, $allowed, true ) ? $v : '__skip';
		}
		$segment = isset( $_POST['segment'] ) ? sanitize_key( wp_unslash( $_POST['segment'] ) ) : '0';
		if ( 'new' === $segment ) {
			$segment = Nodebook_Segments::save(
				array(
					/* translators: %s: file name */
					'name' => sprintf( __( 'Import: %s', 'nodebook' ), preg_replace( '/\.csv$/i', '', $job['name'] ) ),
					'type' => 'static',
				)
			);
		}
		$job['map']     = $map;
		$job['options'] = array(
			'update'  => ! empty( $_POST['update'] ),
			'status'  => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '',
			'segment' => absint( $segment ),
		);
		Nodebook_Csv::save_job( $token, $job );
		Nodebook_Admin::redirect(
			Nodebook_Admin::url(
				'nodebook-tools',
				array(
					'import' => $token,
					'run'    => 1,
				)
			)
		);
	}

	public static function ajax_batch() {
		check_ajax_referer( 'nodebook_ajax', 'nonce' );
		if ( ! current_user_can( Nodebook_Admin::cap() ) ) {
			wp_send_json_error( null, 403 );
		}
		$token = isset( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '';
		$r     = Nodebook_Csv::process( $token );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ) );
		}
		wp_send_json_success( $r );
	}

	public static function ajax_backfill() {
		check_ajax_referer( 'nodebook_ajax', 'nonce' );
		if ( ! current_user_can( Nodebook_Admin::cap() ) || ! Nodebook_Woocommerce::active() ) {
			wp_send_json_error( null, 403 );
		}
		$page = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
		wp_send_json_success( Nodebook_Woocommerce::backfill( $page ) );
	}
}
