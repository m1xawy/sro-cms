<?php

namespace App\Models\SRO\Account;

use Illuminate\Database\Eloquent\Model;

class VoteAnswer extends Model
{
    protected $connection = 'account';
    protected $table = 'dbo.VOTE_ANSWER';
    protected $primaryKey = 'idx';
    protected $guarded = [];
    public $timestamps = false;
}
