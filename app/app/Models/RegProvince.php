<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** v0.10.6 — provinsi (data referensi Kemendagri, nasional). */
class RegProvince extends Model
{
    protected $table = 'reg_provinces';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['code', 'name', 'name_normalized'];

    public function regencies(): HasMany
    {
        return $this->hasMany(RegRegency::class, 'province_code', 'code');
    }
}
