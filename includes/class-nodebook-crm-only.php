<?php
/**
 * CRM-only mode: for a site that exists just to run Nodebook, such as crm.yourbusiness.com. Visitors see a
 * sign-in page and nothing else; search engines are kept out; signing in opens Today.
 *
 * What keeps working: the phone app's private address, form and webhook endpoints, Nodebook's REST routes,
 * WordPress cron, wp-admin and the sign-in page itself. Everything else on the front of the site goes to the
 * sign-in page. Off by default; Settings → Your business → CRM only.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_Crm_Only {

	public static function init() {
		if ( ! self::on() ) {
			return;
		}
		add_action( 'template_redirect', array( __CLASS__, 'gate' ), 1 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 99 );
		add_filter( 'wp_robots', array( __CLASS__, 'wp_robots' ), 99 );
		add_filter( 'wp_sitemaps_enabled', '__return_false' );
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'xmlrpc_methods', '__return_empty_array' );
		add_filter( 'rest_endpoints', array( __CLASS__, 'rest_endpoints' ) );
		add_action( 'login_init', array( __CLASS__, 'login_headers' ) );
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'login_style' ) );
		add_filter( 'login_headerurl', array( __CLASS__, 'login_url' ) );
		add_filter( 'login_headertext', array( __CLASS__, 'login_text' ) );
		add_filter( 'login_message', array( __CLASS__, 'login_message' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 20, 3 );
		add_filter( 'login_display_language_dropdown', '__return_false' );
	}

	/** Whether this site is just the CRM. */
	public static function on() {
		/**
		 * Whether Nodebook takes over the front of the site (CRM-only mode).
		 *
		 * @param bool $on The setting.
		 */
		return (bool) apply_filters( 'nodebook_crm_only', (bool) Nodebook_Settings::get( 'crm_only' ) );
	}

	/** Every front-end request goes to the sign-in page, or to Nodebook for people already signed in. */
	public static function gate() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( class_exists( 'Nodebook_App' ) && '' !== (string) get_query_var( Nodebook_App::VAR ) ) {
			return;
		}
		if ( is_robots() || ( function_exists( 'is_favicon' ) && is_favicon() ) ) {
			return;
		}
		/**
		 * Let a front-end request through in CRM-only mode (for example a page another plugin must serve).
		 *
		 * @param bool $allow Default false.
		 */
		if ( apply_filters( 'nodebook_crm_only_allow', false ) ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( is_user_logged_in() ) {
			if ( current_user_can( Nodebook_Admin::cap() ) ) {
				wp_safe_redirect( Nodebook_Admin::url( 'nodebook-today' ) );
				exit;
			}
			// Signed in without access: say so plainly. (No redirect: shops send customers away from wp-admin,
			// which would loop back here.)
			wp_die(
				'<p>' . esc_html__( 'You are signed in, but this site is only for the team using it.', 'nodebook' ) . '</p><p><a href="' . esc_url( wp_logout_url( wp_login_url() ) ) . '">' . esc_html__( 'Sign out', 'nodebook' ) . '</a></p>',
				esc_html( get_bloginfo( 'name' ) ),
				array( 'response' => 403 )
			);
		}
		wp_safe_redirect( wp_login_url() );
		exit;
	}

	/** Search engines: stay out of everything. */
	public static function robots_txt() {
		return "User-agent: *\nDisallow: /\n";
	}

	public static function wp_robots( $robots ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
		unset( $robots['max-image-preview'] );
		return $robots;
	}

	/** Without signing in, WordPress's user list is not shown (it would list the team's names). */
	public static function rest_endpoints( $endpoints ) {
		if ( is_user_logged_in() ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	public static function login_headers() {
		header( 'X-Robots-Tag: noindex, nofollow' );
	}

	public static function login_url() {
		return wp_login_url();
	}

	public static function login_text() {
		return get_bloginfo( 'name' );
	}

	/** "Sign in to Your Business" above the form; WordPress's own messages (wrong password, logged out) stay. */
	public static function login_message( $message ) {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen of wp-login.php, display only.
		if ( 'login' !== $action ) {
			return $message;
		}
		return '<p class="nb-login-title">' . esc_html(
			/* translators: %s: site name */
			sprintf( __( 'Sign in to %s', 'nodebook' ), get_bloginfo( 'name' ) )
		) . '</p>' . $message;
	}

	/**
	 * People who use Nodebook land on Today, unless they were on their way somewhere else.
	 *
	 * @param string           $to        Where WordPress would send them.
	 * @param string           $requested What the sign-in link asked for.
	 * @param WP_User|WP_Error $user      Who signed in.
	 */
	public static function login_redirect( $to, $requested, $user ) {
		if ( ! $user instanceof WP_User || ! $user->has_cap( Nodebook_Admin::cap() ) ) {
			return $to;
		}
		$requested = (string) $requested;
		if ( '' === $requested || admin_url() === $requested || admin_url( '/' ) === $requested || home_url( '/' ) === $requested || home_url() === $requested ) {
			return Nodebook_Admin::url( 'nodebook-today' );
		}
		return $to;
	}

	/** The sign-in page in Nodebook's look. */
	public static function login_style() {
		$css = 'body.login{background:#f2f2f7;font-family:-apple-system,BlinkMacSystemFont,"SF Pro Text","Segoe UI",Inter,Roboto,"Helvetica Neue",Arial,sans-serif;color:#1c1c1e;-webkit-font-smoothing:antialiased}'
			. '#login{width:360px;max-width:calc(100% - 32px);padding:12vh 0 0}'
			. '.login h1 a{background:#1c1c1e;width:64px;height:64px;border-radius:16px;margin:0 auto 18px;display:flex;align-items:center;justify-content:center;text-indent:0;overflow:hidden;font-size:0;box-shadow:0 8px 24px rgba(0,0,0,.18)}'
			. '.login h1 a::after{content:"N";color:#fff;font-size:30px;font-weight:800;line-height:1}'
			. '.nb-login-title{margin:0 0 18px;text-align:center;font-size:24px;font-weight:700;letter-spacing:-.02em;color:#1c1c1e}'
			. '.login form{margin-top:0;padding:24px;border:0;border-radius:20px;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.04),0 10px 30px rgba(0,0,0,.06)}'
			. '.login label{font-size:13px;font-weight:600;color:#1c1c1e}'
			. '.login form .input,.login input[type=text],.login input[type=password],.login input[type=email]{min-height:44px;margin:4px 0 16px;padding:0 12px;border:1px solid #d1d1d6;border-radius:10px;font-size:16px;box-shadow:none;background:#fff}'
			. '.login form .input:focus,.login input:focus{border-color:#0071e3;box-shadow:0 0 0 3px rgba(0,113,227,.22);outline:0}'
			. '.login .button.wp-hide-pw{min-height:44px;color:#6e6e73}'
			. '.login .button-primary,.wp-core-ui .button-primary{float:none;display:block;width:100%;min-height:44px;margin-top:16px;border:0;border-radius:999px;background:#0071e3;color:#fff;font-size:15px;font-weight:600;text-shadow:none;box-shadow:none}'
			. '.login .button-primary:hover,.login .button-primary:focus{background:#0062c4}'
			. '.login .forgetmenot{float:none;margin:0}.login .forgetmenot label{font-weight:500}'
			. '.login input[type=checkbox]{border-radius:6px}'
			. '.login #nav{text-align:center;margin:18px 0 0;padding:0}.login #nav a{color:#0071e3;text-decoration:none;font-size:14px}'
			. '.login #backtoblog,.login .privacy-policy-page-link{display:none}'
			. '.login .message,.login .notice,.login #login_error{border:0;border-radius:14px;box-shadow:0 1px 2px rgba(0,0,0,.04),0 6px 20px rgba(0,0,0,.045);margin-bottom:16px}'
			. '.login #login_error{background:#ffe5e7;color:#b4232f}.login .message,.login .notice-info,.login .success{background:#e8f0fe;color:#0058b0}'
			. '.login a:focus{box-shadow:0 0 0 3px rgba(0,113,227,.22)}';
		wp_add_inline_style( 'login', $css );
	}
}
