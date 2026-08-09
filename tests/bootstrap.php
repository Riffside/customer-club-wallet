<?php
/**
 * Lightweight wallet test bootstrap.
 *
 * @package CustomerClubWallet
 */

define( 'ABSPATH', __DIR__ . '/' );

$customer_club_wallet_test_settings = array();

function get_option( $name, $default = false ) {
	global $customer_club_wallet_test_settings;

	return 'customer_club_wallet_settings' === $name ? $customer_club_wallet_test_settings : $default;
}

function wp_parse_args( $args, $defaults = array() ) {
	return array_merge( $defaults, $args );
}

function absint( $value ) {
	return abs( (int) $value );
}

function sanitize_key( $value ) {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $value ) );
}

function apply_filters( $name, $value ) {
	unset( $name );

	return $value;
}

function wc_get_price_decimals() {
	return 2;
}

function __( $text, $domain = 'default' ) {
	unset( $domain );

	return $text;
}

require_once dirname( __DIR__ ) . '/includes/class-adapter-interface.php';
require_once dirname( __DIR__ ) . '/includes/class-spendable-adapter-interface.php';
require_once dirname( __DIR__ ) . '/includes/class-builtin-adapter.php';
require_once dirname( __DIR__ ) . '/includes/class-adapters.php';
require_once dirname( __DIR__ ) . '/includes/class-settings.php';
require_once dirname( __DIR__ ) . '/includes/class-checkout.php';
