<?php

namespace App\Services;

use App\Models\Error;
use App\Models\SRO\Account\TbUser;
use App\Models\User;
use App\Models\Vote;
use Carbon\Carbon;
use Illuminate\Http\Request;

class VoteService
{
    public function postbackXtremetop100(Request $request)
    {
        $config = config('vote.xtremetop100');
        // Only the TrustProxies-resolved IP; CF-Connecting-IP is client-spoofable.
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $allowedIps = array_map('trim', explode(',', (string) ($config['ip'] ?? '')));
        if (! in_array($remoteIp, $allowedIps, true)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Unauthorized IP: '.$remoteIp.' | Allowed IPs: '.($config['ip'] ?? ''), 'ip' => $remoteIp]);

            return response("Unauthorized IP: {$remoteIp}", 401);
        }

        $jid = $request->input('custom');
        if (! $jid) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing user ID', 400);
        }

        $jid = (int) $jid;
        $user = User::where('jid', $jid)->first();
        if (! $user) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'User not found. User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => $jid, 'ip' => $remoteIp]);

            return response('User not found', 200);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Game account not found for user JID '.$user->jid.' | Site: '.$config['route'].' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Game account not found.', 200);
        }

        $timeout = max(1, (int) ($config['timeout'] ?? 12));
        $rewardAmount = $config['reward'] ?? 0;
        $now = Carbon::now();

        $voteLog = Vote::where('jid', $user->jid)->where('site', $config['route'])->first();
        if ($voteLog && $voteLog->expire && $now->lessThan($voteLog->expire)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Cooldown active | User ID: '.$user->jid.' | Site: '.$config['route'].' | Expire: '.$voteLog->expire.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Cooldown active until '.$voteLog->expire, 200);
        }

        try {
            $vote = Vote::updateOrCreate(
                ['jid' => $user->jid, 'site' => $config['route']],
                ['ip' => $remoteIp, 'expire' => $now->copy()->addHours($timeout)]
            );

            TbUser::updateSilk($tbUser->JID, $config['type'] ?? 0, $rewardAmount);
        } catch (\Throwable $e) {
            if (isset($vote)) {
                $vote->update(['expire' => null]);
            }

            Error::log(['subject' => $config['route'].' postback', 'message' => 'Failed to complete vote: '.$e->getMessage().' | User ID: '.$user->jid.' | Site: '.$config['route'].' | Reward: '.$rewardAmount.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            throw $e;
        }

        return response('OK', 200);
    }

    public function postbackGtop100(Request $request)
    {
        $config = config('vote.gtop100');
        // Only the TrustProxies-resolved IP; CF-Connecting-IP is client-spoofable.
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $allowedIps = array_map('trim', explode(',', (string) ($config['ip'] ?? '')));
        if (! in_array($remoteIp, $allowedIps, true)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Unauthorized IP: '.$remoteIp.' | Allowed IPs: '.($config['ip'] ?? ''), 'ip' => $remoteIp]);

            return response("Unauthorized IP: {$remoteIp}", 401);
        }

        $jid = $request->input('pingUsername');
        if (! $jid) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing user ID', 400);
        }

        if ((int) $request->input('Successful') !== 1) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Vote not successful. Reason: '.($request->input('Reason') ?? 'unknown').' | Successful: '.$request->input('Successful').' | User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => (int) $jid, 'ip' => $remoteIp]);

            return response($request->input('Reason') ?? 'Vote not successful', 200);
        }

        $jid = (int) $jid;
        $user = User::where('jid', $jid)->first();
        if (! $user) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'User not found. User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => $jid, 'ip' => $remoteIp]);

            return response('User not found', 200);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Game account not found for user JID '.$user->jid.' | Site: '.$config['route'].' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Game account not found.', 200);
        }

        $timeout = max(1, (int) ($config['timeout'] ?? 12));
        $rewardAmount = $config['reward'] ?? 0;
        $now = Carbon::now();

        $voteLog = Vote::where('jid', $user->jid)->where('site', $config['route'])->first();
        if ($voteLog && $voteLog->expire && $now->lessThan($voteLog->expire)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Cooldown active | User ID: '.$user->jid.' | Site: '.$config['route'].' | Expire: '.$voteLog->expire.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Cooldown active until '.$voteLog->expire, 200);
        }

        try {
            $vote = Vote::updateOrCreate(
                ['jid' => $user->jid, 'site' => $config['route']],
                ['ip' => $remoteIp, 'expire' => $now->copy()->addHours($timeout)]
            );

            TbUser::updateSilk($tbUser->JID, $config['type'] ?? 0, $rewardAmount);
        } catch (\Throwable $e) {
            if (isset($vote)) {
                $vote->update(['expire' => null]);
            }

            Error::log(['subject' => $config['route'].' postback', 'message' => 'Failed to complete vote: '.$e->getMessage().' | User ID: '.$user->jid.' | Site: '.$config['route'].' | Reward: '.$rewardAmount.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            throw $e;
        }

        return response('OK', 200);
    }

    public function postbackTopg(Request $request)
    {
        $config = config('vote.topg');
        // Only the TrustProxies-resolved IP; CF-Connecting-IP is client-spoofable.
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $allowedIps = array_map('trim', explode(',', (string) ($config['ip'] ?? '')));
        if (! in_array($remoteIp, $allowedIps, true)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Unauthorized IP: '.$remoteIp.' | Allowed IPs: '.($config['ip'] ?? ''), 'ip' => $remoteIp]);

            return response("Unauthorized IP: {$remoteIp}", 401);
        }

        $jid = $request->input('p_resp');
        if (! $jid) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing user ID', 400);
        }

        $jid = (int) $jid;
        $user = User::where('jid', $jid)->first();
        if (! $user) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'User not found. User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => $jid, 'ip' => $remoteIp]);

            return response('User not found', 200);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Game account not found for user JID '.$user->jid.' | Site: '.$config['route'].' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Game account not found.', 200);
        }

        $timeout = max(1, (int) ($config['timeout'] ?? 12));
        $rewardAmount = $config['reward'] ?? 0;
        $now = Carbon::now();

        $voteLog = Vote::where('jid', $user->jid)->where('site', $config['route'])->first();
        if ($voteLog && $voteLog->expire && $now->lessThan($voteLog->expire)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Cooldown active | User ID: '.$user->jid.' | Site: '.$config['route'].' | Expire: '.$voteLog->expire.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Cooldown active until '.$voteLog->expire, 200);
        }

        try {
            $vote = Vote::updateOrCreate(
                ['jid' => $user->jid, 'site' => $config['route']],
                ['ip' => $remoteIp, 'expire' => $now->copy()->addHours($timeout)]
            );

            TbUser::updateSilk($tbUser->JID, $config['type'] ?? 0, $rewardAmount);
        } catch (\Throwable $e) {
            if (isset($vote)) {
                $vote->update(['expire' => null]);
            }

            Error::log(['subject' => $config['route'].' postback', 'message' => 'Failed to complete vote: '.$e->getMessage().' | User ID: '.$user->jid.' | Site: '.$config['route'].' | Reward: '.$rewardAmount.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            throw $e;
        }

        return response('OK', 200);
    }

    public function postbackTop100arena(Request $request)
    {
        $config = config('vote.top100arena');
        // Only the TrustProxies-resolved IP; CF-Connecting-IP is client-spoofable.
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $allowedIps = array_map('trim', explode(',', (string) ($config['ip'] ?? '')));
        if (! in_array($remoteIp, $allowedIps, true)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Unauthorized IP: '.$remoteIp.' | Allowed IPs: '.($config['ip'] ?? ''), 'ip' => $remoteIp]);

            return response("Unauthorized IP: {$remoteIp}", 401);
        }

        $jid = $request->input('postback');
        if (! $jid) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing user ID', 400);
        }

        $jid = (int) $jid;
        $user = User::where('jid', $jid)->first();
        if (! $user) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'User not found. User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => $jid, 'ip' => $remoteIp]);

            return response('User not found', 200);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Game account not found for user JID '.$user->jid.' | Site: '.$config['route'].' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Game account not found.', 200);
        }

        $timeout = max(1, (int) ($config['timeout'] ?? 12));
        $rewardAmount = $config['reward'] ?? 0;
        $now = Carbon::now();

        $voteLog = Vote::where('jid', $user->jid)->where('site', $config['route'])->first();
        if ($voteLog && $voteLog->expire && $now->lessThan($voteLog->expire)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Cooldown active | User ID: '.$user->jid.' | Site: '.$config['route'].' | Expire: '.$voteLog->expire.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Cooldown active until '.$voteLog->expire, 200);
        }

        try {
            $vote = Vote::updateOrCreate(
                ['jid' => $user->jid, 'site' => $config['route']],
                ['ip' => $remoteIp, 'expire' => $now->copy()->addHours($timeout)]
            );

            TbUser::updateSilk($tbUser->JID, $config['type'] ?? 0, $rewardAmount);
        } catch (\Throwable $e) {
            if (isset($vote)) {
                $vote->update(['expire' => null]);
            }

            Error::log(['subject' => $config['route'].' postback', 'message' => 'Failed to complete vote: '.$e->getMessage().' | User ID: '.$user->jid.' | Site: '.$config['route'].' | Reward: '.$rewardAmount.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            throw $e;
        }

        return response('OK', 200);
    }

    public function postbackArenatop100(Request $request)
    {
        $config = config('vote.arenatop100');
        // Only the TrustProxies-resolved IP; CF-Connecting-IP is client-spoofable.
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $allowedIps = array_map('trim', explode(',', (string) ($config['ip'] ?? '')));
        if (! in_array($remoteIp, $allowedIps, true)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Unauthorized IP: '.$remoteIp.' | Allowed IPs: '.($config['ip'] ?? ''), 'ip' => $remoteIp]);

            return response("Unauthorized IP: {$remoteIp}", 401);
        }

        $jid = $request->input('userid');
        if (! $jid) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing user ID', 400);
        }

        if ((int) $request->input('voted') !== 1) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Vote not successful. User already voted today. User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => (int) $jid, 'ip' => $remoteIp]);

            return response("User $jid voted already today!", 200);
        }

        $jid = (int) $jid;
        $user = User::where('jid', $jid)->first();
        if (! $user) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'User not found. User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => $jid, 'ip' => $remoteIp]);

            return response('User not found', 200);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Game account not found for user JID '.$user->jid.' | Site: '.$config['route'].' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Game account not found.', 200);
        }

        $timeout = max(1, (int) ($config['timeout'] ?? 12));
        $rewardAmount = $config['reward'] ?? 0;
        $now = Carbon::now();

        $voteLog = Vote::where('jid', $user->jid)->where('site', $config['route'])->first();
        if ($voteLog && $voteLog->expire && $now->lessThan($voteLog->expire)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Cooldown active | User ID: '.$user->jid.' | Site: '.$config['route'].' | Expire: '.$voteLog->expire.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Cooldown active until '.$voteLog->expire, 200);
        }

        try {
            $vote = Vote::updateOrCreate(
                ['jid' => $user->jid, 'site' => $config['route']],
                ['ip' => $remoteIp, 'expire' => $now->copy()->addHours($timeout)]
            );

            TbUser::updateSilk($tbUser->JID, $config['type'] ?? 0, $rewardAmount);
        } catch (\Throwable $e) {
            if (isset($vote)) {
                $vote->update(['expire' => null]);
            }

            Error::log(['subject' => $config['route'].' postback', 'message' => 'Failed to complete vote: '.$e->getMessage().' | User ID: '.$user->jid.' | Site: '.$config['route'].' | Reward: '.$rewardAmount.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            throw $e;
        }

        return response('OK', 200);
    }

    public function postbackSilkroadservers(Request $request)
    {
        $config = config('vote.silkroadservers');
        // Only the TrustProxies-resolved IP; CF-Connecting-IP is client-spoofable.
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $allowedIps = array_map('trim', explode(',', (string) ($config['ip'] ?? '')));
        if (! in_array($remoteIp, $allowedIps, true)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Unauthorized IP: '.$remoteIp.' | Allowed IPs: '.($config['ip'] ?? ''), 'ip' => $remoteIp]);

            return response("Unauthorized IP: {$remoteIp}", 401);
        }

        $jid = $request->input('userid');
        if (! $jid) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing user ID', 400);
        }

        $jid = (int) $jid;
        $user = User::where('jid', $jid)->first();
        if (! $user) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'User not found. User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => $jid, 'ip' => $remoteIp]);

            return response('User not found', 200);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Game account not found for user JID '.$user->jid.' | Site: '.$config['route'].' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Game account not found.', 200);
        }

        $timeout = max(1, (int) ($config['timeout'] ?? 12));
        $rewardAmount = $config['reward'] ?? 0;
        $now = Carbon::now();

        $voteLog = Vote::where('jid', $user->jid)->where('site', $config['route'])->first();
        if ($voteLog && $voteLog->expire && $now->lessThan($voteLog->expire)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Cooldown active | User ID: '.$user->jid.' | Site: '.$config['route'].' | Expire: '.$voteLog->expire.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Cooldown active until '.$voteLog->expire, 200);
        }

        try {
            $vote = Vote::updateOrCreate(
                ['jid' => $user->jid, 'site' => $config['route']],
                ['ip' => $remoteIp, 'expire' => $now->copy()->addHours($timeout)]
            );

            TbUser::updateSilk($tbUser->JID, $config['type'] ?? 0, $rewardAmount);
        } catch (\Throwable $e) {
            if (isset($vote)) {
                $vote->update(['expire' => null]);
            }

            Error::log(['subject' => $config['route'].' postback', 'message' => 'Failed to complete vote: '.$e->getMessage().' | User ID: '.$user->jid.' | Site: '.$config['route'].' | Reward: '.$rewardAmount.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            throw $e;
        }

        return response('OK', 200);
    }

    public function postbackPrivateserver(Request $request)
    {
        $config = config('vote.privateserver');
        // Only the TrustProxies-resolved IP; CF-Connecting-IP is client-spoofable.
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $allowedIps = array_map('trim', explode(',', (string) ($config['ip'] ?? '')));
        if (! in_array($remoteIp, $allowedIps, true)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Unauthorized IP: '.$remoteIp.' | Allowed IPs: '.($config['ip'] ?? ''), 'ip' => $remoteIp]);

            return response("Unauthorized IP: {$remoteIp}", 401);
        }

        $jid = $request->input('userid');
        if (! $jid) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing user ID', 400);
        }

        $jid = (int) $jid;
        $user = User::where('jid', $jid)->first();
        if (! $user) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'User not found. User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => $jid, 'ip' => $remoteIp]);

            return response('User not found', 200);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Game account not found for user JID '.$user->jid.' | Site: '.$config['route'].' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Game account not found.', 200);
        }

        $timeout = max(1, (int) ($config['timeout'] ?? 12));
        $rewardAmount = $config['reward'] ?? 0;
        $now = Carbon::now();

        $voteLog = Vote::where('jid', $user->jid)->where('site', $config['route'])->first();
        if ($voteLog && $voteLog->expire && $now->lessThan($voteLog->expire)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Cooldown active | User ID: '.$user->jid.' | Site: '.$config['route'].' | Expire: '.$voteLog->expire.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Cooldown active until '.$voteLog->expire, 200);
        }

        try {
            $vote = Vote::updateOrCreate(
                ['jid' => $user->jid, 'site' => $config['route']],
                ['ip' => $remoteIp, 'expire' => $now->copy()->addHours($timeout)]
            );

            TbUser::updateSilk($tbUser->JID, $config['type'] ?? 0, $rewardAmount);
        } catch (\Throwable $e) {
            if (isset($vote)) {
                $vote->update(['expire' => null]);
            }

            Error::log(['subject' => $config['route'].' postback', 'message' => 'Failed to complete vote: '.$e->getMessage().' | User ID: '.$user->jid.' | Site: '.$config['route'].' | Reward: '.$rewardAmount.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            throw $e;
        }

        return response('OK', 200);
    }

    public function postbackVote4rewards(Request $request)
    {
        $config = config('vote.vote4rewards');
        // Only the TrustProxies-resolved IP; CF-Connecting-IP is client-spoofable.
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $allowedIps = array_map('trim', explode(',', (string) ($config['ip'] ?? '')));
        if (! in_array($remoteIp, $allowedIps, true)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Unauthorized IP: '.$remoteIp.' | Allowed IPs: '.($config['ip'] ?? ''), 'ip' => $remoteIp]);

            return response("Unauthorized IP: {$remoteIp}", 401);
        }

        $serverId = $request->input('server_uuid');
        $webhookSecret = (string) ($config['webhook_secret'] ?? '');
        $signature = $request->header('X-Webhook-Signature');
        if ($webhookSecret === '' || ! is_string($signature) || ! hash_equals($webhookSecret, $signature)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Wrong signature detected | Server ID: '.($serverId ?? 'missing').' | Voter ID: '.($request->input('voter_id') ?? 'missing').' | Signature present: '.(is_string($signature) ? 'yes' : 'no').' | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Wrong Signature', 403);
        }

        $jid = $request->input('voter_id');
        if (! $jid) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing user ID', 400);
        }

        $jid = (int) $jid;
        $user = User::where('jid', $jid)->first();
        if (! $user) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'User not found. User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => $jid, 'ip' => $remoteIp]);

            return response('User not found', 200);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Game account not found for user JID '.$user->jid.' | Site: '.$config['route'].' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Game account not found.', 200);
        }

        $timeout = max(1, (int) ($config['timeout'] ?? 6));
        $rewardAmount = $config['reward'] ?? 0;
        $now = Carbon::now();

        $voteLog = Vote::where('jid', $user->jid)->where('site', $config['route'])->first();
        if ($voteLog && $voteLog->expire && $now->lessThan($voteLog->expire)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Cooldown active | User ID: '.$user->jid.' | Site: '.$config['route'].' | Expire: '.$voteLog->expire.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('Cooldown active until '.$voteLog->expire, 200);
        }

        try {
            $vote = Vote::updateOrCreate(
                ['jid' => $user->jid, 'site' => $config['route']],
                ['ip' => $remoteIp, 'expire' => $now->copy()->addHours($timeout)]
            );

            TbUser::updateSilk($tbUser->JID, $config['type'] ?? 0, $rewardAmount);
        } catch (\Throwable $e) {
            if (isset($vote)) {
                $vote->update(['expire' => null]);
            }

            Error::log(['subject' => $config['route'].' postback', 'message' => 'Failed to complete vote: '.$e->getMessage().' | User ID: '.$user->jid.' | Site: '.$config['route'].' | Reward: '.$rewardAmount.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            throw $e;
        }

        return response('OK', 200);
    }
}
