<?php
/**
 * Wallet adapter contract.
 *
 * @package CustomerClubWallet
 */

namespace Customer_Club_Wallet;

defined( 'ABSPATH' ) || exit;

interface Adapter_Interface {
	/** Returns a stable provider identifier. */
	public function get_id();

	/** Returns the administrator-facing provider label. */
	public function get_label();

	/** Whether the provider is currently available. */
	public function is_available();

	/**
	 * Returns a user's balance in integer currency minor units.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	public function get_balance_minor( $user_id );

	/**
	 * Credits a user's balance idempotently.
	 *
	 * @param int    $user_id      WordPress user ID.
	 * @param int    $amount_minor Positive integer currency minor units.
	 * @param string $event_key    Unique idempotency key.
	 */
	public function credit( $user_id, $amount_minor, $event_key );
}
