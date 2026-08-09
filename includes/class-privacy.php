<?php
/**
 * WordPress personal-data integration.
 *
 * @package CustomerClubWallet
 */

namespace Customer_Club_Wallet;

defined( 'ABSPATH' ) || exit;

/** Registers privacy policy guidance, exporters, and erasers. */
final class Privacy {

	/** Registers privacy hooks. */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'add_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/** Adds suggested privacy-policy text. */
	public static function add_policy_content() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				esc_html__( 'Customer Club Wallet', 'customer-club-wallet' ),
				wp_kses_post(
					'<p>' . __( 'This site may store wallet balances, immutable wallet transactions, point conversions, and wallet payment references for signed-in customers. Financial audit records may need to be retained where required by law.', 'customer-club-wallet' ) . '</p>'
				)
			);
		}
	}

	/**
	 * Registers the wallet personal-data exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Existing exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_exporter( $exporters ) {
		$exporters['customer-club-wallet'] = array(
			'exporter_friendly_name' => __( 'Customer Club Wallet', 'customer-club-wallet' ),
			'callback'               => array( __CLASS__, 'export_data' ),
		);

		return $exporters;
	}

	/**
	 * Registers the wallet personal-data eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Existing erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_eraser( $erasers ) {
		$erasers['customer-club-wallet'] = array(
			'eraser_friendly_name' => __( 'Customer Club Wallet', 'customer-club-wallet' ),
			'callback'             => array( __CLASS__, 'erase_data' ),
		);

		return $erasers;
	}

	/**
	 * Exports a bounded page of wallet records for one customer.
	 *
	 * @param string $email_address Customer email address.
	 * @param int    $page          Export page number.
	 * @return array<string, mixed>
	 */
	public static function export_data( $email_address, $page = 1 ) {
		global $wpdb;

		$user = get_user_by( 'email', $email_address );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$limit        = 100;
		$offset       = ( max( 1, absint( $page ) ) - 1 ) * $limit;
		$transactions = $wpdb->prefix . 'customer_club_wallet_transactions';
		$conversions  = $wpdb->prefix . 'customer_club_wallet_conversions';
		$data         = array();
		$adapter      = Adapters::selected();
		$balance      = $adapter ? $adapter->get_balance_minor( $user->ID ) : 0;

		if ( 0 === $offset ) {
			$data[] = array(
				'group_id'    => 'customer-club-wallet',
				'group_label' => __( 'Customer Club Wallet', 'customer-club-wallet' ),
				'item_id'     => 'wallet-balance',
				'data'        => array(
					array(
						'name'  => __( 'Wallet balance', 'customer-club-wallet' ),
						'value' => wp_strip_all_tags( wc_price( Adapters::from_minor( $balance ) ) ),
					),
				),
			);
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, amount_minor, balance_after_minor, event_type, event_key, created_at FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d',
				$transactions,
				$user->ID,
				$limit,
				$offset
			)
		);
		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'    => 'customer-club-wallet-transactions',
				'group_label' => __( 'Wallet transactions', 'customer-club-wallet' ),
				'item_id'     => 'wallet-transaction-' . absint( $row->id ),
				'data'        => array(
					array(
						'name'  => __( 'Amount', 'customer-club-wallet' ),
						'value' => wp_strip_all_tags( wc_price( Adapters::from_minor( $row->amount_minor ) ) ),
					),
					array(
						'name'  => __( 'Balance after', 'customer-club-wallet' ),
						'value' => wp_strip_all_tags( wc_price( Adapters::from_minor( $row->balance_after_minor ) ) ),
					),
					array(
						'name'  => __( 'Event type', 'customer-club-wallet' ),
						'value' => sanitize_key( $row->event_type ),
					),
					array(
						'name'  => __( 'Event key', 'customer-club-wallet' ),
						'value' => sanitize_text_field( $row->event_key ),
					),
					array(
						'name'  => __( 'Date', 'customer-club-wallet' ),
						'value' => get_date_from_gmt( $row->created_at ),
					),
				),
			);
		}

		$conversion_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, points, credit_minor, adapter_id, status, created_at FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d',
				$conversions,
				$user->ID,
				$limit,
				$offset
			)
		);
		// phpcs:enable
		foreach ( $conversion_rows as $row ) {
			$data[] = array(
				'group_id'    => 'customer-club-wallet-conversions',
				'group_label' => __( 'Wallet conversions', 'customer-club-wallet' ),
				'item_id'     => 'wallet-conversion-' . absint( $row->id ),
				'data'        => array(
					array(
						'name'  => __( 'Points', 'customer-club-wallet' ),
						'value' => absint( $row->points ),
					),
					array(
						'name'  => __( 'Credit', 'customer-club-wallet' ),
						'value' => wp_strip_all_tags( wc_price( Adapters::from_minor( $row->credit_minor ) ) ),
					),
					array(
						'name'  => __( 'Wallet provider', 'customer-club-wallet' ),
						'value' => sanitize_key( $row->adapter_id ),
					),
					array(
						'name'  => __( 'Status', 'customer-club-wallet' ),
						'value' => sanitize_key( $row->status ),
					),
					array(
						'name'  => __( 'Date', 'customer-club-wallet' ),
						'value' => get_date_from_gmt( $row->created_at ),
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < $limit && count( $conversion_rows ) < $limit,
		);
	}

	/**
	 * Preserves immutable financial records while explaining the retention.
	 *
	 * Administrators can remove the plugin's complete dataset through the
	 * explicit uninstall setting after satisfying their legal obligations.
	 *
	 * @param string $email_address Customer email address.
	 * @param int    $page          Eraser page number.
	 * @return array<string, mixed>
	 */
	public static function erase_data( $email_address, $page = 1 ) {
		unset( $email_address, $page );

		return array(
			'items_removed'  => false,
			'items_retained' => true,
			'messages'       => array( __( 'Wallet balances and immutable financial audit records were retained for accounting and fraud-prevention purposes.', 'customer-club-wallet' ) ),
			'done'           => true,
		);
	}
}
