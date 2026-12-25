<?php

namespace App\Http\Controllers;

use Creem\Laravel\Exceptions\CreemApiException;
use Creem\Laravel\Facades\Creem;
use Illuminate\Http\Request;

/**
 * License key management.
 *
 * CREEM supports software licensing with activation limits.
 * After a checkout with a license-enabled product, the customer
 * receives a license key. Your app then activates, validates,
 * and deactivates instances of that license.
 */
class LicenseController extends Controller
{
    /**
     * Activate a license key for a new device/instance.
     *
     * Call this when a user enters their license key in your app.
     * Each activation creates an instance with its own ID, which you
     * store locally to validate and deactivate later.
     *
     * Demonstrates: Creem::activateLicense()
     */
    public function activate(Request $request)
    {
        $request->validate([
            'license_key' => 'required|string',
            'instance_name' => 'required|string|max:255',
        ]);

        try {
            $result = Creem::activateLicense(
                $request->license_key,
                $request->instance_name
            );

            // Store $result['instance']['id'] locally — you need it for validation
            // and deactivation. Example: save to a `license_instances` table.

            return back()->with('success', 'License activated successfully.')
                ->with('license_data', $result);
        } catch (CreemApiException $e) {
            return back()->with('error', "Activation failed: {$e->getMessage()}");
        }
    }

    /**
     * Check that a license key may still be used on this device.
     *
     * Call this on app startup or periodically. CREEM also answers with
     * success for expired or disabled keys and for deactivated devices,
     * so look at both statuses in the answer.
     *
     * Not named validate(), because the base controller in Laravel 10
     * already has a method with that name.
     *
     * Demonstrates: Creem::validateLicense()
     */
    public function validateLicense(Request $request)
    {
        $request->validate([
            'license_key' => 'required|string',
            'instance_id' => 'required|string',
        ]);

        try {
            $license = Creem::validateLicense(
                $request->license_key,
                $request->instance_id
            );

            // If you sell more than one product, compare $license['product_id'] too.
            $valid = ($license['status'] ?? null) === 'active'
                && ($license['instance']['status'] ?? null) === 'active';

            return response()->json([
                'valid' => $valid,
                'license' => $license,
            ]);
        } catch (CreemApiException $e) {
            // 404: CREEM doesn't know this key or device.
            if ($e->getCode() === 404) {
                return response()->json([
                    'valid' => false,
                    'error' => $e->getMessage(),
                ], 422);
            }

            // Other errors say nothing about the license. Keep the last
            // result in your app and try again later.
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    /**
     * Deactivate a license instance (e.g., user logs out of a device).
     *
     * Frees up an activation slot so the license can be used elsewhere.
     *
     * Demonstrates: Creem::deactivateLicense()
     */
    public function deactivate(Request $request)
    {
        $request->validate([
            'license_key' => 'required|string',
            'instance_id' => 'required|string',
        ]);

        try {
            Creem::deactivateLicense(
                $request->license_key,
                $request->instance_id
            );

            return back()->with('success', 'License deactivated. Activation slot freed.');
        } catch (CreemApiException $e) {
            return back()->with('error', "Deactivation failed: {$e->getMessage()}");
        }
    }
}
