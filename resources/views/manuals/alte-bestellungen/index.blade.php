@php
    $steps = [
        ['title' => 'Seite öffnen', 'text' => 'In der App Bestellungen öffnen Sie Alte Bestellungen. Sie sehen dort nur Ihre eigenen abgeschlossenen Bestellungen aus dem bisherigen Intranet.'],
        ['title' => 'Suchen', 'text' => 'Das Suchfeld prüft gleichzeitig die BEN, den Lieferantennamen und die Positionsbezeichnung. Daneben filtern Sie den Status.'],
        ['title' => 'Eine Zeile übernehmen', 'text' => 'Importieren übernimmt genau diese Bestellung, mit dem ursprünglichen Status, den Positionen, Angeboten, Dateien und Notizen. Es startet keine neue Freigabe.'],
        ['title' => 'Als Vorlage nutzen', 'text' => 'Über Bereits übernommen öffnen Sie die Bestellung. Wiederholen legt einen Entwurf mit denselben Positionen und einer neuen BEN an.'],
    ];
    $targets = [
        ['label' => 'BEN', 'text' => 'Die Bestellnummer, zum Beispiel 328621018. Ein Teil der Nummer reicht.'],
        ['label' => 'Lieferant', 'text' => 'Der Name des Lieferanten. Groß- und Kleinschreibung spielen keine Rolle.'],
        ['label' => 'Position', 'text' => 'Ein Wort aus der Bezeichnung, zum Beispiel Festplatte. Getroffen wird der Artikel, nicht nur der Lieferant.'],
    ];
@endphp

