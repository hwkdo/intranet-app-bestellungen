<div>
    <x-intranet-app-bestellungen::hwk-card
        title="Bestelltypen"
        icon="queue-list"
        description="Ausgeschaltete Arten erscheinen nicht mehr unter „Neue Bestellung“."
    >
        <div class="hwk-rows divide-y divide-[#d0e3f9] px-5 dark:divide-white/10">
            <div>
                <div>
                    <p class="text-sm font-medium text-[#073070] dark:text-white">Interne Bestellung</p>
                    <p class="text-sm text-slate-600 dark:text-white/70">Bedarfsanforderung an eine Fachabteilung.</p>
                </div>
                <flux:switch wire:model="intern" />
            </div>
            <div>
                <div>
                    <p class="text-sm font-medium text-[#073070] dark:text-white">Externe Bestellung</p>
                    <p class="text-sm text-slate-600 dark:text-white/70">Bestellung bei einem Lieferanten.</p>
                </div>
                <flux:switch wire:model="extern" />
            </div>
            <div>
                <div>
                    <p class="text-sm font-medium text-[#073070] dark:text-white">Auftragsvergabe</p>
                    <p class="text-sm text-slate-600 dark:text-white/70">Auftrag mit Angebotsbezug.</p>
                </div>
                <flux:switch wire:model="auftragsvergabe" />
            </div>
            <div>
                <div>
                    <p class="text-sm font-medium text-[#073070] dark:text-white">Nachträgliche Bestellung</p>
                    <p class="text-sm text-slate-600 dark:text-white/70">Kassenbon nach einem bereits getätigten Einkauf.</p>
                </div>
                <flux:switch wire:model="nachtraeglich" />
            </div>
        </div>

        <div class="flex justify-end border-t border-[#d0e3f9] px-5 py-4 dark:border-white/10">
            <flux:button variant="primary" wire:click="speichern">Speichern</flux:button>
        </div>
    </x-intranet-app-bestellungen::hwk-card>
</div>
