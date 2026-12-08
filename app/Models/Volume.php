<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Volume extends Model
{
    protected $table = 'volumes';

    protected $fillable = [
        'file_id',
        'jilid_no',
        'peringkat_fail',
        'lokasi',
        'keterangan_lokasi',
        'catatan',
        'status_jilid',
        'status_pinjaman',
        'peminjam',
        'tarikh_pinjam',
        'tarikh_pulang',
        'tarikh_kelulusan',
    ];

    protected $casts = [
        'tarikh_pinjam' => 'datetime',
        'tarikh_pulang' => 'datetime',
        'tarikh_kelulusan' => 'datetime',
    ];

    // A volume belongs to one parent file
    public function file(): BelongsTo
    {
        return $this->belongsTo(FileRecord::class, 'file_id');
    }

    // A volume can have many applications
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'volume_id');
    }
}

