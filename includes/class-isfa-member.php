<?php
/**
 * Member record: the isfa_* user meta that holds a member's membership state.
 *
 * @package ISFA_Members
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes one member's membership fields. Dates are stored as Y-m-d in the site's time zone.
 */
final class ISFA_Member {

	const META_JOIN_DATE    = 'isfa_join_date';
	const META_EXPIRY_DATE  = 'isfa_expiry_date';
	const META_STATUS       = 'isfa_status';
	const META_MEMBER_CODE  = 'isfa_member_code';
	const META_LAST_PAID    = 'isfa_last_paid_amount';
	const META_LAST_PAY_SRC = 'isfa_last_payment_source';

	const STATUS_ACTIVE   = 'active';
	const STATUS_EXPIRING = 'expiring';
	const STATUS_GRACE    = 'grace';
	const STATUS_EXPIRED  = 'expired';
	const STATUS_PROSPECT = 'prospect';

	/** Days before expiry when a member counts as "expiring". */
	const EXPIRING_DAYS = 30;

	/** Days after expiry when a member is still in the grace period. */
	const GRACE_DAYS = 30;

	/**
	 * User ID.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Constructor.
	 *
	 * @param int $user_id User ID.
	 */
	public function __construct( $user_id ) {
		$this->user_id = (int) $user_id;
	}

	/**
	 * Hebrew labels for the statuses, for admin screens.
	 *
	 * @return array<string,string>
	 */
	public static function status_labels() {
		return array(
			self::STATUS_ACTIVE   => 'פעיל',
			self::STATUS_EXPIRING => 'עומד לפוג',
			self::STATUS_GRACE    => 'תקופת חסד',
			self::STATUS_EXPIRED  => 'פג',
			self::STATUS_PROSPECT => 'מתעניין',
		);
	}

	/**
	 * Today's date in the site's time zone.
	 *
	 * @return DateTimeImmutable
	 */
	public static function today() {
		return new DateTimeImmutable( 'today', wp_timezone() );
	}

	/**
	 * Parses a stored Y-m-d date.
	 *
	 * @param string $value Stored value.
	 * @return DateTimeImmutable|null
	 */
	public static function parse_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return null;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
		return $date ? $date : null;
	}

	/**
	 * Works out the status for an expiry date.
	 *
	 * @param DateTimeImmutable|null $expiry Expiry date, or null for someone who never paid.
	 * @param DateTimeImmutable|null $today  Reference day; defaults to today.
	 * @return string One of the STATUS_* constants.
	 */
	public static function status_for( $expiry, $today = null ) {
		if ( null === $expiry ) {
			return self::STATUS_PROSPECT;
		}
		$today     = $today ? $today : self::today();
		$days_left = (int) $today->diff( $expiry )->format( '%r%a' );

		if ( $days_left > self::EXPIRING_DAYS ) {
			return self::STATUS_ACTIVE;
		}
		if ( $days_left >= 0 ) {
			return self::STATUS_EXPIRING;
		}
		if ( $days_left >= -self::GRACE_DAYS ) {
			return self::STATUS_GRACE;
		}
		return self::STATUS_EXPIRED;
	}

	/**
	 * New expiry after a 12-month payment: 12 months from the later of today and the current expiry,
	 * so renewing early never loses days.
	 *
	 * @param DateTimeImmutable|null $current Current expiry.
	 * @param DateTimeImmutable      $paid_on Day of payment.
	 * @return DateTimeImmutable
	 */
	public static function extended_expiry( $current, $paid_on ) {
		$base = ( $current && $current > $paid_on ) ? $current : $paid_on;
		return $base->modify( '+12 months' );
	}

	/**
	 * User ID.
	 *
	 * @return int
	 */
	public function user_id() {
		return $this->user_id;
	}

	/**
	 * Join date.
	 *
	 * @return DateTimeImmutable|null
	 */
	public function join_date() {
		return self::parse_date( get_user_meta( $this->user_id, self::META_JOIN_DATE, true ) );
	}

	/**
	 * Expiry date.
	 *
	 * @return DateTimeImmutable|null
	 */
	public function expiry_date() {
		return self::parse_date( get_user_meta( $this->user_id, self::META_EXPIRY_DATE, true ) );
	}

	/**
	 * Current status, worked out from the expiry date.
	 *
	 * @return string
	 */
	public function status() {
		return self::status_for( $this->expiry_date() );
	}

	/**
	 * Member code: a short code that links a member to WhatsApp and the member card. Created on first use.
	 *
	 * @return string
	 */
	public function member_code() {
		$code = (string) get_user_meta( $this->user_id, self::META_MEMBER_CODE, true );
		if ( '' !== $code ) {
			return $code;
		}
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		do {
			$code = '';
			for ( $i = 0; $i < 6; $i++ ) {
				$code .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
			}
			$taken = get_users(
				array(
					'meta_key'   => self::META_MEMBER_CODE, // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value' => $code, // phpcs:ignore WordPress.DB.SlowDBQuery
					'number'     => 1,
					'fields'     => 'ID',
				)
			);
		} while ( ! empty( $taken ) );
		update_user_meta( $this->user_id, self::META_MEMBER_CODE, $code );
		return $code;
	}

	/**
	 * Records a 12-month payment.
	 *
	 * @param DateTimeImmutable $paid_on Day of payment.
	 * @param float             $amount  Amount paid for the membership.
	 * @param string            $source  Where it came from: order, cash, import.
	 * @return DateTimeImmutable The new expiry date.
	 */
	public function record_payment( $paid_on, $amount, $source ) {
		$new_expiry = self::extended_expiry( $this->expiry_date(), $paid_on );

		if ( null === $this->join_date() ) {
			update_user_meta( $this->user_id, self::META_JOIN_DATE, $paid_on->format( 'Y-m-d' ) );
		}
		update_user_meta( $this->user_id, self::META_EXPIRY_DATE, $new_expiry->format( 'Y-m-d' ) );
		update_user_meta( $this->user_id, self::META_LAST_PAID, (string) round( (float) $amount, 2 ) );
		update_user_meta( $this->user_id, self::META_LAST_PAY_SRC, sanitize_key( $source ) );
		$this->member_code();
		$this->refresh_status();

		return $new_expiry;
	}

	/**
	 * Sets the expiry date directly (used to undo a payment).
	 *
	 * @param DateTimeImmutable|null $expiry Expiry, or null to clear it.
	 */
	public function set_expiry( $expiry ) {
		if ( null === $expiry ) {
			delete_user_meta( $this->user_id, self::META_EXPIRY_DATE );
		} else {
			update_user_meta( $this->user_id, self::META_EXPIRY_DATE, $expiry->format( 'Y-m-d' ) );
		}
		$this->refresh_status();
	}

	/**
	 * Stores the computed status, so admin screens can filter by it. Returns true when it changed.
	 *
	 * @return bool
	 */
	public function refresh_status() {
		$status = $this->status();
		$old    = (string) get_user_meta( $this->user_id, self::META_STATUS, true );
		if ( $old === $status ) {
			return false;
		}
		update_user_meta( $this->user_id, self::META_STATUS, $status );

		/**
		 * Fires when a member's status changes. Phase 2 hooks ManyChat tags in here.
		 *
		 * @param int    $user_id User ID.
		 * @param string $status  New status.
		 * @param string $old     Previous status ('' if none).
		 */
		do_action( 'isfa_member_status_changed', $this->user_id, $status, $old );
		return true;
	}
}
