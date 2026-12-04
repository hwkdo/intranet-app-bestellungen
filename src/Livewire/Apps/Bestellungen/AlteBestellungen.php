<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen;

use App\Models\User;
use Hwkdo\IntranetAppBestellungen\Services\Legacy\LegacyArchivBestellungenService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Bestellungen – Alte Bestellungen')]
class AlteBestellungen extends Component
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    #[Url(except: 1)]
    public int $page = 1;

    public ?string $hinweis = null;

    public function updatingSearch(): void
    {
        $this->page = 1;
    }

    public function updatingStatusFilter(): void
    {
        $this->page = 1;
    }

    /**
     * @return array<string, string>
     */
    public function statusOptions(): array
    {
        return [
            '' => 'Bestellt und abgelehnt',
            'Bestellt' => 'Bestellt',
            'Abgelehnt' => 'Abgelehnt',
        ];
    }

    public function vorherigeSeite(): void
    {
        $this->page = max(1, $this->page - 1);
    }

    public function naechsteSeite(): void
    {
        $this->page++;
    }

    public function importieren(int $legacyBestellungId): void
    {
        $user = $this->anforderer();
        if ($user === null) {
            return;
        }

        $result = app(LegacyArchivBestellungenService::class)->importieren($user, $legacyBestellungId);
        if ($result['message'] !== '') {
            $this->hinweis = $result['message'];
        }
    }

    public function render(): View
    {
        $user = $this->anforderer();
        $liste = [
            'ohneKonto' => $user === null,
            'fehler' => null,
            'data' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => 20,
        ];

        if ($user !== null) {
            $liste = app(LegacyArchivBestellungenService::class)->liste($user, $this->search, $this->statusFilter, $this->page);
        }

        return view('intranet-app-bestellungen::livewire.apps.bestellungen.alte-bestellungen', [
            'liste' => $liste,
            'ohneKonto' => $liste['ohneKonto'],
        ]);
    }

    private function anforderer(): ?User
    {
        $user = Auth::user();
        if (! $user instanceof User || (int) ($user->legacy_id ?? 0) < 1) {
            return null;
        }

        return $user;
    }
}
