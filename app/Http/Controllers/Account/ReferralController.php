<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Middleware\DeviceIdentity;
use App\Models\Donate;
use App\Models\Error;
use App\Models\Referral;
use App\Models\SRO\Account\TbUser;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ReferralController extends Controller
{
    public function index(Request $request)
    {
        abort_if(! config('global.referral.enabled', false), 403);
        $user = $request->user();
        $deviceId = $request->attributes->get(DeviceIdentity::ATTRIBUTE);

        $invite = Referral::createReferral($user, $deviceId, $request->ip());
        if ((($invite->ip === null || $invite->ip === '0.0.0.0') && $request->ip()) || (is_null($invite->fingerprint) && $deviceId)) {
            $invite->update([
                'ip' => $invite->ip === null || $invite->ip === '0.0.0.0' ? $request->ip() : $invite->ip,
                'fingerprint' => $invite->fingerprint ?? $deviceId,
            ]);
            $user->clearInvitesCache();
        }

        $usedInvites = $user->getInvitesCreated()->whereNotNull('invited_jid')->load('invitedUser');
        $totalPoints = $usedInvites->sum('points');

        $minimumRedeem = config('global.referral.minimum_redeem', 25);

        return view('account.referral.index', [
            'invite' => $invite,
            'usedInvites' => $usedInvites,
            'totalPoints' => $totalPoints,
            'minimumRedeem' => $minimumRedeem,
        ]);
    }

    public function redeem(Request $request)
    {
        $user = $request->user();

        if (! config('global.referral.enabled', false)) {
            Error::log(['subject' => 'referral redeem', 'message' => 'Referral is disabled | User ID: '.$user->jid.' | IP: '.$request->ip(), 'jid' => $user->jid, 'ip' => $request->ip()]);

            return back()->with('error', 'Redeemed invites disabled.');
        }

        $minimumRedeem = (int) config('global.referral.minimum_redeem', 25);
        $rewardType = (int) config('global.referral.reward_type', 0);

        try {
            $redeemed = Cache::lock("referral-redeem:{$user->jid}", 15)->block(5, function () use ($user, $minimumRedeem, $rewardType) {
                return DB::transaction(function () use ($user, $minimumRedeem, $rewardType) {
                    $invites = $user->invitesCreated()->whereNotNull('invited_jid')->lockForUpdate()->get();
                    $totalPoints = (int) $invites->sum('points');

                    if ($totalPoints < $minimumRedeem) {
                        throw new \RuntimeException("You need at least {$minimumRedeem} points to redeem.");
                    }

                    $user->invitesCreated()->whereNotNull('invited_jid')->update(['points' => 0]);

                    Donate::log([
                        'method' => 'Referral',
                        'value' => $totalPoints,
                        'jid' => $user->jid,
                    ]);

                    TbUser::updateSilk($user->tbUser?->JID, $rewardType, $totalPoints);

                    return $totalPoints;
                });
            });
        } catch (LockTimeoutException $e) {
            Error::log(['subject' => 'referral redeem', 'message' => 'A redemption is already in progress | User ID: '.$user->jid.' | IP: '.$request->ip(), 'jid' => $user->jid, 'ip' => $request->ip()]);

            return back()->with('error', 'A redemption is already in progress. Please try again.');
        } catch (\RuntimeException $e) {
            Error::log(['subject' => 'referral redeem', 'message' => $e->getMessage().' | User ID: '.$user->jid.' | IP: '.$request->ip(), 'jid' => $user->jid, 'ip' => $request->ip()]);

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Error::log(['subject' => 'referral redeem', 'message' => 'Failed to complete referral redemption: '.$e->getMessage().' | User ID: '.$user->jid.' | IP: '.$request->ip(), 'jid' => $user->jid, 'ip' => $request->ip()]);

            throw $e;
        }

        $user->clearInvitesCache();

        return back()->with('success', "{$redeemed} Silk has been added to your account!");
    }
}
