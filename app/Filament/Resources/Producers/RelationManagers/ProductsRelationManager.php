<?php

namespace App\Filament\Resources\Producers\RelationManagers;

use App\Filament\Support\Fields;
use App\Models\Product;
use App\Support\Icons;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class ProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';

    protected static ?string $title = 'Produits';

    protected static ?string $modelLabel = 'produit';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->label('Nom')->required()->maxLength(120)->columnSpanFull(),
                Toggle::make('is_amount')->label('Montant d\'engagement plutôt qu\'un produit')
                    ->helperText('Par exemple « Engagement 50 € » : le prix est le total pour la saison, quels que soient les produits livrés.')
                    ->live()->columnSpanFull(),
                Fields::money('price_cents', 'Prix')
                    ->label(fn (Get $get) => $get('is_amount') ? 'Montant pour la saison' : 'Prix par livraison'),
                // Unité : une mesure de base, et la contenance pour un contenant (« pot de 450 g »).
                Select::make('unit')->label('Unité de vente')->required()->default('panier')->live()
                    ->options(fn (?Product $record) => self::unitOptions($record?->unit))
                    ->formatStateUsing(fn (?string $state) => self::splitUnit($state)[0])
                    ->hidden(fn (Get $get) => $get('is_amount'))->dehydratedWhenHidden()
                    ->dehydrateStateUsing(fn ($state, Get $get) => match (true) {
                        (bool) $get('is_amount') => 'engagement',
                        filled($get('unit_size')) && ! in_array($state, config('amap.units_without_size'), true) => $state.' de '.trim($get('unit_size')),
                        default => $state,
                    }),
                TextInput::make('unit_size')->label('Contenance')->placeholder('450 g, 75 cl, 1 kg…')->maxLength(30)
                    ->helperText('Facultatif : « pot » et « 450 g » donnent « pot de 450 g ».')
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (TextInput $component, ?Product $record) => $component->state(self::splitUnit($record?->unit)[1]))
                    ->hidden(fn (Get $get) => $get('is_amount') || in_array($get('unit'), config('amap.units_without_size'), true)),

                Section::make('Icône dans le calendrier')
                    ->description('Choisissez le type de produit pour voir toutes ses icônes, ou tapez pour chercher. Une couleur distingue deux producteurs : une chèvre noire, une chèvre blanche…')
                    ->columns(3)->columnSpanFull()
                    ->schema([
                        Select::make('icon_color')->label('Couleur')->options(Icons::colorOptions())->allowHtml()
                            ->default('vert')->required()->live(),
                        Fields::iconCategory(default: fn () => $this->getOwnerRecord()->product_types[0] ?? null),
                        Fields::icon()->required()
                            ->helperText(fn (Get $get, ?Product $record) => self::usedColorsHint($get('icon'), $record))
                            ->rule(fn (Get $get, ?Product $record) => function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                                $taken = self::takenBy($value, $get('icon_color'), $record);
                                if ($taken) {
                                    $fail("Cette icône est déjà utilisée dans cette couleur par {$taken->producer->name} ({$taken->name}). Choisissez une autre couleur.");
                                }
                            }),
                        TextInput::make('category_label')->label('Libellé dans la légende du calendrier')
                            ->placeholder('Fromage de chèvre')->maxLength(60)->columnSpanFull(),
                        Placeholder::make('apercu')->label('Aperçu')
                            ->content(fn (Get $get) => new HtmlString(Icons::badge($get('icon'), $get('icon_color'), '3rem'))),
                    ]),

                FileUpload::make('photo')->label('Photo du produit')
                    ->helperText('Remplace l\'icône sur la fiche et l\'écran de souscription. Le calendrier garde l\'icône.')
                    ->image()->imageEditor()->disk('public')->directory('produits')->maxSize(8192)->columnSpanFull(),
                TextInput::make('sort')->label('Ordre d\'affichage')->numeric()->default(0),
                Textarea::make('description')->label('Description')->rows(2)->columnSpanFull(),
                Toggle::make('is_active')->label('Proposé actuellement')->default(true),
            ]);
    }

    /**
     * « pot de 450 g » => ['pot', '450 g'] ; une unité hors liste reste telle quelle.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function splitUnit(?string $unit): array
    {
        if ($unit && preg_match('/^(.+?) de (.+)$/u', $unit, $m) && array_key_exists($m[1], config('amap.units'))) {
            return [$m[1], $m[2]];
        }

        return [$unit, null];
    }

    /** Unités proposées, plus l'unité actuelle du produit si elle n'est pas dans la liste. */
    private static function unitOptions(?string $unit): array
    {
        $base = self::splitUnit($unit)[0];

        return config('amap.units') + ($base && $base !== 'engagement' ? [$base => $base] : []);
    }

    /** Produit d'un autre producteur qui a déjà cette icône dans cette couleur. */
    public static function takenBy(?string $icon, ?string $color, ?Product $record): ?Product
    {
        if (! $icon) {
            return null;
        }

        return Product::with('producer')->where('icon', $icon)->where('icon_color', $color)
            ->when($record?->producer_id, fn ($q, $producerId) => $q->where('producer_id', '!=', $producerId))
            ->first();
    }

    private static function usedColorsHint(?string $icon, ?Product $record): ?string
    {
        if (! $icon) {
            return 'Ou tapez pour chercher : chèvre, pain, pomme…';
        }
        $used = Product::with('producer')->where('icon', $icon)
            ->when($record?->producer_id, fn ($q, $producerId) => $q->where('producer_id', '!=', $producerId))
            ->get()->map(fn (Product $p) => Icons::colorLabel($p->icon_color).' ('.$p->producer->name.')')->unique();

        return $used->isEmpty() ? 'Icône libre.' : 'Déjà utilisée en : '.$used->join(', ').'.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('icon')->label('Icône')->grow(false)->width('7rem')
                    // L'icône du calendrier, et la photo à côté quand il y en a une.
                    ->formatStateUsing(fn (Product $p) => new HtmlString('<span style="display:inline-flex;gap:.4rem;align-items:center;white-space:nowrap">'.$p->iconBadge('2.5rem')
                        .($p->photo ? '<img src="'.e($p->photoUrl()).'" style="width:2.5rem;height:2.5rem;border-radius:9999px;object-fit:cover" alt="">' : '').'</span>'))
                    ->tooltip(fn (Product $p) => Icons::label($p->icon)),
                TextColumn::make('name')->label('Produit')->searchable()->description(fn (Product $p) => $p->description),
                TextColumn::make('price_cents')->label('Prix')->money('EUR', divideBy: 100, locale: 'fr')
                    ->description(fn (Product $p) => $p->is_amount ? 'pour la saison' : 'par '.$p->unit),
                IconColumn::make('is_active')->label('Proposé')->boolean(),
            ])
            ->headerActions([
                CreateAction::make()->label('Ajouter un produit'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('dupliquer')->label('Dupliquer')->icon('heroicon-o-document-duplicate')->color('gray')->iconButton()->tooltip('Dupliquer')
                    // La copie garde l'icône du même producteur : la règle d'unicité ne s'applique qu'entre producteurs.
                    ->action(fn (Product $record) => $record->replicate()->fill(['name' => $record->name.' (copie)'])->save()),
                DeleteAction::make()->iconButton()->tooltip('Supprimer'),
            ]);
    }
}
