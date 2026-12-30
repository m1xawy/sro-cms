<?php

namespace App\Models\SRO\Account;

use Illuminate\Database\Eloquent\Model;

class VoteQuestion extends Model
{
    protected $connection = 'account';
    protected $table = 'dbo.VOTE_QUESTION';
    protected $primaryKey = 'idx';
    protected $guarded = [];
    public $timestamps = false;

    public function answers()
    {
        return $this->hasMany(VoteAnswer::class, "que_num")->orderBy("idx");
    }
}
