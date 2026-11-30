<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Inquiries\InquiryResource;
use App\Models\Inquiry;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class LatestInquiries extends TableWidget
{
    protected static ?string $heading = 'Waiting for a reply';

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Inquiry::query()->open()->with('assignee')->latest()->limit(8))
            ->paginated(false)
            ->recordUrl(fn (Inquiry $record): string => InquiryResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('No open inquiries')
            ->emptyStateDescription('New contact and quote requests from the website appear here.')
            ->columns([
                TextColumn::make('reference')->weight('bold'),
                TextColumn::make('type')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('name')->description(fn (Inquiry $record): string => $record->email),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('Unassigned'),
                TextColumn::make('created_at')->label('Received')->since()->dateTimeTooltip(),
            ]);
    }
}
