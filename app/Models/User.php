<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name',
    'email',
    'password',
    'staff_no',
    'no_kp',
    'telefon',
    'department',
    'position',
    'role',
    'clearance_level',
    'is_active',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    // Files created by this user
    public function files(): HasMany
    {
        return $this->hasMany(FileRecord::class, 'created_by');
    }

    // Applications submitted by this user
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'pemohon_id');
    }

    // Applications approved or rejected by this user
    public function approvedApplications(): HasMany
    {
        return $this->hasMany(Application::class, 'pelulus_id');
    }
}
