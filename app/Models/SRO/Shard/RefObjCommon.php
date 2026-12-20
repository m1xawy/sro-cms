<?php

namespace App\Models\SRO\Shard;

use Illuminate\Database\Eloquent\Model;

class RefObjCommon extends Model
{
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
    protected $table = 'dbo._RefObjCommon';

    /**
     * The table primary Key.
     *
     * @var string
     */
    protected $primaryKey = 'ID';

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = ['*'];

    // ---------------------------------------------------------------------
    // Accessors
    // ---------------------------------------------------------------------

    /**
     * The object code name.
     */
    public function getCodeNameAttribute(): ?string
    {
        return $this->CodeName128;
    }

    // ---------------------------------------------------------------------
    // Scopes
    // ---------------------------------------------------------------------

    /**
     * Load _RefObjCommon rows (with _RefObjItem data joined) for the given IDs.
     *
     * @param  array<int>  $ids
     */
    public function scopeJoinItemData($query, array $ids)
    {
        return $query->whereIn('dbo._RefObjCommon.ID', $ids)
            ->leftJoin('dbo._RefObjItem', '_RefObjItem.ID', '=', 'dbo._RefObjCommon.Link')
            ->select('dbo._RefObjCommon.*')
            ->addSelect([
                '_RefObjItem.MaxStack',
                '_RefObjItem.ReqGender',
                '_RefObjItem.ItemClass',
                '_RefObjItem.Dur_L',
                '_RefObjItem.Dur_U',
                '_RefObjItem.PD_L',
                '_RefObjItem.PD_U',
                '_RefObjItem.PDInc',
                '_RefObjItem.ER_L',
                '_RefObjItem.ER_U',
                '_RefObjItem.ERInc',
                '_RefObjItem.PAR_L',
                '_RefObjItem.PAR_U',
                '_RefObjItem.PARInc',
                '_RefObjItem.BR_L',
                '_RefObjItem.BR_U',
                '_RefObjItem.MD_L',
                '_RefObjItem.MD_U',
                '_RefObjItem.MDInc',
                '_RefObjItem.MAR_L',
                '_RefObjItem.MAR_U',
                '_RefObjItem.MARInc',
                '_RefObjItem.PDStr_L',
                '_RefObjItem.PDStr_U',
                '_RefObjItem.MDInt_L',
                '_RefObjItem.MDInt_U',
                '_RefObjItem.Range',
                '_RefObjItem.PAttackMin_L',
                '_RefObjItem.PAttackMin_U',
                '_RefObjItem.PAttackMax_L',
                '_RefObjItem.PAttackMax_U',
                '_RefObjItem.PAttackInc',
                '_RefObjItem.MAttackMin_L',
                '_RefObjItem.MAttackMin_U',
                '_RefObjItem.MAttackMax_L',
                '_RefObjItem.MAttackMax_U',
                '_RefObjItem.MAttackInc',
                '_RefObjItem.PAStrMin_L',
                '_RefObjItem.PAStrMin_U',
                '_RefObjItem.PAStrMax_L',
                '_RefObjItem.PAStrMax_U',
                '_RefObjItem.MAInt_Min_L',
                '_RefObjItem.MAInt_Min_U',
                '_RefObjItem.MAInt_Max_L',
                '_RefObjItem.MAInt_Max_U',
                '_RefObjItem.HR_L',
                '_RefObjItem.HR_U',
                '_RefObjItem.HRInc',
                '_RefObjItem.CHR_L',
                '_RefObjItem.CHR_U',
                '_RefObjItem.MaxMagicOptCount',
                '_RefObjItem.ChildItemCount',
            ]);
    }
}
