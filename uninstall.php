<?php
/**
 * Customer Club Wallet uninstall handler.
 *
 * @package CustomerClubWallet
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$customer_club_wallet_settings = get_option( 'customer_club_wallet_settings', array() );
if ( empty( $customer_club_wallet_settings['delete_on_uninstall'] ) ) {
	return;
}

delete_option( 'customer_club_wallet_settings' );
delete_option( 'customer_club_wallet_db_version' );

global $wpdb;

$customer_club_wallet_balances     = $wpdb->prefix . 'customer_club_wallet_balances';
$customer_club_wallet_transactions = $wpdb->prefix . 'customer_club_wallet_transactions';
$customer_club_wallet_conversions  = $wpdb->prefix . 'customer_club_wallet_conversions';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $customer_club_wallet_conversions ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $customer_club_wallet_transactions ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $customer_club_wallet_balances ) );
