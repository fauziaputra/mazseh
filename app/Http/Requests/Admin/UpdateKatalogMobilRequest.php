<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateKatalogMobilRequest extends FormRequest
{
    /**
     * Tentukan apakah pengguna diizinkan memperbarui data unit armada.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * Aturan validasi pembaruan unit armada beserta pengecekan versi optimistic locking.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $mobilId = $this->route('id');

        return [
            'id_kategori' => ['required', 'exists:kategori_mobil,id_kategori'],
            'plat_nomor' => [
                'required',
                'string',
                'max:20',
                Rule::unique('katalog_mobil', 'plat_nomor')->ignore($mobilId, 'id_mobil'),
            ],
            'merk_model' => ['required', 'string', 'max:100'],
            'slug' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('katalog_mobil', 'slug')->ignore($mobilId, 'id_mobil'),
            ],
            'tahun' => ['required', 'integer', 'min:2000', 'max:2035'],
            'transmisi' => ['required', 'in:Otomatis,Manual'],
            'jumlah_kursi' => ['required', 'integer', 'min:2', 'max:20'],
            'bahan_bakar' => ['required', 'in:Bensin,Diesel,Hybrid,Listrik'],
            'kota' => ['required', 'string', 'max:50'],
            'harga_sewa' => ['required', 'numeric', 'min:50000'],
            'status_ketersediaan' => ['required', 'in:tersedia,disewakan,maintenance'],
            'label' => ['nullable', 'string', 'max:50'],
            'deskripsi' => ['nullable', 'string', 'max:1000'],
            'fitur' => ['nullable'],
            'foto_mobil' => ['nullable', 'image', 'max:3072'],
            'versi' => ['required', 'integer', 'min:0'],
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
            'id_kategori.required' => 'Kategori mobil wajib dipilih.',
            'id_kategori.exists' => 'Kategori mobil yang dipilih tidak ditemukan.',
            'plat_nomor.required' => 'Plat nomor kendaraan wajib diisi.',
            'plat_nomor.max' => 'Plat nomor maksimal 20 karakter.',
            'plat_nomor.unique' => 'Plat nomor kendaraan sudah terdaftar pada unit lain.',
            'merk_model.required' => 'Merk dan model kendaraan wajib diisi.',
            'merk_model.max' => 'Merk dan model maksimal 100 karakter.',
            'slug.max' => 'Slug URL maksimal 100 karakter.',
            'slug.unique' => 'Slug URL sudah digunakan oleh unit lain.',
            'tahun.required' => 'Tahun produksi kendaraan wajib diisi.',
            'tahun.integer' => 'Tahun produksi harus berupa angka bulat.',
            'tahun.min' => 'Tahun produksi minimal 2000.',
            'tahun.max' => 'Tahun produksi maksimal 2035.',
            'transmisi.required' => 'Jenis transmisi wajib dipilih.',
            'transmisi.in' => 'Jenis transmisi harus Otomatis atau Manual.',
            'jumlah_kursi.required' => 'Jumlah kursi wajib diisi.',
            'jumlah_kursi.integer' => 'Jumlah kursi harus berupa angka bulat.',
            'jumlah_kursi.min' => 'Jumlah kursi minimal 2.',
            'jumlah_kursi.max' => 'Jumlah kursi maksimal 20.',
            'bahan_bakar.required' => 'Jenis bahan bakar wajib dipilih.',
            'bahan_bakar.in' => 'Bahan bakar harus Bensin, Diesel, Hybrid, atau Listrik.',
            'kota.required' => 'Kota penempatan unit wajib diisi.',
            'kota.max' => 'Nama kota maksimal 50 karakter.',
            'harga_sewa.required' => 'Tarif sewa harian wajib diisi.',
            'harga_sewa.numeric' => 'Tarif sewa harian harus berupa angka.',
            'harga_sewa.min' => 'Tarif sewa harian minimal Rp50.000.',
            'status_ketersediaan.required' => 'Status ketersediaan unit wajib dipilih.',
            'status_ketersediaan.in' => 'Status ketersediaan harus tersedia, disewakan, atau maintenance.',
            'label.max' => 'Label singkat maksimal 50 karakter.',
            'deskripsi.max' => 'Deskripsi kendaraan maksimal 1000 karakter.',
            'foto_mobil.image' => 'Foto mobil harus berupa berkas gambar (JPG, PNG, atau WebP).',
            'foto_mobil.max' => 'Ukuran foto mobil maksimal 3MB.',
            'versi.required' => 'Informasi versi data mobil wajib disertakan.',
            'versi.integer' => 'Versi data mobil harus berupa angka bulat.',
            'versi.min' => 'Versi data mobil tidak valid.',
        ];
    }
}
