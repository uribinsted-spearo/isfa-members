<?php
/**
 * Main plugin bootstrap.
 *
 * @package ISFA_Members
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads the plugin's modules once WordPress and WooCommerce are ready.
 */
final class ISFA_Plugin {

	/**
	 * Single instance.
	 *
	 * @var ISFA_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the single instance.
	 *
	 * @return ISFA_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks the plugin in.
	 */
	private function __construct() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'notice_missing_woocommerce' ) );
			return;
		}
		// Modules (member record, expiry engine, admin screens, ManyChat sync) are added here in phase 1.
	}

	/**
	 * Shows an admin notice when WooCommerce is not active.
	 */
	public function notice_missing_woocommerce() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'ISFA Members requires WooCommerce to be active.', 'isfa-members' ) . '</p></div>';
	}

	/**
	 * Runs on activation. Schedules nothing and changes no data yet.
	 */
	public static function activate() {
		update_option( 'isfa_members_version', ISFA_MEMBERS_VERSION );
	}

	/**
	 * Runs on deactivation: clears scheduled events. Member data is kept.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'isfa_members_daily' );
	}
}
