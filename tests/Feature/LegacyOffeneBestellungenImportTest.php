<?php

declare(strict_types=1);

use App\Models\User;
use Hwkdo\IntranetAppBestellungen\Data\AppSettings;
use Hwkdo\IntranetAppBestellungen\Enums\BestellungStatus;
use Hwkdo\IntranetAppBestellungen\Enums\BestellungTyp;
use Hwkdo\IntranetAppBestellungen\Models\Angebot;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;
use Hwkdo\IntranetAppBestellungen\Models\IntranetAppBestellungenSettings;
use Hwkdo\IntranetAppBestellungen\Services\Legacy\LegacyOffeneBestellungenImportService;

function legacyOrder(array $overrides = []): array
{
    return array_replace_recursive([
        'id' => 9001,
        'nummer' => '309526044',
        'status' => 'Zur Freigabe',
        'typ' => 'intern',
        'haushaltsjahr' => 2026,
        'kostenstelle' => '6180',
        'lieferanten_id' => '7000720',
        'lieferant' => [
            'name' => 'Intern',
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
        'freigeber_id' => 30,
        'besteller_id' => 20,
        'lieferanschrift_user_id' => 10,
        'freigabe1_done_id' => null,
        'created_at' => '2026-11-26 12:44:05',
        'updated_at' => '2026-11-26 12:44:05',
        'aktionen' => [[
            'user_id' => 10,
            'aktion' => 'erstellt',
            'time' => ['date' => '2026-11-26 12:44:05'],
        ]],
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
        'notizen' => [[
            'id' => 1,
            'text' => 'Bitte zeitnah',
            'user_id' => 10,
            'created_at' => '2026-11-26 13:00:00',
            'updated_at' => '2026-11-26 13:00:00',
        ]],
    ], $overrides);
}

it('übernimmt eine offene interne Bestellung mit Position, Notiz und Besteller', function (): void {
    $anforderer = User::factory()->create(['legacy_id' => 10]);
    $besteller = User::factory()->create(['legacy_id' => 20]);
    $freigeber = User::factory()->create(['legacy_id' => 30]);

    $result = app(LegacyOffeneBestellungenImportService::class)->import([legacyOrder()]);

    expect($result['imported'])->toBe(['309526044'])
        ->and($result['skipped'])->toBe([]);

    $bestellung = Bestellung::query()->where('nummer', '309526044')->first();

    expect($bestellung)->not->toBeNull()
        ->and($bestellung->legacy_id)->toBe(9001)
        ->and($bestellung->status)->toBe(BestellungStatus::ZurFreigabe)
        ->and($bestellung->typ)->toBe(BestellungTyp::Intern)
        ->and($bestellung->user_id)->toBe($anforderer->id)
        ->and($bestellung->freigeber_id)->toBe($freigeber->id)
        ->and($bestellung->interner_empfaenger_user_id)->toBe($besteller->id)
        ->and($bestellung->besteller_id)->toBeNull()
        ->and((float) $bestellung->gesamtbetrag)->toBe(25.0)
        ->and($bestellung->lieferanschrift['ort'] ?? null)->toBe('Dortmund')
        ->and($bestellung->positionen)->toHaveCount(1)
        ->and($bestellung->positionen->first()->bezeichnung)->toBe('Ordner')
        ->and($bestellung->notizen)->toHaveCount(1)
        ->and($bestellung->aktionen)->toHaveCount(1);

    $again = app(LegacyOffeneBestellungenImportService::class)->import([legacyOrder()]);

    expect($again['skipped'][0]['reason'])->toBe('Nummer existiert bereits')
        ->and(Bestellung::query()->count())->toBe(1);
});

it('lässt einen vom Legacy-Export gemeldeten Fehler aus', function (): void {
    User::factory()->create(['legacy_id' => 10]);

    $result = app(LegacyOffeneBestellungenImportService::class)->import([
        legacyOrder(['_error' => 'Malformed UTF-8']),
    ]);

    expect($result['imported'])->toBe([])
        ->and($result['skipped'][0]['reason'])->toContain('Malformed UTF-8')
        ->and(Bestellung::query()->count())->toBe(0);
});

it('lässt eine Bestellung aus, deren Anforderer fehlt', function (): void {
    $result = app(LegacyOffeneBestellungenImportService::class)->import([legacyOrder()]);

    expect($result['imported'])->toBe([])
        ->and($result['skipped'][0]['reason'])->toContain('Anforderer');
});

it('ergänzt eine Ausnahmebegründung, wenn freigegebene Bestellungen die Angebotsregel nicht erfüllen', function (): void {
    IntranetAppBestellungenSettings::query()->delete();
    IntranetAppBestellungenSettings::create([
        'version' => 1,
        'settings' => AppSettings::from([
            'angebotsRegeln' => [[
                'abBetrag' => 1000,
                'mindestAngebote' => 3,
                'begruendungErlaubt' => true,
                'hinweisText' => null,
            ]],
        ]),
    ]);

    User::factory()->create(['legacy_id' => 10]);

    $result = app(LegacyOffeneBestellungenImportService::class)->import([
        legacyOrder([
            'status' => 'Freigegeben',
            'typ' => 'extern',
            'freigeber_id' => null,
            'besteller_id' => null,
            'positionen' => [[
                'id' => 1,
                'nr' => 1,
                'menge' => 1,
                'einheit' => 'Stück',
                'bezeichnung' => 'Gerät',
                'preis' => 1500,
                'has_file' => false,
            ]],
        ]),
    ]);

    $bestellung = Bestellung::query()->where('nummer', '309526044')->first();

    expect($result['imported'])->toBe(['309526044'])
        ->and($bestellung->status)->toBe(BestellungStatus::Freigegeben)
        ->and($bestellung->interner_empfaenger_user_id)->toBeNull()
        ->and(Angebot::query()->where('bestellung_id', $bestellung->id)->where('typ', 'begruendung')->exists())->toBeTrue()
        ->and($result['warnings'][0])->toContain('Ausnahmebegründung');
});
