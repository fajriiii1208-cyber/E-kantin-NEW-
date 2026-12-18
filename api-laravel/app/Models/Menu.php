<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Menu extends Model
{
    /**
     * Model ini memakai tabel `menu` milik E-Kantin (PHP native).
     */
    protected $table = 'menu';

    protected $fillable = [
        'kantin_id',
        'kategori_id',
        'nama',
        'deskripsi',
        'harga',
        'stok',
        'emoji',
        'gambar',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'kantin_id' => 'integer',
            'kategori_id' => 'integer',
            'harga' => 'integer',
            'stok' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
