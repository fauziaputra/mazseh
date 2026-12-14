<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TwoFactorTrustedDevice extends Model
{
    protected $table = 'two_factor_trusted_devices';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'selector',
        'token_hash',
        'user_agent_hash',
        'ip_address',
        'expires_at',
        'last_used_at',
        'created_at',
    ];

    protected $hidden = [
        'token_hash',
        'user_agent_hash',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Relasi ke pengguna pemilik perangkat tepercaya.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * Cek apakah masa kepercayaan perangkat sudah berakhir.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
