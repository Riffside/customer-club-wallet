<?php
/**
 * Wallet adapter registry and money helpers.
 *
 * @package CustomerClubWallet
 */

namespace Customer_Club_Wallet;

defined( 'ABSPATH' ) || exit;

/** Resolves the configured wallet provider. */
final class Adapters {

	/** Returns registered adapters keyed by stable ID. */
	public static function all() {
		$adapters = array( 'builtin' => new Builtin_Adapter() );

		/** Filters registered wallet adapters. */
		$adapters = apply_filters( 'customer_club_wallet_adapters', $adapters );

		return is_array( $adapters ) ? $adapters : array();
	}

	/** Returns the selected adapter. */
	public static function selected() {
		return self::get( Settings::all()['adapter'] );
	}

	/**
	 * Returns one adapter by ID.
	 *
	 * @param string $id Adapter ID.
	 * @return Adapter_Interface|null
	 */
	public static function get( $id ) {
		$adapters = self::all();
		$id       = sanitize_key( $id );

		return isset( $adapters[ $id ] ) && $adapters[ $id ] instanceof Adapter_Interface ? $adapters[ $id ] : null;
	}

	/**
	 * Returns a spend-capable adapter.
	 *
	 * @param string $id Optional adapter ID. Uses the selected adapter by default.
	 * @return Spendable_Adapter_Interface|null
	 */
	public static function spendable( $id = '' ) {
		$adapter = '' === $id ? self::selected() : self::get( $id );

		return $adapter instanceof Spendable_Adapter_Interface && $adapter->is_available() ? $adapter : null;
	}

	/**
	 * Converts store currency to minor units.
	 *
	 * @param int|float|string $amount Store-currency amount.
	 * @return int
	 */
	public static function to_minor( $amount ) {
		$factor = 10 ** max( 0, (int) wc_get_price_decimals() );

		return max( 0, (int) round( (float) $amount * $factor ) );
	}

	/**
	 * Converts minor units to store currency.
	 *
	 * @param int $amount_minor Integer currency minor units.
	 * @return float
	 */
	public static function from_minor( $amount_minor ) {
		$factor = 10 ** max( 0, (int) wc_get_price_decimals() );

		return (int) $amount_minor / $factor;
	}
}
