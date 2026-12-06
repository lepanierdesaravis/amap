<x-layouts.app title="Mon calendrier">
    <x-member-nav />
    <div class="mx-auto max-w-6xl px-4 py-8">
        <h1 class="text-3xl font-extrabold">Mon calendrier</h1>
        <p class="mt-1 text-doux">Ce que je récupère à chaque distribution.</p>

        <section class="card mt-6 max-w-md" aria-labelledby="titre-vue-ensemble" x-data>
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="titre-vue-ensemble" class="text-xl font-bold">Vue d'ensemble</h2>
                    <p class="mt-1 text-sm text-doux">Touchez une date pour voir son détail plus bas.</p>
                </div>
                <button type="button" x-on:click="$refs.saison.showModal()" class="shrink-0 rounded-full px-3 py-1.5 text-sm font-semibold text-vert ring-1 ring-vert hover:bg-vert-clair">⤢ Agrandir</button>
            </div>
            <x-calendrier-saison :months="$months" :legend="$legend" paged linked class="mt-3" />

            <dialog x-ref="saison" x-on:click="if ($event.target === $el || $event.target.closest('a[href^=\'#distribution-\']')) $el.close()" aria-labelledby="titre-saison"
                    class="m-auto w-[min(72rem,calc(100vw-2rem))] max-h-[calc(100vh-2rem)] rounded-2xl bg-white p-0 shadow-2xl backdrop:bg-brun/60">
                <div class="sticky top-0 z-40 flex items-center justify-between gap-3 border-b border-sauge/40 bg-white px-6 py-4">
                    <h2 id="titre-saison" class="text-xl font-bold">Toute la saison</h2>
                    <button type="button" x-on:click="$refs.saison.close()" class="grid size-9 place-items-center rounded-full text-xl hover:bg-creme" aria-label="Fermer">✕</button>
                </div>
                <x-calendrier-saison :months="$months" :legend="$legend" linked class="px-6 pt-4 pb-6" />
            </dialog>
        </section>

        {{-- Les distributions passées sont masquées par défaut. --}}
        @php($pastCount = $distributions->filter(fn ($d) => $d->date->isPast() && ! $d->date->isToday())->count())
        <div x-data="{ showPast: false }">
        <div class="mt-10 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-xl font-bold">Date par date</h2>
            @if ($pastCount)
                <button type="button" x-on:click="showPast = ! showPast" class="text-sm font-bold text-vert"
                        x-text="showPast ? 'Masquer les distributions passées' : 'Afficher les distributions passées ({{ $pastCount }})'">Afficher les distributions passées ({{ $pastCount }})</button>
            @endif
        </div>
        <ol class="mt-4 space-y-3">
            @foreach ($distributions as $d)
                @php($groups = \App\Services\SeasonCalendar::byProducer($entries[$d->id] ?? []))
                @php($past = $d->date->isPast() && ! $d->date->isToday())
                <li id="distribution-{{ $d->id }}" @if ($past) x-show="showPast" x-cloak @endif @class(['card flex scroll-mt-24 gap-4 target:ring-4 target:ring-miel', 'opacity-50' => $past, 'ring-2 ring-vert' => $groups && ! $past])>
                    <div @class(['w-16 shrink-0 self-start rounded-xl text-center', 'bg-vert text-white' => $groups, 'bg-creme text-doux' => ! $groups])>
                        <p class="pt-1 text-xs uppercase">{{ $d->date->translatedFormat('D') }}</p>
                        <p class="text-3xl leading-none font-extrabold">{{ $d->date->day }}</p>
                        <p class="pb-1 text-xs">{{ $d->date->translatedFormat('M') }}</p>
                    </div>
                    <div class="min-w-0 flex-1">
                        @if (! $groups)
                            <p class="pt-3 text-doux">Pas de panier pour moi.</p>
                        @else
                            {{-- Un bloc par producteur : ce que je récupère auprès de chacun. --}}
                            <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($groups as $g)
                                    <li @class(['rounded-xl px-3 py-2', 'bg-vert-clair' => ! $g['pending'], 'border border-dashed border-miel bg-white' => $g['pending']])>
                                        <p class="flex items-center gap-2 font-bold">
                                            <x-icone :icon="$g['icon']" :color="$g['color']" size="1.6rem" :class="$g['pending'] ? 'opacity-50' : ''" />
                                            {{ $g['producer'] }}
                                        </p>
                                        @if ($g['pending'])
                                            @php($purchase = $openPurchases->get($d->id.'|'.$g['producer']))
                                            <p class="mt-1 ml-8 text-sm text-doux">
                                                À commander dans les commandes groupées.
                                                @if ($purchase)
                                                    <a href="{{ route('espace.commandes-groupees.show', $purchase) }}" class="font-bold text-vert">Commander →</a>
                                                @endif
                                            </p>
                                        @else
                                            <ul class="mt-1 ml-8 space-y-0.5 text-sm">
                                                @foreach ($g['items'] as $e)
                                                    <li class="flex items-center gap-1.5"><x-icone :icon="$e['icon']" :color="$e['color']" size="1.1rem" /> {{ $e['label'] }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        <p class="mt-2 text-xs text-doux">{{ $d->timeRange() }} · {{ $d->place }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
        </div>
    </div>
</x-layouts.app>
