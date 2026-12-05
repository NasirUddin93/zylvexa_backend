<?php

namespace App\Filament\Resources\Shop\InventoryTransactions\Pages;

use App\Filament\Resources\Shop\InventoryTransactions\InventoryTransactionResource;
use Filament\Resources\Pages\ListRecords;

class ListInventoryTransactions extends ListRecords
{
    protected static string $resource = InventoryTransactionResource::class;
}
