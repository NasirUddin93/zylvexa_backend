<?php

namespace App\Filament\Resources\Shop\PaymentMethods;

use App\Filament\Resources\Shop\PaymentMethods\Pages\ManagePaymentMethods;
use App\Models\PaymentMethod;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PaymentMethodResource extends Resource
{
    protected static ?string $model = PaymentMethod::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Shop Management';

    protected static ?string $navigationLabel = 'Payment Methods';

    protected static ?int $navigationSort = 17;

    protected static ?string $slug = 'shop/payment-methods';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->required()->maxLength(120),
                TextInput::make('code')->required()->maxLength(40)->unique(ignoreRecord: true),
                Textarea::make('description')->rows(2)->columnSpanFull(),
                Textarea::make('instructions')->rows(3)->columnSpanFull(),
                TextInput::make('sort_order')->numeric()->default(0),
                Toggle::make('requires_verification')->label('Requires admin payment verification')->default(false),
                Toggle::make('is_active')->label('Active')->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->weight('bold'),
                TextColumn::make('code')->badge()->color('gray'),
                IconColumn::make('requires_verification')->boolean()->label('Verification'),
                IconColumn::make('is_active')->boolean()->label('Active'),
                TextColumn::make('sort_order'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePaymentMethods::route('/'),
        ];
    }
}
