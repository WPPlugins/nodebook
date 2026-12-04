<?php
/**
 * Nodebook as an app on your computer: Chrome and Edge offer "Install Nodebook", Safari "Add to Dock". It opens
 * in its own window with the Nodebook icon, without WordPress around it, and shows Today's count on the icon.
 * Nothing to download or update: it is your own site.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

class Nodebook_Desktop {

	public static function init() {
		add_action( 'admin_head', array( __CLASS__, 'head' ) );
		add_action( 'wp_ajax_nodebook_manifest', array( __CLASS__, 'manifest' ) );
		add_action( 'wp_ajax_nopriv_nodebook_manifest', array( __CLASS__, 'manifest' ) );
	}

	public static function manifest_url() {
		return add_query_arg( 'action', 'nodebook_manifest', admin_url( 'admin-ajax.php' ) );
	}

	/** Manifest and icons on Nodebook screens. */
	public static function head() {
		if ( ! Nodebook_Admin::is_screen() ) {
			return;
		}
		echo '<link rel="manifest" href="' . esc_url( self::manifest_url() ) . '">';
		echo '<meta name="theme-color" content="#f2f2f7"><meta name="application-name" content="' . esc_attr( Nodebook_Admin::brand_name() ) . '"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="' . esc_attr( Nodebook_Admin::brand_name() ) . '">';
		echo '<link rel="apple-touch-icon" href="' . esc_url( NODEBOOK_URL . 'assets/img/app-180.png' ) . '">';
	}

	/** The web app manifest (public: browsers fetch it without cookies; it holds nothing private). */
	public static function manifest() {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$m    = array(
			'id'               => admin_url( 'admin.php?page=nodebook-today' ),
			/* translators: 1: product name, 2: site name */
			'name'             => sprintf( __( '%1$s · %2$s', 'nodebook' ), Nodebook_Admin::brand_name(), $site ),
			'short_name'       => Nodebook_Admin::brand_name(),
			'description'      => __( 'Your contacts, deals and follow-ups.', 'nodebook' ),
			'start_url'        => admin_url( 'admin.php?page=nodebook-today&nb_app=1' ),
			'scope'            => admin_url(),
			'display'          => 'standalone',
			'background_color' => '#f2f2f7',
			'theme_color'      => '#f2f2f7',
			'icons'            => array(
				array( 'src' => NODEBOOK_URL . 'assets/img/app-192.png', 'sizes' => '192x192', 'type' => 'image/png' ),
				array( 'src' => NODEBOOK_URL . 'assets/img/app-512.png', 'sizes' => '512x512', 'type' => 'image/png' ),
				array( 'src' => NODEBOOK_URL . 'assets/img/app-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable' ),
			),
			'shortcuts'        => array(
				array( 'name' => __( 'Today', 'nodebook' ), 'url' => admin_url( 'admin.php?page=nodebook-today' ) ),
				array( 'name' => __( 'Contacts', 'nodebook' ), 'url' => admin_url( 'admin.php?page=nodebook' ) ),
				array( 'name' => __( 'Add contact', 'nodebook' ), 'url' => admin_url( 'admin.php?page=nodebook&action=new' ) ),
			),
		);
		if ( Nodebook_Deals::on() ) {
			$m['shortcuts'][] = array( 'name' => __( 'Deals', 'nodebook' ), 'url' => admin_url( 'admin.php?page=nodebook-deals' ) );
		}
		/**
		 * The desktop app's manifest (name, colours, icons).
		 *
		 * @param array $m Manifest.
		 */
		$m = (array) apply_filters( 'nodebook_desktop_manifest', $m );
		nocache_headers();
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode( $m );
		exit;
	}

	/** Settings → Node: "Nodebook on your computer". */
	public static function row() {
		echo '<div class="nb-desktop" data-nb-desktop><p>' . esc_html__( 'Open Nodebook in its own window, with its icon in your Dock or taskbar and Today\'s count on it. No download: it is your own site, always up to date.', 'nodebook' ) . '</p>';
		echo '<p data-nb-desktop-ready hidden><button type="button" class="button button-primary" data-nb-install>' . esc_html__( 'Install on this computer', 'nodebook' ) . '</button></p>';
		echo '<p class="nb-desktop__done" data-nb-desktop-done hidden>✓ ' . esc_html__( 'Installed on this computer.', 'nodebook' ) . '</p>';
		echo '<ul class="nb-desktop__how" data-nb-desktop-how><li><strong>Chrome / Edge</strong> ' . esc_html__( 'Click the install icon at the right of the address bar, or ⋮ → Cast, save and share → Install page as app.', 'nodebook' ) . '</li><li><strong>Safari (Mac)</strong> ' . esc_html__( 'File → Add to Dock.', 'nodebook' ) . '</li><li><strong>Firefox</strong> ' . esc_html__( 'Not supported yet; use Chrome, Edge or Safari for the app.', 'nodebook' ) . '</li></ul>';
		if ( ! is_ssl() && false === strpos( (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'localhost' ) && '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			echo '<p class="description">' . esc_html__( 'Your site needs https for browsers to offer this.', 'nodebook' ) . '</p>';
		}
		echo '</div>';
	}
}
