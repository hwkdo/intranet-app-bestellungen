<?php

declare(strict_types=1);

use App\Models\User;
use Hwkdo\IntranetAppBestellungen\Models\BestellungHistorie;
use Hwkdo\IntranetAppBestellungen\Services\Legacy\LegacyBestellungenHistorieImportService;

function historieRow(array $overrides = []): array
{
    return array_replace([
        'id' => 4100,
        'nummer' => '305025001',
        'status' => 'Bestellt',
        'typ' => 'extern',
        'haushaltsjahr' => 2025,
        'erfasst_am' => '2025-03-14 09:15:00',
        'abgeschlossen_am' => '2025-03-20 11:00:00',
        'kostenstelle' => '6180',
        'lieferantennummer' => '7001999',
        'legacy_user_id' => 50,
        'legacy_besteller_id' => 51,
        'legacy_freigeber_id' => 52,
        'gruppen' => ['@Rechnungen'],
        'kontierung' => ['konto' => '4000'],
        'betrag' => 125.5,
        'positionen_anzahl' => 2,
    ], $overrides);
}

it('schreibt eine Historienzeile und aktualisiert sie beim zweiten Lauf', function (): void {
    $user = User::factory()->create(['legacy_id' => 50]);

    $service = app(LegacyBestellungenHistorieImportService::class);
    $service->import([historieRow()]);
    $service->import([historieRow([
        'status' => 'Abgelehnt',
        'betrag' => 80,
        'abgeschlossen_am' => '2025-04-01 08:00:00',
    ])]);

    expect(BestellungHistorie::query()->count())->toBe(1);

    $row = BestellungHistorie::query()->first();

    expect($row->legacy_id)->toBe(4100)
        ->and($row->nummer)->toBe('305025001')
        ->and($row->status)->toBe('Abgelehnt')
        ->and($row->typ)->toBe('extern')
        ->and($row->haushaltsjahr)->toBe(2025)
        ->and($row->erfasst_am->format('Y-m'))->toBe('2025-03')
        ->and($row->abgeschlossen_am->toDateTimeString())->toBe('2025-04-01 08:00:00')
        ->and($row->kostenstelle)->toBe('6180')
        ->and($row->lieferantennummer)->toBe('7001999')
        ->and($row->user_id)->toBe($user->id)
        ->and($row->gruppen)->toBe(['@Rechnungen'])
        ->and((float) $row->betrag)->toBe(80.0)
        ->and($row->positionen_anzahl)->toBe(2);
});

it('behält Zeilen ohne zugeordneten Benutzer', function (): void {
    app(LegacyBestellungenHistorieImportService::class)->import([
        historieRow(['id' => 4101, 'legacy_user_id' => 99999, 'status' => 'Abgelehnt', 'typ' => 'intern']),
    ]);

    $row = BestellungHistorie::query()->where('legacy_id', 4101)->first();

    expect($row)->not->toBeNull()
        ->and($row->user_id)->toBeNull()
        ->and($row->status)->toBe('Abgelehnt')
        ->and($row->typ)->toBe('intern');
});
