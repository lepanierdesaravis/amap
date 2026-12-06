<?php

namespace App\Filament\Resources\Producers\Tables;

use App\Enums\Participation;
use App\Models\Producer;
use App\Models\User;
use App\Support\Icons;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class ProducersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                ImageColumn::make('cover_photo')->label('')->disk('public')->square()->imageSize(48),
                // Pastille du producteur dans le calendrier des adhérents.
                TextColumn::make('icon')->label('Icône')->alignCenter()
                    ->state(fn (Producer $p) => new HtmlString(Icons::badge(...$p->calendarIcon(), size: '2.25rem')))
                    ->tooltip(fn (Producer $p) => $p->icon ? 'Icône choisie sur la fiche' : 'Icône du premier produit'),
                TextColumn::make('name')->label('Ferme')->searchable()->sortable()
                    ->description(fn (Producer $p) => $p->farmer_names),
                TextColumn::make('city')->label('Commune')->sortable()->toggleable()->visibleFrom('2xl'),
                TextColumn::make('participation')->label('Participation')->badge()->visibleFrom('xl'),
                TextColumn::make('products_count')->label('Produits')->counts('products')->alignCenter()->visibleFrom('xl'),
                // En général un seul référent : l'administrateur repère d'un coup d'œil les fiches sans référent ou à plusieurs.
                TextColumn::make('referents.name')->label('Référent')->badge()->listWithLineBreaks()
                    ->color(fn (Producer $p) => $p->referents->count() > 1 ? 'warning' : 'gray')
                    ->placeholder('Aucun référent')
                    ->description(fn (Producer $p) => $p->referents->count() > 1 ? $p->referents->count().' référents' : null)
                    ->visible(fn () => auth()->user()->isAdmin()),
                TextColumn::make('is_published')->label('Fiche')->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'En ligne' : 'Brouillon')
                    ->color(fn (bool $state) => $state ? 'success' : 'warning'),
            ])
            ->filters([
                SelectFilter::make('participation')->options(Participation::class),
                TernaryFilter::make('is_published')->label('Fiche')->trueLabel('En ligne')->falseLabel('Brouillon'),
                SelectFilter::make('referents')->label('Référent')->relationship('referents', 'last_name')
                    ->getOptionLabelFromRecordUsing(fn (User $u) => $u->name)
                    ->visible(fn () => auth()->user()->isAdmin()),
                Filter::make('referents_count')->label('Sans référent ou plusieurs référents')
                    ->query(fn (Builder $q) => $q->has('referents', '!=', 1))
                    ->visible(fn () => auth()->user()->isAdmin()),
            ])
            ->recordActions([
                Action::make('voir')->label('Voir la fiche')->icon('heroicon-o-eye')->color('gray')->iconButton()->tooltip('Voir la fiche')
                    ->url(fn (Producer $p) => route('producteurs.show', $p))->openUrlInNewTab()
                    ->visible(fn (Producer $p) => $p->is_published),
                EditAction::make(),
            ])
            ->emptyStateHeading('Aucun producteur')
            ->emptyStateDescription(fn () => auth()->user()->isAdmin()
                ? 'Cliquez sur « Ajouter un producteur » : la fiche est créée en brouillon, puis vous l\'attribuez à un référent.'
                : 'Aucun producteur ne vous est encore attribué. C\'est l\'administrateur qui crée les producteurs et choisit leur référent.');
    }
}
