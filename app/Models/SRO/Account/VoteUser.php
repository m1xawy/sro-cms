<?php

namespace App\Models\SRO\Account;

use Illuminate\Database\Eloquent\Model;

class VoteUser extends Model
{
    protected $connection = 'account';
    protected $table = 'dbo.VOTE_USER';
    protected $primaryKey = 'idx';
    protected $guarded = [];
    public $timestamps = false;

    public function details()
    {
        return $this->hasMany(VoteUserDetail::class, "ref_idx")->orderBy("idx");
    }
}
