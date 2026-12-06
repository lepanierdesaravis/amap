<?php

namespace App\Filament\Widgets;

use App\Enums\InstallmentStatus;
use App\Filament\Resources\Installments\InstallmentResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Espace producteur : prochaine distribution et paiements à pointer. */
class ProducerOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasProducerSpace();
    }

    protected function getStats(): array
    {
        $producer = auth()->user()->producer;
        $next = $producer->distributions()->whereDate('date', '>=', today())->orderBy('date')->first();
        $expected = $producer->installments()->where('status', InstallmentStatus::Expected)->count();

        return [
            Stat::make('Prochaine distribution', $next ? $next->date->translatedFormat('j F') : '—')
                ->description($next ? $next->deliveries()->where('producer_id', $producer->id)->distinct('user_id')->count('user_id').' adhérent(s) à servir' : 'Aucune date prévue')
                ->icon('heroicon-o-calendar-days'),
            Stat::make('Paiements à pointer', $expected)
                ->description('Chèques et virements attendus →')
                ->icon('heroicon-o-check-badge')
                ->color($expected ? 'warning' : 'success')
                ->url(InstallmentResource::getUrl('index', ['filters' => ['status' => ['value' => InstallmentStatus::Expected->value]]])),
            Stat::make('Contrats en cours', $producer->contractOffers()->whereDate('ends_on', '>=', today())->withCount('contracts')->get()->sum('contracts_count'))
                ->description('adhérents engagés')
                ->icon('heroicon-o-users'),
        ];
    }
}
