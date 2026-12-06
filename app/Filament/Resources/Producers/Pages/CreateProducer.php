<?php

namespace App\Filament\Resources\Producers\Pages;

use App\Filament\Resources\Producers\ProducerResource;
use App\Filament\Resources\Producers\Schemas\ProducerForm;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;

/** ADM-11 : seul l'administrateur crée un producteur, en brouillon, et lui attribue un référent. */
class CreateProducer extends CreateRecord
{
    protected static string $resource = ProducerResource::class;

    protected static ?string $title = 'Ajouter un producteur';

    public function form(Schema $schema): Schema
    {
        return ProducerForm::configureCreate($schema);
    }

    protected function afterCreate(): void
    {
        $this->getRecord()->referents->each->grantReferentRole();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Producteur créé en brouillon. Son référent peut maintenant compléter la fiche, puis la publier.';
    }
}
