<?php

namespace App\Models;

use App\Models\SRO\Account\TbUser;
use App\Models\SRO\Portal\MuUser;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The database connection for the model.
     *
     * @var string
     */
    protected $connection = 'sqlsrv';

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'users';

    /**
     * The primary key for the model.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'jid',
        'username',
        'email',
        'phone',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jid' => 'integer',
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    /**
     * Invalidate the cached user total when an account is created or deleted.
     */
    protected static function booted()
    {
        static::created(fn () => Cache::forget('user_count'));
        static::deleted(fn () => Cache::forget('user_count'));
    }

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The game account linked to this website user.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function tbUser()
    {
        if (config('global.server.version') === 'vSRO') {
            return $this->hasOne(TbUser::class, 'JID', 'jid');
        }

        return $this->hasOne(TbUser::class, 'PortalJID', 'jid');
    }

    /**
     * The website role assigned to this user.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function role()
    {
        return $this->hasOne(UserRole::class);
    }

    /**
     * The portal account linked to this website user.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function muUser()
    {
        return $this->hasOne(MuUser::class, 'JID', 'jid');
    }

    /**
     * News posts written by this user.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function news()
    {
        return $this->hasMany(News::class, 'author_id');
    }

    /**
     * Root support tickets opened by this user.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function tickets()
    {
        return $this->hasMany(Ticket::class, 'user_id')
            ->whereNull('parent_id')
            ->latest();
    }

    /**
     * Invite codes created by this user.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function invitesCreated()
    {
        return $this->hasMany(Referral::class, 'jid', 'jid');
    }

    /**
     * Invite codes used by this user.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function invitesUsed()
    {
        return $this->hasMany(Referral::class, 'invited_jid', 'jid');
    }

    // ---------------------------------------------------------------------
    // Accessors
    // ---------------------------------------------------------------------

    /**
     * Cached game account for this user.
     */
    public function getTbUserAttribute(): ?TbUser
    {
        return Cache::remember("user_tbUser_{$this->jid}", config('global.cache.account_info', 600), function () {
            return $this->tbUser()->first();
        });
    }

    /**
     * Cached portal account for this user.
     */
    public function getMuUserAttribute(): ?MuUser
    {
        return Cache::remember("user_muUser_{$this->jid}", config('global.cache.account_info', 600), function () {
            return $this->muUser()->first();
        });
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Total number of website users, cached for a short period.
     */
    public static function getUserCount(): int
    {
        return (int) Cache::remember('user_count', 600, fn () => self::count());
    }

    // ---------------------------------------------------------------------
    // Instance actions
    // ---------------------------------------------------------------------

    /**
     * Determine whether the user has verified their phone number.
     */
    public function hasVerifiedPhone(): bool
    {
        return ! is_null($this->phone_verified_at);
    }

    /**
     * Update the email address stored in the game account.
     */
    public function updateGameEmail(string $email): void
    {
        if (config('global.server.version') === 'vSRO') {
            DB::connection('account')->transaction(function () use ($email) {
                $this->tbUser?->update(['Email' => $email]);
            });

            Cache::forget("user_tbUser_{$this->jid}");

            return;
        }

        DB::connection('portal')->transaction(function () use ($email) {
            $this->muUser?->muEmail()->first()?->update(['EmailAddr' => $email]);

            $this->muUser?->muAlteredInfo()->first()?->update([
                'EmailAddr' => $email,
                'EmailReceptionStatus' => config('global.register_confirm') ? 'N' : 'Y',
                'EmailCertificationStatus' => config('global.register_confirm') ? 'N' : 'Y',
            ]);
        });

        Cache::forget("mu_user_email_{$this->jid}");
        Cache::forget("user_muUser_{$this->jid}");
    }

    /**
     * Update the password stored in the game account.
     */
    public function updateGamePassword(string $password): void
    {
        $hash = md5($password);

        if (config('global.server.version') === 'vSRO') {
            DB::connection('account')->transaction(function () use ($hash) {
                $this->tbUser?->update(['password' => $hash]);
            });

            Cache::forget("user_tbUser_{$this->jid}");

            return;
        }

        DB::connection('portal')->transaction(function () use ($hash) {
            $this->muUser?->update(['UserPwd' => $hash]);
        });

        Cache::forget("user_muUser_{$this->jid}");

        DB::connection('account')->transaction(function () use ($hash) {
            $this->tbUser?->update(['password' => $hash]);
        });

        Cache::forget("user_tbUser_{$this->jid}");
    }

    /**
     * Add or remove silk from the linked game account.
     */
    public function giveSilk(int|string $type, float $amount): void
    {
        TbUser::updateSilk($this->tbUser?->JID, $type, $amount);
    }

    /**
     * Cached latest support tickets opened by this user.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Ticket>
     */
    public function getTickets(int $limit = 10)
    {
        $version = Cache::rememberForever('tickets:list_version', fn () => (string) Str::uuid());

        return Cache::remember("user:{$this->id}:tickets:latest:v{$version}:limit:{$limit}", 600, function () use ($limit) {
            return $this->tickets()->limit($limit)->get();
        });
    }

    /**
     * Cached invite codes created by this user.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Referral>
     */
    public function getInvitesCreated()
    {
        return Cache::remember("user_invites_created_{$this->jid}", 600, function () {
            return $this->invitesCreated()->get();
        });
    }

    /**
     * Clear the cached invite codes for this user.
     */
    public function clearInvitesCache(): void
    {
        Cache::forget("user_invites_created_{$this->jid}");
    }
}
