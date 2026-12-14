<?php
namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class Administrator
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user) {
            return $request->is('api/*') ? response()->json(['error' => 'Sign in to continue.'], 401) : redirect('/admin/login');
        }
        abort_unless($user->role === 'admin' && User::where('role', 'admin')->count() === 1, 403);
        abort_unless((int) $user->dna_admin_slot === 1, 503, 'The single-administrator database migration is required.');
        if ((int) $request->session()->get('auth_version', -1) !== (int) $user->auth_version) {
            Auth::logout();
            $request->session()->invalidate();
            return $request->is('api/*') ? response()->json(['error' => 'Sign in again.'], 401) : redirect('/admin/login');
        }
        return $next($request);
    }
}

