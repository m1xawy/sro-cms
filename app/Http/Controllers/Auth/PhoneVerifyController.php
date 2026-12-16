<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Notifications\SendVerifyCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class PhoneVerifyController extends Controller
{
    /**
     * Display the phone verification view.
     */
    public function show(Request $request): View
    {
        $user = $request->user();

        if (! $user->phone) {
            return view('auth.verify-phone');
        }

        if (! Cache::has('phone_verify_code_'.$user->id)) {
            $code = random_int(100000, 999999);

            Cache::put('phone_verify_code_'.$user->id, $code, now()->addMinutes(30));

            $user->notify(new SendVerifyCode($code));
        }

        return view('auth.verify-phone');
    }

    /**
     * Confirm the phone verification code.
     */
    public function confirm(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => 'required|string',
        ]);

        $user = $request->user();

        if (! $user->phone) {
            return redirect()->route('account.settings')->withErrors(['phone' => 'Set a phone number first.']);
        }

        if ($user->hasVerifiedPhone()) {
            return redirect()->route('account.settings');
        }

        $token = Cache::get('phone_verify_code_'.$user->id);

        if (! $token || (int) $request->code !== $token) {
            return back()->withErrors(['code' => 'The provided verification code is invalid or expired.']);
        }

        Cache::forget('phone_verify_code_'.$user->id);

        $user->phone_verified_at = now();
        $user->save();

        return redirect()->route('account.settings')->with('status', 'phone-verified');
    }

    /**
     * Resend the phone verification code.
     */
    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->phone) {
            return back()->withErrors(['phone' => 'Set a phone number first.']);
        }

        $code = random_int(100000, 999999);

        Cache::put('phone_verify_code_'.$user->id, $code, now()->addMinutes(30));

        $user->notify(new SendVerifyCode($code));

        return back()->with('status', 'verification-code-sent');
    }
}
