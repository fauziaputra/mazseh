<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CompletePemeliharaanRequest extends FormRequest
{
    /**
     * Tentukan apakah pengguna diizinkan menyelesaikan pemeliharaan armada.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * Aturan validasi penyelesaian catatan pemeliharaan armada.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tanggal_selesai' => ['required', 'date'],
            'total_biaya' => ['nullable', 'numeric', 'min:0'],
            'keterangan_bengkel' => ['nullable', 'string', 'max:1000'],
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
            'tanggal_selesai.required' => 'Tanggal selesai pemeliharaan wajib diisi.',
            'tanggal_selesai.date' => 'Format tanggal selesai pemeliharaan tidak valid.',
            'total_biaya.numeric' => 'Total biaya pemeliharaan harus berupa angka.',
            'total_biaya.min' => 'Total biaya pemeliharaan tidak boleh negatif.',
            'keterangan_bengkel.max' => 'Keterangan bengkel maksimal 1000 karakter.',
        ];
    }
}
