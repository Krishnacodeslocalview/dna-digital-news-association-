<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Services\LoginAddition;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class AuthController
{
    public function login(Request $request)
    {
        if (config('services.recaptcha.mode') === 'arithmetic') {
            if (!LoginAddition::accepts($request)) {
                return response()->json(['error' => 'Enter the correct sum to sign in.'], 422);
            }
        } elseif ($failure = $this->verifyRecaptcha($request)) {
            return $failure;
        }
        $input = $request->validate(['email' => 'required|email:rfc|max:254', 'password' => 'required|string|max:72']);
        abort_if(strlen($input['password']) > 72 || str_contains($input['password'], "\0"), 422, 'Invalid password.');
        $email = strtolower(trim($input['email']));
        $user = User::where('role', 'admin')->whereRaw('LOWER(TRIM(email)) = ?', [$email])->first();
        $hash = $user?->password ?? '$2y$12$ZG5hX2NvbnN0YW50X2R1beO5kmYrKzYy/MpbKoQsX0ZwY8NAOboHO';
        $matches = self::verify($input['password'], $hash);
        if (!$user || !$matches) {
            return response()->json(['error' => 'Email or password is incorrect.'], 401);
        }
        abort_unless(User::where('role', 'admin')->count() === 1, 503, 'The administrator account is temporarily unavailable.');
        abort_unless((int) $user->dna_admin_slot === 1, 503, 'The single-administrator database migration is required.');
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('auth_version', (int) $user->auth_version);
        return response()->json(['user' => $user->only(['id', 'name', 'email', 'role'])]);
    }

    private function verifyRecaptcha(Request $request): ?\Illuminate\Http\JsonResponse
    {
        $secret = config('services.recaptcha.secret_key');
        if (blank($secret) || blank(config('services.recaptcha.site_key'))) {
            return response()->json(['error' => 'reCAPTCHA is unavailable. Contact the site administrator.'], 503);
        }

        $token = $request->input('g-recaptcha-response');
        if (!is_string($token) || trim($token) === '' || strlen($token) > 4096) {
            return response()->json(['error' => 'Complete the reCAPTCHA checkbox before signing in.'], 422);
        }

        try {
            $verification = Http::asForm()->acceptJson()->connectTimeout(3)->timeout(6)
                ->withoutRedirecting()->post('https://www.google.com/recaptcha/api/siteverify', [
                    'secret' => $secret,
                    'response' => $token,
                ]);
        } catch (ConnectionException) {
            return response()->json(['error' => 'reCAPTCHA verification is temporarily unavailable. Try again.'], 503);
        }

        $result = $verification->json();
        if (!$verification->successful() || !is_bool(data_get($result, 'success'))
            || array_intersect(['missing-input-secret', 'invalid-input-secret'], (array) data_get($result, 'error-codes', []))) {
            return response()->json(['error' => 'reCAPTCHA verification is temporarily unavailable. Try again.'], 503);
        }

        $hostname = data_get($result, 'hostname');
        if (!$result['success'] || !is_string($hostname) || strcasecmp($hostname, $request->getHost()) !== 0) {
            return response()->json(['error' => 'reCAPTCHA verification failed. Complete a new challenge and try again.'], 422);
        }

        return null;
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->noContent();
    }

    public function password(Request $request)
    {
        $input = $request->validate(['currentPassword' => 'required|string|max:72', 'newPassword' => 'required|string|min:12|max:72|different:currentPassword']);
        foreach ($input as $value) abort_if(strlen($value) > 72 || str_contains($value, "\0"), 422, 'Use at most 72 UTF-8 bytes.');
        $user = $request->user();
        abort_unless(self::verify($input['currentPassword'], $user->password), 422, 'Current password is incorrect.');
        $updated = User::whereKey($user->id)->where('role', 'admin')->where('auth_version', $user->auth_version)->update([
            'password' => password_hash($input['newPassword'], PASSWORD_BCRYPT, ['cost' => 12]),
            'auth_version' => DB::raw('auth_version + 1'),
        ]);
        abort_unless($updated, 409, 'The account changed. Sign in again.');
        return $this->logout($request);
    }

    private static function verify(string $password, string $hash): bool
    {
        if (str_starts_with($hash, '$2b$')) $hash = '$2y$'.substr($hash, 4);
        return password_verify($password, $hash);
    }
}

