<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen;

use Hwkdo\IntranetAppBestellungen\Enums\BestellungTyp;
use Hwkdo\IntranetAppBestellungen\Models\IntranetAppBestellungenSettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Bestellungen – Art wählen')]
class ErstellenStart extends Component
{
    public function internUrl(): string
    {
        return $this->formularUrl(BestellungTyp::Intern->value);
    }

    public function externUrl(): string
    {
        return $this->formularUrl(BestellungTyp::Extern->value);
    }

    public function auftragsvergabeUrl(): string
    {
        return $this->formularUrl(BestellungTyp::Auftragsvergabe->value);
    }

    public function nachtraeglichUrl(): string
    {
        $params = [];

        if (request()->filled('projekt')) {
            $params['projekt'] = request()->query('projekt');
        }

        return route('apps.bestellungen.erstellen.nachtraeglich', $params);
    }

    private function formularUrl(string $typ): string
    {
        $params = ['typ' => $typ];

        if (request()->filled('projekt')) {
            $params['projekt'] = request()->query('projekt');
        }

        return route('apps.bestellungen.erstellen.form', $params);
    }

    /**
     * @return array{intern: bool, extern: bool, auftragsvergabe: bool, nachtraeglich: bool}
     */
    #[Computed]
    public function typen(): array
    {
        $settings = IntranetAppBestellungenSettings::resolvedAppSettings();

        return [
            'intern' => $settings->bestelltypInternAktiv,
            'extern' => $settings->bestelltypExternAktiv,
            'auftragsvergabe' => $settings->bestelltypAuftragsvergabeAktiv,
            'nachtraeglich' => $settings->bestelltypNachtraeglichAktiv,
        ];
    }

    public function render(): View
    {
        return view('intranet-app-bestellungen::livewire.apps.bestellungen.erstellen-start');
    }
}
