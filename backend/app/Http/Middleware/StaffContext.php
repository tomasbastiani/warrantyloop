<?php

namespace App\Http\Middleware;

use App\Models\StaffUser;
use App\Support\BrandContext;
use Closure;
use Illuminate\Http\Request;

/** Requires an active staff user and scopes every query to their brand. */
class StaffContext
{
    public function __construct(private BrandContext $context)
    {
    }

    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user('staff');
        if (! $user instanceof StaffUser || ! $user->is_active) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }
        if ($roles && ! $user->hasRole(...$roles)) {
            return response()->json(['message' => 'No tenés permiso para esta acción.'], 403);
        }
        $this->context->set($user->brand_id);
        auth()->shouldUse('staff');

        return $next($request);
    }
}
