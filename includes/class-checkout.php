<?php
/**
 * Classic checkout payments from wallet credit.
 *
 * @package CustomerClubWallet
 */

namespace Customer_Club_Wallet;

defined( 'ABSPATH' ) || exit;

/** Applies wallet credit and reconciles order lifecycle events. */
final class Checkout {

	const SESSION_KEY    = 'customer_club_wallet_spend_minor';
	const META_REQUESTED = '_customer_club_wallet_requested_minor';
	const META_DEBITED   = '_customer_club_wallet_debited_minor';
	const META_RESTORED  = '_customer_club_wallet_restored_minor';
	const META_GROSS     = '_customer_club_wallet_gross_minor';
	const META_ADAPTER   = '_customer_club_wallet_adapter';
	const META_STATE     = '_customer_club_wallet_state';
	const FEE_META       = '_customer_club_wallet_fee';

	/** Registers checkout and order hooks. */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_customer_club_wallet_apply_balance', array( __CLASS__, 'ajax_apply_balance' ) );
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'apply_cart_fee' ), 35 );
		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'render_panel' ), 18 );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_checkout' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'capture_order' ), 25, 2 );
		add_action( 'woocommerce_checkout_create_order_fee_item', array( __CLASS__, 'mark_fee_item' ), 10, 4 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'debit_order' ), 15, 3 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'handle_partial_refund' ), 20, 2 );
		add_action( 'woocommerce_order_status_failed', array( __CLASS__, 'restore_failed_order' ) );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'restore_cancelled_order' ) );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'restore_refunded_order' ) );
		add_action( 'woocommerce_cart_emptied', array( __CLASS__, 'clear_selection' ) );
	}

	/** Loads scoped checkout assets. */
	public static function enqueue_assets() {
		if ( ! is_user_logged_in() || ! Settings::checkout_enabled() || ! is_checkout() ) {
			return;
		}

		wp_enqueue_style(
			'customer-club-wallet-checkout',
			CUSTOMER_CLUB_WALLET_URL . 'assets/public/checkout.css',
			array(),
			CUSTOMER_CLUB_WALLET_VERSION
		);
		wp_enqueue_script(
			'customer-club-wallet-checkout',
			CUSTOMER_CLUB_WALLET_URL . 'assets/public/checkout.js',
			array( 'jquery' ),
			CUSTOMER_CLUB_WALLET_VERSION,
			true
		);
		wp_localize_script(
			'customer-club-wallet-checkout',
			'customerClubWalletCheckout',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'customer_club_wallet_checkout' ),
				'working' => __( 'Updating your order...', 'customer-club-wallet' ),
				'failed'  => __( 'Wallet credit could not be applied.', 'customer-club-wallet' ),
			)
		);
	}

	/**
	 * Clamps a requested amount to wallet balance and payable total.
	 *
	 * @param int $requested_minor Requested integer currency minor units.
	 * @param int $balance_minor   Available wallet balance in minor units.
	 * @param int $payable_minor   Current payable order value in minor units.
	 * @return int
	 */
	public static function clamp_amount( $requested_minor, $balance_minor, $payable_minor ) {
		return max( 0, min( (int) $requested_minor, max( 0, (int) $balance_minor ), max( 0, (int) $payable_minor ) ) );
	}

	/**
	 * Returns the current cart total before the wallet deduction.
	 *
	 * @param \WC_Cart|null $cart Optional WooCommerce cart.
	 * @return int
	 */
	public static function cart_payable_minor( $cart = null ) {
		$cart = $cart ? $cart : ( function_exists( 'WC' ) ? WC()->cart : null );
		if ( ! $cart ) {
			return 0;
		}

		$total = (float) $cart->get_cart_contents_total()
			+ (float) $cart->get_cart_contents_tax()
			+ (float) $cart->get_shipping_total()
			+ (float) $cart->get_shipping_tax();
		foreach ( $cart->get_fees() as $fee ) {
			if ( self::fee_name() !== $fee->name ) {
				$total += (float) $fee->total + (float) $fee->tax;
			}
		}

		return Adapters::to_minor( max( 0, $total ) );
	}

	/** Returns the selected session amount. */
	private static function selected_minor() {
		return function_exists( 'WC' ) && WC()->session ? max( 0, (int) WC()->session->get( self::SESSION_KEY, 0 ) ) : 0;
	}

	/**
	 * Stores the selected session amount.
	 *
	 * @param int $amount_minor Integer currency minor units.
	 * @return void
	 */
	private static function set_selected_minor( $amount_minor ) {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION_KEY, max( 0, (int) $amount_minor ) );
		}
	}

	/** Clears checkout wallet selection. */
	public static function clear_selection() {
		self::set_selected_minor( 0 );
	}

	/**
	 * Returns current wallet and payable limits.
	 *
	 * @param \WC_Cart|null $cart Optional WooCommerce cart.
	 * @return array<string, int|Spendable_Adapter_Interface|null>
	 */
	private static function limits( $cart = null ) {
		$adapter = Settings::checkout_enabled() ? Adapters::spendable() : null;
		$user_id = get_current_user_id();
		$balance = $adapter && $user_id ? max( 0, (int) $adapter->get_balance_minor( $user_id ) ) : 0;
		$payable = self::cart_payable_minor( $cart );

		return array(
			'adapter' => $adapter,
			'balance' => $balance,
			'payable' => $payable,
			'maximum' => min( $balance, $payable ),
		);
	}

	/**
	 * Applies selected credit as a non-taxable fee.
	 *
	 * @param \WC_Cart $cart WooCommerce cart.
	 * @return void
	 */
	public static function apply_cart_fee( $cart ) {
		if ( ( is_admin() && ! wp_doing_ajax() ) || ! is_user_logged_in() || ! Settings::checkout_enabled() ) {
			return;
		}

		$limits   = self::limits( $cart );
		$selected = self::clamp_amount( self::selected_minor(), $limits['balance'], $limits['payable'] );
		self::set_selected_minor( $selected );
		if ( $selected > 0 ) {
			$cart->add_fee( self::fee_name(), -Adapters::from_minor( $selected ), false );
		}
	}

	/** Applies or removes maximum available wallet credit. */
	public static function ajax_apply_balance() {
		check_ajax_referer( 'customer_club_wallet_checkout', 'nonce' );
		if ( ! is_user_logged_in() || ! Settings::checkout_enabled() || ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_error( array( 'message' => __( 'Wallet payments are unavailable.', 'customer-club-wallet' ) ), 403 );
		}

		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'apply';
		if ( 'remove' === $mode ) {
			self::clear_selection();
			WC()->cart->calculate_totals();
			wp_send_json_success( array( 'message' => __( 'Wallet credit was removed from this order.', 'customer-club-wallet' ) ) );
		}

		$limits = self::limits();
		$amount = max( 0, (int) $limits['maximum'] );
		if ( $amount <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'No wallet credit is available for this order.', 'customer-club-wallet' ) ), 400 );
		}

		self::set_selected_minor( $amount );
		WC()->cart->calculate_totals();
		wp_send_json_success( array( 'message' => __( 'Wallet credit was applied to this order.', 'customer-club-wallet' ) ) );
	}

	/** Renders one minimal wallet action above Place order. */
	public static function render_panel() {
		if ( ! is_user_logged_in() || ! Settings::checkout_enabled() ) {
			return;
		}

		$limits   = self::limits();
		$selected = self::clamp_amount( self::selected_minor(), $limits['balance'], $limits['payable'] );
		if ( $limits['payable'] <= 0 || ( $limits['maximum'] <= 0 && $selected <= 0 ) ) {
			return;
		}
		?>
		<div class="customer-club-wallet-checkout" data-wallet-checkout dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<div>
				<strong><?php echo esc_html__( 'Wallet balance', 'customer-club-wallet' ); ?></strong>
				<span><?php echo wp_kses_post( wc_price( Adapters::from_minor( $limits['balance'] ) ) ); ?></span>
			</div>
			<button class="button" data-wallet-action="<?php echo $selected > 0 ? 'remove' : 'apply'; ?>" type="button">
				<?php echo $selected > 0 ? esc_html__( 'Remove credit', 'customer-club-wallet' ) : esc_html__( 'Use wallet credit', 'customer-club-wallet' ); ?>
			</button>
			<small data-wallet-status aria-live="polite">
				<?php
				if ( $selected > 0 ) {
					echo wp_kses_post(
						sprintf(
							/* translators: %s: formatted wallet amount. */
							__( '%s is applied.', 'customer-club-wallet' ),
							wc_price( Adapters::from_minor( $selected ) )
						)
					);
				}
				?>
			</small>
		</div>
		<?php
	}

	/**
	 * Validates the selected amount before order creation.
	 *
	 * @param array<string, mixed> $data   Submitted checkout data.
	 * @param \WP_Error            $errors Checkout validation errors.
	 * @return void
	 */
	public static function validate_checkout( $data, $errors ) {
		unset( $data );

		$selected = self::selected_minor();
		if ( $selected <= 0 ) {
			return;
		}

		$limits = self::limits();
		if ( ! $limits['adapter'] || self::clamp_amount( $selected, $limits['balance'], $limits['payable'] ) !== $selected ) {
			$errors->add( 'customer_club_wallet_changed', __( 'Your wallet balance or order total changed. Apply the credit again.', 'customer-club-wallet' ) );
		}
	}

	/**
	 * Stores a wallet snapshot on the order.
	 *
	 * @param \WC_Order            $order Order being created.
	 * @param array<string, mixed> $data  Submitted checkout data.
	 * @return void
	 */
	public static function capture_order( $order, $data ) {
		unset( $data );

		$selected = self::selected_minor();
		$adapter  = Adapters::spendable();
		if ( $selected <= 0 || ! $adapter ) {
			return;
		}

		$order->update_meta_data( self::META_REQUESTED, $selected );
		$order->update_meta_data( self::META_DEBITED, 0 );
		$order->update_meta_data( self::META_RESTORED, 0 );
		$order->update_meta_data( self::META_GROSS, Adapters::to_minor( $order->get_total() ) + $selected );
		$order->update_meta_data( self::META_ADAPTER, $adapter->get_id() );
		$order->update_meta_data( self::META_STATE, 'pending' );
	}

	/**
	 * Marks the generated fee item.
	 *
	 * @param \WC_Order_Item_Fee $item    Fee order item.
	 * @param string             $fee_key Fee key.
	 * @param object             $fee     Cart fee object.
	 * @param \WC_Order          $order   Order being created.
	 * @return void
	 */
	public static function mark_fee_item( $item, $fee_key, $fee, $order ) {
		unset( $fee_key, $order );
		if ( isset( $fee->name ) && self::fee_name() === $fee->name ) {
			$item->add_meta_data( self::FEE_META, 1, true );
		}
	}

	/**
	 * Debits wallet credit before gateway processing.
	 *
	 * @param int                  $order_id WooCommerce order ID.
	 * @param array<string, mixed> $posted   Submitted checkout data.
	 * @param \WC_Order            $order    WooCommerce order.
	 * @return void
	 * @throws \Exception When the wallet debit fails before gateway processing.
	 */
	public static function debit_order( $order_id, $posted, $order ) {
		unset( $posted );

		$order  = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		$amount = $order ? (int) $order->get_meta( self::META_REQUESTED, true ) : 0;
		if ( ! $order || $amount <= 0 || 'debited' === $order->get_meta( self::META_STATE, true ) ) {
			return;
		}

		$user_id = (int) $order->get_user_id();
		$adapter = Adapters::spendable( $order->get_meta( self::META_ADAPTER, true ) );
		$result  = $adapter && $user_id ? $adapter->debit( $user_id, $amount, 'wallet_checkout_debit:order:' . $order->get_id() ) : new \WP_Error( 'wallet_unavailable' );
		if ( is_wp_error( $result ) ) {
			self::clear_selection();
			$order->update_meta_data( self::META_STATE, 'failed' );
			self::remove_fee( $order );
			$order->set_status( 'failed' );
			$order->save();
			throw new \Exception( esc_html__( 'Wallet payment failed. No credit was charged.', 'customer-club-wallet' ) );
		}

		$order->update_meta_data( self::META_DEBITED, $amount );
		$order->update_meta_data( self::META_STATE, 'debited' );
		$order->add_order_note(
			sprintf(
				/* translators: %s: formatted wallet amount. */
				__( '%s was debited from wallet credit.', 'customer-club-wallet' ),
				wp_strip_all_tags( wc_price( Adapters::from_minor( $amount ) ) )
			)
		);
		$order->save();
		self::clear_selection();
	}

	/**
	 * Restores a proportional share after a partial refund.
	 *
	 * @param int $order_id  WooCommerce order ID.
	 * @param int $refund_id WooCommerce refund ID.
	 * @return void
	 */
	public static function handle_partial_refund( $order_id, $refund_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$debited = (int) $order->get_meta( self::META_DEBITED, true );
		$gross   = (int) $order->get_meta( self::META_GROSS, true );
		if ( $debited <= 0 || $gross <= 0 ) {
			return;
		}

		$refunded_minor = 0;
		foreach ( $order->get_refunds() as $refund ) {
			$refunded_minor += Adapters::to_minor( abs( (float) $refund->get_amount() ) );
		}
		$target = min( $debited, (int) floor( $debited * min( 1, $refunded_minor / $gross ) ) );
		self::restore_to_target( $order, $target, 'wallet_checkout_refund:' . absint( $refund_id ) );
	}

	/**
	 * Restores credit after failure.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @return void
	 */
	public static function restore_failed_order( $order_id ) {
		self::restore_all( $order_id, 'failed', true );
	}

	/**
	 * Restores credit after cancellation.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @return void
	 */
	public static function restore_cancelled_order( $order_id ) {
		self::restore_all( $order_id, 'cancelled', true );
	}

	/**
	 * Restores credit after a full refund.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @return void
	 */
	public static function restore_refunded_order( $order_id ) {
		self::restore_all( $order_id, 'refunded', false );
	}

	/**
	 * Restores the remaining debit.
	 *
	 * @param int    $order_id       WooCommerce order ID.
	 * @param string $reason         Restoration reason.
	 * @param bool   $remove_discount Whether to remove the retryable order fee.
	 * @return void
	 */
	private static function restore_all( $order_id, $reason, $remove_discount ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$debited = (int) $order->get_meta( self::META_DEBITED, true );
		if ( $debited <= 0 ) {
			return;
		}

		$restored = self::restore_to_target( $order, $debited, 'wallet_checkout_restore:' . sanitize_key( $reason ) . ':order:' . $order->get_id() );
		if ( $restored && $remove_discount ) {
			self::remove_fee( $order );
		}
	}

	/**
	 * Reconciles restored credit to a cumulative target.
	 *
	 * @param \WC_Order $order     WooCommerce order.
	 * @param int       $target    Cumulative target in integer minor units.
	 * @param string    $event_key Unique restoration event key.
	 * @return bool
	 */
	private static function restore_to_target( $order, $target, $event_key ) {
		$debited  = (int) $order->get_meta( self::META_DEBITED, true );
		$restored = (int) $order->get_meta( self::META_RESTORED, true );
		$target   = min( $debited, max( 0, (int) $target ) );
		$delta    = $target - $restored;
		if ( $delta <= 0 ) {
			return false;
		}

		$adapter = Adapters::spendable( $order->get_meta( self::META_ADAPTER, true ) );
		$user_id = (int) $order->get_user_id();
		$result  = $adapter && $user_id ? $adapter->restore( $user_id, $delta, $event_key ) : new \WP_Error( 'wallet_unavailable' );
		if ( is_wp_error( $result ) ) {
			$order->add_order_note( __( 'Automatic wallet restoration requires administrator review.', 'customer-club-wallet' ) );
			$order->save();
			return false;
		}

		$order->update_meta_data( self::META_RESTORED, $target );
		$order->update_meta_data( self::META_STATE, $target >= $debited ? 'restored' : 'partially_restored' );
		$order->save();

		return true;
	}

	/**
	 * Removes the wallet fee from a retryable order.
	 *
	 * @param \WC_Order $order WooCommerce order.
	 * @return void
	 */
	private static function remove_fee( $order ) {
		$changed = false;
		foreach ( $order->get_items( 'fee' ) as $item_id => $item ) {
			if ( $item->get_meta( self::FEE_META, true ) ) {
				$order->remove_item( $item_id );
				$changed = true;
			}
		}
		if ( $changed ) {
			$order->calculate_totals( false );
			$order->save();
		}
	}

	/** Returns the localized fee label. */
	private static function fee_name() {
		return __( 'Wallet credit', 'customer-club-wallet' );
	}

	/** Renders a bounded HPOS-compatible payment report. */
	public static function render_report_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$orders = wc_get_orders(
			array(
				'limit'      => 100,
				'orderby'    => 'date',
				'order'      => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded HPOS report.
				'meta_query' => array(
					array(
						'key'     => self::META_DEBITED,
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Wallet payments', 'customer-club-wallet' ); ?></h1>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php echo esc_html__( 'Order', 'customer-club-wallet' ); ?></th>
						<th><?php echo esc_html__( 'Used', 'customer-club-wallet' ); ?></th>
						<th><?php echo esc_html__( 'Restored', 'customer-club-wallet' ); ?></th>
						<th><?php echo esc_html__( 'State', 'customer-club-wallet' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $orders ) ) : ?>
						<tr><td colspan="4"><?php echo esc_html__( 'No wallet payments have been recorded.', 'customer-club-wallet' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $orders as $order ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a></td>
								<td><?php echo wp_kses_post( wc_price( Adapters::from_minor( (int) $order->get_meta( self::META_DEBITED, true ) ) ) ); ?></td>
								<td><?php echo wp_kses_post( wc_price( Adapters::from_minor( (int) $order->get_meta( self::META_RESTORED, true ) ) ) ); ?></td>
								<td><?php echo esc_html( sanitize_key( $order->get_meta( self::META_STATE, true ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
