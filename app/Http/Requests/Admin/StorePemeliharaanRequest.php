<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePemeliharaanRequest extends FormRequest
{
    /**
     * Tentukan apakah pengguna diizinkan mencatat pemeliharaan armada.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * Aturan validasi pencatatan jadwal pemeliharaan armada.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'id_mobil' => ['required', 'exists:katalog_mobil,id_mobil'],
            'tanggal_masuk' => ['required', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_masuk'],
            'jenis_perawatan' => ['required', 'string', 'max:100'],
            'total_biaya' => ['required', 'numeric', 'min:0'],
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
            'id_mobil.required' => 'Unit armada wajib dipilih.',
            'id_mobil.exists' => 'Unit armada yang dipilih tidak ditemukan.',
            'tanggal_masuk.required' => 'Tanggal masuk bengkel wajib diisi.',
            'tanggal_masuk.date' => 'Format tanggal masuk bengkel tidak valid.',
            'tanggal_selesai.date' => 'Format tanggal selesai tidak valid.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh lebih awal dari tanggal masuk.',
            'jenis_perawatan.required' => 'Jenis perawatan wajib diisi.',
            'jenis_perawatan.max' => 'Jenis perawatan maksimal 100 karakter.',
            'total_biaya.required' => 'Total biaya pemeliharaan wajib diisi.',
            'total_biaya.numeric' => 'Total biaya pemeliharaan harus berupa angka.',
            'total_biaya.min' => 'Total biaya pemeliharaan tidak boleh negatif.',
            'keterangan_bengkel.max' => 'Keterangan bengkel maksimal 1000 karakter.',
        ];
    }
}
