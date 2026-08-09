<?php
/**
 * WooCommerce My Account wallet endpoint.
 *
 * @package CustomerClubWallet
 */

namespace Customer_Club_Wallet;

defined( 'ABSPATH' ) || exit;

/** Adds a private wallet and conversion page. */
final class Account {

	const ENDPOINT = 'customer-club-wallet';

	/** Registers endpoint hooks. */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_endpoint' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'add_menu_item' ), 35 );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_action( 'send_headers', array( __CLASS__, 'send_private_headers' ) );
		add_shortcode( 'customer_club_wallet_balance', array( __CLASS__, 'balance_shortcode' ) );
	}

	/** Registers the rewrite endpoint. */
	public static function register_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	/**
	 * Adds the wallet destination before logout.
	 *
	 * @param array<string, string> $items Existing My Account menu items.
	 * @return array<string, string>
	 */
	public static function add_menu_item( $items ) {
		$logout = isset( $items['customer-logout'] ) ? $items['customer-logout'] : null;
		unset( $items['customer-logout'] );
		$items[ self::ENDPOINT ] = __( 'Wallet', 'customer-club-wallet' );
		if ( null !== $logout ) {
			$items['customer-logout'] = $logout;
		}

		return $items;
	}

	/**
	 * Prevents indexing the private endpoint.
	 *
	 * @param array<string, bool> $robots Existing robots directives.
	 * @return array<string, bool>
	 */
	public static function robots( $robots ) {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( self::ENDPOINT ) ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}

		return $robots;
	}

	/** Sends a defense-in-depth noindex header for the private endpoint. */
	public static function send_private_headers() {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( self::ENDPOINT ) && ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}
	}

	/** Loads scoped account assets. */
	public static function enqueue_assets() {
		if ( ! is_account_page() ) {
			return;
		}

		wp_enqueue_style( 'customer-club-wallet', CUSTOMER_CLUB_WALLET_URL . 'assets/public/wallet.css', array(), CUSTOMER_CLUB_WALLET_VERSION );
	}

	/** Renders balances and the conversion form. */
	public static function render() {
		$user_id      = get_current_user_id();
		$has_points   = Plugin::customer_club_ready();
		$points       = $has_points ? \Customer_Club\Points_Ledger::balance( $user_id ) : 0;
		$adapter      = Adapters::selected();
		$wallet_minor = $adapter ? $adapter->get_balance_minor( $user_id ) : 0;
		$can_convert  = $has_points && Settings::conversions_enabled() && $points >= Settings::minimum_conversion();
		$status       = isset( $_GET['wallet_conversion'] ) ? sanitize_key( wp_unslash( $_GET['wallet_conversion'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="customer-club-wallet" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<?php if ( 'success' === $status ) : ?>
				<div class="woocommerce-message" role="status">
					<?php echo esc_html__( 'Your points were converted successfully.', 'customer-club-wallet' ); ?>
				</div>
			<?php elseif ( '' !== $status ) : ?>
				<div class="woocommerce-error" role="alert">
					<?php echo esc_html__( 'The conversion could not be completed. Check your balance and try again.', 'customer-club-wallet' ); ?>
				</div>
			<?php endif; ?>
			<header>
				<span><?php echo esc_html__( 'Customer Club Wallet', 'customer-club-wallet' ); ?></span>
				<h2><?php echo esc_html__( 'Store credit you can track', 'customer-club-wallet' ); ?></h2>
			</header>
			<div class="customer-club-wallet__stats">
				<?php if ( $has_points ) : ?>
					<section>
						<span><?php echo esc_html__( 'Points', 'customer-club-wallet' ); ?></span>
						<strong><?php echo esc_html( number_format_i18n( $points ) ); ?> <?php echo esc_html( \Customer_Club\Coin::name() ); ?></strong>
					</section>
				<?php endif; ?>
				<section>
					<span><?php echo esc_html__( 'Wallet balance', 'customer-club-wallet' ); ?></span>
					<strong><?php echo wp_kses_post( wc_price( Adapters::from_minor( $wallet_minor ) ) ); ?></strong>
				</section>
			</div>
			<?php if ( $has_points ) : ?>
				<section class="customer-club-wallet__convert">
					<h3><?php echo esc_html__( 'Convert points to wallet credit', 'customer-club-wallet' ); ?></h3>
					<?php if ( Settings::conversions_enabled() ) : ?>
						<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
							<input name="action" type="hidden" value="customer_club_wallet_convert">
							<input name="request_key" type="hidden" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>">
							<?php wp_nonce_field( 'customer_club_wallet_convert' ); ?>
							<label for="customer-club-wallet-points"><?php echo esc_html__( 'Points to convert', 'customer-club-wallet' ); ?></label>
							<div>
								<input id="customer-club-wallet-points" max="<?php echo esc_attr( $points ); ?>" min="<?php echo esc_attr( Settings::minimum_conversion() ); ?>" name="points" step="1" type="number">
								<button class="button alt" type="submit" <?php disabled( $can_convert, false ); ?>><?php echo esc_html__( 'Convert points', 'customer-club-wallet' ); ?></button>
								<button class="button" name="convert_all" type="submit" value="1" <?php disabled( $can_convert, false ); ?>><?php echo esc_html__( 'Convert all', 'customer-club-wallet' ); ?></button>
							</div>
						</form>
					<?php else : ?>
						<p><?php echo esc_html__( 'Point conversion is disabled by the store administrator.', 'customer-club-wallet' ); ?></p>
					<?php endif; ?>
				</section>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders the signed-in customer's wallet balance.
	 *
	 * @return string
	 */
	public static function balance_shortcode() {
		if ( ! is_user_logged_in() ) {
			return '';
		}

		$adapter = Adapters::selected();
		$balance = $adapter ? $adapter->get_balance_minor( get_current_user_id() ) : 0;

		return '<span class="customer-club-wallet-balance">' . wp_kses_post( wc_price( Adapters::from_minor( $balance ) ) ) . '</span>';
	}
}
