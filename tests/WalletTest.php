<?php
/**
 * Wallet settings and money tests.
 *
 * @package CustomerClubWallet
 */

use Customer_Club_Wallet\Adapters;
use Customer_Club_Wallet\Checkout;
use Customer_Club_Wallet\Settings;
use PHPUnit\Framework\TestCase;

final class WalletTest extends TestCase {

	protected function setUp(): void {
		global $customer_club_wallet_test_settings;

		$customer_club_wallet_test_settings = Settings::defaults();
	}

	public function test_wallet_features_start_disabled(): void {
		$defaults = Settings::defaults();

		$this->assertSame( 0, $defaults['enabled'] );
		$this->assertSame( 0, $defaults['checkout_enabled'] );
		$this->assertSame( 0, $defaults['delete_on_uninstall'] );
		$this->assertSame( 1, $defaults['minimum_conversion'] );
	}

	public function test_settings_flags_and_minimum_are_sanitized(): void {
		$settings = Settings::sanitize(
			array(
				'enabled'            => '9',
				'checkout_enabled'   => '1',
				'delete_on_uninstall' => '1',
				'adapter'            => 'builtin',
				'minimum_conversion' => '0',
			)
		);

		$this->assertSame( 1, $settings['enabled'] );
		$this->assertSame( 1, $settings['checkout_enabled'] );
		$this->assertSame( 1, $settings['delete_on_uninstall'] );
		$this->assertSame( 1, $settings['minimum_conversion'] );
	}

	public function test_money_uses_integer_minor_units(): void {
		$this->assertSame( 1250, Adapters::to_minor( 12.5 ) );
		$this->assertSame( 12.5, Adapters::from_minor( 1250 ) );
	}

	public function test_checkout_amount_is_bounded(): void {
		$this->assertSame( 5000, Checkout::clamp_amount( 9000, 5000, 12000 ) );
		$this->assertSame( 3000, Checkout::clamp_amount( 9000, 12000, 3000 ) );
		$this->assertSame( 0, Checkout::clamp_amount( -1, 12000, 3000 ) );
	}
}
