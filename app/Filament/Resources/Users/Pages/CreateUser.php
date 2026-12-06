<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /** Attribuer un producteur depuis la fiche du membre en fait un référent (ADM-11). */
    protected function afterCreate(): void
    {
        if ($this->getRecord()->managedProducers()->exists()) {
            $this->getRecord()->grantReferentRole();
        }
    }
}
