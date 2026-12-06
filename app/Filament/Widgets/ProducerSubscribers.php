<?php

namespace App\Filament\Widgets;

use App\Models\ContractOffer;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Espace producteur : listes des adhérents engagés, quand le référent les a partagées (REF-23). */
class ProducerSubscribers extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $producer = auth()->user()?->hasProducerSpace() ? auth()->user()->producer : null;

        return (bool) $producer?->contractOffers()->where('share_members_with_producer', true)->exists();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Mes adhérents engagés')
            ->query(fn () => ContractOffer::query()->where('producer_id', auth()->user()->producer->id)->where('share_members_with_producer', true)
                ->whereDate('ends_on', '>=', today()->subMonths(3))->withCount('contracts')->orderBy('starts_on'))
            ->paginated(false)
            ->columns([
                TextColumn::make('title')->label('Contrat')->weight('bold'),
                TextColumn::make('starts_on')->label('Période')
                    ->formatStateUsing(fn (ContractOffer $o) => 'du '.$o->starts_on->translatedFormat('j M').' au '.$o->ends_on->translatedFormat('j M Y')),
                TextColumn::make('contracts_count')->label('Adhérents'),
            ])
            ->recordActions([
                Action::make('pdf')->label('PDF')->icon('heroicon-o-arrow-down-tray')->button()
                    ->url(fn (ContractOffer $o) => route('producteur.adherents', [$o, 'pdf'])),
                Action::make('csv')->label('Tableur')->icon('heroicon-o-table-cells')->button()->color('gray')
                    ->url(fn (ContractOffer $o) => route('producteur.adherents', [$o, 'csv'])),
            ]);
    }
}
