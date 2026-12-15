<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NewsroomSession
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user) return $next($request);
        if ($user->role !== 'admin' || !$user->access?->active ||
            (int)$request->session()->get('auth_version', -1) !== (int)$user->auth_version) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return $request->is('api/*', 'media/*') ? response()->json(['error'=>'Sign in again.'],401) : redirect('/admin/login');
        }
        $request->attributes->set('newsroom', $user->access);
        $response = $next($request);
        $response->headers->set('Cache-Control','private, no-store');
        return $response;
    }
}
