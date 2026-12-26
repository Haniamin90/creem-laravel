# Changelog

All notable changes to `creem/laravel` will be documented in this file.

## Unreleased

### Added
- Support for Laravel 13 (requires PHP 8.3+)
- Support for Guzzle 8, which new Laravel 13 apps install by default
- `CreemRateLimitException::getRetryAfter()` returns the number of seconds to wait after a 429 answer, or `null` if CREEM doesn't say
- Demo app: pages for customers, subscriptions, transactions, licenses and discounts, and a button that creates sample products

### Changed

Check these points before you upgrade from 1.0.0.

**Webhooks**
- A webhook that fails the signature check now gets a 403 answer. Before, it threw a `WebhookVerificationException`, which ended in a 500 answer and an error in the Laravel log. The 403 is not logged, so if webhooks stop arriving, look for it in the CREEM dashboard or in your access log. Update code and tests that expect the exception or the 500
- The webhook route now accepts 120 webhooks per minute from one IP address. Above that it answers 429, and CREEM sends the webhook again later. The counter is kept in your app's default cache, so make sure that this cache works
- The webhook events now only contain the data from the request body, because that is what CREEM signs. If you added your own parameters to the webhook URL, read them with `request()->query()` in a listener that isn't queued
- `Billable::checkout()` stores the short class name (`User`) in the `model_type` metadata instead of the full one (`App\Models\User`). Code that uses it as a class name, as the example `HandleCheckoutCompleted` listener did, stops with `Class "User" not found`. Webhooks for subscriptions that started with 1.0.0 still contain the full name, so accept both, for example with `class_basename($metadata['model_type']) === 'User'`

**API calls**
- `creemSubscriptions()` and `creemTransactions()` return an empty list if the user has no CREEM customer ID. Before, they asked CREEM for the records of all customers. If your app shows these lists, check whether users without an ID could see other customers' data. To get the records of all customers, call `Creem::searchSubscriptions()` or `Creem::searchTransactions()`
- `CREEM_API_URL` must start with `https://`. Otherwise the first API call throws an `InvalidArgumentException`. If your tests use a mock server on an `http://` address, pass a fake HTTP client to `CreemClient::setHttpClient()` instead
- Updating, upgrading, canceling, pausing or resuming a subscription and deleting a discount throw an `InvalidArgumentException` if the ID is empty or contains anything other than letters, digits, `_` and `-`. Before, the request was sent and ended in a `CreemApiException`. If the ID comes from a URL or a form, check it first or catch both
- A 401 answer now throws a `CreemAuthenticationException`, as a 403 already did. It is still a `CreemApiException`, so this only matters if your code handles the two differently
- The messages for connection problems, 5xx answers and unreadable answers no longer contain the technical details. Read them from `$e->getPrevious()->getMessage()` if you log them or search in them

**Commands**
- `creem:sync-products` is now called `creem:list-products` and no longer has a `--limit` option. The event it fires is now called `creem.products.listed` instead of `creem.products.synced`. Rename both in scheduled tasks, scripts and listeners. A listener for the old event name is no longer called, and there is no error
- `creem:webhook-secret --show` hides most of the secret. If a script reads the secret from it, add `--plain`

### Removed
- The `webhook_tolerance` setting (`CREEM_WEBHOOK_TOLERANCE`). It never had an effect, because the package doesn't check how old a webhook is. You can delete it from your `config/creem.php` and `.env`

