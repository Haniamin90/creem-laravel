# Changelog

All notable changes to `creem/laravel` will be documented in this file.

## Unreleased

### Added
- Support for Laravel 13 (requires PHP 8.3+)
- Support for Guzzle 8, which new Laravel 13 apps install by default

### Changed
- `Billable::checkout()` stores the short class name (`User`) in the `model_type` metadata instead of the full one (`App\Models\User`). If your own code uses `model_type` as a class name, as the example `HandleCheckoutCompleted` listener did, update it before you upgrade from 1.0.0
- The `creem:sync-products` command is now called `creem:list-products` and no longer has a `--limit` option

### Fixed
- The API key is no longer sent along when the API redirects to a different address. The request now stops with a `CreemApiException`; redirects within the same address still work
- Rolling back the `creem_customer_id` migration failed on SQLite. If you have already published the migration, add `$table->dropUnique(['creem_customer_id']);` above the `dropColumn` line in your copy
- README and example app: in apps whose `bootstrap/app.php` calls `Application::configure()` (every new app since Laravel 11), following the listener setup made each listener run twice per webhook. If that is your app, remove the listeners in `app/Listeners` from your `$listen` array
- README: the `ManageUserAccess` and `LogAllWebhooks` listeners did not work when copied into an app as shown
- Example app: `HandleCheckoutCompleted` crashed with `Class "User" not found` after a checkout made with the `Billable` trait
- Example app: the README still listed the old `creem:sync-products` command

## 1.0.0 - 2026-02-20

### Added
- Initial release
- Full CREEM API coverage: Products, Checkouts, Subscriptions, Customers, Transactions, Licenses, Discounts
- `Creem` Facade with 24 API methods
- Webhook signature verification middleware (HMAC-SHA256)
- 15 typed Laravel events for all webhook types (12 webhook events + `AccessGranted`, `AccessRevoked`, `CreemWebhookReceived`)
- `AccessGranted` / `AccessRevoked` convenience events (mirrors TypeScript SDK pattern)
- `WebhookEventType` constants class with `shouldGrantAccess()`/`shouldRevokeAccess()` helpers
- `Billable` trait for Eloquent models
- `creem:webhook-secret` Artisan command
- `creem:sync-products` Artisan command
- Auto sandbox/production detection based on API key prefix
- Published config with environment variable support
- Migration for `creem_customer_id` column
- 78 PHPUnit tests with 148 assertions
- Support for Laravel 10, 11, and 12
- Support for PHP 8.1+
- GitHub Actions CI with PHP 8.1–8.4 × Laravel 10–12 matrix
- Laravel Pint code style enforcement
- Docker-based demo app with glassmorphism UI (`examples/demo/`)
