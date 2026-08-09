<?php
/**
 * Wallet database lifecycle.
 *
 * @package CustomerClubWallet
 */

namespace Customer_Club_Wallet;

defined( 'ABSPATH' ) || exit;

/** Owns wallet options, tables, and endpoint rewrites. */
final class Installer {

	const DB_VERSION = '1.0.0';
	const OPTION     = 'customer_club_wallet_db_version';

	/** Installs wallet settings and tables. */
	public static function activate() {
		if ( ! Plugin::dependencies_ready() ) {
			deactivate_plugins( plugin_basename( CUSTOMER_CLUB_WALLET_FILE ) );
			wp_die( esc_html__( 'Install and activate WooCommerce first.', 'customer-club-wallet' ) );
		}

		Settings::activate();
		self::install_schema();
		Account::register_endpoint();
		flush_rewrite_rules();
	}

	/** Flushes endpoint rewrites without deleting data. */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/** Upgrades existing installations. */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( self::OPTION ) ) {
			Settings::activate();
			self::install_schema();
			add_action( 'init', array( __CLASS__, 'flush_upgraded_rewrite_rules' ), 99 );
		}
	}

	/** Flushes rewrites after module registration. */
	public static function flush_upgraded_rewrite_rules() {
		flush_rewrite_rules( false );
	}

	/** Creates bounded wallet tables. */
	private static function install_schema() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$balances     = $wpdb->prefix . 'customer_club_wallet_balances';
		$transactions = $wpdb->prefix . 'customer_club_wallet_transactions';
		$conversions  = $wpdb->prefix . 'customer_club_wallet_conversions';
		$collate      = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$balances} (
			user_id bigint(20) unsigned NOT NULL,
			balance_minor bigint(20) NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (user_id)
		) ENGINE=InnoDB {$collate};
		CREATE TABLE {$transactions} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			amount_minor bigint(20) NOT NULL,
			balance_after_minor bigint(20) NOT NULL,
			event_type varchar(32) NOT NULL,
			event_key varchar(191) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY event_key (event_key),
			KEY user_created (user_id,created_at)
		) ENGINE=InnoDB {$collate};
		CREATE TABLE {$conversions} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			points bigint(20) unsigned NOT NULL,
			credit_minor bigint(20) unsigned NOT NULL,
			adapter_id varchar(64) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			request_key varchar(191) NOT NULL,
			error_code varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			completed_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY request_key (request_key),
			KEY user_created (user_id,created_at),
			KEY status_created (status,created_at)
		) ENGINE=InnoDB {$collate};";

		dbDelta( $sql );
		update_option( self::OPTION, self::DB_VERSION, false );
	}
}
