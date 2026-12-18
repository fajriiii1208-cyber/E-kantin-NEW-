<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Model ini memakai tabel `users` milik E-Kantin (PHP native).
     * Kolom nama di E-Kantin bernama `nama`, bukan `name`.
     */
    protected $table = 'users';

    protected $fillable = [
        'nama',
        'email',
        'password',
        'role',
        'is_active',
        'no_hp',
        'kantin_id',
    ];

    protected $hidden = [
        'password',
        'totp_secret',
        'totp_recovery',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'kantin_id' => 'integer',
            'password' => 'hashed',
        ];
    }

    /**
     * Kolom nama di tabel users E-Kantin adalah `nama`.
     */
    public function getNameAttribute(): ?string
    {
        return $this->attributes['nama'] ?? null;
    }
}
