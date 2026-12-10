<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Ticket extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'parent_id',
        'user_id',
        'admin_id',
        'subject',
        'category',
        'type',
        'message',
        'status',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'parent_id' => 'integer',
        'user_id' => 'integer',
        'admin_id' => 'integer',
        'status' => 'boolean',
    ];

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The user who opened the ticket.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The admin who replied to the ticket.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * Replies belonging to the ticket, oldest first.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function replies()
    {
        return $this->hasMany(self::class, 'parent_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * The most recent reply belonging to the ticket.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function lastReply()
    {
        return $this->hasOne(self::class, 'parent_id')
            ->latestOfMany();
    }

    // ---------------------------------------------------------------------
    // Static write
    // ---------------------------------------------------------------------

    /**
     * Open a new player ticket.
     */
    public static function open(array $data, int $user_id): self
    {
        $ticket = self::create([
            'user_id' => $user_id,
            'subject' => $data['subject'],
            'category' => $data['category'],
            'message' => $data['message'],
            'type' => 'player',
            'status' => true,
        ]);

        Cache::forever('tickets:list_version', (string) Str::uuid());
        Cache::forget('tickets:count');

        return $ticket;
    }

    /**
     * Add a reply to an open ticket.
     */
    public static function replyTo(self $parent, array $data): self
    {
        if (! $parent->status) {
            throw new \RuntimeException('Ticket closed');
        }

        $reply = self::create([
            'parent_id' => $parent->id,
            'user_id' => $parent->user_id,
            'admin_id' => $data['admin_id'] ?? null,
            'subject' => $parent->subject,
            'category' => $parent->category,
            'message' => $data['message'],
            'type' => $data['type'] ?? 'player',
            'status' => true,
        ]);

        Cache::forget("ticket:{$parent->id}:replies");
        Cache::forget("ticket:{$parent->id}:last_reply");
        Cache::forever('tickets:list_version', (string) Str::uuid());

        return $reply;
    }

    /**
     * Close the ticket and all of its replies.
     */
    public static function close(self $ticket): void
    {
        self::where('id', $ticket->id)
            ->orWhere('parent_id', $ticket->id)
            ->update(['status' => false]);

        Cache::forget("ticket:{$ticket->id}:replies");
        Cache::forget("ticket:{$ticket->id}:last_reply");
        Cache::forget("ticket:{$ticket->id}:user:{$ticket->user_id}");
        Cache::forever('tickets:list_version', (string) Str::uuid());
        Cache::forget('tickets:count');
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Paginated tickets opened by the user.
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public static function getUserTickets(int $userId, int $perPage = 20)
    {
        $page = max(1, request()->integer('page', 1));
        $version = Cache::rememberForever('tickets:list_version', fn () => (string) Str::uuid());

        return Cache::remember("tickets:v{$version}:user:{$userId}:page:{$page}:per:{$perPage}", 600, function () use ($userId, $perPage) {
            return self::where('user_id', $userId)
                ->whereNull('parent_id')
                ->with('lastReply')
                ->latest()
                ->paginate($perPage);
        });
    }

    /**
     * A single ticket owned by the user.
     */
    public static function getUserTicket(int $ticketId, int $userId): ?self
    {
        return Cache::remember("ticket:{$ticketId}:user:{$userId}", 600, function () use ($ticketId, $userId) {
            return self::where('id', $ticketId)
                ->where('user_id', $userId)
                ->whereNull('parent_id')
                ->first();
        });
    }

    /**
     * Cached replies for the given ticket.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getReplies(self $ticket)
    {
        return Cache::remember("ticket:{$ticket->id}:replies", 600, function () use ($ticket) {
            return $ticket->replies()
                ->with('user')
                ->get();
        });
    }

    /**
     * Cached latest reply for the given ticket.
     */
    public static function getLastReply(int $ticketId): ?self
    {
        return Cache::remember("ticket:{$ticketId}:last_reply", 600, function () use ($ticketId) {
            return self::where('parent_id', $ticketId)
                ->latest()
                ->first();
        });
    }

    /**
     * Paginated tickets for the admin panel.
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public static function getAdminTickets(int $perPage = 20)
    {
        $page = max(1, request()->integer('page', 1));
        $version = Cache::rememberForever('tickets:list_version', fn () => (string) Str::uuid());

        return Cache::remember("tickets:v{$version}:admin:page:{$page}:per:{$perPage}", 600, function () use ($perPage) {
            return self::whereNull('parent_id')
                ->with(['user', 'lastReply'])
                ->latest()
                ->paginate($perPage);
        });
    }

    /**
     * Cached total number of tickets.
     */
    public static function getTicketsCount(): int
    {
        return (int) Cache::remember('tickets:count', 60, function () {
            return self::whereNull('parent_id')->count();
        });
    }
}
