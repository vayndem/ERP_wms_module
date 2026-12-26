<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class PembagianGudang extends Model
{
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = ['boleh_menerima' => 'boolean', 'boleh_npk' => 'boolean', 'boleh_transfer' => 'boolean', 'boleh_opname' => 'boolean'];

    protected static function booted(): void
    {
        $lupakan = fn () => User::lupakanCacheAksesGudang();
        static::saved($lupakan);
        static::deleted($lupakan);
    }
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    public function gudang()
    {
        return $this->belongsTo(Gudang::class);
    }
}
