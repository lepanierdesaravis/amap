<?php

namespace App\Filament\Resources\Installments\Tables;

use App\Enums\InstallmentStatus;
use App\Enums\PaymentMethod;
use App\Models\Contract;
use App\Models\Installment;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class InstallmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('due_on')
            ->columns([
                TextColumn::make('user.last_name')->label('Adhérent')->sortable()->searchable(['first_name', 'last_name'])
                    ->formatStateUsing(fn (Installment $i) => $i->user->sort_name),
                TextColumn::make('producer.name')->label('Producteur')->sortable()->wrap()
                    ->visible(fn () => ! auth()->user()->isOnlyProducer())->visibleFrom('xl'),
                TextColumn::make('amount_cents')->label('Montant')->money('EUR', divideBy: 100, locale: 'fr')->sortable()->weight('bold')
                    ->description(fn (Installment $i) => match (true) {
                        filled($i->cheque_number) => $i->payment_method->getLabel().' n° '.$i->cheque_number,
                        $i->payment_method === PaymentMethod::Transfer && ! self::canMark($i) => 'Virement, pointé par le producteur',
                        default => $i->payment_method->getLabel(),
                    }),
                TextColumn::make('due_on')->label('Encaissement')->date('F Y')->sortable()
                    ->description(fn (Installment $i) => $i->payable instanceof Contract ? "contrat, {$i->number}/{$i->payable->installments}" : 'commande groupée'),
                TextColumn::make('status')->label('État')->badge()
                    ->description(fn (Installment $i) => $i->marked_at ? $i->marked_at->translatedFormat('j M').' par '.$i->markedBy?->first_name : null),
            ])
            ->searchPlaceholder('Rechercher un adhérent')
            ->filters([
                SelectFilter::make('producer_id')->label('Producteur')
                    ->relationship('producer', 'name', fn (Builder $query) => auth()->user()->isAdmin() ? $query : $query->managedOrOwnedBy(auth()->user()))
                    ->visible(fn () => ! auth()->user()->isOnlyProducer()),
                SelectFilter::make('status')->label('État')->options(InstallmentStatus::class),
                SelectFilter::make('payment_method')->label('Mode de paiement')->options(PaymentMethod::class),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(3)
            ->deferFilters(false)
            ->recordActions([
                Action::make('recu')->label('Reçu')->icon('heroicon-o-inbox-arrow-down')->color('warning')->button()->labeledFrom('xl')->tooltip('Reçu')
                    ->visible(fn (Installment $i) => $i->status === InstallmentStatus::Expected && self::canMark($i))
                    ->schema([TextInput::make('cheque_number')->label('N° de chèque (facultatif)')])
                    ->modalWidth('sm')
                    ->action(function (Installment $record, array $data) {
                        $record->cheque_number = $data['cheque_number'] ?: $record->cheque_number;
                        $record->mark(InstallmentStatus::Received, auth()->user());
                    }),
                Action::make('encaisse')->label('Encaissé')->icon('heroicon-o-banknotes')->color('success')->button()->labeledFrom('xl')->tooltip('Encaissé')
                    ->visible(fn (Installment $i) => $i->status !== InstallmentStatus::Cashed && self::canMark($i))
                    ->action(fn (Installment $record) => $record->mark(InstallmentStatus::Cashed, auth()->user())),
                Action::make('annuler')->label('Remettre en attente')->icon('heroicon-o-arrow-uturn-left')->color('gray')->iconButton()
                    ->visible(fn (Installment $i) => $i->status !== InstallmentStatus::Expected && self::canMark($i))
                    ->requiresConfirmation()
                    ->action(fn (Installment $record) => $record->mark(InstallmentStatus::Expected, auth()->user())),
            ])
            ->toolbarActions([
                BulkAction::make('recus')->label('Marquer reçus')->icon('heroicon-o-inbox-arrow-down')
                    ->action(fn (Collection $records) => self::markMany($records, InstallmentStatus::Received))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('encaisses')->label('Marquer encaissés')->icon('heroicon-o-banknotes')->color('success')
                    ->action(fn (Collection $records) => self::markMany($records, InstallmentStatus::Cashed))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('Aucune échéance')
            ->emptyStateDescription('Les échéances apparaissent quand les adhérents valident leurs contrats.');
    }

    private static function canMark(Installment $installment): bool
    {
        return auth()->user()->can('update', $installment);
    }

    /** Pointage groupé : les virements, réservés au producteur, sont laissés de côté. */
    private static function markMany(Collection $records, InstallmentStatus $status): void
    {
        [$allowed, $skipped] = $records->partition(fn (Installment $i) => self::canMark($i));
        $allowed->each->mark($status, auth()->user());

        if ($skipped->isNotEmpty()) {
            Notification::make()->warning()
                ->title($allowed->count().' paiement(s) pointé(s)')
                ->body($skipped->count().' virement(s) laissé(s) de côté : le producteur les pointe lui-même.')
                ->send();
        }
    }
}
