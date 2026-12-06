<?php

namespace App\Filament\Resources\Installments\Pages;

use App\Filament\Resources\Installments\InstallmentResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

class ListInstallments extends ListRecords
{
    protected static string $resource = InstallmentResource::class;

    protected static ?string $title = 'Pointage des paiements';

    // Toute la largeur : les boutons de pointage restent visibles sur un portable.
    protected Width|string|null $maxContentWidth = Width::Full;
}
