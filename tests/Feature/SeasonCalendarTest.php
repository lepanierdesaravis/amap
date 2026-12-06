<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Contract;
use App\Models\Delivery;
use App\Models\Distribution;
use App\Models\Producer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAmap;
use Tests\TestCase;

/** ADH-24, ADH-25 : une pastille par producteur dans le calendrier, le détail dans l'infobulle et dans la liste. */
class SeasonCalendarTest extends TestCase
{
    use BuildsAmap, RefreshDatabase;

    private function deliver(User $member, Distribution $distribution, Producer $producer, string $label, string $icon): void
    {
        Delivery::create([
            'user_id' => $member->id, 'distribution_id' => $distribution->id, 'producer_id' => $producer->id,
            'source_type' => 'contract_line', 'source_id' => 1,
            'label' => $label, 'icon' => $icon, 'icon_color' => 'vert', 'quantity' => 1,
        ]);
    }

    #[Test]
    public function les_articles_d_une_date_sont_regroupes_par_producteur(): void
    {
        $this->setUpRoles();
        $member = $this->member();
        $maraicher = $this->producer(attributes: ['name' => 'Le Jardin', 'icon' => 'carotte', 'icon_color' => 'orange']);
        $fromager = $this->producer(attributes: ['name' => 'La Fromagerie']);
        $this->product($fromager);
        $distribution = $this->distributions($maraicher, 1, 'next saturday')->first();

        $this->deliver($member, $distribution, $maraicher, 'Panier', 'carotte');
        $this->deliver($member, $distribution, $maraicher, 'Œufs', 'oeufs');
        $this->deliver($member, $distribution, $fromager, 'Tomme', 'fromage');

        $html = $this->actingAs($member)->get('/mon-espace/calendrier')->assertOk()
            ->assertSee('href="#distribution-'.$distribution->id.'"', false)
            ->assertSee('id="distribution-'.$distribution->id.'"', false)
            ->assertSee('Le Jardin (2 articles), La Fromagerie (1 article)')
            ->getContent();

        // Une pastille par producteur, avec le nombre d'articles quand il y en a plusieurs.
        $this->assertSame(['carotte', 'orange'], $maraicher->fresh()->calendarIcon());
        $this->assertSame(['carotte', 'vert'], $fromager->fresh()->calendarIcon());
        $this->assertStringContainsString('1 × Œufs', $html);
    }

    #[Test]
    public function un_engagement_en_montant_montre_les_commandes_a_passer(): void
    {
        $this->setUpRoles();
        $member = $this->member();
        $boulangerie = $this->producer(attributes: ['name' => 'La Boulangerie']);
        $engagement = $boulangerie->products()->create(['name' => 'Engagement de 50 €', 'unit' => 'engagement', 'price_cents' => 5000, 'is_amount' => true, 'icon' => 'pieces', 'icon_color' => 'miel', 'sort' => 0]);
        $boulangerie->products()->create(['name' => 'Meule', 'unit' => 'kg', 'price_cents' => 615, 'icon' => 'pain', 'icon_color' => 'miel', 'sort' => 1]);
        [$commandee, $a_commander] = $this->distributions($boulangerie, 2)->all();
        $offer = $this->contractOffer($boulangerie, ['frequencies' => [], 'starts_on' => now(), 'ends_on' => now()->addYear()]);

        $contract = Contract::create(['user_id' => $member->id, 'contract_offer_id' => $offer->id, 'installments' => 1, 'payment_method' => PaymentMethod::Cheque, 'total_cents' => 5000, 'validated_at' => now()]);
        $contract->lines()->create(['product_id' => $engagement->id, 'quantity' => 1, 'frequency' => 'dates-choisies', 'distribution_ids' => [], 'unit_price_cents' => 5000, 'is_amount' => true]);
        $this->deliver($member, $commandee, $boulangerie, 'Meule', 'pain');

        // La pastille du producteur est celle du pain, pas celle des pièces de l'engagement.
        $this->assertSame(['pain', 'miel'], $boulangerie->fresh()->calendarIcon());

        $this->actingAs($member)->get('/mon-espace/calendrier')->assertOk()
            ->assertSee('1 × Meule')
            ->assertSeeInOrder(['id="distribution-'.$a_commander->id.'"', 'À commander dans les commandes groupées'], false);
    }

    #[Test]
    public function adherer_devient_commander_une_fois_connecte(): void
    {
        $this->setUpRoles();
        $this->get('/producteurs')->assertSee('Adhérer')->assertDontSee('>Commander<', false);
        $this->actingAs($this->member())->get('/producteurs')->assertSee('Commander')->assertDontSee('>Adhérer<', false);
    }
}