<div class="not-prose space-y-10 text-slate-600 dark:text-white/70">
    <p class="text-base leading-7">
        Unter
        <a href="{{ route('apps.bestellungen.meine-alt') }}" class="font-medium text-[#073070] underline decoration-[#d0e3f9] underline-offset-2 dark:text-white">Alte Bestellungen</a>
        recherchieren Sie Ihre abgeschlossenen Bestellungen aus dem bisherigen Intranet und übernehmen einzeln, was Sie im neuen Intranet brauchen.
        Alle jemals getätigten Bestellungen bleiben unabhängig davon in d3 dokumentiert.
        Einen Sammelimport gibt es nicht.
    </p>

    <section class="space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-[#073070] dark:text-white">So läuft es ab</h2>
            <p class="mt-1 text-sm leading-6">Von der Liste bis zum Entwurf, den Sie aus einer alten Bestellung ableiten.</p>
        </div>
        <ol class="glass-card divide-y divide-[#d0e3f9] dark:divide-white/10">
            @foreach ($steps as $step)
                <li class="flex gap-4 px-5 py-4">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-[#073070] text-sm font-semibold text-white">{{ $loop->iteration }}</span>
                    <div class="min-w-0">
                        <p class="font-semibold text-[#073070] dark:text-white">{{ $step['title'] }}</p>
                        <p class="mt-1 text-sm leading-6">{{ $step['text'] }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
        <p class="text-sm leading-6">
            Wenn Sie im bisherigen Intranet kein Konto hatten, bleibt die Liste leer.
            Dann gibt es keine alten Bestellungen, die Sie übernehmen könnten.
        </p>
    </section>

    <section class="space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-[#073070] dark:text-white">Wonach Sie suchen</h2>
            <p class="mt-1 text-sm leading-6">Ein Feld, drei Angaben. Ein Teil des Begriffs reicht.</p>
        </div>
        <div class="glass-card divide-y divide-[#d0e3f9] dark:divide-white/10">
            @foreach ($targets as $target)
                <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
                    <span class="inline-flex w-fit items-center rounded-full bg-[#073070] px-2.5 py-0.5 text-xs font-semibold text-white">{{ $target['label'] }}</span>
                    <p class="text-sm leading-6 sm:max-w-xl sm:text-right">{{ $target['text'] }}</p>
                </div>
            @endforeach
        </div>
        <div class="glass-card divide-y divide-[#d0e3f9] dark:divide-white/10">
            <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
                <span class="inline-flex w-fit items-center rounded-full bg-white/80 px-2.5 py-0.5 text-xs font-semibold text-[#073070] ring-1 ring-[#d0e3f9] dark:bg-white/10 dark:text-white dark:ring-white/15">Bestellt und abgelehnt</span>
                <p class="text-sm leading-6 sm:max-w-xl sm:text-right">Beide abgeschlossenen Status. Das ist die Vorauswahl.</p>
            </div>
            <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
                <span class="inline-flex w-fit items-center rounded-full bg-white/80 px-2.5 py-0.5 text-xs font-semibold text-[#073070] ring-1 ring-[#d0e3f9] dark:bg-white/10 dark:text-white dark:ring-white/15">Bestellt</span>
                <p class="text-sm leading-6 sm:max-w-xl sm:text-right">Nur Bestellungen, die damals bestellt wurden.</p>
            </div>
            <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
                <span class="inline-flex w-fit items-center rounded-full bg-white/80 px-2.5 py-0.5 text-xs font-semibold text-[#073070] ring-1 ring-[#d0e3f9] dark:bg-white/10 dark:text-white dark:ring-white/15">Abgelehnt</span>
                <p class="text-sm leading-6 sm:max-w-xl sm:text-right">Nur Bestellungen, die damals abgelehnt wurden.</p>
            </div>
        </div>
    </section>

    <section class="space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-[#073070] dark:text-white">Die Liste</h2>
            <p class="mt-1 text-sm leading-6">Jede Zeile ist eine eigene Bestellung. Übernehmen können Sie sie nur einzeln.</p>
        </div>
        <div class="glass-card overflow-hidden">
            <img src="{{ manual_asset($manualKey, '01-liste.jpg') }}" alt="Alte Bestellungen mit Seitenleiste, Suche und den Aktionen Importieren und Bereits übernommen" class="w-full" />
        </div>
        <div class="glass-card divide-y divide-[#d0e3f9] dark:divide-white/10">
            <div class="flex gap-4 px-5 py-4">
                <span class="mt-0.5 grid size-10 shrink-0 place-items-center rounded-xl bg-[#073070]/10 text-[#073070] dark:bg-white/10 dark:text-white">
                    <flux:icon icon="arrow-down-tray" variant="micro" class="size-5" />
                </span>
                <div>
                    <p class="text-sm font-semibold text-[#073070] dark:text-white">Importieren</p>
                    <p class="mt-1 text-sm leading-6">Die Bestellung liegt noch nicht im neuen Intranet. Nach dem Klick bleiben Status und Bestellnummer erhalten. Eine Benachrichtigung geht nicht heraus.</p>
                </div>
            </div>
            <div class="flex gap-4 px-5 py-4">
                <span class="mt-0.5 grid size-10 shrink-0 place-items-center rounded-xl bg-[#073070]/10 text-[#073070] dark:bg-white/10 dark:text-white">
                    <flux:icon icon="check" variant="micro" class="size-5" />
                </span>
                <div>
                    <p class="text-sm font-semibold text-[#073070] dark:text-white">Bereits übernommen</p>
                    <p class="mt-1 text-sm leading-6">Die Bestellung liegt schon vor. Der Eintrag öffnet sie. Ein zweites Mal importieren ist nicht möglich. Dieselbe Bestellung finden Sie auch unter Meine Bestellungen.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-[#073070] dark:text-white">Beispiel: Lieferant</h2>
            <p class="mt-1 text-sm leading-6">mercateo zeigt nur Bestellungen, deren Lieferantenname den Begriff enthält.</p>
        </div>
        <div class="glass-card overflow-hidden">
            <img src="{{ manual_asset($manualKey, '02-mercateo.jpg') }}" alt="Suche nach mercateo mit Treffern von Mercateo Deutschland AG" class="w-full" />
        </div>
    </section>

    <section class="space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-[#073070] dark:text-white">Beispiel: Position</h2>
            <p class="mt-1 text-sm leading-6">festplatte trifft die Bezeichnung in der Position, auch wenn der Lieferant anders heißt.</p>
        </div>
        <div class="glass-card overflow-hidden">
            <img src="{{ manual_asset($manualKey, '03-festplatte.jpg') }}" alt="Suche nach festplatte mit der Seagate-Festplatte und dem Hinweis Bereits übernommen" class="w-full" />
        </div>
    </section>

    <section class="space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-[#073070] dark:text-white">Als Vorlage wiederholen</h2>
            <p class="mt-1 text-sm leading-6">Auf der übernommenen Bestellung. Die alte Bestellung bleibt unverändert.</p>
        </div>
        <div class="glass-card overflow-hidden">
            <img src="{{ manual_asset($manualKey, '04-wiederholen.jpg') }}" alt="Bestellung mit Positionen und dem Button Wiederholen" class="w-full" />
        </div>
        <div class="glass-card space-y-3 px-5 py-4 text-sm leading-6">
            <p><span class="font-semibold text-[#073070] dark:text-white">Wiederholen</span> kopiert Positionen, Mengen und Preise in einen neuen Entwurf. Sie müssen die Positionen nicht neu eintippen. Der Entwurf erhält eine neue BEN und durchläuft die normale Freigabe, sobald Sie ihn einreichen.</p>
        </div>
    </section>

    <section class="space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-[#073070] dark:text-white">Wohin Sie gehen</h2>
            <p class="mt-1 text-sm leading-6">Die beiden Seiten, die zum Ablauf gehören.</p>
        </div>
        <div class="glass-card divide-y divide-[#d0e3f9] dark:divide-white/10">
            <a href="{{ route('apps.bestellungen.meine-alt') }}" class="flex items-center justify-between gap-4 px-5 py-4 transition hover:bg-[#d0e3f9]/40 dark:hover:bg-white/5">
                <span>
                    <span class="block text-sm font-semibold text-[#073070] dark:text-white">Alte Bestellungen</span>
                    <span class="mt-1 block text-sm">Suchen und einzeln übernehmen.</span>
                </span>
                <span class="shrink-0 text-sm font-medium text-[#073070] dark:text-white">Öffnen</span>
            </a>
            <a href="{{ route('apps.bestellungen.meine') }}" class="flex items-center justify-between gap-4 px-5 py-4 transition hover:bg-[#d0e3f9]/40 dark:hover:bg-white/5">
                <span>
                    <span class="block text-sm font-semibold text-[#073070] dark:text-white">Meine Bestellungen</span>
                    <span class="mt-1 block text-sm">Hier liegt die Bestellung nach dem Import.</span>
                </span>
                <span class="shrink-0 text-sm font-medium text-[#073070] dark:text-white">Öffnen</span>
            </a>
        </div>
    </section>
</div>
