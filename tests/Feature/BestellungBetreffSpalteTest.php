<?php

declare(strict_types=1);

use App\Models\User;
use Hwkdo\IntranetAppBestellungen\Enums\BestellungStatus;
use Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen\Admin\Monitoring;
use Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen\Freigaben;
use Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen\Index;
use Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen\InterneBestellungen;
use Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen\Meine;
use Hwkdo\IntranetAppBestellungen\Models\Bestellung;
use Hwkdo\IntranetAppBestellungen\Services\WertgrenzenService;
use Hwkdo\IntranetAppBestellungen\Support\PlatzhalterLieferant;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

it('zeigt den Betreff in Meine Bestellungen', function (): void {
    $user = User::factory()->create();

    Bestellung::factory()->create([
        'user_id' => $user->id,
        'status' => BestellungStatus::Bestellt,
        'nummer' => '328626070',
        'betreff' => 'Flowshare Lizenzen',
    ]);

    Bestellung::factory()->create([
        'user_id' => $user->id,
        'status' => BestellungStatus::Bestellt,
        'nummer' => '328626071',
        'betreff' => null,
    ]);

    Livewire::actingAs($user)
        ->test(Meine::class)
        ->assertSee('Flowshare Lizenzen')
        ->assertSee('328626071');
});

it('zeigt den Betreff in der Übersicht', function (): void {
    $user = User::factory()->create();

    Bestellung::factory()->create([
        'user_id' => $user->id,
        'status' => BestellungStatus::Bestellt,
        'betreff' => 'USB-Dongle Server',
    ]);

    Livewire::actingAs($user)
        ->test(Index::class)
        ->assertSee('USB-Dongle Server');
});

it('zeigt den Betreff in den offenen Freigaben', function (): void {
    $freigeber = User::factory()->create();

    $wertgrenzen = Mockery::mock(WertgrenzenService::class);
    $wertgrenzen->shouldReceive('darfFreigeben')->andReturn(true);
    app()->instance(WertgrenzenService::class, $wertgrenzen);

    Bestellung::factory()->create([
        'status' => BestellungStatus::ZurFreigabe,
        'freigeber_id' => $freigeber->id,
        'betreff' => 'Dokumentationstool',
    ]);

    Livewire::actingAs($freigeber)
        ->test(Freigaben::class)
        ->assertSee('Dokumentationstool');
});

it('zeigt den Betreff im Monitoring', function (): void {
    $user = User::factory()->create();

    Bestellung::factory()->create([
        'betreff' => 'Serverraum Klima',
    ]);

    Livewire::actingAs($user)
        ->test(Monitoring::class)
        ->assertSee('Serverraum Klima');
});

it('zeigt Betreff und Lieferant in internen Bestellungen getrennt', function (): void {
    Role::findOrCreate('Benutzer', 'web');
    Role::findOrCreate('App-Bestellungen-InterneBesteller', 'web');

    $empfaenger = User::factory()->create();
    $empfaenger->assignRole(['Benutzer', 'App-Bestellungen-InterneBesteller']);

    Bestellung::factory()->intern()->create([
        'status' => BestellungStatus::Freigegeben,
        'interner_empfaenger_user_id' => $empfaenger->id,
        'lieferantennummer' => PlatzhalterLieferant::nummer(),
        'lieferantenname' => 'Diverse Empfänger',
        'betreff' => 'Flowshare Professional',
    ]);

    Livewire::actingAs($empfaenger)
        ->test(InterneBestellungen::class)
        ->assertSee('Flowshare Professional')
        ->assertSee('Diverse Empfänger');
});
