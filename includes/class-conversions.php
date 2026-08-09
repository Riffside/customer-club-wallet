<?php
/**
 * Safe point-to-wallet conversions.
 *
 * @package CustomerClubWallet
 */

namespace Customer_Club_Wallet;

defined( 'ABSPATH' ) || exit;

/** Coordinates idempotent conversions and their audit report. */
final class Conversions {

	/** Registers customer conversion handling. */
	public static function init() {
		add_action( 'admin_post_customer_club_wallet_convert', array( __CLASS__, 'handle_request' ) );
	}

	/** Returns the conversion table name. */
	private static function table() {
		global $wpdb;

		return $wpdb->prefix . 'customer_club_wallet_conversions';
	}

	/**
	 * Converts whole points using a caller-provided idempotency key.
	 *
	 * @param int    $user_id     WordPress user ID.
	 * @param int    $points      Positive whole-point amount.
	 * @param string $request_key Unique request key.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function convert( $user_id, $points, $request_key ) {
		global $wpdb;

		$user_id     = absint( $user_id );
		$points      = absint( $points );
		$request_key = sanitize_text_field( $request_key );
		if ( ! Settings::conversions_enabled() ) {
			return new \WP_Error( 'conversion_disabled', __( 'Point conversion is currently unavailable.', 'customer-club-wallet' ) );
		}
		if ( ! $user_id || '' === $request_key || $points < Settings::minimum_conversion() ) {
			return new \WP_Error( 'invalid_conversion', __( 'Choose a valid point amount that meets the minimum.', 'customer-club-wallet' ) );
		}

		$credit_minor = Adapters::to_minor( \Customer_Club\Coin::value_of( $points ) );
		$adapter      = Adapters::selected();
		if ( ! $adapter || ! $credit_minor ) {
			return new \WP_Error( 'invalid_wallet', __( 'The selected wallet is unavailable.', 'customer-club-wallet' ) );
		}

		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE request_key = %s LIMIT 1', $table, $request_key ), ARRAY_A );
		if ( $existing ) {
			if ( (int) $existing['user_id'] !== $user_id || (int) $existing['points'] !== $points ) {
				return new \WP_Error( 'request_conflict', __( 'This conversion request cannot be reused.', 'customer-club-wallet' ) );
			}
			if ( 'completed' === $existing['status'] ) {
				return $existing;
			}
			if ( 'failed' === $existing['status'] ) {
				return new \WP_Error( 'request_failed', __( 'This conversion request already failed. Submit a new request.', 'customer-club-wallet' ) );
			}
			$adapter = Adapters::get( $existing['adapter_id'] );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$inserted = $wpdb->insert(
				$table,
				array(
					'user_id'      => $user_id,
					'points'       => $points,
					'credit_minor' => $credit_minor,
					'adapter_id'   => $adapter->get_id(),
					'status'       => 'pending',
					'request_key'  => $request_key,
					'created_at'   => current_time( 'mysql', true ),
				),
				array( '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
			);
			if ( ! $inserted ) {
				return new \WP_Error( 'conversion_not_created', __( 'The conversion request could not be created.', 'customer-club-wallet' ) );
			}
			$existing = array(
				'id'           => (int) $wpdb->insert_id,
				'points'       => $points,
				'credit_minor' => $credit_minor,
			);
		}

		if ( ! $adapter || ! $adapter->is_available() ) {
			return new \WP_Error( 'wallet_unavailable', __( 'The wallet provider is unavailable.', 'customer-club-wallet' ) );
		}

		$conversion_id = absint( $existing['id'] );
		$debit_key     = 'wallet_conversion_debit:' . $request_key;
		$credit_key    = 'wallet_conversion_credit:' . $request_key;
		$restore_key   = 'wallet_conversion_restore:' . $request_key;
		$was_debited   = \Customer_Club\Points_Ledger::has_event( $debit_key );
		if ( ! $was_debited ) {
			$new_balance = \Customer_Club\Points_Ledger::debit_if_available( $user_id, $points, 'wallet_conversion', $debit_key, $conversion_id );
			if ( false === $new_balance ) {
				self::mark_failed( $conversion_id, 'insufficient_points' );
				return new \WP_Error( 'insufficient_points', __( 'You do not have enough points.', 'customer-club-wallet' ) );
			}
			$was_debited = true;
		}

		$wallet_balance = $adapter->credit( $user_id, (int) $existing['credit_minor'], $credit_key );
		if ( is_wp_error( $wallet_balance ) ) {
			if ( $was_debited && ! \Customer_Club\Points_Ledger::has_event( $restore_key ) ) {
				\Customer_Club\Points_Ledger::add( $user_id, $points, 'wallet_conversion_restore', $restore_key, $conversion_id );
			}
			self::mark_failed( $conversion_id, sanitize_key( $wallet_balance->get_error_code() ) );
			return $wallet_balance;
		}

		$completed_at = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'       => 'completed',
				'error_code'   => '',
				'completed_at' => $completed_at,
			),
			array( 'id' => $conversion_id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		$existing['status']         = 'completed';
		$existing['completed_at']   = $completed_at;
		$existing['wallet_balance'] = (int) $wallet_balance;

		return $existing;
	}

	/**
	 * Marks a failed conversion.
	 *
	 * @param int    $conversion_id Conversion row ID.
	 * @param string $code          Sanitized error code.
	 * @return void
	 */
	private static function mark_failed( $conversion_id, $code ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			self::table(),
			array(
				'status'     => 'failed',
				'error_code' => sanitize_key( $code ),
			),
			array( 'id' => absint( $conversion_id ) ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/** Handles a signed-in conversion form. */
	public static function handle_request() {
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}

		check_admin_referer( 'customer_club_wallet_convert' );
		$user_id = get_current_user_id();
		$all     = isset( $_POST['convert_all'] ) ? absint( wp_unslash( $_POST['convert_all'] ) ) : 0;
		$points  = $all ? \Customer_Club\Points_Ledger::balance( $user_id ) : ( isset( $_POST['points'] ) ? absint( wp_unslash( $_POST['points'] ) ) : 0 );
		$key     = isset( $_POST['request_key'] ) ? sanitize_text_field( wp_unslash( $_POST['request_key'] ) ) : '';
		$result  = self::convert( $user_id, $points, $key );
		$status  = is_wp_error( $result ) ? $result->get_error_code() : 'success';

		wp_safe_redirect( add_query_arg( 'wallet_conversion', sanitize_key( $status ), wc_get_account_endpoint_url( Account::ENDPOINT ) ) );
		exit;
	}

	/** Renders a bounded conversion report. */
	public static function render_report_page() {
		global $wpdb;

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 100', self::table() ) );
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Wallet conversions', 'customer-club-wallet' ); ?></h1>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php echo esc_html__( 'User', 'customer-club-wallet' ); ?></th>
						<th><?php echo esc_html__( 'Points', 'customer-club-wallet' ); ?></th>
						<th><?php echo esc_html__( 'Credit', 'customer-club-wallet' ); ?></th>
						<th><?php echo esc_html__( 'Status', 'customer-club-wallet' ); ?></th>
						<th><?php echo esc_html__( 'Date', 'customer-club-wallet' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( $rows ) : ?>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( get_edit_user_link( $row->user_id ) ); ?>">#<?php echo esc_html( $row->user_id ); ?></a></td>
								<td><?php echo esc_html( number_format_i18n( $row->points ) ); ?></td>
								<td><?php echo wp_kses_post( wc_price( Adapters::from_minor( $row->credit_minor ) ) ); ?></td>
								<td><?php echo esc_html( $row->status ); ?></td>
								<td><?php echo esc_html( get_date_from_gmt( $row->created_at ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php else : ?>
						<tr><td colspan="5"><?php echo esc_html__( 'No conversions have been recorded yet.', 'customer-club-wallet' ); ?></td></tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
