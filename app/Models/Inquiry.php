<?php

namespace App\Models;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use Database\Factories\InquiryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'type', 'status', 'name', 'email', 'company', 'phone', 'country', 'subject', 'message',
    'interest', 'budget', 'timeline', 'consented_at', 'ip_hash', 'user_agent', 'assigned_to', 'responded_at',
])]
#[Hidden(['ip_hash', 'user_agent'])]
class Inquiry extends Model
{
    /** @use HasFactory<InquiryFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InquiryType::class,
            'status' => InquiryStatus::class,
            'consented_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Inquiry $inquiry): void {
            $inquiry->reference ??= static::generateReference();
            $inquiry->status ??= InquiryStatus::New;
        });

        static::updating(function (Inquiry $inquiry): void {
            if ($inquiry->isDirty('status') && $inquiry->status === InquiryStatus::Responded && $inquiry->responded_at === null) {
                $inquiry->responded_at = now();
            }
        });
    }

    /**
     * Short, human-friendly reference such as "ZX-7K3P9Q", used by the team and in emails.
     */
    public static function generateReference(): string
    {
        do {
            $reference = 'ZX-'.Str::upper(Str::random(6));
        } while (static::withTrashed()->where('reference', $reference)->exists());

        return $reference;
    }

    /**
     * Hash a client IP with the app key so abuse can be traced without storing raw IPs.
     */
    public static function hashIp(?string $ip): ?string
    {
        return $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return HasMany<InquiryNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(InquiryNote::class)->latest();
    }

    /**
     * @param  Builder<Inquiry>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', InquiryStatus::open());
    }
}
