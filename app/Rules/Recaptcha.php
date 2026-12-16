<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;

/**
 * Verifies a Google reCAPTCHA token directly against the siteverify endpoint.
 *
 * Replaces the heavy anhskohbo/no-captcha package with the same widget markup
 * and a plain HTTP request using Laravel's built-in client.
 */
class Recaptcha implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $secret = config('captcha.secret');

        if (! is_string($value) || $value === '' || empty($secret)) {
            $fail(__('The captcha is invalid.'));

            return;
        }

        try {
            $response = Http::asForm()
                ->timeout((int) config('captcha.options.timeout', 30))
                ->post('https://www.google.com/recaptcha/api/siteverify', [
                    'secret' => $secret,
                    'response' => $value,
                    'remoteip' => request()->ip(),
                ]);
        } catch (\Throwable) {
            $fail(__('The captcha could not be verified.'));

            return;
        }

        if (! $response->successful() || ! $response->json('success')) {
            $fail(__('The captcha is invalid.'));
        }
    }
}
