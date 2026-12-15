<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class Administrator
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user) {
            return $request->is('api/*') ? response()->json(['error' => 'Sign in to continue.'], 401) : redirect('/admin/login');
        }
        $access = $request->attributes->get('newsroom');
        abort_unless($access?->active, 403);
        // All other administrative routes, including translations and staff management, are owner-only.
        if (!$access->owner()) {
            abort_unless($request->is('admin','admin/news','admin/profile','api/admin/profile',
                'api/admin/password','api/admin/news','api/news','api/news/*'),403);
        }
        return $next($request);
    }
}

