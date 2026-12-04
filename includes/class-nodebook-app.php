<?php
/**
 * Node on your phone: a small installable web app (PWA) for the owner, at a private, random address per site (only reachable through the QR code).
 *
 * Today's focus, people waiting, tasks, deals to close, search and contact cards with one-tap call,
 * WhatsApp and email. Add to the home screen from Safari or Chrome.
 *
 * Signing in: the owner connects a phone with a 6-digit code from Settings → Node (no password on the
 * phone, works with two-factor plugins, and with home-screen apps that do not share Safari's cookies).
 * The phone gets its own key, valid only for this app and for the owner, revocable per phone.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

final class Nodebook_App {

	const VAR     = 'nodebook_app';
	const COOKIE  = 'nodebook_app';
	const DEVICES = 'nodebook_app_devices'; // Owner's user meta: selector => [ hash, name, created, seen ].
	const RULES   = 'nodebook_app_rules';
	const CODE_TTL = 600;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 0 );
	}

	/* ------------------------------------------------------------------ *
	 * Address
	 * ------------------------------------------------------------------ */

	/**
	 * A private address per site, like "node-k7p2xq": never linked or announced. Phones get there through the
	 * QR code in Settings; anyone else gets "page not found".
	 */
	public static function path() {
		static $path = null;
		if ( null === $path ) {
			$slug = (string) get_option( 'nodebook_app_slug' );
			if ( ! preg_match( '/^node-[a-z0-9]{6,12}$/', $slug ) ) {
				$chars = 'abcdefghjkmnpqrstuvwxyz23456789';
				$slug  = 'node-';
				for ( $i = 0; $i < 8; $i++ ) {
					$slug .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
				}
				// add_option() only writes when nobody else did first, so two requests can never end up with two addresses.
				add_option( 'nodebook_app_slug', $slug, '', true );
				wp_cache_delete( 'nodebook_app_slug', 'options' );
				wp_cache_delete( 'alloptions', 'options' );
				$saved = (string) get_option( 'nodebook_app_slug' );
				$slug  = preg_match( '/^node-[a-z0-9]{6,12}$/', $saved ) ? $saved : $slug;
			}
			$path = trim( sanitize_title( (string) apply_filters( 'nodebook_app_path', $slug ) ), '/' );
			$path = '' === $path ? $slug : $path;
		}
		return $path;
	}

	public static function pretty() {
		return '' !== (string) get_option( 'permalink_structure' );
	}

	/** The app's address, or one of its files (manifest.json, sw.js). */
	public static function url( $what = '', array $args = array() ) {
		if ( self::pretty() ) {
			$url = home_url( '/' . self::path() . '/' . $what );
		} else {
			$url = add_query_arg( self::VAR, '' === $what ? 'home' : str_replace( array( '.json', '.js' ), '', $what ), home_url( '/' ) );
		}
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	public static function query_vars( $vars ) {
		$vars[] = self::VAR;
		return $vars;
	}

	public static function rules() {
		$p = preg_quote( self::path(), '#' );
		add_rewrite_rule( '^' . $p . '/?$', 'index.php?' . self::VAR . '=home', 'top' );
		add_rewrite_rule( '^' . $p . '/manifest\.json$', 'index.php?' . self::VAR . '=manifest', 'top' );
		add_rewrite_rule( '^' . $p . '/sw\.js$', 'index.php?' . self::VAR . '=sw', 'top' );
		if ( 'node' !== self::path() ) {
			// Phones connected before 1.23 still open /node/: they are moved to the private address (strangers get a 404).
			add_rewrite_rule( '^node/?$', 'index.php?' . self::VAR . '=legacy', 'top' );
		}
		$sig = self::path() . '|' . NODEBOOK_VERSION . '|2';
		if ( get_option( self::RULES ) !== $sig ) {
			update_option( self::RULES, $sig, true );
			flush_rewrite_rules( false );
		}
	}

	/* ------------------------------------------------------------------ *
	 * Phones
	 * ------------------------------------------------------------------ */

	public static function devices( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : Nodebook_Node::owner();
		$d       = get_user_meta( $user_id, self::DEVICES, true );
		return is_array( $d ) ? $d : array();
	}

	private static function hash( $secret ) {
		return hash_hmac( 'sha256', (string) $secret, wp_salt( 'auth' ) );
	}

	/**
	 * A 6-digit code to connect a phone, valid 10 minutes. Owner only.
	 *
	 * @return array|WP_Error code, expires (unix), url
	 */
	public static function create_code( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! $user_id || Nodebook_Node::owner() !== $user_id ) {
			return new WP_Error( 'nodebook_not_owner', __( 'Only the person Node works for can connect a phone.', 'nodebook' ) );
		}
		$old = get_user_meta( $user_id, 'nodebook_app_code', true );
		if ( is_array( $old ) && ! empty( $old['h'] ) ) {
			delete_transient( 'nodebook_app_pair_' . $old['h'] );
		}
		$code = (string) wp_rand( 100000, 999999 );
		$h    = substr( self::hash( 'pair' . $code ), 0, 40 );
		set_transient( 'nodebook_app_pair_' . $h, $user_id, self::CODE_TTL );
		update_user_meta(
			$user_id,
			'nodebook_app_code',
			array(
				'h' => $h,
				'e' => time() + self::CODE_TTL,
			)
		);
		return array(
			'code'    => $code,
			'expires' => time() + self::CODE_TTL,
			'url'     => self::url( '', array( 'pair' => $code ) ),
		);
	}

	/** Too many wrong codes from this address in 15 minutes? */
	private static function throttled( $count = false ) {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'nodebook_app_try_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $count ) {
			set_transient( $key, $n + 1, 15 * MINUTE_IN_SECONDS );
		}
		return $n >= 8;
	}

	/** "iPhone", "Android", … from the browser's user agent. */
	public static function device_name( $ua ) {
		foreach ( array(
			'iPhone'  => 'iPhone',
			'iPad'    => 'iPad',
			'Android' => 'Android',
			'Mac OS'  => 'Mac',
			'Windows' => 'Windows',
		) as $needle => $name ) {
			if ( false !== stripos( (string) $ua, $needle ) ) {
				return $name;
			}
		}
		return __( 'Phone', 'nodebook' );
	}

	/**
	 * Swap a code for a phone key.
	 *
	 * @return string|WP_Error "selector.secret" to keep in the cookie
	 */
	public static function pair( $code, $ua = '' ) {
		if ( self::throttled() ) {
			return new WP_Error( 'nodebook_slow_down', __( 'Too many tries. Wait a few minutes and get a new code.', 'nodebook' ) );
		}
		$code = preg_replace( '/\D/', '', (string) $code );
		$h    = substr( self::hash( 'pair' . $code ), 0, 40 );
		$uid  = 6 === strlen( $code ) ? (int) get_transient( 'nodebook_app_pair_' . $h ) : 0;
		if ( ! $uid || Nodebook_Node::owner() !== $uid ) {
			self::throttled( true );
			return new WP_Error( 'nodebook_bad_code', __( 'That code did not work. Codes last 10 minutes: get a new one under Settings → Node.', 'nodebook' ) );
		}
		delete_transient( 'nodebook_app_pair_' . $h );
		delete_user_meta( $uid, 'nodebook_app_code' );
		$selector = bin2hex( random_bytes( 6 ) );
		$secret   = bin2hex( random_bytes( 20 ) );
		$devices  = self::devices( $uid );
		$devices[ $selector ] = array(
			'hash'    => self::hash( $secret ),
			'name'    => self::device_name( $ua ),
			'created' => time(),
			'seen'    => time(),
		);
		update_user_meta( $uid, self::DEVICES, array_slice( $devices, -10, null, true ) );
		return $selector . '.' . $secret;
	}

	/** The owner's user ID if this key is valid, else 0. */
	public static function check( $key ) {
		$parts = explode( '.', (string) $key );
		if ( 2 !== count( $parts ) || ! ctype_xdigit( $parts[0] ) || ! ctype_xdigit( $parts[1] ) ) {
			return 0;
		}
		$owner   = Nodebook_Node::owner();
		$devices = self::devices( $owner );
		if ( ! $owner || empty( $devices[ $parts[0] ] ) || ! hash_equals( $devices[ $parts[0] ]['hash'], self::hash( $parts[1] ) ) || ! user_can( $owner, 'manage_options' ) ) {
			return 0;
		}
		if ( $devices[ $parts[0] ]['seen'] < time() - HOUR_IN_SECONDS ) {
			$devices[ $parts[0] ]['seen'] = time();
			update_user_meta( $owner, self::DEVICES, $devices );
		}
		return $owner;
	}

	public static function forget( $selector, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : Nodebook_Node::owner();
		$devices = self::devices( $user_id );
		unset( $devices[ (string) $selector ] );
		update_user_meta( $user_id, self::DEVICES, $devices );
	}

	private static function cookie_key() {
		return isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
	}

	private static function set_cookie( $value, $expires ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expires,
				'path'     => self::pretty() ? wp_parse_url( self::url(), PHP_URL_PATH ) : COOKIEPATH,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/** A form token bound to this phone and action. */
	private static function token( $action ) {
		$sel = explode( '.', self::cookie_key() )[0];
		return substr( hash_hmac( 'sha256', $action . '|' . $sel, wp_salt( 'nonce' ) ), 0, 20 );
	}

	/**
	 * The hidden fields an app form needs (action, this phone's token, where to go back to), for add-ons
	 * that build their own forms. Post them to Nodebook_App::url().
	 */
	public static function form_fields( $do, $back = '' ) {
		return '<input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="t" value="' . esc_attr( self::token( $do ) ) . '"><input type="hidden" name="back" value="' . esc_attr( '' !== $back ? $back : self::here() ) . '">';
	}

	/* ------------------------------------------------------------------ *
	 * Requests
	 * ------------------------------------------------------------------ */

	public static function route() {
		$what = (string) get_query_var( self::VAR );
		if ( '' === $what ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- shared constant cache plugins read.
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: same-origin' );
		self::no_cache();
		if ( 'legacy' === $what ) {
			$key = self::cookie_key();
			if ( '' !== $key && self::check( $key ) ) {
				self::set_cookie( $key, time() + YEAR_IN_SECONDS );
				wp_safe_redirect( self::url() );
				exit;
			}
			self::not_found();
			return;
		}
		if ( 'manifest' === $what ) {
			self::manifest();
		} elseif ( 'sw' === $what ) {
			self::service_worker();
		} elseif ( ! Nodebook_Node::on() && 'off' === Nodebook_Node::personality() ) {
			self::page( __( 'Node is off', 'nodebook' ), '<p class="na-empty">' . esc_html__( 'Node is switched off in Settings → Node.', 'nodebook' ) . '</p>', '', false );
		} else {
			self::app();
			if ( self::$hidden ) {
				return; // WordPress goes on and shows the theme's 404 page.
			}
		}
		exit;
	}

	/** Tell page caches (LiteSpeed, WP Rocket, Cloudflare and others) to keep their hands off the app. */
	private static function no_cache() {
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'CDN-Cache-Control: no-store' );
		do_action( 'litespeed_control_set_nocache', 'nodebook app' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
	}

	private static function manifest() {
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		$scope = self::pretty() ? wp_parse_url( self::url(), PHP_URL_PATH ) : (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$data  = array(
			'name'             => self::name() . ' · ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'short_name'       => self::name(),
			'description'      => __( 'Your little assistant for this site: who to call, what to do, and what is coming in.', 'nodebook' ),
			'id'               => self::url(),
			'start_url'        => self::url( '', array( 'app' => 1 ) ),
			'scope'            => '' !== $scope ? $scope : '/',
			'display'          => 'standalone',
			'orientation'      => 'portrait',
			'background_color' => '#f7f7f8',
			'theme_color'      => '#f7f7f8',
			'icons'            => array(
				array(
					'src'   => NODEBOOK_URL . 'assets/img/app-192.png',
					'sizes' => '192x192',
					'type'  => 'image/png',
				),
				array(
					'src'   => NODEBOOK_URL . 'assets/img/app-512.png',
					'sizes' => '512x512',
					'type'  => 'image/png',
				),
				array(
					'src'     => NODEBOOK_URL . 'assets/img/app-maskable.png',
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'maskable',
				),
			),
		);
		/**
		 * The phone app's manifest (name, colours, icons).
		 *
		 * @param array $data Manifest.
		 */
		$data = (array) apply_filters( 'nodebook_app_manifest', $data );
		echo wp_json_encode( $data );
	}

	/** The phone app's name ("Node", or a white-label name). */
	public static function name() {
		$n = trim( wp_strip_all_tags( (string) apply_filters( 'nodebook_app_name', 'Node' ) ) );
		return '' !== $n ? mb_substr( $n, 0, 30 ) : 'Node';
	}

	/** Offline: the last screens you opened stay readable; everything else goes to the network first. */
	private static function service_worker() {
		header( 'Content-Type: application/javascript; charset=utf-8' );
		$cache = 'nodebook-app-' . NODEBOOK_VERSION;
		$shell = array( self::url(), nodebook_asset( 'css/app.css' ) . '?ver=' . NODEBOOK_VERSION, nodebook_asset( 'js/app.js' ) . '?ver=' . NODEBOOK_VERSION, NODEBOOK_URL . 'assets/img/app-192.png' );
		echo 'const CACHE = ' . wp_json_encode( $cache ) . ";\nconst SHELL = " . wp_json_encode( $shell ) . ";\n";
		echo <<<'JS'
self.addEventListener('install', function (e) {
	e.waitUntil(caches.open(CACHE).then(function (c) { return c.addAll(SHELL); }).catch(function () {}).then(function () { return self.skipWaiting(); }));
});
self.addEventListener('activate', function (e) {
	e.waitUntil(caches.keys().then(function (keys) {
		return Promise.all(keys.filter(function (k) { return k.indexOf('nodebook-app-') === 0 && k !== CACHE; }).map(function (k) { return caches.delete(k); }));
	}).then(function () { return self.clients.claim(); }));
});
self.addEventListener('fetch', function (e) {
	var req = e.request;
	if (req.method !== 'GET') { return; }
	var url = new URL(req.url);
	if (url.origin !== self.location.origin) { return; }
	if (req.mode === 'navigate') {
		e.respondWith(fetch(req).then(function (res) {
			if (res.ok) { var copy = res.clone(); caches.open(CACHE).then(function (c) { c.put(req, copy); }); }
			return res;
		}).catch(function () {
			return caches.match(req).then(function (hit) { return hit || caches.match(SHELL[0]); });
		}));
		return;
	}
	if (SHELL.indexOf(req.url) !== -1) {
		e.respondWith(caches.match(req).then(function (hit) { return hit || fetch(req); }));
	}
});
self.addEventListener('message', function (e) {
	if (e.data === 'forget') { caches.keys().then(function (keys) { keys.forEach(function (k) { if (k.indexOf('nodebook-app-') === 0) { caches.delete(k); } }); }); }
});
JS;
	}

	/** Pair, act, or show a screen. */
	private static function app() {
		// phpcs:disable WordPress.Security.NonceVerification -- the phone's own form token (token()) is checked for every action; pairing is protected by a one-time code and throttling.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'POST' === $method && isset( $_POST['pair'] ) ) {
			$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			$key = self::pair( sanitize_text_field( wp_unslash( $_POST['pair'] ) ), $ua );
			if ( is_wp_error( $key ) ) {
				self::pair_screen( $key->get_error_message() );
				return;
			}
			self::set_cookie( $key, time() + YEAR_IN_SECONDS );
			wp_safe_redirect( self::url( '', array( 'hello' => 1 ) ) );
			return;
		}
		$owner = self::check( self::cookie_key() );
		if ( ! $owner ) {
			// Only phones that arrive with a code (the QR link), a phone that was connected before, or the
			// installed app itself see the code screen. Everyone else: page not found.
			$invited = isset( $_GET['pair'] ) || isset( $_GET['app'] ) || isset( $_GET['bye'] ) || '' !== self::cookie_key();
			if ( ! $invited ) {
				self::not_found();
				return;
			}
			self::pair_screen();
			return;
		}
		wp_set_current_user( $owner );
		if ( 'POST' === $method ) {
			$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$t  = isset( $_POST['t'] ) ? sanitize_text_field( wp_unslash( $_POST['t'] ) ) : '';
			if ( '' === $do || ! hash_equals( self::token( $do ), $t ) ) {
				wp_safe_redirect( self::url( '', array( 'msg' => 'expired' ) ) );
				return;
			}
			self::act( $do, $owner );
			return;
		}
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'today';
		if ( 'contact' === $view ) {
			self::contact_screen( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 );
		} elseif ( 'search' === $view ) {
			self::search_screen( isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '' );
		} elseif ( 'more' === $view ) {
			self::more_screen();
		} elseif ( 'email' === $view ) {
			self::email_screen( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0, isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '' );
		} elseif ( has_action( 'nodebook_app_view_' . $view ) ) {
			/** A screen from an add-on (it prints a page with Nodebook_App::page()). */
			do_action( 'nodebook_app_view_' . $view );
		} else {
			self::today_screen();
		}
		// phpcs:enable
	}

	/** Set when this request should look like any missing page. */
	private static $hidden = false;

	/** The site's own 404 (classic or block theme), as if nothing lived here. */
	private static function not_found() {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		self::$hidden = true;
	}

	/** Handle a button from the app, then go back (post/redirect/get). */
	private static function act( $do, $owner ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by the caller (token()).
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : self::url();
		$back = wp_validate_redirect( $back, self::url() );
		$msg  = 'saved';
		switch ( $do ) {
			case 'later':
				Nodebook_Node::dismiss( isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '', $owner );
				$msg = 'later';
				break;
			case 'task':
				$task = Nodebook_Tasks::get( $id );
				if ( $task && ( ! $task['contact_id'] || Nodebook_Team::can_see( (int) $task['contact_id'] ) ) ) {
					Nodebook_Tasks::complete( $id, '', $owner );
				}
				$msg = 'task';
				break;
			case 'followed':
				if ( Nodebook_Team::can_see( $id ) ) {
					Nodebook_Followup::mark_done( $id, $owner );
				}
				$msg = 'followed';
				break;
			case 'note':
				$text    = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
				$channel = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : 'note';
				if ( $id && Nodebook_Team::can_see( $id ) && Nodebook_Contacts::get( $id ) ) {
					if ( isset( Nodebook_Followup::channels()[ $channel ] ) ) {
						Nodebook_Followup::log_touch( $id, $channel, $text, $owner );
					} elseif ( '' !== trim( $text ) ) {
						Nodebook_Activities::add(
							$id,
							'note',
							wp_trim_words( $text, 12, '…' ),
							array(
								'user_id' => $owner,
								'data'    => array( 'text' => $text ),
							)
						);
					}
					// The next step becomes a task, like on the computer.
					$title = isset( $_POST['task_title'] ) ? sanitize_text_field( wp_unslash( $_POST['task_title'] ) ) : '';
					$when  = isset( $_POST['remind'] ) ? sanitize_key( wp_unslash( $_POST['remind'] ) ) : '';
					$date  = isset( $_POST['remind_date'] ) ? sanitize_text_field( wp_unslash( $_POST['remind_date'] ) ) : '';
					$due   = '' !== $when ? Nodebook_Tasks::due_from( $when, $date ) : null;
					if ( '' !== trim( $title ) || $due ) {
						$team = Nodebook_Team::users();
						$who  = isset( $_POST['assignee'] ) ? absint( $_POST['assignee'] ) : $owner;
						Nodebook_Tasks::add(
							$id,
							'' !== trim( $title ) ? $title : __( 'Follow up', 'nodebook' ),
							array(
								'due_at'      => $due,
								'assignee_id' => isset( $team[ $who ] ) ? $who : $owner,
								'created_by'  => $owner,
							)
						);
					}
				}
				$msg = 'note';
				break;
			case 'email':
				$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
				$body    = isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '';
				$kind    = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
				if ( ! $id || ! Nodebook_Team::can_see( $id ) ) {
					break;
				}
				$sent = Nodebook_Email::send( $id, $subject, $body, $owner );
				if ( is_wp_error( $sent ) ) {
					set_transient( 'nodebook_app_mailerr_' . $owner, $sent->get_error_message(), 120 );
					$back = self::url(
						'',
						array(
							'view' => 'email',
							'id'   => $id,
							'kind' => $kind,
						)
					);
					$msg  = 'emailfail';
					break;
				}
				if ( 'review' === $kind ) {
					Nodebook_Reviews::mark( $id, 'email', $owner );
				}
				$back = self::contact_url( $id );
				$msg  = 'emailsent';
				break;
			case 'review_wa':
				$c = $id && Nodebook_Team::can_see( $id ) ? Nodebook_Contacts::get( $id ) : null;
				$n = $c ? Nodebook_Phone::international( (string) $c['phone'], (string) ( $c['country'] ?? '' ) ) : '';
				if ( $c && $n && '' !== Nodebook_Reviews::url() ) {
					Nodebook_Reviews::mark( $id, 'whatsapp', $owner );
					Nodebook_Node::flush( $owner );
					list( , $text ) = Nodebook_Reviews::message( $c );
					// Straight on to WhatsApp with the message ready.
					wp_redirect( 'https://wa.me/' . $n . '?text=' . rawurlencode( $text ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- WhatsApp's own address, built here.
					exit;
				}
				break;
			case 'inbox_read':
				update_user_meta( $owner, Nodebook_Mentions::READ, time() );
				$msg = '';
				break;
			case 'forget':
				self::forget( explode( '.', self::cookie_key() )[0], $owner );
				self::set_cookie( '', time() - DAY_IN_SECONDS );
				$back = self::url( '', array( 'bye' => 1 ) );
				$msg  = '';
				break;
			default:
				/**
				 * A button from an add-on in the phone app. Return the message key to show, or '' for none.
				 *
				 * @param string $msg   Default "saved".
				 * @param string $do    The action.
				 * @param int    $id    The id field.
				 * @param int    $owner The person using the app.
				 */
				$msg = (string) apply_filters( 'nodebook_app_act', $msg, $do, $id, $owner );
				break;
		}
		Nodebook_Node::flush( $owner );
		wp_safe_redirect( $msg ? add_query_arg( 'msg', $msg, remove_query_arg( 'msg', $back ) ) : $back );
		exit;
		// phpcs:enable
	}

	/* ------------------------------------------------------------------ *
	 * Screens
	 * ------------------------------------------------------------------ */

	/** A one-button form with the phone's own token (add-ons use it too). */
	public static function form( $do, $fields, $button, $class = 'na-btn' ) {
		$h = '<form method="post" action="' . esc_url( self::url() ) . '" class="na-form"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="t" value="' . esc_attr( self::token( $do ) ) . '"><input type="hidden" name="back" value="' . esc_attr( self::here() ) . '">';
		foreach ( $fields as $k => $v ) {
			$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">';
		}
		return $h . '<button class="' . esc_attr( $class ) . '">' . esc_html( $button ) . '</button></form>';
	}

	private static function here() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return home_url( (string) $uri );
	}

	public static function contact_url( $id ) {
		return self::url(
			'',
			array(
				'view' => 'contact',
				'id'   => (int) $id,
			)
		);
	}

	/** Where a focus item leads inside the app (people, tasks, deals), or its admin screen. */
	private static function item_link( array $item ) {
		if ( ! empty( $item['who'] ) && false === strpos( (string) $item['action'][1], 'page=nodebook-today' ) ) {
			return self::contact_url( $item['who'] );
		}
		$map = array(
			'asked'   => '#na-waiting',
			'late'    => '#na-tasks',
			'tasks'   => '#na-tasks',
			'ordered' => '#na-deals',
			'deals'   => '#na-deals',
			'reorder' => '#na-reorder',
		);
		if ( isset( $map[ $item['kind'] ] ) ) {
			return $map[ $item['kind'] ];
		}
		return $item['action'][1];
	}

	/** A round avatar with the same colour as on the computer. */
	private static function avatar( $name, $seed, $big = false ) {
		$words = preg_split( '/[\s@._-]+/u', trim( (string) $name ), -1, PREG_SPLIT_NO_EMPTY );
		$init  = $words ? mb_substr( $words[0], 0, 1 ) . ( count( $words ) > 1 && false === strpos( (string) $name, '@' ) ? mb_substr( end( $words ), 0, 1 ) : '' ) : '?';
		$tone  = absint( crc32( strtolower( (string) $seed ) ) ) % 8;
		return '<span class="na-av na-tone-' . (int) $tone . ( $big ? ' na-av--big' : '' ) . '" aria-hidden="true">' . esc_html( mb_strtoupper( $init ) ) . '</span>';
	}

	private static function icon( $name, $size = 20 ) {
		return wp_kses( Nodebook_Icons::svg( $name, $size ), Nodebook_Icons::kses() );
	}

	/** The "likely to buy" number next to a name. */
	private static function score_chip( array $c ) {
		if ( ! isset( $c['score'] ) || null === $c['score'] ) {
			return '';
		}
		$s    = (int) $c['score'];
		$tone = $s >= 75 ? 'hot' : ( $s >= 60 ? 'warm' : ( $s >= 40 ? 'mild' : 'cold' ) );
		/* translators: %s: score */
		return ' <span class="na-score na-score--' . esc_attr( $tone ) . '" title="' . esc_attr( sprintf( __( 'Likely to buy: %s out of 100', 'nodebook' ), $s ) ) . '">' . esc_html( (string) $s ) . '</span>';
	}

	/** "Best: weekday evenings" under a name, when there is a clear pattern. */
	private static function best_line( $id ) {
		$best = Nodebook_Insights::best_time( (int) $id );
		if ( ! $best ) {
			return '';
		}
		return '<small class="na-best' . ( $best['now'] ? ' is-now' : '' ) . '">' . esc_html( $best['now'] ? __( 'Good moment to reach them now', 'nodebook' ) : $best['text'] ) . '</small>';
	}

	/** On a contact: likely to buy (with why), best time, buying rhythm. */
	private static function insights_html( array $c ) {
		$h = '';
		$x = Nodebook_Insights::explain( $c );
		if ( null !== $x['score'] ) {
			$h .= '<details class="na-insight"><summary><span>' . esc_html__( 'Likely to buy', 'nodebook' ) . '</span><b>' . self::score_chip( $c ) . ' ' . esc_html( $x['label'] ) . '</b></summary>';
			if ( $x['reasons'] ) {
				$h .= '<ul>';
				foreach ( $x['reasons'] as $r ) {
					$h .= '<li>' . esc_html( $r ) . '</li>';
				}
				$h .= '</ul>';
			}
			$h .= '<p>' . esc_html( $x['learned'] ? __( 'Compared with the people who bought from you before.', 'nodebook' ) : __( 'Based on how small businesses usually sell. It learns from your own customers as sales come in.', 'nodebook' ) ) . '</p></details>';
		}
		$best = Nodebook_Insights::best_time( (int) $c['id'] );
		if ( $best ) {
			$h .= '<div class="na-insight"><span>' . esc_html__( 'Best time to reach', 'nodebook' ) . '</span><b>' . esc_html( $best['text'] ) . ( $best['now'] ? ' · ' . esc_html__( 'now', 'nodebook' ) : '' ) . '</b></div>';
		}
		$rhythm = Nodebook_Insights::reorder_of( (int) $c['id'] );
		if ( $rhythm ) {
			$h .= '<div class="na-insight"><span>' . esc_html__( 'Due to reorder', 'nodebook' ) . '</span><b>' . esc_html(
				sprintf(
					/* translators: 1: "every 6 weeks", 2: "9 weeks" */
					__( 'Buys %1$s · last %2$s ago', 'nodebook' ),
					Nodebook_Insights::every( $rhythm['every'] ),
					Nodebook_Insights::span( (int) floor( ( time() - strtotime( $rhythm['last'] . ' UTC' ) ) / DAY_IN_SECONDS ) )
				)
			) . '</b></div>';
		}
		return '' !== $h ? '<div class="na-insights">' . $h . '</div>' : '';
	}

	/** Address of the compose screen for a contact. */
	private static function email_url( $id, $kind = '' ) {
		return self::url( '', array_filter( array( 'view' => 'email', 'id' => (int) $id, 'kind' => $kind ) ) );
	}

	/**
	 * Call, WhatsApp, Email (in the app) and, with a review link, Review.
	 *
	 * @param array $c     Contact.
	 * @param bool  $tiles Big tiles with icons (contact card) or small buttons (lists).
	 * @param bool  $review Show the Review button.
	 */
	private static function actions_html( array $c, $tiles = false, $review = false ) {
		$h     = '';
		$icons = array(
			'call'     => 'phone',
			'whatsapp' => 'message',
			'email'    => 'mail',
		);
		foreach ( Nodebook_Followup::actions( $c ) as $a ) {
			$url = 'email' === $a['kind'] ? self::email_url( (int) $c['id'] ) : $a['url'];
			$h  .= '<a class="na-act na-act--' . esc_attr( $a['kind'] ) . ( $tiles ? ' na-tile' : '' ) . '" href="' . esc_url( $url, array( 'tel', 'mailto', 'https', 'http' ) ) . '"' . ( 'whatsapp' === $a['kind'] ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . ( $tiles ? self::icon( $icons[ $a['kind'] ] ?? 'external', 22 ) : '' ) . '<span>' . esc_html( $a['label'] ) . '</span></a>';
		}
		if ( $review ) {
			$h .= self::review_button( $c, $tiles );
		}
		return $h;
	}

	/** Ask for a review: by email in the app, or straight to WhatsApp (logged first). */
	private static function review_button( array $c, $tiles ) {
		if ( '' === Nodebook_Reviews::url() || ! Nodebook_Reviews::can_ask( $c ) ) {
			return '';
		}
		$label = __( 'Review', 'nodebook' );
		$inner = ( $tiles ? self::icon( 'star', 22 ) : '' ) . '<span>' . esc_html( $label ) . '</span>';
		$cls   = 'na-act na-act--review' . ( $tiles ? ' na-tile' : '' );
		if ( is_email( (string) $c['email'] ) && 'complained' !== (string) ( $c['email_status'] ?? '' ) ) {
			return '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( self::email_url( (int) $c['id'], 'review' ) ) . '">' . $inner . '</a>';
		}
		return '<form method="post" action="' . esc_url( self::url() ) . '" class="na-form" target="_blank"><input type="hidden" name="do" value="review_wa"><input type="hidden" name="t" value="' . esc_attr( self::token( 'review_wa' ) ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) (int) $c['id'] ) . '"><button class="' . esc_attr( $cls ) . '">' . $inner . '</button></form>';
	}

	private static function flash() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- message display only.
		$msg = isset( $_GET['msg'] ) ? sanitize_key( wp_unslash( $_GET['msg'] ) ) : '';
		$map = array(
			'saved'    => __( 'Saved.', 'nodebook' ),
			'later'    => __( 'Okay, later.', 'nodebook' ),
			'task'     => __( 'Task done. Nice!', 'nodebook' ),
			'followed' => __( 'Marked as followed up.', 'nodebook' ),
			'note'     => __( 'Logged.', 'nodebook' ),
			'expired'  => __( 'That took a while: please try again.', 'nodebook' ),
			'emailsent' => __( 'Email sent. It is on their timeline.', 'nodebook' ),
		);
		$map = (array) apply_filters( 'nodebook_app_messages', $map );
		if ( isset( $_GET['hello'] ) ) {
			return '<p class="na-flash na-flash--hello">' . esc_html__( 'Connected! Now add me to your home screen: Share → Add to Home Screen (iPhone) or ⋮ → Add to Home screen (Android).', 'nodebook' ) . '</p>';
		}
		// phpcs:enable
		return isset( $map[ $msg ] ) ? '<p class="na-flash" role="status">' . esc_html( $map[ $msg ] ) . '</p>' : '';
	}

	/** One full HTML page in the app's frame. */
	public static function page( $title, $body, $tab = '', $nav = true ) {
		$ver = NODEBOOK_VERSION;
		echo '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex, nofollow"><meta name="theme-color" content="#f7f7f8"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="default"><meta name="apple-mobile-web-app-title" content="' . esc_attr( self::name() ) . '">';
		echo '<title>' . esc_html( $title . ' · ' . self::name() ) . '</title>';
		echo '<link rel="manifest" href="' . esc_url( self::url( 'manifest.json' ) ) . '"><link rel="apple-touch-icon" href="' . esc_url( NODEBOOK_URL . 'assets/img/app-180.png' ) . '"><link rel="icon" href="' . esc_url( NODEBOOK_URL . 'assets/img/app-192.png' ) . '">';
		echo '<link rel="stylesheet" href="' . esc_url( nodebook_asset( 'css/app.css' ) . '?ver=' . $ver ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- standalone app page without the theme.
		/** Add-ons can add their styles to the phone app. */
		do_action( 'nodebook_app_head' );
		$strip = $nav && class_exists( 'Nodebook_Sample' ) && Nodebook_Sample::present() ? '<p class="na-sample">' . esc_html__( 'You are looking at sample data. Remove it on your computer under Import & Export.', 'nodebook' ) . '</p>' : '';
		echo '</head><body class="na' . ( $nav ? ' na--nav' : '' ) . '"><main class="na-main">' . $strip . self::flash() . $body . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- screens are built from escaped parts.
		if ( $nav ) {
			echo '<nav class="na-nav">';
			foreach ( array(
				'today'  => array( __( 'Today', 'nodebook' ), self::url(), 'smile' ),
				'search' => array( __( 'Search', 'nodebook' ), self::url( '', array( 'view' => 'search' ) ), 'search' ),
				'more'   => array( __( 'More', 'nodebook' ), self::url( '', array( 'view' => 'more' ) ), 'more' ),
			) as $k => $n ) {
				echo '<a href="' . esc_url( $n[1] ) . '"' . ( $k === $tab ? ' class="is-on" aria-current="page"' : '' ) . '>' . wp_kses( Nodebook_Icons::svg( $n[2], 22 ), Nodebook_Icons::kses() ) . '<span>' . esc_html( $n[0] ) . '</span></a>';
			}
			echo '</nav>';
		}
		echo '<script src="' . esc_url( nodebook_asset( 'js/app.js' ) . '?ver=' . $ver ) . '" data-sw="' . esc_attr( self::pretty() ? self::url( 'sw.js' ) : '' ) . '"></script></body></html>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- standalone app page without the theme.
	}

	private static function pair_screen( $error = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- prefill only.
		$code = isset( $_GET['pair'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_GET['pair'] ) ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- message only.
		$bye  = isset( $_GET['bye'] );
		$body = '<section class="na-pair">' . Nodebook_Node::blob( $bye ? 'calm' : 'hello', 88 ) . '<h1>' . esc_html( $bye ? __( 'See you!', 'nodebook' ) : __( 'Hi, I’m Node', 'nodebook' ) ) . '</h1>';
		$body .= '<p>' . esc_html(
			sprintf(
				/* translators: %s: site name */
				__( 'Connect this phone to %s. On your computer, open Nodebook → Settings → Node and press “Connect a phone”. Then type the code here.', 'nodebook' ),
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
			)
		) . '</p>';
		if ( '' !== $error ) {
			$body .= '<p class="na-error" role="alert">' . esc_html( $error ) . '</p>';
		}
		$body .= '<form method="post" action="' . esc_url( self::url() ) . '" class="na-pairform"><label for="na-code">' . esc_html__( 'Code', 'nodebook' ) . '</label><input id="na-code" name="pair" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" value="' . esc_attr( $code ) . '" placeholder="123456" required><button class="na-btn na-btn--primary">' . esc_html__( 'Connect', 'nodebook' ) . '</button></form></section>';
		self::page( __( 'Connect', 'nodebook' ), $body, '', false );
	}

	private static function today_screen() {
		$owner = get_current_user_id();
		$team  = Nodebook_Team::is_team();
		$who   = $team ? $owner : 0;
		$items = Nodebook_Node::focus( $owner );
		$name  = Nodebook_Node::user_first( $owner );
		$b     = '<header class="na-hero">' . Nodebook_Node::blob( Nodebook_Node::mood( $items ), 64 ) . '<p>' . esc_html( Nodebook_Node::headline( $items, $name ) ) . '</p></header>';
		$inbox = Nodebook_Mentions::unread( $owner );
		if ( $inbox ) {
			$b .= '<section class="na-sec na-foryou" id="na-foryou"><h2>' . esc_html__( 'For you', 'nodebook' ) . ' <span>' . esc_html( number_format_i18n( count( $inbox ) ) ) . '</span>' . self::form( 'inbox_read', array(), __( 'Mark as read', 'nodebook' ), 'na-link na-link--right' ) . '</h2><ul class="na-list">';
			foreach ( array_slice( $inbox, 0, 8 ) as $i ) {
				$c    = $i['contact'] ? Nodebook_Contacts::get( (int) $i['contact'] ) : null;
				$cn   = $c ? Nodebook_Contacts::display_name( $c ) : '';
				$by   = Nodebook_Team::name( (int) $i['by'] );
				/* translators: 1: teammate, 2: contact */
				$head = 'task' === $i['kind'] ? sprintf( __( '%1$s gave you a next step on %2$s', 'nodebook' ), $by, $cn ) : sprintf( __( '%1$s mentioned you on %2$s', 'nodebook' ), $by, $cn );
				$b   .= '<li class="na-person"><a class="na-person__name" href="' . esc_url( $c ? self::contact_url( (int) $c['id'] ) : '#' ) . '">' . self::avatar( $by, 'u' . (int) $i['by'] ) . '<span><strong>' . esc_html( $head ) . '</strong><small class="na-wrap">' . esc_html( wp_trim_words( (string) $i['text'], 24, '…' ) ) . '</small><small>' . esc_html( sprintf( /* translators: %s: time, like "5 mins" */ __( '%s ago', 'nodebook' ), human_time_diff( (int) $i['at'] ) ) ) . '</small></span></a></li>';
			}
			$b .= '</ul></section>';
		}
		if ( $items ) {
			$b .= '<ol class="na-focus">';
			foreach ( $items as $i => $item ) {
				$link = self::item_link( $item );
				$ext  = 0 === strpos( $link, admin_url() );
				$b   .= '<li><p>' . esc_html( $item['text'] ) . '</p><div class="na-row"><a class="na-btn' . ( 0 === $i ? ' na-btn--primary' : '' ) . '" href="' . esc_url( $link ) . '"' . ( $ext ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $item['action'][0] ) . '</a>' . self::form( 'later', array( 'key' => $item['key'] ), __( 'Not now', 'nodebook' ), 'na-link' ) . '</div></li>';
			}
			$b .= '</ol>';
		}

		$waiting = array_values( array_filter( Nodebook_Followup::due( 30, $who ), array( 'Nodebook_Followup', 'is_due' ) ) );
		if ( $waiting ) {
			$b .= '<section class="na-sec" id="na-waiting"><h2>' . esc_html__( 'Follow up', 'nodebook' ) . ' <span>' . esc_html( number_format_i18n( count( $waiting ) ) ) . '</span></h2><ul class="na-list">';
			foreach ( array_slice( $waiting, 0, 15 ) as $c ) {
				$r   = Nodebook_Followup::reason( (int) $c['id'] );
				$b  .= '<li class="na-person' . ( Nodebook_Followup::unanswered( $c ) ? ' is-waiting' : '' ) . '"><a class="na-person__name" href="' . esc_url( self::contact_url( $c['id'] ) ) . '">' . self::avatar( Nodebook_Contacts::display_name( $c ), 'c' . (int) $c['id'] ) . '<span><strong>' . esc_html( Nodebook_Contacts::display_name( $c ) ) . self::score_chip( $c ) . '</strong><small>' . esc_html( $r ? wp_strip_all_tags( $r['title'] ) : '' ) . '</small>' . self::best_line( (int) $c['id'] ) . '</span></a><div class="na-row">' . self::actions_html( $c ) . self::form( 'followed', array( 'id' => (int) $c['id'] ), __( 'Done', 'nodebook' ), 'na-act na-act--done' ) . '</div></li>';
			}
			$b .= '</ul></section>';
		}

		$tasks = Nodebook_Tasks::due( $who, '', Nodebook_Tasks::end_of_today(), 20 );
		if ( $tasks ) {
			$b .= '<section class="na-sec" id="na-tasks"><h2>' . esc_html__( 'Tasks', 'nodebook' ) . ' <span>' . esc_html( number_format_i18n( count( $tasks ) ) ) . '</span></h2><ul class="na-list">';
			foreach ( $tasks as $t ) {
				$late = Nodebook_Tasks::is_overdue( $t );
				$whom = $t['contact_id'] ? trim( (string) $t['first_name'] . ' ' . (string) $t['last_name'] ) : '';
				$rev  = '';
				if ( $t['contact_id'] && Nodebook_Reviews::is_review_task( $t ) ) {
					$tc  = Nodebook_Contacts::get( (int) $t['contact_id'] );
					$rev = $tc ? self::review_button( $tc, false ) : '';
				}
				$b   .= '<li class="na-task' . ( $late ? ' is-late' : '' ) . '">' . self::form( 'task', array( 'id' => (int) $t['id'] ), '✓', 'na-check' ) . '<div><strong>' . esc_html( $t['title'] ) . '</strong><small>' . esc_html( Nodebook_Tasks::due_label( $t['due_at'] ) ) . ( '' !== $whom ? ' · <a href="' . esc_url( self::contact_url( $t['contact_id'] ) ) . '">' . esc_html( $whom ) . '</a>' : '' ) . '</small></div>' . $rev . '</li>';
			}
			$b .= '</ul></section>';
		}

		$reorder = Nodebook_Insights::reorder_due( $who, 10 );
		if ( $reorder ) {
			$b .= '<section class="na-sec" id="na-reorder"><h2>' . esc_html__( 'Due to reorder', 'nodebook' ) . ' <span>' . esc_html( number_format_i18n( count( $reorder ) ) ) . '</span></h2><ul class="na-list">';
			foreach ( $reorder as $cid => $r ) {
				$c  = $r['contact'];
				$b .= '<li class="na-person"><a class="na-person__name" href="' . esc_url( self::contact_url( $cid ) ) . '">' . self::avatar( Nodebook_Contacts::display_name( $c ), 'c' . (int) $cid ) . '<span><strong>' . esc_html( Nodebook_Contacts::display_name( $c ) ) . '</strong><small>' . esc_html(
					sprintf(
						/* translators: 1: "every 6 weeks", 2: "9 weeks" */
						__( 'Buys %1$s · last order %2$s ago', 'nodebook' ),
						Nodebook_Insights::every( $r['every'] ),
						Nodebook_Insights::span( $r['since'] )
					)
				) . '</small></span></a><div class="na-row">' . self::actions_html( $c ) . '</div></li>';
			}
			$b .= '</ul></section>';
		}

		$deals = ! Nodebook_Deals::on() ? array() : Nodebook_Deals::query(
			array(
				'owner'          => $who,
				'closing_before' => wp_date( 'Y-m-d', time() + 7 * DAY_IN_SECONDS ),
				'order'          => 'close',
				'limit'          => 10,
			)
		);
		$have  = array_map( 'intval', wp_list_pluck( $deals, 'id' ) );
		foreach ( Nodebook_Deals::on() ? Nodebook_Deals::ordered( $who ) : array() as $od ) {
			if ( ! in_array( (int) $od['id'], $have, true ) ) {
				array_unshift( $deals, $od );
			}
		}
		if ( $deals ) {
			$b .= '<section class="na-sec" id="na-deals"><h2>' . esc_html__( 'Deals to close', 'nodebook' ) . ' <span>' . esc_html( number_format_i18n( count( $deals ) ) ) . '</span></h2><ul class="na-list">';
			foreach ( $deals as $d ) {
				$late = Nodebook_Deals::is_late( $d );
				$b   .= '<li class="na-deal' . ( $late ? ' is-late' : '' ) . '"><div><strong>' . esc_html( $d['title'] ) . '</strong><small>' . esc_html( trim( Nodebook_Deals::value_suffix( $d ), ' ·' ) ) . ( ! empty( $d['expected_close'] ) ? ' · ' . esc_html( wp_date( get_option( 'date_format' ), strtotime( $d['expected_close'] . ' 12:00 UTC' ) ) ) : '' ) . '</small></div>' . ( $d['contact_id'] ? '<a class="na-btn" href="' . esc_url( self::contact_url( $d['contact_id'] ) ) . '">' . esc_html__( 'Contact', 'nodebook' ) . '</a>' : '' ) . '</li>';
			}
			$b .= '</ul></section>';
		}
		if ( ! $items && ! $waiting && ! $tasks && ! $deals && ! $inbox && ! $reorder ) {
			$b .= '<p class="na-empty">' . esc_html__( 'Nothing waiting. New inquiries, tasks and people showing interest show up here.', 'nodebook' ) . '</p>';
		}
		self::page( __( 'Today', 'nodebook' ), $b, 'today' );
	}

	private static function search_screen( $q ) {
		$b = '<form class="na-search" method="get" action="' . esc_url( self::url() ) . '">' . ( self::pretty() ? '' : '<input type="hidden" name="' . esc_attr( self::VAR ) . '" value="home">' ) . '<input type="hidden" name="view" value="search"><input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Name, email, phone or company', 'nodebook' ) . '" autofocus enterkeyhint="search" aria-label="' . esc_attr__( 'Search contacts', 'nodebook' ) . '"></form>';
		$r = Nodebook_Contacts::query(
			array(
				'search'   => $q,
				'per_page' => 30,
				'orderby'  => '' === $q ? 'last_seen' : 'created_at',
			)
		);
		if ( $r['rows'] ) {
			$b .= '<ul class="na-list">';
			foreach ( $r['rows'] as $c ) {
				$b .= '<li class="na-person"><a class="na-person__name" href="' . esc_url( self::contact_url( $c['id'] ) ) . '">' . self::avatar( Nodebook_Contacts::display_name( $c ), 'c' . (int) $c['id'] ) . '<span><strong>' . esc_html( Nodebook_Contacts::display_name( $c ) ) . self::score_chip( $c ) . '</strong><small>' . esc_html( trim( (string) ( $c['company'] ?? '' ) . ( ! empty( $c['company'] ) && ! empty( $c['email'] ) ? ' · ' : '' ) . (string) $c['email'] ) ) . '</small></span></a></li>';
			}
			$b .= '</ul>';
		} elseif ( '' !== $q ) {
			$b .= '<p class="na-empty">' . esc_html__( 'Nobody found.', 'nodebook' ) . '</p>';
		}
		self::page( __( 'Search', 'nodebook' ), $b, 'search' );
	}

	private static function contact_screen( $id ) {
		$c = $id && Nodebook_Team::can_see( $id ) ? Nodebook_Contacts::get( $id ) : null;
		if ( ! $c ) {
			self::page( __( 'Not found', 'nodebook' ), '<p class="na-empty">' . esc_html__( 'This contact does not exist (anymore).', 'nodebook' ) . '</p>', 'search' );
			return;
		}
		$name    = Nodebook_Contacts::display_name( $c );
		$company = $c['company_id'] ? Nodebook_Companies::get( (int) $c['company_id'] ) : null;
		$status  = Nodebook_Fields::statuses()[ $c['status'] ] ?? $c['status'];
		$b       = '<header class="na-card-head">' . self::avatar( $name, 'c' . (int) $c['id'], true ) . '<h1>' . esc_html( $name ) . '</h1><p>' . esc_html( trim( $status . ( $company ? ' · ' . $company['name'] : '' ) ) ) . '</p></header>';
		$tip     = Nodebook_Node::on() ? Nodebook_Node::contact_tip( $c ) : null;
		if ( $tip ) {
			$b .= '<div class="na-tip">' . Nodebook_Node::blob( $tip['mood'], 28 ) . '<p>' . esc_html( $tip['text'] ) . '</p></div>';
		}
		if ( ! empty( $c['pinned'] ) ) {
			$b .= '<p class="na-pin">📌 ' . esc_html( (string) $c['pinned'] ) . '</p>';
		}
		$acts = self::actions_html( $c, true, true );
		if ( '' !== $acts ) {
			$b .= '<div class="na-tiles">' . $acts . '</div>';
		}
		if ( Nodebook_Followup::is_due( $c ) ) {
			$b .= self::form( 'followed', array( 'id' => (int) $c['id'] ), __( 'Mark as followed up', 'nodebook' ), 'na-btn na-btn--wide' );
		}
		$b .= '<dl class="na-dl">';
		foreach ( array(
			__( 'Email', 'nodebook' ) => $c['email'],
			__( 'Phone', 'nodebook' ) => $c['phone'],
			__( 'City', 'nodebook' )  => trim( (string) $c['city'] . ( $c['country'] ? ', ' . Nodebook_Admin::country_name( (string) $c['country'] ) : '' ), ', ' ),
		) as $k => $v ) {
			if ( '' !== (string) $v ) {
				$b .= '<dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( (string) $v ) . '</dd>';
			}
		}
		$b .= '</dl>';
		$b .= self::insights_html( $c );

		// Log a call, message or note.
		$b .= '<form method="post" action="' . esc_url( self::url() ) . '" class="na-log" id="na-log"><input type="hidden" name="do" value="note"><input type="hidden" name="t" value="' . esc_attr( self::token( 'note' ) ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $c['id'] ) . '"><input type="hidden" name="back" value="' . esc_attr( self::contact_url( $c['id'] ) ) . '"><div class="na-chips" role="radiogroup" aria-label="' . esc_attr__( 'What happened', 'nodebook' ) . '">';
		foreach ( array_merge( array( 'note' => __( 'Note', 'nodebook' ) ), Nodebook_Followup::channels() ) as $k => $label ) {
			$b .= '<label><input type="radio" name="channel" value="' . esc_attr( $k ) . '"' . checked( 'note', $k, false ) . '><span>' . esc_html( $label ) . '</span></label>';
		}
		$team   = Nodebook_Team::is_team();
		$people = $team ? wp_json_encode( array_values( Nodebook_Mentions::people() ) ) : '';
		$b     .= '</div><textarea name="note" rows="3" placeholder="' . esc_attr( $team ? __( 'What was said or agreed? Type @ to mention a teammate.', 'nodebook' ) : __( 'What was said or agreed?', 'nodebook' ) ) . '" aria-label="' . esc_attr__( 'Note', 'nodebook' ) . '"' . ( $team ? ' data-na-mention="' . esc_attr( (string) $people ) . '"' : '' ) . '></textarea>';
		$b     .= '<details class="na-next"><summary>' . esc_html__( 'Add a next step', 'nodebook' ) . '</summary><input type="text" name="task_title" placeholder="' . esc_attr__( 'Next step (optional)', 'nodebook' ) . '" aria-label="' . esc_attr__( 'Next step', 'nodebook' ) . '"><div class="na-next__row"><select name="remind" aria-label="' . esc_attr__( 'When', 'nodebook' ) . '" data-na-when><option value="">' . esc_html__( 'No date', 'nodebook' ) . '</option>';
		foreach ( Nodebook_Tasks::presets() as $k => $label ) {
			$b .= '<option value="' . esc_attr( $k ) . '"' . selected( 'tomorrow', $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$b .= '</select><input type="date" name="remind_date" aria-label="' . esc_attr__( 'Date', 'nodebook' ) . '" hidden>';
		if ( $team ) {
			$b .= '<select name="assignee" aria-label="' . esc_attr__( 'For', 'nodebook' ) . '">';
			foreach ( Nodebook_Team::users() as $uid => $uname ) {
				$b .= '<option value="' . esc_attr( (string) $uid ) . '"' . selected( get_current_user_id(), (int) $uid, false ) . '>' . esc_html( $uname ) . '</option>';
			}
			$b .= '</select>';
		}
		$b .= '</div></details><button class="na-btn na-btn--primary na-btn--wide">' . esc_html__( 'Save', 'nodebook' ) . '</button></form>';

		$tasks = Nodebook_Tasks::for_contact( (int) $c['id'], 0 );
		if ( $tasks['open'] ) {
			$b .= '<section class="na-sec"><h2>' . esc_html__( 'Tasks', 'nodebook' ) . '</h2><ul class="na-list">';
			foreach ( $tasks['open'] as $t ) {
				$b .= '<li class="na-task' . ( Nodebook_Tasks::is_overdue( $t ) ? ' is-late' : '' ) . '">' . self::form( 'task', array( 'id' => (int) $t['id'] ), '✓', 'na-check' ) . '<div><strong>' . esc_html( $t['title'] ) . '</strong><small>' . esc_html( $t['due_at'] ? Nodebook_Tasks::due_label( $t['due_at'] ) : __( 'No date', 'nodebook' ) ) . '</small></div></li>';
			}
			$b .= '</ul></section>';
		}

		/**
		 * Extra sections on a contact in the phone app (before "Lately").
		 *
		 * @param string $html Escaped HTML.
		 * @param array  $c    Contact.
		 */
		$b   .= (string) apply_filters( 'nodebook_app_contact_sections', '', $c );
		$rows = Nodebook_Activities::for_contact( (int) $c['id'], 12 );
		if ( $rows ) {
			$b .= '<section class="na-sec"><h2>' . esc_html__( 'Lately', 'nodebook' ) . '</h2><ul class="na-timeline">';
			foreach ( $rows as $a ) {
				$b .= '<li class="na-tl na-tl--' . esc_attr( (string) $a['type'] ) . '"><strong>' . esc_html( wp_strip_all_tags( html_entity_decode( (string) $a['title'], ENT_QUOTES ) ) ) . '</strong><small>' . esc_html( wp_strip_all_tags( Nodebook_Admin::ago( $a['created_at'] ) ) ) . '</small></li>';
			}
			$b .= '</ul></section>';
		}
		$b .= '<p class="na-foot"><a href="' . esc_url( Nodebook_Admin::url( 'nodebook', array( 'action' => 'view', 'id' => (int) $c['id'] ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open in WordPress', 'nodebook' ) . ' ↗</a></p>';
		self::page( $name, $b, '' );
	}

	/** Write an email (or a review request) and send it from the site. */
	private static function email_screen( $id, $kind ) {
		$c = $id && Nodebook_Team::can_see( $id ) ? Nodebook_Contacts::get( $id ) : null;
		if ( ! $c || ! is_email( (string) $c['email'] ) ) {
			self::page( __( 'Not found', 'nodebook' ), '<p class="na-empty">' . esc_html__( 'This contact has no email address.', 'nodebook' ) . '</p>', '' );
			return;
		}
		$review = 'review' === $kind && '' !== Nodebook_Reviews::url();
		if ( $review ) {
			list( $subject, $body ) = Nodebook_Reviews::message( $c );
		} else {
			$topic   = Nodebook_Followup::topic( (int) $c['id'] );
			$subject = $topic ? $topic['title'] : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$body    = Nodebook_Followup::message( $c );
		}
		$name = Nodebook_Contacts::display_name( $c );
		$err  = get_transient( 'nodebook_app_mailerr_' . get_current_user_id() );
		if ( $err ) {
			delete_transient( 'nodebook_app_mailerr_' . get_current_user_id() );
		}
		$warn = Nodebook_Email::warning( $c );
		$b    = '<header class="na-compose__head"><a class="na-link" href="' . esc_url( self::contact_url( (int) $c['id'] ) ) . '">' . esc_html__( 'Cancel', 'nodebook' ) . '</a><h1>' . esc_html( $review ? __( 'Ask for a review', 'nodebook' ) : __( 'New email', 'nodebook' ) ) . '</h1><span></span></header>';
		$b   .= '<form method="post" action="' . esc_url( self::url() ) . '" class="na-compose"><input type="hidden" name="do" value="email"><input type="hidden" name="t" value="' . esc_attr( self::token( 'email' ) ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) (int) $c['id'] ) . '"><input type="hidden" name="kind" value="' . esc_attr( $review ? 'review' : '' ) . '">';
		$b   .= '<div class="na-compose__card"><p class="na-compose__to"><span>' . esc_html__( 'To', 'nodebook' ) . '</span>' . esc_html( $name . ' <' . $c['email'] . '>' ) . '</p>';
		if ( $err ) {
			$b .= '<p class="na-error" role="alert">' . esc_html( $err ) . '</p>';
		}
		if ( '' !== $warn ) {
			$b .= '<p class="na-warn">' . esc_html( $warn ) . '</p>';
		}
		$templates = $review ? array() : Nodebook_Followup::templates();
		if ( $templates ) {
			$user = wp_get_current_user();
			$tags = array(
				'{first_name}' => trim( (string) $c['first_name'] ),
				'{item}'       => $subject,
				'{site}'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'{my_name}'    => $user->first_name ? $user->first_name : $user->display_name,
			);
			$b .= '<label class="na-compose__tpl"><span>' . esc_html__( 'Template', 'nodebook' ) . '</span><select data-na-template><option value="">' . esc_html__( 'Suggested message', 'nodebook' ) . '</option>';
			foreach ( $templates as $tpl ) {
				$b .= '<option value="' . esc_attr( strtr( (string) $tpl['text'], $tags ) ) . '">' . esc_html( $tpl['name'] ) . '</option>';
			}
			$b .= '</select></label>';
		}
		$b .= '<input type="text" name="subject" class="na-compose__subject" value="' . esc_attr( $subject ) . '" aria-label="' . esc_attr__( 'Subject', 'nodebook' ) . '" required>';
		$b .= '<textarea name="body" rows="10" class="na-compose__body" aria-label="' . esc_attr__( 'Message', 'nodebook' ) . '" required data-na-default="' . esc_attr( $body ) . '">' . esc_textarea( $body ) . '</textarea></div>';
		$b .= '<p class="na-muted">' . esc_html__( 'Sent from your site. Replies come to your own inbox, and it goes on their timeline.', 'nodebook' ) . '</p>';
		$b .= '<button class="na-btn na-btn--primary na-btn--wide">' . esc_html__( 'Send', 'nodebook' ) . '</button>';
		$b .= '<p class="na-foot"><a href="' . esc_url( 'mailto:' . rawurlencode( (string) $c['email'] ) . '?subject=' . rawurlencode( $subject ) . '&body=' . rawurlencode( $body ), array( 'mailto' ) ) . '">' . esc_html__( 'Open in my mail app instead', 'nodebook' ) . '</a></p></form>';
		self::page( $review ? __( 'Ask for a review', 'nodebook' ) : __( 'New email', 'nodebook' ), $b, '' );
	}

	private static function more_screen() {
		$owner = get_current_user_id();
		$b     = '<header class="na-hero">' . Nodebook_Node::blob( 'calm', 56 ) . '<p>' . esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</p></header><ul class="na-menu">';
		foreach ( array_filter(
			array(
				__( 'Open Nodebook in WordPress', 'nodebook' ) => Nodebook_Admin::url( 'nodebook-today' ),
				__( 'Deals', 'nodebook' )                      => Nodebook_Deals::on() ? Nodebook_Admin::url( 'nodebook-deals' ) : '',
				__( 'Growth tips', 'nodebook' )                => Nodebook_Admin::url( 'nodebook-growth' ),
				__( 'Node settings', 'nodebook' )              => Nodebook_Admin::url( 'nodebook-settings' ) . '#nb-node',
			)
		) as $label => $url ) {
			$b .= '<li><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . ' <span aria-hidden="true">↗</span></a></li>';
		}
		$b .= '</ul>';
		/**
		 * Extra sections on the More screen of the phone app.
		 *
		 * @param string $html Escaped HTML.
		 */
		$b .= (string) apply_filters( 'nodebook_app_more_sections', '' );
		$b .= '<p class="na-muted">' . esc_html(
			sprintf(
				/* translators: %s: user name */
				__( 'Connected as %s. This phone stays connected until you disconnect it here or in Settings → Node.', 'nodebook' ),
				Nodebook_Node::user_first( $owner )
			)
		) . '</p>' . self::form( 'forget', array(), __( 'Disconnect this phone', 'nodebook' ), 'na-btn na-btn--danger' );
		self::page( __( 'More', 'nodebook' ), $b, 'more' );
	}
}
