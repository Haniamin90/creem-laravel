<?php

namespace App\Listeners\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Find the local user for a CREEM webhook, and link the CREEM customer to it.
 *
 * The listeners share this, so that they always agree on the user.
 */
trait ResolvesCreemUser
{
    /**
     * Find the user that a webhook belongs to.
     *
     * Strategy: metadata.model_id → metadata.user_id → CREEM customer ID → customer email
     *
     * @param  array<string, mixed>  $data  The object part of the webhook.
     */
    private function resolveUser(array $data): ?User
    {
        // CREEM copies the metadata of a checkout to its subscription. Refunds and
        // disputes contain both of them.
        $metadata = $data['metadata'] ?? $data['subscription']['metadata'] ?? $data['checkout']['metadata'] ?? [];

        // The Billable trait sets model_id and model_type. They come before the customer,
        // because CREEM has one customer per email address, no matter who it pays for.
        if (isset($metadata['model_id'])) {
            // Skip other models, such as a Team, because their ID may match an unrelated user.
            // class_basename() is there because version 1.0.0 stored the full class name, and
            // newer versions only the short one.
            if (class_basename($metadata['model_type'] ?? 'User') !== 'User') {
                return null;
            }

            if ($user = User::find($metadata['model_id'])) {
                return $user;
            }

            // This user was deleted. Go on, so that someone who signs up again with the
            // same email address keeps the subscription.
        }

        // Set by hand for checkouts with the Creem facade (see CheckoutController)
        if (isset($metadata['user_id']) && $user = User::find($metadata['user_id'])) {
            return $user;
        }

        $customerId = $data['customer']['id'] ?? null;
        if ($customerId && $user = User::where('creem_customer_id', $customerId)->first()) {
            return $user;
        }

        // The email address comes last, because customers can enter any address at checkout.
        $email = $data['customer']['email'] ?? null;

        return $email ? User::where('email', $email)->first() : null;
    }

    /**
     * Save the CREEM customer ID on the user.
     *
     * This enables the Billable trait methods: creemSubscriptions(),
     * creemTransactions(), billingPortalUrl(), etc.
     *
     * @param  array<string, mixed>  $data  The object part of the webhook.
     */
    private function linkCustomer(User $user, array $data): void
    {
        $customerId = $data['customer']['id'] ?? null;

        if (! $customerId || $user->hasCreemCustomerId()) {
            return;
        }

        // The billing portal shows everything that was bought with the customer's email
        // address. So only link it if this is the user's own address, and make sure that
        // your app verifies addresses. The ID can also belong to another user already,
        // for example one who had this address before.
        if (
            strcasecmp($data['customer']['email'] ?? '', $user->email) !== 0
            || User::where('creem_customer_id', $customerId)->whereKeyNot($user->getKey())->exists()
        ) {
            Log::warning('CREEM: Customer not linked, it may belong to someone else', [
                'user_id' => $user->id,
                'creem_customer_id' => $customerId,
            ]);

            return;
        }

        $user->setCreemCustomerId($customerId);
        Log::info('CREEM: Linked customer to user', [
            'user_id' => $user->id,
            'creem_customer_id' => $customerId,
        ]);
    }
}
