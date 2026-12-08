<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** v0.10.6 — kelurahan/desa. */
class RegVillage extends Model
{
    protected $table = 'reg_villages';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['code', 'district_code', 'name', 'name_normalized'];

    public function district(): BelongsTo
    {
        return $this->belongsTo(RegDistrict::class, 'district_code', 'code');
    }
}
