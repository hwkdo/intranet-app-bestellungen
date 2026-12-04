<?php

declare(strict_types=1);

use App\Models\User;
use Hwkdo\IntranetAppBestellungen\Enums\BestellungStatus;
use Hwkdo\IntranetAppBestellungen\Enums\BestellungTyp;
use Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen\Statistiken;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;
use Hwkdo\IntranetAppBestellungen\Models\BestellungHistorie;
use Hwkdo\IntranetAppBestellungen\Services\BestellungenStatistikService;
use Hwkdo\IntranetAppBestellungen\Support\BestellungenNavigation;
use Hwkdo\IntranetAppBestellungen\Support\BestellungenPermissions;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

function statistikUser(bool $darfStatistik): User
{
    Permission::findOrCreate('see-app-bestellungen', 'web');
    Permission::findOrCreate(BestellungenPermissions::STATISTIKEN, 'web');

    $user = User::factory()->create();
    $user->givePermissionTo('see-app-bestellungen');

    if ($darfStatistik) {
        $user->givePermissionTo(BestellungenPermissions::STATISTIKEN);
    }

    return $user;
}

function statistikBestand(): void
{
    BestellungHistorie::factory()->create([
        'legacy_id' => 10,
        'status' => 'Bestellt',
        'typ' => 'extern',
        'haushaltsjahr' => 2024,
        'erfasst_am' => '2024-02-01 08:00:00',
        'betrag' => 100,
    ]);
    BestellungHistorie::factory()->create([
        'legacy_id' => 11,
        'status' => 'Abgelehnt',
        'typ' => 'intern',
        'haushaltsjahr' => 2024,
        'erfasst_am' => '2024-02-03 08:00:00',
        'betrag' => 40,
    ]);
    BestellungHistorie::factory()->create([
        'legacy_id' => 12,
        'status' => 'geloescht',
        'typ' => 'extern',
        'haushaltsjahr' => 2024,
        'erfasst_am' => '2024-02-04 08:00:00',
        'betrag' => 500,
    ]);

    Bestellung::factory()->create([
        'legacy_id' => 10,
        'status' => BestellungStatus::Bestellt,
        'typ' => BestellungTyp::Extern,
        'haushaltsjahr' => 2024,
        'gesamtbetrag' => 100,
        'created_at' => '2024-02-10 08:00:00',
    ]);
    Bestellung::factory()->create([
        'legacy_id' => null,
        'status' => BestellungStatus::Bestellt,
        'typ' => BestellungTyp::Intern,
        'haushaltsjahr' => 2026,
        'gesamtbetrag' => 25,
        'created_at' => '2026-05-02 08:00:00',
    ]);
    Bestellung::factory()->create([
        'legacy_id' => null,
        'status' => BestellungStatus::Bestellt,
        'typ' => BestellungTyp::Auftragsvergabe,
        'haushaltsjahr' => 2026,
        'gesamtbetrag' => 10,
        'created_at' => '2026-06-02 08:00:00',
    ]);
    Bestellung::factory()->create([
        'legacy_id' => null,
        'status' => BestellungStatus::Bestellt,
        'typ' => BestellungTyp::Nachtraeglich,
        'haushaltsjahr' => 2026,
        'gesamtbetrag' => 5,
        'created_at' => '2026-07-02 08:00:00',
    ]);
    Bestellung::factory()->create([
        'legacy_id' => null,
        'status' => BestellungStatus::Entwurf,
        'typ' => BestellungTyp::Extern,
        'haushaltsjahr' => 2026,
        'gesamtbetrag' => 999,
        'created_at' => '2026-05-03 08:00:00',
    ]);
}

