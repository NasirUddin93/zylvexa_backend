<?php

namespace App\Filament\Pages;

use App\Models\ShopSetting;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class ManageShopSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Shop Management';

    protected static ?string $navigationLabel = 'Shop Settings';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'shop/settings';

    protected string $view = 'filament.pages.manage-shop-settings';

    /** @var array<string, mixed> */
    public array $data = [];

    public function getDefaultTestingSchemaName(): string
    {
        return 'form';
    }

    public function mount(): void
    {
        $settings = ShopSetting::current();

        $this->form->fill([
            'is_enabled' => $settings->is_enabled,
            'store_name' => $settings->store_name,
            'currency_code' => $settings->currency_code,
            'currency_symbol' => $settings->currency_symbol,
            'order_number_prefix' => $settings->order_number_prefix,
            'free_shipping_threshold' => $settings->free_shipping_threshold,
            'notify_emails' => $settings->notify_emails,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Module Activation')
                    ->description('Control whether the eCommerce Shop is visible to website visitors. Disabling preserves all products, orders, and customer records.')
                    ->schema([
                        Toggle::make('is_enabled')
                            ->label('Enable Shop Module')
                            ->helperText('When OFF, the Shop menu is hidden and all public shop, cart, checkout, and customer account routes are blocked.'),
                    ]),
                Section::make('Store Configuration')
                    ->columns(2)
                    ->schema([
                        TextInput::make('store_name')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('order_number_prefix')
                            ->label('Order number prefix')
                            ->required()
                            ->maxLength(10),
                        TextInput::make('currency_code')
                            ->label('Currency code (ISO)')
                            ->required()
                            ->maxLength(3),
                        TextInput::make('currency_symbol')
                            ->label('Currency symbol')
                            ->required()
                            ->maxLength(10),
                        TextInput::make('free_shipping_threshold')
                            ->label('Global free delivery above (optional)')
                            ->numeric()
                            ->minValue(0)
                            ->helperText('Leave empty to use per-zone shipping rules only.'),
                        TextInput::make('notify_emails')
                            ->label('Order notification emails')
                            ->helperText('Comma-separated emails. Defaults to INQUIRY_NOTIFY_EMAILS when blank.')
                            ->maxLength(500),
                    ]),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $settings = ShopSetting::current();

        $settings->update([
            'is_enabled' => (bool) ($state['is_enabled'] ?? false),
            'store_name' => (string) $state['store_name'],
            'currency_code' => strtoupper((string) $state['currency_code']),
            'currency_symbol' => (string) $state['currency_symbol'],
            'order_number_prefix' => strtoupper((string) $state['order_number_prefix']),
            'free_shipping_threshold' => filled($state['free_shipping_threshold'] ?? null) ? $state['free_shipping_threshold'] : null,
            'notify_emails' => $state['notify_emails'] ?? null,
            'updated_by' => auth()->id(),
        ]);

        Notification::make()
            ->title('Shop settings saved')
            ->body($settings->is_enabled ? 'Shop module is now ENABLED.' : 'Shop module is currently DISABLED.')
            ->success()
            ->send();
    }
}
