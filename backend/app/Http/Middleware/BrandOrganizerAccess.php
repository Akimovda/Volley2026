<?php

namespace App\Http\Middleware;

use App\Support\BrandAccess;
use Closure;
use Illuminate\Http\Request;

/** В приложении бренда организаторские адреса — только владельцу бренда, его помощникам и админу. */
class BrandOrganizerAccess
{
    public function handle(Request $request, Closure $next)
    {
        if (BrandAccess::isMainBrand() || !BrandAccess::isOrganizerPath($request->path())) {
            return $next($request);
        }
        $user = $request->user();
        if (!$user || BrandAccess::actsAsOrganizer($user)) {
            return $next($request); // гостя обработает auth; своим — можно
        }
        if ($request->expectsJson()) {
            abort(403);
        }

        return redirect('/events');
    }
}
