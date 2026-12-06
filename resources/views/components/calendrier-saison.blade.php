{{--
    Calendrier mois par mois, avec une pastille par producteur à chaque distribution.
    Les jours de distribution ont des colonnes larges, les autres jours sont réduits.
    Survoler (ou toucher) une date montre le détail, regroupé par producteur, dans une infobulle
    placée par-dessus la page : elle n'est pas coupée par le cadre du calendrier.
    Les pastilles « current » (contrat en cours de souscription) sont plus grandes que les autres.
    Avec « paged », un seul mois s'affiche (d'abord le premier avec une livraison), avec des flèches.
    Avec « linked », une date renvoie à son détail dans la page (#distribution-{id}).
--}}
@props(['months', 'legend' => [], 'compact' => false, 'paged' => false, 'linked' => false])
@php
    $start = (int) collect($months)->search(fn ($m) => collect($m['cells'])->contains(fn ($c) => ! empty($c['entries'])));
    $wide = collect($months)->flatMap(fn ($m) => $m['cells'])->filter(fn ($c) => $c && $c['distribution'])->pluck('column')->unique();
    $columns = collect(range(0, 6))->map(fn ($c) => $wide->contains($c) ? 'minmax(0,4fr)' : 'minmax(0,1fr)')->implode(' ');
