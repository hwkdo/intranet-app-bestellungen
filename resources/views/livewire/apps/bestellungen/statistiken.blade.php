@php
    $auswertung = $this->auswertung;
    $kennzahlen = $auswertung['kennzahlen'];
    $pill = 'inline-flex items-center rounded-full px-3 py-1.5 text-sm font-semibold transition';
    $pillAktiv = 'bg-[#073070] text-white shadow-md shadow-[#073070]/25';
    $pillInaktiv = 'bg-white/80 text-[#073070] ring-1 ring-[#d0e3f9] hover:bg-[#d0e3f9] dark:bg-white/10 dark:text-white dark:ring-white/15 dark:hover:bg-white/20';
@endphp

<div>
    <x-intranet-app-bestellungen::bestellungen-layout
        heading="Statistiken"
        subheading="Anzahl, Art und Summen aus dem bisherigen Intranet und aus diesem System. Jeder Vorgang zählt einmal."
    >
        <div class="space-y-4">
            <div class="glass-card sticky top-3 z-20 px-4 py-3" style="--glass-opacity: 0.92">
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="$set('jahr', null)" @class([$pill, $jahr === null ? $pillAktiv : $pillInaktiv])>Alle Jahre</button>
                    @foreach ($auswertung['jahre'] as $wahljahr)
                        <button type="button" wire:click="$set('jahr', {{ $wahljahr }})" @class([$pill, $jahr === $wahljahr ? $pillAktiv : $pillInaktiv])>{{ $wahljahr }}</button>
                    @endforeach
                </div>
            </div>

            @unless ($auswertung['historieVorhanden'])
                <p class="px-1 text-sm text-slate-600 dark:text-white/70">Der Import der historischen Bestellungen ist noch nicht gelaufen. Angezeigt werden nur Vorgänge aus diesem System.</p>
            @endunless

            @if ($kennzahlen['anzahl'] === 0)
                <x-intranet-app-bestellungen::hwk-empty icon="chart-bar" title="Keine auswertbaren Bestellungen">
                    Für diese Auswahl liegen keine Bestellungen vor. Entwürfe und gelöschte Vorgänge zählen hier nicht mit.
                </x-intranet-app-bestellungen::hwk-empty>
            @else
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <section class="glass-card px-5 py-4">
                        <p class="text-xs font-medium text-slate-600 dark:text-white/70">Bestellungen</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-[#073070] dark:text-white">{{ number_format($kennzahlen['anzahl'], 0, ',', '.') }}</p>
                    </section>
                    <section class="glass-card px-5 py-4">
                        <p class="text-xs font-medium text-slate-600 dark:text-white/70">Intern</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-[#073070] dark:text-white">{{ number_format($kennzahlen['intern'], 0, ',', '.') }}</p>
                    </section>
                    <section class="glass-card px-5 py-4">
                        <p class="text-xs font-medium text-slate-600 dark:text-white/70">Extern</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-[#073070] dark:text-white">{{ number_format($kennzahlen['extern'], 0, ',', '.') }}</p>
                    </section>
                    <section class="glass-card px-5 py-4">
                        <p class="text-xs font-medium text-slate-600 dark:text-white/70">Auftragsvergabe</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-[#073070] dark:text-white">{{ number_format($kennzahlen['auftragsvergabe'], 0, ',', '.') }}</p>
                    </section>
                    <section class="glass-card px-5 py-4">
                        <p class="text-xs font-medium text-slate-600 dark:text-white/70">Nachträglich</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-[#073070] dark:text-white">{{ number_format($kennzahlen['nachtraeglich'], 0, ',', '.') }}</p>
                    </section>
                    <section class="glass-card px-5 py-4">
                        <p class="text-xs font-medium text-slate-600 dark:text-white/70">Abgelehnt</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-red-700 dark:text-red-300">{{ number_format($kennzahlen['abgelehnt'], 0, ',', '.') }}</p>
                    </section>
                    <section class="glass-card px-5 py-4">
                        <p class="text-xs font-medium text-slate-600 dark:text-white/70">Summe</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-[#073070] dark:text-white">{{ $this->betrag($kennzahlen['summe']) }}</p>
                    </section>
                    <section class="glass-card px-5 py-4">
                        <p class="text-xs font-medium text-slate-600 dark:text-white/70">Summe bestellt</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-emerald-700 dark:text-emerald-300">{{ $this->betrag($kennzahlen['summe_bestellt']) }}</p>
                    </section>
                </div>

                <x-intranet-app-bestellungen::hwk-card
                    title="{{ $jahr === null ? 'Pro Jahr' : 'Pro Monat '.$jahr }}"
                    icon="chart-bar"
                    description="Die vier Bestellarten. Die Summe umfasst alle Status, auch abgelehnte Vorgänge."
                    padded
                >
                    <flux:chart :value="$auswertung['chart']" wire:key="statistik-chart-{{ $jahr ?? 'alle' }}" class="aspect-[3/1]">
                        <flux:chart.viewport class="aspect-[3/1]">
                            <flux:chart.svg>
                                <flux:chart.stack>
                                    <flux:chart.bar field="intern" class="text-[#073070]" />
                                    <flux:chart.bar field="extern" class="text-[#456494]" />
                                    <flux:chart.bar field="auftragsvergabe" class="text-[#04214e]" />
                                    <flux:chart.bar field="nachtraeglich" class="text-[#a0c7f2]" />
                                </flux:chart.stack>

                                <flux:chart.axis axis="x" field="label">
                                    <flux:chart.axis.line />
                                    <flux:chart.axis.tick />
                                </flux:chart.axis>

                                <flux:chart.axis axis="y" tick-start="0">
                                    <flux:chart.axis.grid />
                                    <flux:chart.axis.tick />
                                </flux:chart.axis>

                                <flux:chart.cursor />
                            </flux:chart.svg>
                        </flux:chart.viewport>

                        <flux:chart.tooltip>
                            <flux:chart.tooltip.heading field="label" />
                            <flux:chart.tooltip.value field="intern" label="Intern" />
                            <flux:chart.tooltip.value field="extern" label="Extern" />
                            <flux:chart.tooltip.value field="auftragsvergabe" label="Auftragsvergabe" />
                            <flux:chart.tooltip.value field="nachtraeglich" label="Nachträglich" />
                        </flux:chart.tooltip>
                    </flux:chart>

                    <div class="mt-4 flex flex-wrap justify-center gap-4 text-sm text-[#073070] dark:text-white">
                        <span class="inline-flex items-center gap-2"><span class="size-2.5 rounded-full bg-[#073070]"></span> Intern</span>
                        <span class="inline-flex items-center gap-2"><span class="size-2.5 rounded-full bg-[#456494]"></span> Extern</span>
                        <span class="inline-flex items-center gap-2"><span class="size-2.5 rounded-full bg-[#04214e]"></span> Auftragsvergabe</span>
                        <span class="inline-flex items-center gap-2"><span class="size-2.5 rounded-full bg-[#a0c7f2]"></span> Nachträglich</span>
                    </div>
                </x-intranet-app-bestellungen::hwk-card>

                <x-intranet-app-bestellungen::hwk-card title="Aufstellung" icon="table-cells" description="Anzahl und Summe für den gewählten Zeitraum.">
                    <div class="overflow-x-auto">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>{{ $jahr === null ? 'Jahr' : 'Monat' }}</flux:table.column>
                            <flux:table.column align="end">Anzahl</flux:table.column>
                            <flux:table.column align="end">Intern</flux:table.column>
                            <flux:table.column align="end">Extern</flux:table.column>
                            <flux:table.column align="end">Auftragsvergabe</flux:table.column>
                            <flux:table.column align="end">Nachträglich</flux:table.column>
                            <flux:table.column align="end">Bestellt</flux:table.column>
                            <flux:table.column align="end">Abgelehnt</flux:table.column>
                            <flux:table.column align="end">Summe</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($auswertung['reihen'] as $reihe)
                                @if ($jahr !== null && $reihe['anzahl'] === 0)
                                    @continue
                                @endif
                                <flux:table.row :key="$reihe['key']">
                                    <flux:table.cell>{{ $reihe['label'] }}</flux:table.cell>
                                    <flux:table.cell align="end">{{ number_format($reihe['anzahl'], 0, ',', '.') }}</flux:table.cell>
                                    <flux:table.cell align="end">{{ number_format($reihe['intern'], 0, ',', '.') }}</flux:table.cell>
                                    <flux:table.cell align="end">{{ number_format($reihe['extern'], 0, ',', '.') }}</flux:table.cell>
                                    <flux:table.cell align="end">{{ number_format($reihe['auftragsvergabe'], 0, ',', '.') }}</flux:table.cell>
                                    <flux:table.cell align="end">{{ number_format($reihe['nachtraeglich'], 0, ',', '.') }}</flux:table.cell>
                                    <flux:table.cell align="end">{{ number_format($reihe['bestellt'], 0, ',', '.') }}</flux:table.cell>
                                    <flux:table.cell align="end">{{ number_format($reihe['abgelehnt'], 0, ',', '.') }}</flux:table.cell>
                                    <flux:table.cell align="end">{{ $this->betrag($reihe['summe']) }}</flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                    </div>
                </x-intranet-app-bestellungen::hwk-card>

                @if ($auswertung['status'] !== [])
                    <x-intranet-app-bestellungen::hwk-card title="Nach Status" icon="queue-list" description="Einschließlich Entwürfen und gelöschter Vorgänge aus dem bisherigen Intranet.">
                        <flux:table>
                            <flux:table.columns>
                                <flux:table.column>Status</flux:table.column>
                                <flux:table.column align="end">Anzahl</flux:table.column>
                                <flux:table.column align="end">Summe</flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @foreach ($auswertung['status'] as $status)
                                    <flux:table.row>
                                        <flux:table.cell>{{ $status['label'] }}</flux:table.cell>
                                        <flux:table.cell align="end">{{ number_format($status['anzahl'], 0, ',', '.') }}</flux:table.cell>
                                        <flux:table.cell align="end">{{ $this->betrag($status['summe']) }}</flux:table.cell>
                                    </flux:table.row>
                                @endforeach
                            </flux:table.rows>
                        </flux:table>
                    </x-intranet-app-bestellungen::hwk-card>
                @endif
            @endif
        </div>
    </x-intranet-app-bestellungen::bestellungen-layout>
</div>
