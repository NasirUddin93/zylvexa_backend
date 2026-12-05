<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['user_id', 'token_hash', 'user_agent', 'ip_hash', 'last_used_at', 'expires_at'])]
class CustomerToken extends Model
{
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Issue a new cryptographically random token and return [rawToken, model].
     *
     * @return array{0: string, 1: self}
     */
    public static function issueFor(User $user, ?string $userAgent = null, ?string $ip = null, int $ttlDays = 30): array
    {
        $rawToken = Str::random(64);
        $record = static::query()->create([
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', $rawToken),
            'user_agent' => $userAgent ? Str::limit($userAgent, 250, '') : null,
            'ip_hash' => Inquiry::hashIp($ip),
            'last_used_at' => now(),
            'expires_at' => now()->addDays($ttlDays),
        ]);

        return [$rawToken, $record];
    }

    public static function findValidToken(string $rawToken): ?self
    {
        if ($rawToken === '') {
            return null;
        }

        return static::query()
            ->with('user')
            ->where('token_hash', hash('sha256', $rawToken))
            ->where('expires_at', '>', now())
            ->first();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
