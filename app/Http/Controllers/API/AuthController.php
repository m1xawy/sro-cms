<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Middleware\DeviceIdentity;
use App\Models\Referral;
use App\Models\SRO\Account\TbUser;
use App\Models\SRO\Portal\AphChangedSilk;
use App\Models\SRO\Portal\AuhAgreedService;
use App\Models\SRO\Portal\MuEmail;
use App\Models\SRO\Portal\MuhAlteredInfo;
use App\Models\SRO\Portal\MuJoiningInfo;
use App\Models\SRO\Portal\MuUser;
use App\Models\SRO\Portal\MuVIPInfo;
use App\Models\User;
use App\Notifications\SendVerifyCode;
use App\Rules\Recaptcha;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        if (config('global.disable_register')) {
            return response()->json(['message' => 'Registration is currently disabled.'], 403);
        }

        $rules = [
            'username' => ['required', 'regex:/^[A-Za-z0-9]*$/', 'min:6', 'max:16', 'unique:'.User::class],
            'email' => ['required', 'email', 'max:70', 'unique:'.User::class],
            'password' => ['required', 'min:6', 'max:32', 'confirmed'],
            'g-recaptcha-response' => config('captcha.enabled', false) ? ['required', new Recaptcha] : ['nullable'],
            'terms' => config('global.agree_terms', false) ? ['required', 'accepted'] : ['nullable'],
            'invite' => ['nullable', 'string', 'max:32'],
        ];

        if (config('global.server.version') === 'vSRO') {
            $rules['username'][] = 'unique:'.TbUser::class.',StrUserID';
        } else {
            $rules['username'][] = 'unique:'.MuUser::class.',UserID';
            $rules['username'][] = 'unique:'.TbUser::class.',StrUserID';
            $rules['email'][] = 'unique:'.MuEmail::class.',EmailAddr';
        }

        $request->validate($rules);

        $ip = filter_var($request->ip(), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ?: '0.0.0.0';

        try {
            DB::beginTransaction();

            if (config('global.server.version') === 'vSRO') {
                $jid = DB::transaction(function () use ($request, $ip) {
                    $tbUser = TbUser::setVSROAccount(null, $request->username, $request->password, $request->email, $ip);
                    TbUser::updateSilk($tbUser->JID, 3, 0);

                    return $tbUser->JID;
                });
            } else {
                $jid = DB::transaction(function () use ($request, $ip) {
                    $userBinIP = ip2long($ip);

                    $portalUser = MuUser::setPortalAccount($request->username, $request->password);

                    MuEmail::setEmail($portalUser->JID, $request->email);
                    MuhAlteredInfo::setAlteredInfo($portalUser->JID, $request->username, $request->email, $userBinIP);
                    AuhAgreedService::setAgreedService($portalUser->JID, $userBinIP);
                    MuJoiningInfo::setJoiningInfo($portalUser->JID, $userBinIP);
                    MuVIPInfo::setVIPInfo($portalUser->JID);
                    AphChangedSilk::setChangedSilk($portalUser->JID, 3, 0);
                    $tbUser = TbUser::setISROAccount($portalUser->JID, $request->username, $request->password, $request->email, $ip);

                    return $tbUser->JID;
                });
            }

            $user = User::create([
                'jid' => $jid,
                'username' => $request->username,
                'email' => $request->email,
                'password' => $request->password,
            ]);

            if (config('global.referral.enabled', false) && $request->filled('invite')) {
                Referral::inviteReferral($user, $request->invite, $request->attributes->get(DeviceIdentity::ATTRIBUTE), $request->ip());
            }

            DB::commit();

            if (config('global.register_confirm')) {
                event(new Registered($user));

                return response()->json([
                    'message' => 'Registration successful. Please verify your email address.',
                    'user' => $user,
                    'verify_required' => true,
                    'redirect' => route('verification.notice'),
                ], 201);
            }

            $token = $user->createToken('api-token')->plainTextToken;

            return response()->json([
                'message' => 'Registration successful',
                'user' => $user,
                'token' => $token,
                'redirect' => url('/account'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            report($e);

            return response()->json(['message' => 'Registration failed'], 500);
        }
    }

    public function login(Request $request)
    {
        $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('username', $request->username)->first();
        $tbUser = TbUser::where('StrUserID', $request->username)->first();

        if ($user) {
            if (! Hash::check($request->password, $user->password)) {
                return response()->json(['message' => 'Invalid credentials'], 401);
            }
        } elseif ($tbUser) {
            if (! hash_equals((string) $tbUser->password, md5($request->password))) {
                return response()->json(['message' => 'Invalid credentials'], 401);
            }

            $jid = (int) $tbUser->JID;
            if ($jid <= 0) {
                return response()->json(['message' => 'Invalid credentials'], 401);
            }

            $email = $tbUser->muUser?->muEmail?->EmailAddr ?: ($tbUser->Email ?: "{$jid}@mail.com");

            $user = User::firstOrCreate(
                ['username' => $request->username],
                [
                    'jid' => $jid,
                    'email' => $email,
                    'password' => $request->password,
                ]
            );

            if (! $user->wasRecentlyCreated) {
                return response()->json(['message' => 'Invalid credentials'], 401);
            }
        } else {
            Hash::check($request->password, cache()->remember('auth.dummy_hash', 86400, fn () => Hash::make('timing-safe-dummy')));

            return response()->json(['message' => 'Invalid credentials'], 401);
        }

        if (config("global.verify_jid_{$user->tbUser?->JID}")) {
            $code = random_int(100000, 999999);

            Cache::put('verify_code_'.$user->email, $code, now()->addMinutes(30));

            $user->notify(new SendVerifyCode($code));

            $challenge = $user->createToken('api-verify-challenge', ['verify-code'], now()->addMinutes(30))->plainTextToken;

            return response()->json([
                'message' => 'Verify code sent',
                'verify_required' => true,
                'challenge_token' => $challenge,
            ], 403);
        }

        $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'message' => 'Login successful',
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function verify(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
        ]);

        $user = $request->user();

        $throttleKey = 'api-login-verify:'.$user->id.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return response()->json(['message' => 'Too many attempts. Please try again later.'], 429);
        }

        $cached = Cache::get('verify_code_'.$user->email);

        if (! $cached || $cached !== (int) $request->code) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json(['message' => 'Invalid or expired verification code'], 422);
        }

        RateLimiter::clear($throttleKey);

        Cache::forget('verify_code_'.$user->email);

        $current = $user->currentAccessToken();
        if ($current instanceof PersonalAccessToken) {
            $current->delete();
        }

        $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'message' => 'Verification successful',
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function resendVerify(Request $request)
    {
        $user = $request->user();

        if (Cache::has('verify_code_'.$user->email)) {
            return response()->json(['message' => 'Please wait before requesting a new code.'], 429);
        }

        $code = random_int(100000, 999999);

        Cache::put('verify_code_'.$user->email, $code, now()->addMinutes(30));

        $user->notify(new SendVerifyCode($code));

        return response()->json(['message' => 'Verification code sent']);
    }

    public function forgot_password(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        Password::sendResetLink(
            $request->only('email')
        );

        // Deliberately identical response for known and unknown addresses to
        // avoid leaking which emails are registered.
        return response()->json([
            'message' => 'If that email is registered, a reset link has been sent.',
        ], 200);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Logged out successfully.',
        ]);
    }

    public function profile(Request $request)
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken && $token->cant('api-access')) {
            abort(403, 'Verification required.');
        }

        return response()->json($request->user());
    }
}
