<?php

namespace App\Services;

use Illuminate\Http\Request;

class LoginAddition
{
    public static function issue(Request $request): string
    {
        abort_unless(config('services.recaptcha.mode') === 'arithmetic', 404);

        $previous = $request->session()->get('admin_login_addition.answer');
        do {
            $left = random_int(1, 9);
            $right = random_int(1, 9);
        } while ((string) ($left + $right) === $previous);
        $request->session()->put('admin_login_addition', [
            'answer' => (string) ($left + $right),
            'expires' => time() + 300,
        ]);

        return "$left + $right";
    }

    public static function accepts(Request $request): bool
    {
        $challenge = $request->session()->pull('admin_login_addition');
        $answer = $request->input('addition_answer');

        return $challenge && $challenge['expires'] > time() && is_string($answer)
            && hash_equals($challenge['answer'], trim($answer));
    }
}