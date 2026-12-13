<?php
/**
 * Plugin Name:       ISFA Members
 * Description:       Membership management for ISFA: member records, expiry and renewals, staff screens and ManyChat sync.
 * Version:           0.0.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            BNS Web Marketing
 * Text Domain:       isfa-members
 * Domain Path:       /languages
 *
 * @package ISFA_Members
 */

defined( 'ABSPATH' ) || exit;

define( 'ISFA_MEMBERS_VERSION', '0.0.1' );
define( 'ISFA_MEMBERS_FILE', __FILE__ );
define( 'ISFA_MEMBERS_DIR', plugin_dir_path( __FILE__ ) );
define( 'ISFA_MEMBERS_URL', plugin_dir_url( __FILE__ ) );

/**
 * Outgoing messages (ManyChat, email) stay off unless this constant is set to true in wp-config.php.
 * On staging it must stay false: staging holds a copy of real member data.
 */
if ( ! defined( 'ISFA_MEMBERS_SEND_ENABLED' ) ) {
	define( 'ISFA_MEMBERS_SEND_ENABLED', false );
}

require_once ISFA_MEMBERS_DIR . 'includes/class-isfa-plugin.php';

register_activation_hook( __FILE__, array( 'ISFA_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ISFA_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'ISFA_Plugin', 'instance' ) );
