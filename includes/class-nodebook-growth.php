<?php
/**
 * Growth checks: what helps people find you (Google, AI answers), what keeps your content fresh, and what
 * turns visitors into customers. For every kind of site: shop, bookings, services, rentals, B2B, blog.
 *
 * Node looks at your site the way a visitor or a search engine does (it loads your own pages and reads the
 * tags, schema, robots.txt, llms.txt and sitemap), so it works with any theme or SEO plugin. Plugin settings
 * fill the gaps that cannot be seen from outside (Search Console, Merchant Center, Meta catalog, newsletters).
 * It also counts visits from AI crawlers (ChatGPT, Claude, Perplexity…) and pages people could not find.
 *
 * Nothing leaves the site: the only requests go to your own pages.
 *
 * @package Nodebook
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin tables and read-only lookups in other plugins' tables.

defined( 'ABSPATH' ) || exit;

final class Nodebook_Growth {

	const PROBE = 'nodebook_growth_probe';
	const MARKS = 'nodebook_growth_marks'; // key => [ done|skip, time ].

	/** User agents of AI crawlers and assistants: pattern => name shown. */
	const AI_BOTS = array(
		'GPTBot'             => 'ChatGPT',
		'ChatGPT-User'       => 'ChatGPT',
		'OAI-SearchBot'      => 'ChatGPT',
		'ClaudeBot'          => 'Claude',
		'Claude-User'        => 'Claude',
		'Claude-SearchBot'   => 'Claude',
		'anthropic-ai'       => 'Claude',
		'PerplexityBot'      => 'Perplexity',
		'Perplexity-User'    => 'Perplexity',
		'Google-CloudVertexBot' => 'Gemini',
		'Gemini-Deep-Research' => 'Gemini',
		'meta-externalagent' => 'Meta AI',
		'meta-externalfetcher' => 'Meta AI',
		'Applebot'           => 'Apple',
		'Amazonbot'          => 'Amazon',
		'DuckAssistBot'      => 'DuckDuckGo',
		'MistralAI-User'     => 'Mistral',
		'cohere-ai'          => 'Cohere',
		'Bytespider'         => 'ByteDance',
		'CCBot'              => 'Common Crawl',
		'YouBot'             => 'You.com',
	);

	/** Crawlers that matter for AI answers; robots.txt blocking them hides you from those answers. */
	const AI_ROBOTS = array( 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'PerplexityBot', 'Google-Extended', 'Applebot-Extended' );

	const STATS = 'nodebook_content_stats';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'observe' ), 1 );
		add_action( Nodebook_Cron::HOOK, array( __CLASS__, 'daily' ), 20 );
		// The content checks are cached; editing posts, pages or images makes them fresh again.
		add_action( 'save_post', array( __CLASS__, 'content_changed' ), 10, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'content_changed' ), 10, 2 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'meta_changed' ), 10, 3 );
		}
	}

	/**
	 * Forget the cached content checks when a post, page or image changes.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post.
	 */
	public static function content_changed( $post_id, $post = null ) {
		$type = $post instanceof WP_Post ? $post->post_type : get_post_type( $post_id );
		if ( in_array( $type, array( 'post', 'page', 'attachment' ), true ) ) {
			delete_transient( self::STATS );
		}
	}

	/**
	 * Forget the cached content checks when a featured image or alt text changes.
	 *
	 * @param int|int[] $meta_id  Meta ID(s).
	 * @param int       $post_id  Post ID.
	 * @param string    $meta_key Meta key.
	 */
	public static function meta_changed( $meta_id, $post_id, $meta_key ) {
		if ( in_array( $meta_key, array( '_thumbnail_id', '_wp_attachment_image_alt' ), true ) ) {
			delete_transient( self::STATS );
		}
	}

	public static function on() {
		return (bool) Nodebook_Settings::get( 'node_growth' ) && ! Nodebook_Crm_Only::on();
	}

	/* ------------------------------------------------------------------ *
	 * Watching: AI crawlers and missing pages
	 * ------------------------------------------------------------------ */

	/** Which AI is this user agent? '' if none. */
	public static function ai_bot( $ua ) {
		foreach ( self::AI_BOTS as $needle => $name ) {
			if ( false !== stripos( (string) $ua, $needle ) ) {
				return $name;
			}
		}
		return '';
	}

	/** Front-end requests: note AI crawler visits and pages people could not find. */
	public static function observe() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '/';
		$path = '' === $path ? '/' : $path;
		$bot  = self::ai_bot( $ua );
		if ( $bot ) {
			self::record( 'aibot', $bot, $path, 'Nodebook-AI:' . $bot . ':' . $path );
			return;
		}
		if ( is_404() && '' !== $ua && ! preg_match( '/bot|crawl|spider|slurp|curl|wget|python|scan|http|java|go-http|headless/i', $ua ) && ! self::noise( $path ) ) {
			self::record( 'notfound', '', $path, 'Nodebook-404:' . $path );
		}
	}

	/** Paths scanners try (.env, wp-config, …): not people looking for a page. */
	private static function noise( $path ) {
		return (bool) preg_match( '#(\.php|\.env|\.git|\.sql|\.bak|\.zip|xmlrpc|/wp-(admin|includes|content)/|/cgi-bin|/\.well-known/|favicon|apple-touch-icon|\.map$)#i', $path );
	}

	/** One row per bot (or 404 path) per path per hour, so a busy crawler does not flood the table. */
	private static function record( $type, $who, $path, $lock ) {
		$key = 'nodebook_g_' . md5( $lock );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, HOUR_IN_SECONDS );
		Nodebook_Activities::add(
			0,
			$type,
			'' !== $who ? $who : $path,
			array(
				'url'        => home_url( $path ),
				'visitor_id' => '' !== $who ? sanitize_key( $who ) : '',
				'user_id'    => 0,
			)
		);
	}

	/**
	 * AI crawler visits in the last N days.
	 *
	 * @return array total, bots (name => count), pages (path => count), last (GMT)
	 */
	public static function ai_visits( $days = 30 ) {
		global $wpdb;
		$a     = Nodebook_Activities::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT title, url, created_at FROM %i WHERE type = 'aibot' AND contact_id = 0 AND created_at >= %s ORDER BY id DESC LIMIT 5000", $a, $since ), ARRAY_A );
		$bots  = array();
		$pages = array();
		foreach ( $rows as $r ) {
			$bots[ $r['title'] ] = ( $bots[ $r['title'] ] ?? 0 ) + 1;
			$p                   = Nodebook_Report::path( $r['url'] );
			$pages[ $p ]         = ( $pages[ $p ] ?? 0 ) + 1;
		}
		arsort( $bots );
		arsort( $pages );
		return array(
			'total' => count( $rows ),
			'bots'  => $bots,
			'pages' => array_slice( $pages, 0, 8, true ),
			'last'  => $rows ? $rows[0]['created_at'] : '',
		);
	}

	/** Pages people asked for that do not exist, last N days: path => count. */
	public static function missing( $days = 30 ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT title AS path, COUNT(*) AS n FROM %i WHERE type = 'notfound' AND contact_id = 0 AND created_at >= %s GROUP BY title ORDER BY n DESC LIMIT 10", Nodebook_Activities::table(), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ $r['path'] ] = (int) $r['n'];
		}
		// Redirection plugin keeps its own 404 log: use it when it has more.
		if ( self::table_exists( 'redirection_404' ) ) {
			$rp = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT url AS path, COUNT(*) AS n FROM %i WHERE created >= %s GROUP BY url ORDER BY n DESC LIMIT 10', $wpdb->prefix . 'redirection_404', gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ), ARRAY_A );
			foreach ( $rp as $r ) {
				if ( ! self::noise( (string) $r['path'] ) ) {
					$out[ $r['path'] ] = max( $out[ $r['path'] ] ?? 0, (int) $r['n'] );
				}
			}
			arsort( $out );
		}
		return array_slice( $out, 0, 10, true );
	}

	private static function table_exists( $name ) {
		global $wpdb;
		static $cache = array();
		if ( ! isset( $cache[ $name ] ) ) {
			// Ask the table itself (works on MySQL, MariaDB and SQLite); a missing table is not an error worth logging.
			$quiet = $wpdb->suppress_errors( true );
			$wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', $wpdb->prefix . $name ) );
			$cache[ $name ] = '' === (string) $wpdb->last_error;
			$wpdb->suppress_errors( $quiet );
		}
		return $cache[ $name ];
	}

	/* ------------------------------------------------------------------ *
	 * Looking at the site from outside
	 * ------------------------------------------------------------------ */

	public static function daily() {
		if ( self::on() ) {
			self::probe();
		}
	}

	/** Last look at the site, or an empty result. */
	public static function last_probe() {
		$p = get_option( self::PROBE );
		return is_array( $p ) ? $p : array( 'time' => 0 );
	}

	public static function stale() {
		$p = self::last_probe();
		return empty( $p['time'] ) || $p['time'] < time() - 12 * HOUR_IN_SECONDS;
	}

	private static function fetch( $url ) {
		$r = wp_remote_get(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter for loopback requests.
				'user-agent'  => 'Mozilla/5.0 (compatible; Nodebook-Check/1.0; +' . home_url( '/' ) . ')',
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		if ( is_wp_error( $r ) ) {
			return null;
		}
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $r ),
			'type' => (string) wp_remote_retrieve_header( $r, 'content-type' ),
			'body' => (string) wp_remote_retrieve_body( $r ),
		);
	}

	/** Read the tags on a page that matter for search, sharing and AI. */
	public static function read_page( $html ) {
		$out = array(
			'title'       => '',
			'description' => '',
			'og_image'    => false,
			'canonical'   => false,
			'noindex'     => false,
			'viewport'    => false,
			'schema'      => array(),
			'analytics'   => false,
			'gtm'         => false,
			'meta_pixel'  => false,
			'gsc_meta'    => false,
			'h1'          => 0,
		);
		if ( preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ) {
			$out['title'] = trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES ) );
		}
		if ( preg_match( '#<meta[^>]+name=["\']description["\'][^>]*content=["\']([^"\']*)#i', $html, $m ) || preg_match( '#<meta[^>]+content=["\']([^"\']*)["\'][^>]*name=["\']description["\']#i', $html, $m ) ) {
			$out['description'] = trim( html_entity_decode( $m[1], ENT_QUOTES ) );
		}
		$out['og_image']  = (bool) preg_match( '#<meta[^>]+property=["\']og:image["\']#i', $html );
		$out['canonical'] = (bool) preg_match( '#<link[^>]+rel=["\']canonical["\']#i', $html );
		$out['noindex']   = (bool) preg_match( '#<meta[^>]+name=["\']robots["\'][^>]*content=["\'][^"\']*noindex#i', $html );
		$out['viewport']  = (bool) preg_match( '#<meta[^>]+name=["\']viewport["\']#i', $html );
		$out['analytics'] = (bool) preg_match( '#googletagmanager\.com/gtag/js|gtag\(\s*["\']config["\']\s*,\s*["\']G-|google-analytics\.com/analytics\.js#i', $html );
		$out['gtm']       = (bool) preg_match( '#googletagmanager\.com/gtm\.js|GTM-[A-Z0-9]{4,}#', $html );
		$out['meta_pixel'] = (bool) preg_match( '#connect\.facebook\.net/[^"\']*/fbevents\.js|fbq\(\s*["\']init#i', $html );
		$out['gsc_meta']  = (bool) preg_match( '#<meta[^>]+name=["\']google-site-verification["\']#i', $html );
		$out['h1']        = (int) preg_match_all( '#<h1[\s>]#i', $html );
		if ( preg_match_all( '#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $all ) ) {
			foreach ( $all[1] as $json ) {
				$data = json_decode( trim( $json ), true );
				if ( is_array( $data ) ) {
					self::schema_types( $data, $out['schema'] );
				}
			}
			$out['schema'] = array_values( array_unique( $out['schema'] ) );
		}
		return $out;
	}

	private static function schema_types( $node, array &$types, $depth = 0 ) {
		if ( $depth > 6 || ! is_array( $node ) ) {
			return;
		}
		if ( isset( $node['@type'] ) ) {
			foreach ( (array) $node['@type'] as $t ) {
				if ( is_string( $t ) ) {
					$types[] = $t;
				}
			}
		}
		foreach ( $node as $v ) {
			if ( is_array( $v ) ) {
				self::schema_types( $v, $types, $depth + 1 );
			}
		}
	}

	/** Which AI crawlers robots.txt shuts out completely (Disallow: /). */
	public static function blocked_bots( $robots ) {
		$blocked = array();
		$groups  = array();
		$agents  = array();
		$fresh   = true;
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $robots ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^user-agent\s*:\s*(.+)$/i', $line, $m ) ) {
				if ( ! $fresh ) {
					$agents = array();
				}
				$agents[] = strtolower( trim( $m[1] ) );
				$fresh    = true;
				continue;
			}
			$fresh = false;
			if ( preg_match( '/^disallow\s*:\s*(\S*)$/i', $line, $m ) && '/' === $m[1] ) {
				foreach ( $agents as $a ) {
					$groups[ $a ] = true;
				}
			}
		}
		foreach ( self::AI_ROBOTS as $bot ) {
			if ( isset( $groups[ strtolower( $bot ) ] ) || isset( $groups['*'] ) ) {
				$blocked[] = $bot;
			}
		}
		return $blocked;
	}

	/** Look at the site from outside and keep what we saw. */
	public static function probe() {
		$home = home_url( '/' );
		$res  = array(
			'time'    => time(),
			'ok'      => false,
			'pages'   => array(),
			'robots'  => null,
			'blocked' => array(),
			'llms'    => false,
			'sitemap' => '',
		);
		$urls = array( 'home' => $home );
		$post = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $post ) {
			$urls['post'] = get_permalink( $post[0] );
		}
		if ( post_type_exists( 'product' ) ) {
			$prod = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			if ( $prod ) {
				$urls['product'] = get_permalink( $prod[0] );
			}
		}
		foreach ( $urls as $k => $u ) {
			$r = self::fetch( $u );
			if ( $r && $r['code'] >= 200 && $r['code'] < 400 ) {
				$res['ok']          = true;
				$res['pages'][ $k ] = array_merge( array( 'url' => $u ), self::read_page( $r['body'] ) );
			}
		}
		if ( $res['ok'] ) {
			$r = self::fetch( home_url( '/robots.txt' ) );
			if ( $r && 200 === $r['code'] ) {
				$res['robots']  = substr( $r['body'], 0, 20000 );
				$res['blocked'] = self::blocked_bots( $r['body'] );
				if ( preg_match( '/^sitemap\s*:\s*(\S+)/im', $r['body'], $m ) ) {
					$res['sitemap'] = esc_url_raw( $m[1] );
				}
			}
			$r            = self::fetch( home_url( '/llms.txt' ) );
			$res['llms']  = $r && 200 === $r['code'] && false === stripos( $r['type'], 'html' ) && strlen( trim( $r['body'] ) ) > 20;
			if ( '' === $res['sitemap'] ) {
				foreach ( array( '/sitemap_index.xml', '/wp-sitemap.xml', '/sitemap.xml' ) as $p ) {
					$r = self::fetch( home_url( $p ) );
					if ( $r && 200 === $r['code'] && false !== stripos( $r['body'], '<urlset' ) || ( $r && 200 === $r['code'] && false !== stripos( $r['body'], '<sitemapindex' ) ) ) {
						$res['sitemap'] = home_url( $p );
						break;
					}
				}
			}
		}
		update_option( self::PROBE, $res, false );
		Nodebook_Node::flush();
		return $res;
	}

	/* ------------------------------------------------------------------ *
	 * The checks
	 * ------------------------------------------------------------------ */

	/** Group labels in display order. */
	public static function groups() {
		return array(
			'found'   => array( __( 'Get found on Google', 'nodebook' ), 'search' ),
			'ai'      => array( __( 'Show up in AI answers', 'nodebook' ), 'smile' ),
			'content' => array( __( 'Content', 'nodebook' ), 'file-text' ),
			'sell'    => self::sell_group(),
			'reach'   => array( __( 'Stay in touch', 'nodebook' ), 'mail' ),
			'site'    => array( __( 'Site basics', 'nodebook' ), 'shield' ),
		);
	}

	private static function sell_group() {
		$n = Nodebook_Niche::current();
		if ( 'shop' === $n ) {
			return array( __( 'Sell more', 'nodebook' ), 'target' );
		}
		if ( in_array( $n, array( 'rentals', 'services' ), true ) ) {
			return array( __( 'Get more bookings', 'nodebook' ), 'calendar' );
		}
		return array( __( 'Win more customers', 'nodebook' ), 'target' );
	}

	public static function marks() {
		$m = get_option( self::MARKS );
		return is_array( $m ) ? $m : array();
	}

	public static function mark( $key, $how ) {
		$m = self::marks();
		if ( 'undo' === $how ) {
			unset( $m[ $key ] );
		} elseif ( in_array( $how, array( 'done', 'skip' ), true ) ) {
			$m[ sanitize_key( $key ) ] = array( $how, time() );
		}
		update_option( self::MARKS, $m, false );
		Nodebook_Node::flush();
	}

	private static function plugin_on( $file ) {
		if ( in_array( $file, (array) get_option( 'active_plugins', array() ), true ) ) {
			return true;
		}
		return is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $file ] );
	}

	private static function install_url( $slug ) {
		return admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( $slug ) . '&TB_iframe=true' );
	}

	private static function search_install( $term ) {
		return admin_url( 'plugin-install.php?s=' . rawurlencode( $term ) . '&tab=search&type=term' );
	}

	/** Which SEO plugin is in charge, if any: [ name, settings url ]. */
	public static function seo_plugin() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return array( 'Yoast SEO', admin_url( 'admin.php?page=wpseo_dashboard' ) );
		}
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return array( 'Rank Math', admin_url( 'admin.php?page=rank-math' ) );
		}
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			return array( 'All in One SEO', admin_url( 'admin.php?page=aioseo' ) );
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return array( 'SEOPress', admin_url( 'admin.php?page=seopress-option' ) );
		}
		if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			return array( 'The SEO Framework', admin_url( 'admin.php?page=theseoframework-settings' ) );
		}
		return null;
	}

	private static function opt( $name, $key ) {
		$o = get_option( $name );
		return is_array( $o ) && isset( $o[ $key ] ) ? $o[ $key ] : null;
	}

	/** Search Console looks connected: Site Kit property, Rank Math analytics, or a verification tag on the home page. */
	private static function search_console( array $home ) {
		if ( '' !== (string) self::opt( 'googlesitekit_search-console_settings', 'propertyID' ) ) {
			return 'Site Kit';
		}
		if ( get_option( 'rank_math_google_analytic_profile' ) ) {
			return 'Rank Math';
		}
		if ( ! empty( $home['gsc_meta'] ) ) {
			return __( 'verification tag', 'nodebook' );
		}
		if ( '' !== (string) self::opt( 'wpseo', 'googleverify' ) ) {
			return 'Yoast SEO';
		}
		return '';
	}

	/** Posts and pages: counts and the newest date. */
	private static function content_stats() {
		global $wpdb;
		$cached = get_transient( self::STATS );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$p     = $wpdb->posts;
		$stats = array(
			'posts'      => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_type = 'post' AND post_status = 'publish'", $p ) ),
			'last_post'  => (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(post_date_gmt) FROM %i WHERE post_type = 'post' AND post_status = 'publish'", $p ) ),
			'no_image'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key = '_thumbnail_id' WHERE p.post_type = 'post' AND p.post_status = 'publish' AND m.meta_id IS NULL", $p, $wpdb->postmeta ) ),
			'thin'       => self::thin_pages(),
			'alt_empty'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i a LEFT JOIN %i m ON m.post_id = a.ID AND m.meta_key = '_wp_attachment_image_alt' WHERE a.post_type = 'attachment' AND a.post_mime_type LIKE %s AND a.post_parent > 0 AND ( m.meta_value IS NULL OR m.meta_value = '' )", $p, $wpdb->postmeta, 'image/%' ) ),
		);
		set_transient( self::STATS, $stats, 6 * HOUR_IN_SECONDS );
		return $stats;
	}

	/**
	 * Published pages and posts with fewer than ~120 words of their own text. Pages that a plugin fills in
	 * (shortcodes, shop and account pages, plugin blocks) are left out: their text is not in the editor.
	 *
	 * @return array[] ID, post_title, post_type
	 */
	public static function thin_pages() {
		global $wpdb;
		$skip = array( (int) get_option( 'wp_page_for_privacy_policy' ), (int) get_option( 'page_for_posts' ) );
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout', 'myaccount', 'terms' ) as $wc ) {
				$skip[] = (int) wc_get_page_id( $wc );
			}
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_type, post_content FROM %i WHERE post_type IN ('page','post') AND post_status = 'publish' AND CHAR_LENGTH(post_content) < 4000 ORDER BY post_type = 'page' DESC, menu_order ASC, ID ASC LIMIT 200", $wpdb->posts ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$html = (string) $r['post_content'];
			if ( in_array( (int) $r['ID'], $skip, true ) || preg_match( '/\[[a-z][a-z0-9_-]*[\s\]]/i', $html ) || preg_match( '#<!-- wp:(?!(?:paragraph|heading|list|list-item|image|quote|group|columns|column|buttons|button|separator|spacer|cover|media-text|table|gallery|freeform|html)[\s/])#', $html ) ) {
				continue;
			}
			if ( str_word_count( wp_strip_all_tags( $html ) ) < 120 ) {
				unset( $r['post_content'] );
				$out[] = $r;
			}
		}
		return $out;
	}

	/** Pages whose SEO plugin score is poor: [ count, plugin ]. */
	private static function weak_scores() {
		global $wpdb;
		if ( defined( 'WPSEO_VERSION' ) ) {
			return array( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i m INNER JOIN %i p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = '_yoast_wpseo_linkdex' AND m.meta_value <> '' AND CAST(m.meta_value AS UNSIGNED) < 41", $wpdb->postmeta, $wpdb->posts ) ), 'Yoast SEO' );
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return array( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i m INNER JOIN %i p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = 'rank_math_seo_score' AND m.meta_value <> '' AND CAST(m.meta_value AS UNSIGNED) < 50", $wpdb->postmeta, $wpdb->posts ) ), 'Rank Math' );
		}
		if ( defined( 'AIOSEO_VERSION' ) && self::table_exists( 'aioseo_posts' ) ) {
			return array( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i a INNER JOIN %i p ON p.ID = a.post_id AND p.post_status = %s WHERE a.seo_score > 0 AND a.seo_score < 50', $wpdb->prefix . 'aioseo_posts', $wpdb->posts, 'publish' ) ), 'All in One SEO' );
		}
		return array( 0, '' );
	}

	/** Newsletter tools: [ name, subscribers or null, last sent GMT or '' ]. */
	private static function newsletter() {
		global $wpdb;
		if ( defined( 'MAILPOET_VERSION' ) && self::table_exists( 'mailpoet_subscribers' ) ) {
			return array(
				'MailPoet',
				(int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s AND deleted_at IS NULL', $wpdb->prefix . 'mailpoet_subscribers', 'subscribed' ) ),
				self::table_exists( 'mailpoet_newsletters' ) ? (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(sent_at) FROM %i WHERE type IN ('standard','notification_history') AND status = 'sent'", $wpdb->prefix . 'mailpoet_newsletters' ) ) : '',
			);
		}
		foreach ( array(
			'Mailchimp'      => defined( 'MC4WP_VERSION' ) || class_exists( 'MailChimp_WooCommerce' ),
			'FluentCRM'      => defined( 'FLUENTCRM' ),
			'Groundhogg'     => defined( 'GROUNDHOGG_VERSION' ),
			'Newsletter'     => defined( 'NEWSLETTER_VERSION' ),
			'Brevo'          => defined( 'SIB_PLUGIN_VERSION' ) || class_exists( 'SIB_Manager' ),
			'Kit'            => defined( 'CONVERTKIT_PLUGIN_VERSION' ),
			'Jetpack Newsletter' => class_exists( 'Jetpack' ) && class_exists( 'Jetpack_Subscriptions' ),
		) as $name => $on ) {
			if ( $on ) {
				return array( $name, null, '' );
			}
		}
		return null;
	}

	private static function cache_plugin() {
		foreach ( array(
			'LiteSpeed Cache'   => defined( 'LSCWP_V' ),
			'WP Rocket'         => defined( 'WP_ROCKET_VERSION' ),
			'W3 Total Cache'    => defined( 'W3TC' ),
			'WP Super Cache'    => function_exists( 'wp_cache_phase2' ),
			'WP Fastest Cache'  => class_exists( 'WpFastestCache' ),
			'SiteGround Optimizer' => defined( 'SiteGround_Optimizer\VERSION' ) || class_exists( 'SiteGround_Optimizer\Loader\Loader' ),
			'Breeze'            => defined( 'BREEZE_VERSION' ),
			'Cache Enabler'     => class_exists( 'Cache_Enabler' ),
			'Hummingbird'       => defined( 'WPHB_VERSION' ),
		) as $name => $on ) {
			if ( $on ) {
				return $name;
			}
		}
		return defined( 'WP_CACHE' ) && WP_CACHE ? __( 'your host’s cache', 'nodebook' ) : '';
	}

	/**
	 * All checks for this site, in order of importance.
	 *
	 * @return array[] key, group, state (ok|todo|unknown), title, why, fix [label, url], weight (1–10),
	 *                 manual (can be marked done), detail (string), mark (done|skip|'')
	 */
	public static function checks() {
		$probe = self::last_probe();
		$seen  = ! empty( $probe['ok'] );
		$home  = $probe['pages']['home'] ?? array();
		$niche = Nodebook_Niche::current();
		$seo   = self::seo_plugin();
		$stats = self::content_stats();
		$woo   = class_exists( 'WooCommerce' );
		$c     = array();
		$add   = static function ( $key, $group, $state, $title, $why, $fix = null, $weight = 5, $manual = false, $detail = '' ) use ( &$c ) {
			$c[] = compact( 'key', 'group', 'state', 'title', 'why', 'fix', 'weight', 'manual', 'detail' );
		};
		$unseen = $seen ? 'todo' : 'unknown';

		/* Get found on Google */
		$add(
			'visible',
			'found',
			get_option( 'blog_public' ) ? 'ok' : 'todo',
			get_option( 'blog_public' ) ? __( 'Search engines may show your site', 'nodebook' ) : __( 'Search engines are told to stay away', 'nodebook' ),
			__( '“Discourage search engines” under Settings → Reading is on, so Google leaves your site out. Usually forgotten after launch.', 'nodebook' ),
			array( __( 'Fix in Reading settings', 'nodebook' ), admin_url( 'options-reading.php' ) ),
			10
		);
		$noindex = $seen && ! empty( $home['noindex'] );
		if ( $noindex && get_option( 'blog_public' ) ) {
			$add( 'noindex', 'found', 'todo', __( 'Your home page says “noindex”', 'nodebook' ), __( 'A robots meta tag on the home page asks Google not to list it. Check your SEO plugin’s settings for the front page.', 'nodebook' ), $seo ? array( __( 'Open', 'nodebook' ) . ' ' . $seo[0], $seo[1] ) : null, 10 );
		}
		$gsc = self::search_console( $home );
		$add(
			'search_console',
			'found',
			'' !== $gsc ? 'ok' : 'todo',
			'' !== $gsc
				/* translators: %s: how it is connected */
				? sprintf( __( 'Google Search Console is connected (%s)', 'nodebook' ), $gsc )
				: __( 'Connect Google Search Console', 'nodebook' ),
			__( 'Free from Google: which searches show your site, which pages get clicks, and problems Google finds. Site Kit by Google connects it in a few clicks. Verified another way? Mark it done.', 'nodebook' ),
			self::plugin_on( 'google-site-kit/google-site-kit.php' ) ? array( __( 'Set up in Site Kit', 'nodebook' ), admin_url( 'admin.php?page=googlesitekit-splash' ) ) : array( __( 'Get Site Kit by Google', 'nodebook' ), self::install_url( 'google-site-kit' ) ),
			9,
			true
		);
		$add(
			'sitemap',
			'found',
			! $seen ? 'unknown' : ( '' !== (string) ( $probe['sitemap'] ?? '' ) ? 'ok' : 'todo' ),
			'' !== (string) ( $probe['sitemap'] ?? '' ) ? __( 'Your sitemap is there', 'nodebook' ) : __( 'No sitemap found', 'nodebook' ),
			__( 'A sitemap lists your pages so Google finds new ones quickly. WordPress makes one by itself unless a plugin turned it off.', 'nodebook' ),
			$seo ? array( __( 'Open', 'nodebook' ) . ' ' . $seo[0], $seo[1] ) : null,
			6,
			false,
			(string) ( $probe['sitemap'] ?? '' )
		);
		$desc = $home['description'] ?? '';
		$add(
			'meta_description',
			'found',
			! $seen ? 'unknown' : ( '' !== $desc ? 'ok' : 'todo' ),
			'' !== $desc ? __( 'Your home page has a search description', 'nodebook' ) : __( 'Add a description for search results', 'nodebook' ),
			__( 'The two lines under your name in Google. Without one, Google picks random text from the page.', 'nodebook' ),
			$seo ? array( __( 'Open', 'nodebook' ) . ' ' . $seo[0], $seo[1] ) : array( __( 'Get an SEO plugin', 'nodebook' ), self::search_install( 'seo' ) ),
			7,
			false,
			$desc
		);
		$add(
			'seo_plugin',
			'found',
			$seo ? 'ok' : 'todo',
			$seo
				/* translators: %s: plugin name */
				? sprintf( __( '%s takes care of titles and descriptions', 'nodebook' ), $seo[0] )
				: __( 'No SEO plugin yet', 'nodebook' ),
			__( 'An SEO plugin (Yoast SEO, Rank Math, All in One SEO) sets titles, descriptions and sitemaps, and tells you per page what to improve. One is enough.', 'nodebook' ),
			$seo ? null : array( __( 'Choose one', 'nodebook' ), self::search_install( 'seo' ) ),
			6
		);

		/* AI answers */
		$blocked = (array) ( $probe['blocked'] ?? array() );
		$add(
			'ai_robots',
			'ai',
			! $seen ? 'unknown' : ( $blocked ? 'todo' : 'ok' ),
			$blocked
				/* translators: %s: list of crawlers */
				? sprintf( __( 'robots.txt blocks AI crawlers: %s', 'nodebook' ), implode( ', ', $blocked ) )
				: __( 'AI crawlers may read your site', 'nodebook' ),
			__( 'ChatGPT, Claude and Perplexity can only recommend you if their crawlers may read your pages. Blocked on purpose? Mark it “not for me”.', 'nodebook' ),
			array( __( 'See robots.txt', 'nodebook' ), home_url( '/robots.txt' ) ),
			8
		);
		$add(
			'llms_txt',
			'ai',
			! $seen ? 'unknown' : ( ! empty( $probe['llms'] ) ? 'ok' : 'todo' ),
			! empty( $probe['llms'] ) ? __( 'You have an llms.txt', 'nodebook' ) : __( 'Add an llms.txt', 'nodebook' ),
			__( 'A short file that tells AI tools what your site is about and which pages matter most. Yoast SEO, Rank Math and All in One SEO can make it with one switch.', 'nodebook' ),
			$seo ? array( __( 'Open', 'nodebook' ) . ' ' . $seo[0], $seo[1] ) : array( __( 'Get Website LLMs.txt', 'nodebook' ), self::install_url( 'website-llms-txt' ) ),
			5
		);
		$schema = (array) ( $home['schema'] ?? array() );
		$who    = array_intersect( $schema, array( 'Organization', 'LocalBusiness', 'Corporation', 'Store', 'OnlineStore', 'ProfessionalService', 'LodgingBusiness', 'RealEstateAgent', 'MedicalBusiness', 'HealthAndBeautyBusiness', 'Restaurant', 'Person' ) );
		$add(
			'schema_org',
			'ai',
			! $seen ? 'unknown' : ( $who ? 'ok' : 'todo' ),
			$who ? __( 'Search engines and AI know who you are', 'nodebook' ) : __( 'Tell machines who you are', 'nodebook' ),
			__( 'Structured data (schema) on your home page says your business name, logo, address and contact details in a way Google and AI tools read directly. SEO plugins add it once you fill in your business details.', 'nodebook' ),
			$seo ? array( __( 'Open', 'nodebook' ) . ' ' . $seo[0], $seo[1] ) : null,
			6,
			false,
			$schema ? implode( ', ', array_slice( $schema, 0, 6 ) ) : ''
		);
		$ai = self::ai_visits( 30 );
		$add(
			'ai_visits',
			'ai',
			$ai['total'] ? 'ok' : 'unknown',
			$ai['total']
				/* translators: %s: number of visits */
				? sprintf( _n( 'AI crawlers read your site %s time in 30 days', 'AI crawlers read your site %s times in 30 days', $ai['total'], 'nodebook' ), number_format_i18n( $ai['total'] ) )
				: __( 'No AI crawler visits seen yet', 'nodebook' ),
			__( 'Nodebook notes visits from ChatGPT, Claude, Perplexity and other AI crawlers. A page cache can hide some of them.', 'nodebook' ),
			null,
			2
		);

		/* Content */
		$days = $stats['last_post'] ? (int) floor( ( time() - strtotime( $stats['last_post'] . ' UTC' ) ) / DAY_IN_SECONDS ) : null;
		if ( ! $stats['posts'] ) {
			$add( 'articles', 'content', 'todo', __( 'Write your first article', 'nodebook' ), self::article_idea( $niche ), array( __( 'Write a post', 'nodebook' ), admin_url( 'post-new.php' ) ), 7 );
		} else {
			$add(
				'fresh',
				'content',
				$days <= 45 ? 'ok' : 'todo',
				$days <= 45
					/* translators: %s: number of days */
					? sprintf( _n( 'Last article %s day ago', 'Last article %s days ago', $days, 'nodebook' ), number_format_i18n( $days ) )
					/* translators: %s: number of days */
					: sprintf( __( 'Nothing new for %s days', 'nodebook' ), number_format_i18n( $days ) ),
				__( 'Sites that publish regularly get crawled more often, and fresh answers get picked up by AI tools. One good article a month is plenty.', 'nodebook' ) . ' ' . self::article_idea( $niche ),
				array( __( 'Write a post', 'nodebook' ), admin_url( 'post-new.php' ) ),
				6
			);
		}
		$thin = $stats['thin'];
		$add(
			'thin',
			'content',
			count( $thin ) < 3 ? 'ok' : 'todo',
			count( $thin ) < 3 ? __( 'Your pages have enough to say', 'nodebook' ) : sprintf(
				/* translators: %s: number of pages */
				__( '%s pages have very little text', 'nodebook' ),
				number_format_i18n( count( $thin ) )
			),
			__( 'Pages with only a few lines rarely rank and give AI tools nothing to quote. Add what people ask you about: prices, how it works, what is included.', 'nodebook' ),
			$thin ? array( __( 'Edit', 'nodebook' ) . ' “' . wp_trim_words( $thin[0]['post_title'], 6 ) . '”', get_edit_post_link( (int) $thin[0]['ID'], 'raw' ) ) : null,
			4,
			false,
			implode( ', ', array_map( static function ( $r ) { return '' !== $r['post_title'] ? $r['post_title'] : '#' . $r['ID']; }, array_slice( $thin, 0, 5 ) ) ) // phpcs:ignore Generic.Functions.OpeningFunctionBraceKernighanRitchie.ContentAfterBrace
		);
		if ( $stats['posts'] ) {
			$add(
				'images',
				'content',
				$stats['no_image'] ? 'todo' : 'ok',
				$stats['no_image']
					/* translators: %s: number of posts */
					? sprintf( _n( '%s article has no featured image', '%s articles have no featured image', $stats['no_image'], 'nodebook' ), number_format_i18n( $stats['no_image'] ) )
					: __( 'Every article has a featured image', 'nodebook' ),
				__( 'The featured image is what people see when your article is shared, and in Google Discover.', 'nodebook' ),
				array( __( 'Go to posts', 'nodebook' ), admin_url( 'edit.php' ) ),
				3
			);
		}
		$add(
			'alt',
			'content',
			$stats['alt_empty'] > 5 ? 'todo' : 'ok',
			$stats['alt_empty'] > 5
				/* translators: %s: number of images */
				? sprintf( __( '%s images have no description (alt text)', 'nodebook' ), number_format_i18n( $stats['alt_empty'] ) )
				: __( 'Your images are described', 'nodebook' ),
			__( 'Alt text tells Google Images, AI tools and screen readers what a picture shows.', 'nodebook' ),
			array( __( 'Open Media', 'nodebook' ), admin_url( 'upload.php?mode=list' ) ),
			2
		);
		list( $weak, $by ) = self::weak_scores();
		if ( $by ) {
			$add(
				'scores',
				'content',
				$weak ? 'todo' : 'ok',
				$weak
					/* translators: 1: number of pages, 2: SEO plugin */
					? sprintf( _n( '%1$s page has a weak score in %2$s', '%1$s pages have a weak score in %2$s', $weak, 'nodebook' ), number_format_i18n( $weak ), $by )
					/* translators: %s: SEO plugin */
					: sprintf( __( 'No weak scores in %s', 'nodebook' ), $by ),
				__( 'Your SEO plugin rated these red. Its tips per page are usually quick wins: a focus phrase, a better title, a description.', 'nodebook' ),
				array( __( 'See pages', 'nodebook' ), admin_url( 'edit.php?post_type=page' ) ),
				4
			);
		}

		/* Selling: depends on the kind of business */
		self::sell_checks( $add, $niche, $woo, $home );

		/* Stay in touch */
		$news = self::newsletter();
		$subs = (int) Nodebook_Contacts::query(
			array(
				'email_status' => 'subscribed',
				'per_page'     => 1,
				'scope'        => false,
			)
		)['total'];
		if ( $news ) {
			$sent    = $news[2] ? (int) floor( ( time() - strtotime( $news[2] . ' UTC' ) ) / DAY_IN_SECONDS ) : null;
			$state   = null === $news[1] ? 'ok' : ( null !== $sent && $sent <= 60 ? 'ok' : 'todo' );
			$add(
				'newsletter',
				'reach',
				$state,
				'ok' === $state
					/* translators: %s: newsletter tool */
					? sprintf( __( 'You keep in touch with %s', 'nodebook' ), $news[0] )
					: ( 0 === $news[1]
						/* translators: %s: newsletter tool */
						? sprintf( __( '%s has no subscribers yet: add a signup form', 'nodebook' ), $news[0] )
						: ( null === $sent
						/* translators: 1: number of subscribers, 2: tool */
						? sprintf( _n( '%1$s subscriber in %2$s has never had a newsletter', '%1$s subscribers in %2$s have never had a newsletter', (int) $news[1], 'nodebook' ), number_format_i18n( (int) $news[1] ), $news[0] )
						/* translators: %s: number of days */
						: sprintf( __( 'Your last newsletter went out %s days ago', 'nodebook' ), number_format_i18n( $sent ) ) ) ),
				__( 'People who said yes to your emails forget you if they never hear from you. A short update every month or two keeps them coming back.', 'nodebook' ),
				'MailPoet' === $news[0] ? array( __( 'Open MailPoet', 'nodebook' ), admin_url( 'admin.php?page=mailpoet-newsletters' ) ) : null,
				5
			);
		} else {
			$add(
				'newsletter',
				'reach',
				$subs >= 10 ? 'todo' : 'ok',
				$subs >= 10
					/* translators: %s: number of contacts */
					? sprintf( __( '%s contacts want your emails, but you have no newsletter tool', 'nodebook' ), number_format_i18n( $subs ) )
					: __( 'Start collecting email subscribers', 'nodebook' ),
				__( 'A newsletter is the cheapest way to bring people back. Export the “Email subscribers” segment, or install MailPoet to send from WordPress.', 'nodebook' ),
				array( __( 'Get MailPoet', 'nodebook' ), self::install_url( 'mailpoet' ) ),
				$subs >= 10 ? 5 : 2,
				$subs < 10
			);
		}
		$og = ! empty( $home['og_image'] );
		$add(
			'share',
			'reach',
			! $seen ? 'unknown' : ( $og ? 'ok' : 'todo' ),
			$og ? __( 'Your links look good when shared', 'nodebook' ) : __( 'Shared links show no picture', 'nodebook' ),
			__( 'WhatsApp, Facebook, LinkedIn and Slack show the image from your Open Graph tags. Without one your link looks bare. SEO plugins add it.', 'nodebook' ),
			$seo ? array( __( 'Open', 'nodebook' ) . ' ' . $seo[0], $seo[1] ) : null,
			3
		);

		/* Site basics */
		$analytics = ( $seen && ( ! empty( $home['analytics'] ) || ! empty( $home['gtm'] ) ) ) || '' !== (string) self::opt( 'googlesitekit_analytics-4_settings', 'measurementID' );
		$add(
			'analytics',
			'site',
			$analytics ? 'ok' : $unseen,
			$analytics ? __( 'Visitor statistics are on', 'nodebook' ) : __( 'No visitor statistics found', 'nodebook' ),
			__( 'Nodebook follows the people you know; Google Analytics (or any statistics tool) counts everyone, including where anonymous visitors come from.', 'nodebook' ),
			self::plugin_on( 'google-site-kit/google-site-kit.php' ) ? array( __( 'Set up in Site Kit', 'nodebook' ), admin_url( 'admin.php?page=googlesitekit-splash' ) ) : array( __( 'Get Site Kit by Google', 'nodebook' ), self::install_url( 'google-site-kit' ) ),
			4,
			true
		);
		$cache = self::cache_plugin();
		$add(
			'speed',
			'site',
			'' !== $cache ? 'ok' : 'todo',
			'' !== $cache
				/* translators: %s: cache plugin */
				? sprintf( __( 'Pages are cached (%s)', 'nodebook' ), $cache )
				: __( 'Make your site faster with a cache', 'nodebook' ),
			__( 'Fast pages rank better and lose fewer visitors. A cache plugin is the biggest win for the least effort. Your host may already do this: then mark it done.', 'nodebook' ),
			array( __( 'Find a cache plugin', 'nodebook' ), self::search_install( 'cache' ) ),
			4,
			true
		);
		$missing = self::missing( 30 );
		$lost    = array_sum( $missing );
		$add(
			'missing',
			'site',
			$lost >= 5 ? 'todo' : 'ok',
			$lost >= 5
				/* translators: %s: number of visits */
				? sprintf( __( '%s visits ended on a missing page', 'nodebook' ), number_format_i18n( $lost ) )
				: __( 'People find the pages they look for', 'nodebook' ),
			__( 'Old links, typos or moved pages. Send them to the right page with a redirect.', 'nodebook' ),
			self::plugin_on( 'redirection/redirection.php' ) ? array( __( 'Open Redirection', 'nodebook' ), admin_url( 'tools.php?page=redirection.php&sub=404s' ) ) : array( __( 'Get Redirection', 'nodebook' ), self::install_url( 'redirection' ) ),
			4,
			false,
			implode( ', ', array_slice( array_keys( $missing ), 0, 4 ) )
		);
		$https = 0 === strpos( home_url(), 'https://' );
		$add( 'https', 'site', $https ? 'ok' : 'todo', $https ? __( 'Your site is secure (https)', 'nodebook' ) : __( 'Your site runs without https', 'nodebook' ), __( 'Browsers mark http sites as “not secure” and Google ranks them lower. Most hosts give you a free certificate.', 'nodebook' ), array( __( 'General settings', 'nodebook' ), admin_url( 'options-general.php' ) ), 9 );
		$tag = trim( (string) get_option( 'blogdescription' ) );
		$add( 'tagline', 'site', '' !== $tag && 'Just another WordPress site' !== $tag ? 'ok' : 'todo', __( 'Site tagline', 'nodebook' ), __( 'Your tagline shows up in search results and when your site is shared. Say in a few words what you do and where.', 'nodebook' ), array( __( 'General settings', 'nodebook' ), admin_url( 'options-general.php' ) ), 3 );
		$add( 'permalinks', 'site', '' !== (string) get_option( 'permalink_structure' ) ? 'ok' : 'todo', __( 'Readable page addresses', 'nodebook' ), __( 'Addresses like /?p=123 say nothing to people or search engines. Choose “Post name” under Settings → Permalinks.', 'nodebook' ), array( __( 'Permalinks', 'nodebook' ), admin_url( 'options-permalink.php' ) ), 7 );
		$priv = (int) get_option( 'wp_page_for_privacy_policy' );
		$add( 'privacy', 'site', $priv && 'publish' === get_post_status( $priv ) ? 'ok' : 'todo', __( 'A published privacy policy', 'nodebook' ), __( 'Required when you collect contact details, and checked by Google before you can advertise.', 'nodebook' ), array( __( 'Privacy settings', 'nodebook' ), admin_url( 'options-privacy.php' ) ), 5 );
		$add( 'icon', 'site', get_option( 'site_icon' ) ? 'ok' : 'todo', __( 'A site icon', 'nodebook' ), __( 'The little logo in browser tabs, bookmarks and Google’s mobile results.', 'nodebook' ), array( __( 'Set it in the Customizer', 'nodebook' ), admin_url( 'customize.php?autofocus[section]=title_tagline' ) ), 2 );

		// Marks: done (manual checks) and "not for me".
		$marks = self::marks();
		foreach ( $c as &$x ) {
			$x['mark'] = isset( $marks[ $x['key'] ] ) ? $marks[ $x['key'] ][0] : '';
			if ( 'done' === $x['mark'] && 'ok' !== $x['state'] ) {
				$x['state'] = 'ok';
			}
		}
		unset( $x );
		usort(
			$c,
			static function ( $a, $b ) {
				return $b['weight'] <=> $a['weight'];
			}
		);
		return (array) apply_filters( 'nodebook_growth_checks', $c );
	}

	/** A first article idea that fits the business. */
	private static function article_idea( $niche ) {
		$ideas = array(
			'shop'       => __( 'Idea: a buying guide (“How to choose…”) for your best-selling product.', 'nodebook' ),
			'rentals'    => __( 'Idea: “10 things to do near us” or a local guide guests can save.', 'nodebook' ),
			'realestate' => __( 'Idea: a neighbourhood guide or “What buying here really costs”.', 'nodebook' ),
			'services'   => __( 'Idea: answer the question every new client asks you first.', 'nodebook' ),
		);
		return $ideas[ $niche ] ?? __( 'Idea: answer the question people ask you most, in full.', 'nodebook' );
	}

	/** Checks for the way this business sells: shop, bookings, local services, or leads. */
	private static function sell_checks( callable $add, $niche, $woo, array $home ) {
		global $wpdb;
		if ( $woo ) {
			$mc = (int) get_option( 'gla_merchant_id' );
			$add(
				'merchant_center',
				'sell',
				$mc ? 'ok' : 'todo',
				$mc ? __( 'Your products are in Google Merchant Center', 'nodebook' ) : __( 'Show your products on Google Shopping', 'nodebook' ),
				__( 'With Merchant Center your products can appear in Google’s Shopping tab, image search and YouTube, for free. Google for WooCommerce connects it. Using another feed plugin? Mark it done.', 'nodebook' ),
				self::plugin_on( 'google-listings-and-ads/google-listings-and-ads.php' ) ? array( __( 'Finish setup', 'nodebook' ), admin_url( 'admin.php?page=wc-admin&path=/google/start' ) ) : array( __( 'Get Google for WooCommerce', 'nodebook' ), self::install_url( 'google-listings-and-ads' ) ),
				8,
				true
			);
			$fb = (bool) get_option( 'wc_facebook_access_token' );
			$add(
				'meta_catalog',
				'sell',
				$fb ? 'ok' : 'todo',
				$fb ? __( 'Your catalog is on Facebook and Instagram', 'nodebook' ) : __( 'Sell on Facebook and Instagram', 'nodebook' ),
				__( 'Connect your products to Meta so you can tag them in posts and run shopping ads. Not your audience? Mark it “not for me”.', 'nodebook' ),
				self::plugin_on( 'facebook-for-woocommerce/facebook-for-woocommerce.php' ) ? array( __( 'Connect', 'nodebook' ), admin_url( 'admin.php?page=wc-facebook' ) ) : array( __( 'Get Facebook for WooCommerce', 'nodebook' ), self::install_url( 'facebook-for-woocommerce' ) ),
				4
			);
			$p       = $wpdb->posts;
			$no_img  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key = '_thumbnail_id' WHERE p.post_type = 'product' AND p.post_status = 'publish' AND ( m.meta_id IS NULL OR m.meta_value = '' OR m.meta_value = '0' )", $p, $wpdb->postmeta ) );
			$no_desc = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_type = 'product' AND post_status = 'publish' AND CHAR_LENGTH(post_content) < 200 AND CHAR_LENGTH(post_excerpt) < 80", $p ) );
			$add(
				'products',
				'sell',
				$no_img || $no_desc ? 'todo' : 'ok',
				$no_img || $no_desc
					/* translators: 1: products without photo, 2: products without description */
					? sprintf( __( 'Products to finish: %1$s without a photo, %2$s with almost no description', 'nodebook' ), number_format_i18n( $no_img ), number_format_i18n( $no_desc ) )
					: __( 'Every product has a photo and a description', 'nodebook' ),
				__( 'Photos and real descriptions sell, and Google Shopping rejects products without them.', 'nodebook' ),
				array( __( 'Go to products', 'nodebook' ), admin_url( 'edit.php?post_type=product' ) ),
				6
			);
			$reviews = 'yes' === get_option( 'woocommerce_enable_reviews', 'yes' );
			$ask     = 'yes' === get_option( 'ivole_enable' );
			$add(
				'reviews',
				'sell',
				$reviews && $ask ? 'ok' : 'todo',
				! $reviews ? __( 'Product reviews are switched off', 'nodebook' ) : ( $ask ? __( 'Buyers are asked for a review', 'nodebook' ) : __( 'Ask buyers for a review', 'nodebook' ) ),
				__( 'Reviews sell, and stars can show up in Google. Customer Reviews for WooCommerce emails buyers a few days after delivery. Asking another way? Mark it done.', 'nodebook' ),
				! $reviews ? array( __( 'WooCommerce settings', 'nodebook' ), admin_url( 'admin.php?page=wc-settings&tab=products' ) ) : ( self::plugin_on( 'customer-reviews-woocommerce/ivole.php' ) ? array( __( 'Turn on review reminders', 'nodebook' ), admin_url( 'admin.php?page=cr-reviews-settings' ) ) : array( __( 'Get Customer Reviews', 'nodebook' ), self::install_url( 'customer-reviews-woocommerce' ) ) ),
				5,
				true
			);
		}
		if ( in_array( $niche, array( 'rentals', 'services', 'realestate', 'general' ), true ) && ! $woo || in_array( $niche, array( 'rentals', 'services' ), true ) ) {
			$add(
				'business_profile',
				'sell',
				'todo',
				__( 'Claim your Google Business Profile', 'nodebook' ),
				__( 'Your free listing on Google Maps and in local search, with reviews, opening hours and photos. For many local businesses it brings more visits than the website. Already done? Mark it done.', 'nodebook' ),
				array( __( 'Open Google Business Profile', 'nodebook' ), 'https://www.google.com/business/' ),
				7,
				true
			);
			$add(
				'google_reviews',
				'sell',
				'todo',
				__( 'Ask happy customers for a Google review', 'nodebook' ),
				__( 'Reviews decide which business people call. Send your review link right after a good experience: Nodebook’s message templates make it one tap.', 'nodebook' ),
				array( __( 'Add a review template', 'nodebook' ), Nodebook_Admin::url( 'nodebook-settings' ) . '#nb-templates' ),
				5,
				true
			);
		}
		if ( in_array( $niche, array( 'rentals', 'services' ), true ) ) {
			$booking = false;
			foreach ( Nodebook_Bookings::integrations() as $int ) {
				if ( call_user_func( $int[1] ) ) {
					$booking = $int[0];
					break;
				}
			}
			$add(
				'booking',
				'sell',
				$booking ? 'ok' : 'todo',
				$booking
					/* translators: %s: booking plugin */
					? sprintf( __( 'People can book online (%s)', 'nodebook' ), $booking )
					: __( 'Let people book online', 'nodebook' ),
				__( 'Many people book late in the evening, when you cannot answer. Online booking turns those visits into appointments.', 'nodebook' ),
				$booking ? null : array( __( 'Find a booking plugin', 'nodebook' ), self::search_install( 'booking' ) ),
				6,
				true
			);
		}
		// Every site: a way to get in touch that Nodebook captures.
		$forms = 0;
		foreach ( Nodebook_Forms::integrations() as $key => $int ) {
			if ( 'nodebook' !== $key && call_user_func( $int[1] ) ) {
				++$forms;
			}
		}
		$captured = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE type = 'form' LIMIT 1", Nodebook_Activities::table() ) );
		$add(
			'contact_form',
			'sell',
			$captured ? 'ok' : 'todo',
			$captured ? __( 'Your contact form brings in leads', 'nodebook' ) : __( 'No form has sent a contact yet', 'nodebook' ),
			$forms
				? __( 'A form plugin is active, but nothing came in yet. Is the form on your contact page and visible on mobile?', 'nodebook' )
				: __( 'Visitors who are not ready to buy still leave an email when you ask. Put [nodebook_form] on your contact page.', 'nodebook' ),
			array( __( 'Capture settings', 'nodebook' ), Nodebook_Admin::url( 'nodebook-settings' ) . '#nb-capture' ),
			$woo ? 3 : 7
		);
	}

	/* ------------------------------------------------------------------ *
	 * Summary for Node
	 * ------------------------------------------------------------------ */

	/** The open items, most important first, without the ones marked "not for me". */
	public static function todo() {
		if ( ! self::on() ) {
			return array();
		}
		return array_values(
			array_filter(
				self::checks(),
				static function ( $x ) {
					return 'todo' === $x['state'] && 'skip' !== $x['mark'];
				}
			)
		);
	}

	/** done / total (not counting "not for me" and unknown). */
	public static function score( array $checks ) {
		$done  = 0;
		$total = 0;
		foreach ( $checks as $x ) {
			if ( 'skip' === $x['mark'] || 'unknown' === $x['state'] ) {
				continue;
			}
			++$total;
			if ( 'ok' === $x['state'] ) {
				++$done;
			}
		}
		return array( $done, $total );
	}
}
