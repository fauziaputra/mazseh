<?php

namespace App\Http\Requests\Kasir;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RescheduleTransaksiRequest extends FormRequest
{
    /**
     * Tentukan apakah pengguna diizinkan mengubah jadwal transaksi.
     */
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['kasir', 'admin'], true);
    }

    /**
     * Aturan validasi ubah jadwal (reschedule) transaksi oleh kasir atau admin.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'start' => ['required', 'date', 'after_or_equal:today'],
            'end' => ['required', 'date', 'after:start'],
            'waktu_ambil' => ['required', 'string', 'max:10'],
            'alasan_reschedule' => ['required', 'string', 'max:500'],
            'konfirmasi_bayar_selisih' => ['nullable', 'boolean'],
            'versi' => ['nullable', 'integer'],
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
            'start.required' => 'Tanggal mulai baru wajib diisi.',
            'start.date' => 'Format tanggal mulai baru tidak valid.',
            'start.after_or_equal' => 'Tanggal mulai baru minimal hari ini.',
            'end.required' => 'Tanggal selesai baru wajib diisi.',
            'end.date' => 'Format tanggal selesai baru tidak valid.',
            'end.after' => 'Tanggal selesai baru harus setelah tanggal mulai.',
            'waktu_ambil.required' => 'Jam pengambilan baru wajib diisi.',
            'waktu_ambil.string' => 'Jam pengambilan baru harus berupa teks.',
            'waktu_ambil.max' => 'Jam pengambilan maksimal 10 karakter.',
            'alasan_reschedule.required' => 'Alasan perubahan jadwal wajib diisi.',
            'alasan_reschedule.string' => 'Alasan perubahan jadwal harus berupa teks.',
            'alasan_reschedule.max' => 'Alasan perubahan jadwal maksimal 500 karakter.',
            'konfirmasi_bayar_selisih.boolean' => 'Konfirmasi penerimaan selisih pembayaran tidak valid.',
            'versi.integer' => 'Versi data armada harus berupa angka bulat.',
        ];
    }
}
