<?php
/**
 * Wallet administration navigation.
 *
 * @package CustomerClubWallet
 */

namespace Customer_Club_Wallet;

defined( 'ABSPATH' ) || exit;

/** Registers wallet screens. */
final class Admin {

	/** Registers admin hooks. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
	}

	/** Registers the independent wallet menu. */
	public static function register_menu() {
		add_menu_page(
			__( 'Club Wallet', 'customer-club-wallet' ),
			__( 'Club Wallet', 'customer-club-wallet' ),
			'manage_woocommerce',
			'customer-club-wallet',
			array( Settings::class, 'render_page' ),
			'dashicons-money-alt',
			57
		);
		add_submenu_page(
			'customer-club-wallet',
			__( 'Settings', 'customer-club-wallet' ),
			__( 'Settings', 'customer-club-wallet' ),
			'manage_woocommerce',
			'customer-club-wallet',
			array( Settings::class, 'render_page' )
		);
		if ( Plugin::customer_club_ready() ) {
			add_submenu_page(
				'customer-club-wallet',
				__( 'Conversions', 'customer-club-wallet' ),
				__( 'Conversions', 'customer-club-wallet' ),
				'manage_woocommerce',
				'customer-club-wallet-conversions',
				array( Conversions::class, 'render_report_page' )
			);
		}
		add_submenu_page(
			'customer-club-wallet',
			__( 'Payments', 'customer-club-wallet' ),
			__( 'Payments', 'customer-club-wallet' ),
			'manage_woocommerce',
			'customer-club-wallet-payments',
			array( Checkout::class, 'render_report_page' )
		);
	}
}
