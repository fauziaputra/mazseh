<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TwoFactorEmailCode extends Model
{
    protected $table = 'two_factor_email_codes';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'code_hash',
        'attempts',
        'expires_at',
        'consumed_at',
        'created_at',
    ];

    protected $hidden = [
        'code_hash',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Relasi ke pengguna pemilik kode OTP email.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * Cek apakah masa berlaku kode OTP sudah habis.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Cek apakah kode OTP sudah dipakai atau hangus.
     */
    public function isConsumed(): bool
    {
        return $this->consumed_at !== null;
    }
}
