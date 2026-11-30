<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen\Admin;

use Flux\Flux;
use Hwkdo\IntranetAppBestellungen\Data\AppSettings;
use Hwkdo\IntranetAppBestellungen\Models\IntranetAppBestellungenSettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class BestelltypenEditor extends Component
{
    public bool $intern = true;

    public bool $extern = true;

    public bool $auftragsvergabe = true;

    public bool $nachtraeglich = true;

    public function mount(): void
    {
        $settings = IntranetAppBestellungenSettings::resolvedAppSettings();
        $this->intern = $settings->bestelltypInternAktiv;
        $this->extern = $settings->bestelltypExternAktiv;
        $this->auftragsvergabe = $settings->bestelltypAuftragsvergabeAktiv;
        $this->nachtraeglich = $settings->bestelltypNachtraeglichAktiv;
    }

    public function speichern(): void
    {
        $werte = [
            'bestelltypInternAktiv' => $this->intern,
            'bestelltypExternAktiv' => $this->extern,
            'bestelltypAuftragsvergabeAktiv' => $this->auftragsvergabe,
            'bestelltypNachtraeglichAktiv' => $this->nachtraeglich,
        ];

        $current = IntranetAppBestellungenSettings::current();
        if ($current) {
            $appSettings = $current->settings instanceof AppSettings ? $current->settings : new AppSettings;
            $current->settings = AppSettings::from(array_merge($appSettings->toArray(), $werte));
            $current->save();
        } else {
            IntranetAppBestellungenSettings::create([
                'version' => 1,
                'settings' => AppSettings::from($werte),
            ]);
        }

        Flux::toast(heading: 'Bestelltypen gespeichert', text: 'Die Auswahl bei „Neue Bestellung“ verwendet diese Einstellung.', variant: 'success');
    }

    public function render(): View
    {
        return view('intranet-app-bestellungen::livewire.apps.bestellungen.admin.bestelltypen-editor');
    }
}
