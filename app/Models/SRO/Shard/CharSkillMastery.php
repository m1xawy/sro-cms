<?php

namespace App\Models\SRO\Shard;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class CharSkillMastery extends Model
{
    use HasFactory;

    /**
     * The Database connection name for the model.
     *
     * @var string
     */
    protected $connection = 'shard';

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'dbo._CharSkillMastery';

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = ['*'];

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The character that owns this skill mastery row.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function char()
    {
        return $this->belongsTo(Char::class, 'CharID', 'CharID');
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Skill mastery rows with a positive level for a character, cached per character.
     *
     * @param  int|string  $CharID
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getCharBuildInfo($CharID)
    {
        return Cache::remember("char_build_{$CharID}", config('global.cache.character_info', 86400), function () use ($CharID) {
            return self::where('Level', '>', 0)->where('CharID', $CharID)->get();
        });
    }
}
