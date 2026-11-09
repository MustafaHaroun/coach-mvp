<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\BillingGateway;
use App\Services\Billing\BillingPlan;
use App\Services\Billing\BillingStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

/** The coach's Billing page: status, price breakdown, subscribe (Checkout), manage (portal). */
class BillingController extends Controller
{
    public function show(Request $request, BillingStatus $status, BillingPlan $plan, BillingGateway $gateway): JsonResponse
    {
        $coach = $request->user();
        $seats = $coach->seatCount();

        $subscription = null;
        if ($coach->subscribed('default')) {
            try {
                $subscription = $gateway->subscriptionDetails($coach);
            } catch (Throwable $e) {
                Log::warning('Could not load subscription details from Stripe', ['coach_id' => $coach->id, 'error' => $e->getMessage()]);
            }
        }

        return response()->json(['data' => [
            'status' => $status->of($coach),
            'seats' => $seats,
            'quotes' => [
                'month' => $plan->quote($seats, BillingPlan::MONTH),
                'year' => $plan->quote($seats, BillingPlan::YEAR),
            ],
            'subscription' => $subscription,
        ]]);
    }

    /** Starts Stripe Checkout for the monthly or yearly plan. */
    public function checkout(Request $request, BillingStatus $status, BillingGateway $gateway): JsonResponse
    {
        $coach = $request->user();
        $data = $request->validate(['interval' => ['required', Rule::in(BillingPlan::intervals())]]);
        abort_if($status->of($coach)['subscribed'], 409, 'You already have a subscription. Use "Manage billing" to change it.');

        $base = rtrim(config('app.frontend_url'), '/').'/billing';
        $url = $gateway->checkoutUrl(
            $coach,
            $data['interval'],
            BillingPlan::quantityFor($coach->seatCount()),
            $base.'?checkout=success',
            $base.'?checkout=cancelled',
        );

        return response()->json(['data' => ['url' => $url]]);
    }

    /** Stripe's customer portal: card, invoices, cancel. */
    public function portal(Request $request, BillingGateway $gateway): JsonResponse
    {
        return response()->json(['data' => [
            'url' => $gateway->portalUrl($request->user(), rtrim(config('app.frontend_url'), '/').'/billing'),
        ]]);
    }
}
