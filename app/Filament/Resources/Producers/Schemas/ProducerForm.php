<?php

namespace App\Filament\Resources\Producers\Schemas;

use App\Enums\Participation;
use App\Enums\Role;
use App\Models\Producer;
use App\Models\User;
use App\Support\Icons;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

/**
 * Fiche producteur. L'administrateur crée une fiche vierge et choisit le référent (ADM-11) ;
 * le référent la complète, puis la publie avec le bouton « Publier » (REF-01, REF-02).
 */
class ProducerForm
{
    /** Création par l'administrateur : le nom et le référent suffisent, la fiche reste en brouillon. */
    public static function configureCreate(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Nouveau producteur')
                ->description('La fiche est créée en brouillon, invisible sur le site. Son référent la complète, puis la publie.')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nom de la ferme')->required()->maxLength(120),
                    Select::make('participation')->label('Participation')->options(Participation::class)->default(Participation::Contract)->required(),
                    self::referents()->columnSpanFull(),
                ]),
        ]);
    }

    /** Référents du producteur, choisis par l'administrateur. En général un seul. */
    public static function referents(): Select
    {
        return Select::make('referents')->label('Référent')
            ->relationship('referents', 'last_name')
            ->getOptionLabelFromRecordUsing(fn (User $user) => "{$user->name} ({$user->email})")
            ->multiple()->searchable(['first_name', 'last_name', 'email'])->preload()
            ->helperText('En général un seul. La personne reçoit le rôle « Référent » si elle ne l\'a pas.')
            ->visible(fn () => auth()->user()->isAdmin());
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('La ferme')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('Nom de la ferme')->required()->maxLength(120)->columnSpanFull(),
                        TextInput::make('farmer_names')->label('Producteurs')->placeholder('Christophe et Nathalie Raucaz'),
                        TextInput::make('city')->label('Commune'),
                        TextInput::make('tagline')->label('En une phrase')->placeholder('Fruits, compotes et jus bio au rythme des saisons')->maxLength(140)->columnSpanFull(),
                        RichEditor::make('description')->label('Présentation')
                            ->toolbarButtons([['bold', 'italic', 'link'], ['h2', 'h3'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                            ->columnSpanFull(),
                    ]),

                Section::make('Publication')
                    ->description(fn (?Producer $record) => $record?->is_published
                        ? 'En ligne : la fiche est visible sur le site.'
                        : 'Brouillon : la fiche n\'est pas visible sur le site. Cliquez sur « Publier » quand elle est prête.')
                    ->columnSpan(1)
                    ->schema([
                        self::referents(),
                        Select::make('participation')->label('Participation')->options(Participation::class)->default(Participation::Contract)->required(),
                        CheckboxList::make('product_types')->label('Types de produits')->options(config('amap.product_types'))->columns(2),
                        CheckboxList::make('labels')->label('Labels')->options(config('amap.labels')),
                    ]),

                Section::make('Icône dans le calendrier')
                    ->description('Une pastille par producteur dans le calendrier des adhérents ; le détail des produits s\'affiche au survol. Sans choix, c\'est l\'icône du premier produit.')
                    ->columnSpan(2)
                    ->columns(3)
                    ->schema([
                        Select::make('icon_color')->label('Couleur')->options(Icons::colorOptions())->allowHtml()->placeholder('Par défaut')->live(),
                        Select::make('icon')->label('Icône')->searchable()->allowHtml()->placeholder('Celle du premier produit')->live()
                            ->options(Icons::groupedOptions())
                            ->extraAttributes(fn (Get $get) => ['style' => Icons::cssVariables($get('icon_color'))]),
                        Placeholder::make('apercu_icone')->label('Aperçu')
                            ->content(fn (Get $get, ?Producer $record) => new HtmlString(Icons::badge(
                                ...($get('icon') ? [$get('icon'), $get('icon_color')] : ($record?->calendarIcon() ?? [null, null])), size: '2.5rem'))),
                    ]),

                Section::make('Photos et documents')
                    ->columnSpan(2)
                    ->schema([
                        FileUpload::make('cover_photo')->label('Photo principale')
                            ->helperText('Elle illustre la fiche et la liste des producteurs.')
                            ->image()->imageEditor()->disk('public')->directory('producteurs')->maxSize(8192),
                        FileUpload::make('photos')->label('Autres photos')
                            ->image()->multiple()->reorderable()->disk('public')->directory('producteurs')->maxSize(8192)->panelLayout('grid'),
                        FileUpload::make('documents')->label('Documents (PDF : gamme, tarifs, conseils…)')
                            ->acceptedFileTypes(['application/pdf'])->multiple()->disk('public')->directory('producteurs/documents')
                            ->preserveFilenames()->openable()->maxSize(10240),
                    ]),

                Section::make('Contact')
                    ->columnSpan(1)
                    ->schema([
                        TextInput::make('address')->label('Adresse'),
                        TextInput::make('phone')->label('Téléphone')->tel(),
                        TextInput::make('email')->label('E-mail')->email(),
                        TextInput::make('website')->label('Site internet')->url()->placeholder('https://'),
                        TextInput::make('social_links.facebook')->label('Facebook')->url(),
                        TextInput::make('social_links.instagram')->label('Instagram')->url(),
                    ]),

                Section::make('Paiements des contrats')
                    ->description("L'AMAP n'encaisse rien : les chèques et virements vont directement au producteur.")
                    ->columnSpan(2)
                    ->columns(3)
                    ->collapsed()
                    ->schema([
                        TextInput::make('cheque_payee')->label('Ordre des chèques'),
                        TextInput::make('iban')->label('IBAN (virements)'),
                        TextInput::make('siret')->label('SIRET'),
                    ]),

                Section::make('Espace producteur')
                    ->columnSpan(1)
                    ->collapsed()
                    ->schema([
                        Select::make('user_id')->label('Compte du producteur')
                            ->helperText('Pour consulter ses récapitulatifs et pointer ses paiements.')
                            ->relationship('account', 'email', fn ($query) => $query->role(Role::Producer->value))
                            ->getOptionLabelFromRecordUsing(fn (User $user) => "{$user->name} ({$user->email})")
                            ->searchable()->preload(),
                    ]),
            ]);
    }
}
