<?php

namespace App\Models\SRO\Account;

use Illuminate\Database\Eloquent\Model;

class VoteUserDetail extends Model
{
    protected $connection = 'account';
    protected $table = 'dbo.VOTE_USER_DETAIL';
    protected $primaryKey = 'idx';
    protected $guarded = [];
    public $timestamps = false;
}
