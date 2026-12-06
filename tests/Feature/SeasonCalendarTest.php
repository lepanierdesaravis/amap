<?php

namespace Tests\Feature;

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
}
