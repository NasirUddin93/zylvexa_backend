<?php

namespace App\Filament\Resources\Inquiries\Pages;

use App\Enums\InquiryStatus;
use App\Filament\Resources\Inquiries\InquiryResource;
use App\Models\Inquiry;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewInquiry extends ViewRecord
{
    protected static string $resource = InquiryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reply')
                ->label('Reply by email')
                ->icon(Heroicon::OutlinedEnvelope)
                ->url(fn (Inquiry $record): string => 'mailto:'.$record->email.'?subject='.rawurlencode(
                    'Re: '.($record->subject ?: 'Your inquiry').' ['.$record->reference.']'
                )),
            Action::make('assignToMe')
                ->label('Assign to me')
                ->icon(Heroicon::OutlinedUserPlus)
                ->color('gray')
                ->visible(fn (Inquiry $record): bool => $record->assigned_to !== auth()->id())
                ->action(function (Inquiry $record): void {
                    $record->update([
                        'assigned_to' => auth()->id(),
                        'status' => $record->status === InquiryStatus::New ? InquiryStatus::InProgress : $record->status,
                    ]);
                    Notification::make()->title('Assigned to you')->success()->send();
                }),
            Action::make('markResponded')
                ->label('Mark as responded')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (Inquiry $record): bool => in_array($record->status, InquiryStatus::open(), true))
                ->action(function (Inquiry $record): void {
                    $record->update(['status' => InquiryStatus::Responded]);
                    Notification::make()->title('Marked as responded')->success()->send();
                }),
            Action::make('markSpam')
                ->label('Spam')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('danger')
                ->outlined()
                ->requiresConfirmation()
                ->visible(fn (Inquiry $record): bool => $record->status !== InquiryStatus::Spam)
                ->action(fn (Inquiry $record): bool => $record->update(['status' => InquiryStatus::Spam])),
            EditAction::make(),
            DeleteAction::make(),
            RestoreAction::make(),
            ForceDeleteAction::make(),
        ];
    }
}
