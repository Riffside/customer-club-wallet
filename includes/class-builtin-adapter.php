<?php
/**
 * Built-in wallet adapter.
 *
 * @package CustomerClubWallet
 */

namespace Customer_Club_Wallet;

defined( 'ABSPATH' ) || exit;

/** Stores wallet balances and an immutable transaction history. */
final class Builtin_Adapter implements Spendable_Adapter_Interface {

	/** Returns the stable adapter ID. */
	public function get_id() {
		return 'builtin';
	}

	/** Returns the customer-facing label. */
	public function get_label() {
		return __( 'Built-in wallet', 'customer-club-wallet' );
	}

	/** The bundled adapter is always available. */
	public function is_available() {
		return true;
	}

	/** Returns the balance table name. */
	private function balances_table() {
		global $wpdb;

		return $wpdb->prefix . 'customer_club_wallet_balances';
	}

	/** Returns the transaction table name. */
	private function transactions_table() {
		global $wpdb;

		return $wpdb->prefix . 'customer_club_wallet_transactions';
	}

	/**
	 * Returns one user's balance in minor currency units.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return int
	 */
	public function get_balance_minor( $user_id ) {
		global $wpdb;

		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$value = $wpdb->get_var( $wpdb->prepare( 'SELECT balance_minor FROM %i WHERE user_id = %d', $this->balances_table(), $user_id ) );

		return null === $value ? 0 : (int) $value;
	}

	/**
	 * Credits the wallet idempotently.
	 *
	 * @param int    $user_id      WordPress user ID.
	 * @param int    $amount_minor Positive integer currency minor units.
	 * @param string $event_key    Unique idempotency key.
	 * @return int|\WP_Error
	 */
	public function credit( $user_id, $amount_minor, $event_key ) {
		return $this->change_balance( $user_id, absint( $amount_minor ), 'credit', $event_key, false );
	}

	/**
	 * Debits available credit atomically and idempotently.
	 *
	 * @param int    $user_id      WordPress user ID.
	 * @param int    $amount_minor Positive integer currency minor units.
	 * @param string $event_key    Unique idempotency key.
	 * @return int|\WP_Error
	 */
	public function debit( $user_id, $amount_minor, $event_key ) {
		return $this->change_balance( $user_id, -absint( $amount_minor ), 'checkout_debit', $event_key, true );
	}

	/**
	 * Restores a previous debit idempotently.
	 *
	 * @param int    $user_id      WordPress user ID.
	 * @param int    $amount_minor Positive integer currency minor units.
	 * @param string $event_key    Unique idempotency key.
	 * @return int|\WP_Error
	 */
	public function restore( $user_id, $amount_minor, $event_key ) {
		return $this->change_balance( $user_id, absint( $amount_minor ), 'checkout_restore', $event_key, false );
	}

	/**
	 * Applies one immutable balance event.
	 *
	 * @param int    $user_id          WordPress user ID.
	 * @param int    $signed_amount    Signed integer currency minor units.
	 * @param string $event_type       Auditable event type.
	 * @param string $event_key        Unique idempotency key.
	 * @param bool   $require_available Whether to reject an insufficient balance.
	 * @return int|\WP_Error
	 */
	private function change_balance( $user_id, $signed_amount, $event_type, $event_key, $require_available ) {
		global $wpdb;

		$user_id       = absint( $user_id );
		$signed_amount = (int) $signed_amount;
		$event_type    = sanitize_key( $event_type );
		$event_key     = sanitize_text_field( $event_key );
		if ( ! $user_id || 0 === $signed_amount || '' === $event_type || '' === $event_key ) {
			return new \WP_Error( 'invalid_wallet_event', __( 'The wallet request is invalid.', 'customer-club-wallet' ) );
		}

		$balances     = $this->balances_table();
		$transactions = $this->transactions_table();
		$now          = current_time( 'mysql', true );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'START TRANSACTION' );
		$created  = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (user_id, balance_minor, updated_at) VALUES (%d, 0, %s) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)',
				$balances,
				$user_id,
				$now
			)
		);
		$current  = $wpdb->get_var( $wpdb->prepare( 'SELECT balance_minor FROM %i WHERE user_id = %d FOR UPDATE', $balances, $user_id ) );
		$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id, amount_minor, balance_after_minor FROM %i WHERE event_key = %s', $transactions, $event_key ), ARRAY_A );

		if ( $existing ) {
			$wpdb->query( 'ROLLBACK' );
			if ( $user_id !== (int) $existing['user_id'] || $signed_amount !== (int) $existing['amount_minor'] ) {
				return new \WP_Error( 'wallet_event_conflict', __( 'This wallet request key was already used with different values.', 'customer-club-wallet' ) );
			}

			return (int) $existing['balance_after_minor'];
		}

		if ( $require_available && (int) $current < abs( $signed_amount ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'insufficient_wallet_balance', __( 'Your wallet balance is not enough for this payment.', 'customer-club-wallet' ) );
		}

		$new_balance = (int) $current + $signed_amount;
		$inserted    = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (user_id, amount_minor, balance_after_minor, event_type, event_key, created_at) VALUES (%d, %d, %d, %s, %s, %s)',
				$transactions,
				$user_id,
				$signed_amount,
				$new_balance,
				$event_type,
				$event_key,
				$now
			)
		);
		$updated     = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET balance_minor = %d, updated_at = %s WHERE user_id = %d',
				$balances,
				$new_balance,
				$now,
				$user_id
			)
		);

		if ( false === $created || 1 !== $inserted || 1 !== $updated ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'wallet_update_failed', __( 'The wallet balance could not be updated.', 'customer-club-wallet' ) );
		}

		$wpdb->query( 'COMMIT' );
		// phpcs:enable

		return $new_balance;
	}
}
