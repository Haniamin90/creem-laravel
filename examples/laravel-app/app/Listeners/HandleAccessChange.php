<?php

namespace App\Listeners;

use App\Listeners\Concerns\ResolvesCreemUser;
use App\Models\User;
use Creem\Laravel\Events\AccessGranted;
use Creem\Laravel\Events\AccessRevoked;
use Illuminate\Support\Facades\Log;

/**
 * Handle the convenience AccessGranted and AccessRevoked events.
 *
 * These events simplify access control by abstracting the specific
 * webhook events into two clear actions: grant or revoke.
 *
 * AccessGranted fires on:
 *   - checkout.completed
 *   - subscription.active
 *   - subscription.paid
 *
 * AccessRevoked fires on:
 *   - subscription.canceled
 *   - subscription.expired
 *
 * This mirrors the TypeScript SDK's onGrantAccess/onRevokeAccess pattern.
 *
 * TIP: If you only need simple grant/revoke logic, use these events
 * instead of listening to each individual webhook event type.
 */
class HandleAccessChange
{
    use ResolvesCreemUser;

    public function handle(AccessGranted|AccessRevoked $event): void
    {
        $data = $event->payload;
        $reason = $event->reason; // The original event type, e.g., 'checkout.completed'

        Log::info('CREEM: Access change', [
            'action' => $event instanceof AccessGranted ? 'granted' : 'revoked',
            'reason' => $reason,
            'customer_id' => $data['customer']['id'] ?? null,
        ]);

        $user = $this->resolveUser($data);

        if (! $user) {
            return;
        }

        if ($event instanceof AccessGranted) {
            $this->grantAccess($user, $data, $reason);
        } else {
            $this->revokeAccess($user, $data, $reason);
        }
    }

    /**
     * Grant access to paid features.
     *
     * Called when a checkout completes or a subscription is active/paid.
     */
    private function grantAccess(User $user, array $data, string $reason): void
    {
        // Link CREEM customer if not already linked
        $this->linkCustomer($user, $data);

        // Example: Grant premium access
        // $user->update(['plan' => 'premium']);

        Log::info("CREEM: Access granted to user {$user->id} (reason: {$reason})");
    }

    /**
     * Revoke access to paid features.
     *
     * Called when a subscription is canceled or expires.
     */
    private function revokeAccess(User $user, array $data, string $reason): void
    {
        // Example: Downgrade to free plan. A user can have several subscriptions, so first
        // check that no other one is still running. Keep your own list for that, for example
        // in HandleSubscriptionChange (subscription ID, user, running or ended), because
        // $user->creemSubscriptions() also contains what the user pays for a team, and misses
        // plans that were paid with another email address.
        // $user->update(['plan' => 'free']);

        Log::info("CREEM: Access revoked for user {$user->id} (reason: {$reason})");
    }
}
