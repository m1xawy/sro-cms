<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Referral extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'code',
        'name',
        'ip',
        'fingerprint',
        'jid',
        'invited_jid',
        'points',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'jid' => 'integer',
        'invited_jid' => 'integer',
        'points' => 'integer',
    ];

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The user who owns the invite code.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'jid', 'jid');
    }

    /**
     * The user who registered with the invite code.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function invitedUser()
    {
        return $this->belongsTo(User::class, 'invited_jid', 'jid');
    }

    // ---------------------------------------------------------------------
    // Static write
    // ---------------------------------------------------------------------

    /**
     * Return the user's existing invite, or create a new one.
     */
    public static function createReferral(User $user, ?string $fingerprint = null, ?string $ip = null): self
    {
        $invite = $user->invitesCreated()->orderBy('id')->first();
        if ($invite) {
            return $invite;
        }

        do {
            $code = strtoupper(Str::random(8));
        } while (self::where('code', $code)->exists());

        $invite = $user->invitesCreated()->create([
            'code' => $code,
            'name' => $user->username,
            'jid' => $user->jid,
            'ip' => $ip ?? '0.0.0.0',
            'fingerprint' => $fingerprint,
        ]);

        $user->clearInvitesCache();

        return $invite;
    }

    /**
     * Record a registration made with the given invite code.
     */
    public static function inviteReferral(User $user, string $inviteCode, ?string $fingerprint, string $ip): ?self
    {
        $inviteCode = Str::upper(trim($inviteCode));
        if ($inviteCode === '' || strlen($inviteCode) > 32) {
            return null;
        }

        $inviter = self::where('code', $inviteCode)
            ->whereNull('invited_jid')
            ->first();

        if (! $inviter) {
            return null;
        }

        if ((int) $inviter->jid === (int) $user->jid) {
            return null;
        }

        if (self::where('invited_jid', $user->jid)->exists()) {
            return null;
        }

        $sameOrigin = $inviter->ip !== '0.0.0.0' && $inviter->ip === $ip && $fingerprint !== null && $inviter->fingerprint === $fingerprint;
        $points = $sameOrigin ? 0 : (int) config('global.referral.reward_points', 0);

        $referral = self::create([
            'code' => $inviter->code,
            'name' => $inviter->name,
            'jid' => $inviter->jid,
            'invited_jid' => $user->jid,
            'points' => $points,
            'ip' => $points === 0 ? null : $ip,
            'fingerprint' => $fingerprint,
        ]);

        $inviter->creator?->clearInvitesCache();

        return $referral;
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Paginated referral totals grouped by the inviter.
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public static function getReferralLogs(int $perPage = 20)
    {
        $logs = self::query()
            ->select('jid')
            ->selectRaw('SUM(points) as total_points')
            ->whereNotNull('jid')
            ->groupBy('jid')
            ->orderByDesc('total_points')
            ->paginate($perPage);

        $jids = $logs->pluck('jid')->all();

        $invites = self::whereIn('jid', $jids)
            ->whereNull('invited_jid')
            ->with('creator')
            ->get()
            ->keyBy('jid');

        $logs->getCollection()->transform(function ($ref) use ($invites) {
            $invite = $invites->get($ref->jid);

            return (object) [
                'jid' => $ref->jid,
                'total_points' => (int) $ref->total_points,
                'code' => $invite?->code,
                'ip' => $invite?->ip,
                'name' => $invite?->creator?->username,
            ];
        });

        return $logs;
    }
}
