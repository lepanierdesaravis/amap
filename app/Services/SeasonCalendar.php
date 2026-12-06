<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\Distribution;
use App\Models\Producer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Calendrier mois par mois, avec les icônes de ce que l'adhérent récupère à chaque distribution.
 * Utilisé par l'écran de souscription et par « Mon calendrier ».
 */
class SeasonCalendar
{
    /**
     * Une entrée par produit livré : icône, libellé, producteur.
     * `current` distingue le contrat en cours de souscription (icône plus grande),
     * `pending` une commande liée à un engagement que l'adhérent n'a pas encore passée.
     *
     * @return array{icon: ?string, color: ?string, label: string, producer: string, producer_icon: ?string, producer_color: ?string, current: bool, pending: bool}
     */
    public static function entry(?string $icon, ?string $color, string $label, Producer $producer, bool $current = false, bool $pending = false): array
    {
        [$producerIcon, $producerColor] = $producer->calendarIcon();

        return [
            'icon' => $icon, 'color' => $color, 'label' => $label, 'producer' => $producer->name,
            'producer_icon' => $producerIcon, 'producer_color' => $producerColor, 'current' => $current, 'pending' => $pending,
        ];
    }

    /**
     * Engagement en montant (ADH-26) : à chaque distribution à venir du producteur, une pastille
     * « à commander » tant que l'adhérent n'a rien commandé chez lui pour cette date.
     *
     * @param  array<int, list<array>>  $entries
     * @param  iterable<int>  $distributionIds
     * @return array<int, list<array>>
     */
    public static function addPending(array $entries, Producer $producer, iterable $distributionIds, bool $current = false): array
    {
        [$icon, $color] = $producer->calendarIcon();
        foreach ($distributionIds as $id) {
            if (! collect($entries[$id] ?? [])->contains('producer', $producer->name)) {
                $entries[$id][] = self::entry($icon, $color, 'À commander (commande groupée)', $producer, $current, pending: true);
            }
        }

        return $entries;
    }

    /**
     * Ajoute les commandes à passer pour les engagements en montant de l'adhérent
     * (montant sans dates de livraison : ses livraisons viennent des commandes groupées liées).
     *
     * @param  array<int, list<array>>  $entries
     * @return array<int, list<array>>
     */
    public static function withCommitments(array $entries, User $user, ?int $exceptOfferId = null): array
    {
        $contracts = $user->contracts()->with(['offer.producer.products', 'lines'])
            ->when($exceptOfferId, fn ($q) => $q->where('contract_offer_id', '!=', $exceptOfferId))
            ->get()
            ->filter(fn ($c) => $c->offer->ends_on->gte(today())
                && $c->lines->contains(fn ($l) => $l->is_amount && empty($l->distribution_ids)));

        foreach ($contracts as $contract) {
            $ids = $contract->offer->distributions()->filter(fn (Distribution $d) => $d->date->gte(today()))->pluck('id');
            $entries = self::addPending($entries, $contract->offer->producer, $ids);
        }

        return $entries;
    }

    /**
     * Entrées d'une date regroupées par producteur : une seule pastille par producteur dans
     * le calendrier, le détail des articles dans l'infobulle. Le contrat en cours passe en premier.
     *
     * @param  list<array>  $entries
     * @return list<array{producer: string, icon: ?string, color: ?string, current: bool, pending: bool, items: list<array>}>
     */
    public static function byProducer(array $entries): array
    {
        return collect($entries)->groupBy('producer')
            ->map(fn (Collection $items, string $producer) => [
                'producer' => $producer,
                'icon' => $items->first()['producer_icon'],
                'color' => $items->first()['producer_color'],
                'current' => $items->contains('current', true),
                'pending' => $items->every(fn ($e) => $e['pending'] ?? false),
                'items' => $items->sortByDesc('current')->values()->all(),
            ])
            ->sortByDesc('current')->values()->all();
    }

    /**
     * @param  Collection<int, Delivery>  $deliveries  avec la relation producer.products
     * @return array<int, list<array>> identifiant de distribution => entrées
     */
    public static function entriesFromDeliveries(Collection $deliveries, bool $current = false): array
    {
        return $deliveries->groupBy('distribution_id')
            ->map(fn (Collection $items) => $items->map(fn (Delivery $d) => self::entry(
                $d->icon, $d->icon_color, $d->quantity.' × '.$d->label, $d->producer, $current,
            ))->values()->all())
            ->all();
    }

    /**
     * @param  Collection<int, Distribution>  $distributions
     * @param  array<int, list<array>>  $entries
     * @return list<array{label: string, cells: list<?array>}>
     */
    public function months(Carbon $from, Carbon $to, Collection $distributions, array $entries): array
    {
        $byDate = $distributions->keyBy(fn (Distribution $d) => $d->date->toDateString());

        $months = [];
        for ($month = $from->copy()->startOfMonth(); $month->lte($to); $month->addMonth()) {
            $cells = array_fill(0, $month->dayOfWeekIso - 1, null);
            for ($day = $month->copy(); $day->month === $month->month; $day->addDay()) {
                $distribution = $byDate->get($day->toDateString());
                $cells[] = [
                    'day' => $day->day,
                    'date' => ucfirst($day->translatedFormat('l j F')),
                    'column' => $day->dayOfWeekIso - 1,
                    'past' => $day->lt(today()),
                    'distribution' => $distribution?->id,
                    'entries' => $distribution ? ($entries[$distribution->id] ?? []) : [],
                    'producers' => $distribution ? self::byProducer($entries[$distribution->id] ?? []) : [],
                ];
            }
            $months[] = ['label' => ucfirst($month->translatedFormat('F Y')), 'cells' => $cells];
        }

        return $months;
    }

    /**
     * Légende : une ligne par producteur, avec son icône du calendrier.
     *
     * @param  array<int, list<array>>  $entries
     * @return list<array{producer: string, icon: ?string, color: ?string, current: bool}>
     */
    public function legend(array $entries): array
    {
        return collect($entries)->flatten(1)
            ->sortByDesc('current')
            ->unique('producer')
            ->map(fn ($e) => ['producer' => $e['producer'], 'icon' => $e['producer_icon'], 'color' => $e['producer_color'], 'current' => $e['current']])
            ->values()->all();
    }
}
