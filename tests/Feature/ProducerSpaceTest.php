<?php

namespace Tests\Feature;

use App\Enums\InstallmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Filament\Resources\Installments\Pages\ListInstallments;
use App\Filament\Widgets\ProducerDistributions;
use App\Models\Producer;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAmap;
use Tests\TestCase;

/** L'espace producteur est dans la gestion : tableau de bord et pointage communs avec le référent. */
class ProducerSpaceTest extends TestCase
{
    use BuildsAmap, RefreshDatabase;

    private User $referent;

    private User $farmer;

    private Producer $producer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRoles();
        $this->referent = $this->userWithRole(Role::Referent);
        $this->farmer = $this->userWithRole(Role::Producer);
        $this->producer = $this->producer($this->referent, ['user_id' => $this->farmer->id]);
    }

    private function named(string $first, string $last): User
    {
        return tap($this->member(), fn (User $u) => $u->update(['first_name' => $first, 'last_name' => $last]));
    }

    #[Test]
    public function le_producteur_arrive_sur_son_espace_dans_la_gestion(): void
    {
        $this->post('/connexion', ['email' => $this->farmer->email, 'password' => 'password'])->assertRedirect('/espace-producteur');
        $this->get('/espace-producteur')->assertRedirect('/gestion');
        $this->get('/gestion')->assertOk()->assertSee($this->producer->name)->assertSee('Espace producteur')->assertSee('Pointage des paiements');
        $this->distributions($this->producer, 2);
        Livewire::test(ProducerDistributions::class)->assertSee('Mes prochaines distributions')->assertSee('Récapitulatif PDF')->assertDontSee('émargement');
        $this->post('/deconnexion');

        $this->post('/connexion', ['email' => $this->member()->email, 'password' => 'password'])->assertRedirect('/mon-espace');
        // Le producteur garde son espace adhérent pour commander, en second plan.
        $this->actingAs($this->farmer)->get('/mon-espace')->assertOk()->assertSee("Revenir à l'espace producteur", false);
    }

    #[Test]
    public function le_producteur_ne_voit_dans_la_gestion_que_son_espace(): void
    {
        foreach (['/producteurs', '/offres-de-contrat', '/commandes-groupees', '/distributions', '/adherents', '/pages'] as $url) {
            $this->actingAs($this->farmer)->get('/gestion'.$url)->assertForbidden();
        }
        $this->actingAs($this->member())->get('/gestion')->assertForbidden();
    }

    #[Test]
    public function producteur_et_referent_partagent_le_meme_pointage_et_ses_filtres(): void
    {
        $claire = $this->installment($this->producer, $this->named('Claire', 'Martin'), PaymentMethod::Cheque);
        $paul = $this->installment($this->producer, $this->named('Paul', 'Durand'), PaymentMethod::Transfer);
        $elsewhere = $this->installment($this->producer($this->userWithRole(Role::Referent)), $this->member());

        foreach ([$this->farmer, $this->referent] as $user) {
            $this->actingAs($user);
            Livewire::test(ListInstallments::class)
                ->assertCanSeeTableRecords([$claire, $paul])->assertCanNotSeeTableRecords([$elsewhere])
                ->searchTable('Martin')->assertCanSeeTableRecords([$claire])->assertCanNotSeeTableRecords([$paul])
                ->searchTable(null)->filterTable('payment_method', PaymentMethod::Transfer->value)
                ->assertCanSeeTableRecords([$paul])->assertCanNotSeeTableRecords([$claire]);
        }

        // Un autre producteur ne voit rien de ces paiements.
        $other = $this->userWithRole(Role::Producer);
        $this->producer(attributes: ['user_id' => $other->id]);
        $this->actingAs($other);
        Livewire::test(ListInstallments::class)->assertCanNotSeeTableRecords([$claire, $paul, $elsewhere]);
    }

    #[Test]
    public function le_producteur_pointe_tout_et_le_referent_seulement_les_cheques(): void
    {
        $cheque = $this->installment($this->producer, $this->member(), PaymentMethod::Cheque);
        $transfer = $this->installment($this->producer, $this->member(), PaymentMethod::Transfer);

        $this->actingAs($this->referent);
        Livewire::test(ListInstallments::class)
            ->assertActionVisible(TestAction::make('encaisse')->table($cheque))
            ->assertActionHidden(TestAction::make('encaisse')->table($transfer))
            ->assertActionHidden(TestAction::make('recu')->table($transfer));

        $this->actingAs($this->farmer);
        Livewire::test(ListInstallments::class)
            ->callAction(TestAction::make('encaisse')->table($transfer))
            ->callAction(TestAction::make('recu')->table($cheque), data: ['cheque_number' => '1234567']);

        $this->assertSame(InstallmentStatus::Cashed, $transfer->fresh()->status);
        $this->assertSame(InstallmentStatus::Received, $cheque->fresh()->status);
        $this->assertSame('1234567', $cheque->fresh()->cheque_number);
        $this->assertSame($this->farmer->id, $cheque->fresh()->marked_by);
    }

    #[Test]
    public function les_droits_de_pointage_suivent_le_producteur(): void
    {
        $transfer = $this->installment($this->producer, $this->member(), PaymentMethod::Transfer);
        $otherReferent = $this->userWithRole(Role::Referent);

        $this->assertTrue($this->farmer->can('update', $transfer));
        $this->assertTrue($this->referent->can('view', $transfer));
        $this->assertFalse($this->referent->can('update', $transfer));
        $this->assertFalse($otherReferent->can('view', $transfer));
        $this->assertFalse($otherReferent->can('update', $transfer));
    }

    #[Test]
    public function la_connexion_de_demonstration_suit_le_parametre_et_jamais_en_production(): void
    {
        $corti = User::factory()->create(['email' => 'corti@exemple.fr']);
        $corti->assignRole(Role::Producer->value);
        $this->producer->update(['user_id' => $corti->id]);

        config(['amap.demo_logins' => false]);
        $this->get('/demo/connexion/corti@exemple.fr')->assertNotFound();

        config(['amap.demo_logins' => true]);
        $this->get('/connexion')->assertSee('comptes de démonstration');
        $this->get('/demo/connexion/corti@exemple.fr')->assertRedirect('/espace-producteur');
        $this->assertAuthenticatedAs($corti);
        $this->post('/deconnexion');

        $this->app['env'] = 'production';
        $this->get('/demo/connexion/corti@exemple.fr')->assertNotFound();
    }
}