it('zählt Historie und neue Bestellungen ohne den importierten Vorgang doppelt', function (): void {
    statistikBestand();

    $auswertung = app(BestellungenStatistikService::class)->fuer(null);
    $jahre = collect($auswertung['reihen'])->keyBy('label');

    expect($jahre['2024']['anzahl'])->toBe(2)
        ->and($jahre['2024']['intern'])->toBe(1)
        ->and($jahre['2024']['extern'])->toBe(1)
        ->and($jahre['2024']['auftragsvergabe'])->toBe(0)
        ->and($jahre['2024']['abgelehnt'])->toBe(1)
        ->and($jahre['2024']['summe'])->toBe(140.0)
        ->and($jahre['2026']['anzahl'])->toBe(3)
        ->and($jahre['2026']['intern'])->toBe(1)
        ->and($jahre['2026']['auftragsvergabe'])->toBe(1)
        ->and($jahre['2026']['nachtraeglich'])->toBe(1)
        ->and($jahre['2026']['summe'])->toBe(40.0)
        ->and($auswertung['kennzahlen']['anzahl'])->toBe(5)
        ->and($auswertung['kennzahlen']['auftragsvergabe'])->toBe(1)
        ->and($auswertung['kennzahlen']['nachtraeglich'])->toBe(1)
        ->and($auswertung['kennzahlen']['summe'])->toBe(180.0)
        ->and($auswertung['kennzahlen']['summe_bestellt'])->toBe(140.0)
        ->and(collect($auswertung['status'])->firstWhere('label', 'Gelöscht')['anzahl'])->toBe(1)
        ->and(collect($auswertung['status'])->firstWhere('label', 'Entwurf')['anzahl'])->toBe(1);

    $februar = collect(app(BestellungenStatistikService::class)->fuer(2024)['reihen'])->firstWhere('label', 'Februar');

    expect($februar['anzahl'])->toBe(2)
        ->and($februar['summe'])->toBe(140.0);
});

it('zählt eine gelöschte importierte Bestellung nicht erneut über die Historie', function (): void {
    BestellungHistorie::factory()->create([
        'legacy_id' => 77,
        'status' => 'Bestellt',
        'typ' => 'extern',
        'haushaltsjahr' => 2024,
        'erfasst_am' => '2024-03-01 08:00:00',
        'betrag' => 80,
    ]);
    $bestellung = Bestellung::factory()->create([
        'legacy_id' => 77,
        'status' => BestellungStatus::Bestellt,
        'typ' => BestellungTyp::Extern,
        'haushaltsjahr' => 2024,
        'gesamtbetrag' => 80,
        'created_at' => '2024-03-01 08:00:00',
    ]);
    $bestellung->delete();

    $auswertung = app(BestellungenStatistikService::class)->fuer(2024);

    expect($auswertung['kennzahlen']['anzahl'])->toBe(0)
        ->and($auswertung['kennzahlen']['summe'])->toBe(0.0);
});

it('zeigt Statistiken nur mit der neuen Berechtigung', function (): void {
    statistikBestand();

    $ohne = statistikUser(false);

    $this->actingAs($ohne)
        ->get(route('apps.bestellungen.statistiken'))
        ->assertForbidden();

    $this->actingAs($ohne)
        ->get(route('apps.bestellungen.index'))
        ->assertDontSee(route('apps.bestellungen.statistiken'));

    Livewire::actingAs($ohne)->test(Statistiken::class)->assertForbidden();

    $mit = statistikUser(true);

    $this->actingAs($mit)
        ->get(route('apps.bestellungen.index'))
        ->assertSee(route('apps.bestellungen.statistiken'));

    Livewire::actingAs($mit)
        ->test(Statistiken::class)
        ->assertSee('180,00')
        ->assertSee('Auftragsvergabe')
        ->assertSee('Nachträglich')
        ->set('jahr', 2024)
        ->assertSee('Februar')
        ->assertSee('140,00');
});

it('hängt die Statistik-Berechtigung an Admin-Rolle und Menü', function (): void {
    expect(config('intranet-app-bestellungen.roles.admin.permissions'))
        ->toContain(BestellungenPermissions::STATISTIKEN)
        ->and(config('intranet-app-bestellungen.roles.statistik.permissions'))
        ->toContain(BestellungenPermissions::STATISTIKEN)
        ->and(collect(BestellungenNavigation::items())->firstWhere('label', 'Statistiken')['permission'])
        ->toBe(BestellungenPermissions::STATISTIKEN);
});
