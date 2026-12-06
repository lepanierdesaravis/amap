<?php

namespace App\Filament\Widgets;

use App\Models\Distribution;
use App\Services\DistributionDocuments;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Espace producteur : les 6 prochaines distributions et les quantités à préparer. */
class ProducerDistributions extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasProducerSpace();
    }

    public function table(Table $table): Table
    {
        $producer = auth()->user()->producer;
        $documents = app(DistributionDocuments::class);

        return $table
            ->heading('Mes prochaines distributions')
            ->query(fn () => Distribution::query()->whereHas('producers', fn ($q) => $q->whereKey($producer->id))
                ->whereDate('date', '>=', today())->orderBy('date')->limit(6))
            ->paginated(false)
            ->columns([
                TextColumn::make('date')->label('Date')->formatStateUsing(fn (Distribution $d) => $d->label())->weight('bold'),
                TextColumn::make('a_preparer')->label('À préparer')
                    ->state(fn (Distribution $d) => $documents->summary($d, $producer)['totals']
                        ->map(fn ($qty, $label) => "{$qty} × {$label}")->values()->all())
                    ->listWithLineBreaks()->placeholder('Aucune commande'),
                TextColumn::make('adherents')->label('Adhérents')
                    ->state(fn (Distribution $d) => $documents->summary($d, $producer)['members']->count()),
            ])
            ->recordActions([
                Action::make('recapitulatif')->label('Récapitulatif PDF')->icon('heroicon-o-arrow-down-tray')->button()
                    ->url(fn (Distribution $d) => route('producteur.recapitulatif', $d)),
            ])
            ->emptyStateHeading('Aucune distribution prévue');
    }
}