### Fixed
- The API key is no longer sent along when the API redirects to a different address. The request now stops with a `CreemApiException`; redirects within the same address still work
- With Guzzle 7, a redirect to a malformed address threw an `InvalidArgumentException` instead of a `CreemApiException`
- Anyone who got hold of a signed webhook could send it again with different data in the URL, and the package used that data
- `creem:webhook-secret` reported success without saving the secret if `.env` only had a commented-out `# CREEM_WEBHOOK_SECRET=` line
- `creem:webhook-secret` and the README told you to generate the webhook secret yourself, but CREEM makes its own. If CREEM's webhooks fail the signature check, copy the signing secret from **Developers > Webhook** in the CREEM dashboard to `CREEM_WEBHOOK_SECRET`
- Rolling back the `creem_customer_id` migration failed on SQLite and SQL Server. If you have already published the migration, add `$table->dropUnique(['creem_customer_id']);` above the `dropColumn` line in your copy
- README: it now shows the change that the `creem_customer_id` migration needs on SQL Server, where it fails as soon as two users have no CREEM customer
- README: the examples for page sizes, seats, activated licenses and discount codes used field names that the CREEM API doesn't have
- README: it now says that your app has to save the CREEM customer ID, for example when a checkout is completed
- README: the `ManageUserAccess` and `LogAllWebhooks` listeners did not work when copied into an app as shown
- README and example app: in apps whose `bootstrap/app.php` calls `Application::configure()` (every new app since Laravel 11), following the listener setup made each listener run twice per webhook. If that is your app, remove the listeners in `app/Listeners` from your `$listen` array
- Demo app: every page failed with the sample `APP_KEY` from its README

If you copied files from the example app, copy these again, and put your own changes back in afterwards. That includes the lines in the listeners that give or take access, because the example only has them as comments:
- `User`: on Laravel 10, it stored passwords as plain text unless your code hashed them. Check your `users` table for such passwords. It also broke `User::factory()`. If you changed this file, only take over `$casts` and `HasFactory`
- All listeners, together with the new file `app/Listeners/Concerns/ResolvesCreemUser.php`:
  - `HandleCheckoutCompleted` stops with `Class "User" not found` after every checkout made with the `Billable` trait of this version. It also saved the CREEM customer ID on the user if the payment was made with someone else's email address, which gives the user access to that person's billing portal. IDs that are already saved stay as they are. If `$user->creemCustomer()['email']` is another person's address, and not just an older or second address of the user, set `creem_customer_id` to `null` in your `users` table
  - `HandleAccessChange` could give or take access on the wrong account, for example if a user also paid for a team, or paid with another user's email address
  - `HandleSubscriptionChange`, `HandleRefundCreated` and `HandleDisputeCreated` never found the user, because they looked for a `customer_id` that their webhooks don't have. So your own lines in them now run for the first time, and a mistake in them ends in a 500 answer. The comments in 1.0.0 had some wrong field names, so take the names from the comments in the new files, for example `$data['current_period_end_date']` instead of `$data['current_period_end']`, and `$data['transaction']['id']` instead of `$data['transaction_id']`. Also cast your own date columns to `datetime`, because MySQL and MariaDB refuse CREEM's date format
  - In your own lines, write `$data['customer']['id']` instead of `$customerId`, which no longer exists, and check that the new file still imports the classes you use, such as `User`
- `LicenseController`: on Laravel 10, all license routes failed. The action is now called `validateLicense`, so change `'validate'` to `'validateLicense'` in your route as well. It also reported expired and disabled keys as valid
- `BillingController` and `CustomerController`: opening the billing portal failed, and changing the number of seats sent a field that the CREEM API doesn't have
- `DiscountController`: it accepted discounts without a product, and fixed discounts without a currency, which CREEM refuses
- `ProductController`: it sent the price as text, but the CREEM API expects a whole number
- `ProductController`, `CustomerController`, `TransactionController` and `DiscountController`: their `show` actions answered 404 for every error from CREEM, even for a wrong API key or an outage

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
- 73 PHPUnit tests with 137 assertions
- Support for Laravel 10, 11, and 12
- Support for PHP 8.1+
- GitHub Actions CI with PHP 8.1–8.4 × Laravel 10–12 matrix
- Laravel Pint code style enforcement
- Docker-based demo app with glassmorphism UI (`examples/demo/`)
