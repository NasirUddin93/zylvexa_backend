<?php

namespace App\Filament\Resources\Shop\Products;

use App\Enums\ProductStatus;
use App\Enums\StockStatus;
use App\Filament\Resources\Shop\Products\Pages\CreateProduct;
use App\Filament\Resources\Shop\Products\Pages\EditProduct;
use App\Filament\Resources\Shop\Products\Pages\ListProducts;
use App\Models\Product;
use App\Models\SpecificationDefinition;
use App\Services\Shop\OrderInventoryService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Shop Management';

    protected static ?int $navigationSort = 11;

    protected static ?string $slug = 'shop/products';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Grid::make(1)
                    ->columnSpan(2)
                    ->schema([
                        Section::make('Product Information')
                            ->columns(2)
                            ->schema([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(200)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (Set $set, ?string $state, string $operation): mixed => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),
                                TextInput::make('slug')
                                    ->required()
                                    ->maxLength(220)
                                    ->unique(ignoreRecord: true),
                                TextInput::make('sku')
                                    ->label('SKU')
                                    ->required()
                                    ->maxLength(64)
                                    ->unique(ignoreRecord: true),
                                Select::make('category_id')
                                    ->label('Category')
                                    ->relationship('category', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->required(),
                                Select::make('brand_id')
                                    ->label('Brand')
                                    ->relationship('brand', 'name')
                                    ->searchable()
                                    ->preload(),
                                Textarea::make('short_description')
                                    ->rows(2)
                                    ->maxLength(500)
                                    ->columnSpanFull(),
                                RichEditor::make('description')
                                    ->required()
                                    ->columnSpanFull(),
                            ]),
                        Section::make('Product Images')
                            ->schema([
                                Repeater::make('images')
                                    ->relationship('images')
                                    ->orderColumn('sort_order')
                                    ->columns(3)
                                    ->schema([
                                        FileUpload::make('image_path')
                                            ->label('Image')
                                            ->disk('public')
                                            ->directory('products')
                                            ->image()
                                            ->maxSize(4096)
                                            ->required()
                                            ->columnSpan(2),
                                        Grid::make(1)
                                            ->columnSpan(1)
                                            ->schema([
                                                TextInput::make('alt_text')->maxLength(200),
                                                Toggle::make('is_primary')->label('Primary image')->default(false),
                                            ]),
                                    ])
                                    ->addActionLabel('Add product image')
                                    ->defaultItems(0),
                            ]),
                        Section::make('Technical Specifications')
                            ->description('Attributes depend on the selected category. Configure additional fields inside each Category.')
                            ->schema([
                                Repeater::make('specificationValues')
                                    ->relationship('specificationValues')
                                    ->columns(2)
                                    ->schema([
                                        Select::make('specification_definition_id')
                                            ->label('Specification')
                                            ->options(function (Get $get): array {
                                                $categoryId = $get('../../category_id');
                                                $query = SpecificationDefinition::query()->orderBy('sort_order');
                                                if (filled($categoryId)) {
                                                    $query->where('category_id', $categoryId);
                                                }

                                                return $query->get()
                                                    ->mapWithKeys(fn (SpecificationDefinition $def): array => [
                                                        $def->getKey() => $def->unit ? "{$def->name} ({$def->unit})" : $def->name,
                                                    ])
                                                    ->all();
                                            })
                                            ->searchable()
                                            ->required(),
                                        TextInput::make('value')
                                            ->required()
                                            ->maxLength(255),
                                    ])
                                    ->addActionLabel('Add specification')
                                    ->defaultItems(0),
                            ]),
                    ]),
                Grid::make(1)
                    ->columnSpan(1)
                    ->schema([
                        Section::make('Pricing & Inventory')
                            ->schema([
                                TextInput::make('regular_price')
                                    ->numeric()
                                    ->minValue(0.01)
                                    ->required(),
                                TextInput::make('discount_price')
                                    ->numeric()
                                    ->minValue(0.01)
                                    ->lt('regular_price')
                                    ->helperText('Optional. Must be lower than regular price.'),
                                TextInput::make('stock_quantity')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->default(0)
                                    ->required(),
                                Select::make('stock_status')
                                    ->options(StockStatus::class)
                                    ->default(StockStatus::InStock)
                                    ->required()
                                    ->native(false),
                            ]),
                        Section::make('Visibility')
                            ->schema([
                                Select::make('status')
                                    ->options(ProductStatus::class)
                                    ->default(ProductStatus::Draft)
                                    ->required()
                                    ->native(false),
                                Toggle::make('is_featured')
                                    ->label('Featured product')
                                    ->default(false),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('images.image_path')
                    ->label('Image')
                    ->disk('public')
                    ->limit(1)
                    ->circular(),
                TextColumn::make('name')
                    ->description(fn (Product $record): string => 'SKU: '.$record->sku)
                    ->searchable(['name', 'sku'])
                    ->weight('bold')
                    ->sortable(),
                TextColumn::make('category.name')->sortable()->toggleable(),
                TextColumn::make('brand.name')->placeholder('—')->toggleable(),
                TextColumn::make('regular_price')
                    ->label('Price')
                    ->formatStateUsing(fn (Product $record): string => $record->hasDiscount()
                        ? "{$record->discount_price} (was {$record->regular_price})"
                        : (string) $record->regular_price)
                    ->sortable(),
                TextColumn::make('stock_quantity')->label('Qty')->sortable(),
                TextColumn::make('stock_status')->badge(),
                TextColumn::make('status')->badge(),
                IconColumn::make('is_featured')->boolean()->label('Featured')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('category_id')->label('Category')->relationship('category', 'name'),
                SelectFilter::make('brand_id')->label('Brand')->relationship('brand', 'name'),
                SelectFilter::make('status')->options(ProductStatus::class),
                SelectFilter::make('stock_status')->options(StockStatus::class),
                TernaryFilter::make('is_featured')->label('Featured'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('adjustStock')
                    ->label('Stock')
                    ->icon(Heroicon::OutlinedArchiveBox)
                    ->schema([
                        TextInput::make('stock_quantity')
                            ->label('New stock quantity')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->default(fn (Product $record): int => $record->stock_quantity)
                            ->required(),
                        TextInput::make('note')
                            ->default('Manual stock adjustment')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->action(function (Product $record, array $data): void {
                        app(OrderInventoryService::class)->adjustProductStock(
                            $record,
                            (int) $data['stock_quantity'],
                            auth()->user(),
                            (string) $data['note'],
                        );
                        Notification::make()->title('Stock updated')->success()->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('images');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
