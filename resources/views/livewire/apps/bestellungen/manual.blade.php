<div>
    <x-intranet-app-bestellungen::bestellungen-layout heading="Bedienungsanleitung" subheading="Alte Bestellungen übernehmen">
        <div class="glass-card px-6 py-8 sm:px-8" style="--glass-opacity: 0.94">
            @livewire('intranet-app-base::manual-show', ['manualKey' => 'bestellungen.alte-bestellungen'])
        </div>
    </x-intranet-app-bestellungen::bestellungen-layout>
</div>
