<?php
/**
 * Main wallet add-on container.
 *
 * @package CustomerClubWallet
 */

namespace Customer_Club_Wallet;

defined( 'ABSPATH' ) || exit;

/** Coordinates wallet modules after dependencies are available. */
final class Plugin {

	/**
	 * Shared plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/** Returns the shared plugin instance. */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/** Declares HPOS compatibility and classic-checkout scope. */
	public static function declare_woocommerce_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CUSTOMER_CLUB_WALLET_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CUSTOMER_CLUB_WALLET_FILE, false );
		}
	}

	/** Prevent direct construction. */
	private function __construct() {
		add_filter( 'plugin_action_links_' . plugin_basename( CUSTOMER_CLUB_WALLET_FILE ), array( __CLASS__, 'action_links' ) );

		if ( ! self::dependencies_ready() ) {
			add_action( 'admin_notices', array( __CLASS__, 'dependency_notice' ) );
			return;
		}

		Installer::maybe_upgrade();
		Settings::init();
		if ( self::customer_club_ready() ) {
			Conversions::init();
		}
		Account::init();
		Checkout::init();
		Privacy::init();
		Admin::init();

		do_action( 'customer_club_wallet_loaded', $this );
	}

	/** Whether WooCommerce is active. */
	public static function dependencies_ready() {
		return class_exists( 'WooCommerce' );
	}

	/** Whether the optional Customer Club integration is available. */
	public static function customer_club_ready() {
		return defined( 'CUSTOMER_CLUB_VERSION' )
			&& version_compare( CUSTOMER_CLUB_VERSION, '2.0.0', '>=' )
			&& class_exists( '\Customer_Club\Coin' )
			&& class_exists( '\Customer_Club\Points_Ledger' );
	}

	/**
	 * Adds a settings link on the Plugins screen.
	 *
	 * @param array<string, string> $links Existing plugin action links.
	 * @return array<string, string>
	 */
	public static function action_links( $links ) {
		if ( self::dependencies_ready() ) {
			array_unshift(
				$links,
				'<a href="' . esc_url( admin_url( 'admin.php?page=customer-club-wallet' ) ) . '">' . esc_html__( 'Settings', 'customer-club-wallet' ) . '</a>'
			);
		}

		return $links;
	}

	/** Explains missing or incompatible dependencies. */
	public static function dependency_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		?>
		<div class="notice notice-error"><p><?php echo esc_html__( 'Customer Club Wallet requires WooCommerce.', 'customer-club-wallet' ); ?></p></div>
		<?php
	}

	/** Prevent cloning. */
	private function __clone() {}

	/** Prevent unserializing. */
	public function __wakeup() {
		_doing_it_wrong( __METHOD__, esc_html__( 'The wallet plugin instance cannot be unserialized.', 'customer-club-wallet' ), esc_html( CUSTOMER_CLUB_WALLET_VERSION ) );
	}
}
