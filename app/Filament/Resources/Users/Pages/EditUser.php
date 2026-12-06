<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /** Attribuer un producteur depuis la fiche du membre en fait un référent (ADM-11). */
    protected function afterSave(): void
    {
        if ($this->getRecord()->managedProducers()->exists()) {
            $this->getRecord()->grantReferentRole();
        }
    }
}
