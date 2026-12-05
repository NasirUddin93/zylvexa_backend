<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

#[Fillable([
    'is_enabled',
    'store_name',
    'currency_code',
    'currency_symbol',
    'order_number_prefix',
    'notify_emails',
    'free_shipping_threshold',
    'updated_by',
])]
class ShopSetting extends Model
{
    public const CACHE_KEY = 'shop_settings.current';

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'free_shipping_threshold' => 'decimal:2',
        ];
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function save(array $options = []): bool
    {
        $saved = parent::save($options);
        static::clearCache();

        return $saved;
    }

    public function delete(): ?bool
    {
        $deleted = parent::delete();
        static::clearCache();

        return $deleted;
    }

    public static function current(): self
    {
        /** @var array<string, mixed> $attributes */
        $attributes = Cache::remember(self::CACHE_KEY, now()->addMinutes(5), function (): array {
            $setting = static::query()->orderBy('id')->first();
            if ($setting === null) {
                $setting = static::query()->create([
                    'is_enabled' => false,
                    'store_name' => 'Zylvexa Shop',
                    'currency_code' => 'BDT',
                    'currency_symbol' => '৳',
                    'order_number_prefix' => 'ZXO',
                ]);
            }

            return $setting->getAttributes();
        });

        $setting = new static;
        $setting->setRawAttributes($attributes, true);
        $setting->exists = true;

        return $setting;
    }

    /**
     * @return list<string>
     */
    public function notificationRecipients(): array
    {
        $configured = array_values(array_filter(array_map('trim', explode(',', (string) $this->notify_emails))));

        return $configured !== [] ? $configured : config('inquiries.notify', []);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
