<?php

namespace Tests\Feature;

use App\Enums\Participation;
use App\Enums\Role;
use App\Filament\Resources\Producers\Pages\CreateProducer;
use App\Filament\Resources\Producers\Pages\EditProducer;
use App\Filament\Resources\Producers\Pages\ListProducers;
use App\Filament\Resources\Producers\RelationManagers\ProductsRelationManager;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Producer;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAmap;
use Tests\TestCase;

/** ADM-11, ROL-10, ROL-17 : l'administrateur crée les producteurs et les attribue ; seuls leurs référents les gèrent. */
class ProducerManagementTest extends TestCase
{
    use BuildsAmap, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRoles();
        $this->admin = $this->userWithRole(Role::Admin);
    }

    #[Test]
    public function seul_l_administrateur_cree_un_producteur_en_brouillon(): void
    {
        $referent = $this->userWithRole(Role::Referent);
        $this->assertFalse($referent->can('create', Producer::class));
        $this->actingAs($referent)->get('/gestion/producteurs/ajouter')->assertForbidden();

        $future = $this->member();
        $this->actingAs($this->admin);
        Livewire::test(CreateProducer::class)
            ->fillForm(['name' => 'La Ferme des Tests', 'participation' => Participation::Contract->value, 'referents' => [$future->id]])
            ->call('create')->assertHasNoFormErrors();

        $producer = Producer::firstWhere('name', 'La Ferme des Tests');
        $this->assertFalse($producer->is_published);
        $this->assertTrue($producer->isManagedBy($future));
        $this->assertTrue($future->fresh()->isReferent());
        auth()->logout();
        $this->get('/producteurs/'.$producer->slug)->assertNotFound();
    }

    #[Test]
    public function seuls_les_referents_attribues_gerent_le_producteur(): void
    {
        [$first, $second, $other] = [$this->userWithRole(Role::Referent), $this->userWithRole(Role::Referent), $this->userWithRole(Role::Referent)];
        $producer = $this->producer($first, ['name' => 'Ferme Partagee']);
        $producer->referents()->attach($second);

        foreach ([$first, $second] as $referent) {
            $this->assertTrue($referent->can('update', $producer));
            $this->actingAs($referent)->get("/gestion/producteurs/{$producer->slug}/modifier")->assertOk();
        }
        $this->assertFalse($other->can('update', $producer));
        $this->actingAs($other)->get("/gestion/producteurs/{$producer->slug}/modifier")->assertNotFound();
        $this->actingAs($other)->get('/gestion/producteurs')->assertOk()->assertDontSee('Ferme Partagee');

        // Le référent ne supprime pas, et le producteur lui-même ne modifie pas sa fiche (ROL-10).
        $this->assertFalse($first->can('delete', $producer));
        $farmer = $this->userWithRole(Role::Producer);
        $producer->update(['user_id' => $farmer->id]);
        $this->assertFalse($farmer->can('update', $producer));

        // L'administrateur voit les deux référents dans la liste.
        $this->actingAs($this->admin);
        Livewire::test(ListProducers::class)->assertCanSeeTableRecords([$producer])->assertSee('2 référents');
    }

    #[Test]
    public function le_referent_publie_la_fiche_quand_elle_est_prete(): void
    {
        $referent = $this->userWithRole(Role::Referent);
        $producer = $this->producer($referent, ['is_published' => false]);
        $this->get('/producteurs/'.$producer->slug)->assertNotFound();

        $this->actingAs($referent);
        Livewire::test(EditProducer::class, ['record' => $producer->slug])
            ->assertActionHidden(TestAction::make('depublier'))
            ->callAction(TestAction::make('publier'));

        $this->assertTrue($producer->fresh()->is_published);
        $this->get('/producteurs/'.$producer->slug)->assertOk();
    }

    #[Test]
    public function l_administrateur_attribue_un_producteur_depuis_la_fiche_du_membre(): void
    {
        $producer = $this->producer();
        $member = $this->member();

        $this->actingAs($this->admin);
        Livewire::test(EditUser::class, ['record' => $member->id])
            ->fillForm(['managedProducers' => [$producer->id]])
            ->call('save')->assertHasNoFormErrors();

        $this->assertTrue($producer->isManagedBy($member));
        $this->assertTrue($member->fresh()->isReferent());
    }

    #[Test]
    public function l_unite_de_vente_separe_la_mesure_et_la_contenance(): void
    {
        $this->assertSame(['pot', '450 g'], ProductsRelationManager::splitUnit('pot de 450 g'));
        $this->assertSame(['kg', null], ProductsRelationManager::splitUnit('kg'));
        // Unité hors liste : gardée telle quelle.
        $this->assertSame(['les 24', null], ProductsRelationManager::splitUnit('les 24'));
    }
}
