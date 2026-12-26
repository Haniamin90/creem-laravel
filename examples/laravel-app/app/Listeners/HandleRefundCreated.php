<?php

namespace App\Listeners;

use App\Listeners\Concerns\ResolvesCreemUser;
use Creem\Laravel\Events\RefundCreated;
use Illuminate\Support\Facades\Log;

/**
 * Handle the refund.created webhook event.
 *
 * Fires when a refund is issued for a transaction. You should:
 *   - Revoke access if it was a one-time purchase
 *   - Update internal order records
 *   - Notify the customer
 *
 * Payload includes:
 *   - id: Refund ID
 *   - transaction: { id, ... } (the original transaction)
 *   - refund_amount: Refund amount in cents
 *   - reason: Refund reason
 *   - customer: { id, email, ... }
 */
class HandleRefundCreated
{
    use ResolvesCreemUser;

    public function handle(RefundCreated $event): void
    {
        $data = $event->payload;

        Log::info('CREEM: Refund created', [
            'refund_id' => $data['id'] ?? null,
            'transaction_id' => $data['transaction']['id'] ?? null,
            'amount' => $data['refund_amount'] ?? null,
            'customer_id' => $data['customer']['id'] ?? null,
        ]);

        // Find the affected user
        $user = $this->resolveUser($data);

        if ($user) {
            // Revoke access or downgrade for one-time purchases
            // For subscriptions, the subscription events handle access
            //
            // $order = Order::where('creem_transaction_id', $data['transaction']['id'])->first();
            // if ($order && $order->type === 'one_time') {
            //     $user->update(['plan' => 'free']);
            // }
        }
    }
}
