<?php

namespace App\Filament\Widgets;

use App\Enums\InquiryType;
use App\Models\Inquiry;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

class InquiriesChart extends ChartWidget
{
    protected ?string $heading = 'Inquiries — last 30 days';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '260px';

    protected function getData(): array
    {
        $start = now()->subDays(29)->startOfDay();

        $counts = Inquiry::query()
            ->where('created_at', '>=', $start)
            ->get(['type', 'created_at'])
            ->groupBy(fn (Inquiry $inquiry): string => $inquiry->type->value.'|'.$inquiry->created_at->toDateString())
            ->map->count();

        $days = collect(range(0, 29))->map(fn (int $offset): Carbon => $start->copy()->addDays($offset));
        $series = fn (InquiryType $type): array => $days
            ->map(fn (Carbon $day): int => $counts->get($type->value.'|'.$day->toDateString(), 0))
            ->all();

        return [
            'datasets' => [
                [
                    'label' => 'Contact',
                    'data' => $series(InquiryType::Contact),
                    'borderColor' => '#08B9F5',
                    'backgroundColor' => 'rgba(8, 185, 245, 0.15)',
                    'fill' => true,
                    'tension' => 0.3,
                ],
                [
                    'label' => 'Quote requests',
                    'data' => $series(InquiryType::Quote),
                    'borderColor' => '#0866D9',
                    'backgroundColor' => 'rgba(8, 102, 217, 0.15)',
                    'fill' => true,
                    'tension' => 0.3,
                ],
            ],
            'labels' => $days->map(fn (Carbon $day): string => $day->format('M j'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return [
            'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}
