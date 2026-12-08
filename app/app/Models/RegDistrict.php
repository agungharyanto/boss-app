<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** v0.10.6 — kecamatan. */
class RegDistrict extends Model
{
    protected $table = 'reg_districts';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['code', 'regency_code', 'name', 'name_normalized'];

    public function regency(): BelongsTo
    {
        return $this->belongsTo(RegRegency::class, 'regency_code', 'code');
    }

    public function villages(): HasMany
    {
        return $this->hasMany(RegVillage::class, 'district_code', 'code');
    }
}
