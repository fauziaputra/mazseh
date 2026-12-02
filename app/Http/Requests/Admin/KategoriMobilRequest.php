<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KategoriMobilRequest extends FormRequest
{
    /**
     * Tentukan apakah pengguna diizinkan mengelola kategori mobil.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * Aturan validasi tambah atau ubah kategori mobil.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nama_kategori' => [
                'required',
                'string',
                'max:50',
                Rule::unique('kategori_mobil', 'nama_kategori')->ignore($this->route('id'), 'id_kategori'),
            ],
        ];
    }

    /**
     * Pesan error validasi dalam Bahasa Indonesia.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama_kategori.required' => 'Nama kategori mobil wajib diisi.',
            'nama_kategori.string' => 'Nama kategori mobil harus berupa teks.',
            'nama_kategori.max' => 'Nama kategori mobil maksimal 50 karakter.',
            'nama_kategori.unique' => 'Nama kategori mobil sudah terdaftar.',
        ];
    }
}
