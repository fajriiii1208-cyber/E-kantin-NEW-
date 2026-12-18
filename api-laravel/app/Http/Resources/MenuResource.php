<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MenuResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'kantin_id' => (int) $this->kantin_id,
            'kategori_id' => $this->kategori_id !== null ? (int) $this->kategori_id : null,
            'nama' => $this->nama,
            'deskripsi' => $this->deskripsi,
            'harga' => (int) $this->harga,
            'stok' => (int) $this->stok,
            'emoji' => $this->emoji,
            'gambar' => $this->gambar,
            'is_active' => (bool) $this->is_active,
            'created_at' => optional($this->created_at)->toISOString(),
            'updated_at' => optional($this->updated_at)->toISOString(),
        ];
    }
}
