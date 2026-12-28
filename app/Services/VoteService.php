<?php

namespace App\Services;

use App\Models\Error;
use App\Models\SRO\Account\TbUser;
use App\Models\User;
use App\Models\Vote;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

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

        $jid = trim((string) $request->input('custom'));
        if ($jid === '') {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing user ID', 400);
        }

        if (! ctype_digit($jid) || (int) $jid <= 0) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid user ID: '.$jid.' | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Invalid user ID', 200);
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
        $remoteIp = $request->ip() ?? '0.0.0.0';
        $rawBody = (string) $request->getContent();
        $isJson = str_contains(strtolower((string) $request->header('Content-Type', '')), 'application/json')
            || str_starts_with(ltrim($rawBody), '{');

        if ($isJson) {
            $payload = json_decode($rawBody, true, 512, JSON_BIGINT_AS_STRING);
            if (! is_array($payload) || ! is_array($payload['Common'] ?? null)) {
                Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid JSON payload | IP: '.$remoteIp, 'ip' => $remoteIp]);

                return response('Invalid JSON data.', 400);
            }

            $pingbackkey = $payload['pingbackkey'] ?? null;
            $entries = [];
            foreach ($payload['Common'] as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $mapped = [];
                foreach ($entry as $key => $value) {
                    if (is_string($key)) {
                        $mapped[$key] = $value;
                    } elseif (is_array($value)) {
                        $mapped = array_merge($mapped, $value);
                    }
                }

                $entries[] = [
                    'pingUsername' => $mapped['pb_name'] ?? null,
                    'Successful' => $mapped['success'] ?? 1,
                    'Reason' => $mapped['reason'] ?? null,
                ];
            }
        } else {
            $pingbackkey = $request->input('pingbackkey');
            $entries = [[
                'pingUsername' => $request->input('pingUsername'),
                'Successful' => $request->input('Successful', 1),
                'Reason' => $request->input('Reason'),
            ]];
        }

        $configuredKey = (string) ($config['pingbackkey'] ?? '');
        if ($configuredKey === '' || ! is_string($pingbackkey) || ! hash_equals($configuredKey, $pingbackkey)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid pingback key | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Invalid pingback key.', 403);
        }

        // GTop100 uses success = 0 for a successful vote and 1 for an issue.
        foreach ($entries as $entry) {
            $jid = trim((string) ($entry['pingUsername'] ?? ''));
            if ($jid === '' || ! ctype_digit($jid) || (int) $jid <= 0) {
                Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing or invalid user ID: '.($jid ?: 'empty').' | IP: '.$remoteIp, 'ip' => $remoteIp]);

                continue;
            }

            if (filter_var($entry['Successful'] ?? 1, FILTER_VALIDATE_INT) !== 0) {
                Error::log(['subject' => $config['route'].' postback', 'message' => 'Vote not successful. Reason: '.($entry['Reason'] ?? 'unknown').' | Successful: '.($entry['Successful'] ?? 'missing').' | User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => (int) $jid, 'ip' => $remoteIp]);

                continue;
            }

            $jid = (int) $jid;
            $user = User::where('jid', $jid)->first();
            if (! $user) {
                Error::log(['subject' => $config['route'].' postback', 'message' => 'User not found. User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => $jid, 'ip' => $remoteIp]);

                continue;
            }

            $tbUser = $user->tbUser;
            if (! $tbUser) {
                Error::log(['subject' => $config['route'].' postback', 'message' => 'Game account not found for user JID '.$user->jid.' | Site: '.$config['route'].' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

                continue;
            }

            $timeout = max(1, (int) ($config['timeout'] ?? 12));
            $rewardAmount = $config['reward'] ?? 0;
            $now = Carbon::now();

            $voteLog = Vote::where('jid', $user->jid)->where('site', $config['route'])->first();
            if ($voteLog && $voteLog->expire && $now->lessThan($voteLog->expire)) {
                Error::log(['subject' => $config['route'].' postback', 'message' => 'Cooldown active | User ID: '.$user->jid.' | Site: '.$config['route'].' | Expire: '.$voteLog->expire.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

                continue;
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
        }

        return response($isJson ? 'JSON data processed successfully.' : 'POST data processed successfully.', 200);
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

        $jid = trim((string) $request->input('p_resp'));
        if ($jid === '') {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing user ID', 400);
        }

        if (! ctype_digit($jid) || (int) $jid <= 0) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid user ID: '.$jid.' | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Invalid user ID', 200);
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

        $configuredSecret = (string) ($config['secret'] ?? '');
        if ($configuredSecret === '' || ! hash_equals($configuredSecret, (string) $request->input('key', ''))) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid secret key | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Invalid secret key.', 403);
        }

        if ((string) $request->input('test', '') === '1') {
            return response('test ok', 200);
        }

        $jid = trim((string) $request->input('id'));
        if ($jid === '') {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing user ID', 400);
        }

        if (! ctype_digit($jid) || (int) $jid <= 0) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid user ID: '.$jid.' | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Invalid user ID', 400);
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
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $key = $request->query('key');
        $configuredSecret = (string) ($config['secret'] ?? '');
        if ($configuredSecret === '' || ! is_string($key) || ! hash_equals($configuredSecret, $key)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid secret key | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'Unauthorized request.'], 403);
        }

        $payload = json_decode((string) $request->getContent(), true);
        if (! is_array($payload) || ! array_key_exists('success', $payload) || ! isset($payload['userId']) || ! is_string($payload['userId'])) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid JSON payload | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'Invalid request.'], 400);
        }

        $jid = trim($payload['userId']);
        if ($jid === '') {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'Invalid request.'], 400);
        }

        if (! ctype_digit($jid) || (int) $jid <= 0) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid user ID: '.$jid.' | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'Invalid request.'], 400);
        }

        $jid = (int) $jid;
        $message = is_string($payload['message'] ?? null) ? $payload['message'] : 'Vote not successful.';

        if (! filter_var($payload['success'], FILTER_VALIDATE_BOOLEAN)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Vote not successful: '.$message.' | User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => $jid, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => $message], 200);
        }

        $user = User::where('jid', $jid)->first();
        if (! $user) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'User not found. User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => $jid, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'User not found.'], 200);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Game account not found for user JID '.$user->jid.' | Site: '.$config['route'].' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'Game account not found.'], 200);
        }

        $timeout = max(1, (int) ($config['timeout'] ?? 12));
        $rewardAmount = $config['reward'] ?? 0;
        $now = Carbon::now();

        $voteLog = Vote::where('jid', $user->jid)->where('site', $config['route'])->first();
        if ($voteLog && $voteLog->expire && $now->lessThan($voteLog->expire)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Cooldown active | User ID: '.$user->jid.' | Site: '.$config['route'].' | Expire: '.$voteLog->expire.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'Cooldown active until '.$voteLog->expire], 200);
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

        return response()->json(['success' => true, 'message' => "User with userId '{$jid}' successfully voted and received {$rewardAmount} credits."], 200);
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

        $configuredSecret = (string) ($config['secret'] ?? '');
        $key = $request->query('key');
        if ($configuredSecret === '' || ! is_string($key) || ! hash_equals($configuredSecret, $key)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid secret key | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('bad key', 403);
        }

        if (filter_var($request->input('voted'), FILTER_VALIDATE_INT) !== 1) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Vote not counted | User ID: '.(is_scalar($request->input('userid')) ? trim((string) $request->input('userid')) : 'invalid').' | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('nothing to reward', 200);
        }

        $rawJid = $request->input('userid');
        if (! is_scalar($rawJid) || trim((string) $rawJid) === '') {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('nothing to reward', 200);
        }

        $jid = trim((string) $rawJid);
        if (! ctype_digit($jid) || (int) $jid <= 0) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid user ID: '.$jid.' | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Invalid user ID', 200);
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

        $timeout = max(1, (int) ($config['timeout'] ?? 24));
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

        return response('ok', 200);
    }

    public function postbackPrivateserver(Request $request)
    {
        $config = config('vote.privateserver');
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $configuredSecret = (string) ($config['secret'] ?? '');
        $postedSecret = $request->post('secret');
        if (! $request->isMethod('POST')
            || $configuredSecret === ''
            || $configuredSecret === 'TEST'
            || ! is_string($postedSecret)
            || $postedSecret === 'TEST'
            || ! hash_equals($configuredSecret, $postedSecret)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid request authentication | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Invalid secret.', 403);
        }

        $rawUserid = $request->post('userid');
        $voted = $request->post('voted');
        $reset = filter_var($request->post('reset'), FILTER_VALIDATE_INT);

        if (! is_string($rawUserid)
            || trim($rawUserid) === ''
            || strlen($rawUserid) > 255
            || ! is_string($voted)
            || ! in_array($voted, ['0', '1'], true)
            || $reset === false
            || $reset <= 0) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid request payload | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Invalid request.', 400);
        }

        if ($voted === '0') {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Duplicate vote not rewarded | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('ok', 200);
        }

        $jid = trim($rawUserid);
        if (! ctype_digit($jid) || (int) $jid <= 0) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Invalid user ID', 400);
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

        $rewardAmount = $config['reward'] ?? 0;

        try {
            return Cache::lock("vote:{$config['route']}:{$user->jid}", 15)->block(5, function () use ($config, $user, $tbUser, $remoteIp, $reset, $rewardAmount) {
                $now = Carbon::now();
                $resetAt = Carbon::createFromTimestamp($reset);

                $voteLog = Vote::where('jid', $user->jid)->where('site', $config['route'])->first();
                if ($voteLog && $voteLog->expire && ($voteLog->expire->timestamp === $reset || $now->lessThan($voteLog->expire))) {
                    Error::log(['subject' => $config['route'].' postback', 'message' => 'Duplicate vote for reset '.$reset.' | User ID: '.$user->jid.' | Site: '.$config['route'].' | Expire: '.$voteLog->expire.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

                    return response('ok', 200);
                }

                try {
                    $vote = Vote::updateOrCreate(
                        ['jid' => $user->jid, 'site' => $config['route']],
                        ['ip' => $remoteIp, 'expire' => $resetAt]
                    );

                    TbUser::updateSilk($tbUser->JID, $config['type'] ?? 0, $rewardAmount);
                } catch (\Throwable $e) {
                    if (isset($vote)) {
                        $vote->update(['expire' => null]);
                    }

                    Error::log(['subject' => $config['route'].' postback', 'message' => 'Failed to complete vote: '.$e->getMessage().' | User ID: '.$user->jid.' | Site: '.$config['route'].' | Reward: '.$rewardAmount.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

                    throw $e;
                }

                return response('ok', 200);
            });
        } catch (LockTimeoutException $e) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Duplicate vote is already being processed | User ID: '.$user->jid.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response('ok', 200);
        }
    }

    public function postbackVote4rewards(Request $request)
    {
        $config = config('vote.vote4rewards');
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $allowedIps = array_map('trim', explode(',', (string) ($config['ip'] ?? '')));
        if (! in_array($remoteIp, $allowedIps, true)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Unauthorized IP: '.$remoteIp.' | Allowed IPs: '.($config['ip'] ?? ''), 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'Verification failed'], 401);
        }

        if (! $request->isMethod('POST')) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid request method | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'Method not allowed'], 405);
        }

        $data = $request->post();
        $webhookSecret = (string) ($config['webhook_secret'] ?? '');
        $signature = $request->header('X-Webhook-Signature');
        $payloadJson = json_encode($data);
        $signatureValid = false;

        if ($webhookSecret !== '' && is_string($signature) && $payloadJson !== false) {
            $parts = explode('=', trim($signature), 2);
            if (count($parts) === 2 && $parts[0] === 'sha256' && $parts[1] !== '') {
                $signatureValid = hash_equals(hash_hmac('sha256', $payloadJson, $webhookSecret), $parts[1]);
            }
        }

        if (! $signatureValid) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid webhook signature | Server ID: '.(is_scalar($request->post('server_uuid')) ? $request->post('server_uuid') : 'missing').' | Voter ID: '.(is_scalar($request->post('voter_id')) ? $request->post('voter_id') : 'missing').' | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'Invalid webhook signature'], 401);
        }

        $voterId = $data['voter_id'] ?? null;
        $serverUuid = $data['server_uuid'] ?? null;
        if (! is_scalar($voterId) || trim((string) $voterId) === '' || ! is_string($serverUuid) || trim($serverUuid) === '') {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing required fields | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'Missing required fields: voter_id and server_uuid are required'], 400);
        }

        $jid = trim((string) $voterId);
        if (! ctype_digit($jid) || (int) $jid <= 0) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid voter ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'Invalid voter_id'], 400);
        }

        $jid = (int) $jid;
        $user = User::where('jid', $jid)->first();
        if (! $user) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'User not found. User ID: '.$jid.' | IP: '.$remoteIp, 'jid' => $jid, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'User not found'], 200);
        }

        $tbUser = $user->tbUser;
        if (! $tbUser) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Game account not found for user JID '.$user->jid.' | Site: '.$config['route'].' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response()->json(['success' => false, 'message' => 'Game account not found.'], 200);
        }

        $timeout = max(1, (int) ($config['timeout'] ?? 6));
        $rewardAmount = $config['reward'] ?? 0;
        $now = Carbon::now();

        $voteLog = Vote::where('jid', $user->jid)->where('site', $config['route'])->first();
        if ($voteLog && $voteLog->expire && $now->lessThan($voteLog->expire)) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Cooldown active | User ID: '.$user->jid.' | Site: '.$config['route'].' | Expire: '.$voteLog->expire.' | IP: '.$remoteIp, 'jid' => $user->jid, 'ip' => $remoteIp]);

            return response()->json(['success' => true, 'message' => 'Reward already processed'], 200);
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

        return response()->json(['success' => true, 'message' => 'Reward processed successfully'], 200);
    }

    public function postbackElitetop100x(Request $request)
    {
        $config = config('vote.elitetop100x');
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $configuredSecret = (string) ($config['secret'] ?? '');
        $authHeader = $request->header('Authorization');
        $secretParam = $request->input('secret');
        $secretValid = false;

        if ($configuredSecret !== '') {
            if (is_string($authHeader) && preg_match('/^Bearer\s+(.+)$/i', trim($authHeader), $matches)) {
                $secretValid = hash_equals($configuredSecret, trim($matches[1]));
            }

            if (! $secretValid && is_string($secretParam)) {
                $secretValid = hash_equals($configuredSecret, $secretParam);
            }
        }

        if (! $secretValid) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid secret | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Unauthorized: Invalid secret', 401);
        }

        $rawJid = $request->input('custom');
        if (! is_scalar($rawJid) || trim((string) $rawJid) === '') {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing user ID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing user ID', 400);
        }

        $jid = trim((string) $rawJid);
        if (! ctype_digit($jid) || (int) $jid <= 0) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid user ID: '.$jid.' | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Invalid user ID', 200);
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

    public function postbackSilkroadtopservers(Request $request)
    {
        $config = config('vote.silkroadtopservers');
        $remoteIp = $request->ip() ?? '0.0.0.0';

        $rawJid = $request->query('postback');
        if (! is_scalar($rawJid) || trim((string) $rawJid) === '') {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Missing JID | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Missing JID', 400);
        }

        $jid = trim((string) $rawJid);
        if (! ctype_digit($jid) || (int) $jid <= 0) {
            Error::log(['subject' => $config['route'].' postback', 'message' => 'Invalid JID: '.$jid.' | IP: '.$remoteIp, 'ip' => $remoteIp]);

            return response('Invalid JID', 400);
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
}
