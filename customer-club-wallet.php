<?php
/**
 * Plugin Name:       Customer Club Wallet
 * Plugin URI:        https://github.com/mamadflat/customer-club-wallet
 * Description:       An auditable WooCommerce wallet with optional Customer Club point conversion.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.3
 * WC tested up to:   10.4
 * Author:            mohamad ahrari
 * Author URI:        https://github.com/mamadflat
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       customer-club-wallet
 * Domain Path:       /languages
 *
 * @package CustomerClubWallet
 */

defined( 'ABSPATH' ) || exit;

define( 'CUSTOMER_CLUB_WALLET_VERSION', '1.0.0' );
define( 'CUSTOMER_CLUB_WALLET_FILE', __FILE__ );
define( 'CUSTOMER_CLUB_WALLET_PATH', plugin_dir_path( __FILE__ ) );
define( 'CUSTOMER_CLUB_WALLET_URL', plugin_dir_url( __FILE__ ) );

require_once CUSTOMER_CLUB_WALLET_PATH . 'includes/class-plugin.php';
require_once CUSTOMER_CLUB_WALLET_PATH . 'includes/class-installer.php';
require_once CUSTOMER_CLUB_WALLET_PATH . 'includes/class-adapter-interface.php';
require_once CUSTOMER_CLUB_WALLET_PATH . 'includes/class-spendable-adapter-interface.php';
require_once CUSTOMER_CLUB_WALLET_PATH . 'includes/class-builtin-adapter.php';
require_once CUSTOMER_CLUB_WALLET_PATH . 'includes/class-adapters.php';
require_once CUSTOMER_CLUB_WALLET_PATH . 'includes/class-settings.php';
require_once CUSTOMER_CLUB_WALLET_PATH . 'includes/class-conversions.php';
require_once CUSTOMER_CLUB_WALLET_PATH . 'includes/class-account.php';
require_once CUSTOMER_CLUB_WALLET_PATH . 'includes/class-checkout.php';
require_once CUSTOMER_CLUB_WALLET_PATH . 'includes/class-privacy.php';
require_once CUSTOMER_CLUB_WALLET_PATH . 'includes/class-admin.php';

register_activation_hook( __FILE__, array( 'Customer_Club_Wallet\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Customer_Club_Wallet\\Installer', 'deactivate' ) );
add_action( 'before_woocommerce_init', array( 'Customer_Club_Wallet\\Plugin', 'declare_woocommerce_compatibility' ) );
add_action( 'plugins_loaded', array( 'Customer_Club_Wallet\\Plugin', 'instance' ), 30 );
