<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MenuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isPatch = $this->isMethod('PATCH');
        $required = $isPatch ? 'sometimes|required' : 'required';
        $nullable = $isPatch ? 'sometimes|nullable' : 'nullable';

        return [
            'kantin_id' => $required . '|integer|exists:kantin,id',
            'kategori_id' => $nullable . '|integer|exists:kategori,id',
            'nama' => $required . '|string|min:2|max:100',
            'deskripsi' => $nullable . '|string|max:255',
            'harga' => $required . '|integer|min:1',
            'stok' => $required . '|integer|min:0|max:9999',
            'emoji' => $nullable . '|string|max:10',
            'gambar' => $nullable . '|string|max:255',
            'is_active' => 'sometimes|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'kantin_id.required' => 'Kantin wajib dipilih.',
            'kantin_id.integer' => 'Kantin tidak valid.',
            'kantin_id.exists' => 'Kantin tidak ditemukan.',
            'kategori_id.integer' => 'Kategori tidak valid.',
            'kategori_id.exists' => 'Kategori tidak ditemukan.',
            'nama.required' => 'Nama menu wajib diisi.',
            'nama.string' => 'Nama menu harus berupa teks.',
            'nama.min' => 'Nama menu minimal 2 karakter.',
            'nama.max' => 'Nama menu maksimal 100 karakter.',
            'deskripsi.string' => 'Deskripsi harus berupa teks.',
            'deskripsi.max' => 'Deskripsi maksimal 255 karakter.',
            'harga.required' => 'Harga wajib diisi.',
            'harga.integer' => 'Harga harus berupa bilangan bulat.',
            'harga.min' => 'Harga harus lebih dari 0.',
            'stok.required' => 'Stok wajib diisi.',
            'stok.integer' => 'Stok harus berupa bilangan bulat.',
            'stok.min' => 'Stok tidak boleh negatif.',
            'stok.max' => 'Stok maksimal 9999 porsi.',
            'emoji.string' => 'Emoji harus berupa teks.',
            'emoji.max' => 'Emoji maksimal 10 karakter.',
            'gambar.string' => 'Gambar harus berupa teks.',
            'gambar.max' => 'Gambar maksimal 255 karakter.',
            'is_active.boolean' => 'Status aktif harus bernilai true atau false.',
        ];
    }
}
