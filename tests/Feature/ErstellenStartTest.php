<?php

declare(strict_types=1);

use App\Models\User;
use Hwkdo\IntranetAppBestellungen\Data\AppSettings;
use Spatie\Permission\Models\Permission;
use Hwkdo\IntranetAppBestellungen\IntranetAppBestellungen;
use Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen\Admin\BestelltypenEditor;
use Hwkdo\IntranetAppBestellungen\Livewire\Apps\Bestellungen\ErstellenStart;
use Hwkdo\IntranetAppBestellungen\Models\IntranetAppBestellungenSettings;
use Livewire\Livewire;

it('zeigt die Auswahl zwischen interner und externer Bestellung', function (): void {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(ErstellenStart::class)
        ->assertSee('Interne Bestellung')
        ->assertSee('Externe Bestellung')
        ->assertSeeHtml(route('apps.bestellungen.erstellen.form', ['typ' => 'intern']))
        ->assertSeeHtml(route('apps.bestellungen.erstellen.form', ['typ' => 'extern']));
});

it('blendet ausgeschaltete Bestelltypen aus und sperrt den Direktaufruf', function (): void {
    IntranetAppBestellungenSettings::query()->delete();
    IntranetAppBestellungenSettings::create([
        'version' => 1,
        'settings' => AppSettings::from([
            'bestelltypInternAktiv' => false,
            'bestelltypNachtraeglichAktiv' => false,
        ]),
    ]);

    Permission::findOrCreate('see-app-bestellungen', 'web');
    $user = User::factory()->create();
    $user->givePermissionTo('see-app-bestellungen');

    Livewire::actingAs($user)
        ->test(ErstellenStart::class)
        ->assertDontSee('Interne Bestellung')
        ->assertDontSee('Nachträgliche Bestellung')
        ->assertSee('Externe Bestellung')
        ->assertSee('Auftragsvergabe mit Angebotsbezug');

    $this->actingAs($user)
        ->get(route('apps.bestellungen.erstellen.form', ['typ' => 'intern']))
        ->assertRedirect(route('apps.bestellungen.erstellen'));

    $this->actingAs($user)
        ->get(route('apps.bestellungen.erstellen.nachtraeglich'))
        ->assertRedirect(route('apps.bestellungen.erstellen'));

    expect(collect(IntranetAppBestellungen::searchActions())->pluck('key'))
        ->not->toContain('bestellungen.kassenbon');
});

it('speichert die Bestelltypen im Admin', function (): void {
    IntranetAppBestellungenSettings::query()->delete();

    Livewire::test(BestelltypenEditor::class)
        ->set('auftragsvergabe', false)
        ->call('speichern');

    $settings = IntranetAppBestellungenSettings::resolvedAppSettings();

    expect($settings->bestelltypAuftragsvergabeAktiv)->toBeFalse()
        ->and($settings->bestelltypInternAktiv)->toBeTrue()
        ->and($settings->bestelltypExternAktiv)->toBeTrue()
        ->and($settings->bestelltypNachtraeglichAktiv)->toBeTrue();
});

it('leitet bei ungültigem typ zum Auswahlbildschirm um', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('apps.bestellungen.erstellen.form', ['typ' => 'ungueltig']))
        ->assertRedirect(route('apps.bestellungen.erstellen'));
});
