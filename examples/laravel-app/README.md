# CREEM Laravel Example App

A comprehensive reference implementation showing how to integrate the `creem/laravel` package into a Laravel application. Covers **every feature** of the package: checkouts, subscriptions, products, customers, transactions, licenses, discounts, and webhooks.

## Quick Start

All pages of the example need a logged-in user. Start with an app that has a login page with a route named `login`, for example one made with a starter kit. Adding a starter kit later can replace your `routes/web.php`.

1. **Install the package:**
   ```bash
   composer require creem/laravel
   ```

2. **Publish config and migrations:**
   ```bash
   php artisan vendor:publish --tag=creem-config
   php artisan vendor:publish --tag=creem-migrations
   php artisan migrate
   ```

3. **Configure `.env`:**
   ```env
   CREEM_API_KEY=creem_test_your_key_here
   ```

4. **Set up the webhook:** register `https://yourapp.com/creem/webhook` in the CREEM dashboard under **Developers > Webhook** (for an app on your own computer, see [Testing Webhooks Locally](#testing-webhooks-locally)). Then open the new webhook there and copy its signing secret to `.env`:
   ```env
   CREEM_WEBHOOK_SECRET=your_webhook_secret
   ```

5. Copy the example files into your Laravel project, except these three:

   - `routes/web.php`: add the example's routes and their `use` lines to your own file, because it may also load your login page.
   - `app/Models/User.php`: add the `Billable` trait to your own model, because the example's version may lack something that your app needs, such as `HasApiTokens` in Laravel 10.
   - `app/Providers/EventServiceProvider.php`: this depends on your `bootstrap/app.php`.
     - **It calls `Application::configure()`** (every new app since Laravel 11): leave the provider out. Laravel finds the listeners in `app/Listeners` automatically, and registering them again makes each one run twice.
     - **It doesn't** (Laravel 10, and upgraded apps that kept its structure): add the `$listen` entries and their `use` lines to your own provider, unless you turned on event discovery there.

6. Create the Blade views that the controllers show. They are not part of this example: `pricing`, `checkout.success`, `billing.index`, `billing.subscription`, `billing.subscriptions`, `customers.index`, `products.index` and `transactions.index`.

## Architecture Overview

```
app/
├── Http/Controllers/
│   ├── CheckoutController.php    ← Checkout flow (Facade + Billable trait)
│   ├── BillingController.php     ← Subscriptions, portal, transactions
│   ├── ProductController.php     ← Product CRUD
│   ├── CustomerController.php    ← Customer lookup, portal
│   ├── TransactionController.php ← Transaction search & details
│   ├── LicenseController.php     ← License activation/validation
│   └── DiscountController.php    ← Discount code management
├── Listeners/
│   ├── Concerns/
│   │   └── ResolvesCreemUser.php     ← Finds the user for the Handle… listeners
│   ├── HandleCheckoutCompleted.php   ← Link customer, grant access
│   ├── HandleSubscriptionChange.php  ← 9 subscription events
│   ├── HandleAccessChange.php        ← Convenience grant/revoke
│   ├── HandleRefundCreated.php       ← Process refunds
│   ├── HandleDisputeCreated.php      ← Handle chargebacks
│   └── LogAllWebhooks.php           ← Audit log for all events
├── Models/
│   └── User.php                  ← Billable trait (11 methods)
└── Providers/
    └── EventServiceProvider.php  ← All 15 events mapped (Laravel 10 structure only)
routes/
└── web.php                       ← 26 routes covering every feature
```

## What's Covered

### API Coverage (23/23 API Methods)

| Category | Methods | Controller |
|----------|---------|------------|
| **Checkouts** | `createCheckout`, `getCheckout` | `CheckoutController` |
| **Products** | `createProduct`, `getProduct`, `searchProducts` | `ProductController` |
| **Customers** | `getCustomer`, `listCustomers`, `customerBillingPortal` | `CustomerController` |
| **Subscriptions** | `getSubscription`, `searchSubscriptions`, `updateSubscription`, `upgradeSubscription`, `cancelSubscription`, `pauseSubscription`, `resumeSubscription` | `BillingController` |
| **Transactions** | `getTransaction`, `searchTransactions` | `TransactionController` |
| **Licenses** | `activateLicense`, `validateLicense`, `deactivateLicense` | `LicenseController` |
| **Discounts** | `createDiscount`, `getDiscount`, `deleteDiscount` | `DiscountController` |

### Webhook Event Coverage (15/15 Events)

| Event | Listener | Description |
|-------|----------|-------------|
| `CreemWebhookReceived` | `LogAllWebhooks` | Generic — fires for ALL webhooks |
| `CheckoutCompleted` | `HandleCheckoutCompleted` | Payment successful |
| `SubscriptionActive` | `HandleSubscriptionChange` | Subscription activated |
| `SubscriptionPaid` | `HandleSubscriptionChange` | Recurring payment collected |
| `SubscriptionTrialing` | `HandleSubscriptionChange` | Trial period started |
| `SubscriptionPaused` | `HandleSubscriptionChange` | Subscription paused |
| `SubscriptionScheduledCancel` | `HandleSubscriptionChange` | Cancellation scheduled |
| `SubscriptionCanceled` | `HandleSubscriptionChange` | Subscription canceled |
| `SubscriptionExpired` | `HandleSubscriptionChange` | Subscription expired |
| `SubscriptionPastDue` | `HandleSubscriptionChange` | Payment failed |
| `SubscriptionUpdated` | `HandleSubscriptionChange` | Subscription modified |
| `RefundCreated` | `HandleRefundCreated` | Refund issued |
| `DisputeCreated` | `HandleDisputeCreated` | Chargeback initiated |
| `AccessGranted` | `HandleAccessChange` | Convenience: grant access |
| `AccessRevoked` | `HandleAccessChange` | Convenience: revoke access |

### Billable Trait (11 Methods on User Model)

```php
// Customer management
$user->creemCustomerId();          // Get stored CREEM customer ID
$user->hasCreemCustomerId();       // Check if linked
$user->setCreemCustomerId($id);    // Link CREEM customer

// Checkout (auto-fills email and metadata)
$user->checkout('prod_...', ['success_url' => '...']);

// Billing portal
$user->billingPortalUrl()['customer_portal_link']; // Get self-service portal URL

// Data retrieval
$user->creemCustomer();            // Fetch customer profile
$user->creemSubscriptions();       // List subscriptions
$user->creemTransactions();        // List transactions

// Subscription management
$user->cancelSubscription('sub_...', 'scheduled');
$user->pauseSubscription('sub_...');
$user->resumeSubscription('sub_...');
```

### Artisan Commands

```bash
# Generate a webhook secret for your own tests (CREEM's webhooks need the one from the dashboard)
php artisan creem:webhook-secret
php artisan creem:webhook-secret --show          # Display current (masked)
php artisan creem:webhook-secret --show --plain  # Display full secret
php artisan creem:webhook-secret --force         # Overwrite existing

# List the products in your CREEM account
php artisan creem:list-products
```

## Key Patterns Demonstrated

### 1. Two Checkout Approaches

```php
// Facade — full control
$checkout = Creem::createCheckout($productId, [
    'success_url' => route('checkout.success'),
    'customer' => ['email' => $user->email],
    'metadata' => ['user_id' => $user->id],
    'discount_code' => 'SAVE20',
]);

// Billable trait — auto-fills email, metadata, customer ID
$checkout = $user->checkout($productId, [
    'success_url' => route('checkout.success'),
]);
```

### 2. Comprehensive Error Handling

```php
try {
    $result = Creem::createCheckout($productId, $params);
} catch (CreemRateLimitException $e) {
    // 429: Too many requests
} catch (CreemAuthenticationException $e) {
    // 401 or 403: Missing or invalid API key
} catch (CreemApiException $e) {
    // All other errors — includes trace ID for debugging
    Log::error("CREEM Error: {$e->getMessage()}", [
        'trace_id' => $e->getTraceId(),
    ]);
}
```

### 3. Convenience Access Events

```php
// Instead of listening to 5 separate events, handle 2 in one listener (HandleAccessChange):
public function handle(AccessGranted|AccessRevoked $event): void

// AccessGranted fires on: checkout.completed, subscription.active, subscription.paid
// AccessRevoked fires on: subscription.canceled, subscription.expired
```

### 4. User Resolution Strategy

```php
// The Handle… listeners find the user with App\Listeners\Concerns\ResolvesCreemUser:
// 1. metadata.model_id (set by the Billable trait). If metadata.model_type is another model,
//    such as a Team, they stop here, because the webhook isn't about a user
// 2. metadata.user_id (set manually)
// 3. customer.id → creem_customer_id column
// 4. customer.email (fallback)
//
// HandleCheckoutCompleted and HandleAccessChange also save the CREEM customer ID on the user,
// but only if the customer has the same email address as the user.
```

## Testing Webhooks Locally

**Option A: Cloudflare Tunnel (recommended)**
```bash
cloudflared tunnel --url http://localhost:8000
```

**Option B: ngrok**
```bash
ngrok http 8000
```

Then set the webhook URL in your [CREEM Dashboard](https://creem.io/dashboard):
```
https://your-tunnel-url/creem/webhook
```

## Routes Reference

| Method | URI | Controller | Purpose |
|--------|-----|------------|---------|
| GET | `/pricing` | `CheckoutController@pricing` | Display products |
| POST | `/checkout` | `CheckoutController@checkout` | Create checkout session |
| GET | `/checkout/success` | `CheckoutController@success` | Post-payment return |
| GET | `/billing` | `BillingController@index` | Billing dashboard |
| GET | `/billing/portal` | `BillingController@portal` | CREEM billing portal |
| POST | `/billing/subscriptions/{id}/cancel` | `BillingController` | Cancel subscription |
| POST | `/billing/subscriptions/{id}/pause` | `BillingController` | Pause subscription |
| POST | `/billing/subscriptions/{id}/resume` | `BillingController` | Resume subscription |
| POST | `/billing/subscriptions/{id}/upgrade` | `BillingController` | Upgrade plan |
| POST | `/billing/subscriptions/{id}/update` | `BillingController` | Update units/seats |
| GET | `/billing/subscriptions/{id}` | `BillingController` | View subscription |
| GET | `/billing/subscriptions` | `BillingController` | Search subscriptions |
| GET | `/products` | `ProductController@index` | List products |
| POST | `/products` | `ProductController@store` | Create product |
| GET | `/products/{id}` | `ProductController@show` | Get product |
| GET | `/customers` | `CustomerController@index` | List customers |
| GET | `/customers/show` | `CustomerController@show` | Get customer |
| GET | `/customers/{id}/portal` | `CustomerController@billingPortal` | Customer portal |
| GET | `/transactions` | `TransactionController@index` | Search transactions |
| GET | `/transactions/{id}` | `TransactionController@show` | Get transaction |
| POST | `/licenses/activate` | `LicenseController@activate` | Activate license |
| POST | `/licenses/validate` | `LicenseController@validateLicense` | Validate license |
| POST | `/licenses/deactivate` | `LicenseController@deactivate` | Deactivate license |
| POST | `/discounts` | `DiscountController@store` | Create discount |
| GET | `/discounts/show` | `DiscountController@show` | Get discount |
| DELETE | `/discounts/{id}` | `DiscountController@destroy` | Delete discount |
| POST | `/creem/webhook` | *(auto-registered)* | Webhook endpoint |
