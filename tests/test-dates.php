<?php
/**
 * Plain-PHP checks of the expiry and status rules. Run: php tests/test-dates.php
 *
 * @package ISFA_Members
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
function wp_timezone() {
	return new DateTimeZone( 'Asia/Jerusalem' );
}
require __DIR__ . '/../includes/class-isfa-member.php';

$fails = 0;
function check( $label, $actual, $expected ) {
	global $fails;
	$ok = $actual === $expected;
	$fails += $ok ? 0 : 1;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . ( $ok ? '' : " (got $actual, expected $expected)" ) . "\n";
}
$d = function ( $s ) {
	return ISFA_Member::parse_date( $s );
};

check( 'new member: 12 months from payment', ISFA_Member::extended_expiry( null, $d( '2026-12-13' ) )->format( 'Y-m-d' ), '2027-12-13' );
check( 'early renewal keeps remaining days', ISFA_Member::extended_expiry( $d( '2027-02-01' ), $d( '2026-12-13' ) )->format( 'Y-m-d' ), '2028-02-01' );
check( 'late renewal starts from payment', ISFA_Member::extended_expiry( $d( '2026-06-01' ), $d( '2026-12-13' ) )->format( 'Y-m-d' ), '2027-12-13' );

$today = $d( '2026-12-13' );
check( 'no expiry = prospect', ISFA_Member::status_for( null, $today ), 'prospect' );
check( '31 days left = active', ISFA_Member::status_for( $d( '2027-01-13' ), $today ), 'active' );
check( '30 days left = expiring', ISFA_Member::status_for( $d( '2027-01-12' ), $today ), 'expiring' );
check( 'expires today = expiring', ISFA_Member::status_for( $d( '2026-12-13' ), $today ), 'expiring' );
check( '1 day late = grace', ISFA_Member::status_for( $d( '2026-12-12' ), $today ), 'grace' );
check( '30 days late = grace', ISFA_Member::status_for( $d( '2026-11-13' ), $today ), 'grace' );
check( '31 days late = expired', ISFA_Member::status_for( $d( '2026-11-12' ), $today ), 'expired' );
check( 'bad date ignored', ISFA_Member::parse_date( '13/12/2026' ), null );

exit( $fails ? 1 : 0 );
