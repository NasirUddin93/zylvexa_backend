<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum InquiryType: string implements HasColor, HasLabel
{
    case Contact = 'contact';
    case Quote = 'quote';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Contact => 'gray',
            self::Quote => 'info',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Contact => 'Contact',
            self::Quote => 'Quote request',
        };
    }
}
