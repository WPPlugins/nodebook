<?php
/**
 * Plugin Name:       Nodebook
 * Plugin URI:        https://nodeandcompany.com/nodebook/
 * Description:       Customer journeys for WordPress. See where every lead and customer came from, what they read, when they come back and what they bought. Captures form submissions and WooCommerce orders as contacts, with alerts, a journey report, segments and CSV import/export.
 * Version:           1.38.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            NODE & CO.
 * Author URI:        https://www.nodeandcompany.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nodebook
 * WC requires at least: 7.0
 * WC tested up to: 11.3
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

define( 'NODEBOOK_VERSION', '1.38.2' );
define( 'NODEBOOK_DB_VERSION', '1.18.0' );
define( 'NODEBOOK_FILE', __FILE__ );
define( 'NODEBOOK_DIR', plugin_dir_path( __FILE__ ) );
define( 'NODEBOOK_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'Nodebook_' ) ) {
			return;
		}
		$slug = strtolower( str_replace( '_', '-', $class ) );
		foreach ( array( 'includes/', 'includes/admin/', 'includes/integrations/', 'includes/modules/' ) as $dir ) {
			$file = NODEBOOK_DIR . $dir . 'class-' . $slug . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
				return;
			}
		}
	}
);

/**
 * URL of a bundled asset: the minified copy next to it, or the readable source when SCRIPT_DEBUG is on.
 *
 * @param string $path Path under assets/, e.g. 'css/admin.css'.
 */
function nodebook_asset( $path ) {
	if ( ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ) {
		$min = preg_replace( '/\.(css|js)$/', '.min.$1', $path );
		if ( is_readable( NODEBOOK_DIR . 'assets/' . $min ) ) {
			$path = $min;
		}
	}
	return NODEBOOK_URL . 'assets/' . $path;
}

register_activation_hook( __FILE__, array( 'Nodebook_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Nodebook_Install', 'deactivate' ) );

// Declare WooCommerce High-Performance Order Storage compatibility.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		Nodebook_Install::maybe_upgrade();

		Nodebook_Forms::init();
		Nodebook_Registrations::init();
		Nodebook_Woocommerce::init();
		Nodebook_Bookings::init();
		Nodebook_Inbound::init();
		Nodebook_Tracker::init();
		Nodebook_Crm_Only::init();
		Nodebook_Shortcode::init();
		Nodebook_Blocks::init();
		Nodebook_Email::init();
		Nodebook_Privacy::init();
		Nodebook_Cron::init();
		Nodebook_Alerts::init();
		Nodebook_Team::init();
		Nodebook_Repair::init();
		Nodebook_Props::init();
		Nodebook_Followup::init();
		Nodebook_Tasks::init();
		Nodebook_Recipes::init();
		Nodebook_Reviews::init();
		Nodebook_Sync::init();
		Nodebook_Mentions::init();
		Nodebook_Outbox::init();
		Nodebook_Insights::init();
		Nodebook_Deals::init();
		Nodebook_Node::init();
		Nodebook_Growth::init();
		Nodebook_App::init();
		Nodebook_Desktop::init();
		Nodebook_Modules::init();

		if ( is_admin() ) {
			Nodebook_Admin::init();
			Nodebook_Admin_Sync::init();
		}

		/**
		 * Fires once Nodebook is loaded. Add-ons hook in here.
		 */
		do_action( 'nodebook_loaded' );
	}
);

/**
 * Public helper: capture a contact from any source.
 *
 * Example: nodebook_capture( array( 'email' => 'a@b.com', 'first_name' => 'Ana' ), 'My form' );
 *
 * @param array  $data   Contact fields (see Nodebook_Fields::contact()). Unknown keys are stored as custom fields.
 * @param string $source Where the contact came from.
 * @return int Contact ID, or 0 when the data had no email or phone.
 */
function nodebook_capture( array $data, $source = '' ) {
	return Nodebook_Capture::capture( $data, $source );
}

/**
 * Public helper: record a custom event for a contact ("webinar_attended", "trial_started").
 *
 * Example: nodebook_track( 'ana@example.com', 'webinar_attended', array( 'value' => 'Villa investing 101' ) );
 *
 * @param int|string|array $who  Contact ID, email address or contact data.
 * @param string           $name Event name.
 * @param array            $args value, label, url, data, at, once, create, source (see Nodebook_Events::track()).
 * @return int Timeline entry ID, or 0.
 */
function nodebook_track( $who, $name, array $args = array() ) {
	return Nodebook_Events::track( $who, $name, $args );
}
