<?php

namespace App\Filament\Resources\Inquiries\Pages;

use App\Enums\InquiryStatus;
use App\Filament\Resources\Inquiries\InquiryResource;
use App\Models\Inquiry;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListInquiries extends ListRecords
{
    protected static string $resource = InquiryResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'open' => Tab::make('Open')
                ->badge(Inquiry::query()->open()->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', InquiryStatus::open())),
            'responded' => Tab::make('Responded')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', InquiryStatus::Responded)),
            'closed' => Tab::make('Closed')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', InquiryStatus::Closed)),
            'spam' => Tab::make('Spam')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', InquiryStatus::Spam)),
            'all' => Tab::make('All'),
        ];
    }
}
