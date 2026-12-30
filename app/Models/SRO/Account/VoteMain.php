<?php

namespace App\Models\SRO\Account;

use Illuminate\Database\Eloquent\Model;

class VoteMain extends Model
{
    protected $connection = 'account';
    protected $table = 'dbo.VOTE_MAIN';
    protected $primaryKey = 'idx';
    protected $guarded = [];
    public $timestamps = false;

    public function questions()
    {
        return $this->hasMany(VoteQuestion::class, "poll_num")->orderBy("idx");
    }
}
