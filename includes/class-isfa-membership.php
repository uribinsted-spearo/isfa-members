<?php
/**
 * Membership engine: turns paid WooCommerce orders into membership periods, and refreshes statuses daily.
 *
 * @package ISFA_Members
 */

defined( 'ABSPATH' ) || exit;

/**
 * Applies membership orders to member records.
 */
final class ISFA_Membership {

	const OPTION_PRODUCT_IDS = 'isfa_membership_product_ids';
	const CRON_HOOK          = 'isfa_members_daily';

	const ORDER_META_APPLIED     = '_isfa_membership_applied';
	const ORDER_META_PREV_EXPIRY = '_isfa_prev_expiry';
	const ORDER_META_NEW_EXPIRY  = '_isfa_new_expiry';

	/**
	 * Hooks in.
	 */
	public function __construct() {
		add_action( 'woocommerce_order_status_processing', array( $this, 'apply_order' ) );
		add_action( 'woocommerce_order_status_completed', array( $this, 'apply_order' ) );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'revert_order' ) );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'revert_order' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'refresh_all_statuses' ) );
	}

	/**
	 * Membership product IDs, from the settings screen.
	 *
	 * @return int[]
	 */
	public static function product_ids() {
		$ids = get_option( self::OPTION_PRODUCT_IDS, array() );
		return array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
	}

	/**
	 * Total paid for membership products in an order. 0 when the order has none.
	 *
	 * @param WC_Order $order Order.
	 * @return float
	 */
	public static function membership_amount( $order ) {
		$ids = self::product_ids();
		if ( empty( $ids ) ) {
			return 0.0;
		}
		$total = 0.0;
		$found = false;
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			if ( in_array( $item->get_product_id(), $ids, true ) || in_array( $item->get_variation_id(), $ids, true ) ) {
				$found  = true;
				$total += (float) $item->get_total() + (float) $item->get_total_tax();
			}
		}
		return $found ? max( $total, 0.01 ) : 0.0;
	}

	/**
	 * Finds the member account for an order: the customer, or a user with the billing email.
	 *
	 * @param WC_Order $order Order.
	 * @return int User ID, or 0.
	 */
	public static function user_for_order( $order ) {
		$user_id = (int) $order->get_user_id();
		if ( $user_id ) {
			return $user_id;
		}
		$email = $order->get_billing_email();
		if ( $email ) {
			$user = get_user_by( 'email', $email );
			if ( $user ) {
				return (int) $user->ID;
			}
		}
		return 0;
	}

	/**
	 * Applies a paid membership order once.
	 *
	 * @param int $order_id Order ID.
	 */
	public function apply_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( self::ORDER_META_APPLIED ) ) {
			return;
		}
		$amount = self::membership_amount( $order );
		if ( $amount <= 0 ) {
			return;
		}
		$user_id = self::user_for_order( $order );
		if ( ! $user_id ) {
			$order->add_order_note( 'ISFA: הזמנת דמי חבר ללא חשבון משתמש. החברות לא עודכנה.' );
			return;
		}

		$member  = new ISFA_Member( $user_id );
		$prev    = $member->expiry_date();
		$paid    = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();
		$paid_on = new DateTimeImmutable( $paid->date( 'Y-m-d' ), wp_timezone() );
		$new     = $member->record_payment( $paid_on, $amount, 'order' );

		$order->update_meta_data( self::ORDER_META_APPLIED, 1 );
		$order->update_meta_data( self::ORDER_META_PREV_EXPIRY, $prev ? $prev->format( 'Y-m-d' ) : '' );
		$order->update_meta_data( self::ORDER_META_NEW_EXPIRY, $new->format( 'Y-m-d' ) );
		$order->save();
		$order->add_order_note( sprintf( 'ISFA: החברות עודכנה עד %s.', $new->format( 'd/m/Y' ) ) );
	}

	/**
	 * Undoes a membership order that was refunded or cancelled, if no later payment changed the expiry since.
	 *
	 * @param int $order_id Order ID.
	 */
	public function revert_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_meta( self::ORDER_META_APPLIED ) ) {
			return;
		}
		$user_id = self::user_for_order( $order );
		if ( ! $user_id ) {
			return;
		}
		$member  = new ISFA_Member( $user_id );
		$current = $member->expiry_date();
		$set_to  = (string) $order->get_meta( self::ORDER_META_NEW_EXPIRY );

		if ( ! $current || $current->format( 'Y-m-d' ) !== $set_to ) {
			$order->add_order_note( 'ISFA: ההזמנה בוטלה, אבל תוקף החברות השתנה מאז. יש לבדוק ידנית.' );
			return;
		}
		$member->set_expiry( ISFA_Member::parse_date( (string) $order->get_meta( self::ORDER_META_PREV_EXPIRY ) ) );
		$order->delete_meta_data( self::ORDER_META_APPLIED );
		$order->save();
		$order->add_order_note( 'ISFA: ההזמנה בוטלה, תוקף החברות הוחזר למצבו הקודם.' );
	}

	/**
	 * Daily: refreshes the stored status of every user who has an expiry date.
	 */
	public static function refresh_all_statuses() {
		$paged = 1;
		do {
			$ids = get_users(
				array(
					'meta_key' => ISFA_Member::META_EXPIRY_DATE, // phpcs:ignore WordPress.DB.SlowDBQuery
					'fields'   => 'ID',
					'number'   => 200,
					'paged'    => $paged,
				)
			);
			foreach ( $ids as $id ) {
				( new ISFA_Member( (int) $id ) )->refresh_status();
			}
			++$paged;
		} while ( count( $ids ) === 200 );
	}

	/**
	 * Schedules the daily event (on activation).
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			$first = new DateTimeImmutable( 'tomorrow 03:00', wp_timezone() );
			wp_schedule_event( $first->getTimestamp(), 'daily', self::CRON_HOOK );
		}
	}
}
