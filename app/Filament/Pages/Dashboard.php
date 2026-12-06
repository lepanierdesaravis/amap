<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;

/** Tableau de bord de la gestion. Pour un producteur, c'est son espace producteur. */
class Dashboard extends BaseDashboard
{
    public static function getNavigationLabel(): string
    {
        return auth()->user()?->isOnlyProducer() ? 'Espace producteur' : 'Tableau de bord';
    }

    public function getTitle(): string|Htmlable
    {
        return auth()->user()->isOnlyProducer() ? auth()->user()->producer->name : 'Tableau de bord';
    }

    public function getSubheading(): ?string
    {
        $producer = auth()->user()->isOnlyProducer() ? auth()->user()->producer : null;

        return $producer
            ? 'Espace producteur. Pour modifier votre fiche ou vos produits, contactez votre référent'.($producer->referents->isNotEmpty() ? ' : '.$producer->referents->pluck('name')->join(', ', ' ou ') : '').'.'
            : null;
    }
}
