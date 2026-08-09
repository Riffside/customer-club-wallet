<?php
/**
 * Spendable wallet adapter contract.
 *
 * @package CustomerClubWallet
 */

namespace Customer_Club_Wallet;

defined( 'ABSPATH' ) || exit;

interface Spendable_Adapter_Interface extends Adapter_Interface {
	/**
	 * Debits a user's balance atomically and idempotently.
	 *
	 * @param int    $user_id      WordPress user ID.
	 * @param int    $amount_minor Positive integer currency minor units.
	 * @param string $event_key    Unique idempotency key.
	 */
	public function debit( $user_id, $amount_minor, $event_key );

	/**
	 * Restores a user's balance idempotently.
	 *
	 * @param int    $user_id      WordPress user ID.
	 * @param int    $amount_minor Positive integer currency minor units.
	 * @param string $event_key    Unique idempotency key.
	 */
	public function restore( $user_id, $amount_minor, $event_key );
}
