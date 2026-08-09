<?php
/**
 * Wallet settings.
 *
 * @package CustomerClubWallet
 */

namespace Customer_Club_Wallet;

defined( 'ABSPATH' ) || exit;

/** Stores opt-in conversion, checkout, and provider settings. */
final class Settings {

	const OPTION = 'customer_club_wallet_settings';
	const GROUP  = 'customer_club_wallet';

	/** Returns safe defaults. */
	public static function defaults() {
		return array(
			'enabled'             => 0,
			'checkout_enabled'    => 0,
			'delete_on_uninstall' => 0,
			'adapter'             => 'builtin',
			'minimum_conversion'  => 1,
		);
	}

	/** Adds defaults without overwriting saved settings. */
	public static function activate() {
		add_option( self::OPTION, self::defaults(), '', false );
	}

	/** Registers Settings API hooks. */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'option_page_capability_' . self::GROUP, array( __CLASS__, 'settings_capability' ) );
	}

	/** Required settings capability. */
	public static function settings_capability() {
		return 'manage_woocommerce';
	}

	/** Returns settings merged with defaults. */
	public static function all() {
		$stored = get_option( self::OPTION, array() );

		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
	}

	/** Whether conversions are available. */
	public static function conversions_enabled() {
		$adapter = Adapters::selected();

		return Plugin::customer_club_ready()
			&& \Customer_Club\Coin::is_enabled()
			&& 1 === (int) self::all()['enabled']
			&& $adapter
			&& $adapter->is_available();
	}

	/** Whether wallet credit may be spent at classic checkout. */
	public static function checkout_enabled() {
		return 1 === (int) self::all()['checkout_enabled'] && null !== Adapters::spendable();
	}

	/** Returns the minimum convertible whole points. */
	public static function minimum_conversion() {
		return max( 1, (int) self::all()['minimum_conversion'] );
	}

	/** Registers the option. */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'default'           => self::defaults(),
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitizes settings.
	 *
	 * @param mixed $input Raw submitted option value.
	 * @return array<string, int|string>
	 */
	public static function sanitize( $input ) {
		$current = self::all();
		if ( ! is_array( $input ) ) {
			return $current;
		}

		$adapter = isset( $input['adapter'] ) && is_scalar( $input['adapter'] ) ? sanitize_key( $input['adapter'] ) : sanitize_key( $current['adapter'] );
		$adapter = isset( Adapters::all()[ $adapter ] ) ? $adapter : 'builtin';

		return array(
			'enabled'             => isset( $input['enabled'] ) ? min( 1, absint( $input['enabled'] ) ) : 0,
			'checkout_enabled'    => isset( $input['checkout_enabled'] ) ? min( 1, absint( $input['checkout_enabled'] ) ) : 0,
			'delete_on_uninstall' => isset( $input['delete_on_uninstall'] ) ? min( 1, absint( $input['delete_on_uninstall'] ) ) : 0,
			'adapter'             => $adapter,
			'minimum_conversion'  => isset( $input['minimum_conversion'] ) ? max( 1, absint( $input['minimum_conversion'] ) ) : max( 1, (int) $current['minimum_conversion'] ),
		);
	}

	/** Renders wallet settings. */
	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$settings = self::all();
		$adapters = Adapters::all();
		?>
		<div class="wrap customer-club-wallet-admin">
			<h1><?php echo esc_html__( 'Customer Club Wallet', 'customer-club-wallet' ); ?></h1>
			<p><?php echo esc_html__( 'Manage wallet payments and the optional Customer Club point conversion.', 'customer-club-wallet' ); ?></p>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Point conversion', 'customer-club-wallet' ); ?></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION ); ?>[enabled]" type="hidden" value="0">
							<label>
								<input name="<?php echo esc_attr( self::OPTION ); ?>[enabled]" type="checkbox" value="1" <?php checked( $settings['enabled'], 1 ); ?> <?php disabled( Plugin::customer_club_ready(), false ); ?>>
								<?php echo esc_html__( 'Enable point-to-wallet conversion', 'customer-club-wallet' ); ?>
							</label>
							<?php if ( ! Plugin::customer_club_ready() ) : ?>
								<p class="description"><?php echo esc_html__( 'Install and activate Customer Club 2.0.0 or newer to enable point conversion.', 'customer-club-wallet' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="customer-club-wallet-minimum"><?php echo esc_html__( 'Minimum points', 'customer-club-wallet' ); ?></label></th>
						<td>
							<input id="customer-club-wallet-minimum" min="1" name="<?php echo esc_attr( self::OPTION ); ?>[minimum_conversion]" step="1" type="number" value="<?php echo esc_attr( $settings['minimum_conversion'] ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="customer-club-wallet-adapter"><?php echo esc_html__( 'Wallet provider', 'customer-club-wallet' ); ?></label></th>
						<td>
						<select id="customer-club-wallet-adapter" name="<?php echo esc_attr( self::OPTION ); ?>[adapter]">
							<?php foreach ( $adapters as $id => $adapter ) : ?>
								<?php if ( $adapter instanceof Adapter_Interface ) : ?>
									<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $settings['adapter'], $id ); ?>><?php echo esc_html( $adapter->get_label() ); ?></option>
								<?php endif; ?>
							<?php endforeach; ?>
						</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Checkout spending', 'customer-club-wallet' ); ?></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION ); ?>[checkout_enabled]" type="hidden" value="0">
							<label>
								<input name="<?php echo esc_attr( self::OPTION ); ?>[checkout_enabled]" type="checkbox" value="1" <?php checked( $settings['checkout_enabled'], 1 ); ?>>
								<?php echo esc_html__( 'Allow customers to spend wallet credit at classic checkout', 'customer-club-wallet' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Data removal', 'customer-club-wallet' ); ?></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION ); ?>[delete_on_uninstall]" type="hidden" value="0">
							<label>
								<input name="<?php echo esc_attr( self::OPTION ); ?>[delete_on_uninstall]" type="checkbox" value="1" <?php checked( $settings['delete_on_uninstall'], 1 ); ?>>
								<?php echo esc_html__( 'Delete wallet balances and transaction tables when the plugin is deleted', 'customer-club-wallet' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<?php if ( Plugin::customer_club_ready() ) : ?>
				<p class="description">
					<?php
					echo wp_kses_post(
						sprintf(
							/* translators: 1: coin name, 2: formatted coin value. */
							__( 'Each %1$s currently adds %2$s to wallet credit.', 'customer-club-wallet' ),
							esc_html( \Customer_Club\Coin::name() ),
							wc_price( \Customer_Club\Coin::unit_value() )
						)
					);
					?>
				</p>
				<?php endif; ?>
				<?php submit_button( esc_html__( 'Save wallet settings', 'customer-club-wallet' ) ); ?>
			</form>
		</div>
		<?php
	}
}
