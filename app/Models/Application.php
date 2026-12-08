<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Application extends Model
{
    protected $table = 'applications';

    protected $fillable = [
        'no_permohonan',
        'pemohon_id',
        'jenis_permohonan',
        'kategori_fail',
        'file_id',
        'volume_id',
        'maklumat_permohonan',
        'status',
        'catatan_pemohon',
        'pelulus_id',
        'catatan_pelulus',
        'submitted_at',
        'decided_at',
        'returned_at',
    ];

    protected $casts = [
        'maklumat_permohonan' => 'array',
        'submitted_at' => 'datetime',
        'decided_at' => 'datetime',
        'returned_at' => 'datetime',
    ];

    public function pemohon(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pemohon_id');
    }

    public function pelulus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pelulus_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(FileRecord::class, 'file_id');
    }

    public function volume(): BelongsTo
    {
        return $this->belongsTo(Volume::class, 'volume_id');
    }
}
