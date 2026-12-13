<?php
/**
 * WP-CLI commands: build member records from past orders, and undo that.
 *
 * @package ISFA_Members
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manage ISFA member records.
 */
final class ISFA_CLI {

	/**
	 * Builds join and expiry dates from past paid membership orders, oldest first.
	 * Runs as a dry run unless --apply is given.
	 *
	 * ## OPTIONS
	 *
	 * [--apply]
	 * : Write the results. Without it nothing is changed.
	 *
	 * ## EXAMPLES
	 *
	 *     wp isfa backfill
	 *     wp isfa backfill --apply
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function backfill( $args, $assoc_args ) {
		$apply = ! empty( $assoc_args['apply'] );
		if ( empty( ISFA_Membership::product_ids() ) ) {
			WP_CLI::error( 'No membership products set. Set them under חברי עמותה ← הגדרות first.' );
		}

		$engine   = new ISFA_Membership();
		$expiries = array();
		$orders   = 0;
		$no_user  = 0;
		$page     = 1;

		do {
			$batch = wc_get_orders(
				array(
					'status'  => array( 'wc-completed', 'wc-processing' ),
					'orderby' => 'date',
					'order'   => 'ASC',
					'limit'   => 100,
					'paged'   => $page,
				)
			);
			foreach ( $batch as $order ) {
				$amount = ISFA_Membership::membership_amount( $order );
				if ( $amount <= 0 || $order->get_meta( ISFA_Membership::ORDER_META_APPLIED ) ) {
					continue;
				}
				$user_id = ISFA_Membership::user_for_order( $order );
				if ( ! $user_id ) {
					++$no_user;
					continue;
				}
				++$orders;
				if ( $apply ) {
					$engine->apply_order( $order->get_id() );
					continue;
				}
				$paid             = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();
				$paid_on          = new DateTimeImmutable( $paid->date( 'Y-m-d' ), wp_timezone() );
				$current          = isset( $expiries[ $user_id ] ) ? $expiries[ $user_id ] : ( new ISFA_Member( $user_id ) )->expiry_date();
				$expiries[ $user_id ] = ISFA_Member::extended_expiry( $current, $paid_on );
			}
			++$page;
		} while ( count( $batch ) === 100 );

		WP_CLI::log( sprintf( 'Membership orders: %d. Orders without a user account (skipped): %d.', $orders, $no_user ) );
		if ( $apply ) {
			WP_CLI::success( 'Member records updated.' );
			return;
		}
		$counts = array_fill_keys( array_keys( ISFA_Member::status_labels() ), 0 );
		foreach ( $expiries as $expiry ) {
			++$counts[ ISFA_Member::status_for( $expiry ) ];
		}
		foreach ( $counts as $status => $count ) {
			WP_CLI::log( sprintf( '  %-9s %d', $status, $count ) );
		}
		WP_CLI::log( sprintf( 'Members: %d. Dry run: nothing was changed. Run with --apply to write.', count( $expiries ) ) );
	}

	/**
	 * Deletes every isfa_* member field and order marker, undoing backfill. For staging.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function reset( $args, $assoc_args ) {
		WP_CLI::confirm( 'Delete all ISFA member fields and order markers?', $assoc_args );
		global $wpdb;
		$users = $wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'isfa\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$keys  = array( ISFA_Membership::ORDER_META_APPLIED, ISFA_Membership::ORDER_META_PREV_EXPIRY, ISFA_Membership::ORDER_META_NEW_EXPIRY );
		$in    = "'" . implode( "','", array_map( 'esc_sql', $keys ) ) . "'";
		$posts = $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ($in)" ); // phpcs:ignore WordPress.DB
		$hpos  = 0;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'wc_orders_meta' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$hpos = $wpdb->query( "DELETE FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key IN ($in)" ); // phpcs:ignore WordPress.DB
		}
		wp_cache_flush();
		WP_CLI::success( sprintf( 'Deleted %d user fields, %d + %d order markers.', $users, $posts, $hpos ) );
	}
}
