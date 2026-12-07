<?php

namespace App\Http\Middleware;

use App\Models\Buyer;
use App\Support\BrandContext;
use Closure;
use Illuminate\Http\Request;

/** Requires an authenticated (not deleted) buyer and scopes queries to their brand. */
class BuyerContext
{
    public function __construct(private BrandContext $context)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $buyer = $request->user('buyer');
        if (! $buyer instanceof Buyer || $buyer->isAnonymized()) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }
        $this->context->set($buyer->brand_id);
        auth()->shouldUse('buyer');

        return $next($request);
    }
}
