<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiCredit extends Model
{
    protected $fillable = ['customer_id', 'balance', 'api_key', 'api_key_hash'];

    protected function casts(): array
    {
        return [
            'balance' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function scopeForCustomer(Builder $query, int $customerId): Builder
    {
        return $query->where('customer_id', $customerId);
    }

    public static function currentBalance(int $customerId): int
    {
        return (int) static::where('customer_id', $customerId)->value('balance');
    }

    /**
     * Cari kredit berdasarkan API key plaintext (lookup hash, fallback key lama terenkripsi).
     */
    public static function findByApiKey(string $token): ?self
    {
        $hash = hash('sha256', $token);

        $credit = static::where('api_key_hash', $hash)->first();
        if ($credit) {
            return $credit;
        }

        foreach (static::whereNotNull('api_key')->whereNull('api_key_hash')->get() as $legacy) {
            try {
                if (hash_equals(\Illuminate\Support\Facades\Crypt::decryptString($legacy->api_key), $token)) {
                    // Backfill hash utk lookup cepat berikutnya.
                    $legacy->update(['api_key_hash' => $hash]);

                    return $legacy;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
    }
}
