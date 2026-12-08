<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileRecord extends Model
{
    protected $table = 'files';

    protected $fillable = [
        'parent_file_id',
        'kategori',
        'no_fail',
        'jilid_no',
        'tajuk',
        'deskripsi',
        'peringkat_fail',
        'lokasi',
        'keterangan_lokasi',
        'catatan',
        'bahagian',
        'created_by',
        'no_ic',
        'maklumat_fail',
        'jawatan',
        'status_jilid',
        'status_fail',
        'status_pinjaman',
        'peminjam',
        'peminjam_id',
        'tarikh_pinjam',
        'tarikh_pulang',
        'tarikh_kelulusan',
        'last_activity_at',
    ];

    protected $casts = [
        'tarikh_pinjam' => 'datetime',
        'tarikh_pulang' => 'datetime',
        'tarikh_kelulusan' => 'datetime',
        'last_activity_at' => 'datetime',
    ];

    public function parentFile(): BelongsTo
    {
        return $this->belongsTo(FileRecord::class, 'parent_file_id');
    }

    public function jilidFiles(): HasMany
    {
        return $this->hasMany(FileRecord::class, 'parent_file_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'file_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