@endphp
<div {{ $attributes }}
     x-data="{
        month: {{ $start }}, last: {{ count($months) - 1 }}, tip: false, timer: null,
        show(cell) {
            clearTimeout(this.timer);
            this.$refs.tip.innerHTML = cell.querySelector('[data-detail]').innerHTML;
            this.tip = true;
            this.$nextTick(() => this.place(cell));
        },
        hide() { this.timer = setTimeout(() => this.tip = false, 150) },
        place(cell) {
            const r = cell.getBoundingClientRect(), tip = this.$refs.tip, m = 8;
            const w = tip.offsetWidth, h = tip.offsetHeight;
            let top = r.bottom + 6;
            if (top + h > innerHeight - m && r.top - h - 6 > m) top = r.top - h - 6;
            tip.style.top = Math.max(m, Math.min(top, innerHeight - h - m)) + 'px';
            tip.style.left = Math.max(m, Math.min(r.left + r.width / 2 - w / 2, innerWidth - w - m)) + 'px';
        },
     }"
     x-on:scroll.window.capture="if (! $refs.tip.contains($event.target)) tip = false"
     x-on:keydown.escape.window="tip = false">
    <div @class(['grid gap-x-6 gap-y-5', 'sm:grid-cols-2 xl:grid-cols-3' => ! $compact && ! $paged])>
        @foreach ($months as $i => $month)
            <div @if ($paged) x-show="month === {{ $i }}" @if ($i !== $start) x-cloak @endif @endif>
                @if ($paged)
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <button type="button" x-on:click="month--" x-bind:disabled="month === 0" aria-label="Mois précédent"
                                class="grid size-9 place-items-center rounded-full text-lg font-bold text-vert hover:bg-vert-clair disabled:opacity-30 disabled:hover:bg-transparent">‹</button>
                        <p class="font-bold" aria-live="polite">{{ $month['label'] }}</p>
                        <button type="button" x-on:click="month++" x-bind:disabled="month === last" aria-label="Mois suivant"
                                class="grid size-9 place-items-center rounded-full text-lg font-bold text-vert hover:bg-vert-clair disabled:opacity-30 disabled:hover:bg-transparent">›</button>
                    </div>
                @else
                    <p class="mb-1.5 text-sm font-bold">{{ $month['label'] }}</p>
                @endif
                <div class="grid gap-1 text-center text-[11px]" style="grid-template-columns: {{ $columns }}">
                    @foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $d)<div class="text-doux/70" aria-hidden="true">{{ $d }}</div>@endforeach
                    @foreach ($month['cells'] as $cell)
                        @if ($cell === null)
                            <div></div>
                        @elseif ($cell['distribution'])
                            @php($groups = $cell['producers'])
                            @php($hasCurrent = collect($groups)->contains('current', true))
                            @php($tag = $linked && $groups ? 'a' : 'div')
                            <{{ $tag }} @if ($tag === 'a') href="#distribution-{{ $cell['distribution'] }}" @elseif ($groups) tabindex="0" @endif
                                @if ($groups)
                                    x-on:mouseenter="show($el)" x-on:mouseleave="hide()" x-on:focus="show($el)" x-on:blur="hide()"
                                    aria-label="{{ $cell['date'] }} : {{ collect($groups)->map(fn ($g) => $g['producer'].' ('.count($g['items']).' article'.(count($g['items']) > 1 ? 's' : '').')')->implode(', ') }}"
                                @endif
                                @class(['flex min-h-9 flex-wrap content-start items-center gap-0.5 rounded-lg p-1 text-left font-bold ring-1 outline-none focus-visible:ring-2 focus-visible:ring-terre',
                                        'bg-vert-clair ring-vert' => $hasCurrent || ($groups && ! $compact),
                                        'bg-creme ring-sauge' => $groups && ! $hasCurrent && $compact,
                                        'bg-white text-doux ring-sauge/60' => ! $groups,
                                        'hover:ring-2' => $tag === 'a',
                                        'opacity-50' => $cell['past']])>
                                <span class="min-w-4 px-0.5 leading-none">{{ $cell['day'] }}</span>
                                @foreach ($groups as $g)
                                    <span @class(['relative inline-flex', 'opacity-40' => $g['pending']]) aria-hidden="true">
                                        <x-icone :icon="$g['icon']" :color="$g['color']" :size="$g['current'] || ! $compact ? '1.5rem' : '1.15rem'" />
                                        @if (count($g['items']) > 1)
                                            <span class="absolute -right-1 -bottom-1 min-w-3 rounded-full bg-white px-0.5 text-center text-[9px] leading-3 text-brun ring-1 ring-brun/20">{{ count($g['items']) }}</span>
                                        @endif
                                    </span>
                                @endforeach
                                @if ($groups)
                                    <div data-detail hidden>
                                        <p class="mb-2 font-bold">{{ $cell['date'] }}</p>
                                        <ul class="space-y-2.5">
                                            @foreach ($groups as $g)
                                                <li>
                                                    <p class="flex items-center gap-2">
                                                        <x-icone :icon="$g['icon']" :color="$g['color']" size="1.4rem" />
                                                        <span><strong>{{ $g['producer'] }}</strong>@if ($g['pending'])<span class="text-white/70"> · à commander</span>@elseif ($compact && ! $g['current'])<span class="text-white/70"> · déjà commandé</span>@endif</span>
                                                    </p>
                                                    <ul class="mt-1 ml-8 space-y-0.5">
                                                        @foreach ($g['items'] as $e)
                                                            <li class="flex items-center gap-1.5"><x-icone :icon="$e['icon']" :color="$e['color']" size="1rem" /> {{ $e['label'] }}</li>
                                                        @endforeach
                                                    </ul>
                                                </li>
                                            @endforeach
                                        </ul>
                                        @if ($linked)<p class="mt-2 text-white/70">Cliquez pour voir la date dans la liste.</p>@endif
                                    </div>
                                @endif
                            </{{ $tag }}>
                        @else
                            <div class="pt-1 text-doux/40">{{ $cell['day'] }}</div>
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

    @if ($legend)
        <ul class="mt-4 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-doux">
            @foreach ($legend as $e)
                <li class="flex items-center gap-1.5"><x-icone :icon="$e['icon']" :color="$e['color']" size="1.1rem" /> {{ $e['producer'] }}</li>
            @endforeach
        </ul>
    @endif

    <div x-ref="tip" x-show="tip" x-cloak wire:ignore role="tooltip"
         x-on:mouseenter="clearTimeout(timer)" x-on:mouseleave="hide()"
         class="fixed z-50 max-h-[80vh] w-72 overflow-y-auto rounded-xl bg-brun p-3 text-left text-xs font-normal text-white shadow-lg"></div>
</div>
