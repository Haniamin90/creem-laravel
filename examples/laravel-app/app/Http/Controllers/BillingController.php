<?php

namespace App\Http\Controllers;

use Creem\Laravel\Exceptions\CreemApiException;
use Creem\Laravel\Facades\Creem;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    /**
     * Show the billing dashboard with subscriptions and transactions.
     *
     * Demonstrates: $user->creemSubscriptions(), $user->creemTransactions(),
     *               $user->hasCreemCustomerId(), $user->creemCustomer()
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $subscriptions = [];
        $transactions = [];
        $customer = null;
        $error = null;

        try {
            if ($user->hasCreemCustomerId()) {
                // Fetch customer profile from CREEM
                $customer = $user->creemCustomer();

                // Fetch the latest subscriptions via the Billable trait
                $subscriptionsResponse = $user->creemSubscriptions();
                $subscriptions = $subscriptionsResponse['items'] ?? [];

                // Fetch recent transactions with pagination
                $transactionsResponse = $user->creemTransactions([
                    'page_size' => 10,
                    'page_number' => $request->query('page', 1),
                ]);
                $transactions = $transactionsResponse['items'] ?? [];
            }
        } catch (CreemApiException $e) {
            $error = "Failed to load billing data: {$e->getMessage()}";
        }

        return view('billing.index', [
            'user' => $user,
            'subscriptions' => $subscriptions,
            'transactions' => $transactions,
            'customer' => $customer,
            'error' => $error,
        ]);
    }

    /**
     * Redirect to the CREEM-hosted billing portal.
     *
     * The billing portal lets customers manage their own subscriptions,
     * update payment methods, and view invoices.
     *
     * Demonstrates: $user->billingPortalUrl()
     */
    public function portal(Request $request)
    {
        $user = $request->user();

        try {
            $portal = $user->billingPortalUrl();

            return redirect($portal['customer_portal_link']);
        } catch (\RuntimeException $e) {
            // User has no creem_customer_id: no purchase yet, or the customer was not linked
            return back()->with('error', 'You can open the billing portal after your first purchase. If you have already paid, please contact us.');
        } catch (CreemApiException $e) {
            return back()->with('error', 'Unable to open billing portal. Please try again.');
        }
    }

    /**
     * Cancel a subscription (scheduled end of billing period).
     *
     * Demonstrates: $user->cancelSubscription(), Creem::cancelSubscription()
     */
    public function cancelSubscription(Request $request, string $subscriptionId)
    {
        $user = $request->user();
        $mode = $request->input('mode', 'scheduled'); // 'scheduled' or 'immediate'

        try {
            // Using the Billable trait — delegates to Creem::cancelSubscription()
            $result = $user->cancelSubscription($subscriptionId, $mode);

            $message = $mode === 'immediate'
                ? 'Subscription canceled immediately.'
                : 'Subscription will cancel at the end of the billing period.';

            return back()->with('success', $message);
        } catch (CreemApiException $e) {
            return back()->with('error', "Unable to cancel subscription: {$e->getMessage()}");
        }
    }

    /**
     * Pause a subscription.
     *
     * Demonstrates: $user->pauseSubscription(), Creem::pauseSubscription()
     */
    public function pauseSubscription(Request $request, string $subscriptionId)
    {
        try {
            // Using Facade directly — either approach works
            Creem::pauseSubscription($subscriptionId);

            return back()->with('success', 'Subscription paused successfully.');
        } catch (CreemApiException $e) {
            return back()->with('error', "Unable to pause subscription: {$e->getMessage()}");
        }
    }

    /**
     * Resume a paused subscription.
     *
     * Demonstrates: $user->resumeSubscription(), Creem::resumeSubscription()
     */
    public function resumeSubscription(Request $request, string $subscriptionId)
    {
        try {
            $request->user()->resumeSubscription($subscriptionId);

            return back()->with('success', 'Subscription resumed successfully.');
        } catch (CreemApiException $e) {
            return back()->with('error', "Unable to resume subscription: {$e->getMessage()}");
        }
    }

    /**
     * Upgrade a subscription to a different product/plan.
     *
     * Demonstrates: Creem::upgradeSubscription()
     */
    public function upgradeSubscription(Request $request, string $subscriptionId)
    {
        $request->validate([
            'product_id' => 'required|string',
        ]);

        try {
            $result = Creem::upgradeSubscription($subscriptionId, $request->product_id);

            return back()->with('success', 'Subscription upgraded successfully.');
        } catch (CreemApiException $e) {
            return back()->with('error', "Unable to upgrade subscription: {$e->getMessage()}");
        }
    }

    /**
     * Change the number of units (seats) of a subscription.
     *
     * CREEM counts units per subscription item, so this looks up the item first.
     *
     * Demonstrates: Creem::getSubscription(), Creem::updateSubscription()
     */
    public function updateSubscription(Request $request, string $subscriptionId)
    {
        $request->validate([
            'units' => 'required|integer|min:1',
        ]);

        try {
            $item = Creem::getSubscription($subscriptionId)['items'][0] ?? null;

            if (! $item) {
                return back()->with('error', 'This subscription has no item to update.');
            }

            // Send the price ID of the item, or its product ID if there is none
            $result = Creem::updateSubscription($subscriptionId, [
                'items' => [array_filter([
                    'id' => $item['id'],
                    'price_id' => $item['price_id'] ?? null,
                    'product_id' => isset($item['price_id']) ? null : ($item['product_id'] ?? null),
                    'units' => (int) $request->units,
                ])],
            ]);

            return back()->with('success', 'Subscription updated successfully.');
        } catch (CreemApiException $e) {
            return back()->with('error', "Unable to update subscription: {$e->getMessage()}");
        }
    }

    /**
     * Look up a specific subscription by ID.
     *
     * Demonstrates: Creem::getSubscription()
     */
    public function showSubscription(string $subscriptionId)
    {
        try {
            $subscription = Creem::getSubscription($subscriptionId);

            return view('billing.subscription', [
                'subscription' => $subscription,
            ]);
        } catch (CreemApiException $e) {
            return back()->with('error', "Unable to load subscription: {$e->getMessage()}");
        }
    }

    /**
     * Search subscriptions with filters.
     *
     * Demonstrates: Creem::searchSubscriptions()
     */
    public function searchSubscriptions(Request $request)
    {
        try {
            $result = Creem::searchSubscriptions(array_filter([
                'customer_id' => $request->query('customer_id'),
                'product_id' => $request->query('product_id'),
                'status' => $request->query('status'),
                'page_number' => $request->query('page', 1),
                'page_size' => 20,
            ]));

            return view('billing.subscriptions', [
                'subscriptions' => $result['items'] ?? [],
                'pagination' => $result['pagination'] ?? null,
            ]);
        } catch (CreemApiException $e) {
            return back()->with('error', "Search failed: {$e->getMessage()}");
        }
    }
}
