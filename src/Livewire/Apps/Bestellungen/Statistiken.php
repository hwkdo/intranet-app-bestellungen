<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen;

use Hwkdo\IntranetAppBestellungen\Services\BestellungenStatistikService;
use Hwkdo\IntranetAppBestellungen\Support\BestellungenPermissions;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Bestellungen – Statistiken')]
class Statistiken extends Component
{
    #[Url(except: null)]
    public ?int $jahr = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can(BestellungenPermissions::STATISTIKEN), 403);
    }

    public function render(): View
    {
        return view('intranet-app-bestellungen::livewire.apps.bestellungen.statistiken');
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function auswertung(): array
    {
        return app(BestellungenStatistikService::class)->fuer($this->jahr);
    }

    public function betrag(float|int|string $betrag): string
    {
        return number_format((float) $betrag, 2, ',', '.').' €';
    }
}
