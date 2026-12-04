<div>
    <x-intranet-app-bestellungen::bestellungen-layout
        heading="Alte Bestellungen"
        subheading="Abgeschlossene Bestellungen aus dem bisherigen Intranet. Sie übernehmen nur, was Sie brauchen."
    >
        <div class="space-y-4">
            @if ($ohneKonto)
                <x-intranet-app-bestellungen::hwk-empty icon="archive-box" title="Keine alten Bestellungen">
                    Sie haben kein Konto im bisherigen Intranet, deshalb gibt es keine alten Bestellungen.
                </x-intranet-app-bestellungen::hwk-empty>
            @else
                <div class="glass-card sticky top-3 z-20 flex flex-wrap items-center gap-3 p-3" style="--glass-opacity: 0.92">
                    <flux:input
                        wire:model.live.debounce.300ms="search"
                        placeholder="BEN, Lieferant oder Position…"
                        icon="magnifying-glass"
                        class="min-w-[220px] flex-1"
                    />
                    <flux:select wire:model.live="statusFilter" placeholder="Status">
                        @foreach ($this->statusOptions() as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <p wire:loading.delay.short wire:target="search,statusFilter" class="w-full text-sm text-slate-600 dark:text-white/70">
                        Suche läuft…
                    </p>
                </div>

                @if ($hinweis)
                    <p class="px-1 text-sm text-slate-600 dark:text-white/70">{{ $hinweis }}</p>
                @endif

                @if ($liste['fehler'])
                    <flux:callout variant="warning" icon="exclamation-triangle" heading="Alte Bestellungen sind gerade nicht erreichbar">
                        {{ $liste['fehler'] }}
                    </flux:callout>
                @elseif ($liste['data'] === [])
                    <x-intranet-app-bestellungen::hwk-empty icon="magnifying-glass" title="Keine Treffer">
                        Für diese Suche gibt es keine abgeschlossenen Bestellungen im bisherigen Intranet.
                    </x-intranet-app-bestellungen::hwk-empty>
                @else
                    <x-intranet-app-bestellungen::hwk-card
                        title="Bisheriges Intranet"
                        icon="archive-box"
                        description="Jede Zeile können Sie einzeln übernehmen."
                    >
                        <div class="divide-y divide-[#d0e3f9] dark:divide-white/10">
                            @foreach ($liste['data'] as $row)
                                <div wire:key="alte-bestellung-{{ $row['id'] }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3">
                                    <div class="min-w-0 grow basis-56">
                                        <p class="truncate text-sm">
                                            <span class="font-semibold text-[#073070] dark:text-white">{{ $row['nummer'] }}</span>
                                            <span class="text-slate-600 dark:text-white/70"> · {{ $row['lieferantenname'] ?? '—' }}</span>
                                        </p>
                                        @if (filled($row['positionen'] ?? null))
                                            <p class="truncate text-sm text-slate-600 dark:text-white/70" title="{{ $row['positionen'] }}">{{ $row['positionen'] }}</p>
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-600 dark:text-white/70">
                                        <flux:badge size="sm" :color="($row['status'] ?? '') === 'Abgelehnt' ? 'red' : 'emerald'">{{ $row['status'] }}</flux:badge>
                                        @if (filled($row['created_at'] ?? null))
                                            <span class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($row['created_at'])->format('d.m.Y') }}</span>
                                        @endif
                                        <span class="whitespace-nowrap font-medium tabular-nums text-[#073070] dark:text-white">{{ number_format((float) ($row['betrag'] ?? 0), 2, ',', '.') }} €</span>
                                    </div>
                                    <div class="shrink-0 sm:ml-auto">
                                        @if (! empty($row['lokal_id']))
                                            <flux:button size="sm" variant="ghost" :href="route('apps.bestellungen.detail', $row['lokal_id'])" wire:navigate>
                                                Bereits übernommen
                                            </flux:button>
                                        @elseif (! empty($row['bereits']))
                                            <span class="text-sm text-slate-600 dark:text-white/70">Bereits übernommen</span>
                                        @else
                                            <flux:button size="sm" variant="primary" wire:click="importieren({{ (int) $row['id'] }})" wire:loading.attr="disabled">
                                                Importieren
                                            </flux:button>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex items-center justify-between gap-3 border-t border-[#d0e3f9] px-5 py-4 dark:border-white/10">
                            <p class="text-sm text-slate-600 dark:text-white/70">{{ $liste['total'] }} Bestellungen</p>
                            <div class="flex gap-2">
                                @if ($page > 1)
                                    <flux:button size="sm" variant="ghost" wire:click="vorherigeSeite" icon="chevron-left">Zurück</flux:button>
                                @endif
                                @if ($page * ($liste['per_page'] ?? 20) < ($liste['total'] ?? 0))
                                    <flux:button size="sm" variant="ghost" wire:click="naechsteSeite" icon-trailing="chevron-right">Weiter</flux:button>
                                @endif
                            </div>
                        </div>
                    </x-intranet-app-bestellungen::hwk-card>
                @endif
            @endif
        </div>
    </x-intranet-app-bestellungen::bestellungen-layout>
</div>
