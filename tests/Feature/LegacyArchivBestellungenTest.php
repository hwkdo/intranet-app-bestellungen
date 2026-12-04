<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\IntranetLegacyService;
use Hwkdo\IntranetAppBestellungen\Data\AppSettings;
use Hwkdo\IntranetAppBestellungen\Enums\BestellungStatus;
use Hwkdo\IntranetAppBestellungen\Enums\BestellungTyp;
use Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen\AlteBestellungen;
use Hwkdo\IntranetAppBestellungen\Models\Angebot;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;
use Hwkdo\IntranetAppBestellungen\Models\BestellungHistorie;
use Hwkdo\IntranetAppBestellungen\Models\IntranetAppBestellungenSettings;
use Hwkdo\IntranetAppBestellungen\Models\LieferantNutzung;
use Hwkdo\IntranetAppBestellungen\Services\BestellungenStatistikService;
use Hwkdo\IntranetAppBestellungen\Services\Legacy\LegacyArchivBestellungenService;
use Hwkdo\IntranetAppBestellungen\Services\Legacy\LegacyOffeneBestellungenImportService;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

function archivBesteller(): User
{
    Permission::findOrCreate('see-app-bestellungen', 'web');

    $user = User::factory()->create(['legacy_id' => 10]);
    $user->givePermissionTo('see-app-bestellungen');

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function archivOrder(array $overrides = []): array
{
    $order = [
        'id' => 9001,
        'nummer' => '309526044',
        'status' => 'Bestellt',
        'typ' => 'extern',
        'haushaltsjahr' => 2026,
        'kostenstelle' => '6180',
        'lieferanten_id' => '7000720',
        'lieferant' => [
            'name' => 'Muster GmbH',
            'strasse' => 'Ardeystrasse',
            'hausnummer' => '93',
            'plz' => '44139',
            'ort' => 'Dortmund',
        ],
        'begruendung' => 'Wird gebraucht',
        'kontierung' => ['konto' => '4000'],
        'gruppen' => ['@Rechnungen'],
        'd3id' => null,
        'user_id' => 10,
        'freigeber_id' => null,
        'besteller_id' => null,
        'lieferanschrift_user_id' => 10,
        'freigabe1_done_id' => null,
        'created_at' => '2026-11-26 12:44:05',
        'updated_at' => '2026-11-27 09:00:00',
        'aktionen' => [
            [
                'user_id' => 10,
                'aktion' => 'erstellt',
                'time' => ['date' => '2026-11-26 12:44:05'],
            ],
            [
                'user_id' => 10,
                'aktion' => 'bestellt',
                'time' => ['date' => '2026-11-27 09:00:00'],
            ],
        ],
        'positionen' => [[
            'id' => 1,
            'nr' => 1,
            'menge' => 2,
            'einheit' => 'Stück',
            'art_nr' => 'A-1',
            'oberbegriff' => 'Material',
            'bezeichnung' => 'Ordner',
            'preis' => 12.5,
            'anlagen' => null,
            'file' => null,
            'has_file' => false,
            'art' => null,
        ]],
        'angebote' => [],
        'notizen' => [],
    ];

    foreach ($overrides as $key => $value) {
        $order[$key] = $value;
    }

    return $order;
}

it('lässt die Statistik und den Lieferantenzähler beim Archiv-Import unverändert', function (): void {
    IntranetAppBestellungenSettings::query()->delete();
    IntranetAppBestellungenSettings::create([
        'version' => 1,
        'settings' => AppSettings::from([
            'angebotsRegeln' => [[
                'abBetrag' => 1,
                'mindestAngebote' => 3,
                'begruendungErlaubt' => true,
                'hinweisText' => null,
            ]],
        ]),
    ]);

    User::factory()->create(['legacy_id' => 10]);
    BestellungHistorie::factory()->create([
        'legacy_id' => 9001,
        'status' => 'Bestellt',
        'typ' => 'extern',
        'haushaltsjahr' => 2026,
        'erfasst_am' => '2026-11-26 12:44:05',
        'betrag' => 25,
    ]);

    $vorher = app(BestellungenStatistikService::class)->fuer(2026);

    $result = app(LegacyOffeneBestellungenImportService::class)->importArchiv([archivOrder()]);

    expect($result['imported'])->toBe(['309526044'])
        ->and($result['skipped'])->toBe([]);

    $nachher = app(BestellungenStatistikService::class)->fuer(2026);
    $november = collect($nachher['reihen'])->firstWhere('label', 'November');

    expect($nachher['kennzahlen'])->toBe($vorher['kennzahlen'])
        ->and($november['anzahl'])->toBe(1)
        ->and($november['summe'])->toBe(25.0)
        ->and(LieferantNutzung::query()->where('lieferantennummer', '7000720')->value('v3_bestellungen_count'))->toBeNull()
        ->and(Angebot::query()->where('typ', 'begruendung')->count())->toBe(0);

    $bestellung = Bestellung::query()->where('legacy_id', 9001)->first();

    expect($bestellung)->not->toBeNull()
        ->and($bestellung->status)->toBe(BestellungStatus::Bestellt)
        ->and($bestellung->created_at?->toDateTimeString())->toBe('2026-11-26 12:44:05')
        ->and($bestellung->bestellt_at?->toDateTimeString())->toBe('2026-11-27 09:00:00');

    $erneut = app(LegacyOffeneBestellungenImportService::class)->importArchiv([archivOrder()]);

    expect($erneut['skipped'][0]['reason'])->toBe('Nummer existiert bereits')
        ->and(Bestellung::withTrashed()->count())->toBe(1);
});

it('übernimmt eine abgeschlossene Bestellung ohne Typ als externe Bestellung', function (): void {
    User::factory()->create(['legacy_id' => 10]);

    $result = app(LegacyOffeneBestellungenImportService::class)->importArchiv([
        archivOrder([
            'id' => 9002,
            'nummer' => '309526045',
            'typ' => null,
        ]),
    ]);

    expect($result['imported'])->toBe(['309526045'])
        ->and(Bestellung::query()->where('nummer', '309526045')->first()?->typ)->toBe(BestellungTyp::Extern);
});

it('lehnt eine fremde Legacy-Bestellung ab', function (): void {
    $user = archivBesteller();
    $legacy = Mockery::mock(IntranetLegacyService::class);
    $legacy->shouldReceive('getAbgeschlosseneBestellung')->once()->andReturn(archivOrder([
        'user_id' => 99,
    ]));
    $legacy->shouldNotReceive('downloadBestellungenExportFile');
    app()->instance(IntranetLegacyService::class, $legacy);

    $result = app(LegacyArchivBestellungenService::class)->importieren($user, 9001);

    expect($result['status'])->toBe('fremd')
        ->and(Bestellung::query()->count())->toBe(0);
});

it('zeigt Nutzern ohne legacy_id einen Hinweis und ruft Legacy nicht auf', function (): void {
    Permission::findOrCreate('see-app-bestellungen', 'web');
    $user = User::factory()->create(['legacy_id' => null]);
    $user->givePermissionTo('see-app-bestellungen');

    $legacy = Mockery::mock(IntranetLegacyService::class);
    $legacy->shouldNotReceive('getAbgeschlosseneBestellungen');
    $legacy->shouldNotReceive('getAbgeschlosseneBestellung');
    app()->instance(IntranetLegacyService::class, $legacy);

    $this->actingAs($user)
        ->get(route('apps.bestellungen.meine-alt'))
        ->assertOk()
        ->assertSee('Sie haben kein Konto im bisherigen Intranet, deshalb gibt es keine alten Bestellungen.');

    Livewire::actingAs($user)
        ->test(AlteBestellungen::class)
        ->assertSee('Sie haben kein Konto im bisherigen Intranet, deshalb gibt es keine alten Bestellungen.')
        ->assertDontSee('Alle importieren')
        ->call('importieren', 9001);

    expect(Bestellung::query()->count())->toBe(0);
});

it('importiert eine eigene alte Bestellung aus der Liste', function (): void {
    $user = archivBesteller();
    $zeile = [
        'id' => 9001,
        'nummer' => '309526044',
        'status' => 'Bestellt',
        'lieferantenname' => 'Muster GmbH',
        'created_at' => '2026-11-26 12:44:05',
        'betrag' => 25,
        'positionen' => 'Ordner',
    ];
    $legacy = Mockery::mock(IntranetLegacyService::class);
    $legacy->shouldReceive('getAbgeschlosseneBestellungen')->atLeast()->once()->andReturn([
        'data' => [$zeile],
        'total' => 1,
        'page' => 1,
        'per_page' => 20,
    ]);
    $legacy->shouldReceive('getAbgeschlosseneBestellung')->once()->andReturn(archivOrder());
    app()->instance(IntranetLegacyService::class, $legacy);

    Livewire::actingAs($user)
        ->test(AlteBestellungen::class)
        ->assertSee('309526044')
        ->assertSee('Muster GmbH')
        ->assertSee('Importieren')
        ->assertDontSee('Alle importieren')
        ->call('importieren', 9001)
        ->assertSee('Bestellung 309526044 wurde übernommen.')
        ->assertSee('Bereits übernommen');

    expect(Bestellung::query()->where('legacy_id', 9001)->exists())->toBeTrue();
});

it('findet Lieferanten unabhängig von der Schreibweise', function (): void {
    $user = archivBesteller();
    $legacy = Mockery::mock(IntranetLegacyService::class);
    $legacy->shouldReceive('getAbgeschlosseneBestellungen')
        ->andReturnUsing(function (int $legacyUserId, string $search = '') {
            expect($search)->toBe('');

            return [
                'data' => [
                    [
                        'id' => 1,
                        'nummer' => '328626002',
                        'status' => 'Bestellt',
                        'lieferantenname' => "Mercateo Deutschland AG\r\nUnite Procurement Deutsch",
                        'positionen' => 'Monitor',
                        'created_at' => '2024-01-01 00:00:00',
                        'betrag' => 10,
                    ],
                    [
                        'id' => 2,
                        'nummer' => '777001',
                        'status' => 'Bestellt',
                        'lieferantenname' => 'Andere GmbH',
                        'positionen' => 'Papier',
                        'created_at' => '2024-01-01 00:00:00',
                        'betrag' => 5,
                    ],
                ],
                'total' => 2,
                'page' => 1,
                'per_page' => 50,
            ];
        });
    app()->instance(IntranetLegacyService::class, $legacy);

    Livewire::actingAs($user)
        ->test(AlteBestellungen::class)
        ->set('search', 'mercateo')
        ->assertSee('328626002')
        ->assertSee('Mercateo')
        ->assertDontSee('777001');
});
