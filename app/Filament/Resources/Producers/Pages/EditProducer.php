<?php

namespace App\Filament\Resources\Producers\Pages;

use App\Filament\Resources\Producers\ProducerResource;
use App\Models\Producer;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditProducer extends EditRecord
{
    protected static string $resource = ProducerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('voir')->icon('heroicon-o-eye')->color('gray')
                ->label(fn () => $this->getRecord()->is_published ? 'Voir la fiche publique' : 'Aperçu')
                ->url(fn () => route('producteurs.show', $this->getRecord()))->openUrlInNewTab(),
            // La fiche reste en brouillon tant que le référent ne l'a pas terminée.
            Action::make('publier')->label('Publier')->icon('heroicon-o-globe-alt')->color('success')
                ->visible(fn () => ! $this->getRecord()->is_published)
                ->authorize(fn () => auth()->user()->can('publish', $this->getRecord()))
                ->requiresConfirmation()
                ->modalHeading('Publier la fiche ?')
                ->modalDescription('Elle sera visible par tous sur le site, dans la liste des producteurs.')
                ->action(fn () => $this->setPublished(true)),
            Action::make('depublier')->label('Retirer du site')->icon('heroicon-o-eye-slash')->color('gray')
                ->visible(fn () => $this->getRecord()->is_published)
                ->authorize(fn () => auth()->user()->can('publish', $this->getRecord()))
                ->requiresConfirmation()
                ->modalDescription('La fiche repasse en brouillon : elle n\'est plus visible sur le site.')
                ->action(fn () => $this->setPublished(false)),
            DeleteAction::make(),
        ];
    }

    private function setPublished(bool $published): void
    {
        /** @var Producer $producer */
        $producer = $this->getRecord();
        $producer->update(['is_published' => $published]);
        $this->refreshFormData(['is_published']);
        Notification::make()->success()->title($published ? 'Fiche publiée' : 'Fiche retirée du site')->send();
    }

    protected function afterSave(): void
    {
        $this->getRecord()->referents->each->grantReferentRole();
    }

    public function getContentTabLabel(): ?string
    {
        return 'Fiche';
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }
}
