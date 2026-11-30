<?php

namespace App\Filament\Widgets;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Models\Inquiry;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class InquiryStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $new = Inquiry::query()->where('status', InquiryStatus::New)->count();
        $open = Inquiry::query()->open()->count();

        $thisMonth = Inquiry::query()->where('created_at', '>=', now()->startOfMonth())->count();
        $lastMonth = Inquiry::query()
            ->whereBetween('created_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()])
            ->count();
        $quotesThisMonth = Inquiry::query()
            ->where('type', InquiryType::Quote)
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();

        $responseHours = Inquiry::query()
            ->whereNotNull('responded_at')
            ->where('created_at', '>=', now()->subDays(90))
            ->get(['created_at', 'responded_at'])
            ->avg(fn (Inquiry $inquiry): float => $inquiry->created_at->diffInMinutes($inquiry->responded_at) / 60);

        $trend = $lastMonth > 0 ? round((($thisMonth - $lastMonth) / $lastMonth) * 100) : null;

        return [
            Stat::make('New', $new)
                ->description($new > 0 ? 'Waiting for a first reply' : 'All caught up')
                ->descriptionIcon(Heroicon::OutlinedInbox)
                ->color($new > 0 ? 'warning' : 'success'),
            Stat::make('Open', $open)
                ->description('New and in progress')
                ->descriptionIcon(Heroicon::OutlinedClock),
            Stat::make('This month', $thisMonth)
                ->description($trend === null ? "{$quotesThisMonth} quote requests" : sprintf('%+d%% vs last month · %d quotes', $trend, $quotesThisMonth))
                ->descriptionIcon($trend !== null && $trend < 0 ? Heroicon::OutlinedArrowTrendingDown : Heroicon::OutlinedArrowTrendingUp)
                ->color($trend !== null && $trend < 0 ? 'danger' : 'success'),
            Stat::make('Avg. response time', $responseHours === null ? '—' : self::formatHours($responseHours))
                ->description('Last 90 days')
                ->descriptionIcon(Heroicon::OutlinedBolt),
        ];
    }

    private static function formatHours(float $hours): string
    {
        return $hours < 24 ? round($hours, 1).' h' : round($hours / 24, 1).' days';
    }
}
