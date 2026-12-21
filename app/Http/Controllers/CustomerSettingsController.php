<?php

namespace App\Http\Controllers;

use App\Models\CustomerSetting;
use Illuminate\Http\Request;

class CustomerSettingsController extends Controller
{
    /**
     * GET /api/customer-settings
     * Retrieve the current repeat buyer rule.
     */
    public function index()
    {
        return response()->json([
            'min_purchases' => CustomerSetting::repeatMinPurchases(),
        ]);
    }

    /**
     * PUT /api/customer-settings
     * Save the new repeat buyer rule.
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'min_purchases' => [
                'required',
                'integer',
                'min:1',
                'max:65535',
            ],
        ]);

        $setting = CustomerSetting::query()->updateOrCreate(
            ['id' => 1],
            ['repeat_min_purchases' => $validated['min_purchases']]
        );

        return response()->json([
            'message' => 'Repeat buyer rule updated successfully.',
            'min_purchases' => (int) $setting->repeat_min_purchases,
        ]);
    }
}
