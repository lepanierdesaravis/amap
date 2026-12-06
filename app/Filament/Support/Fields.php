<?php

namespace App\Filament\Support;

use App\Models\Distribution;
use App\Models\Producer;
use App\Support\Icons;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;

/** Champs réutilisés dans plusieurs formulaires du back-office. */
final class Fields
{
    /** Montant saisi en euros, stocké en centimes. */
    public static function money(string $name, string $label = 'Prix'): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->suffix('€')
            ->inputMode('decimal')
            ->required()
            ->formatStateUsing(fn ($state) => $state === null ? null : number_format($state / 100, 2, ',', ''))
            ->dehydrateStateUsing(fn ($state) => (int) round((float) str_replace([',', ' '], ['.', ''], (string) $state) * 100))
            ->rule('regex:/^\d+([.,]\d{1,2})?$/')
            ->validationMessages(['regex' => 'Indiquez un montant, par exemple 12,50.']);
    }

    /**
     * Type de produit pour filtrer les icônes : on choisit « Pain », la liste montre toutes les icônes
     * de pain. Champ de formulaire seulement, non enregistré.
     *
     * @param  Closure(Get): ?string  $default  type proposé quand aucune icône n'est encore choisie
     */
    public static function iconCategory(string $iconField = 'icon', ?Closure $default = null): Select
    {
        return Select::make('icon_category')->label('Type de produit')
            ->options(config('icones.categories'))
            ->placeholder('Tous les types')
            ->dehydrated(false)->live()
            ->afterStateHydrated(fn (Select $component, Get $get) => $component->state(
                Icons::category($get($iconField)) ?? ($default ? $default($get) : null)
            ))
            ->afterStateUpdated(fn (Set $set, Get $get, ?string $state) => $state && Icons::category($get($iconField)) !== $state
                ? $set($iconField, null) : null);
    }

    /** Icône de la banque : toutes celles du type choisi, et la recherche dans toute la banque. */
    public static function icon(string $name = 'icon', string $colorField = 'icon_color'): Select
    {
        return Select::make($name)->label('Icône')
            ->allowHtml()->searchable()->live()
            ->options(fn (Get $get) => Icons::optionsFor($get('icon_category')))
            ->optionsLimit(200)
            ->getSearchResultsUsing(fn (string $search) => Icons::search($search))
            ->getOptionLabelUsing(fn (?string $value) => $value ? Icons::option($value) : null)
            ->extraAttributes(fn (Get $get) => ['style' => Icons::cssVariables($get($colorField))]);
    }

    /** Liste des producteurs : tous pour l'administrateur, les siens pour un référent. */
    public static function producer(): Select
    {
        return Select::make('producer_id')
            ->label('Producteur')
            ->relationship('producer', 'name', fn (Builder $query) => self::scopeProducers($query))
            ->searchable()
            ->preload()
            ->required();
    }

    public static function distribution(string $name = 'distribution_id', string $label = 'Distribution'): Select
    {
        return Select::make($name)
            ->label($label)
            ->options(fn () => Distribution::upcoming()->get()->mapWithKeys(fn (Distribution $d) => [$d->id => $d->label()]))
            ->searchable()
            ->required();
    }

    /** Commandes groupées : toutes pour l'administrateur, celles du référent sinon. */
    public static function scopeToReferent(Builder $query, string $column = 'referent_id'): Builder
    {
        $user = auth()->user();

        return $user?->isAdmin() ? $query : $query->where($column, $user?->id);
    }

    /**
     * Producteurs : tous pour l'administrateur, ceux qui lui sont attribués pour un référent (ROL-17).
     *
     * @param  Builder<Producer>  $query
     */
    public static function scopeProducers(Builder $query): Builder
    {
        $user = auth()->user();

        return $user?->isAdmin() ? $query : $query->managedBy($user);
    }
}
