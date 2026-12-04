<?php
/**
 * [nodebook_form] — a small contact form for sites without a form plugin.
 *
 * Usage: [nodebook_form fields="name,email,phone,company,message" button="Send" success="Thanks, we'll be in touch."]
 * Newsletter: [nodebook_form fields="name,email" subscribe="checkbox" subscribe_label="Send me the monthly newsletter"]
 * Signup form: [nodebook_form fields="email" subscribe="yes" button="Subscribe"] (submitting it is the opt-in; the label is shown as the promise)
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Shortcode {

	public static function init() {
		add_shortcode( 'nodebook_form', array( __CLASS__, 'render' ) );
		add_action( 'admin_post_nopriv_nodebook_form', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nodebook_form', array( __CLASS__, 'handle' ) );
	}

	private static function available() {
		return array(
			'name'    => array( __( 'Name', 'nodebook' ), 'text', 'name' ),
			'email'   => array( __( 'Email', 'nodebook' ), 'email', 'email' ),
			'phone'   => array( __( 'Phone', 'nodebook' ), 'tel', 'tel' ),
			'company' => array( __( 'Company', 'nodebook' ), 'text', 'organization' ),
			'message' => array( __( 'Message', 'nodebook' ), 'textarea', 'off' ),
		);
	}

	public static function render( $atts ) {
		$atts   = shortcode_atts(
			array(
				'fields'  => 'name,email,message',
				'button'  => __( 'Send', 'nodebook' ),
				'success' => __( 'Thank you! We received your message.', 'nodebook' ),
				'source'  => '',
				'subscribe'       => '',
				'subscribe_label' => __( 'Yes, send me news and offers by email. I can unsubscribe at any time.', 'nodebook' ),
			),
			$atts,
			'nodebook_form'
		);
		$avail  = self::available();
		$fields = array_intersect( array_map( 'trim', explode( ',', strtolower( $atts['fields'] ) ) ), array_keys( $avail ) );
		if ( ! in_array( 'email', $fields, true ) ) {
			array_unshift( $fields, 'email' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag after redirect.
		$sent = isset( $_GET['nodebook_sent'] ) && '1' === $_GET['nodebook_sent'];
		$uid  = 'nbf-' . wp_rand( 1000, 999999 );

		ob_start();
		?>
		<form class="nodebook-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php if ( $sent ) : ?>
				<p class="nodebook-form__success" role="status"><?php echo esc_html( $atts['success'] ); ?></p>
			<?php endif; ?>
			<input type="hidden" name="action" value="nodebook_form">
			<input type="hidden" name="nb_source" value="<?php echo esc_attr( $atts['source'] ); ?>">
			<input type="hidden" name="nb_back" value="<?php echo esc_url( get_permalink() ? get_permalink() : home_url( '/' ) ); ?>">
			<input type="hidden" name="nb_t" value="<?php echo esc_attr( (string) time() ); ?>">
			<?php wp_nonce_field( 'nodebook_form', 'nb_nonce' ); ?>
			<p style="position:absolute;left:-9999px" aria-hidden="true"><label>Website <input type="text" name="nb_hp" tabindex="-1" autocomplete="off"></label></p>
			<?php foreach ( $fields as $key ) : ?>
				<?php list( $label, $type, $ac ) = $avail[ $key ]; ?>
				<p class="nodebook-form__field">
					<label for="<?php echo esc_attr( $uid . '-' . $key ); ?>"><?php echo esc_html( $label ); ?></label><br>
					<?php if ( 'textarea' === $type ) : ?>
						<textarea id="<?php echo esc_attr( $uid . '-' . $key ); ?>" name="nb[<?php echo esc_attr( $key ); ?>]" rows="5"></textarea>
					<?php else : ?>
						<input id="<?php echo esc_attr( $uid . '-' . $key ); ?>" type="<?php echo esc_attr( $type ); ?>" name="nb[<?php echo esc_attr( $key ); ?>]" autocomplete="<?php echo esc_attr( $ac ); ?>" <?php echo 'email' === $key ? 'required' : ''; ?>>
					<?php endif; ?>
				</p>
			<?php endforeach; ?>
			<?php if ( 'checkbox' === $atts['subscribe'] ) : ?>
				<p class="nodebook-form__field nodebook-form__consent"><label><input type="checkbox" name="nb_subscribe" value="1"> <?php echo esc_html( $atts['subscribe_label'] ); ?></label></p>
			<?php elseif ( 'yes' === $atts['subscribe'] ) : ?>
				<input type="hidden" name="nb_subscribe" value="signup">
			<?php endif; ?>
			<?php if ( '' !== $atts['subscribe'] ) : ?>
				<input type="hidden" name="nb_consent_text" value="<?php echo esc_attr( $atts['subscribe_label'] ); ?>">
				<input type="hidden" name="nb_consent_sig" value="<?php echo esc_attr( wp_hash( 'nodebook_consent|' . $atts['subscribe_label'] ) ); ?>">
			<?php endif; ?>
			<p><button type="submit"><?php echo esc_html( $atts['button'] ); ?></button></p>
			<?php if ( 'yes' === $atts['subscribe'] ) : ?>
				<p class="nodebook-form__note"><small><?php echo esc_html( $atts['subscribe_label'] ); ?></small></p>
			<?php endif; ?>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	public static function handle() {
		$back = isset( $_POST['nb_back'] ) ? esc_url_raw( wp_unslash( $_POST['nb_back'] ) ) : home_url( '/' );
		$back = wp_validate_redirect( $back, home_url( '/' ) );

		if ( ! isset( $_POST['nb_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nb_nonce'] ) ), 'nodebook_form' ) ) {
			wp_safe_redirect( $back );
			exit;
		}
		// Spam traps: honeypot filled, or submitted faster than a human could.
		$started = isset( $_POST['nb_t'] ) ? absint( $_POST['nb_t'] ) : 0;
		if ( ! empty( $_POST['nb_hp'] ) || ( $started && time() - $started < 3 ) ) {
			wp_safe_redirect( add_query_arg( 'nodebook_sent', '1', $back ) );
			exit;
		}

		$in     = isset( $_POST['nb'] ) && is_array( $_POST['nb'] ) ? map_deep( wp_unslash( $_POST['nb'] ), 'sanitize_textarea_field' ) : array();
		$fields = array();
		foreach ( self::available() as $key => $def ) {
			if ( isset( $in[ $key ] ) ) {
				$fields[] = array(
					'label' => $def[0],
					'key'   => $key,
					'type'  => 'message' === $key ? 'textarea' : ( 'name' === $key ? 'name' : $def[1] ),
					'value' => $in[ $key ],
				);
			}
		}
		$source = isset( $_POST['nb_source'] ) && '' !== $_POST['nb_source'] ? sanitize_text_field( wp_unslash( $_POST['nb_source'] ) ) : __( 'Nodebook form', 'nodebook' );
		// Consent from the form's own checkbox. The wording is signed, so the proof shows what the page really said.
		$context = array();
		$opt     = isset( $_POST['nb_subscribe'] ) ? sanitize_key( wp_unslash( $_POST['nb_subscribe'] ) ) : '';
		$text    = isset( $_POST['nb_consent_text'] ) ? sanitize_text_field( wp_unslash( $_POST['nb_consent_text'] ) ) : '';
		$sig     = isset( $_POST['nb_consent_sig'] ) ? sanitize_text_field( wp_unslash( $_POST['nb_consent_sig'] ) ) : '';
		if ( in_array( $opt, array( '1', 'signup' ), true ) && '' !== $text && hash_equals( wp_hash( 'nodebook_consent|' . $text ), $sig ) ) {
			$context = array(
				'email_consent' => true,
				'consent_text'  => $text,
				'url'           => $back,
			);
		}
		if ( Nodebook_Forms::enabled( 'nodebook' ) ) {
			Nodebook_Capture::from_fields( $fields, $source, get_the_title( url_to_postid( $back ) ), url_to_postid( $back ), $context );
		}
		wp_safe_redirect( add_query_arg( 'nodebook_sent', '1', $back ) );
		exit;
	}
}
