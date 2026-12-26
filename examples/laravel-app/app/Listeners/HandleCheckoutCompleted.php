<?php

namespace App\Listeners;

use App\Listeners\Concerns\ResolvesCreemUser;
use Creem\Laravel\Events\CheckoutCompleted;
use Illuminate\Support\Facades\Log;

/**
 * Handle the checkout.completed webhook event.
 *
 * This fires when a customer successfully completes a payment.
 * It's the primary place to:
 *   - Link the CREEM customer to your local user
 *   - Grant access to purchased features
 *   - Send confirmation emails
 *   - Create internal order records
 *
 * Webhook payload includes:
 *   - id: Checkout session ID
 *   - product: { id, name, ... }
 *   - customer: { id, email, ... }
 *   - order: { id, ... }
 *   - subscription: { id, ... } (if recurring)
 *   - metadata: Your custom data from checkout creation
 */
class HandleCheckoutCompleted
{
    use ResolvesCreemUser;

    public function handle(CheckoutCompleted $event): void
    {
        $data = $event->payload;

        Log::info('CREEM: Checkout completed', [
            'checkout_id' => $data['id'] ?? null,
            'product_id' => $data['product']['id'] ?? null,
            'customer_email' => $data['customer']['email'] ?? null,
        ]);

        // ── 1. Find the local user ──────────────────────────────────
        // This finds no user if another model, such as a Team, made the checkout.
        $user = $this->resolveUser($data);

        if (! $user) {
            Log::warning('CREEM: Checkout completed but user not found', [
                'email' => $data['customer']['email'] ?? null,
                'metadata' => $data['metadata'] ?? [],
            ]);

            return;
        }

        // ── 2. Store the CREEM customer ID ──────────────────────────
        // This enables the Billable trait methods: creemSubscriptions(),
        // creemTransactions(), billingPortalUrl(), etc.
        $this->linkCustomer($user, $data);

        // ── 3. Grant access based on product ────────────────────────
        // Implement your business logic here. Examples:
        //
        // $user->update(['plan' => 'premium']);
        // $user->givePermissionTo('premium-features');
        // $user->subscription()->create([...]);
        // Mail::to($user)->send(new PurchaseConfirmation($data));
    }
}
