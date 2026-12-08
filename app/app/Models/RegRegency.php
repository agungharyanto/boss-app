<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** v0.10.6 — kabupaten/kota. */
class RegRegency extends Model
{
    protected $table = 'reg_regencies';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['code', 'province_code', 'name', 'name_normalized'];

    public function province(): BelongsTo
    {
        return $this->belongsTo(RegProvince::class, 'province_code', 'code');
    }

    public function districts(): HasMany
    {
        return $this->hasMany(RegDistrict::class, 'regency_code', 'code');
    }
}
