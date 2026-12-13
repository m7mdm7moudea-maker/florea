<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «طلباتي». An account sees the orders linked to it, and nothing else:
 * - orders placed while signed in are linked when they are placed (Api\OrderController);
 * - an older order is linked only when the account holder gives its code AND the order was placed with the account's mobile.
 *   That is exactly what /api/track already asks to show an order, so an account never learns more than the tracking page.
 * Orders are NOT listed just because they carry the mobile typed at sign-up: the shop sends no SMS, so anyone could sign up
 * with someone else's number and would otherwise read that person's orders.
 */
class AccountOrderController extends Controller
{
    public function index(Request $request, OrderTracker $tracker): JsonResponse
    {
        return response()->json(['orders' => $tracker->forCustomer($request->attributes->get('customer'))], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /** {codes: ["FL-0012", …]} (up to 10): links the matching unclaimed orders placed with this account's mobile. */
    public function claim(Request $request, OrderTracker $tracker): JsonResponse
    {
        $customer = $request->attributes->get('customer');
        $codes = $request->input('codes');
        if (! is_array($codes) || ! array_is_list($codes) || count($codes) > 10) {
            return response()->json(['error' => 'invalid', 'fields' => ['codes']], 422);
        }
        $codes = collect($codes)->filter(fn ($c) => is_string($c))->map(fn ($c) => strtoupper(trim($c)))
            ->filter(fn ($c) => preg_match('/^FL-\d{1,8}$/', $c))->unique()->values();

        $claimed = $codes->isEmpty() ? 0 : Order::query()
            ->whereIn('code', $codes)->where('phone', $customer->phone)->whereNull('customer_id')
            ->update(['customer_id' => $customer->id]);

        return response()->json(['claimed' => $claimed, 'orders' => $tracker->forCustomer($customer)], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
