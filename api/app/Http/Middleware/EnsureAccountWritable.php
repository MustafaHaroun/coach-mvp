<?php

namespace App\Http\Middleware;

use App\Services\Billing\BillingStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A paused (read-only) account can still look at everything, but can't change
 * anything, except: billing, logging out, the coach's own profile, and deleting
 * clients / handling deletion requests (clients' privacy requests must work).
 */
class EnsureAccountWritable
{
    public const ALLOWED_ROUTES = [
        'logout', 'billing.*', 'me.update', 'me.password', 'clients.destroy', 'deletion-requests.dismiss',
    ];

    public function __construct(private BillingStatus $status) {}

    public function handle(Request $request, Closure $next): Response
    {
        $coach = $request->user();

        if ($request->isMethodSafe() || ! $coach || $request->routeIs(...self::ALLOWED_ROUTES)
            || ! $this->status->isReadOnly($coach)) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Your account is paused. Add a payment method on the Billing page to make changes again.',
            'code' => 'account_read_only',
        ], 403);
    }
}
