<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum InventoryTransactionType: string implements HasColor, HasLabel
{
    case Deduction = 'deduction';
    case Restoration = 'restoration';
    case Adjustment = 'adjustment';

    public function getLabel(): string
    {
        return match ($this) {
            self::Deduction => 'Deduction',
            self::Restoration => 'Restoration',
            self::Adjustment => 'Adjustment',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Deduction => 'warning',
            self::Restoration => 'success',
            self::Adjustment => 'info',
        };
    }
}
