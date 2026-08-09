# Customer Club Wallet

Customer Club Wallet is an independent WooCommerce store-credit plugin. Customer Club 2.0 or newer is optional and enables audited point-to-wallet conversion.

## Features

- Built-in wallet balances stored in integer minor currency units.
- Immutable, idempotent credit, debit, and restoration events.
- Optional conversion from Customer Club points to wallet credit.
- Optional classic-checkout wallet spending.
- Automatic restoration after failed, cancelled, partially refunded, or fully refunded orders.
- Provider interfaces for third-party wallet adapters.
- Customer account page and bounded administrator reports.
- `[customer_club_wallet_balance]` shortcode for the signed-in customer's balance.
- WordPress privacy-policy guidance and personal-data export integration.
- HPOS compatibility and conservative Cart/Checkout Blocks declaration.

## Requirements

- WordPress 6.4 or newer
- PHP 7.4 or newer
- WooCommerce 8.3 or newer
- Customer Club 2.0.0 or newer only when point conversion is required

## Data ownership

The plugin owns the `customer_club_wallet_settings` option and three bounded custom tables for balances, immutable transactions, and conversion requests. Deactivation and updates never remove data. Uninstall also preserves data unless the administrator explicitly enables deletion first. No automatic migration runs from Customer Club; an existing site's data can be transferred on its own deployment schedule.

## Development

```bash
composer install
composer lint:php
composer lint
composer test
```

## License

GPL-2.0-or-later
